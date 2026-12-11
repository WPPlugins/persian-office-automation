<?php
/**
 * Outgoing Letter Controller
 * phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified in form handlers; GET used for display only and sanitized.
 * @package OfficeAutomation
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\DTO\OutgoingLetterDTO;
use PersianOfficeAutomation\Application\Services\AttachmentUploadService;
use PersianOfficeAutomation\Application\Services\CartableService;
use PersianOfficeAutomation\Application\Services\CorrespondenceService;
use PersianOfficeAutomation\Application\Services\LetterAccessService;
use PersianOfficeAutomation\Application\Services\ProtectedUploadService;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Common\UserDirectory;
use PersianOfficeAutomation\Infrastructure\Repository\CorrespondenceRepository;

class OutgoingLetterController {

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
        if (!isset($_POST['persian_oa_outgoing_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['persian_oa_outgoing_nonce'])), 'persian_oa_save_outgoing_letter')) {
            wp_die('امنیت فرم تایید نشد.');
        }

        $letter_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
        if ( $letter_id ) {
            $existing = $this->service->getOutgoingLetter( $letter_id );
            if ( ! LetterAccessService::canEdit( $existing, get_current_user_id() ) ) {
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
            'letter_number' => isset($_POST['letter_number']) ? sanitize_text_field(wp_unslash($_POST['letter_number'])) : '',
            'letter_date' => isset($_POST['letter_date']) ? sanitize_text_field(wp_unslash($_POST['letter_date'])) : '',
            'letter_date_gregorian' => isset($_POST['letter_date_gregorian']) ? sanitize_text_field(wp_unslash($_POST['letter_date_gregorian'])) : '',
            'recipient' => isset($_POST['recipient']) ? sanitize_text_field(wp_unslash($_POST['recipient'])) : '',
            'signer' => isset($_POST['signer']) ? absint($_POST['signer']) : 0,
            'subject' => isset($_POST['subject']) ? sanitize_text_field(wp_unslash($_POST['subject'])) : '',
            'content' => isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '',
            'priority' => isset($_POST['priority']) ? sanitize_text_field(wp_unslash($_POST['priority'])) : 'normal',
            'confidentiality' => isset($_POST['confidentiality']) ? sanitize_key(wp_unslash($_POST['confidentiality'])) : 'normal',
            'notes' => isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash($_POST['notes'])) : '',
            'reference_number' => isset( $_POST['reference_number'] ) ? sanitize_text_field( wp_unslash( $_POST['reference_number'] ) ) : '',
            'cc_recipients' => isset( $_POST['cc_recipients'] ) && is_array( $_POST['cc_recipients'] ) ? UserDirectory::filterOfficeIds( wp_unslash( $_POST['cc_recipients'] ) ) : [], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- IDs cast in filterOfficeIds().
            'delivery_method' => isset( $_POST['delivery_method'] ) ? sanitize_key( wp_unslash( $_POST['delivery_method'] ) ) : '',
            'sent_at' => isset( $_POST['sent_at'] ) ? sanitize_text_field( wp_unslash( $_POST['sent_at'] ) ) : '',
            'sent_at_gregorian' => isset( $_POST['sent_at_gregorian'] ) ? sanitize_text_field( wp_unslash( $_POST['sent_at_gregorian'] ) ) : '',
            'status' => isset( $_POST['submit_approval'] ) ? 'pending' : 'draft',
        ];
        $dto = OutgoingLetterDTO::fromRequest($data);
        $dto->attachments = $upload['attachments'];

        $result = $letter_id ? $this->service->updateOutgoingLetter( $dto ) : $this->service->createOutgoingLetter( $dto );
        if ( empty( $result['success'] ) ) {
            AttachmentUploadService::deleteStoredFiles( $upload['attachments'] );
            $this->redirectWithErrors( $letter_id, (array) ( $result['errors'] ?? [] ) );
        }

        wp_safe_redirect( add_query_arg( [
            'page'                  => 'persian-oa-outgoing',
            'message'               => 'success',
            'persian_oa_list_nonce' => wp_create_nonce( 'persian_oa_outgoing_list' ),
        ], admin_url( 'admin.php' ) ) );
        exit;
    }

    /**
     * @param array<string, string> $errors
     */
    private function redirectWithErrors( int $letter_id, array $errors ): void {
        set_transient( 'persian_oa_outgoing_errors_' . get_current_user_id(), $errors, 60 );
        $args = [ 'page' => 'persian-oa-outgoing', 'error' => '1', 'action' => $letter_id ? 'edit' : 'new' ];
        if ( $letter_id ) {
            $args['id'] = $letter_id;
        }
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
        exit;
    }
    
    /**
     * List/filter GET must include a valid nonce when any filter or flash parameter is present.
     */
    private function verify_outgoing_list_get_nonce(): void {
        if ( isset( $_GET['persian_oa_list_nonce'] ) ) {
            if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['persian_oa_list_nonce'] ) ), 'persian_oa_outgoing_list' ) ) {
                wp_die( esc_html__( 'Security check failed.', 'persian-office-automation' ), '', [ 'response' => 403 ] );
            }
            return;
        }
        if (
            ( isset( $_GET['message'] ) && $_GET['message'] !== '' )
            || ( isset( $_GET['status'] ) && $_GET['status'] !== '' )
            || ( isset( $_GET['s'] ) && (string) $_GET['s'] !== '' )
        ) {
            wp_die( esc_html__( 'Security check failed.', 'persian-office-automation' ), '', [ 'response' => 403 ] );
        }
    }

    /**
     * Render list view (nonce verified here; template has no raw $_GET reads).
     */
    public function renderList(): void {
        if ( ! current_user_can( 'persian_oa_view_letter' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'persian-office-automation' ), '', [ 'response' => 403 ] );
        }
        $this->verify_outgoing_list_get_nonce();

        $outgoing_message = isset( $_GET['message'] ) ? sanitize_text_field( wp_unslash( $_GET['message'] ) ) : '';
        $outgoing_status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
        $outgoing_search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $requested_page   = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;

        $filters = [
            'status' => in_array( $outgoing_status, [ 'draft', 'pending', 'approved', 'rejected', 'archived' ], true ) ? $outgoing_status : '',
            'search' => $outgoing_search,
        ];
        if ( ! LetterAccessService::isSupervisor( get_current_user_id() ) ) {
            $filters['exclude_confidential_for'] = get_current_user_id();
        }

        $repository    = new CorrespondenceRepository();
        $total         = $repository->countByTypeFiltered( 'outgoing', $filters );
        $pagination    = UIHelper::paginate( $requested_page, $total, self::PER_PAGE );
        $letters       = $repository->paginateByType( 'outgoing', $filters, self::PER_PAGE, $pagination['offset'] );
        $status_counts = [];
        foreach ( [ 'draft', 'pending', 'approved', 'rejected' ] as $status_key ) {
            $status_counts[ $status_key ] = (int) $repository->countByStatus( 'outgoing', $status_key );
        }
        $page_args = array_filter( [
            'page'                  => 'persian-oa-outgoing',
            'status'                => $filters['status'],
            's'                     => $outgoing_search,
            'persian_oa_list_nonce' => wp_create_nonce( 'persian_oa_outgoing_list' ),
        ] );
        $current_user_id = get_current_user_id();

        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/outgoing.php';
    }
    
    /**
     * Render Form View (new, edit, or view)
     */
    public function renderForm() {
        $letter_id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
        $get_action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
        $user_id    = get_current_user_id();
        $letter     = $letter_id ? $this->service->getOutgoingLetter( $letter_id ) : null;

        if ( $letter_id && ! $letter ) {
            wp_die( 'نامه مورد نظر یافت نشد.' );
        }

        $editable = $letter && LetterAccessService::canEdit( $letter, $user_id ) && $letter->getStatus() !== 'approved';
        if ( $letter && ( $get_action === 'view' || ! $editable ) ) {
            $this->renderView( $letter );
            return;
        }

        if ( ! $letter && ! current_user_can( 'persian_oa_create_letter' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( 'شما مجوز ایجاد نامه ندارید.' );
        }

        $attachments   = $letter ? $this->service->getAttachments( $letter_id ) : [];
        $cc_recipients = $letter ? $this->service->getCcRecipientIds( $letter_id ) : [];
        $next_number   = $letter ? '' : $this->service->generateNextOutgoingNumber( 'OUT-' );
        $users         = UserDirectory::officeUsers();

        // Reply to an incoming letter: prefill recipient, subject and reference.
        $reply_source = null;
        $reply_to     = isset( $_GET['reply_to'] ) ? absint( $_GET['reply_to'] ) : 0;
        if ( ! $letter && $reply_to ) {
            $candidate = $this->service->getIncomingLetter( $reply_to );
            if ( LetterAccessService::canView( $candidate, $user_id ) ) {
                $reply_source = $candidate;
            }
        }

        $errors = get_transient( 'persian_oa_outgoing_errors_' . $user_id );
        if ( $errors ) {
            delete_transient( 'persian_oa_outgoing_errors_' . $user_id );
        }
        if ( ! is_array( $errors ) ) {
            $errors = [];
        }

        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/outgoing-form.php';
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

        $attachments      = $this->service->getAttachments( $letter_id );
        $cc_recipients    = $this->service->getCcRecipientIds( $letter_id );
        $referrals        = $this->service->getReferrals( $letter_id );
        $letter_comments  = $this->service->getLetterComments( $letter_id );
        $letter_audit     = $this->service->getAuditLog( $letter_id );
        $pending_referral = $this->service->getPendingReferralForUser( $letter_id, $user_id );
        $view_page        = 'persian-oa-outgoing';
        $view_message     = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';
        $can_edit         = LetterAccessService::canEdit( $letter, $user_id ) && $letter->getStatus() !== 'approved';
        $can_delete       = LetterAccessService::canDelete( $letter, $user_id );
        $can_refer        = LetterAccessService::canRefer( $letter, $user_id );
        $can_approve      = LetterAccessService::canApproveOutgoing( $letter, $user_id ) && $letter->getStatus() === 'pending';
        $can_archive      = LetterAccessService::canEdit( $letter, $user_id ) && $letter->getStatus() === 'approved';

        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/outgoing-view.php';
    }
}
