<?php
/**
 * Actions shared by all letter types: delete, status change, outgoing approval,
 * recording a reply to an incoming letter and removing attachments.
 *
 * @package PersianOfficeAutomation\Presentation\Controllers
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\DTO\OutgoingLetterDTO;
use PersianOfficeAutomation\Application\Services\CorrespondenceService;
use PersianOfficeAutomation\Application\Services\LetterAccessService;
use PersianOfficeAutomation\Application\Services\NotificationService;
use PersianOfficeAutomation\Common\Constants;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\SettingsHelper;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Common\UserDirectory;
use PersianOfficeAutomation\Infrastructure\Repository\CorrespondenceRepository;
use PersianOfficeAutomation\Infrastructure\Repository\LetterheadRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterActionController {

	/** @var CorrespondenceRepository */
	private $repository;

	/** @var CorrespondenceService */
	private $service;

	public function __construct() {
		$this->repository = new CorrespondenceRepository();
		$this->service    = new CorrespondenceService( $this->repository );
	}

	public static function deleteUrl( int $letterId ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=persian_oa_delete_letter&id=' . $letterId ), 'persian_oa_delete_letter_' . $letterId );
	}

	public static function deleteAttachmentUrl( int $attachmentId ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=persian_oa_delete_letter_attachment&id=' . $attachmentId ), 'persian_oa_delete_attachment_' . $attachmentId );
	}

	public static function exportUrl( int $letterId, int $letterheadId = 0 ): string {
		$url = admin_url( 'admin-post.php?action=persian_oa_letter_export&id=' . $letterId );
		if ( $letterheadId > 0 ) {
			$url = add_query_arg( 'letterhead_id', $letterheadId, $url );
		}
		return wp_nonce_url( $url, 'persian_oa_letter_export_' . $letterId );
	}

	private static function listPage( string $type ): string {
		$pages = [ 'incoming' => 'persian-oa-incoming-letters', 'outgoing' => 'persian-oa-outgoing', 'internal' => 'persian-oa-internal' ];
		return $pages[ $type ] ?? 'persian-oa-incoming-letters';
	}

	private static function listNonceAction( string $type ): string {
		return 'persian_oa_' . $type . '_list';
	}

	private function redirectToLetter( $letter, string $message ): void {
		wp_safe_redirect( add_query_arg( 'message', $message, admin_url( CorrespondenceService::adminViewUrl( $letter ) ) ) );
		exit;
	}

	/**
	 * @return \PersianOfficeAutomation\Domain\Entity\Correspondence
	 */
	private function requireLetter( int $id ) {
		$letter = $id ? $this->repository->findById( $id ) : null;
		if ( ! $letter ) {
			wp_die( 'نامه مورد نظر یافت نشد.', '', [ 'response' => 404 ] );
		}
		return $letter;
	}

	private function verifyPostNonce( string $action ): void {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), $action ) ) {
			wp_die( 'امنیت فرم تایید نشد.' );
		}
	}

	public function handleDelete(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'persian_oa_delete_letter_' . $id ) ) {
			wp_die( 'امنیت عملیات تایید نشد.' );
		}
		$letter = $this->requireLetter( $id );
		if ( ! LetterAccessService::canDelete( $letter, get_current_user_id() ) ) {
			wp_die( 'شما مجوز حذف این نامه را ندارید.', '', [ 'response' => 403 ] );
		}

		$type = (string) $letter->getType();
		$this->service->deleteLetter( $letter );

		$args = [
			'page'                  => self::listPage( $type ),
			'message'               => 'deleted',
			'persian_oa_list_nonce' => wp_create_nonce( self::listNonceAction( $type ) ),
		];
		if ( $type === 'internal' ) {
			$args['tab'] = 'sent';
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public function handleStatus(): void {
		$this->verifyPostNonce( 'persian_oa_letter_status' );
		$letter = $this->requireLetter( isset( $_POST['letter_id'] ) ? absint( $_POST['letter_id'] ) : 0 );
		if ( ! LetterAccessService::canEdit( $letter, get_current_user_id() ) ) {
			wp_die( 'شما مجوز تغییر وضعیت این نامه را ندارید.', '', [ 'response' => 403 ] );
		}
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		if ( ! $this->service->changeStatus( $letter, $status ) ) {
			wp_die( 'تغییر وضعیت انجام نشد.' );
		}
		$this->redirectToLetter( $letter, 'status_changed' );
	}

	public function handleOutgoingDecision(): void {
		$this->verifyPostNonce( 'persian_oa_outgoing_decision' );
		$letter = $this->requireLetter( isset( $_POST['letter_id'] ) ? absint( $_POST['letter_id'] ) : 0 );
		if ( ! LetterAccessService::canApproveOutgoing( $letter, get_current_user_id() ) ) {
			wp_die( 'فقط امضاکنندهٔ نامه یا مدیر دبیرخانه می‌تواند آن را تأیید کند.', '', [ 'response' => 403 ] );
		}
		$decision = isset( $_POST['decision'] ) && $_POST['decision'] === 'approved' ? 'approved' : 'rejected';
		$comment  = isset( $_POST['comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['comment'] ) ) : '';
		$result   = $this->service->decideOutgoing( $letter, $decision, $comment );
		if ( empty( $result['success'] ) ) {
			wp_die( esc_html( $result['message'] ) );
		}
		$this->redirectToLetter( $letter, $decision );
	}

	public function handleRecordReply(): void {
		$this->verifyPostNonce( 'persian_oa_record_reply' );
		$letter = $this->requireLetter( isset( $_POST['letter_id'] ) ? absint( $_POST['letter_id'] ) : 0 );
		if ( ! LetterAccessService::canRecordReply( $letter, get_current_user_id() ) ) {
			wp_die( 'شما مجوز ثبت پاسخ این نامه را ندارید.', '', [ 'response' => 403 ] );
		}
		$text = isset( $_POST['reply_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reply_text'] ) ) : '';
		if ( trim( $text ) === '' ) {
			wp_die( 'متن پاسخ یا اقدام انجام‌شده را بنویسید.' );
		}
		if ( ! $this->service->recordIncomingReply( $letter, $text ) ) {
			wp_die( 'ثبت پاسخ انجام نشد.' );
		}
		$this->redirectToLetter( $letter, 'replied' );
	}

	public function handleDeleteAttachment(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'persian_oa_delete_attachment_' . $id ) ) {
			wp_die( 'امنیت عملیات تایید نشد.' );
		}
		$attachment = $this->repository->findAttachment( $id );
		if ( ! $attachment ) {
			wp_die( 'پیوست یافت نشد.' );
		}
		$letter = $this->requireLetter( (int) $attachment->correspondence_id );
		if ( ! LetterAccessService::canEdit( $letter, get_current_user_id() ) ) {
			wp_die( 'شما مجوز حذف پیوست این نامه را ندارید.', '', [ 'response' => 403 ] );
		}
		$this->service->deleteAttachment( $attachment );

		$referer = wp_get_referer();
		wp_safe_redirect( $referer ? $referer : admin_url( CorrespondenceService::adminViewUrl( $letter ) ) );
		exit;
	}

	/**
	 * Printable official copy with letterhead support. The browser Save-as-PDF dialog produces the PDF export.
	 */
	public function handleExport(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'persian_oa_letter_export_' . $id ) ) {
			wp_die( 'لینک خروجی منقضی شده است.' );
		}
		$letter = $this->requireLetter( $id );
		if ( ! LetterAccessService::canView( $letter, get_current_user_id() ) ) {
			wp_die( 'شما مجوز مشاهده این نامه را ندارید.', '', [ 'response' => 403 ] );
		}

		$letter_type = (string) $letter->getType();
		if ( ! in_array( $letter_type, [ 'incoming', 'outgoing', 'internal' ], true ) ) {
			$letter_type = 'incoming';
		}

		$lh_repo     = new LetterheadRepository();
		$letterheads = $lh_repo->findByApplyTo( $letter_type );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified above.
		$requested_lh_raw = isset( $_GET['letterhead_id'] ) ? sanitize_key( wp_unslash( $_GET['letterhead_id'] ) ) : null;
		$selected_lh      = null;

		if ( $requested_lh_raw === 'none' || $requested_lh_raw === '0' ) {
			$selected_lh = null;
		} elseif ( $requested_lh_raw !== null && $requested_lh_raw !== '' ) {
			$requested_lh_id = absint( $requested_lh_raw );
			foreach ( $letterheads as $candidate ) {
				if ( (int) $candidate->getId() === $requested_lh_id ) {
					$selected_lh = $candidate;
					break;
				}
			}
			if ( ! $selected_lh && ! empty( $letterheads ) ) {
				$selected_lh = $letterheads[0];
			}
		} elseif ( ! empty( $letterheads ) ) {
			$selected_lh = $letterheads[0];
		}

		$letter_date_raw = $letter->getLetterDate();
		if ( empty( $letter_date_raw ) || $letter_date_raw === '0000-00-00' || $letter_date_raw === '0000-00-00 00:00:00' ) {
			$letter_date_raw = $letter->getCreatedAt();
		}

		$attachments = $this->service->getAttachments( $id );
		$cc_ids      = $this->service->getCcRecipientIds( $id );
		$cc_names    = [];
		foreach ( $cc_ids as $uid ) {
			$name = UserDirectory::displayName( (int) $uid );
			if ( $name !== '' ) {
				$cc_names[] = $name;
			}
		}

		$primary_recipient_name = $letter->getPrimaryRecipient() ? UserDirectory::displayName( (int) $letter->getPrimaryRecipient() ) : '';
		$creator_name           = $letter->getCreatedBy() ? UserDirectory::displayName( (int) $letter->getCreatedBy() ) : '';

		$sender_display    = '';
		$recipient_display = '';
		$signer_name       = '';
		$signer_signature  = '';
		$delivery_label    = '';

		if ( $letter_type === 'incoming' ) {
			$sender_parts   = array_filter( [ (string) $letter->getSender(), (string) $letter->getSenderDepartment() ] );
			$sender_display = implode( ' — ', $sender_parts );
			$recipient_display = $primary_recipient_name;
		} elseif ( $letter_type === 'outgoing' ) {
			$recipient_display = (string) $letter->getRecipient();
			$signer_name       = $primary_recipient_name;
			$signer_signature  = $letter->getPrimaryRecipient() ? NotificationService::userSignature( (int) $letter->getPrimaryRecipient() ) : '';
			$delivery_label    = OutgoingLetterDTO::DELIVERY_METHODS[ (string) $letter->getDeliveryMethod() ] ?? '';
		} else {
			$sender_display    = $creator_name;
			$recipient_display = $primary_recipient_name;
			$signer_name       = $creator_name;
			$signer_signature  = $letter->getCreatedBy() ? NotificationService::userSignature( (int) $letter->getCreatedBy() ) : '';
		}

		$type_labels = [
			'incoming' => 'نامه وارده',
			'outgoing' => 'نامه صادره',
			'internal' => 'مکاتبه داخلی',
		];

		$export_data = [
			'letter'                => $letter,
			'letter_type'           => $letter_type,
			'type_label'            => $type_labels[ $letter_type ] ?? 'نامه',
			'letter_number'         => JalaliDate::convertNumbers( (string) $letter->getNumber() ),
			'letter_date'           => JalaliDate::format( $letter_date_raw, 'date' ),
			'reference_number'      => $letter->getReferenceNumber() ? JalaliDate::convertNumbers( (string) $letter->getReferenceNumber() ) : '',
			'confidentiality_label' => Constants::CONFIDENTIALITY_LEVELS[ (string) $letter->getConfidentiality() ] ?? 'عادی',
			'priority_label'        => UIHelper::priorityLabel( $letter->getPriority() ),
			'sender_display'        => $sender_display,
			'recipient_display'     => $recipient_display,
			'signer_name'           => $signer_name,
			'signer_signature'      => $signer_signature,
			'delivery_label'        => $delivery_label,
			'cc_names'              => $cc_names,
			'attachments'           => $attachments,
			'body_raw'              => (string) ( $letter->getContent() ?: $letter->getDescription() ),
			'org_fallback'          => SettingsHelper::getOrgName(),
			'letterheads'           => $letterheads,
			'selected_lh'           => $selected_lh,
			'vazirmatn_css_url'     => PERSIAN_OA_ASSETS_URL . 'fonts/vazirmatn/style.css',
		];

		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/letter-export.php';
		exit;
	}
}
