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
use PersianOfficeAutomation\Application\Services\SecretariatService;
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

        $data = [
            'id' => $letter_id ?: null,
            'secretariat_id' => isset( $_POST['secretariat_id'] ) ? absint( $_POST['secretariat_id'] ) : 0,
            'letter_number' => isset($_POST['letter_number']) ? sanitize_text_field(wp_unslash($_POST['letter_number'])) : '',
            'letter_date' => isset($_POST['letter_date']) ? sanitize_text_field(wp_unslash($_POST['letter_date'])) : '',
            'letter_date_gregorian' => isset($_POST['letter_date_gregorian']) ? sanitize_text_field(wp_unslash($_POST['letter_date_gregorian'])) : '',
            'recipient' => isset($_POST['recipient']) ? sanitize_text_field(wp_unslash($_POST['recipient'])) : '',
            'signer' => ( ! empty( $_POST['signer'] ) && ! empty( UserDirectory::filterOfficeIds( [ absint( $_POST['signer'] ) ] ) ) ) ? absint( $_POST['signer'] ) : 0,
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

        $upload = AttachmentUploadService::fromRequest( 'attachments', ProtectedUploadService::CONTEXT_LETTERS );
        if ( $upload['error'] !== '' ) {
            $this->redirectWithErrors( $letter_id, [ 'attachments' => $upload['error'] ], $data );
        }

        $dto = OutgoingLetterDTO::fromRequest($data);
        $dto->attachments = $upload['attachments'];

        $result = $letter_id ? $this->service->updateOutgoingLetter( $dto ) : $this->service->createOutgoingLetter( $dto );
        if ( empty( $result['success'] ) ) {
            AttachmentUploadService::deleteStoredFiles( $upload['attachments'] );
            $this->redirectWithErrors( $letter_id, (array) ( $result['errors'] ?? [] ), $data );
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
     * @param array<string, mixed>  $old_input
     */
    private function redirectWithErrors( int $letter_id, array $errors, array $old_input = [] ): void {
        $uid = get_current_user_id();
        set_transient( 'persian_oa_outgoing_errors_' . $uid, $errors, 60 );
        if ( ! empty( $old_input ) ) {
            set_transient( 'persian_oa_outgoing_old_' . $uid, $old_input, 60 );
        }
        $args = [ 'page' => 'persian-oa-outgoing', 'error' => '1', 'action' => $letter_id ? 'edit' : 'new' ];
        if ( $letter_id ) {
            $args['id'] = $letter_id;
        }
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
        exit;
    }
    
    /**
     * Validate GET nonce only when provided; read-only filter/search links remain bookmarkable.
     */
    private function verify_outgoing_list_get_nonce(): void {
        if ( isset( $_GET['persian_oa_list_nonce'] ) && $_GET['persian_oa_list_nonce'] !== '' ) {
            if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['persian_oa_list_nonce'] ) ), 'persian_oa_outgoing_list' ) ) {
                wp_die( esc_html__( 'Security check failed.', 'persian-office-automation' ), '', [ 'response' => 403 ] );
            }
        }
    }

    /**
     * Render list view (template has no raw $_GET reads).
     */
    public function renderList(): void {
        if ( ! current_user_can( 'persian_oa_view_letter' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'persian-office-automation' ), '', [ 'response' => 403 ] );
        }
        $this->verify_outgoing_list_get_nonce();

        $current_user_id      = get_current_user_id();
        $outgoing_message     = isset( $_GET['message'] ) ? sanitize_text_field( wp_unslash( $_GET['message'] ) ) : '';
        $outgoing_status      = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
        $outgoing_search      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $outgoing_date_from_raw = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '';
        $outgoing_date_to_raw   = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '';
        $outgoing_date_from   = LetterActionController::normalizeFilterDate( $outgoing_date_from_raw );
        $outgoing_date_to     = LetterActionController::normalizeFilterDate( $outgoing_date_to_raw );
        $outgoing_secretariat = isset( $_GET['secretariat_id'] ) ? absint( $_GET['secretariat_id'] ) : 0;
        $requested_page       = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;

        $secretariats = SecretariatService::getAccessibleForUser( $current_user_id );
        $base_scope   = [];
        if ( $outgoing_secretariat > 0 ) {
            $base_scope['secretariat_id'] = $outgoing_secretariat;
        }
        if ( ! LetterAccessService::isSupervisor( $current_user_id ) ) {
            $base_scope['exclude_confidential_for'] = $current_user_id;
            $base_scope['secretariat_ids']          = SecretariatService::getAccessibleIdsForUser( $current_user_id );
        }

        $filters = array_merge(
            $base_scope,
            [
                'status'    => in_array( $outgoing_status, [ 'draft', 'pending', 'approved', 'rejected', 'archived', 'cancelled' ], true ) ? $outgoing_status : '',
                'date_from' => $outgoing_date_from,
                'date_to'   => $outgoing_date_to,
                'search'    => $outgoing_search,
            ]
        );

        $repository    = new CorrespondenceRepository();
        $total         = $repository->countByTypeFiltered( 'outgoing', $filters );
        $pagination    = UIHelper::paginate( $requested_page, $total, self::PER_PAGE );
        $letters       = $repository->paginateByType( 'outgoing', $filters, self::PER_PAGE, $pagination['offset'] );
        $status_counts = [];
        foreach ( [ 'draft', 'pending', 'approved', 'rejected' ] as $status_key ) {
            $status_counts[ $status_key ] = $repository->countByTypeFiltered( 'outgoing', array_merge( $base_scope, [ 'status' => $status_key ] ) );
        }
        $page_args = array_filter( [
            'page'           => 'persian-oa-outgoing',
            'status'         => $filters['status'],
            'date_from'      => $outgoing_date_from_raw,
            'date_to'        => $outgoing_date_to_raw,
            'secretariat_id' => $outgoing_secretariat ?: '',
            's'              => $outgoing_search,
        ] );
        $export_csv_url = LetterActionController::exportCsvUrl( 'outgoing', $filters );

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

        $editable = $letter && LetterAccessService::canEdit( $letter, $user_id ) && ! in_array( (string) $letter->getStatus(), [ 'approved', 'archived', 'cancelled' ], true );
        if ( $letter && ( $get_action === 'view' || ! $editable ) ) {
            $this->renderView( $letter );
            return;
        }

        if ( ! $letter && ! current_user_can( 'persian_oa_create_letter' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( 'شما مجوز ایجاد نامه ندارید.' );
        }

        $old_input = get_transient( 'persian_oa_outgoing_old_' . $user_id );
        if ( $old_input ) {
            delete_transient( 'persian_oa_outgoing_old_' . $user_id );
        }
        if ( ! is_array( $old_input ) ) {
            $old_input = [];
        }

        $attachments    = $letter ? $this->service->getAttachments( $letter_id ) : [];
        $cc_recipients  = $letter ? $this->service->getCcRecipientIds( $letter_id ) : [];
        $secretariats   = SecretariatService::getAccessibleForUser( $user_id );
        $default_sec_id = ! empty( $old_input['secretariat_id'] )
            ? (int) $old_input['secretariat_id']
            : ( $letter ? (int) $letter->getSecretariatId() : SecretariatService::resolveForUser( 0, $user_id ) );
        $secretariat_previews = [];
        foreach ( $secretariats as $sec ) {
            $secretariat_previews[ (int) $sec->id ] = $this->service->generateNextOutgoingNumber( 'OUT-', (int) $sec->id );
        }
        $next_number      = $letter ? '' : ( $secretariat_previews[ $default_sec_id ] ?? $this->service->generateNextOutgoingNumber( 'OUT-', $default_sec_id ) );
        $rejection_reason = ( $letter && $letter->getStatus() === 'rejected' ) ? $this->service->getLatestRejectionComment( $letter_id ) : '';
        $users            = UserDirectory::officeUsers();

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
        $pending_referrals = $this->service->getPendingReferralsForUser( $letter_id, $user_id );
        $pending_referral  = $pending_referrals[0] ?? null;
        $view_page        = 'persian-oa-outgoing';
        $view_message     = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';
        $can_edit         = LetterAccessService::canEdit( $letter, $user_id ) && ! in_array( (string) $letter->getStatus(), [ 'approved', 'archived', 'cancelled' ], true );
        $can_delete       = LetterAccessService::canDelete( $letter, $user_id );
        $can_refer        = LetterAccessService::canRefer( $letter, $user_id );
        $can_approve      = LetterAccessService::canApproveOutgoing( $letter, $user_id ) && $letter->getStatus() === 'pending';
        $can_archive      = LetterAccessService::canEdit( $letter, $user_id ) && $letter->getStatus() === 'approved';
        $can_see_notes    = LetterAccessService::isSupervisor( $user_id ) || (int) $letter->getCreatedBy() === $user_id || (int) $letter->getPrimaryRecipient() === $user_id;
        $rejection_reason = $letter->getStatus() === 'rejected' ? $this->service->getLatestRejectionComment( $letter_id ) : '';
        $reference_letter = $letter->getReferenceNumber() ? $this->service->findLetterByNumber( (string) $letter->getReferenceNumber() ) : null;
        if ( $reference_letter && ! LetterAccessService::canView( $reference_letter, $user_id ) ) {
            $reference_letter = null;
        }

        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/outgoing-view.php';
    }
}
