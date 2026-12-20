<?php
/**
 * Frontend shortcode and assets - loaded by plugin bootstrap only.
 * phpcs:ignore PluginCheck.Security.MissingDirectFileAccessProtection -- ABSPATH check follows namespace (PHP requires namespace first).
 * phpcs:disable WordPress.Security.NonceVerification.Recommended -- Shortcode output; GET/POST handled in controllers with nonce.
 */
namespace PersianOfficeAutomation\Presentation\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Common\BusinessProcessHelper;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Presentation\Controllers\CartableController;
use PersianOfficeAutomation\Presentation\Controllers\IncomingLetterController;
use PersianOfficeAutomation\Presentation\Controllers\OutgoingLetterController;
use PersianOfficeAutomation\Presentation\Controllers\SettingsController;
use PersianOfficeAutomation\Presentation\Controllers\TaskController;
use PersianOfficeAutomation\Presentation\Controllers\MeetingController;
use PersianOfficeAutomation\Presentation\Controllers\CalendarController;
use PersianOfficeAutomation\Presentation\Controllers\InternalLetterController;
use PersianOfficeAutomation\Presentation\Controllers\DailyNoteController;
use PersianOfficeAutomation\Presentation\Controllers\NotificationController;
use PersianOfficeAutomation\Presentation\Controllers\ReportController;
use PersianOfficeAutomation\Presentation\Controllers\LetterheadController;
use PersianOfficeAutomation\Presentation\Controllers\RequestController;
use PersianOfficeAutomation\Presentation\Controllers\OrgChartController;
use PersianOfficeAutomation\Presentation\Controllers\SecretariatController;

class ShortcodeManager {
    private $cartableController;
    private $incomingController;
    private $outgoingController;
    private $settingsController;
    private $taskController;
    private $meetingController;
    private $calendarController;
    private $internalController;
    private $dailyNoteController;
    private $notificationController;
    private $reportController;
    private $letterheadController;
    private $requestController;
    private $orgChartController;
    private $secretariatController;

    public function __construct() {
        $this->cartableController = new CartableController();
        $this->incomingController = new IncomingLetterController();
        $this->outgoingController = new OutgoingLetterController();
        $this->settingsController = new SettingsController();
        $this->taskController     = new TaskController();
        $this->meetingController  = new MeetingController();
        $this->calendarController = new CalendarController();
        $this->internalController = new InternalLetterController();
        $this->dailyNoteController = new DailyNoteController();
        $this->notificationController = new NotificationController();
        $this->reportController = new ReportController();
        $this->letterheadController = new LetterheadController();
        $this->requestController = new RequestController();
        $this->orgChartController = new OrgChartController();
        $this->secretariatController = new SecretariatController();

        add_shortcode( PERSIAN_OA_SHORTCODE_TAG, [ $this, 'renderShortcode' ] );
        add_shortcode( PERSIAN_OA_SHORTCODE_LEGACY, [ $this, 'renderShortcode' ] );
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
        
        // Handle custom redirects for frontend forms
        add_filter('wp_redirect', [$this, 'handleRedirect'], 10, 2);
    }

