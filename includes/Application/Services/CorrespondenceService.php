<?php
/**
 * Correspondence Service
 * 
 * @package OfficeAutomation
 */

namespace PersianOfficeAutomation\Application\Services;

use PersianOfficeAutomation\Domain\Entity\Correspondence;
use PersianOfficeAutomation\Domain\Repository\CorrespondenceRepositoryInterface;
use PersianOfficeAutomation\Application\DTO\IncomingLetterDTO;
use PersianOfficeAutomation\Application\DTO\OutgoingLetterDTO;
use PersianOfficeAutomation\Application\DTO\InternalLetterDTO;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\NumberingHelper;
use PersianOfficeAutomation\Common\SettingsHelper;

class CorrespondenceService {
    
    private $repository;
    
    public function __construct(CorrespondenceRepositoryInterface $repository) {
        $this->repository = $repository;
    }
    
    /**
     * Create incoming letter
     */
    public function createIncomingLetter(IncomingLetterDTO $dto) {
        // Validate
        $errors = $dto->validate();
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }
        
        // Auto-generate unique number: empty or duplicate -> generate atomically until unique
        $secretariatId = SecretariatService::resolveForUser( (int) $dto->secretariatId, get_current_user_id() );
        if ( $secretariatId <= 0 ) {
            return ['success' => false, 'errors' => ['secretariat_id' => 'شما به هیچ دبیرخانه فعالی دسترسی ندارید.']];
        }
        $number = trim((string) $dto->number);
        if (empty($number) || $this->repository->numberExists($number)) {
            $number = $this->allocateUniqueNumber('incoming', $secretariatId);
        }
        if ($number === '') {
            return ['success' => false, 'errors' => ['general' => 'خطا در تولید شماره یکتا. لطفاً دوباره تلاش کنید.']];
        }
        
        // Create entity
        $correspondence = new Correspondence();
        $correspondence->setSecretariatId($secretariatId);
        $correspondence->setType('incoming');
        $correspondence->setNumber($number);
        $correspondence->setReferenceNumber($dto->referenceNumber);
        $correspondence->setSubject($dto->subject);
        $correspondence->setDescription($dto->description);
        $correspondence->setContent($dto->content);
        $correspondence->setSender($dto->sender);
        $correspondence->setSenderDepartment($dto->senderDepartment);
        $correspondence->setSenderPhone($dto->senderPhone);
        $correspondence->setSenderEmail($dto->senderEmail);
        $correspondence->setCategory($dto->category);
        $correspondence->setPriority($dto->priority);
        $correspondence->setConfidentiality($dto->confidentiality);
        $correspondence->setStatus($dto->status);
        
        // Convert Jalali to Gregorian
        if (!empty($dto->letterDateGregorian)) {
            $correspondence->setLetterDate($dto->letterDateGregorian);
        } elseif (!empty($dto->letterDate)) {
            $correspondence->setLetterDate(JalaliDate::jalaliToGregorianString($dto->letterDate));
        }
        
        if (!empty($dto->receivedAtGregorian)) {
            $correspondence->setReceivedAt($dto->receivedAtGregorian);
        } elseif (!empty($dto->receivedAt)) {
            $receivedAtNormalized = JalaliDate::toEnglishNumbers((string) $dto->receivedAt);
            if (!is_numeric($receivedAtNormalized) && preg_match('/^1[34]\d{2}[\/\-]/', $receivedAtNormalized)) {
                $correspondence->setReceivedAt(JalaliDate::jalaliToGregorianString($receivedAtNormalized));
            } else {
                $correspondence->setReceivedAt($receivedAtNormalized);
            }
        } else {
            $correspondence->setReceivedAt(current_time('mysql'));
        }
        
        if (!empty($dto->deadlineGregorian)) {
            $correspondence->setDeadline($dto->deadlineGregorian);
        } elseif (!empty($dto->deadline)) {
            $correspondence->setDeadline(JalaliDate::jalaliToGregorianString($dto->deadline));
        }
        
        $correspondence->setArchiveCode($dto->archiveCode);
        $correspondence->setPhysicalLocation($dto->physicalLocation);
        $correspondence->setShelfFolder($dto->shelfFolder);
        $correspondence->setPrimaryRecipient($dto->primaryRecipient);
        $correspondence->setInstruction($dto->instruction);
        $correspondence->setTags($dto->tags);
        $correspondence->setKeywords($dto->keywords);
        $correspondence->setNotes($dto->notes);
        $correspondence->setCreatedBy(get_current_user_id());
        
        // Save with retry on concurrent unique-key race
        $id = $this->saveWithNumberRetry($correspondence, 'incoming', $secretariatId);
        
        if ($id) {
            // Save CC recipients
            if (!empty($dto->ccRecipients)) {
                $this->saveCCRecipients($id, $dto->ccRecipients);
            }
            
            // Handle attachments
            if (!empty($dto->attachments)) {
                $this->saveAttachments($id, $dto->attachments, false);
            }
            
            // Log action
            $this->logAction($id, 'create', null, $correspondence->toArray());
            NumberingHelper::syncSequence( 'incoming', (string) $correspondence->getNumber(), $secretariatId );
            $correspondence->setId($id);
            if ( $correspondence->getStatus() !== 'draft' ) {
                $this->notifyLetterStakeholders($correspondence, $dto->ccRecipients ?? [], NotificationService::TYPE_NEW_LETTER, 'نامه وارده جدید');
            }
            
            return ['success' => true, 'id' => $id, 'message' => 'نامه وارده با موفقیت ثبت شد.'];
        }
        
