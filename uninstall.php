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

// Include Schema to drop tables
require_once plugin_dir_path(__FILE__) . 'includes/Infrastructure/Database/Schema.php';

// Drop all custom tables
\PersianOfficeAutomation\Infrastructure\Database\Schema::dropTables();

// Delete options
delete_option('persian_oa_db_version');
delete_option('persian_oa_business_process_settings');
delete_option('persian_oa_protected_uploads_migrated');
delete_option('persian_oa_numbering_formats');
delete_option('persian_oa_number_seq_incoming');
delete_option('persian_oa_number_seq_outgoing');
delete_option('persian_oa_number_seq_internal');
delete_option('persian_oa_general_settings');
delete_option('persian_oa_advanced_settings');
delete_option('persian_oa_workflow_definitions');
delete_option('persian_oa_workflow_general_settings');
delete_option('persian_oa_task_estimate_minutes');

// Delete user meta if any (optional, be careful)
// delete_metadata('user', 0, 'persian_oa_some_meta_key', '', true);
