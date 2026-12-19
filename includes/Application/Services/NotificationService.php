<?php
/**
 * Notification Service
 *
 * @package PersianOfficeAutomation\Application\Services
 * @phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Table name from $wpdb->prefix; params prepared.
 * @phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching -- Notifications are real-time; caching not appropriate.
 * @phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from prefix; all input via prepare().
 */

namespace PersianOfficeAutomation\Application\Services;

use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\SettingsHelper;
use PersianOfficeAutomation\Domain\Entity\Notification;

class NotificationService {

    /** @var array<int, object|null> */
    private static $userSettingsCache = [];
    
    /**
     * Create a notification
     */
    public static function create($userId, $type, $title, $message, $link = null) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_notifications';
        // Table name from prefix. phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $result = $wpdb->insert($table, [
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'is_read' => 0,
            'created_at' => current_time('mysql')
        ]);
        
        if ($result) {
            self::sendEmailNotification($userId, $title, $message, $link);
            self::sendSmsNotification($userId, $title, $message);
            
            return $wpdb->insert_id;
        }
        
        return false;
    }
    
    /**
     * Get unread notifications for user
     */
    public static function getUnread($userId, $limit = 10) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_notifications';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from prefix.
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d AND is_read = 0 ORDER BY created_at DESC LIMIT %d",
            $userId,
            $limit
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        return $results;
    }
    
    /**
     * Get unread count
     */
    public static function getUnreadCount($userId) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_notifications';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from prefix.
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE user_id = %d AND is_read = 0",
            $userId
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $count;
    }
    
    /**
     * Mark as read
     */
    public static function markAsRead($notificationId, $userId) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_notifications';
        return $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table from $wpdb->prefix.
            $table,
            [
                'is_read' => 1,
                'read_at' => current_time('mysql')
            ],
            [
                'id' => $notificationId,
                'user_id' => $userId
            ]
        );
    }
    
    /**
     * Mark all as read
     */
    public static function markAllAsRead($userId) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_notifications';
        return $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table from $wpdb->prefix.
            $table,
            [
                'is_read' => 1,
                'read_at' => current_time('mysql')
            ],
            ['user_id' => $userId, 'is_read' => 0]
        );
    }
    
    /**
     * Get all notifications for user
     */
    public static function getAll($userId, $page = 1, $perPage = 20) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_notifications';
        $offset = ($page - 1) * $perPage;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from prefix.
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $userId,
            $perPage,
            $offset
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        return $results;
    }
    
    /**
     * Delete notification
     */
    public static function delete($notificationId, $userId) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_notifications';
        return $wpdb->delete( $table, [ // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table from $wpdb->prefix.
            'id' => $notificationId,
            'user_id' => $userId
        ] );
    }
    
    /**
     * Delete old read notifications (older than 30 days)
     */
    public static function cleanOldNotifications($days = 30) {
        global $wpdb;
        $days = max(7, min(365, (int) $days));
        
        $table = $wpdb->prefix . 'persian_oa_notifications';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from prefix.
        $deleted = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM $table WHERE is_read = 1 AND read_at < DATE_SUB(%s, INTERVAL %d DAY)",
                current_time( 'mysql' ),
                $days
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $deleted;
    }
    
    /**
     * Send email notification
     */
    private static function sendEmailNotification($userId, $title, $message, $link) {
        if ( ! SettingsHelper::isEmailEnabled() ) {
            return false;
        }

        $settings = self::getUserSettings($userId);
        if ($settings && empty($settings->notification_email)) {
            return false;
        }
        
        $user = get_userdata($userId);
        if (!$user) {
            return false;
        }
        
        $to = $user->user_email;
        $subject = 'اتوماسیون اداری - ' . $title;
        
        $body = '<div dir="rtl" style="font-family: Tahoma, Arial; padding: 20px; background: #f5f5f5;">';
        $body .= '<div style="background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">';
        $body .= '<h2 style="color: #6366f1; margin-bottom: 20px;">' . esc_html($title) . '</h2>';
        $body .= '<p style="font-size: 16px; line-height: 1.8; color: #333;">' . nl2br(esc_html($message)) . '</p>';
        
        if ($link) {
            $body .= '<div style="margin-top: 30px;">';
            $body .= '<a href="' . esc_url(admin_url($link)) . '" style="display: inline-block; background: #6366f1; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px;">مشاهده جزئیات</a>';
            $body .= '</div>';
        }
        
        $body .= '<div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #e5e5e5; color: #999; font-size: 13px;">';
        $body .= '<p>این ایمیل به صورت خودکار از سیستم اتوماسیون اداری ارسال شده است.</p>';
        $body .= '</div>';
        $body .= '</div>';
        $body .= '</div>';
        
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        
        return wp_mail($to, $subject, $body, $headers);
    }

    /**
     * POST the notification to the organization SMS webhook when the user opted in.
     */
    private static function sendSmsNotification( $userId, $title, $message ): void {
        if ( ! SettingsHelper::isSmsEnabled() ) {
            return;
        }
        $settings = self::getUserSettings( $userId );
        if ( ! $settings || empty( $settings->notification_sms ) ) {
            return;
        }
        $raw_phone = JalaliDate::toEnglishNumbers( (string) get_user_meta( (int) $userId, 'persian_oa_mobile', true ) );
        $phone     = preg_replace( '/\D+/', '', $raw_phone );
        if ( ! is_string( $phone ) || strlen( $phone ) < 10 ) {
            return;
        }
        $sms   = SettingsHelper::getSms();
        $token = SettingsHelper::smsToken();
        $headers = [ 'Content-Type' => 'application/json; charset=utf-8' ];
        if ( $token !== '' ) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        wp_safe_remote_post(
            $sms['webhook_url'],
            [
                'timeout'     => 3,
                'blocking'    => false,
                'redirection' => 0,
                'headers'     => $headers,
                'body'        => wp_json_encode(
                    [
                        'to'      => $phone,
                        'message' => $title . "\n" . wp_strip_all_tags( (string) $message ),
                    ]
                ),
            ]
        );
    }
    
    /**
     * Get user settings
     */
    private static function getUserSettings($userId) {
        $uid = (int) $userId;
        if ( $uid <= 0 ) {
            return null;
        }
        if ( array_key_exists( $uid, self::$userSettingsCache ) ) {
            return self::$userSettingsCache[ $uid ];
        }
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_user_settings';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from prefix.
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d",
            $uid
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        self::$userSettingsCache[ $uid ] = $row ?: null;
        return self::$userSettingsCache[ $uid ];
    }
    
    /**
     * Nonce-protected URL that marks the notification read and redirects to its target.
     */
    public static function openUrl( int $notificationId ): string {
        return wp_nonce_url(
            admin_url( 'admin-post.php?action=persian_oa_open_notification&id=' . $notificationId ),
            'persian_oa_open_notification_' . $notificationId
        );
    }

    /**
     * @return object|null
     */
    public static function getForUser( int $notificationId, int $userId ) {
        global $wpdb;
        $table = $wpdb->prefix . 'persian_oa_notifications';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from prefix.
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND user_id = %d", $notificationId, $userId ) );
    }

    public static function countAll( int $userId ): int {
        global $wpdb;
        $table = $wpdb->prefix . 'persian_oa_notifications';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from prefix.
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $userId ) );
    }

    /**
     * True when the same notification was already sent to the user within the window (reminder de-duplication).
     */
    public static function existsRecent( int $userId, string $type, string $link, int $hours ): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'persian_oa_notifications';
        return (bool) $wpdb->get_var(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from prefix.
                "SELECT 1 FROM {$table} WHERE user_id = %d AND type = %s AND link = %s AND created_at > DATE_SUB(%s, INTERVAL %d HOUR) LIMIT 1",
                $userId,
                $type,
                $link,
                current_time( 'mysql' ),
                $hours
            )
        );
    }

    public static function userWantsEmail( int $userId ): bool {
        $settings = self::getUserSettings( $userId );
        return ! $settings || ! empty( $settings->notification_email );
    }

    public static function saveUserEmailPreference( int $userId, bool $enabled ): void {
        $current = self::getUserSettings( $userId );
        self::saveUserPreferences(
            $userId,
            [
                'email'     => $enabled,
                'desktop'   => $current && ! empty( $current->notification_desktop ),
                'sms'       => $current && ! empty( $current->notification_sms ),
                'theme'     => $current ? (string) $current->theme : 'light',
                'signature' => $current ? (string) $current->signature : '',
                'hide'      => self::hiddenDashboardCards( $userId ),
                'mobile'    => (string) get_user_meta( $userId, 'persian_oa_mobile', true ),
            ]
        );
    }

    /**
     * @param array<string, mixed> $prefs Preference payload from the notifications form.
     */
    public static function saveUserPreferences( int $userId, array $prefs ): void {
        global $wpdb;
        $allowed_hide = [ 'total', 'incoming', 'outgoing', 'pending' ];
        $raw_hide     = isset( $prefs['hide'] ) && is_array( $prefs['hide'] ) ? array_map( 'strval', array_filter( $prefs['hide'], 'is_scalar' ) ) : [];
        $hide         = array_values( array_intersect( $raw_hide, $allowed_hide ) );
        $theme        = ( isset( $prefs['theme'] ) && $prefs['theme'] === 'dark' ) ? 'dark' : 'light';
        $row          = [
            'notification_email'   => ! empty( $prefs['email'] ) ? 1 : 0,
            'notification_desktop' => ! empty( $prefs['desktop'] ) ? 1 : 0,
            'notification_sms'     => ! empty( $prefs['sms'] ) ? 1 : 0,
            'theme'                => $theme,
            'signature'            => sanitize_textarea_field( (string) ( $prefs['signature'] ?? '' ) ),
            'dashboard_layout'     => wp_json_encode( $hide ),
        ];
        $table = $wpdb->prefix . 'persian_oa_user_settings';
        if ( self::getUserSettings( $userId ) ) {
            $wpdb->update( $table, $row, [ 'user_id' => $userId ] );
        } else {
            $row['user_id'] = $userId;
            $wpdb->insert( $table, $row );
        }
        $raw_mobile = JalaliDate::toEnglishNumbers( (string) ( $prefs['mobile'] ?? '' ) );
        $mobile     = preg_replace( '/\D+/', '', $raw_mobile );
        update_user_meta( $userId, 'persian_oa_mobile', is_string( $mobile ) ? $mobile : '' );
        unset( self::$userSettingsCache[ (int) $userId ] );
    }

    public static function userWantsDesktop( int $userId ): bool {
        $settings = self::getUserSettings( $userId );
        return $settings && ! empty( $settings->notification_desktop );
    }

    public static function userWantsSms( int $userId ): bool {
        $settings = self::getUserSettings( $userId );
        return $settings && ! empty( $settings->notification_sms );
    }

    public static function userTheme( int $userId ): string {
        $settings = self::getUserSettings( $userId );
        return ( $settings && (string) $settings->theme === 'dark' ) ? 'dark' : 'light';
    }

    public static function userSignature( int $userId ): string {
        $settings = self::getUserSettings( $userId );
        return $settings ? (string) $settings->signature : '';
    }

    public static function userMobile( int $userId ): string {
        return (string) get_user_meta( $userId, 'persian_oa_mobile', true );
    }

    /**
     * @return string[]
     */
    public static function hiddenDashboardCards( int $userId ): array {
        $settings = self::getUserSettings( $userId );
        if ( ! $settings || empty( $settings->dashboard_layout ) ) {
            return [];
        }
        $decoded = json_decode( (string) $settings->dashboard_layout, true );
        return is_array( $decoded ) ? array_map( 'strval', $decoded ) : [];
    }

    /**
     * Persian label for a notification type.
     */
    public static function typeLabel( string $type ): string {
        $labels = [
            self::TYPE_NEW_LETTER     => 'نامه',
            self::TYPE_REFERRAL       => 'ارجاع',
            self::TYPE_DEADLINE       => 'یادآوری مهلت',
            self::TYPE_APPROVED       => 'تأیید',
            self::TYPE_REJECTED       => 'رد',
            self::TYPE_COMMENT        => 'نظر',
            self::TYPE_ATTACHMENT     => 'پیوست',
            self::TYPE_TASK_ASSIGNED  => 'وظیفه',
            self::TYPE_TASK_COMPLETED => 'وظیفه تکمیل‌شده',
            self::TYPE_MEETING        => 'جلسه',
            self::TYPE_REQUEST        => 'درخواست',
        ];
        return $labels[ $type ] ?? $type;
    }

    /**
     * Notification type constants
     */
    const TYPE_NEW_LETTER = 'new_letter';
    const TYPE_REFERRAL = 'referral';
    const TYPE_DEADLINE = 'deadline';
    const TYPE_APPROVED = 'approved';
    const TYPE_REJECTED = 'rejected';
    const TYPE_COMMENT = 'comment';
    const TYPE_ATTACHMENT = 'attachment';
    const TYPE_TASK_ASSIGNED = 'task_assigned';
    const TYPE_TASK_COMPLETED = 'task_completed';
    const TYPE_MEETING = 'meeting';
    const TYPE_REQUEST = 'request';
}

