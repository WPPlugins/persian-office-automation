<?php
/**
 * Uninstall Plugin
 *
 * @package OfficeAutomation
 */

// If uninstall not called from WordPress, then exit.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Include Schema and RoleService for full cleanup.
require_once plugin_dir_path(__FILE__) . 'includes/Infrastructure/Database/Schema.php';
require_once plugin_dir_path(__FILE__) . 'includes/Application/Services/RoleService.php';

// Drop all custom tables.
\PersianOfficeAutomation\Infrastructure\Database\Schema::dropTables();

// Clear scheduled cron events.
wp_clear_scheduled_hook('persian_oa_daily_maintenance');

// Remove custom roles and plugin capabilities from administrator.
\PersianOfficeAutomation\Application\Services\RoleService::removeRoles();
$persian_oa_admin_role = get_role('administrator');
if ($persian_oa_admin_role) {
    foreach (\PersianOfficeAutomation\Application\Services\RoleService::capabilitySlugs() as $persian_oa_cap) {
        $persian_oa_admin_role->remove_cap($persian_oa_cap);
    }
}

// Delete plugin options.
$persian_oa_options = [
    'persian_oa_db_version',
    'persian_oa_business_process_settings',
    'persian_oa_protected_uploads_migrated',
    'persian_oa_numbering_formats',
    'persian_oa_number_seq_incoming',
    'persian_oa_number_seq_outgoing',
    'persian_oa_number_seq_internal',
    'persian_oa_general_settings',
    'persian_oa_advanced_settings',
    'persian_oa_workflow_definitions',
    'persian_oa_workflow_general_settings',
    'persian_oa_task_estimate_minutes',
    'persian_oa_sms_settings',
    'persian_oa_sms_token',
    'persian_oa_departments',
    'persian_oa_org_vacancies',
    'persian_oa_incoming_categories',
    'persian_oa_allowed_types',
    'persian_oa_max_upload_size',
    'persian_oa_title_icon_attachment_id',
];
foreach ($persian_oa_options as $persian_oa_option) {
    delete_option($persian_oa_option);
}

// Delete dynamic per-year / per-secretariat numbering sequence options.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like('persian_oa_number_seq_') . '%',
        $wpdb->esc_like('persian_oa_numbering_migrated_') . '%'
    )
);

// Delete plugin user meta.
$persian_oa_user_meta_keys = [
    'persian_oa_manager_id',
    'persian_oa_department',
    'persian_oa_job_title',
    'persian_oa_mobile',
];
foreach ($persian_oa_user_meta_keys as $persian_oa_meta_key) {
    delete_metadata('user', 0, $persian_oa_meta_key, '', true);
}
