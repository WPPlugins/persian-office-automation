<?php
/**
 * Admin assets - loaded by plugin bootstrap only.
 * phpcs:ignore PluginCheck.Security.MissingDirectFileAccessProtection -- ABSPATH check follows namespace (PHP requires namespace first).
 * phpcs:ignore PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent -- All URLs are local (PERSIAN_OA_ASSETS_URL / plugin_dir_url).
 */
namespace PersianOfficeAutomation\Presentation\Assets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AssetManager {
    public function __construct() {
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function enqueueAssets($hook) {
        $hook = (string) $hook;
        // Check if we're on a Persian Office Automation admin page
        if (strpos($hook, 'office-automation') === false && strpos($hook, 'persian-oa-') === false && $hook !== 'toplevel_page_office-automation') {
            return;
        }

        // Vazirmatn Font - Local plugin directory (Plugin Check: no external URLs).
        wp_enqueue_style( 'vazirmatn', plugin_dir_url( PERSIAN_OA_PLUGIN_FILE ) . 'assets/fonts/vazirmatn/style.css', [], '33.003' );
        
        // Fallback fonts inline CSS
        wp_add_inline_style('vazirmatn', '
            @font-face {
                font-family: "Vazirmatn Fallback";
                src: local("Tahoma"), local("Arial");
                font-display: swap;
            }
            body, .persian-oa-wrap, .persian-oa-wrap * {
                font-family: "Vazirmatn", "Tahoma", "Iranian Sans", "Arial", sans-serif !important;
            }
            .persian-oa-wrap .persian-oa-lh-basmala,
            .persian-oa-wrap #prev_basmala {
                font-family: "IranNastaliq", "Nastaliq", "Vazirmatn", serif !important;
            }
        ');
        
        // Main CSS
        wp_enqueue_style('persian-oa-admin', PERSIAN_OA_ASSETS_URL . 'css/admin.css', ['vazirmatn'], PERSIAN_OA_VERSION);

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET used for conditional asset loading in admin context.
        $current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

        // Ensure jQuery is loaded
        wp_enqueue_script('jquery');

        // Simple Persian Date Picker (Zero Dependencies)
        wp_enqueue_script('simple-persian-datepicker', PERSIAN_OA_ASSETS_URL . 'js/vendor/simple-persian-datepicker.js', [], PERSIAN_OA_VERSION, true);

        $admin_deps = [ 'jquery', 'simple-persian-datepicker' ];

        // Chart.js — only on Dashboard and Reports
        if ( $current_page === 'office-automation' || $current_page === 'persian-oa-reports' || $hook === 'toplevel_page_office-automation' ) {
            wp_enqueue_script('chartjs', PERSIAN_OA_ASSETS_URL . 'js/vendor/chart.umd.min.js', [], '4.4.7', true);
            $admin_deps[] = 'chartjs';
        }

        $is_letter_page   = in_array( $current_page, [ 'persian-oa-incoming', 'persian-oa-incoming-letters', 'persian-oa-outgoing', 'persian-oa-internal' ], true );
        $is_cartable_page = strpos( $current_page, 'persian-oa-cartable-' ) === 0;

        // Mermaid.js — only on letter & cartable pages (circulation graph)
        if ( $is_letter_page || $is_cartable_page ) {
            wp_enqueue_script('mermaid', PERSIAN_OA_ASSETS_URL . 'js/vendor/mermaid.min.js', [], '10.6.1', true);
            $admin_deps[] = 'mermaid';
        }

        // CKEditor 5 — only on letter pages
        if ( $is_letter_page ) {
            wp_enqueue_script('persian-oa-ckeditor', PERSIAN_OA_ASSETS_URL . 'js/vendor/ckeditor.js', [], '41.2.0', true);
            wp_enqueue_script('persian-oa-ckeditor-fa', PERSIAN_OA_ASSETS_URL . 'js/vendor/ckeditor-fa.js', ['persian-oa-ckeditor'], '41.2.0', true);
            $admin_deps[] = 'persian-oa-ckeditor';
            $admin_deps[] = 'persian-oa-ckeditor-fa';
        }

        // Main JS
        wp_enqueue_script('persian-oa-admin', PERSIAN_OA_ASSETS_URL . 'js/admin.js', $admin_deps, PERSIAN_OA_VERSION, true);
        
        wp_localize_script('persian-oa-admin', 'persianOaData', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('persian_oa_nonce'),
            'cartable_nonce' => wp_create_nonce('persian_oa_cartable_nonce'),
        ]);

        // Task Page Specific Assets
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET used for asset loading by page hook; admin context.
        if ( isset( $_GET['page'] ) && sanitize_text_field( wp_unslash( $_GET['page'] ) ) === 'persian-oa-tasks' ) {
            wp_enqueue_style('persian-oa-tasks', PERSIAN_OA_ASSETS_URL . 'css/tasks.css', ['persian-oa-admin'], PERSIAN_OA_VERSION);
            wp_enqueue_script('persian-oa-tasks', PERSIAN_OA_ASSETS_URL . 'js/tasks.js', ['jquery', 'simple-persian-datepicker', 'persian-oa-admin'], PERSIAN_OA_VERSION, true);
        }

        // Reports Page Specific Assets (dashicons required for stat card icons)
        if ( strpos( $hook, 'persian-oa-reports' ) !== false ) {
            wp_enqueue_style('dashicons');
            wp_enqueue_style('persian-oa-reports', PERSIAN_OA_ASSETS_URL . 'css/reports.css', ['persian-oa-admin', 'dashicons'], PERSIAN_OA_VERSION);
        }
    }
}

