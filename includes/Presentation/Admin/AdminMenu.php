<?php
/**
 * Admin menu - loaded by plugin bootstrap only.
 * phpcs:ignore PluginCheck.Security.MissingDirectFileAccessProtection -- ABSPATH check follows namespace (PHP requires namespace first).
 */
namespace PersianOfficeAutomation\Presentation\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Presentation\Controllers\IncomingLetterController;
use PersianOfficeAutomation\Presentation\Controllers\OutgoingLetterController;
use PersianOfficeAutomation\Presentation\Controllers\TaskController;
use PersianOfficeAutomation\Presentation\Controllers\MeetingController;
use PersianOfficeAutomation\Presentation\Controllers\CalendarController;
use PersianOfficeAutomation\Presentation\Controllers\InternalLetterController;
use PersianOfficeAutomation\Presentation\Controllers\ReportController;
use PersianOfficeAutomation\Presentation\Controllers\OrgChartController;
use PersianOfficeAutomation\Presentation\Controllers\CartableController;
use PersianOfficeAutomation\Presentation\Controllers\SettingsController;
use PersianOfficeAutomation\Presentation\Controllers\LetterheadController;
use PersianOfficeAutomation\Presentation\Controllers\DailyNoteController;
use PersianOfficeAutomation\Presentation\Controllers\RequestController;
use PersianOfficeAutomation\Presentation\Controllers\LetterActionController;
use PersianOfficeAutomation\Presentation\Controllers\NotificationController;
use PersianOfficeAutomation\Presentation\Controllers\SecretariatController;
use PersianOfficeAutomation\Application\Services\NotificationService;
use PersianOfficeAutomation\Common\BusinessProcessHelper;

class AdminMenu {
    
    private $incomingController;
    private $outgoingController;
    private $taskController;
    private $meetingController;
    private $calendarController;
    private $internalController;
    private $reportController;
    private $orgChartController;
    private $cartableController;
    private $settingsController;
    private $letterheadController;
    private $dailyNoteController;
    private $requestController;
    private $letterActionController;
    private $notificationController;
    private $secretariatController;
    
