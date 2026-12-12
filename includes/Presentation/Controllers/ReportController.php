<?php

namespace PersianOfficeAutomation\Presentation\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reports Controller
 * phpcs:ignore PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent -- Scripts/styles enqueued in AssetManager (local URLs).
 *
 * @package OfficeAutomation
 */

use PersianOfficeAutomation\Application\Services\ReportService;

class ReportController {
    
    private $service;
    
    public function __construct() {
        $this->service = new ReportService();
    }
    
    public function render() {
        if ( ! current_user_can( 'persian_oa_view_reports' ) ) {
            wp_die( 'شما مجوز مشاهده گزارش‌ها را ندارید.', '', [ 'response' => 403 ] );
        }
        $range = $this->dateRange();
        $summary = $this->service->getDashboardStats( $range['from'], $range['to'] );
        $chartData = $this->service->getChartData( $range['from'], $range['to'] );
        $taskStats = $this->service->getTaskSummary( $range['from'], $range['to'] );
        $meetings = $this->service->getUpcomingMeetings();
        $report_from = $range['from'];
        $report_to   = $range['to'];
        
        // Render View
        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/reports/dashboard.php';
    }

    public function exportCsv(): void {
        if ( ! isset( $_POST['persian_oa_reports_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['persian_oa_reports_nonce'] ) ), 'persian_oa_export_reports' ) ) {
            wp_die( 'امنیت فرم تایید نشد.' );
        }
        if ( ! current_user_can( 'persian_oa_view_reports' ) ) {
            wp_die( 'شما مجوز خروجی گزارش را ندارید.', '', [ 'response' => 403 ] );
        }
        $range   = $this->dateRange();
        $summary = $this->service->getDashboardStats( $range['from'], $range['to'] );
        $tasks   = $this->service->getTaskSummary( $range['from'], $range['to'] );

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=persian-oa-report.csv' );

        $rows = [
            [ 'بخش', 'مقدار' ],
            [ 'وارده', $summary['total_incoming'] ],
            [ 'صادره', $summary['total_outgoing'] ],
            [ 'داخلی', $summary['total_internal'] ],
            [ 'وظایف برای انجام', $tasks['todo'] ],
            [ 'وظایف در حال انجام', $tasks['in_progress'] ],
            [ 'وظایف در حال بررسی', $tasks['review'] ],
            [ 'وظایف انجام‌شده', $tasks['done'] ],
        ];

        echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV byte-order mark, not HTML.
        foreach ( $rows as $row ) {
            echo $this->csvLine( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Quoted CSV download, not HTML.
        }
        exit;
    }

    /**
     * @param array<int, scalar|null> $fields
     */
    private function csvLine( array $fields ): string {
        $escaped = array_map(
            static function ( $value ): string {
                return '"' . str_replace( '"', '""', (string) $value ) . '"';
            },
            $fields
        );

        return implode( ',', $escaped ) . "\r\n";
    }

    /**
     * @return array{from: ?string, to: ?string}
     */
    private function dateRange(): array {
        $from = isset( $_REQUEST['date_from'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['date_from'] ) ) : '';
        $to   = isset( $_REQUEST['date_to'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['date_to'] ) ) : '';
        $has_nonce = isset( $_REQUEST['persian_oa_reports_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['persian_oa_reports_nonce'] ) ), 'persian_oa_reports_filter' );
        if ( ! $has_nonce && isset( $_REQUEST['persian_oa_reports_nonce'] ) ) {
            $has_nonce = (bool) wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['persian_oa_reports_nonce'] ) ), 'persian_oa_export_reports' );
        }
        if ( ! $has_nonce ) {
            return [ 'from' => null, 'to' => null ];
        }
        return [
            'from' => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : null,
            'to'   => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : null,
        ];
    }
}
