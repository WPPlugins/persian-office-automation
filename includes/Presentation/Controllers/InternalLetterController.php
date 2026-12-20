<?php
/**
 * Internal Memos Controller
 * phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified in form handlers; GET used for display only and sanitized.
 * @package OfficeAutomation
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\DTO\InternalLetterDTO;
use PersianOfficeAutomation\Application\Services\AttachmentUploadService;
use PersianOfficeAutomation\Application\Services\CartableService;
use PersianOfficeAutomation\Application\Services\CorrespondenceService;
use PersianOfficeAutomation\Application\Services\LetterAccessService;
use PersianOfficeAutomation\Application\Services\ProtectedUploadService;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Common\UserDirectory;
use PersianOfficeAutomation\Infrastructure\Repository\CorrespondenceRepository;

class InternalLetterController {

    const PER_PAGE = 20;
    
    private $service;
    private $repository;
    
    public function __construct() {
        $this->repository = new CorrespondenceRepository();
        $this->service = new CorrespondenceService($this->repository);
    }

    public function renderList() {
        $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
        if ( $action === 'view' ) {
            if ( ! current_user_can( 'persian_oa_access' ) && ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html( 'شما مجوز دسترسی به این بخش را ندارید.' ), '', [ 'response' => 403 ] );
            }
            $this->renderView();
            return;
        }
        if ( ! current_user_can( 'persian_oa_view_letter' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html( 'شما مجوز دسترسی به این بخش را ندارید.' ), '', [ 'response' => 403 ] );
        }
        
        switch ( $action ) {
            case 'new':
                $this->renderCreate();
                break;
            case 'reply':
                $this->renderReply();
                break;
            case 'edit':
                $this->renderEditDraft();
                break;
            case 'view':
                $this->renderView();
                break;
            default:
                $this->renderInbox();
                break;
        }
    }
    
    private function verify_internal_list_get_nonce(): void {
        if ( isset( $_GET['persian_oa_list_nonce'] ) && $_GET['persian_oa_list_nonce'] !== '' ) {
            if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['persian_oa_list_nonce'] ) ), 'persian_oa_internal_list' ) ) {
                wp_die( esc_html__( 'Security check failed.', 'persian-office-automation' ), '', [ 'response' => 403 ] );
            }
        }
    }

    private function renderInbox() {
        $this->verify_internal_list_get_nonce();

        $activeTab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'inbox';
        if ( ! in_array( $activeTab, [ 'inbox', 'sent', 'drafts' ], true ) ) {
            $activeTab = 'inbox';
        }
        $search        = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $currentUserId = get_current_user_id();

        $total      = $this->repository->countInternal( $currentUserId, $activeTab, $search );
        $pagination = UIHelper::paginate( isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1, $total, self::PER_PAGE );
        $letters    = $this->repository->paginateInternal( $currentUserId, $activeTab, $search, self::PER_PAGE, $pagination['offset'] );
        $page_args  = array_filter( [
            'page'                  => 'persian-oa-internal',
            'tab'                   => $activeTab,
            's'                     => $search,
            'persian_oa_list_nonce' => wp_create_nonce( 'persian_oa_internal_list' ),
        ] );
        $draft_count = $this->repository->countInternal( $currentUserId, 'drafts', '' );

        $message = isset( $_GET['message'] ) ? sanitize_text_field( wp_unslash( $_GET['message'] ) ) : '';

        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/internal/list.php';
    }

    private function consumeFormFlash( int $user_id ): array {
        $errors = get_transient( 'persian_oa_internal_errors_' . $user_id );
        if ( $errors ) {
            delete_transient( 'persian_oa_internal_errors_' . $user_id );
        }
        $old = get_transient( 'persian_oa_internal_old_' . $user_id );
        if ( $old ) {
            delete_transient( 'persian_oa_internal_old_' . $user_id );
        }
        return [
            is_array( $errors ) ? $errors : [],
            is_array( $old ) ? $old : [],
        ];
    }

    private function redirectWithErrors( int $letter_id, int $reply_to_id, array $errors, array $old_input ): void {
        $user_id = get_current_user_id();
        set_transient( 'persian_oa_internal_errors_' . $user_id, $errors, 60 );
        set_transient( 'persian_oa_internal_old_' . $user_id, $old_input, 60 );
        if ( $letter_id > 0 ) {
            $args = [ 'page' => 'persian-oa-internal', 'action' => 'edit', 'id' => $letter_id ];
        } elseif ( $reply_to_id > 0 ) {
            $args = [ 'page' => 'persian-oa-internal', 'action' => 'reply', 'id' => $reply_to_id ];
        } else {
            $args = [ 'page' => 'persian-oa-internal', 'action' => 'new' ];
        }
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
        exit;
    }

    private function renderCreate() {
        if ( ! current_user_can( 'persian_oa_create_letter' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html( 'شما مجوز ایجاد مکاتبه داخلی ندارید.' ), '', [ 'response' => 403 ] );
        }
        list( $form_errors, $old ) = $this->consumeFormFlash( get_current_user_id() );
        $is_reply                 = false;
        $reply_to_id              = 0;
        $reply_original           = null;
        $editing_letter           = null;
        $prefill_recipient_id     = isset( $old['recipient_id'] ) ? (int) $old['recipient_id'] : 0;
        $prefill_cc_ids           = isset( $old['cc_recipients'] ) && is_array( $old['cc_recipients'] ) ? array_map( 'intval', $old['cc_recipients'] ) : [];
        $prefill_subject          = isset( $old['subject'] ) ? (string) $old['subject'] : '';
        $prefill_content          = isset( $old['content'] ) ? (string) $old['content'] : '';
        $prefill_priority         = isset( $old['priority'] ) ? (string) $old['priority'] : 'normal';
        $prefill_confidentiality  = isset( $old['confidentiality'] ) ? (string) $old['confidentiality'] : 'normal';
        $existing_attachments     = [];
        $users                    = UserDirectory::officeUsers();
        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/internal/create.php';
    }

    /**
     * Edit form for the current user's own draft.
     */
    private function renderEditDraft() {
        $id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
        $letter = $this->service->getInternalLetter( $id );
        if ( ! LetterAccessService::canEdit( $letter, get_current_user_id() ) ) {
            wp_die( esc_html( 'پیش‌نویس یافت نشد یا شما مجوز ویرایش آن را ندارید.' ) );
        }

        list( $form_errors, $old ) = $this->consumeFormFlash( get_current_user_id() );
        $is_reply                = false;
        $reply_to_id             = 0;
        $reply_original          = null;
        $editing_letter          = $letter;
        $prefill_recipient_id    = array_key_exists( 'recipient_id', $old ) ? (int) $old['recipient_id'] : (int) $letter->getPrimaryRecipient();
        $prefill_cc_ids          = isset( $old['cc_recipients'] ) && is_array( $old['cc_recipients'] ) ? array_map( 'intval', $old['cc_recipients'] ) : $this->service->getCcRecipientIds( $id );
        $prefill_subject         = array_key_exists( 'subject', $old ) ? (string) $old['subject'] : (string) $letter->getSubject();
        $prefill_content         = array_key_exists( 'content', $old ) ? (string) $old['content'] : (string) $letter->getContent();
        $prefill_priority        = array_key_exists( 'priority', $old ) ? (string) $old['priority'] : ( (string) $letter->getPriority() ?: 'normal' );
        $prefill_confidentiality = array_key_exists( 'confidentiality', $old ) ? (string) $old['confidentiality'] : ( (string) $letter->getConfidentiality() ?: 'normal' );
        $existing_attachments    = $this->service->getAttachments( $id );
        $users                   = UserDirectory::officeUsers();
        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/internal/create.php';
    }

    /**
     * Reply form for an existing internal letter.
     */
    private function renderReply() {
        $id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
        $letter = $this->service->getInternalLetter( $id );

        if ( ! $letter ) {
            wp_die( esc_html( 'نامه یافت نشد.' ) );
        }
        if ( in_array( (string) $letter->getStatus(), [ 'draft', 'cancelled' ], true ) ) {
            wp_die( esc_html( 'امکان پاسخ به پیش‌نویس یا نامه باطل‌شده وجود ندارد.' ) );
        }
        if ( ! $this->service->userCanReplyToInternal( $letter, get_current_user_id() ) ) {
            wp_die( esc_html( 'شما مجوز پاسخ به این نامه را ندارید.' ) );
        }

        list( $form_errors, $old ) = $this->consumeFormFlash( get_current_user_id() );
        $is_reply                = true;
        $reply_to_id             = (int) $letter->getId();
        $reply_original          = $letter;
        $editing_letter          = null;
        $prefill_recipient_id    = array_key_exists( 'recipient_id', $old ) ? (int) $old['recipient_id'] : (int) $letter->getCreatedBy();
        if ( $prefill_recipient_id === (int) get_current_user_id() ) {
            $prefill_recipient_id = 0;
        }
        $prefill_cc_ids  = isset( $old['cc_recipients'] ) && is_array( $old['cc_recipients'] ) ? array_map( 'intval', $old['cc_recipients'] ) : [];
        $orig_subject    = (string) $letter->getSubject();
        $default_subject = ( strpos( $orig_subject, 'پاسخ:' ) === 0 ) ? $orig_subject : ( 'پاسخ: ' . $orig_subject );
        $prefill_subject = array_key_exists( 'subject', $old ) ? (string) $old['subject'] : $default_subject;
        $prefill_content = array_key_exists( 'content', $old ) ? (string) $old['content'] : '';
        $priority_map = [
            'low'    => 'normal',
            'medium' => 'normal',
            'normal' => 'normal',
            'high'   => 'high',
            'urgent' => 'urgent',
        ];
        $prefill_priority        = array_key_exists( 'priority', $old ) ? (string) $old['priority'] : ( $priority_map[ (string) $letter->getPriority() ] ?? 'normal' );
        $prefill_confidentiality = array_key_exists( 'confidentiality', $old ) ? (string) $old['confidentiality'] : ( $letter->getConfidentiality() ?: 'normal' );
        $existing_attachments    = [];
        $users                   = UserDirectory::officeUsers();

        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/internal/create.php';
    }

    /**
     * Single-letter view. Access is decided by LetterAccessService, so plain links
     * (notifications, e-mail, calendar) work without a nonce.
     */
    private function renderView() {
        $id            = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
        $letter        = $this->service->getInternalLetter( $id );
        $currentUserId = get_current_user_id();

        if ( ! $letter ) {
            wp_die( esc_html( 'نامه یافت نشد.' ) );
        }
        if ( ! LetterAccessService::canView( $letter, $currentUserId ) ) {
            wp_die( 'شما مجوز مشاهده این نامه را ندارید.', '', [ 'response' => 403 ] );
        }

        if ( ! in_array( (string) $letter->getStatus(), [ 'draft', 'cancelled' ], true ) ) {
            if ( (int) $letter->getPrimaryRecipient() === $currentUserId && $letter->getStatus() !== 'read' ) {
                $letter->setStatus( 'read' );
                $this->repository->update( $letter );
            }
            if ( in_array( $currentUserId, $this->service->getCcRecipientIds( $id ), true ) ) {
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table from prefix.
                $wpdb->update(
                    $wpdb->prefix . 'persian_oa_cc_recipients',
                    [ 'is_read' => 1, 'read_at' => current_time( 'mysql' ) ],
                    [ 'correspondence_id' => $id, 'user_id' => $currentUserId ]
                );
            }
            if ( LetterAccessService::isStakeholder( $letter, $currentUserId ) ) {
                CartableService::markAsRead( $id, $currentUserId );
            }
        }

        $attachments      = $this->service->getAttachments( $id );
        $reply_letter     = $letter->getReplyNumber() ? $this->service->findLetterByNumber( $letter->getReplyNumber() ) : null;
        if ( $reply_letter && ! LetterAccessService::canView( $reply_letter, $currentUserId ) ) {
            $reply_letter = null;
        }
        $reference_letter = $letter->getReferenceNumber() ? $this->service->findLetterByNumber( (string) $letter->getReferenceNumber() ) : null;
        if ( $reference_letter && ! LetterAccessService::canView( $reference_letter, $currentUserId ) ) {
            $reference_letter = null;
        }

        $letter_comments  = $this->service->getLetterComments( $id );
        $letter_audit     = $this->service->getAuditLog( $id );
        $pending_referrals = $this->service->getPendingReferralsForUser( $id, $currentUserId );
        $pending_referral  = $pending_referrals[0] ?? null;
        $referrals        = $this->service->getReferrals( $id );
        $can_refer        = LetterAccessService::canRefer( $letter, $currentUserId );
        $can_delete       = LetterAccessService::canDelete( $letter, $currentUserId );
        $can_edit_draft   = LetterAccessService::canEdit( $letter, $currentUserId );
        $view_message     = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';
        $view_page        = 'persian-oa-internal';

        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/internal/view.php';
    }

    public function handleCreate() {
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'persian_oa_create_internal_letter_nonce')) {
            wp_die('امنیت فرم تایید نشد.');
        }

        if ( ! is_user_logged_in() ) {
            wp_die( esc_html( 'لطفاً وارد شوید.' ), '', [ 'response' => 403 ] );
        }

        $user_id     = get_current_user_id();
        $letter_id   = isset( $_POST['letter_id'] ) ? absint( $_POST['letter_id'] ) : 0;
        $reply_to_id = isset( $_POST['reply_to_id'] ) ? absint( wp_unslash( $_POST['reply_to_id'] ) ) : 0;
        $reference_number = '';

        if ( $letter_id ) {
            $existing = $this->service->getInternalLetter( $letter_id );
            if ( ! LetterAccessService::canEdit( $existing, $user_id ) ) {
                wp_die( esc_html( 'پیش‌نویس یافت نشد یا شما مجوز ویرایش آن را ندارید.' ), '', [ 'response' => 403 ] );
            }
        } elseif ( $reply_to_id ) {
            if ( ! current_user_can( 'persian_oa_view_letter' ) && ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html( 'شما مجوز پاسخ به این نامه را ندارید.' ), '', [ 'response' => 403 ] );
            }
            $original = $this->service->getInternalLetter( $reply_to_id );
            if ( ! $original ) {
                wp_die( esc_html( 'نامه اصلی برای پاسخ یافت نشد.' ) );
            }
            if ( in_array( (string) $original->getStatus(), [ 'draft', 'cancelled' ], true ) ) {
                wp_die( esc_html( 'امکان پاسخ به پیش‌نویس یا نامه باطل‌شده وجود ندارد.' ) );
            }
            if ( ! $this->service->userCanReplyToInternal( $original, $user_id ) ) {
                wp_die( esc_html( 'شما مجوز پاسخ به این نامه را ندارید.' ), '', [ 'response' => 403 ] );
            }
            $reference_number = (string) $original->getNumber();
        } elseif ( ! current_user_can( 'persian_oa_create_letter' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html( 'شما مجوز ایجاد مکاتبه داخلی ندارید.' ), '', [ 'response' => 403 ] );
        }

        $submit_action = isset( $_POST['submit_action'] ) && $_POST['submit_action'] === 'draft' ? 'draft' : 'send';
        $recipient     = UserDirectory::filterOfficeIds( [ isset( $_POST['recipient_id'] ) ? absint( $_POST['recipient_id'] ) : 0 ] );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- IDs cast in filterOfficeIds().
        $cc            = isset( $_POST['cc_recipients'] ) && is_array( $_POST['cc_recipients'] ) ? UserDirectory::filterOfficeIds( wp_unslash( $_POST['cc_recipients'] ) ) : [];

        $data = [
            'recipient_id'     => $recipient[0] ?? 0,
            'priority'         => isset( $_POST['priority'] ) ? sanitize_key( wp_unslash( $_POST['priority'] ) ) : 'normal',
            'confidentiality'  => isset( $_POST['confidentiality'] ) ? sanitize_key( wp_unslash( $_POST['confidentiality'] ) ) : 'normal',
            'cc_recipients'    => array_values( array_diff( $cc, $recipient ) ),
            'subject'          => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
            'content'          => isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '',
            'reply_to_id'      => $reply_to_id,
            'reference_number' => $reference_number,
            'status'           => $submit_action === 'draft' ? 'draft' : 'sent',
            'letter_number'    => $letter_id ? '' : $this->service->generateNextInternalNumber( 'INT-' ),
            'letter_date'      => JalaliDate::today(),
        ];

        $dto    = InternalLetterDTO::fromRequest( $data );
        $upload = AttachmentUploadService::fromRequest( 'attachments', ProtectedUploadService::CONTEXT_LETTERS );
        if ( $upload['error'] !== '' ) {
            $this->redirectWithErrors( $letter_id, $reply_to_id, [ 'attachments' => $upload['error'] ], $data );
        }
        $dto->attachments = $upload['attachments'];

        $result = $letter_id ? $this->service->updateInternalDraft( $letter_id, $dto ) : $this->service->createInternalLetter( $dto );

        if ( empty( $result['success'] ) ) {
            AttachmentUploadService::deleteStoredFiles( $upload['attachments'] );
            $errors = ! empty( $result['errors'] ) && is_array( $result['errors'] )
                ? $result['errors']
                : [ 'general' => 'خطا در ذخیره مکاتبه داخلی.' ];
            $this->redirectWithErrors( $letter_id, $reply_to_id, $errors, $data );
        }

        if ( $submit_action === 'draft' ) {
            $message = 'draft_saved';
        } elseif ( $reply_to_id ) {
            $message = 'reply_sent';
        } else {
            $message = 'success';
        }
        wp_safe_redirect( add_query_arg(
            [
                'page'                  => 'persian-oa-internal',
                'tab'                   => $submit_action === 'draft' ? 'drafts' : 'sent',
                'message'               => $message,
                'persian_oa_list_nonce' => wp_create_nonce( 'persian_oa_internal_list' ),
            ],
            admin_url( 'admin.php' )
        ) );
        exit;
    }
}