    /**
     * Enqueue assets if shortcode is present
     */
    public function enqueueAssets() {
        global $post;
        
        // Enqueue if the current post contains the registered shortcode (or legacy tag for asset compatibility).
        if ( ! is_a( $post, 'WP_Post' ) ) {
            return;
        }
        $content = (string) $post->post_content;
        if ( ! has_shortcode( $content, PERSIAN_OA_SHORTCODE_TAG ) && ! has_shortcode( $content, PERSIAN_OA_SHORTCODE_LEGACY ) ) {
            return;
        }

        // Vazirmatn Font - Local plugin directory (Plugin Check: no external URLs).
        // phpcs:ignore PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent -- Local URL via plugin_dir_url().
        wp_enqueue_style( 'vazirmatn', plugin_dir_url( PERSIAN_OA_PLUGIN_FILE ) . 'assets/fonts/vazirmatn/style.css', [], '33.003' );
        
        // Inline styles for font - Scoped to .persian-oa-wrap
        wp_add_inline_style('vazirmatn', '
            .persian-oa-wrap {
                font-family: "Vazirmatn", "Tahoma", "Iranian Sans", "Arial", sans-serif !important;
            }
            .persian-oa-wrap * {
                font-family: "Vazirmatn", "Tahoma", "Iranian Sans", "Arial", sans-serif;
            }
            .persian-oa-wrap .persian-oa-lh-basmala,
            .persian-oa-wrap #prev_basmala {
                font-family: "IranNastaliq", "Nastaliq", "Vazirmatn", serif !important;
            }
        ');
        
        // Dashicons for task/report icons on frontend
        wp_enqueue_style( 'dashicons' );

        // Main CSS
        wp_enqueue_style('persian-oa-admin', PERSIAN_OA_ASSETS_URL . 'css/admin.css', ['vazirmatn', 'dashicons'], PERSIAN_OA_VERSION);
        
        // Fix for admin styles on frontend
        wp_add_inline_style('persian-oa-admin', '
            /* Frontend specific fixes */
            .persian-oa-wrap {
                margin: 20px 0;
                background: #f9fafb;
                border-radius: 8px;
                padding: 20px;
            }
        ');
        
        // Ensure jQuery is loaded
        wp_enqueue_script('jquery');

        // Simple Persian Date Picker
        wp_enqueue_script('simple-persian-datepicker', PERSIAN_OA_ASSETS_URL . 'js/vendor/simple-persian-datepicker.js', [], PERSIAN_OA_VERSION, true);

        // View-specific assets on frontend (mirroring AssetManager)
        $current_page     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        $admin_deps       = [ 'jquery', 'simple-persian-datepicker' ];
        $is_letter_page   = in_array( $current_page, [ 'persian-oa-incoming', 'persian-oa-incoming-letters', 'persian-oa-outgoing', 'persian-oa-internal' ], true );
        $is_cartable_page = strpos( $current_page, 'persian-oa-cartable-' ) === 0;

        if ( $current_page === '' || $current_page === 'dashboard' || $current_page === 'office-automation' || $current_page === 'persian-oa-reports' ) {
            wp_enqueue_script('chartjs', PERSIAN_OA_ASSETS_URL . 'js/vendor/chart.umd.min.js', [], '4.4.7', true);
            $admin_deps[] = 'chartjs';
        }

        if ( $is_letter_page || $is_cartable_page ) {
            wp_enqueue_script('mermaid', PERSIAN_OA_ASSETS_URL . 'js/vendor/mermaid.min.js', [], '10.6.1', true);
            $admin_deps[] = 'mermaid';
        }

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

        if ( $current_page === 'persian-oa-tasks' ) {
            wp_enqueue_style( 'persian-oa-tasks', PERSIAN_OA_ASSETS_URL . 'css/tasks.css', [ 'persian-oa-admin' ], PERSIAN_OA_VERSION );
            wp_enqueue_script( 'persian-oa-tasks', PERSIAN_OA_ASSETS_URL . 'js/tasks.js', [ 'jquery', 'simple-persian-datepicker', 'persian-oa-admin' ], PERSIAN_OA_VERSION, true );
        }
        if ( $current_page === 'persian-oa-reports' ) {
            wp_enqueue_style( 'persian-oa-reports', PERSIAN_OA_ASSETS_URL . 'css/reports.css', [ 'persian-oa-admin', 'dashicons' ], PERSIAN_OA_VERSION );
        }
    }

    /**
     * Render the shortcode
     */
    public function renderShortcode($atts) {
        if (!is_user_logged_in()) {
            return '<div class="persian-oa-message persian-oa-error" style="padding: 20px; background: #fee2e2; color: #b91c1c; border-radius: 8px; text-align: center;">لطفا برای دسترسی به اتوماسیون اداری، ابتدا وارد سایت شوید.</div>';
        }
        if ( ! current_user_can( 'persian_oa_access' ) ) {
            return '<div class="persian-oa-message persian-oa-error" style="padding: 20px; background: #fee2e2; color: #b91c1c; border-radius: 8px; text-align: center;">شما مجوز دسترسی به سامانه اتوماسیون اداری را ندارید.</div>';
        }

        UIHelper::beginFrontend();

        // Parse attributes
        $atts = shortcode_atts([
            'default_view' => 'dashboard'
        ], $atts);

        // Determine view (sanitized)
        $view = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : $atts['default_view'];
        if ( empty( $view ) ) {
            $view = $atts['default_view'];
        }
        
        // Add hidden field for frontend detection to forms if needed
        // But since we can't easily inject into existing views without JS or editing files,
        // we might rely on the referer check in handleRedirect.

        ob_start();
        
        echo '<div class="persian-oa-wrap persian-oa-frontend-view">';
        
        // Navigation Bar for Frontend
        $this->renderFrontendNav($view);

        switch ($view) {
            case 'persian-oa-incoming':
            case 'persian-oa-incoming-letters':
                $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
                $get_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
                if ( ( $action === 'new' ) || $view === 'persian-oa-incoming' ) {
                    if ( ! current_user_can( 'persian_oa_create_letter' ) && ! current_user_can( 'manage_options' ) ) {
                        echo '<div class="persian-oa-alert persian-oa-alert-danger">شما مجوز ایجاد نامه ندارید.</div>';
                    } else {
                        $this->incomingController->renderForm();
                    }
                } elseif ( ( $action === 'edit' || $action === 'view' ) && $get_id ) {
                    // Per-letter access (including referrals) is enforced inside IncomingLetterController::renderForm().
                    $this->incomingController->renderForm();
                } elseif ( ! current_user_can( 'persian_oa_view_letter' ) && ! current_user_can( 'manage_options' ) ) {
                    echo '<div class="persian-oa-alert persian-oa-alert-danger">شما مجوز دسترسی به این بخش را ندارید.</div>';
                } else {
                    $this->incomingController->renderList();
                }
                break;

            case 'persian-oa-outgoing':
                $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
                $get_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
                if ( $action === 'new' ) {
                    if ( ! current_user_can( 'persian_oa_create_letter' ) && ! current_user_can( 'manage_options' ) ) {
                        echo '<div class="persian-oa-alert persian-oa-alert-danger">شما مجوز ایجاد نامه ندارید.</div>';
                    } else {
                        $this->outgoingController->renderForm();
                    }
                } elseif ( ( $action === 'view' || $action === 'edit' ) && $get_id ) {
                    $this->outgoingController->renderForm();
                } elseif ( ! current_user_can( 'persian_oa_view_letter' ) && ! current_user_can( 'manage_options' ) ) {
                    echo '<div class="persian-oa-alert persian-oa-alert-danger">شما مجوز دسترسی به این بخش را ندارید.</div>';
                } else {
                    $this->outgoingController->renderList();
                }
                break;
                
            case 'persian-oa-cartable-inbox':
                $this->cartableController->renderInbox();
                break;
                
            case 'persian-oa-cartable-sent':
                $this->cartableController->renderSent();
                break;
                
            case 'persian-oa-cartable-pending':
                $this->cartableController->renderPending();
                break;
                
            case 'persian-oa-cartable-starred':
                $this->cartableController->renderStarred();
                break;
                
            case 'persian-oa-cartable-archive':
                $this->cartableController->renderArchive();
                break;

            case 'persian-oa-cartable-replied':
                $this->cartableController->renderReplied();
                break;

            case 'persian-oa-tasks':
                if ( ! current_user_can( 'persian_oa_access_tasks' ) ) {
                    echo '<div class="persian-oa-alert persian-oa-alert-danger">شما مجوز دسترسی به وظایف را ندارید.</div>';
                } else {
                    $this->taskController->renderList();
                }
                break;

            case 'persian-oa-meetings':
                if ( ! current_user_can( 'persian_oa_access_meetings' ) ) {
                    echo '<div class="persian-oa-alert persian-oa-alert-danger">شما مجوز دسترسی به جلسات را ندارید.</div>';
                } else {
                    $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
                    $get_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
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
                break;

            case 'persian-oa-notifications':
                $this->notificationController->render();
                break;

            case 'persian-oa-reports':
                if ( ! current_user_can( 'persian_oa_view_reports' ) ) {
                    echo '<div class="persian-oa-alert persian-oa-alert-danger">دسترسی محدود شده است.</div>';
                } else {
                    $this->reportController->render();
                }
                break;

            case 'persian-oa-secretariats':
                if ( ! current_user_can( 'persian_oa_manage_settings' ) ) {
                    echo '<div class="persian-oa-alert persian-oa-alert-danger">دسترسی محدود شده است.</div>';
                } else {
                    $this->secretariatController->render();
                }
                break;

            case 'persian-oa-letterheads':
                if ( ! current_user_can( 'persian_oa_manage_settings' ) ) {
                    echo '<div class="persian-oa-alert persian-oa-alert-danger">دسترسی محدود شده است.</div>';
                } else {
                    $this->letterheadController->render();
                }
                break;

            case 'persian-oa-requests':
                if ( ! BusinessProcessHelper::isEnabled() || ! current_user_can( 'persian_oa_view_letter' ) ) {
                    echo '<div class="persian-oa-alert persian-oa-alert-danger">درخواست‌های فرآیندی در دسترس نیست.</div>';
                } else {
                    $this->requestController->render();
                }
                break;

            case 'persian-oa-org-chart':
                if ( ! BusinessProcessHelper::isEnabled() || ! current_user_can( 'persian_oa_manage_settings' ) ) {
                    echo '<div class="persian-oa-alert persian-oa-alert-danger">دسترسی محدود شده است.</div>';
                } else {
                    $this->orgChartController->render();
                }
                break;

            case 'persian-oa-calendar':
                $this->calendarController->render();
                break;

            case 'persian-oa-internal':
                $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
                $get_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
                if ( $action === 'view' && $get_id ) {
                    $this->internalController->renderList();
                } elseif ( ! current_user_can( 'persian_oa_view_letter' ) && ! current_user_can( 'manage_options' ) ) {
                    echo '<div class="persian-oa-alert persian-oa-alert-danger">شما مجوز دسترسی به این بخش را ندارید.</div>';
                } else {
                    $this->internalController->renderList();
                }
                break;

            case 'persian-oa-daily-notes':
                $this->dailyNoteController->render();
                break;
                
            case 'persian-oa-users':
                 if ( current_user_can( 'persian_oa_manage_users' ) ) {
                    require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/users.php';
                 } else {
                    echo '<div class="persian-oa-alert persian-oa-alert-danger">دسترسی محدود شده است.</div>';
                 }
                break;
                
            case 'persian-oa-settings':
                 if ( current_user_can( 'persian_oa_manage_settings' ) ) {
                    $this->settingsController->renderSettings();
                 } else {
                    echo '<div class="persian-oa-alert persian-oa-alert-danger">دسترسی محدود شده است.</div>';
                 }
                break;

            case 'dashboard':
            default:
                require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/dashboard.php';
                break;
        }

        echo '</div>'; // End persian-oa-wrap

        return ob_get_clean();
    }
    
    /**
     * Render a simple navigation menu for frontend usage
     */
    private function renderFrontendNav($current_view) {
        $menu_items = [
            'dashboard' => ['title' => 'داشبورد', 'icon' => '📊'],
            'persian-oa-incoming-letters' => ['title' => 'نامه‌های وارده', 'icon' => '📥'],
            'persian-oa-outgoing' => ['title' => 'نامه‌های صادره', 'icon' => '📤'],
            'persian-oa-internal' => ['title' => 'داخلی', 'icon' => '📝'],
            'persian-oa-cartable-inbox' => ['title' => 'کارتابل', 'icon' => '💼'],
            'persian-oa-notifications' => ['title' => 'اعلان‌ها', 'icon' => '🔔'],
            'persian-oa-tasks' => ['title' => 'وظایف', 'icon' => '☑️'],
            'persian-oa-meetings' => ['title' => 'جلسات', 'icon' => '📅'],
            'persian-oa-calendar' => ['title' => 'تقویم', 'icon' => '🗓️'],
            'persian-oa-daily-notes' => ['title' => 'یادداشت', 'icon' => '📓'],
        ];

        if ( ! current_user_can( 'persian_oa_view_letter' ) ) {
            unset( $menu_items['persian-oa-incoming-letters'], $menu_items['persian-oa-outgoing'], $menu_items['persian-oa-internal'] );
        }
        if ( ! current_user_can( 'persian_oa_access_tasks' ) ) {
            unset( $menu_items['persian-oa-tasks'] );
        }
        if ( ! current_user_can( 'persian_oa_access_meetings' ) ) {
            unset( $menu_items['persian-oa-meetings'] );
        }
        if ( BusinessProcessHelper::isEnabled() && current_user_can( 'persian_oa_view_letter' ) ) {
            $menu_items['persian-oa-requests'] = ['title' => 'درخواست‌ها', 'icon' => '📋'];
        }
        if ( current_user_can( 'persian_oa_view_reports' ) ) {
            $menu_items['persian-oa-reports'] = ['title' => 'گزارش', 'icon' => '📈'];
        }
        if ( current_user_can( 'persian_oa_manage_settings' ) ) {
            $menu_items['persian-oa-secretariats'] = ['title' => 'دبیرخانه‌ها', 'icon' => '🏢'];
            $menu_items['persian-oa-letterheads'] = ['title' => 'سربرگ', 'icon' => '🖋️'];
            $menu_items['persian-oa-settings'] = ['title' => 'تنظیمات', 'icon' => '⚙️'];
            if ( BusinessProcessHelper::isEnabled() ) {
                $menu_items['persian-oa-org-chart'] = ['title' => 'چارت', 'icon' => '🌳'];
            }
        }
        if ( current_user_can( 'persian_oa_manage_users' ) ) {
            $menu_items['persian-oa-users'] = ['title' => 'کاربران', 'icon' => '👥'];
        }
        
        echo '<div class="persian-oa-frontend-nav" style="margin-bottom: 20px; border-bottom: 1px solid #e5e7eb; padding-bottom: 10px; display: flex; gap: 10px; flex-wrap: wrap;">';
        foreach ( $menu_items as $slug => $item ) {
            $active = ( $slug === $current_view || ( $slug === 'persian-oa-incoming-letters' && $current_view === 'persian-oa-incoming' ) ) ? 'background: #e0e7ff; color: #4338ca;' : 'background: #fff;';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- slug, active, icon, title escaped via esc_attr/esc_html in printf.
            printf(
                '<a href="?page=%1$s" class="persian-oa-btn persian-oa-btn-outline" style="%2$s text-decoration: none;">%3$s %4$s</a>',
                esc_attr( $slug ),
                esc_attr( $active ),
                esc_html( $item['icon'] ),
                esc_html( $item['title'] )
            );
        }
        echo '</div>';
    }

    /**
     * Handle Redirects from Controllers to stay on frontend
     */
    public function handleRedirect($location, $status) {
        $location = (string) $location;
        // Check if the redirect is going to admin.php?page=persian-oa-...
        if (strpos($location, 'admin.php?page=persian-oa-') !== false) {
            // Check if referer was from frontend
            $referer = wp_get_referer();
            if ($referer && strpos($referer, 'wp-admin') === false) {
                // We are likely on frontend.
                // Convert admin URL back to current frontend URL with query args
                
                // Parse the target location to get query args (wp_parse_url is WP-recommended).
                // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Using wp_parse_url().
                $parts = wp_parse_url( $location );
                parse_str( isset( $parts['query'] ) ? $parts['query'] : '', $query_args );

                // Strip stale plugin query params (action, id, error, etc.) from the referer,
                // while preserving WordPress plain-permalink identifiers if present.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Using wp_parse_url().
                $ref_parts = wp_parse_url( $referer );
                $ref_query = [];
                if ( is_array( $ref_parts ) && ! empty( $ref_parts['query'] ) ) {
                    parse_str( (string) $ref_parts['query'], $ref_query );
                }
                $keep_ref_args = array_intersect_key( $ref_query, array_flip( [ 'p', 'page_id', 'post_type', 'preview' ] ) );
                $base_referer  = strtok( $referer, '?' );
                $new_location  = add_query_arg( array_merge( $keep_ref_args, $query_args ), $base_referer ?: $referer );
                return $new_location;
            }
        }
        return $location;
    }
}
