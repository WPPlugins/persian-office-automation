<?php
/**
 * Cartable Controller
 * 
 * @package PersianOfficeAutomation\Presentation\Controllers
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\Services\CartableService;
use PersianOfficeAutomation\Application\Services\CorrespondenceService;
use PersianOfficeAutomation\Application\Services\LetterAccessService;
use PersianOfficeAutomation\Application\Services\NotificationService;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Infrastructure\Repository\CorrespondenceRepository;

class CartableController {

    const PER_PAGE = 20;

    private static function requestedPage(): int {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET used for pagination; sanitized.
        return isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
    }

    /**
     * Normalize a Jalali (or Gregorian) filter date to Gregorian Y-m-d, or '' when invalid.
     */
    private static function filterDate( string $value ): string {
        $value = trim( JalaliDate::toEnglishNumbers( $value ) );
        if ( $value === '' ) {
            return '';
        }
        if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) && (int) substr( $value, 0, 4 ) > 1800 ) {
            return $value;
        }
        if ( preg_match( '/^1[34]\d{2}[\/\-]\d{1,2}[\/\-]\d{1,2}$/', $value ) ) {
            return JalaliDate::jalaliToGregorianString( $value );
        }
        return '';
    }
    
    private static function requireOfficeAccess(): void {
        if ( ! current_user_can( 'persian_oa_access' ) ) {
            wp_die( 'شما مجوز دسترسی به این بخش را ندارید.', '', [ 'response' => 403 ] );
        }
    }

    /**
     * Render inbox view
     */
    public function renderInbox() {
        self::requireOfficeAccess();
        $userId = get_current_user_id();
        
        $has_filter = isset($_GET['priority']) || isset($_GET['status']) || isset($_GET['unread']) || isset($_GET['starred']) || isset($_GET['s']);
        if ( isset( $_GET['persian_oa_filter_nonce'] ) && $_GET['persian_oa_filter_nonce'] !== '' ) {
            if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['persian_oa_filter_nonce'] ) ), 'persian_oa_filter_inbox' ) ) {
                wp_die( esc_html__( 'Security check failed.', 'persian-office-automation' ) );
            }
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce checked above.
        $filters = [
            'priority' => isset( $_GET['priority'] ) ? sanitize_text_field( wp_unslash( $_GET['priority'] ) ) : '',
            'status'   => isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '',
            'unread'   => isset( $_GET['unread'] ) ? 1 : 0,
            'starred'  => isset( $_GET['starred'] ) ? 1 : 0,
            'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
        ];
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $filteredCount = CartableService::getInboxCountFiltered( $userId, $filters );
        $pagination    = UIHelper::paginate( self::requestedPage(), $filteredCount, self::PER_PAGE );
        $items         = CartableService::getInbox( $userId, $filters, $pagination['page'], self::PER_PAGE );
        $totalCount    = CartableService::getInboxCount( $userId );
        $unreadCount   = CartableService::getInboxCount( $userId, true );
        $page_args     = [ 'page' => 'persian-oa-cartable-inbox' ];
        if ( $has_filter ) {
            $page_args = array_merge( $page_args, array_filter( [
                'priority' => $filters['priority'],
                'status'   => $filters['status'],
                'unread'   => $filters['unread'] ? '1' : '',
                'starred'  => $filters['starred'] ? '1' : '',
                's'        => $filters['search'],
            ] ), [ 'persian_oa_filter_nonce' => wp_create_nonce( 'persian_oa_filter_inbox' ) ] );
        }
        
        include PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/cartable/inbox.php';
    }
    
    /**
     * Render sent items view (15 per page with pagination)
     */
    public function renderSent() {
        self::requireOfficeAccess();
        $userId = get_current_user_id();
        $perPage = 15;
        $page = self::requestedPage();
        $totalCount = CartableService::getSentItemsCount($userId);
        $totalPages = $totalCount > 0 ? (int) ceil($totalCount / $perPage) : 1;
        $page = min($page, $totalPages);
        
        $items = CartableService::getSentItems($userId, $page, $perPage);
        $pagination = [
            'total'        => $totalCount,
            'total_pages'  => $totalPages,
            'current_page' => $page,
            'per_page'     => $perPage,
        ];
        
        include PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/cartable/sent.php';
    }
    
    /**
     * Render replied items view
     */
    public function renderReplied() {
        self::requireOfficeAccess();
        $userId     = get_current_user_id();
        $pagination = UIHelper::paginate( self::requestedPage(), CartableService::getRepliedCount( $userId ), self::PER_PAGE );
        $items      = CartableService::getRepliedItems( $userId, $pagination['page'], self::PER_PAGE );
        $page_args  = [ 'page' => 'persian-oa-cartable-replied' ];
        
        include PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/cartable/replied.php';
    }
    
    /**
     * Render pending items view
     */
    public function renderPending() {
        self::requireOfficeAccess();
        $userId = get_current_user_id();
        $perPage = 20;
        $totalCount = CartableService::getPendingCount($userId);
        $totalPages = $totalCount > 0 ? (int) ceil($totalCount / $perPage) : 1;
        $page = min( self::requestedPage(), $totalPages );
        $items = CartableService::getPendingItems($userId, $page, $perPage);
        
        include PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/cartable/pending.php';
    }
    
    /**
     * Render starred items view
     */
    public function renderStarred() {
        self::requireOfficeAccess();
        $userId     = get_current_user_id();
        $pagination = UIHelper::paginate( self::requestedPage(), CartableService::getStarredCount( $userId ), self::PER_PAGE );
        $items      = CartableService::getStarredItems( $userId, $pagination['page'], self::PER_PAGE );
        $page_args  = [ 'page' => 'persian-oa-cartable-starred' ];
        
        include PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/cartable/starred.php';
    }
    
    /**
     * Render archive view
     */
    public function renderArchive() {
        self::requireOfficeAccess();
        $userId = get_current_user_id();
        
        $has_filter = isset($_GET['date_from']) || isset($_GET['date_to']) || isset($_GET['category']) || isset($_GET['s']);
        if ( isset( $_GET['persian_oa_filter_nonce'] ) && $_GET['persian_oa_filter_nonce'] !== '' ) {
            if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['persian_oa_filter_nonce'] ) ), 'persian_oa_filter_archive' ) ) {
                wp_die( esc_html__( 'Security check failed.', 'persian-office-automation' ) );
            }
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce checked above.
        $filters = [
            'date_from' => isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '',
            'date_to'   => isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '',
            'category'  => isset( $_GET['category'] ) ? sanitize_text_field( wp_unslash( $_GET['category'] ) ) : '',
            'search'    => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
        ];
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $query_filters              = $filters;
        $query_filters['date_from'] = self::filterDate( $filters['date_from'] );
        $query_filters['date_to']   = self::filterDate( $filters['date_to'] );

        $pagination = UIHelper::paginate( self::requestedPage(), CartableService::getArchiveCount( $userId, $query_filters ), self::PER_PAGE );
        $items      = CartableService::getArchiveItems( $userId, $query_filters, $pagination['page'], self::PER_PAGE );
        $page_args  = [ 'page' => 'persian-oa-cartable-archive' ];
        if ( $has_filter ) {
            $page_args = array_merge(
                $page_args,
                array_filter( [ 'date_from' => $query_filters['date_from'], 'date_to' => $query_filters['date_to'], 'category' => $filters['category'], 's' => $filters['search'] ] ),
                [ 'persian_oa_filter_nonce' => wp_create_nonce( 'persian_oa_filter_archive' ) ]
            );
        }
        $filters['date_from_gregorian'] = $query_filters['date_from'];
        $filters['date_to_gregorian']   = $query_filters['date_to'];
        
        include PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/cartable/archive.php';
    }
    
    /**
     * Handle AJAX - Toggle star
     */
    public function ajaxToggleStar() {
        check_ajax_referer('persian_oa_cartable_nonce', 'nonce');
        
        $correspondenceId = isset($_POST['correspondence_id']) ? absint(wp_unslash($_POST['correspondence_id'])) : 0;
        $userId = get_current_user_id();
        $letter = $correspondenceId ? ( new CorrespondenceRepository() )->findById( $correspondenceId ) : null;
        
        if ( ! LetterAccessService::canView( $letter, $userId ) ) {
            wp_send_json_error(['message' => 'داده‌های نامعتبر']);
        }

        $color = isset( $_POST['color'] ) ? sanitize_key( wp_unslash( $_POST['color'] ) ) : 'gold';
        $note  = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
        if ( ! empty( $_POST['remove'] ) ) {
            $result = CartableService::removeStar( $correspondenceId, $userId );
            if ( $result === false ) {
                wp_send_json_error( [ 'message' => 'خطا در انجام عملیات' ] );
            }
            wp_send_json_success( [ 'message' => 'ستاره برداشته شد' ] );
        }
        if ( ! empty( $_POST['update'] ) ) {
            $result = CartableService::saveStar( $correspondenceId, $userId, $color, $note );
        } else {
            $result = CartableService::toggleStar( $correspondenceId, $userId, $color, $note );
        }
        
        if ($result !== false) {
            wp_send_json_success(['message' => 'با موفقیت انجام شد']);
        } else {
            wp_send_json_error(['message' => 'خطا در انجام عملیات']);
        }
    }
    
    /**
     * Handle AJAX - Mark as read
     */
    public function ajaxMarkAsRead() {
        check_ajax_referer('persian_oa_cartable_nonce', 'nonce');
        
        $correspondenceId = isset($_POST['correspondence_id']) ? absint(wp_unslash($_POST['correspondence_id'])) : 0;
        $userId = get_current_user_id();
        $letter = $correspondenceId ? ( new CorrespondenceRepository() )->findById( $correspondenceId ) : null;
        
        if ( ! LetterAccessService::canView( $letter, $userId ) ) {
            wp_send_json_error(['message' => 'داده‌های نامعتبر']);
        }
        
        $result = CartableService::markAsRead($correspondenceId, $userId);
        
        if ($result) {
            wp_send_json_success(['message' => 'با موفقیت انجام شد']);
        } else {
            wp_send_json_error(['message' => 'خطا در انجام عملیات']);
        }
    }
    
    /**
     * Handle AJAX - Get unread count
     */
    public function ajaxGetUnreadCount() {
        check_ajax_referer( 'persian_oa_cartable_nonce', 'nonce' );
        if ( ! current_user_can( 'persian_oa_access' ) ) {
            wp_send_json_error( [ 'message' => 'دسترسی غیرمجاز' ], 403 );
        }
        wp_send_json_success([
            'count'               => CartableService::getInboxCount( get_current_user_id(), true ),
            'notifications_count' => NotificationService::getUnreadCount( get_current_user_id() ),
        ]);
    }
    
    /**
     * Handle AJAX - Get notifications
     */
    public function ajaxGetNotifications() {
        check_ajax_referer( 'persian_oa_cartable_nonce', 'nonce' );
        if ( ! current_user_can( 'persian_oa_access' ) ) {
            wp_send_json_error( [ 'message' => 'دسترسی غیرمجاز' ], 403 );
        }
        $userId = get_current_user_id();
        
        $notifications = NotificationService::getUnread($userId, 10);
        foreach ( $notifications as $notification ) {
            $plain                        = wp_strip_all_tags( (string) ( $notification->message ?? '' ) );
            $notification->open_url       = html_entity_decode( NotificationService::openUrl( (int) $notification->id ), ENT_QUOTES, 'UTF-8' );
            $notification->time_ago       = JalaliDate::timeAgo( $notification->created_at ?? '' );
            $notification->preview        = wp_trim_words( $plain, 8 );
            $notification->plain_message  = $plain;
        }
        
        wp_send_json_success([
            'notifications' => $notifications,
            'count' => NotificationService::getUnreadCount($userId),
        ]);
    }
    
    /**
     * Handle AJAX - Mark notification as read
     */
    public function ajaxMarkNotificationAsRead() {
        check_ajax_referer('persian_oa_cartable_nonce', 'nonce');
        if ( ! current_user_can( 'persian_oa_access' ) ) {
            wp_send_json_error( [ 'message' => 'دسترسی غیرمجاز' ], 403 );
        }
        
        $notificationId = isset($_POST['notification_id']) ? absint(wp_unslash($_POST['notification_id'])) : 0;
        $userId = get_current_user_id();
        
        if (!$notificationId || !$userId) {
            wp_send_json_error(['message' => 'داده‌های نامعتبر']);
        }
        
        $result = NotificationService::markAsRead($notificationId, $userId);
        
        if ($result !== false) {
            wp_send_json_success(['message' => 'با موفقیت انجام شد', 'count' => NotificationService::getUnreadCount( $userId )]);
        } else {
            wp_send_json_error(['message' => 'خطا در انجام عملیات']);
        }
    }

    /**
     * Handle AJAX - Mark all notifications as read (supports both AJAX POST and admin bar GET redirect)
     */
    public function ajaxMarkAllNotificationsAsRead() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below before any mutation.
        $isAjaxPost = ! empty( $_POST['ajax'] );

        if ( ! get_current_user_id() || ! current_user_can( 'persian_oa_access' ) ) {
            if ( $isAjaxPost ) {
                wp_send_json_error( [ 'message' => 'دسترسی غیرمجاز' ], 403 );
            }
            wp_safe_redirect( admin_url() );
            exit;
        }
        if ( ! isset( $_REQUEST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ), 'persian_oa_cartable_nonce' ) ) {
            if ( $isAjaxPost ) {
                wp_send_json_error( [ 'message' => 'امنیت نامعتبر است.' ], 403 );
            }
            wp_die( esc_html__( 'امنیت نامعتبر است.', 'persian-office-automation' ), 403 );
        }
        NotificationService::markAllAsRead( get_current_user_id() );
        if ( $isAjaxPost ) {
            wp_send_json_success( [ 'count' => 0 ] );
        }
        $fallback     = admin_url( 'admin.php?page=persian-oa-notifications' );
        $raw_redirect = isset( $_GET['redirect'] ) ? esc_url_raw( wp_unslash( $_GET['redirect'] ) ) : '';
        if ( $raw_redirect !== '' && strpos( $raw_redirect, '/' ) === 0 ) {
            $parsed = wp_parse_url( home_url() );
            if ( ! empty( $parsed['host'] ) ) {
                $scheme       = ! empty( $parsed['scheme'] ) ? $parsed['scheme'] : ( is_ssl() ? 'https' : 'http' );
                $port         = ! empty( $parsed['port'] ) ? ':' . $parsed['port'] : '';
                $raw_redirect = $scheme . '://' . $parsed['host'] . $port . $raw_redirect;
            } else {
                $raw_redirect = home_url( $raw_redirect );
            }
        }
        $redirect = wp_validate_redirect( $raw_redirect, $fallback );
        wp_safe_redirect( $redirect );
        exit;
    }
    
    /**
     * Handle AJAX - Get circulation history for graph
     */
    public function ajaxGetCirculationHistory() {
        check_ajax_referer('persian_oa_cartable_nonce', 'nonce');
        
        $correspondenceId = isset($_POST['correspondence_id']) ? absint(wp_unslash($_POST['correspondence_id'])) : 0;
        $repository       = new CorrespondenceRepository();
        $letter           = $correspondenceId ? $repository->findById( $correspondenceId ) : null;
        
        if ( ! LetterAccessService::canView( $letter, get_current_user_id() ) ) {
            wp_send_json_error(['message' => 'شما مجوز مشاهده این نامه را ندارید.']);
        }
        
        $service = new CorrespondenceService($repository);
        wp_send_json_success(['history' => $service->getCirculationHistory($correspondenceId)]);
    }
}
