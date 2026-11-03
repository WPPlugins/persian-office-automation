<?php
/**
 * UI Helper Functions
 * 
 * @package PersianOfficeAutomation\Common
 */

namespace PersianOfficeAutomation\Common;

/**
 * UI Helper Class
 */
class UIHelper {
    
    /**
     * Get title icon HTML
     * Returns uploaded icon if available, otherwise returns emoji fallback
     * 
     * @param string $fallback_emoji Default emoji to show if no icon is uploaded
     * @return string HTML for the icon
     */
    public static function getTitleIcon($fallback_emoji = '📋') {
        $icon_attachment_id = get_option('persian_oa_title_icon_attachment_id', 0);
        
        // If icon is uploaded, display it
        if ($icon_attachment_id && wp_attachment_is_image($icon_attachment_id)) {
            $icon_url = ProtectedFileHelper::download_url( ProtectedFileHelper::KIND_ICON, (int) $icon_attachment_id );
            if ($icon_url) {
                return sprintf(
                    '<img src="%s" alt="%s" style="width: 100%%; height: 100%%; object-fit: contain;" />',
                    esc_url($icon_url),
                    esc_attr(get_bloginfo('name'))
                );
            }
        }
        
        // Fallback to emoji
        return esc_html($fallback_emoji);
    }

    /**
     * Get Meeting Status Label
     * 
     * @param string $status
     * @return string
     */
    public static function getMeetingStatusLabel($status) {
        $statuses = [
            'scheduled' => 'برنامه‌ریزی شده',
            'held' => 'برگزار شده',
            'cancelled' => 'لغو شده',
            'minutes_pending' => 'در انتظار صورتجلسه'
        ];
        
        return isset($statuses[$status]) ? $statuses[$status] : $status;
    }

    /**
     * Get Priority Label
     * 
     * @param string $priority
     * @return string
     */
    public static function getPriorityLabel($priority) {
        $priorities = [
            'normal' => 'عادی',
            'immediate' => 'فوری',
            'instant' => 'آنی'
        ];
        
        return isset($priorities[$priority]) ? $priorities[$priority] : $priority;
    }

    /**
     * Get Letter Status Label
     * 
     * @param string $status
     * @return string
     */
    public static function getStatusLabel($status) {
        $statuses = [
            'draft' => 'پیش‌نویس',
            'pending' => 'در جریان',
            'replied' => 'پاسخ داده شده',
            'archived' => 'بایگانی شده',
            'rejected' => 'رد شده',
            'viewed' => 'مشاهده شده'
        ];
        
        return isset($statuses[$status]) ? $statuses[$status] : $status;
    }

    /**
     * Label for any letter/task priority key used across modules.
     */
    public static function priorityLabel( $priority ): string {
        $labels = [
            'low'       => 'کم',
            'normal'    => 'عادی',
            'medium'    => 'متوسط',
            'high'      => 'زیاد',
            'urgent'    => 'فوری',
            'immediate' => 'فوری',
            'instant'   => 'آنی',
        ];
        return $labels[ (string) $priority ] ?? (string) $priority;
    }

    /**
     * Admin view URL for a letter of any type.
     */
    public static function letterViewUrl( string $type, int $id ): string {
        $pages = [
            'incoming' => 'persian-oa-incoming-letters',
            'outgoing' => 'persian-oa-outgoing',
            'internal' => 'persian-oa-internal',
        ];
        $page = $pages[ $type ] ?? $pages['incoming'];
        return admin_url( 'admin.php?page=' . $page . '&action=view&id=' . $id );
    }

    /**
     * Previous / next pagination bar.
     *
     * @param array<string, mixed> $queryArgs Query args kept on every page link (must include 'page').
     */
    public static function renderPagination( int $currentPage, int $totalPages, array $queryArgs ): void {
        if ( $totalPages <= 1 ) {
            return;
        }
        $base = admin_url( 'admin.php' );
        echo '<div class="persian-oa-pagination" style="padding:16px;display:flex;justify-content:center;align-items:center;gap:8px;flex-wrap:wrap;">';
        if ( $currentPage > 1 ) {
            printf(
                '<a href="%s" class="persian-oa-btn persian-oa-btn-outline" style="padding:8px 16px;">قبلی</a>',
                esc_url( add_query_arg( array_merge( $queryArgs, [ 'paged' => $currentPage - 1 ] ), $base ) )
            );
        }
        printf(
            '<span style="font-size:14px;color:var(--persian-oa-gray-600);padding:0 12px;">صفحه %s از %s</span>',
            esc_html( JalaliDate::convertNumbers( (string) $currentPage ) ),
            esc_html( JalaliDate::convertNumbers( (string) $totalPages ) )
        );
        if ( $currentPage < $totalPages ) {
            printf(
                '<a href="%s" class="persian-oa-btn persian-oa-btn-outline" style="padding:8px 16px;">بعدی</a>',
                esc_url( add_query_arg( array_merge( $queryArgs, [ 'paged' => $currentPage + 1 ] ), $base ) )
            );
        }
        echo '</div>';
    }

    /**
     * Normalize page number and total pages.
     *
     * @return array{page: int, total_pages: int, offset: int}
     */
    public static function paginate( int $requestedPage, int $total, int $perPage ): array {
        $totalPages = $total > 0 ? (int) ceil( $total / $perPage ) : 1;
        $page       = min( max( 1, $requestedPage ), $totalPages );
        return [ 'page' => $page, 'total_pages' => $totalPages, 'offset' => ( $page - 1 ) * $perPage ];
    }

    /**
     * While a shortcode is rendering, plugin admin.php links stay on the front page.
     */
    public static function beginFrontend(): void {
        if ( self::$frontend ) {
            return;
        }
        self::$frontend = true;
        add_filter( 'admin_url', [ self::class, 'filterAdminUrl' ], 20, 2 );
    }

    /**
     * @param string $url  Generated admin URL.
     * @param string $path Path passed to admin_url().
     */
    public static function filterAdminUrl( $url, $path = '' ): string {
        if ( ! self::$frontend ) {
            return (string) $url;
        }
        $path = (string) $path;
        if ( strpos( $path, 'admin-post.php' ) === 0 || strpos( $path, 'admin-ajax.php' ) === 0 ) {
            return (string) $url;
        }
        if ( strpos( $path, 'admin.php' ) !== 0 ) {
            return (string) $url;
        }

        $parts = wp_parse_url( (string) $url );
        $query = [];
        if ( is_array( $parts ) && ! empty( $parts['query'] ) ) {
            parse_str( (string) $parts['query'], $query );
        }
        $page = isset( $query['page'] ) ? (string) $query['page'] : '';
        $is_plugin_screen = $page === '' || $page === 'office-automation' || strpos( $page, 'persian-oa-' ) === 0;
        if ( ! $is_plugin_screen ) {
            return (string) $url;
        }

        $base = self::frontendBase();
        return $query ? add_query_arg( $query, $base ) : $base;
    }

    private static function frontendBase(): string {
        $permalink = is_singular() ? get_permalink() : '';
        return $permalink ? $permalink : home_url( '/' );
    }

    /** @var bool */
    private static $frontend = false;
}
