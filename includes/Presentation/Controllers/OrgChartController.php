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

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Values sanitized per field below.
		$nodes = isset( $_POST['nodes'] ) ? wp_unslash( $_POST['nodes'] ) : [];
		if ( is_array( $nodes ) ) {
			foreach ( $nodes as $user_id => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				OrgChartService::saveNode(
					(int) $user_id,
					isset( $row['manager_id'] ) ? (int) $row['manager_id'] : 0,
					isset( $row['department'] ) ? sanitize_text_field( (string) $row['department'] ) : '',
					isset( $row['title'] ) ? sanitize_text_field( (string) $row['title'] ) : ''
				);
			}
		}

		$department_text = isset( $_POST['departments_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['departments_text'] ) ) : '';
		OrgChartService::saveDepartments( preg_split( '/\r\n|\r|\n/', $department_text ) ?: [] );

		$vacancies = isset( $_POST['vacancies'] ) ? wp_unslash( $_POST['vacancies'] ) : [];
		if ( is_array( $vacancies ) ) {
			OrgChartService::saveVacancies( $vacancies );
		}

		wp_safe_redirect( add_query_arg( [ 'page' => 'persian-oa-org-chart', 'message' => 'saved' ], admin_url( 'admin.php' ) ) );
		exit;
	}
}
