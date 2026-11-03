<?php
/**
 * Actions shared by all letter types: delete, status change, outgoing approval,
 * recording a reply to an incoming letter and removing attachments.
 *
 * @package PersianOfficeAutomation\Presentation\Controllers
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\Services\CorrespondenceService;
use PersianOfficeAutomation\Application\Services\LetterAccessService;
use PersianOfficeAutomation\Infrastructure\Repository\CorrespondenceRepository;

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

	public static function exportUrl( int $letterId ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=persian_oa_letter_export&id=' . $letterId ), 'persian_oa_letter_export_' . $letterId );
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
	 * Printable official copy. The browser save-as-PDF dialog is the PDF export.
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

		$org = \PersianOfficeAutomation\Common\SettingsHelper::getOrgName();
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>';
		echo esc_html( $letter->getNumber() . ' — ' . $letter->getSubject() );
		echo '</title><style>body{font-family:Tahoma,sans-serif;margin:40px;color:#111}h1{font-size:18px} .meta{display:flex;gap:24px;flex-wrap:wrap;margin:16px 0;font-size:14px} .body{line-height:2;margin-top:24px} @media print {.no-print{display:none}}</style></head><body>';
		echo '<button class="no-print" onclick="window.print()">ذخیره PDF / چاپ</button>';
		echo '<h1>' . esc_html( $org ) . '</h1>';
		echo '<div class="meta"><span>شماره: ' . esc_html( $letter->getNumber() ) . '</span>';
		echo '<span>موضوع: ' . esc_html( $letter->getSubject() ) . '</span>';
		echo '<span>محرمانگی: ' . esc_html( (string) $letter->getConfidentiality() ) . '</span></div>';
		echo '<div class="body">' . wp_kses_post( wpautop( (string) $letter->getContent() ) ) . '</div>';
		echo '</body></html>';
		exit;
	}
}
