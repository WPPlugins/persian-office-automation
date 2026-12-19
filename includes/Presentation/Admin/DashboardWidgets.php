<?php
/**
 * WordPress Admin Dashboard Widgets
 * Registers beautiful widgets for the main WP dashboard (index.php)
 *
 * @package PersianOfficeAutomation\Presentation\Admin
 */

namespace PersianOfficeAutomation\Presentation\Admin;

use PersianOfficeAutomation\Application\Services\CartableService;
use PersianOfficeAutomation\Application\Services\ReportService;
use PersianOfficeAutomation\Application\Services\NotificationService;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Infrastructure\Repository\MeetingRepository;
use PersianOfficeAutomation\Infrastructure\Repository\TaskRepository;

if (!defined('ABSPATH')) {
    exit;
}

class DashboardWidgets {

    private ReportService $reportService;

    public function __construct() {
        $this->reportService = new ReportService();
        add_action('wp_dashboard_setup', [$this, 'registerWidgets'], 999);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    /**
     * Enqueue styles and scripts on dashboard only for authorized users
     */
    public function enqueueAssets($hook) {
        if ( $hook !== 'index.php' || ! is_user_logged_in() || ! current_user_can( 'persian_oa_access' ) ) {
            return;
        }
        wp_enqueue_style(
            'vazirmatn',
            PERSIAN_OA_ASSETS_URL . 'fonts/vazirmatn/style.css',
            [],
            '33.003'
        );
        wp_enqueue_style(
            'persian-oa-dashboard-widgets',
            PERSIAN_OA_ASSETS_URL . 'css/dashboard-widgets.css',
            ['vazirmatn'],
            PERSIAN_OA_VERSION
        );
        if ( current_user_can( 'persian_oa_view_reports' ) || current_user_can( 'persian_oa_manage_all_letters' ) ) {
            wp_enqueue_script(
                'persian-oa-chartjs',
                PERSIAN_OA_ASSETS_URL . 'js/vendor/chart.umd.min.js',
                [],
                '4.4.7',
                true
            );
        }
    }

    /**
     * Chart.js config array for the dashboard mini chart (passed via wp_localize_script).
     */
    private function getMiniChartConfig( array $labels, array $incoming, array $outgoing, array $internal = [] ): array {
        return [
            'type' => 'line',
            'data' => [
                'labels' => $labels,
                'datasets' => [
                    [
                        'label' => 'وارده',
                        'data' => $incoming,
                        'borderColor' => '#10b981',
                        'backgroundColor' => 'rgba(16, 185, 129, 0.1)',
                        'borderWidth' => 2,
                        'tension' => 0.4,
                        'fill' => true,
                    ],
                    [
                        'label' => 'صادره',
                        'data' => $outgoing,
                        'borderColor' => '#f59e0b',
                        'backgroundColor' => 'rgba(245, 158, 11, 0.1)',
                        'borderWidth' => 2,
                        'tension' => 0.4,
                        'fill' => true,
                    ],
                    [
                        'label' => 'داخلی',
                        'data' => $internal,
                        'borderColor' => '#8b5cf6',
                        'backgroundColor' => 'rgba(139, 92, 246, 0.1)',
                        'borderWidth' => 2,
                        'tension' => 0.4,
                        'fill' => true,
                    ],
                ],
            ],
            'options' => [
                'responsive' => true,
                'maintainAspectRatio' => false,
                'plugins' => [ 'legend' => [ 'position' => 'bottom' ] ],
                'scales' => [
                    'y' => [ 'beginAtZero' => true ],
                    'x' => [ 'grid' => [ 'display' => false ] ],
                ],
            ],
        ];
    }

    /**
     * Register all dashboard widgets
     */
    public function registerWidgets() {
        if ( ! is_user_logged_in() || ! current_user_can( 'persian_oa_access' ) ) {
            return;
        }

        wp_add_dashboard_widget(
            'persian_oa_cartable_widget',
            '📥 صندوق ورودی اتوماسیون',
            [$this, 'renderCartableWidget'],
            null,
            null,
            'side',
            'high'
        );

        if ( current_user_can( 'persian_oa_access_meetings' ) ) {
            wp_add_dashboard_widget(
                'persian_oa_meetings_widget',
                '📅 جلسات آینده من',
                [$this, 'renderMeetingsWidget'],
                null,
                null,
                'side',
                'core'
            );
        }

        if ( current_user_can( 'persian_oa_access_tasks' ) ) {
            wp_add_dashboard_widget(
                'persian_oa_tasks_widget',
                '☑️ وظایف من',
                [$this, 'renderTasksWidget'],
                null,
                null,
                'side',
                'core'
            );
        }

        wp_add_dashboard_widget(
            'persian_oa_notifications_widget',
            '🔔 اعلان‌ها',
            [$this, 'renderNotificationsWidget'],
            null,
            null,
            'side',
            'default'
        );

        if ( current_user_can( 'persian_oa_view_reports' ) || current_user_can( 'persian_oa_manage_all_letters' ) ) {
            wp_add_dashboard_widget(
                'persian_oa_correspondence_stats_widget',
                '📊 آمار مکاتبات',
                [$this, 'renderCorrespondenceStatsWidget'],
                null,
                null,
                'normal',
                'high'
            );

            wp_add_dashboard_widget(
                'persian_oa_mini_chart_widget',
                '📈 روند ماهانه نامه‌ها',
                [$this, 'renderMiniChartWidget'],
                null,
                null,
                'normal',
                'core'
            );
        }

        if (
            current_user_can( 'persian_oa_create_letter' )
            || current_user_can( 'persian_oa_create_tasks' )
            || current_user_can( 'persian_oa_create_meetings' )
        ) {
            wp_add_dashboard_widget(
                'persian_oa_quick_actions_widget',
                '⚡ اقدامات سریع',
                [$this, 'renderQuickActionsWidget'],
                null,
                null,
                'side',
                'low'
            );
        }
    }

    /**
     * Cartable / Inbox widget
     */
    public function renderCartableWidget() {
        $userId = get_current_user_id();
        try {
            $stats = CartableService::getStatistics($userId);
        } catch (\Throwable $e) {
            $stats = ['inbox_unread' => 0, 'pending' => 0, 'starred' => 0, 'overdue' => 0];
        }
        $inboxUrl       = admin_url( 'admin.php?page=persian-oa-cartable-inbox' );
        $unreadInboxUrl = add_query_arg(
            [
                'page'                    => 'persian-oa-cartable-inbox',
                'unread'                  => '1',
                'persian_oa_filter_nonce' => wp_create_nonce( 'persian_oa_filter_inbox' ),
            ],
            admin_url( 'admin.php' )
        );
        ?>
        <div class="persian-oa-dw persian-oa-dw-cartable">
            <div class="persian-oa-dw-stats-row">
                <a href="<?php echo esc_url($unreadInboxUrl); ?>" class="persian-oa-dw-stat persian-oa-dw-stat-inbox">
                    <span class="persian-oa-dw-stat-value"><?php echo esc_html(number_format($stats['inbox_unread'])); ?></span>
                    <span class="persian-oa-dw-stat-label">خوانده نشده</span>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-cartable-pending')); ?>" class="persian-oa-dw-stat persian-oa-dw-stat-pending">
                    <span class="persian-oa-dw-stat-value"><?php echo esc_html(number_format($stats['pending'])); ?></span>
                    <span class="persian-oa-dw-stat-label">در انتظار</span>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-cartable-starred')); ?>" class="persian-oa-dw-stat persian-oa-dw-stat-starred">
                    <span class="persian-oa-dw-stat-value"><?php echo esc_html(number_format($stats['starred'])); ?></span>
                    <span class="persian-oa-dw-stat-label">ستاره‌دار</span>
                </a>
            </div>
            <?php if ($stats['overdue'] > 0): ?>
            <div class="persian-oa-dw-alert persian-oa-dw-alert-danger">
                <span class="dashicons dashicons-warning"></span>
                <?php echo esc_html(number_format($stats['overdue'])); ?> نامه سررسید گذشته
            </div>
            <?php endif; ?>
            <a href="<?php echo esc_url($inboxUrl); ?>" class="persian-oa-dw-link">مشاهده صندوق ورودی →</a>
        </div>
        <?php
    }

    /**
     * Upcoming meetings widget (scoped to current user)
     */
    public function renderMeetingsWidget() {
        $userId = get_current_user_id();
        try {
            $repo     = new MeetingRepository();
            $meetings = array_slice( $repo->findUpcoming( $userId ), 0, 5 );
        } catch (\Throwable $e) {
            $meetings = [];
        }
        $meetingsUrl = admin_url('admin.php?page=persian-oa-meetings');
        ?>
        <div class="persian-oa-dw persian-oa-dw-meetings">
            <?php if (empty($meetings)): ?>
                <div class="persian-oa-dw-empty">
                    <span class="persian-oa-dw-empty-icon">📅</span>
                    <p>جلسه‌ای در پیش‌رو ندارید</p>
                </div>
            <?php else: ?>
                <ul class="persian-oa-dw-list">
                    <?php foreach ($meetings as $m): ?>
                    <li class="persian-oa-dw-list-item">
                        <div class="persian-oa-dw-list-item-main">
                            <strong>
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-meetings&action=view&id=' . (int) $m->getId() ) ); ?>" style="text-decoration:none;color:inherit;">
                                    <?php echo esc_html( $m->getTitle() ?: '-' ); ?>
                                </a>
                            </strong>
                            <span class="persian-oa-dw-meta"><?php echo esc_html( JalaliDate::format( $m->getMeetingDate(), 'datetime' ) ); ?></span>
                            <?php if ( $m->getLocation() ): ?>
                            <span class="persian-oa-dw-location">📍 <?php echo esc_html( $m->getLocation() ); ?></span>
                            <?php endif; ?>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <a href="<?php echo esc_url($meetingsUrl); ?>" class="persian-oa-dw-link">همه جلسات →</a>
        </div>
        <?php
    }

    /**
     * My tasks widget (scoped to current user's assigned tasks)
     */
    public function renderTasksWidget() {
        $userId = get_current_user_id();
        $todo = 0;
        $inProgress = 0;
        $done = 0;
        $total = 0;
        try {
            $repo       = new TaskRepository();
            $counts     = $repo->countStatusByAssignee( $userId );
            $todo       = (int) ( $counts['todo'] ?? 0 );
            $inProgress = (int) ( $counts['in_progress'] ?? 0 ) + (int) ( $counts['review'] ?? 0 );
            $done       = (int) ( $counts['completed'] ?? 0 ) + (int) ( $counts['done'] ?? 0 );
            $total      = $todo + $inProgress + $done;
        } catch (\Throwable $e) {
            // Leave zeroes on error
        }
        $tasksUrl = admin_url('admin.php?page=persian-oa-tasks');
        ?>
        <div class="persian-oa-dw persian-oa-dw-tasks">
            <div class="persian-oa-dw-task-bars">
                <div class="persian-oa-dw-task-bar-row">
                    <span class="persian-oa-dw-task-bar-label">در انتظار</span>
                    <div class="persian-oa-dw-task-bar-wrap"><div class="persian-oa-dw-task-bar persian-oa-dw-task-bar-todo" style="width: <?php echo esc_attr( (string) ( $total ? min( 100, ( $todo / $total ) * 100 ) : 0 ) ); ?>%"></div></div>
                    <span class="persian-oa-dw-task-bar-num"><?php echo esc_html($todo); ?></span>
                </div>
                <div class="persian-oa-dw-task-bar-row">
                    <span class="persian-oa-dw-task-bar-label">در حال انجام</span>
                    <div class="persian-oa-dw-task-bar-wrap"><div class="persian-oa-dw-task-bar persian-oa-dw-task-bar-progress" style="width: <?php echo esc_attr( (string) ( $total ? min( 100, ( $inProgress / $total ) * 100 ) : 0 ) ); ?>%"></div></div>
                    <span class="persian-oa-dw-task-bar-num"><?php echo esc_html($inProgress); ?></span>
                </div>
                <div class="persian-oa-dw-task-bar-row">
                    <span class="persian-oa-dw-task-bar-label">انجام شده</span>
                    <div class="persian-oa-dw-task-bar-wrap"><div class="persian-oa-dw-task-bar persian-oa-dw-task-bar-done" style="width: <?php echo esc_attr( (string) ( $total ? min( 100, ( $done / $total ) * 100 ) : 0 ) ); ?>%"></div></div>
                    <span class="persian-oa-dw-task-bar-num"><?php echo esc_html($done); ?></span>
                </div>
            </div>
            <a href="<?php echo esc_url($tasksUrl); ?>" class="persian-oa-dw-link">مدیریت وظایف →</a>
        </div>
        <?php
    }

    /**
     * Notifications widget
     */
    public function renderNotificationsWidget() {
        $userId = get_current_user_id();
        try {
            $notifications = NotificationService::getUnread($userId, 5);
            $unreadCount = NotificationService::getUnreadCount($userId);
        } catch (\Throwable $e) {
            $notifications = [];
            $unreadCount = 0;
        }
        $notificationsUrl = admin_url( 'admin.php?page=persian-oa-notifications' );
        ?>
        <div class="persian-oa-dw persian-oa-dw-notifications">
            <?php if (empty($notifications)): ?>
                <div class="persian-oa-dw-empty">
                    <span class="persian-oa-dw-empty-icon">✅</span>
                    <p>اعلان جدیدی ندارید</p>
                </div>
            <?php else: ?>
                <ul class="persian-oa-dw-notif-list">
                    <?php foreach ($notifications as $n): ?>
                    <li class="persian-oa-dw-notif-item">
                        <?php $notifLink = NotificationService::openUrl( (int) $n->id ); ?>
                        <a href="<?php echo esc_url($notifLink); ?>">
                            <strong><?php echo esc_html($n->title ?? ''); ?></strong>
                            <span class="persian-oa-dw-notif-meta"><?php echo esc_html(JalaliDate::timeAgo($n->created_at ?? '')); ?></span>
                        </a>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($unreadCount > 0): ?>
            <a href="<?php echo esc_url($notificationsUrl); ?>" class="persian-oa-dw-link">مشاهده <?php echo esc_html(number_format($unreadCount)); ?> اعلان →</a>
            <?php else: ?>
            <a href="<?php echo esc_url($notificationsUrl); ?>" class="persian-oa-dw-link">مشاهده همه اعلان‌ها →</a>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Correspondence stats widget
     */
    public function renderCorrespondenceStatsWidget() {
        try {
            $summary = $this->reportService->getDashboardStats();
        } catch (\Throwable $e) {
            $summary = ['total_incoming' => 0, 'total_outgoing' => 0, 'total_internal' => 0];
        }
        $totalIncoming = $summary['total_incoming'] ?? 0;
        $totalOutgoing = $summary['total_outgoing'] ?? 0;
        $totalInternal = $summary['total_internal'] ?? 0;
        $total = $totalIncoming + $totalOutgoing + $totalInternal;
        ?>
        <div class="persian-oa-dw persian-oa-dw-stats">
            <div class="persian-oa-dw-stats-grid">
                <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-incoming-letters')); ?>" class="persian-oa-dw-stat-card persian-oa-dw-stat-incoming">
                    <span class="persian-oa-dw-stat-card-icon">📥</span>
                    <span class="persian-oa-dw-stat-card-value"><?php echo esc_html(number_format($totalIncoming)); ?></span>
                    <span class="persian-oa-dw-stat-card-label">وارده</span>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-outgoing')); ?>" class="persian-oa-dw-stat-card persian-oa-dw-stat-outgoing">
                    <span class="persian-oa-dw-stat-card-icon">📤</span>
                    <span class="persian-oa-dw-stat-card-value"><?php echo esc_html(number_format($totalOutgoing)); ?></span>
                    <span class="persian-oa-dw-stat-card-label">صادره</span>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-internal')); ?>" class="persian-oa-dw-stat-card persian-oa-dw-stat-internal">
                    <span class="persian-oa-dw-stat-card-icon">📝</span>
                    <span class="persian-oa-dw-stat-card-value"><?php echo esc_html(number_format($totalInternal)); ?></span>
                    <span class="persian-oa-dw-stat-card-label">داخلی</span>
                </a>
            </div>
        </div>
        <?php
    }

    /**
     * Mini chart widget
     */
    public function renderMiniChartWidget() {
        try {
            $chartData = $this->reportService->getChartData();
        } catch (\Throwable $e) {
            $chartData = ['trends' => ['labels' => [], 'incoming' => [], 'outgoing' => [], 'internal' => []]];
        }
        $labels   = $chartData['trends']['labels'] ?? [];
        $incoming = $chartData['trends']['incoming'] ?? [];
        $outgoing = $chartData['trends']['outgoing'] ?? [];
        $internal = $chartData['trends']['internal'] ?? [];

        wp_localize_script(
            'persian-oa-chartjs',
            'persianOaMiniChart',
            [
                'spec' => $this->getMiniChartConfig( $labels, $incoming, $outgoing, $internal ),
            ]
        );
        wp_add_inline_script(
            'persian-oa-chartjs',
            "(function(){function init(){var el=document.getElementById('persian_oa_mini_chart');if(!el||typeof Chart==='undefined'||typeof window.persianOaMiniChart==='undefined'||!window.persianOaMiniChart.spec)return;new Chart(el,window.persianOaMiniChart.spec);}if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',init);}else{init();}})();",
            'after'
        );
        ?>
        <div class="persian-oa-dw persian-oa-dw-chart">
            <div class="persian-oa-dw-chart-canvas-wrap">
                <canvas id="persian_oa_mini_chart" height="200"></canvas>
            </div>
        </div>
        <?php
    }

    /**
     * Quick actions widget
     */
    public function renderQuickActionsWidget() {
        ?>
        <div class="persian-oa-dw persian-oa-dw-actions">
            <?php if ( current_user_can( 'persian_oa_create_letter' ) ) : ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-incoming')); ?>" class="persian-oa-dw-action persian-oa-dw-action-primary">
                <span class="dashicons dashicons-email-alt"></span>
                ثبت نامه وارده
            </a>
            <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-outgoing&action=new')); ?>" class="persian-oa-dw-action persian-oa-dw-action-success">
                <span class="dashicons dashicons-editor-break"></span>
                ثبت نامه صادره
            </a>
            <?php endif; ?>
            <?php if ( current_user_can( 'persian_oa_create_tasks' ) ) : ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-tasks&action=new')); ?>" class="persian-oa-dw-action persian-oa-dw-action-info">
                <span class="dashicons dashicons-yes-alt"></span>
                ایجاد وظیفه
            </a>
            <?php endif; ?>
            <?php if ( current_user_can( 'persian_oa_create_meetings' ) ) : ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-meetings&action=new')); ?>" class="persian-oa-dw-action persian-oa-dw-action-warning">
                <span class="dashicons dashicons-calendar-alt"></span>
                ثبت جلسه
            </a>
            <?php endif; ?>
        </div>
        <?php
    }
}
