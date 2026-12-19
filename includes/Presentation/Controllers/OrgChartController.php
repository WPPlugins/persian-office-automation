<?php
/**
 * Org Chart Controller
 *
 * @package OfficeAutomation
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\Services\OrgChartService;
use PersianOfficeAutomation\Common\BusinessProcessHelper;

class OrgChartController {

	public function render() {
		if ( ! current_user_can( 'persian_oa_manage_settings' ) ) {
			wp_die( 'شما مجوز دسترسی به این بخش را ندارید.' );
		}
		if ( ! BusinessProcessHelper::isEnabled() ) {
			wp_die( 'مدیریت فرآیندهای کسب و کار غیرفعال است. از تنظیمات → فرآیندهای کسب و کار آن را فعال کنید.' );
		}
		require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/org-chart.php';
	}

	public function handleSave() {
		if ( ! isset( $_POST['persian_oa_org_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['persian_oa_org_nonce'] ) ), 'persian_oa_save_org_chart' ) ) {
			wp_die( 'امنیت فرم تایید نشد.' );
		}
		if ( ! current_user_can( 'persian_oa_manage_settings' ) ) {
			wp_die( 'شما مجوز تغییر چارت را ندارید.' );
		}
		if ( ! BusinessProcessHelper::isEnabled() ) {
			wp_die( 'مدیریت فرآیندهای کسب و کار غیرفعال است. از تنظیمات → فرآیندهای کسب و کار آن را فعال کنید.' );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Values sanitized per field inside OrgChartService::saveNodesBatch.
		$nodes        = isset( $_POST['nodes'] ) ? wp_unslash( $_POST['nodes'] ) : [];
		$cyclic_users = is_array( $nodes ) ? OrgChartService::saveNodesBatch( $nodes ) : [];

		$department_text = isset( $_POST['departments_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['departments_text'] ) ) : '';
		OrgChartService::saveDepartments( preg_split( '/\r\n|\r|\n/', $department_text ) ?: [] );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Values sanitized inside OrgChartService::saveVacancies.
		$vacancies = isset( $_POST['vacancies'] ) ? wp_unslash( $_POST['vacancies'] ) : [];
		if ( is_array( $vacancies ) ) {
			OrgChartService::saveVacancies( $vacancies );
		}

		$redirect_args = [
			'page'    => 'persian-oa-org-chart',
			'message' => 'saved',
		];
		if ( ! empty( $cyclic_users ) ) {
			$redirect_args['cycle_warning'] = '1';
		}

		wp_safe_redirect( add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