        return ['success' => false, 'errors' => ['general' => 'خطا در ذخیره نامه. لطفاً دوباره تلاش کنید.']];
    }
    
    /**
     * Update incoming letter
     */
    public function updateIncomingLetter(IncomingLetterDTO $dto) {
        // Validate
        $errors = $dto->validate();
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }
        
        // Check if exists
        $existing = $this->repository->findById($dto->id);
        if (!$existing) {
            return ['success' => false, 'errors' => ['general' => 'نامه مورد نظر یافت نشد.']];
        }
        
        // Check if number exists (excluding current)
        if ($this->repository->numberExists($dto->number, $dto->id)) {
            return ['success' => false, 'errors' => ['number' => 'این شماره نامه قبلاً ثبت شده است.']];
        }
        
        // Store old values for audit
        $oldValues = $existing->toArray();
        
        // Update entity
        if ( ! empty( $dto->secretariatId ) ) {
            $existing->setSecretariatId( SecretariatService::resolveForUser( (int) $dto->secretariatId, get_current_user_id() ) );
        }
        $existing->setNumber($dto->number);
        $existing->setReferenceNumber($dto->referenceNumber);
        $existing->setSubject($dto->subject);
        $existing->setDescription($dto->description);
        $existing->setContent($dto->content);
        $existing->setSender($dto->sender);
        $existing->setSenderDepartment($dto->senderDepartment);
        $existing->setSenderPhone($dto->senderPhone);
        $existing->setSenderEmail($dto->senderEmail);
        $existing->setCategory($dto->category);
        $existing->setPriority($dto->priority);
        $existing->setConfidentiality($dto->confidentiality);
        $existing->setStatus($dto->status);
        
        if (!empty($dto->letterDateGregorian)) {
            $existing->setLetterDate($dto->letterDateGregorian);
        } elseif (!empty($dto->letterDate)) {
            $existing->setLetterDate(JalaliDate::jalaliToGregorianString($dto->letterDate));
        }
        
        if (!empty($dto->deadlineGregorian)) {
            $existing->setDeadline($dto->deadlineGregorian);
        } elseif (!empty($dto->deadline)) {
            $existing->setDeadline(JalaliDate::jalaliToGregorianString($dto->deadline));
        } else {
            $existing->setDeadline(null);
        }

        if ( ! empty( $dto->receivedAtGregorian ) ) {
            $existing->setReceivedAt( $dto->receivedAtGregorian );
        } elseif ( ! empty( $dto->receivedAt ) ) {
            $receivedAtNormalized = JalaliDate::toEnglishNumbers( (string) $dto->receivedAt );
            if ( ! is_numeric( $receivedAtNormalized ) && preg_match( '/^1[34]\d{2}[\/\-]/', $receivedAtNormalized ) ) {
                $existing->setReceivedAt( JalaliDate::jalaliToGregorianString( $receivedAtNormalized ) );
            } else {
                $existing->setReceivedAt( $receivedAtNormalized );
            }
        }
        
        $existing->setArchiveCode($dto->archiveCode);
        $existing->setPhysicalLocation($dto->physicalLocation);
        $existing->setShelfFolder($dto->shelfFolder);
        $existing->setPrimaryRecipient($dto->primaryRecipient);
        $existing->setInstruction($dto->instruction);
        $existing->setTags($dto->tags);
        $existing->setKeywords($dto->keywords);
        $existing->setNotes($dto->notes);
        $existing->setUpdatedBy(get_current_user_id());
        
        // Update
        $success = $this->repository->update($existing);
        
        if ($success) {
            // Update CC recipients
            $this->deleteCCRecipients($dto->id);
            if (!empty($dto->ccRecipients)) {
                $this->saveCCRecipients($dto->id, $dto->ccRecipients);
            }

            if ( ! empty( $dto->attachments ) ) {
                $this->saveAttachments( $dto->id, $dto->attachments );
            }
            
            // Log action
            $this->logAction($dto->id, 'update', $oldValues, $existing->toArray());

            if ( ( $oldValues['status'] ?? '' ) === 'draft' && $existing->getStatus() !== 'draft' ) {
                $this->notifyLetterStakeholders( $existing, $dto->ccRecipients ?? [], NotificationService::TYPE_NEW_LETTER, 'نامه وارده جدید' );
            }
            
            return ['success' => true, 'message' => 'نامه وارده با موفقیت ویرایش شد.'];
        }
        
        return ['success' => false, 'errors' => ['general' => 'خطا در ویرایش نامه. لطفاً دوباره تلاش کنید.']];
    }
    
    /**
     * Get incoming letter by ID
     */
    public function getIncomingLetter($id) {
        $letter = $this->repository->findById($id);
        
        if (!$letter || $letter->getType() !== 'incoming') {
            return null;
        }
        
        return $letter;
    }

    /**
     * Create outgoing letter
     */
    public function createOutgoingLetter(OutgoingLetterDTO $dto) {
        $secretariatId = SecretariatService::resolveForUser( (int) $dto->secretariatId, get_current_user_id() );
        if ( $secretariatId <= 0 ) {
            return ['success' => false, 'errors' => ['secretariat_id' => 'شما به هیچ دبیرخانه فعالی دسترسی ندارید.']];
        }
        // Auto-generate next number when empty or when preview number collided with another concurrent user
        $number = trim((string) $dto->number);
        if (empty($number) || $this->repository->numberExists($number)) {
            $number = $this->allocateUniqueNumber('outgoing', $secretariatId);
            if ($number === '') {
                return ['success' => false, 'errors' => ['letter_number' => 'امکان تخصیص شماره خودکار وجود ندارد. لطفاً شماره را دستی وارد کنید.']];
            }
            $dto->number = $number;
        }

        // Validate
        $errors = $dto->validate();
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        // Create entity
        $correspondence = new Correspondence();
        $correspondence->setSecretariatId($secretariatId);
        $correspondence->setType('outgoing');
        $correspondence->setNumber($dto->number);
        $correspondence->setSubject($dto->subject);
        $correspondence->setContent($dto->content);
        $correspondence->setRecipient($dto->recipient);
        $correspondence->setPrimaryRecipient($dto->signer); // Internal signer
        $correspondence->setPriority($dto->priority);
        $correspondence->setConfidentiality( $dto->confidentiality );
        $correspondence->setStatus($dto->status);
        $correspondence->setNotes($dto->notes);
        $this->applyOutgoingExtras( $correspondence, $dto );
        
        // Date handling
        if (!empty($dto->letterDateGregorian)) {
            $correspondence->setLetterDate($dto->letterDateGregorian);
        } elseif (!empty($dto->letterDate)) {
            $correspondence->setLetterDate(JalaliDate::jalaliToGregorianString($dto->letterDate));
        }
        
        $correspondence->setCreatedBy(get_current_user_id());
        $correspondence->setCreatedAt(current_time('mysql'));
        
        // Save with retry on concurrent unique-key race
        $id = $this->saveWithNumberRetry($correspondence, 'outgoing', $secretariatId);
        
        if ($id) {
            if ( ! empty( $dto->ccRecipients ) ) {
                $this->saveCCRecipients( $id, $dto->ccRecipients );
            }

            // Handle attachments
            if (!empty($dto->attachments)) {
                $this->saveAttachments($id, $dto->attachments, false);
            }
            
            // Log action
            $this->logAction($id, 'create_outgoing', null, $correspondence->toArray());
            NumberingHelper::syncSequence( 'outgoing', (string) $correspondence->getNumber(), $secretariatId );
            $correspondence->setId($id);
            if ( $correspondence->getStatus() === 'pending' ) {
                $this->notifySignerForApproval( $correspondence );
            }
            
            return ['success' => true, 'id' => $id, 'message' => 'نامه صادره با موفقیت ثبت شد.'];
        }
        
        return ['success' => false, 'errors' => ['general' => 'خطا در ذخیره نامه. لطفاً دوباره تلاش کنید.']];
    }
    
    /**
     * Get outgoing letter by ID
     */
    public function getOutgoingLetter($id) {
        $letter = $this->repository->findById($id);
        
        if (!$letter || $letter->getType() !== 'outgoing') {
            return null;
        }
        
        return $letter;
    }

    /**
     * Update outgoing letter
     */
    public function updateOutgoingLetter(OutgoingLetterDTO $dto) {
        $errors = $dto->validate();
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }
        $existing = $this->repository->findById($dto->id);
        if (!$existing || $existing->getType() !== 'outgoing') {
            return ['success' => false, 'errors' => ['general' => 'نامه مورد نظر یافت نشد.']];
        }
        if ($this->repository->numberExists($dto->number, $dto->id)) {
            return ['success' => false, 'errors' => ['letter_number' => 'این شماره نامه قبلاً ثبت شده است.']];
        }
        if ( in_array( $existing->getStatus(), [ 'approved', 'archived', 'cancelled' ], true ) ) {
            return [ 'success' => false, 'errors' => [ 'general' => 'نامهٔ ارسال‌شده، بایگانی یا باطل‌شده قابل ویرایش نیست.' ] ];
        }
        $oldValues = $existing->toArray();
        if ( ! empty( $dto->secretariatId ) ) {
            $existing->setSecretariatId( SecretariatService::resolveForUser( (int) $dto->secretariatId, get_current_user_id() ) );
        }
        $existing->setNumber($dto->number);
        $existing->setSubject($dto->subject);
        $existing->setContent($dto->content);
        $existing->setRecipient($dto->recipient);
        $existing->setPrimaryRecipient($dto->signer);
        $existing->setPriority($dto->priority);
        $existing->setConfidentiality( $dto->confidentiality );
        $existing->setStatus($dto->status);
        $existing->setNotes($dto->notes);
        $this->applyOutgoingExtras( $existing, $dto );
        $existing->setUpdatedBy(get_current_user_id());
        if (!empty($dto->letterDateGregorian)) {
            $existing->setLetterDate($dto->letterDateGregorian);
        } elseif (!empty($dto->letterDate)) {
            $existing->setLetterDate(JalaliDate::jalaliToGregorianString($dto->letterDate));
        }
        $success = $this->repository->update($existing);
        if ($success) {
            $this->deleteCCRecipients( $dto->id );
            if ( ! empty( $dto->ccRecipients ) ) {
                $this->saveCCRecipients( $dto->id, $dto->ccRecipients );
            }
            if (!empty($dto->attachments)) {
                $this->saveAttachments($dto->id, $dto->attachments);
            }
            $this->logAction($dto->id, 'update_outgoing', $oldValues, $existing->toArray());
            if (
                $existing->getStatus() === 'pending' && (
                    ( $oldValues['status'] ?? '' ) !== 'pending' ||
                    (int) ( $oldValues['primary_recipient'] ?? 0 ) !== (int) $existing->getPrimaryRecipient()
                )
            ) {
                $this->notifySignerForApproval( $existing );
            }
            return ['success' => true, 'message' => 'نامه صادره با موفقیت ویرایش شد.'];
        }
        return ['success' => false, 'errors' => ['general' => 'خطا در ویرایش نامه. لطفاً دوباره تلاش کنید.']];
    }

    /**
     * Create internal letter
     */
    public function createInternalLetter(InternalLetterDTO $dto) {
        $secretariatId = SecretariatService::resolveForUser( (int) $dto->secretariatId, get_current_user_id() );
        // Validate (except number can be empty for auto-generation)
        $number = trim($dto->number ?? '');
        if (empty($number) || $this->repository->numberExists($number)) {
            $number = $this->allocateUniqueNumber('internal', $secretariatId);
        }
        if ($number === '') {
            return ['success' => false, 'errors' => ['letter_number' => 'امکان تخصیص شماره خودکار وجود ندارد. لطفاً دوباره تلاش کنید.']];
        }
        $dto->number = $number;

        $errors = $dto->validate();
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        // First recipient = primary; rest = CC (so all receive the letter)
        $primaryRecipient = !empty($dto->recipientIds) ? $dto->recipientIds[0] : $dto->recipientId;
        $ccRecipients = array_values( array_unique( array_merge( array_slice( $dto->recipientIds, 1 ), $dto->ccRecipients ) ) );

        // Create entity
        $correspondence = new Correspondence();
        $correspondence->setSecretariatId($secretariatId);
        $correspondence->setType('internal');
        $correspondence->setNumber($dto->number);
        $correspondence->setSubject($dto->subject);
        $correspondence->setContent($dto->content);
        $correspondence->setPrimaryRecipient($primaryRecipient);
        $correspondence->setPriority($dto->priority);
        $correspondence->setConfidentiality($dto->confidentiality);
        $correspondence->setStatus($dto->status);
        if (!empty($dto->referenceNumber)) {
            $correspondence->setReferenceNumber($dto->referenceNumber);
        }
        
        // Date handling
        if (!empty($dto->letterDateGregorian)) {
            $correspondence->setLetterDate($dto->letterDateGregorian);
        } elseif (!empty($dto->letterDate)) {
            $correspondence->setLetterDate(JalaliDate::jalaliToGregorianString($dto->letterDate));
        }
        
        $correspondence->setCreatedBy(get_current_user_id());
        $correspondence->setCreatedAt(current_time('mysql'));
        
        // Save with retry on concurrent unique-key race
        $id = $this->saveWithNumberRetry($correspondence, 'internal', $secretariatId);
        
        if ($id) {
            // Save additional recipients as CC (so they appear in inbox)
            if (!empty($ccRecipients)) {
                $this->saveCCRecipients($id, $ccRecipients);
            }

            // Handle attachments
            if (!empty($dto->attachments)) {
                $this->saveAttachments($id, $dto->attachments, false);
            }
            
            // Log action
            $this->logAction($id, 'create_internal', null, $correspondence->toArray());
            NumberingHelper::syncSequence( 'internal', (string) $correspondence->getNumber(), $secretariatId );
            $correspondence->setId($id);
            if ( $dto->status !== 'draft' ) {
                $this->notifyLetterStakeholders($correspondence, $ccRecipients ?? [], NotificationService::TYPE_NEW_LETTER, 'نامه داخلی جدید');
            }

            if (!empty($dto->replyToId) && $dto->status !== 'draft') {
                $this->markInternalLetterReplied($dto->replyToId, $correspondence->getNumber(), $correspondence->getContent());
                $original = $this->getInternalLetter((int) $dto->replyToId);
                if ( $original && (int) $original->getCreatedBy() > 0 ) {
                    NotificationService::create(
                        (int) $original->getCreatedBy(),
                        NotificationService::TYPE_NEW_LETTER,
                        'پاسخ نامه داخلی',
                        'به نامه «' . $original->getSubject() . '» پاسخ داده شد.',
                        self::adminViewUrl( $original )
                    );
                }
            }
            
            return ['success' => true, 'id' => $id, 'message' => 'نامه داخلی با موفقیت ثبت شد.'];
        }
        
        return ['success' => false, 'errors' => ['general' => 'خطا در ذخیره نامه. لطفاً دوباره تلاش کنید.']];
    }

    /**
     * Update an internal draft (recipients, content, attachments) and optionally send it.
     */
    public function updateInternalDraft( int $id, InternalLetterDTO $dto ): array {
        $existing = $this->getInternalLetter( $id );
        if ( ! $existing || $existing->getStatus() !== 'draft' || (int) $existing->getCreatedBy() !== get_current_user_id() ) {
            return [ 'success' => false, 'errors' => [ 'general' => 'پیش‌نویس یافت نشد یا قابل ویرایش نیست.' ] ];
        }

        $dto->number = (string) $existing->getNumber();
        $dto->letterDate = $dto->letterDate ?: JalaliDate::today();
        $errors = $dto->validate();
        if ( ! empty( $errors ) ) {
            return [ 'success' => false, 'errors' => $errors ];
        }

        $primaryRecipient = ! empty( $dto->recipientIds ) ? $dto->recipientIds[0] : $dto->recipientId;
        $ccRecipients     = array_values( array_unique( array_merge( array_slice( $dto->recipientIds, 1 ), $dto->ccRecipients ) ) );

        $old = $existing->toArray();
        $existing->setSubject( $dto->subject );
        $existing->setContent( $dto->content );
        $existing->setPrimaryRecipient( $primaryRecipient );
        $existing->setPriority( $dto->priority );
        $existing->setConfidentiality( $dto->confidentiality );
        $existing->setStatus( $dto->status );
        $existing->setUpdatedBy( get_current_user_id() );
        $isSending = ( $dto->status !== 'draft' );
        if ( $isSending ) {
            $existing->setCreatedAt( current_time( 'mysql' ) );
            $existing->setLetterDate( JalaliDate::jalaliToGregorianString( JalaliDate::today() ) );
        }

        if ( ! $this->repository->update( $existing, $isSending ) ) {
            return [ 'success' => false, 'errors' => [ 'general' => 'خطا در ذخیره پیش‌نویس.' ] ];
        }

        $this->deleteCCRecipients( $id );
        if ( ! empty( $ccRecipients ) ) {
            $this->saveCCRecipients( $id, $ccRecipients );
        }
        if ( ! empty( $dto->attachments ) ) {
            $this->saveAttachments( $id, $dto->attachments, ! $isSending );
        }
        $this->logAction( $id, $dto->status === 'draft' ? 'update_draft' : 'send_draft', $old, $existing->toArray() );

        if ( $isSending ) {
            $this->notifyLetterStakeholders( $existing, $ccRecipients ?: [], NotificationService::TYPE_NEW_LETTER, 'نامه داخلی جدید' );
            if ( ! empty( $existing->getReferenceNumber() ) ) {
                $orig = $this->repository->findByNumber( (string) $existing->getReferenceNumber() );
                if ( $orig && $orig->getType() === 'internal' && $orig->getStatus() !== 'cancelled' ) {
                    $this->markInternalLetterReplied( (int) $orig->getId(), (string) $existing->getNumber(), (string) $existing->getContent() );
                    if ( (int) $orig->getCreatedBy() > 0 && (int) $orig->getCreatedBy() !== get_current_user_id() ) {
                        NotificationService::create(
                            (int) $orig->getCreatedBy(),
                            NotificationService::TYPE_NEW_LETTER,
                            'پاسخ نامه داخلی',
                            'به نامه «' . $orig->getSubject() . '» پاسخ داده شد.',
                            self::adminViewUrl( $orig )
                        );
                    }
                }
            }
        }

        return [ 'success' => true, 'id' => $id ];
    }

    /**
     * Get internal letter by ID
     */
    public function getInternalLetter($id) {
        $letter = $this->repository->findById($id);
        
        if (!$letter || $letter->getType() !== 'internal') {
            return null;
        }
        
        return $letter;
    }

    /**
     * Whether the user may reply to an internal letter (primary recipient or CC).
     */
    public function userCanReplyToInternal(Correspondence $letter, $userId) {
        $userId = (int) $userId;
        if ($userId <= 0 || $letter->getType() !== 'internal' || !$letter->getId()) {
            return false;
        }
        if ((int) $letter->getPrimaryRecipient() === $userId) {
            return true;
        }

        global $wpdb;
        $tableCc = $wpdb->prefix . 'persian_oa_cc_recipients';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from prefix.
        $isCc = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM $tableCc WHERE correspondence_id = %d AND user_id = %d LIMIT 1",
            $letter->getId(),
            $userId
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $isCc > 0;
    }

    /**
     * Mark the original internal letter as replied after a reply is sent.
     */
    public function markInternalLetterReplied($originalId, $replyNumber, $replyContent) {
        $original = $this->getInternalLetter((int) $originalId);
        if (!$original) {
            return false;
        }

        $original->setReplyNumber(sanitize_text_field((string) $replyNumber));
        $original->setRepliedAt(current_time('mysql'));
        $original->setReplyContent(wp_kses_post((string) $replyContent));

        $updated = $this->repository->update($original);
        if ($updated) {
            $this->logAction((int) $originalId, 'reply_internal', null, [
                'reply_number' => $replyNumber,
            ]);
        }

        return $updated;
    }

    /**
     * Find a letter by its official number.
     */
    public function findLetterByNumber($number) {
        if ($number === '' || $number === null) {
            return null;
        }
        return $this->repository->findByNumber($number);
    }

    /**
     * Generate next letter number
     */
    public function generateNextIncomingNumber($prefix = '', int $secretariatId = 0) {
        unset( $prefix );
        return NumberingHelper::peekNumber( 'incoming', $secretariatId );
    }

    /**
     * Generate next outgoing number
     */
    public function generateNextOutgoingNumber($prefix = '', int $secretariatId = 0) {
        unset( $prefix );
        return NumberingHelper::peekNumber( 'outgoing', $secretariatId );
    }

    /**
     * Generate next internal number
     */
    public function generateNextInternalNumber($prefix = '', int $secretariatId = 0) {
        unset( $prefix );
        return NumberingHelper::peekNumber( 'internal', $secretariatId );
    }

    /**
     * Atomically allocate a unique number for a letter type and secretariat.
     */
    private function allocateUniqueNumber( string $type, int $secretariatId = 0 ): string {
        $maxAttempts = 50;
        while ( $maxAttempts-- > 0 ) {
            $candidate = NumberingHelper::nextNumber( $type, $secretariatId );
            if ( ! $this->repository->numberExists( $candidate ) ) {
                return $candidate;
            }
        }
        return '';
    }

    /**
     * Save correspondence, retrying with a freshly allocated number if a concurrent
     * insert hit the UNIQUE KEY on `number`.
     *
     * @return int|false
     */
    private function saveWithNumberRetry( Correspondence $correspondence, string $type, int $secretariatId ) {
        $attempts = 5;
        while ( $attempts-- > 0 ) {
            $id = $this->repository->save( $correspondence );
            if ( $id ) {
                return $id;
            }
            if ( ! $this->repository->numberExists( (string) $correspondence->getNumber() ) ) {
                return false;
            }
            $next = $this->allocateUniqueNumber( $type, $secretariatId );
            if ( $next === '' ) {
                return false;
            }
            $correspondence->setNumber( $next );
        }
        return false;
    }

    /**
     * Save CC recipients
     */
    private function saveCCRecipients($correspondenceId, $recipients) {
        global $wpdb;
        $table = $wpdb->prefix . 'persian_oa_cc_recipients';
        foreach ($recipients as $userId) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from $wpdb->prefix.
            $wpdb->insert($table, [
                'correspondence_id' => $correspondenceId,
                'user_id' => $userId,
                'is_read' => 0
            ]);
        }
    }
    
    /**
     * Delete CC recipients
     */
    private function deleteCCRecipients($correspondenceId) {
        global $wpdb;
        $table = $wpdb->prefix . 'persian_oa_cc_recipients';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from $wpdb->prefix.
        $wpdb->delete($table, ['correspondence_id' => $correspondenceId]);
    }
    
    /**
     * Save attachments
     */
    private function saveAttachments($correspondenceId, $attachments, bool $notify = true) {
        global $wpdb;
        $table = $wpdb->prefix . 'persian_oa_attachments';
        foreach ($attachments as $attachment) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from $wpdb->prefix.
            $wpdb->insert($table, [
                'correspondence_id' => $correspondenceId,
                'file_name' => $attachment['name'],
                'file_path' => $attachment['path'],
                'file_type' => $attachment['type'],
                'file_size' => $attachment['size'],
                'uploaded_by' => get_current_user_id()
            ]);
        }
        if ( ! $notify || empty( $attachments ) ) {
            return;
        }
        $letter = $this->repository->findById( (int) $correspondenceId );
        if ( $letter && $letter->getStatus() !== 'draft' ) {
            $uploader = get_current_user_id();
            foreach ( $this->repository->getStakeholderIds( (int) $correspondenceId ) as $uid ) {
                if ( (int) $uid === $uploader ) {
                    continue;
                }
                NotificationService::create(
                    (int) $uid,
                    NotificationService::TYPE_ATTACHMENT,
                    'پیوست جدید روی نامه',
                    'به نامه «' . $letter->getSubject() . '» فایل پیوست شد.',
                    self::adminViewUrl( $letter )
                );
            }
        }
    }
    
    /**
     * Get circulation history for a letter
     */
    public function getCirculationHistory($correspondenceId) {
        global $wpdb;
        
        $correspondence = $this->repository->findById($correspondenceId);
        if (!$correspondence) {
            return [];
        }

        $history = [];
        
        // 1. Creation event
        $creator = get_userdata($correspondence->getCreatedBy());
        $history[] = [
            'type' => 'created',
            'user_id' => $correspondence->getCreatedBy(),
            'user_name' => $creator ? $creator->display_name : 'کاربر حذف شده',
            'action' => 'ایجاد نامه',
            'timestamp' => $correspondence->getCreatedAt(),
            'details' => 'نامه ثبت شد'
        ];

        // 2. Referrals
        $table_referrals = $wpdb->prefix . 'persian_oa_referrals';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from prefix; correspondenceId int.
        $referrals = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_referrals WHERE correspondence_id = %d ORDER BY referred_at ASC",
            $correspondenceId
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        foreach ($referrals as $ref) {
            $sender = get_userdata($ref->from_user);
            $receiver = get_userdata($ref->to_user);
            
            $history[] = [
                'type' => 'referral',
                'user_id' => $ref->from_user,
                'user_name' => $sender ? $sender->display_name : 'کاربر حذف شده',
                'target_id' => $ref->to_user,
                'target_name' => $receiver ? $receiver->display_name : 'کاربر حذف شده',
                'action' => 'ارجاع',
                'timestamp' => $ref->referred_at,
                'details' => $ref->comments,
                'status' => $ref->status
            ];
            
            // If responded
            if ($ref->responded_at) {
                 $history[] = [
                    'type' => 'response',
                    'user_id' => $ref->to_user,
                    'user_name' => $receiver ? $receiver->display_name : 'کاربر حذف شده',
                    'target_id' => $ref->from_user,
                    'target_name' => $sender ? $sender->display_name : 'کاربر حذف شده',
                    'action' => 'پاسخ ارجاع',
                    'timestamp' => $ref->responded_at,
                    'details' => $ref->response_text,
                    'status' => 'responded'
                ];
            }
        }

        // Sort by timestamp
        usort($history, function($a, $b) {
            return (int) strtotime((string) ($a['timestamp'] ?? '')) - (int) strtotime((string) ($b['timestamp'] ?? ''));
        });

        return $history;
    }
    
    /**
     * Log action in audit trail
     */
    public static function adminViewUrl( $letter ): string {
        $type = is_object( $letter ) ? $letter->getType() : '';
        $id   = is_object( $letter ) ? (int) $letter->getId() : 0;
        $page = 'persian-oa-incoming-letters';
        if ( $type === 'outgoing' ) {
            $page = 'persian-oa-outgoing';
        } elseif ( $type === 'internal' ) {
            $page = 'persian-oa-internal';
        }
        return 'admin.php?page=' . $page . '&action=view&id=' . $id;
    }

    /**
     * @param array<int, int> $extra_ids Extra user IDs to notify.
     */
    public function notifyLetterStakeholders( $letter, array $extra_ids, string $type, string $title ): void {
        $ids = [];
        $primary = (int) $letter->getPrimaryRecipient();
        if ( $primary > 0 ) {
            $ids[] = $primary;
        }
        foreach ( $extra_ids as $uid ) {
            $ids[] = (int) $uid;
        }
        $ids = array_unique( array_filter( $ids ) );
        $me  = get_current_user_id();
        foreach ( $ids as $uid ) {
            if ( (int) $uid === $me ) {
                continue;
            }
            NotificationService::create(
                $uid,
                $type,
                $title,
                'موضوع: ' . $letter->getSubject(),
                self::adminViewUrl( $letter )
            );
        }
    }

    public function addLetterComment( int $correspondence_id, int $user_id, string $comment, int $is_private = 0, int $parent_id = 0 ) {
        if ( ! SettingsHelper::allowLetterComments() ) {
            return false;
        }
        global $wpdb;
        if ( $parent_id > 0 ) {
            $parent = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}persian_oa_comments WHERE id = %d AND correspondence_id = %d", $parent_id, $correspondence_id ) );
            if ( ! $parent ) {
                $parent_id = 0;
            }
        }
        $ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->prefix . 'persian_oa_comments',
            [
                'correspondence_id' => $correspondence_id,
                'parent_id'         => $parent_id > 0 ? $parent_id : null,
                'user_id'           => $user_id,
                'comment'           => sanitize_textarea_field( $comment ),
                'is_private'        => $is_private ? 1 : 0,
                'created_at'        => current_time( 'mysql' ),
            ]
        );

        $letter = $ok ? $this->repository->findById( $correspondence_id ) : null;
        if ( $letter ) {
            $author = get_userdata( $user_id );
			$targets = $is_private
                ? array_unique( array_filter( [ (int) $letter->getCreatedBy(), (int) $letter->getPrimaryRecipient() ] ) )
                : $this->repository->getStakeholderIds( $correspondence_id );
            foreach ( $targets as $uid ) {
                if ( (int) $uid === $user_id || (int) $uid <= 0 ) {
                    continue;
                }
                NotificationService::create(
                    (int) $uid,
                    NotificationService::TYPE_COMMENT,
                    $is_private ? 'نظر خصوصی روی نامه' : 'نظر جدید روی نامه',
                    ( $author ? $author->display_name : 'کاربر' ) . ' روی نامه «' . $letter->getSubject() . '» نظر داد.',
                    self::adminViewUrl( $letter )
                );
            }
        }
        return $ok;
    }

    public function canSeePrivateComment( $letter, int $user_id, int $author_id ): bool {
        if ( $user_id === $author_id ) {
            return true;
        }
        if ( user_can( $user_id, 'persian_oa_manage_all_letters' ) ) {
            return true;
        }
        return $letter && ( (int) $letter->getCreatedBy() === $user_id || (int) $letter->getPrimaryRecipient() === $user_id );
    }

    /**
     * Copy outgoing-only fields (reference, delivery, dispatch date) from the DTO.
     */
    private function applyOutgoingExtras( Correspondence $letter, OutgoingLetterDTO $dto ): void {
        $letter->setReferenceNumber( $dto->referenceNumber );
        $letter->setDeliveryMethod( $dto->deliveryMethod );
        if ( ! empty( $dto->sentAtGregorian ) ) {
            $letter->setSentAt( $dto->sentAtGregorian . ' 00:00:00' );
        } elseif ( ! empty( $dto->sentAt ) ) {
            $letter->setSentAt( JalaliDate::jalaliToGregorianString( $dto->sentAt ) . ' 00:00:00' );
        } else {
            $letter->setSentAt( null );
        }
    }

    private function notifySignerForApproval( Correspondence $letter ): void {
        $signer = (int) $letter->getPrimaryRecipient();
        if ( $signer <= 0 || $signer === get_current_user_id() ) {
            return;
        }
        NotificationService::create(
            $signer,
            NotificationService::TYPE_NEW_LETTER,
            'نامه صادره در انتظار تأیید شما',
            'موضوع: ' . $letter->getSubject(),
            self::adminViewUrl( $letter )
        );
    }

    /**
     * @return array<int, object>
     */
    public function getReferrals( int $letterId ): array {
        return $this->repository->getReferrals( $letterId );
    }

    /**
     * @return array<int, object>
     */
    public function getAttachments( int $letterId ): array {
        return $this->repository->getAttachments( $letterId );
    }

    /**
     * @return int[]
     */
    public function getCcRecipientIds( int $letterId ): array {
        return $this->repository->getCcRecipientIds( $letterId );
    }

    /**
     * Refer a letter to one or more users with a paraph (referral action) and optional deadline.
     *
     * @param int[] $toUsers
     * @return array{success: bool, message: string}
     */
    public function referLetter( Correspondence $letter, array $toUsers, string $action, string $comments, string $deadline = '' ): array {
        $from    = get_current_user_id();
        $toUsers = array_values( array_diff( array_unique( array_map( 'intval', $toUsers ) ), [ 0, $from ] ) );
        if ( empty( $toUsers ) ) {
            return [ 'success' => false, 'message' => 'حداقل یک گیرنده برای ارجاع انتخاب کنید.' ];
        }

        $actions     = \PersianOfficeAutomation\Common\Constants::REFERRAL_ACTIONS;
        $action      = isset( $actions[ $action ] ) ? $action : 'for_action';
        $deadlineSql = $deadline !== '' ? $deadline . ' 23:59:59' : null;

        foreach ( $toUsers as $to ) {
            $this->repository->addReferral(
                [
                    'correspondence_id' => (int) $letter->getId(),
                    'from_user'         => $from,
                    'to_user'           => $to,
                    'referral_type'     => $action,
                    'comments'          => $comments,
                    'status'            => 'pending',
                    'deadline'          => $deadlineSql,
                    'referred_at'       => current_time( 'mysql' ),
                ]
            );
            NotificationService::create(
                $to,
                NotificationService::TYPE_REFERRAL,
                'ارجاع نامه — ' . $actions[ $action ],
                'نامه «' . $letter->getSubject() . '» به شما ارجاع شد.' . ( $deadlineSql ? ' مهلت: ' . JalaliDate::format( $deadlineSql, 'date' ) : '' ),
                self::adminViewUrl( $letter )
            );
        }

        $this->logAction( (int) $letter->getId(), 'referral', null, [ 'to' => $toUsers, 'action' => $action, 'deadline' => $deadlineSql ] );

        return [ 'success' => true, 'message' => 'ارجاع ثبت شد.' ];
    }

    /**
     * Record the response to an incoming letter (by outgoing letter number or a written action).
     */
    public function recordIncomingReply( Correspondence $letter, string $replyText, string $replyNumber = '' ): bool {
        if ( $letter->getType() !== 'incoming' || $letter->getRepliedAt() ) {
            return false;
        }
        $old = $letter->toArray();
        $letter->setRepliedAt( current_time( 'mysql' ) );
        $letter->setReplyContent( wp_kses_post( $replyText ) );
        $letter->setReplyNumber( $replyNumber !== '' ? sanitize_text_field( $replyNumber ) : null );
        $letter->setStatus( 'approved' );
        $letter->setUpdatedBy( get_current_user_id() );
        if ( ! $this->repository->update( $letter ) ) {
            return false;
        }
        $this->logAction( (int) $letter->getId(), 'reply_incoming', $old, $letter->toArray() );

        $creator = (int) $letter->getCreatedBy();
        if ( $creator > 0 && $creator !== get_current_user_id() ) {
            NotificationService::create(
                $creator,
                NotificationService::TYPE_NEW_LETTER,
                'پاسخ نامه وارده ثبت شد',
                'برای نامه «' . $letter->getSubject() . '» پاسخ ثبت شد.',
                self::adminViewUrl( $letter )
            );
        }
        return true;
    }

    /**
     * Approve (send) or reject an outgoing letter waiting for the signer.
     *
     * @return array{success: bool, message: string}
     */
    public function decideOutgoing( Correspondence $letter, string $decision, string $comment ): array {
        if ( $letter->getType() !== 'outgoing' || $letter->getStatus() !== 'pending' ) {
            return [ 'success' => false, 'message' => 'این نامه در انتظار تأیید نیست.' ];
        }
        if ( $decision === 'rejected' && trim( $comment ) === '' ) {
            return [ 'success' => false, 'message' => 'برای رد نامه، علت را بنویسید.' ];
        }

        $old      = $letter->toArray();
        $approved = $decision === 'approved';
        $letter->setStatus( $approved ? 'approved' : 'rejected' );
        if ( $approved && ! $letter->getSentAt() ) {
            $letter->setSentAt( current_time( 'mysql' ) );
        }
        $letter->setUpdatedBy( get_current_user_id() );
        if ( ! $this->repository->update( $letter ) ) {
            return [ 'success' => false, 'message' => 'خطا در ثبت تصمیم.' ];
        }

        $this->logAction( (int) $letter->getId(), $approved ? 'approve_outgoing' : 'reject_outgoing', $old, [ 'status' => $letter->getStatus(), 'comment' => $comment ] );

        if ( $approved && $letter->getReferenceNumber() ) {
            $original = $this->repository->findByNumber( (string) $letter->getReferenceNumber() );
            if ( $original && $original->getType() === 'incoming' && ! $original->getRepliedAt() ) {
                $this->recordIncomingReply( $original, 'پاسخ با نامه صادره شماره ' . $letter->getNumber(), (string) $letter->getNumber() );
            }
        }

        $creator = (int) $letter->getCreatedBy();
        if ( $creator > 0 && $creator !== get_current_user_id() ) {
            NotificationService::create(
                $creator,
                $approved ? NotificationService::TYPE_APPROVED : NotificationService::TYPE_REJECTED,
                $approved ? 'نامه صادره تأیید و ارسال شد' : 'نامه صادره رد شد',
                'موضوع: ' . $letter->getSubject() . ( $comment !== '' ? ' — ' . $comment : '' ),
                self::adminViewUrl( $letter )
            );
        }

        return [ 'success' => true, 'message' => $approved ? 'نامه تأیید و ارسال شد.' : 'نامه رد شد.' ];
    }

    /**
     * Manual status change (approve / reject / archive) for incoming and outgoing letters.
     */
    public function changeStatus( Correspondence $letter, string $status ): bool {
        $allowed = $letter->getType() === 'incoming'
            ? [ 'pending', 'approved', 'rejected', 'archived' ]
            : [ 'archived' ];
        if ( ! in_array( $status, $allowed, true ) || $letter->getType() === 'internal' ) {
            return false;
        }
        if ( $letter->getType() === 'outgoing' && $status === 'archived' && $letter->getStatus() !== 'approved' ) {
            return false;
        }
        $old = $letter->toArray();
        $letter->setStatus( $status );
        $letter->setUpdatedBy( get_current_user_id() );
        if ( ! $this->repository->update( $letter ) ) {
            return false;
        }
        $this->logAction( (int) $letter->getId(), 'status_' . $status, [ 'status' => $old['status'] ], [ 'status' => $status ] );
        if ( $letter->getType() === 'incoming' && ( $old['status'] ?? '' ) === 'draft' && $status !== 'draft' ) {
            $this->notifyLetterStakeholders( $letter, $this->repository->getCcRecipientIds( (int) $letter->getId() ), NotificationService::TYPE_NEW_LETTER, 'نامه وارده جدید' );
        }
        return true;
    }

    /**
     * Delete a draft physically, or void/cancel (ابطال) an officially registered letter
     * so secretariat register numbers and cross-references remain intact.
     *
     * @return string|false 'deleted', 'cancelled', or false on failure.
     */
    public function deleteLetter( Correspondence $letter ) {
        $id = (int) $letter->getId();
        if ( $letter->getStatus() === 'draft' ) {
            foreach ( $this->repository->getAttachments( $id ) as $attachment ) {
                AttachmentUploadService::deleteStoredFile( (string) $attachment->file_path );
            }
            $this->logAction( $id, 'delete', $letter->toArray(), null );
            return $this->repository->delete( $id ) ? 'deleted' : false;
        }

        $old = $letter->toArray();
        $letter->setStatus( 'cancelled' );
        $letter->setUpdatedBy( get_current_user_id() );
        if ( ! $this->repository->update( $letter ) ) {
            return false;
        }
        $this->logAction( $id, 'cancel', [ 'status' => $old['status'] ?? '' ], [ 'status' => 'cancelled' ] );
        return 'cancelled';
    }

    public function deleteAttachment( object $attachment ): bool {
        AttachmentUploadService::deleteStoredFile( (string) $attachment->file_path );
        $ok = $this->repository->deleteAttachment( (int) $attachment->id );
        if ( $ok ) {
            $this->logAction( (int) $attachment->correspondence_id, 'delete_attachment', [ 'file' => $attachment->file_name ], null );
        }
        return $ok;
    }

    /**
     * @return array<int, object>
     */
    public function getLetterComments( int $correspondence_id ): array {
        global $wpdb;
        $table = $wpdb->prefix . 'persian_oa_comments';
        $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE correspondence_id = %d ORDER BY created_at ASC", $correspondence_id ) );
        return is_array( $rows ) ? $rows : [];
    }

    /**
     * Latest rejection comment from audit log for a rejected outgoing letter.
     */
    public function getLatestRejectionComment( int $correspondenceId ): string {
        global $wpdb;
        $table = $wpdb->prefix . 'persian_oa_audit_log';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $raw = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT new_value FROM {$table} WHERE correspondence_id = %d AND action = 'reject_outgoing' ORDER BY id DESC LIMIT 1",
                $correspondenceId
            )
        );
        if ( ! $raw ) {
            return '';
        }
        $data = maybe_unserialize( $raw );
        return is_array( $data ) && ! empty( $data['comment'] ) ? (string) $data['comment'] : '';
    }

    /**
     * @return array<int, object>
     */
    public function getAuditLog( int $correspondence_id, int $limit = 12 ): array {
        global $wpdb;
        $table = $wpdb->prefix . 'persian_oa_audit_log';
        $rows  = $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM {$table} WHERE correspondence_id = %d ORDER BY created_at DESC LIMIT %d", $correspondence_id, $limit )
        );
        return is_array( $rows ) ? $rows : [];
    }

    /**
     * @return object|null
     */
    public function getPendingReferralForUser( int $correspondence_id, int $user_id ) {
        $all = $this->getPendingReferralsForUser( $correspondence_id, $user_id );
        return $all[0] ?? null;
    }

    /**
     * Return all pending referrals for a user on a given letter (newest first).
     *
     * @return array<int, object>
     */
    public function getPendingReferralsForUser( int $correspondence_id, int $user_id ): array {
        global $wpdb;
        $table = $wpdb->prefix . 'persian_oa_referrals';
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE correspondence_id = %d AND to_user = %d AND status = 'pending' ORDER BY id DESC",
                $correspondence_id,
                $user_id
            )
        );
        return is_array( $rows ) ? $rows : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function respondToReferral( int $referral_id, int $user_id, string $response ): array {
        global $wpdb;
        $clean_response = trim( sanitize_textarea_field( $response ) );
        if ( $clean_response === '' ) {
            return [ 'success' => false, 'message' => 'متن پاسخ ارجاع الزامی است.' ];
        }
        $table = $wpdb->prefix . 'persian_oa_referrals';
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $referral_id ) );
        if ( ! $row || (int) $row->to_user !== $user_id ) {
            return [ 'success' => false, 'message' => 'ارجاع یافت نشد.' ];
        }
        if ( (string) $row->status !== 'pending' ) {
            return [ 'success' => false, 'message' => 'به این ارجاع قبلاً پاسخ داده شده است.' ];
        }
        $ok = $wpdb->update(
            $table,
            [
                'status'        => 'responded',
                'response_text' => $clean_response,
                'responded_at'  => current_time( 'mysql' ),
            ],
            [ 'id' => $referral_id ]
        );
        if ( $ok === false ) {
            return [ 'success' => false, 'message' => 'خطا در ثبت پاسخ.' ];
        }
        $this->logAction( (int) $row->correspondence_id, 'referral_response', null, [ 'referral_id' => $referral_id, 'response' => $clean_response ] );
        $letter = $this->repository->findById( (int) $row->correspondence_id );
        if ( $letter ) {
            NotificationService::create(
                (int) $row->from_user,
                NotificationService::TYPE_REFERRAL,
                'پاسخ ارجاع',
                'به ارجاع نامه «' . $letter->getSubject() . '» پاسخ داده شد.',
                self::adminViewUrl( $letter )
            );
        }
        return [ 'success' => true ];
    }

    private function logAction($correspondenceId, $action, $oldValue, $newValue) {
        global $wpdb;
        $table = $wpdb->prefix . 'persian_oa_audit_log';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from $wpdb->prefix.
        $wpdb->insert($table, [
            'correspondence_id' => $correspondenceId,
            'user_id' => get_current_user_id(),
            'action' => $action,
            'old_value' => maybe_serialize($oldValue),
            'new_value' => maybe_serialize($newValue),
            'ip_address' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '',
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : ''
        ]);
    }
}
