<?php
/**
 * Business-process requests.
 *
 * @package PersianOfficeAutomation\Presentation\Controllers
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\Services\AttachmentUploadService;
use PersianOfficeAutomation\Application\Services\ProtectedUploadService;
use PersianOfficeAutomation\Application\Services\WorkflowService;
use PersianOfficeAutomation\Common\BusinessProcessHelper;
use PersianOfficeAutomation\Common\JalaliDate;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RequestController {

	public function render(): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'persian_oa_view_letter' ) ) {
			wp_die( 'شما مجوز دسترسی به این بخش را ندارید.', '', [ 'response' => 403 ] );
		}
		if ( ! BusinessProcessHelper::isEnabled() ) {
			wp_die( 'مدیریت فرآیندهای کسب و کار غیرفعال است.' );
		}

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		if ( $action === 'new' ) {
			if ( ! current_user_can( 'persian_oa_create_request' ) ) {
				wp_die( 'شما مجوز ثبت درخواست جدید ندارید.', '', [ 'response' => 403 ] );
			}
			$workflows = WorkflowService::getDefinitions( true );
			require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/requests/create.php';
			return;
		}

		if ( $action === 'view' && $id ) {
			$request = WorkflowService::getRequest( $id );
			if ( ! $request || ! WorkflowService::userCanView( $request, get_current_user_id() ) ) {
				wp_die( 'درخواست یافت نشد یا دسترسی ندارید.' );
			}
			$approvals = WorkflowService::getApprovals( $id );
			$workflow  = WorkflowService::getDefinition( (string) $request->type );
			$due       = WorkflowService::slaDueAt( $request );
			require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/requests/view.php';
			return;
		}

		$user_id  = get_current_user_id();
		$mine     = WorkflowService::getMyRequests( $user_id );
		$pending  = WorkflowService::getPendingForUser( $user_id );
		$all      = current_user_can( 'persian_oa_manage_workflows' ) ? WorkflowService::getAllRequests() : [];
		require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/requests/list.php';
	}

	public function handleCreate(): void {
		if ( ! isset( $_POST['persian_oa_request_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['persian_oa_request_nonce'] ) ), 'persian_oa_create_request' ) ) {
			wp_die( 'امنیت فرم تایید نشد.' );
		}
		if ( ! is_user_logged_in() || ! current_user_can( 'persian_oa_create_request' ) || ! BusinessProcessHelper::isEnabled() ) {
			wp_die( 'دسترسی مجاز نیست.', '', [ 'response' => 403 ] );
		}

		$from = '';
		$to   = '';
		if ( ! empty( $_POST['from_date'] ) ) {
			$from = JalaliDate::jalaliToGregorianString( sanitize_text_field( wp_unslash( $_POST['from_date'] ) ) );
		}
		if ( ! empty( $_POST['to_date'] ) ) {
			$to = JalaliDate::jalaliToGregorianString( sanitize_text_field( wp_unslash( $_POST['to_date'] ) ) );
		}

		$upload = AttachmentUploadService::fromRequest( 'attachments', ProtectedUploadService::CONTEXT_REQUESTS );
		if ( $upload['error'] !== '' ) {
			wp_die( esc_html( $upload['error'] ) );
		}
		$files = [];
		foreach ( $upload['attachments'] as $file ) {
			$files[] = [
				'name' => sanitize_file_name( (string) $file['name'] ),
				'path' => (string) $file['path'],
				'type' => sanitize_text_field( (string) $file['type'] ),
				'size' => (int) $file['size'],
			];
		}

		$result = WorkflowService::createRequest(
			sanitize_key( wp_unslash( $_POST['workflow_id'] ?? '' ) ),
			[
				'title'       => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'description' => isset( $_POST['description'] ) ? wp_kses_post( wp_unslash( $_POST['description'] ) ) : '',
				'amount'      => isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : '',
				'from_date'   => $from,
				'to_date'     => $to,
				'attachments' => $files,
			]
		);

		if ( empty( $result['success'] ) ) {
			foreach ( $files as $file ) {
				AttachmentUploadService::deleteStoredFile( $file['path'] );
			}
			wp_die( esc_html( $result['message'] ?? 'خطا در ثبت درخواست.' ) );
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page'    => 'persian-oa-requests',
					'action'  => 'view',
					'id'      => (int) $result['id'],
					'message' => 'created',
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function handleDecide(): void {
		if ( ! isset( $_POST['persian_oa_request_decide_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['persian_oa_request_decide_nonce'] ) ), 'persian_oa_decide_request' ) ) {
			wp_die( 'امنیت فرم تایید نشد.' );
		}
		if ( ! is_user_logged_in() || ! current_user_can( 'persian_oa_view_letter' ) || ! BusinessProcessHelper::isEnabled() ) {
			wp_die( 'دسترسی مجاز نیست.', '', [ 'response' => 403 ] );
		}

		$id       = isset( $_POST['request_id'] ) ? absint( $_POST['request_id'] ) : 0;
		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		$comments = isset( $_POST['comments'] ) ? sanitize_textarea_field( wp_unslash( $_POST['comments'] ) ) : '';

		$result = WorkflowService::decide( $id, $decision, $comments );
		if ( empty( $result['success'] ) ) {
			wp_die( esc_html( $result['message'] ?? 'خطا.' ) );
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page'    => 'persian-oa-requests',
					'action'  => 'view',
					'id'      => $id,
					'message' => 'decided',
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
