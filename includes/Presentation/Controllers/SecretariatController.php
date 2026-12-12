<?php
/**
 * Secretariat Management Controller.
 *
 * @package PersianOfficeAutomation\Presentation\Controllers
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\Services\SecretariatService;
use PersianOfficeAutomation\Common\UserDirectory;
use PersianOfficeAutomation\Infrastructure\Repository\LetterheadRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SecretariatController {

	public function render(): void {
		if ( ! current_user_can( 'persian_oa_manage_settings' ) ) {
			wp_die( 'شما مجوز مدیریت دبیرخانه‌ها را ندارید.', '', [ 'response' => 403 ] );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$message = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$secretariats = SecretariatService::getAll( false );
		$editing      = $edit_id ? SecretariatService::findById( $edit_id ) : null;
		$users        = UserDirectory::officeUsers();
		$letterheads  = ( new LetterheadRepository() )->findAll();
		$error_notice = get_transient( 'persian_oa_secretariat_error_' . get_current_user_id() );
		if ( $error_notice ) {
			delete_transient( 'persian_oa_secretariat_error_' . get_current_user_id() );
		}

		require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/secretariats.php';
	}

	public function handleSave(): void {
		if ( ! isset( $_POST['persian_oa_secretariat_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['persian_oa_secretariat_nonce'] ) ), 'persian_oa_save_secretariat' ) ) {
			wp_die( 'امنیت فرم تایید نشد.' );
		}
		if ( ! current_user_can( 'persian_oa_manage_settings' ) ) {
			wp_die( 'شما مجوز مدیریت دبیرخانه‌ها را ندارید.', '', [ 'response' => 403 ] );
		}

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in UserDirectory::filterOfficeIds and SecretariatService::save.
		$manager_ids = isset( $_POST['manager_ids'] ) && is_array( $_POST['manager_ids'] ) ? UserDirectory::filterOfficeIds( wp_unslash( $_POST['manager_ids'] ) ) : [];
		$member_ids  = isset( $_POST['member_ids'] ) && is_array( $_POST['member_ids'] ) ? UserDirectory::filterOfficeIds( wp_unslash( $_POST['member_ids'] ) ) : [];
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$result = SecretariatService::save(
			[
				'id'              => isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0,
				'name'            => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'code'            => isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '',
				'description'     => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
				'incoming_format' => isset( $_POST['incoming_format'] ) ? sanitize_text_field( wp_unslash( $_POST['incoming_format'] ) ) : '',
				'outgoing_format' => isset( $_POST['outgoing_format'] ) ? sanitize_text_field( wp_unslash( $_POST['outgoing_format'] ) ) : '',
				'internal_format' => isset( $_POST['internal_format'] ) ? sanitize_text_field( wp_unslash( $_POST['internal_format'] ) ) : '',
				'letterhead_id'   => isset( $_POST['letterhead_id'] ) ? absint( $_POST['letterhead_id'] ) : 0,
				'manager_ids'     => $manager_ids,
				'member_ids'      => $member_ids,
				'is_default'      => ! empty( $_POST['is_default'] ) ? 1 : 0,
				'is_active'       => ! empty( $_POST['is_active'] ) ? 1 : 0,
			]
		);

		if ( empty( $result['success'] ) ) {
			set_transient( 'persian_oa_secretariat_error_' . get_current_user_id(), (string) $result['message'], 60 );
			$args = [ 'page' => 'persian-oa-secretariats' ];
			if ( ! empty( $_POST['id'] ) ) {
				$args['edit'] = absint( $_POST['id'] );
			}
			wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
			exit;
		}

		wp_safe_redirect( add_query_arg( [ 'page' => 'persian-oa-secretariats', 'message' => 'saved' ], admin_url( 'admin.php' ) ) );
		exit;
	}

	public function handleDelete(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'persian_oa_delete_secretariat_' . $id ) ) {
			wp_die( 'امنیت عملیات تایید نشد.' );
		}
		if ( ! current_user_can( 'persian_oa_manage_settings' ) ) {
			wp_die( 'شما مجوز حذف دبیرخانه را ندارید.', '', [ 'response' => 403 ] );
		}

		$result = SecretariatService::delete( $id );
		if ( empty( $result['success'] ) ) {
			set_transient( 'persian_oa_secretariat_error_' . get_current_user_id(), (string) $result['message'], 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=persian-oa-secretariats' ) );
			exit;
		}

		wp_safe_redirect( add_query_arg( [ 'page' => 'persian-oa-secretariats', 'message' => 'deleted' ], admin_url( 'admin.php' ) ) );
		exit;
	}
}
