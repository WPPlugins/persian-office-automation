<?php
/**
 * Incoming Letter Controller
 * phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified in form handlers; GET used for display only and sanitized.
 * @package OfficeAutomation
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\DTO\IncomingLetterDTO;
use PersianOfficeAutomation\Application\Services\AttachmentUploadService;
use PersianOfficeAutomation\Application\Services\CorrespondenceService;
use PersianOfficeAutomation\Application\Services\CartableService;
use PersianOfficeAutomation\Application\Services\LetterAccessService;
use PersianOfficeAutomation\Application\Services\ProtectedUploadService;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Common\UserDirectory;
use PersianOfficeAutomation\Infrastructure\Repository\CorrespondenceRepository;

class IncomingLetterController {

    const PER_PAGE = 20;
    
    private $service;
    
    public function __construct() {
        $repository = new CorrespondenceRepository();
        $this->service = new CorrespondenceService($repository);
    }
    
    /**
     * Handle form submission
     */
    public function handleSubmit() {
        if (!isset($_POST['persian_oa_incoming_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['persian_oa_incoming_nonce'])), 'persian_oa_save_incoming_letter')) {
            wp_die('امنیت فرم تایید نشد.');
        }

        $letter_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
        $user_id   = get_current_user_id();

        if ( $letter_id ) {
            $existing = $this->service->getIncomingLetter( $letter_id );
            if ( ! LetterAccessService::canEdit( $existing, $user_id ) ) {
                wp_die( 'شما مجوز ویرایش این نامه را ندارید.' );
            }
        } elseif ( ! current_user_can( 'persian_oa_create_letter' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( 'شما مجوز ایجاد نامه ندارید.' );
        }

        $upload = AttachmentUploadService::fromRequest( 'attachments', ProtectedUploadService::CONTEXT_LETTERS );
        if ( $upload['error'] !== '' ) {
            $this->redirectWithErrors( $letter_id, [ 'attachments' => $upload['error'] ] );
        }
        
        $data = [
            'id' => $letter_id ?: null,
            'number' => isset($_POST['number']) ? sanitize_text_field(wp_unslash($_POST['number'])) : '',
            'reference_number' => isset($_POST['reference_number']) ? sanitize_text_field(wp_unslash($_POST['reference_number'])) : '',
            'subject' => isset($_POST['subject']) ? sanitize_text_field(wp_unslash($_POST['subject'])) : '',
            'description' => isset($_POST['description']) ? sanitize_textarea_field(wp_unslash($_POST['description'])) : '',
            'content' => isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '',
            'sender' => isset($_POST['sender']) ? sanitize_text_field(wp_unslash($_POST['sender'])) : '',
            'sender_department' => isset($_POST['sender_department']) ? sanitize_text_field(wp_unslash($_POST['sender_department'])) : '',
            'sender_phone' => isset($_POST['sender_phone']) ? sanitize_text_field(wp_unslash($_POST['sender_phone'])) : '',
            'sender_email' => isset($_POST['sender_email']) ? sanitize_email(wp_unslash($_POST['sender_email'])) : '',
            'category' => isset($_POST['category']) ? sanitize_text_field(wp_unslash($_POST['category'])) : '',
            'priority' => isset($_POST['priority']) ? sanitize_text_field(wp_unslash($_POST['priority'])) : 'medium',
            'confidentiality' => isset($_POST['confidentiality']) ? sanitize_text_field(wp_unslash($_POST['confidentiality'])) : 'normal',
            'status' => isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : 'draft',
            'letter_date' => isset($_POST['letter_date']) ? sanitize_text_field(wp_unslash($_POST['letter_date'])) : '',
            'letter_date_gregorian' => isset($_POST['letter_date_gregorian']) ? sanitize_text_field(wp_unslash($_POST['letter_date_gregorian'])) : '',
            'received_at' => isset($_POST['received_at']) ? sanitize_text_field(wp_unslash($_POST['received_at'])) : '',
            'received_at_gregorian' => isset($_POST['received_at_gregorian']) ? sanitize_text_field(wp_unslash($_POST['received_at_gregorian'])) : '',
            'deadline' => isset($_POST['deadline']) ? sanitize_text_field(wp_unslash($_POST['deadline'])) : '',
            'deadline_gregorian' => isset($_POST['deadline_gregorian']) ? sanitize_text_field(wp_unslash($_POST['deadline_gregorian'])) : '',
            'archive_code' => isset($_POST['archive_code']) ? sanitize_text_field(wp_unslash($_POST['archive_code'])) : '',
            'physical_location' => isset($_POST['physical_location']) ? sanitize_text_field(wp_unslash($_POST['physical_location'])) : '',
            'shelf_folder' => isset($_POST['shelf_folder']) ? sanitize_text_field(wp_unslash($_POST['shelf_folder'])) : '',
            'primary_recipient' => isset($_POST['primary_recipient']) ? absint($_POST['primary_recipient']) : null,
            'cc_recipients' => isset($_POST['cc_recipients']) && is_array($_POST['cc_recipients']) ? UserDirectory::filterOfficeIds( wp_unslash( $_POST['cc_recipients'] ) ) : [], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- IDs cast in filterOfficeIds().
            'instruction' => isset($_POST['instruction']) ? sanitize_textarea_field(wp_unslash($_POST['instruction'])) : '',
            'tags' => isset($_POST['tags']) ? sanitize_text_field(wp_unslash($_POST['tags'])) : '',
            'keywords' => isset($_POST['keywords']) ? sanitize_text_field(wp_unslash($_POST['keywords'])) : '',
            'notes' => isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash($_POST['notes'])) : ''
        ];
        $dto = IncomingLetterDTO::fromRequest($data);
        $dto->attachments = $upload['attachments'];
        
        $result = $letter_id ? $this->service->updateIncomingLetter( $dto ) : $this->service->createIncomingLetter( $dto );

        if ( empty( $result['success'] ) ) {
            AttachmentUploadService::deleteStoredFiles( $upload['attachments'] );
            $this->redirectWithErrors( $letter_id, (array) ( $result['errors'] ?? [] ) );
        }

        wp_safe_redirect( add_query_arg( [
            'page'                  => 'persian-oa-incoming-letters',
            'message'               => 'success',
            'persian_oa_list_nonce' => wp_create_nonce( 'persian_oa_incoming_list' ),
        ], admin_url( 'admin.php' ) ) );
        exit;
    }

    /**
     * @param array<string, string> $errors
     */
    private function redirectWithErrors( int $letter_id, array $errors ): void {
        set_transient( 'persian_oa_form_errors_' . get_current_user_id(), $errors, 60 );
        $args = [ 'page' => 'persian-oa-incoming-letters', 'error' => '1' ];
        if ( $letter_id ) {
            $args['action'] = 'edit';
            $args['id']     = $letter_id;
        } else {
            $args['action'] = 'new';
        }
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
        exit;
    }

    /**
     * Refer a letter (any type) to one or more colleagues.
     */
    public function handleReferral() {
        if (!isset($_POST['persian_oa_referral_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['persian_oa_referral_nonce'])), 'persian_oa_save_referral')) {
            wp_die('امنیت فرم تایید نشد.');
        }

        $letter_id = isset( $_POST['correspondence_id'] ) ? absint( $_POST['correspondence_id'] ) : 0;
        $letter    = ( new CorrespondenceRepository() )->findById( $letter_id );
        if ( ! LetterAccessService::canRefer( $letter, get_current_user_id() ) ) {
            wp_die( 'شما مجوز ارجاع این نامه را ندارید.' );
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- IDs cast in filterOfficeIds().
        $to_users = isset( $_POST['to_users'] ) && is_array( $_POST['to_users'] ) ? UserDirectory::filterOfficeIds( wp_unslash( $_POST['to_users'] ) ) : [];
        $action   = isset( $_POST['referral_action'] ) ? sanitize_key( wp_unslash( $_POST['referral_action'] ) ) : '';
        $message  = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
        $deadline = isset( $_POST['deadline_gregorian'] ) ? sanitize_text_field( wp_unslash( $_POST['deadline_gregorian'] ) ) : '';
        $deadline = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $deadline ) ? $deadline : '';

        $result = $this->service->referLetter( $letter, $to_users, $action, $message, $deadline );
        if ( empty( $result['success'] ) ) {
            wp_die( esc_html( $result['message'] ) );
        }

        wp_safe_redirect( add_query_arg( 'message', 'referred', admin_url( CorrespondenceService::adminViewUrl( $letter ) ) ) );
        exit;
    }

    /**
     * List/filter GET must include a valid nonce when any filter or flash parameter is present.
     */
    private function verify_incoming_list_get_nonce(): void {
        if ( isset( $_GET['persian_oa_list_nonce'] ) ) {
            if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['persian_oa_list_nonce'] ) ), 'persian_oa_incoming_list' ) ) {
                wp_die( esc_html__( 'Security check failed.', 'persian-office-automation' ), '', [ 'response' => 403 ] );
            }
            return;
        }
        if (
            ( isset( $_GET['message'] ) && $_GET['message'] !== '' )
            || ( isset( $_GET['status'] ) && $_GET['status'] !== '' )
            || ( isset( $_GET['s'] ) && (string) $_GET['s'] !== '' )
            || ( isset( $_GET['priority'] ) && $_GET['priority'] !== '' )
        ) {
            wp_die( esc_html__( 'Security check failed.', 'persian-office-automation' ), '', [ 'response' => 403 ] );
        }
    }

    /**
     * Incoming letters list (nonce verified here; view has no raw $_GET reads).
     */
    public function renderList(): void {
        if ( ! current_user_can( 'persian_oa_view_letter' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'persian-office-automation' ), '', [ 'response' => 403 ] );
        }
        $this->verify_incoming_list_get_nonce();

        $incoming_message         = isset( $_GET['message'] ) ? sanitize_text_field( wp_unslash( $_GET['message'] ) ) : '';
        $incoming_status_filter   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
        $incoming_search_value    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $incoming_priority_filter = isset( $_GET['priority'] ) ? sanitize_key( wp_unslash( $_GET['priority'] ) ) : '';
        $requested_page           = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;

        $filters = [
            'status'   => in_array( $incoming_status_filter, [ 'draft', 'pending', 'approved', 'rejected', 'archived' ], true ) ? $incoming_status_filter : '',
            'priority' => in_array( $incoming_priority_filter, [ 'low', 'medium', 'high', 'urgent' ], true ) ? $incoming_priority_filter : '',
            'search'   => $incoming_search_value,
        ];
        if ( ! LetterAccessService::isSupervisor( get_current_user_id() ) ) {
            $filters['exclude_confidential_for'] = get_current_user_id();
        }

        $repository  = new CorrespondenceRepository();
        $total       = $repository->countByTypeFiltered( 'incoming', $filters );
        $pagination  = UIHelper::paginate( $requested_page, $total, self::PER_PAGE );
        $letters     = $repository->paginateByType( 'incoming', $filters, self::PER_PAGE, $pagination['offset'] );
        $page_args   = array_filter( [
            'page'                  => 'persian-oa-incoming-letters',
            'status'                => $filters['status'],
            'priority'              => $filters['priority'],
            's'                     => $incoming_search_value,
            'persian_oa_list_nonce' => wp_create_nonce( 'persian_oa_incoming_list' ),
        ] );
        $current_user_id = get_current_user_id();

        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/incoming.php';
    }

    /**
     * Render the register form (new / edit) or the read-only view.
     */
    public function renderForm() {
        $letter_id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
        $get_action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
        $user_id    = get_current_user_id();
        $letter     = $letter_id ? $this->service->getIncomingLetter( $letter_id ) : null;

        if ( $letter_id && ! $letter ) {
            wp_die( 'نامه مورد نظر یافت نشد.' );
        }

        if ( $letter && ( $get_action === 'view' || ! LetterAccessService::canEdit( $letter, $user_id ) ) ) {
            $this->renderView( $letter );
            return;
        }

        if ( ! $letter && ! current_user_can( 'persian_oa_create_letter' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( 'شما مجوز ایجاد نامه ندارید.' );
        }

        $cc_recipients = $letter ? $this->service->getCcRecipientIds( $letter_id ) : [];
        $attachments   = $letter ? $this->service->getAttachments( $letter_id ) : [];

        $errors = get_transient( 'persian_oa_form_errors_' . $user_id );
        if ( $errors ) {
            delete_transient( 'persian_oa_form_errors_' . $user_id );
        }
        if ( ! is_array( $errors ) ) {
            $errors = [];
        }

        $next_number = $letter ? '' : $this->service->generateNextIncomingNumber( 'IN-' );
        $users       = UserDirectory::officeUsers();

        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/incoming-form.php';
    }

    private function renderView( $letter ): void {
        $user_id   = get_current_user_id();
        $letter_id = (int) $letter->getId();
        if ( ! LetterAccessService::canView( $letter, $user_id ) ) {
            wp_die( 'شما مجوز مشاهده این نامه را ندارید.', '', [ 'response' => 403 ] );
        }

        if ( LetterAccessService::isStakeholder( $letter, $user_id ) ) {
            CartableService::markAsRead( $letter_id, $user_id );
        }

        $cc_recipients    = $this->service->getCcRecipientIds( $letter_id );
        $attachments      = $this->service->getAttachments( $letter_id );
        $referrals        = $this->service->getReferrals( $letter_id );
        $letter_comments  = $this->service->getLetterComments( $letter_id );
        $letter_audit     = $this->service->getAuditLog( $letter_id );
        $pending_referral = $this->service->getPendingReferralForUser( $letter_id, $user_id );
        $view_page        = 'persian-oa-incoming-letters';
        $view_message     = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';
        $can_edit         = LetterAccessService::canEdit( $letter, $user_id );
        $can_delete       = LetterAccessService::canDelete( $letter, $user_id );
        $can_refer        = LetterAccessService::canRefer( $letter, $user_id );
        $can_reply        = LetterAccessService::canRecordReply( $letter, $user_id );

        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/incoming-view.php';
    }

    public function handleLetterComment() {
        if ( ! isset( $_POST['persian_oa_letter_comment_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['persian_oa_letter_comment_nonce'] ) ), 'persian_oa_letter_comment' ) ) {
            wp_die( 'امنیت فرم تایید نشد.' );
        }
        $id      = isset( $_POST['correspondence_id'] ) ? absint( $_POST['correspondence_id'] ) : 0;
        $comment = isset( $_POST['comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['comment'] ) ) : '';
        $letter  = ( new CorrespondenceRepository() )->findById( $id );
        if ( ! LetterAccessService::canView( $letter, get_current_user_id() ) ) {
            wp_die( 'شما مجوز ثبت نظر روی این نامه را ندارید.' );
        }
        if ( $comment !== '' ) {
            $parent_id  = isset( $_POST['parent_id'] ) ? absint( $_POST['parent_id'] ) : 0;
            $is_private = ! empty( $_POST['is_private'] ) ? 1 : 0;
            $this->service->addLetterComment( $id, get_current_user_id(), $comment, $is_private, $parent_id );
        }
        wp_safe_redirect( admin_url( CorrespondenceService::adminViewUrl( $letter ) ) );
        exit;
    }

    public function handleReferralResponse() {
        if ( ! isset( $_POST['persian_oa_referral_response_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['persian_oa_referral_response_nonce'] ) ), 'persian_oa_referral_response' ) ) {
            wp_die( 'امنیت فرم تایید نشد.' );
        }
        if ( ! is_user_logged_in() ) {
            wp_die( 'لطفاً وارد شوید.' );
        }
        $referral_id = isset( $_POST['referral_id'] ) ? absint( $_POST['referral_id'] ) : 0;
        $letter_id   = isset( $_POST['correspondence_id'] ) ? absint( $_POST['correspondence_id'] ) : 0;
        $text        = isset( $_POST['response_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['response_text'] ) ) : '';
        $this->service->respondToReferral( $referral_id, get_current_user_id(), $text );
        $letter = ( new CorrespondenceRepository() )->findById( $letter_id );
        wp_safe_redirect( $letter ? admin_url( CorrespondenceService::adminViewUrl( $letter ) ) : admin_url( 'admin.php?page=persian-oa-cartable-inbox' ) );
        exit;
    }
}
