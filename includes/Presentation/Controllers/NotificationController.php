<?php
/**
 * Notifications page and actions (open, delete, mark all read, e-mail preference).
 *
 * @package PersianOfficeAutomation\Presentation\Controllers
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\Services\NotificationService;
use PersianOfficeAutomation\Common\SettingsHelper;
use PersianOfficeAutomation\Common\UIHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NotificationController {

	const PER_PAGE = 20;

	private function pageUrl( array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => 'persian-oa-notifications' ], $args ), admin_url( 'admin.php' ) );
	}

	public function render(): void {
		$userId = get_current_user_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pagination only.
		$requested     = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
		$pagination    = UIHelper::paginate( $requested, NotificationService::countAll( $userId ), self::PER_PAGE );
		$notifications = NotificationService::getAll( $userId, $pagination['page'], self::PER_PAGE );
		$unread_count  = NotificationService::getUnreadCount( $userId );
		$wants_email   = NotificationService::userWantsEmail( $userId );
		$email_global  = SettingsHelper::isEmailEnabled();
		$page_args     = [ 'page' => 'persian-oa-notifications' ];

		require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/notifications.php';
	}

	/**
	 * Mark a notification read, then go to its target page.
	 */
	public function handleOpen(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'persian_oa_open_notification_' . $id ) ) {
			wp_die( 'لینک اعلان منقضی شده است.' );
		}
		$notification = NotificationService::getForUser( $id, get_current_user_id() );
		if ( ! $notification ) {
			wp_safe_redirect( $this->pageUrl() );
			exit;
		}
		NotificationService::markAsRead( $id, get_current_user_id() );

		$link   = (string) $notification->link;
		$target = ( $link !== '' && strpos( $link, 'admin.php?' ) === 0 ) ? admin_url( $link ) : $this->pageUrl();
		wp_safe_redirect( $target );
		exit;
	}

	public function handleDelete(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'persian_oa_delete_notification_' . $id ) ) {
			wp_die( 'امنیت عملیات تایید نشد.' );
		}
		NotificationService::delete( $id, get_current_user_id() );
		wp_safe_redirect( $this->pageUrl() );
		exit;
	}

	public function handleMarkAll(): void {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'persian_oa_notifications_mark_all' ) ) {
			wp_die( 'امنیت فرم تایید نشد.' );
		}
		NotificationService::markAllAsRead( get_current_user_id() );
		wp_safe_redirect( $this->pageUrl() );
		exit;
	}

	public function handleSettings(): void {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'persian_oa_notification_settings' ) ) {
			wp_die( 'امنیت فرم تایید نشد.' );
		}
		NotificationService::saveUserEmailPreference( get_current_user_id(), ! empty( $_POST['notification_email'] ) );
		wp_safe_redirect( $this->pageUrl( [ 'saved' => '1' ] ) );
		exit;
	}
}