    public function __construct() {
        $this->incomingController = new IncomingLetterController();
        $this->outgoingController = new OutgoingLetterController();
        $this->taskController = new TaskController();
        $this->meetingController = new MeetingController();
        $this->calendarController = new CalendarController();
        $this->internalController = new InternalLetterController();
        $this->reportController = new ReportController();
        $this->orgChartController = new OrgChartController();
        $this->cartableController = new CartableController();
        $this->settingsController    = new SettingsController();
        $this->letterheadController = new LetterheadController();
        $this->dailyNoteController  = new DailyNoteController();
        $this->requestController    = new RequestController();
        $this->letterActionController = new LetterActionController();
        $this->notificationController = new NotificationController();
        $this->secretariatController  = new SecretariatController();
        
        add_action('admin_menu', [$this, 'registerMenus']);
        add_action('admin_post_persian_oa_save_incoming_letter', [$this->incomingController, 'handleSubmit']);
        add_action('admin_post_persian_oa_save_outgoing_letter', [$this->outgoingController, 'handleSubmit']);
        add_action('admin_post_persian_oa_delete_letter', [$this->letterActionController, 'handleDelete']);
        add_action('admin_post_persian_oa_letter_status', [$this->letterActionController, 'handleStatus']);
        add_action('admin_post_persian_oa_outgoing_decision', [$this->letterActionController, 'handleOutgoingDecision']);
        add_action('admin_post_persian_oa_record_letter_reply', [$this->letterActionController, 'handleRecordReply']);
        add_action('admin_post_persian_oa_delete_letter_attachment', [$this->letterActionController, 'handleDeleteAttachment']);
        add_action('admin_post_persian_oa_open_notification', [$this->notificationController, 'handleOpen']);
        add_action('admin_post_persian_oa_delete_notification', [$this->notificationController, 'handleDelete']);
        add_action('admin_post_persian_oa_notifications_mark_all', [$this->notificationController, 'handleMarkAll']);
        add_action('admin_post_persian_oa_notification_settings', [$this->notificationController, 'handleSettings']);
        add_action('admin_post_persian_oa_create_task', [$this->taskController, 'handleCreate']);
        add_action('admin_post_persian_oa_edit_task', [$this->taskController, 'handleEdit']);
        add_action('admin_post_persian_oa_create_meeting', [$this->meetingController, 'handleCreate']);
        add_action('admin_post_persian_oa_update_meeting', [$this->meetingController, 'handleEdit']);
        add_action('admin_post_persian_oa_delete_meeting', [$this->meetingController, 'handleDelete']);
        add_action('admin_post_persian_oa_save_referral', [$this->incomingController, 'handleReferral']);
        add_action('admin_post_persian_oa_save_general_settings', [$this->settingsController, 'handleGeneralSettings']);
        add_action('admin_post_persian_oa_save_upload_settings', [$this->settingsController, 'handleUploadSettings']);
        add_action('admin_post_persian_oa_save_workflow_settings', [$this->settingsController, 'handleWorkflowSettings']);
        add_action('admin_post_persian_oa_save_business_process_settings', [$this->settingsController, 'handleBusinessProcessSettings']);
        add_action('admin_post_persian_oa_save_category_settings', [$this->settingsController, 'handleCategorySettings']);
        add_action('admin_post_persian_oa_save_numbering_settings', [$this->settingsController, 'handleNumberingSettings']);
        add_action('admin_post_persian_oa_save_advanced_settings', [$this->settingsController, 'handleAdvancedSettings']);
        add_action('admin_post_persian_oa_save_org_chart', [$this->orgChartController, 'handleSave']);
        add_action('admin_post_persian_oa_create_request', [$this->requestController, 'handleCreate']);
        add_action('admin_post_persian_oa_decide_request', [$this->requestController, 'handleDecide']);
        add_action('admin_post_persian_oa_letter_comment', [$this->incomingController, 'handleLetterComment']);
        add_action('admin_post_persian_oa_referral_response', [$this->incomingController, 'handleReferralResponse']);
        add_action('admin_post_persian_oa_save_minutes', [$this->meetingController, 'handleSaveMinutes']);
        add_action('admin_post_persian_oa_meeting_attendance', [$this->meetingController, 'handleAttendance']);
        add_action('admin_post_persian_oa_save_user_roles', [$this, 'handleSaveUserRoles']);
        add_action('admin_post_persian_oa_create_internal_letter', [$this->internalController, 'handleCreate']);
        add_action('admin_post_persian_oa_save_letterhead', [$this->letterheadController, 'handleSave']);
        add_action('admin_post_persian_oa_delete_letterhead', [$this->letterheadController, 'handleDelete']);
        add_action('admin_post_persian_oa_save_secretariat', [$this->secretariatController, 'handleSave']);
        add_action('admin_post_persian_oa_delete_secretariat', [$this->secretariatController, 'handleDelete']);
        add_action('admin_post_persian_oa_save_daily_note', [$this->dailyNoteController, 'handleSave']);
        add_action('admin_post_persian_oa_delete_daily_note', [$this->dailyNoteController, 'handleDelete']);
		add_action('admin_post_persian_oa_letter_export', [$this->letterActionController, 'handleExport']);
		add_action('admin_post_persian_oa_export_letters_csv', [$this->letterActionController, 'handleExportCsv']);
		add_action('admin_post_persian_oa_export_reports', [$this->reportController, 'exportCsv']);
        
        // AJAX actions for cartable
        add_action('wp_ajax_persian_oa_toggle_star', [$this->cartableController, 'ajaxToggleStar']);
        add_action('wp_ajax_persian_oa_mark_as_read', [$this->cartableController, 'ajaxMarkAsRead']);
        add_action('wp_ajax_persian_oa_get_unread_count', [$this->cartableController, 'ajaxGetUnreadCount']);
        add_action('wp_ajax_persian_oa_get_notifications', [$this->cartableController, 'ajaxGetNotifications']);
        add_action('wp_ajax_persian_oa_mark_notification_as_read', [$this->cartableController, 'ajaxMarkNotificationAsRead']);
        add_action('wp_ajax_persian_oa_mark_all_notifications_read', [$this->cartableController, 'ajaxMarkAllNotificationsAsRead']);
        add_action('wp_ajax_persian_oa_get_circulation_history', [$this->cartableController, 'ajaxGetCirculationHistory']);

        // AJAX actions for tasks
        add_action('wp_ajax_persian_oa_task_update_status', [$this->taskController, 'ajaxUpdateStatus']);
        add_action('wp_ajax_persian_oa_task_update_checklist', [$this->taskController, 'ajaxUpdateChecklist']);
        add_action('wp_ajax_persian_oa_task_delete', [$this->taskController, 'ajaxDelete']);
        add_action('wp_ajax_persian_oa_task_add_comment', [$this->taskController, 'ajaxAddComment']);
        add_action('wp_ajax_persian_oa_task_add_time_log', [$this->taskController, 'ajaxAddTimeLog']);
        add_action('wp_ajax_persian_oa_task_update_description', [$this->taskController, 'ajaxUpdateDescription']);
    }

