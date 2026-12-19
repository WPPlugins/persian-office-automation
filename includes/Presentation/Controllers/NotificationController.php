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
		if ( ! current_user_can( 'persian_oa_access' ) ) {
			wp_die( 'شما مجوز دسترسی به این بخش را ندارید.', '', [ 'response' => 403 ] );
		}
		$userId = get_current_user_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pagination only.
		$requested     = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
		$pagination    = UIHelper::paginate( $requested, NotificationService::countAll( $userId ), self::PER_PAGE );
		$notifications = NotificationService::getAll( $userId, $pagination['page'], self::PER_PAGE );
		$unread_count  = NotificationService::getUnreadCount( $userId );
		$wants_email    = NotificationService::userWantsEmail( $userId );
		$wants_desktop  = NotificationService::userWantsDesktop( $userId );
		$wants_sms      = NotificationService::userWantsSms( $userId );
		$user_theme     = NotificationService::userTheme( $userId );
		$user_signature = NotificationService::userSignature( $userId );
		$user_mobile    = NotificationService::userMobile( $userId );
		$hidden_cards   = NotificationService::hiddenDashboardCards( $userId );
		$email_global   = SettingsHelper::isEmailEnabled();
		$sms_global     = SettingsHelper::isSmsEnabled();
		$page_args      = [ 'page' => 'persian-oa-notifications' ];

		require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/notifications.php';
	}

	/**
	 * Mark a notification read, then go to its target page.
	 */
	public function handleOpen(): void {
		if ( ! current_user_can( 'persian_oa_access' ) ) {
			wp_die( 'شما مجوز دسترسی به این بخش را ندارید.', '', [ 'response' => 403 ] );
		}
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
		if ( ! current_user_can( 'persian_oa_access' ) ) {
			wp_die( 'شما مجوز دسترسی به این بخش را ندارید.', '', [ 'response' => 403 ] );
		}
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'persian_oa_delete_notification_' . $id ) ) {
			wp_die( 'امنیت عملیات تایید نشد.' );
		}
		NotificationService::delete( $id, get_current_user_id() );
		$referer = wp_get_referer();
		$dest    = $this->pageUrl();
		if ( $referer ) {
			$query = wp_parse_url( $referer, PHP_URL_QUERY );
			if ( is_string( $query ) ) {
				parse_str( $query, $ref_args );
				if ( ! empty( $ref_args['paged'] ) && absint( $ref_args['paged'] ) > 1 ) {
					$dest = add_query_arg( 'paged', absint( $ref_args['paged'] ), $dest );
				}
			}
		}
		wp_safe_redirect( $dest );
		exit;
	}

	public function handleMarkAll(): void {
		if ( ! current_user_can( 'persian_oa_access' ) ) {
			wp_die( 'شما مجوز دسترسی به این بخش را ندارید.', '', [ 'response' => 403 ] );
		}
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'persian_oa_notifications_mark_all' ) ) {
			wp_die( 'امنیت فرم تایید نشد.' );
		}
		NotificationService::markAllAsRead( get_current_user_id() );
		wp_safe_redirect( $this->pageUrl() );
		exit;
	}

	public function handleSettings(): void {
		if ( ! current_user_can( 'persian_oa_access' ) ) {
			wp_die( 'شما مجوز دسترسی به این بخش را ندارید.', '', [ 'response' => 403 ] );
		}
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'persian_oa_notification_settings' ) ) {
			wp_die( 'امنیت فرم تایید نشد.' );
		}
		$userId = get_current_user_id();
		$hide   = isset( $_POST['hide_cards'] ) && is_array( $_POST['hide_cards'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['hide_cards'] ) ) : [];
		$email  = SettingsHelper::isEmailEnabled()
			? ! empty( $_POST['notification_email'] )
			: NotificationService::userWantsEmail( $userId );
		$sms    = SettingsHelper::isSmsEnabled()
			? ! empty( $_POST['notification_sms'] )
			: NotificationService::userWantsSms( $userId );
		NotificationService::saveUserPreferences(
			$userId,
			[
				'email'     => $email,
				'desktop'   => ! empty( $_POST['notification_desktop'] ),
				'sms'       => $sms,
				'theme'     => isset( $_POST['theme'] ) ? sanitize_key( wp_unslash( $_POST['theme'] ) ) : 'light',
				'signature' => isset( $_POST['signature'] ) ? sanitize_textarea_field( wp_unslash( $_POST['signature'] ) ) : '',
				'mobile'    => isset( $_POST['mobile'] ) ? sanitize_text_field( wp_unslash( $_POST['mobile'] ) ) : '',
				'hide'      => $hide,
			]
		);
		wp_safe_redirect( $this->pageUrl( [ 'saved' => '1' ] ) );
		exit;
	}
}
