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

use PersianOfficeAutomation\Application\Services\LetterAccessService;
use PersianOfficeAutomation\Application\Services\ReportService;
use PersianOfficeAutomation\Application\Services\SecretariatService;
use PersianOfficeAutomation\Common\JalaliDate;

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
        $scope = $this->secretariatScope();

        $summary   = $this->service->getDashboardStats( $range['from'], $range['to'], $scope['selected'], $scope['accessible_ids'] );
        $chartData = $this->service->getChartData( $range['from'], $range['to'], $scope['selected'], $scope['accessible_ids'] );
        $taskStats = $this->service->getTaskSummary( $range['from'], $range['to'] );
        $meetings  = $this->service->getUpcomingMeetings();

        $report_from        = $range['from'];
        $report_to          = $range['to'];
        $report_secretariat = (int) ( $scope['selected'] ?? 0 );
        $secretariats       = $scope['list'];
        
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
        $range     = $this->dateRange();
        $scope     = $this->secretariatScope();
        $summary   = $this->service->getDashboardStats( $range['from'], $range['to'], $scope['selected'], $scope['accessible_ids'] );
        $chartData = $this->service->getChartData( $range['from'], $range['to'], $scope['selected'], $scope['accessible_ids'] );
        $tasks     = $this->service->getTaskSummary( $range['from'], $range['to'] );

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=persian-oa-report.csv' );

        $fromLabel = $range['from'] ? JalaliDate::format( $range['from'], 'date' ) : 'ابتدا';
        $toLabel   = $range['to'] ? JalaliDate::format( $range['to'], 'date' ) : 'امروز';
        $secLabel  = ! empty( $scope['selected'] ) ? SecretariatService::getName( (int) $scope['selected'] ) : 'همه دبیرخانه‌های مجاز';

        $totalLetters = (int) $summary['total_incoming'] + (int) $summary['total_outgoing'] + (int) $summary['total_internal'];

        $rows = [
            [ 'گزارش مدیریتی اتوماسیون اداری' ],
            [ 'بازه تاریخ', $fromLabel . ' تا ' . $toLabel ],
            [ 'دبیرخانه', $secLabel ],
            [],
            [ 'خلاصه مکاتبات', 'تعداد' ],
            [ 'وارده', $summary['total_incoming'] ],
            [ 'صادره', $summary['total_outgoing'] ],
            [ 'داخلی', $summary['total_internal'] ],
            [ 'جمع کل مکاتبات', $totalLetters ],
            [],
            [ 'وضعیت نامه‌ها', 'تعداد' ],
        ];

        $statusLabels = [
            'draft'    => 'پیش‌نویس',
            'pending'  => 'در جریان',
            'replied'  => 'پاسخ داده شده',
            'archived' => 'بایگانی شده',
            'rejected' => 'رد شده',
            'approved' => 'تأیید شده',
            'sent'     => 'ارسال شده',
            'read'     => 'خوانده شده',
            'viewed'   => 'مشاهده شده',
        ];
        foreach ( $summary['status_breakdown'] as $statusKey => $statusCount ) {
            $rows[] = [ $statusLabels[ $statusKey ] ?? (string) $statusKey, (int) $statusCount ];
        }

        $rows[] = [];
        $rows[] = [ 'توزیع اولویت‌ها', 'تعداد' ];
        foreach ( $chartData['priority']['labels'] as $idx => $pLabel ) {
            $rows[] = [ $pLabel, (int) ( $chartData['priority']['data'][ $idx ] ?? 0 ) ];
        }

        $rows[] = [];
        $rows[] = [ 'خلاصه وظایف', 'تعداد' ];
        $rows[] = [ 'وظایف برای انجام', $tasks['todo'] ];
        $rows[] = [ 'وظایف در حال انجام', $tasks['in_progress'] ];
        $rows[] = [ 'وظایف در حال بررسی', $tasks['review'] ];
        $rows[] = [ 'وظایف انجام‌شده', $tasks['done'] ];
        $rows[] = [ 'جمع کل وظایف', $tasks['total'] ];

        $rows[] = [];
        $rows[] = [ 'روند ماهانه مکاتبات', 'وارده', 'صادره', 'داخلی' ];
        foreach ( $chartData['trends']['labels'] as $idx => $mLabel ) {
            $rows[] = [
                $mLabel,
                (int) ( $chartData['trends']['incoming'][ $idx ] ?? 0 ),
                (int) ( $chartData['trends']['outgoing'][ $idx ] ?? 0 ),
                (int) ( $chartData['trends']['internal'][ $idx ] ?? 0 ),
            ];
        }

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

    private function hasValidFilterNonce(): bool {
        if ( ! isset( $_REQUEST['persian_oa_reports_nonce'] ) ) {
            return false;
        }
        $nonce = sanitize_text_field( wp_unslash( $_REQUEST['persian_oa_reports_nonce'] ) );
        return (bool) wp_verify_nonce( $nonce, 'persian_oa_reports_filter' )
            || (bool) wp_verify_nonce( $nonce, 'persian_oa_export_reports' );
    }

    /**
     * @return array{from: ?string, to: ?string}
     */
    private function dateRange(): array {
        if ( ! $this->hasValidFilterNonce() ) {
            return [ 'from' => null, 'to' => null ];
        }
        $from      = isset( $_REQUEST['date_from'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['date_from'] ) ) : '';
        $to        = isset( $_REQUEST['date_to'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['date_to'] ) ) : '';
        $validFrom = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : null;
        $validTo   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : null;
        if ( $validFrom !== null && $validTo !== null && $validFrom > $validTo ) {
            $tmp       = $validFrom;
            $validFrom = $validTo;
            $validTo   = $tmp;
        }
        return [
            'from' => $validFrom,
            'to'   => $validTo,
        ];
    }

    /**
     * @return array{selected: ?int, accessible_ids: ?array<int, int>, list: array<int, object>}
     */
    private function secretariatScope(): array {
        $userId        = get_current_user_id();
        $isSupervisor  = LetterAccessService::isSupervisor( $userId );
        $list          = SecretariatService::getAccessibleForUser( $userId );
        $accessibleIds = $isSupervisor ? null : SecretariatService::getAccessibleIdsForUser( $userId );

        $selected = null;
        if ( $this->hasValidFilterNonce() && isset( $_REQUEST['secretariat_id'] ) ) {
            $requested = absint( wp_unslash( $_REQUEST['secretariat_id'] ) );
            if ( $requested > 0 && ( $isSupervisor || in_array( $requested, (array) $accessibleIds, true ) ) ) {
                $selected = $requested;
            }
        }

        return [
            'selected'       => $selected,
            'accessible_ids' => $accessibleIds,
            'list'           => $list,
        ];
    }
}