    public function registerMenus() {
        // Main menu
        add_menu_page(
            'دبیرخانه اتوماسیون',
            'اتوماسیون اداری',
            'persian_oa_access',
            'office-automation',
            [$this, 'renderDashboard'],
            'dashicons-clipboard',
            30
        );

        add_submenu_page('office-automation', 'داشبورد', '📊 داشبورد', 'persian_oa_access', 'office-automation', [$this, 'renderDashboard']);
        
        // Cartable Menu
        add_submenu_page('office-automation', 'صندوق ورودی', '📥 صندوق ورودی', 'persian_oa_access', 'persian-oa-cartable-inbox', [$this, 'renderCartableInbox']);
        $unread_notifications = NotificationService::getUnreadCount( get_current_user_id() );
        add_submenu_page(
            'office-automation',
            'اعلان‌ها',
            '🔔 اعلان‌ها' . ( $unread_notifications ? ' <span class="awaiting-mod">' . (int) $unread_notifications . '</span>' : '' ),
            'persian_oa_access',
            'persian-oa-notifications',
            [ $this->notificationController, 'render' ]
        );
        
        // Incoming letters - with two menu slugs for compatibility
        add_submenu_page('office-automation', 'ثبت نامه وارده', '➕ ثبت نامه وارده', 'persian_oa_create_letter', 'persian-oa-incoming', [$this, 'renderIncomingNew']);
        if ( current_user_can( 'persian_oa_view_letter' ) ) {
            add_submenu_page('office-automation', 'نامه‌های وارده', '📨 نامه‌های وارده', 'persian_oa_view_letter', 'persian-oa-incoming-letters', [$this, 'renderIncoming']);
            add_submenu_page('office-automation', 'نامه‌های صادره', '📄 نامه‌های صادره', 'persian_oa_view_letter', 'persian-oa-outgoing', [$this, 'renderOutgoing']);
            add_submenu_page('office-automation', 'مکاتبات داخلی', '📝 داخلی', 'persian_oa_view_letter', 'persian-oa-internal', [$this->internalController, 'renderList']);
        } else {
            // Hidden routes so referral/CC/internal stakeholders (or create-only users) can open permitted letters.
            add_submenu_page(null, 'نامه‌های وارده', 'نامه‌های وارده', 'persian_oa_access', 'persian-oa-incoming-letters', [$this, 'renderIncoming']);
            add_submenu_page(null, 'نامه‌های صادره', 'نامه‌های صادره', 'persian_oa_access', 'persian-oa-outgoing', [$this, 'renderOutgoing']);
            add_submenu_page(null, 'مکاتبات داخلی', 'مکاتبات داخلی', 'persian_oa_access', 'persian-oa-internal', [$this->internalController, 'renderList']);
        }
        add_submenu_page('office-automation', 'مدیریت وظایف', '☑️ وظایف', 'persian_oa_access_tasks', 'persian-oa-tasks', [$this, 'renderTasks']);
        add_submenu_page('office-automation', 'مدیریت جلسات', '📅 جلسات', 'persian_oa_access_meetings', 'persian-oa-meetings', [$this, 'renderMeetings']);
        add_submenu_page('office-automation', 'یادداشت‌های روزانه فردی', '📓 یادداشت روزانه', 'persian_oa_access', 'persian-oa-daily-notes', [$this->dailyNoteController, 'render']);
        add_submenu_page('office-automation', 'تقویم', '📅 تقویم', 'persian_oa_access', 'persian-oa-calendar', [$this->calendarController, 'render']);
        add_submenu_page('office-automation', 'گزارشات', '📈 گزارشات', 'persian_oa_view_reports', 'persian-oa-reports', [$this->reportController, 'render']);

        if ( BusinessProcessHelper::isEnabled() ) {
            add_submenu_page( 'office-automation', 'مدیریت فرآیندهای کسب و کار', '🔄 فرآیندهای کسب و کار', 'persian_oa_manage_settings', 'persian-oa-business-process', [ $this, 'renderBusinessProcessHub' ] );
            add_submenu_page( 'office-automation', 'چارت سازمانی', '🌳 چارت سازمانی', 'persian_oa_manage_settings', 'persian-oa-org-chart', [ $this->orgChartController, 'render' ] );
            add_submenu_page( 'office-automation', 'درخواست‌های فرآیندی', '📋 درخواست‌ها', 'persian_oa_view_letter', 'persian-oa-requests', [ $this->requestController, 'render' ] );
        }

        // Secondary Cartable Items
        add_submenu_page('office-automation', 'ارسالی‌های من', '📤 ارسالی‌های من', 'persian_oa_access', 'persian-oa-cartable-sent', [$this, 'renderCartableSent']);
        add_submenu_page('office-automation', 'در انتظار', '⏳ در انتظار', 'persian_oa_access', 'persian-oa-cartable-pending', [$this, 'renderCartablePending']);
        add_submenu_page('office-automation', 'ستاره‌دار', '⭐ ستاره‌دار', 'persian_oa_access', 'persian-oa-cartable-starred', [$this, 'renderCartableStarred']);
        add_submenu_page('office-automation', 'آرشیو', '🗄️ آرشیو', 'persian_oa_access', 'persian-oa-cartable-archive', [$this, 'renderCartableArchive']);
        add_submenu_page('office-automation', 'پاسخ داده شده', '✅ پاسخ داده شده', 'persian_oa_access', 'persian-oa-cartable-replied', [$this, 'renderCartableReplied']);
        
        add_submenu_page('office-automation', 'مدیریت دبیرخانه‌ها', '🏢 دبیرخانه‌ها', 'persian_oa_manage_settings', 'persian-oa-secretariats', [$this->secretariatController, 'render']);
        add_submenu_page('office-automation', 'سربرگ نامه‌ها', '🖋️ سربرگ‌ها', 'persian_oa_manage_settings', 'persian-oa-letterheads', [$this->letterheadController, 'render']);
        add_submenu_page('office-automation', 'مدیریت کاربران', '👥 کاربران', 'persian_oa_manage_users', 'persian-oa-users', [$this, 'renderUsers']);
        add_submenu_page('office-automation', 'تنظیمات', '⚙️ تنظیمات', 'persian_oa_manage_settings', 'persian-oa-settings', [$this, 'renderSettings']);
    }

    public function renderDashboard() { 
        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/dashboard.php'; 
    }
    
    /**
     * Per-letter access (view / edit) is decided inside the controller, so referral
     * recipients without the register capability can still open their letter.
     */
    public function renderIncoming() { 
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET used for view routing.
        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
        $get_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( $action === 'new' || ( ( $action === 'edit' || $action === 'view' ) && $get_id ) ) {
            $this->incomingController->renderForm();
        } else {
            $this->incomingController->renderList();
        }
    }
    
    public function renderIncomingNew() {
        $this->incomingController->renderForm();
    }
    
    public function renderOutgoing() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET used for view routing; admin-only.
        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
        $get_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( $action === 'new' ) {
            $this->outgoingController->renderForm();
        } elseif ( ( $action === 'view' || $action === 'edit' ) && $get_id ) {
            $this->outgoingController->renderForm();
        } else {
            $this->outgoingController->renderList();
        }
    }
    
    public function renderTasks() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET used for view routing; admin-only.
        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
        if ( $action === 'new' ) {
            $this->taskController->renderCreate();
        } else {
            $this->taskController->renderList();
        }
    }

    public function renderMeetings() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET used for view routing; admin-only.
        $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
        $get_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( $action === 'new' ) {
            $this->meetingController->renderCreate();
        } elseif ( $action === 'edit' && $get_id ) {
            $this->meetingController->renderEdit();
        } elseif ( $action === 'view' && $get_id ) {
            $this->meetingController->renderView();
        } else {
            $this->meetingController->renderList();
        }
    }
    
    public function renderUsers() { 
        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/users.php'; 
    }
    
    public function renderSettings() {
        $this->settingsController->renderSettings();
    }

    public function renderBusinessProcessHub() {
        if ( ! current_user_can( 'persian_oa_manage_settings' ) ) {
            wp_die( 'شما مجوز دسترسی به این بخش را ندارید.' );
        }
        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/business-process-hub.php';
    }
    
    // Cartable Views
    public function renderCartableInbox() {
        $this->cartableController->renderInbox();
    }
    
    public function renderCartableSent() {
        $this->cartableController->renderSent();
    }
    
    public function renderCartablePending() {
        $this->cartableController->renderPending();
    }
    
    public function renderCartableStarred() {
        $this->cartableController->renderStarred();
    }
    
    public function renderCartableArchive() {
        $this->cartableController->renderArchive();
    }

    public function renderCartableReplied() {
        $this->cartableController->renderReplied();
    }

    public function handleSaveUserRoles() {
        if ( ! isset( $_POST['persian_oa_users_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['persian_oa_users_nonce'] ) ), 'persian_oa_save_user_roles' ) ) {
            wp_die( 'امنیت فرم تایید نشد.' );
        }
        if ( ! current_user_can( 'persian_oa_manage_users' ) ) {
            wp_die( 'شما مجوز مدیریت کاربران را ندارید.', '', [ 'response' => 403 ] );
        }

        $is_wp_admin = current_user_can( 'manage_options' );
        $allowed     = $is_wp_admin
            ? [ 'administrator', 'persian_oa_manager', 'persian_oa_staff', 'persian_oa_user', 'editor', 'author', 'subscriber' ]
            : [ 'persian_oa_manager', 'persian_oa_staff', 'persian_oa_user', 'subscriber' ];

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Values sanitized below.
        $roles = isset( $_POST['user_role'] ) ? wp_unslash( $_POST['user_role'] ) : [];
        if ( is_array( $roles ) ) {
            $current_user_id = get_current_user_id();
            foreach ( $roles as $user_id => $role ) {
                $user_id = (int) $user_id;
                $role    = sanitize_key( (string) $role );
                if ( $user_id <= 0 || ! in_array( $role, $allowed, true ) ) {
                    continue;
                }
                $user = get_userdata( $user_id );
                if ( ! $user ) {
                    continue;
                }
                $target_roles = array_values( (array) $user->roles );
                $other_roles  = array_diff( $target_roles, $allowed );
                // Non-WP-admins cannot modify WordPress privileged/content roles (admin, editor, author, contributor, custom) or their own role.
                if ( ! $is_wp_admin ) {
                    $has_other_role = ! empty( $other_roles );
                    if ( $user_id === $current_user_id || user_can( $user, 'manage_options' ) || user_can( $user, 'edit_posts' ) || $has_other_role ) {
                        continue;
                    }
                }
                // Prevent a WordPress administrator from demoting themselves here.
                if ( $user_id === $current_user_id && user_can( $user, 'manage_options' ) && $role !== 'administrator' ) {
                    continue;
                }
                $managed_hit  = array_values( array_intersect( $target_roles, $allowed ) );
                $current_role = ! empty( $managed_hit ) ? $managed_hit[0] : ( ! empty( $target_roles ) ? $target_roles[0] : 'subscriber' );
                if ( $current_role === $role ) {
                    continue;
                }
                if ( empty( $other_roles ) ) {
                    $user->set_role( $role );
                } else {
                    foreach ( $managed_hit as $old_role ) {
                        $user->remove_role( $old_role );
                    }
                    $user->add_role( $role );
                }
            }
        }

        wp_safe_redirect( add_query_arg( [ 'page' => 'persian-oa-users', 'message' => 'saved' ], admin_url( 'admin.php' ) ) );
        exit;
    }
}

