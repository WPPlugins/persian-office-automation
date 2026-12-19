<?php
/**
 * Cartable Service - Inbox Management
 * Table names used in queries are from $wpdb->prefix (safe, not user input).
 *
 * @package PersianOfficeAutomation\Application\Services
 * @phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 * @phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
 * @phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * @phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * @phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
 */

namespace PersianOfficeAutomation\Application\Services;

class CartableService {
    
    /**
     * WHERE clause and params for the inbox (drafts are never delivered).
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    private static function buildInboxWhere($userId, $filters) {
        global $wpdb;

        $where = ["(ref.to_user = %d OR cc.user_id = %d OR c.primary_recipient = %d)", "c.status NOT IN ('draft', 'cancelled')"];
        $params = [$userId, $userId, $userId];
        
        // Apply filters
        if (!empty($filters['priority'])) {
            if (in_array($filters['priority'], ['medium', 'normal'], true)) {
                $where[] = "c.priority IN ('medium', 'normal')";
            } else {
                $where[] = "c.priority = %s";
                $params[] = $filters['priority'];
            }
        }
        
        if (!empty($filters['status'])) {
            $where[] = "c.status = %s";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['unread'])) {
            $where[] = "rr.id IS NULL";
        }
        
        if (!empty($filters['starred'])) {
            $table_starred = $wpdb->prefix . 'persian_oa_starred';
            $where[] = "EXISTS (SELECT 1 FROM $table_starred WHERE correspondence_id = c.id AND user_id = %d)";
            $params[] = $userId;
        }
        
        if (!empty($filters['search'])) {
            $where[] = "(c.subject LIKE %s OR c.number LIKE %s OR c.description LIKE %s)";
            $search = '%' . $wpdb->esc_like($filters['search']) . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        return [ implode(' AND ', $where), $params ];
    }

    private static function inboxJoins($userId) {
        global $wpdb;
        return $wpdb->prepare(
            "LEFT JOIN {$wpdb->prefix}persian_oa_referrals ref ON c.id = ref.correspondence_id
             LEFT JOIN {$wpdb->prefix}persian_oa_cc_recipients cc ON c.id = cc.correspondence_id
             LEFT JOIN {$wpdb->prefix}persian_oa_read_receipts rr ON c.id = rr.correspondence_id AND rr.user_id = %d",
            $userId
        );
    }

    public static function getInbox($userId, $filters = [], $page = 1, $perPage = 20) {
        global $wpdb;

        $table_correspondence = $wpdb->prefix . 'persian_oa_correspondence';
        $offset = (max(1, (int) $page) - 1) * $perPage;
        list($where_clause, $params) = self::buildInboxWhere($userId, $filters);
        $joins = self::inboxJoins($userId);
        
        // Main query
        $sql = "
            SELECT DISTINCT c.*, 
                   COALESCE(NULLIF(c.sender, ''), u_sender.display_name) as sender,
                   rr.read_at,
                   IF(st_me.id IS NOT NULL, 1, 0) as is_starred,
                   (SELECT COUNT(*) FROM {$wpdb->prefix}persian_oa_attachments WHERE correspondence_id = c.id) as attachment_count,
                   (SELECT COUNT(*) FROM {$wpdb->prefix}persian_oa_comments WHERE correspondence_id = c.id) as comment_count
            FROM $table_correspondence c
            $joins
            LEFT JOIN {$wpdb->users} u_sender ON u_sender.ID = c.created_by
            LEFT JOIN {$wpdb->prefix}persian_oa_starred st_me ON c.id = st_me.correspondence_id AND st_me.user_id = %d
            WHERE $where_clause
            ORDER BY c.created_at DESC
            LIMIT %d OFFSET %d
        ";
        
        array_unshift($params, $userId);
        $params[] = $perPage;
        $params[] = $offset;
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }

    /**
     * Inbox count honoring the same filters as getInbox().
     */
    public static function getInboxCountFiltered($userId, $filters = []) {
        global $wpdb;
        list($where_clause, $params) = self::buildInboxWhere($userId, $filters);
        $sql = "SELECT COUNT(DISTINCT c.id) FROM {$wpdb->prefix}persian_oa_correspondence c " . self::inboxJoins($userId) . " WHERE $where_clause";
        return (int) $wpdb->get_var($wpdb->prepare($sql, $params));
    }
    
    /**
     * Get inbox count
     */
    public static function getInboxCount($userId, $unreadOnly = false) {
        return self::getInboxCountFiltered($userId, $unreadOnly ? ['unread' => 1] : []);
    }
    
    /**
     * Get sent items
     */
    public static function getSentItems($userId, $page = 1, $perPage = 20) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_correspondence';
        $offset = ($page - 1) * $perPage;
        
        $table_read = $wpdb->prefix . 'persian_oa_read_receipts';
        $table_ref = $wpdb->prefix . 'persian_oa_referrals';
        $table_cc = $wpdb->prefix . 'persian_oa_cc_recipients';
        // read_count: only recipients (primary, referral to_user, cc) who have read
        $sql = "
            SELECT c.*,
                   (SELECT COUNT(*) FROM {$wpdb->prefix}persian_oa_attachments WHERE correspondence_id = c.id) as attachment_count,
                   (SELECT COUNT(*) FROM $table_read rr
                    WHERE rr.correspondence_id = c.id
                      AND ( rr.user_id = c.primary_recipient
                            OR rr.user_id IN (SELECT to_user FROM $table_ref WHERE correspondence_id = c.id)
                            OR rr.user_id IN (SELECT user_id FROM $table_cc WHERE correspondence_id = c.id) )
                   ) as read_count,
                   (SELECT COUNT(*) FROM $table_ref WHERE correspondence_id = c.id) as referral_count
            FROM $table c
            WHERE c.created_by = %d
            ORDER BY c.created_at DESC
            LIMIT %d OFFSET %d
        ";
        
        return $wpdb->get_results($wpdb->prepare($sql, $userId, $perPage, $offset));
    }
    
    /**
     * Get total count of sent items for pagination
     */
    public static function getSentItemsCount($userId) {
        global $wpdb;
        $table = $wpdb->prefix . 'persian_oa_correspondence';
        $sql = "SELECT COUNT(*) FROM $table WHERE created_by = %d";
        return (int) $wpdb->get_var($wpdb->prepare($sql, $userId));
    }
    
    /**
     * Get replied items (primary recipient replies OR responded referrals)
     */
    public static function getRepliedItems($userId, $page = 1, $perPage = 20) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_correspondence';
        $refTable = $wpdb->prefix . 'persian_oa_referrals';
        $offset = ($page - 1) * $perPage;
        
        $users_table = $wpdb->users;
        $sql = "
            SELECT c.*,
                   COALESCE(NULLIF(c.sender, ''), u.display_name) as sender,
                   COALESCE(c.replied_at, (SELECT MAX(r.responded_at) FROM {$refTable} r WHERE r.correspondence_id = c.id AND r.to_user = %d AND r.status = 'responded')) as effective_replied_at
            FROM $table c
            LEFT JOIN $users_table u ON u.ID = c.created_by
            WHERE (
                (c.primary_recipient = %d AND c.replied_at IS NOT NULL)
                OR EXISTS (SELECT 1 FROM {$refTable} r WHERE r.correspondence_id = c.id AND r.to_user = %d AND r.status = 'responded')
            )
            ORDER BY effective_replied_at DESC
            LIMIT %d OFFSET %d
        ";
        
        return $wpdb->get_results($wpdb->prepare($sql, $userId, $userId, $userId, $perPage, $offset));
    }

    public static function getRepliedCount($userId) {
        global $wpdb;
        $refTable = $wpdb->prefix . 'persian_oa_referrals';
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}persian_oa_correspondence c
             WHERE (c.primary_recipient = %d AND c.replied_at IS NOT NULL)
                OR EXISTS (SELECT 1 FROM {$refTable} r WHERE r.correspondence_id = c.id AND r.to_user = %d AND r.status = 'responded')",
            $userId,
            $userId
        ));
    }

    /**
     * Pending: unanswered incoming/internal letters, outgoing letters waiting for this signer,
     * OR letters with a pending referral assigned to this user.
     */
    private static function pendingCondition() {
        global $wpdb;
        $refTable = $wpdb->prefix . 'persian_oa_referrals';
        return "c.status NOT IN ('draft', 'cancelled', 'archived')
            AND (
                (
                    c.primary_recipient = %d
                    AND c.replied_at IS NULL
                    AND (
                        (c.type = 'incoming' AND c.status = 'pending')
                        OR (c.type = 'internal' AND c.status IN ('sent', 'read'))
                        OR (c.type = 'outgoing' AND c.status = 'pending')
                    )
                )
                OR EXISTS (
                    SELECT 1 FROM {$refTable} r
                    WHERE r.correspondence_id = c.id
                      AND r.to_user = %d
                      AND r.status = 'pending'
                )
            )";
    }
    
    /**
     * Get pending items
     */
    public static function getPendingItems($userId, $page = 1, $perPage = 20) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_correspondence';
        $refTable = $wpdb->prefix . 'persian_oa_referrals';
        $offset = ($page - 1) * $perPage;
        
        $users_table = $wpdb->users;
        $sql = "
            SELECT c.*,
                   COALESCE(
                       (SELECT MIN(r.deadline) FROM {$refTable} r WHERE r.correspondence_id = c.id AND r.to_user = %d AND r.status = 'pending' AND r.deadline IS NOT NULL),
                       c.deadline
                   ) as effective_deadline,
                   DATEDIFF(
                       COALESCE(
                           (SELECT MIN(r.deadline) FROM {$refTable} r WHERE r.correspondence_id = c.id AND r.to_user = %d AND r.status = 'pending' AND r.deadline IS NOT NULL),
                           c.deadline
                       ),
                       %s
                   ) as days_remaining,
                   EXISTS (SELECT 1 FROM {$refTable} r WHERE r.correspondence_id = c.id AND r.to_user = %d AND r.status = 'pending') as is_referral,
                   COALESCE(NULLIF(c.sender, ''), u.display_name) as sender
            FROM $table c
            LEFT JOIN $users_table u ON u.ID = c.created_by
            WHERE " . self::pendingCondition() . "
            ORDER BY CASE WHEN effective_deadline IS NULL THEN 1 ELSE 0 END, effective_deadline ASC, c.created_at DESC
            LIMIT %d OFFSET %d
        ";
        
        return $wpdb->get_results($wpdb->prepare($sql, $userId, $userId, current_time('mysql'), $userId, $userId, $userId, $perPage, $offset));
    }
    
    /**
     * Get starred items
     */
    public static function getStarredItems($userId, $page = 1, $perPage = 20) {
        global $wpdb;
        
        $table_correspondence = $wpdb->prefix . 'persian_oa_correspondence';
        $table_starred = $wpdb->prefix . 'persian_oa_starred';
        $offset = ($page - 1) * $perPage;
        
        $sql = "
            SELECT c.*, s.color, s.note, s.created_at as starred_at
            FROM $table_correspondence c
            INNER JOIN $table_starred s ON c.id = s.correspondence_id
            WHERE s.user_id = %d
            ORDER BY s.created_at DESC
            LIMIT %d OFFSET %d
        ";
        
        return $wpdb->get_results($wpdb->prepare($sql, $userId, $perPage, $offset));
    }
    
    /**
     * Toggle star
     */
    public static function toggleStar($correspondenceId, $userId, $color = 'gold', $note = null) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_starred';
        
        // Check if already starred
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE correspondence_id = %d AND user_id = %d",
            $correspondenceId,
            $userId
        ));
        
        if ($exists) {
            return $wpdb->delete($table, [
                'correspondence_id' => $correspondenceId,
                'user_id' => $userId
            ]);
        } else {
            return self::saveStar( $correspondenceId, $userId, $color, $note );
        }
    }

    public static function removeStar( $correspondenceId, $userId ) {
        global $wpdb;
        return $wpdb->delete(
            $wpdb->prefix . 'persian_oa_starred',
            [
                'correspondence_id' => $correspondenceId,
                'user_id'           => $userId,
            ]
        );
    }

    /**
     * Create or update a star without removing it.
     */
    public static function saveStar( $correspondenceId, $userId, $color = 'gold', $note = null ) {
        global $wpdb;
        $allowed = [ 'gold', 'red', 'blue', 'green' ];
        $color   = in_array( (string) $color, $allowed, true ) ? (string) $color : 'gold';
        $note    = $note !== null ? sanitize_text_field( (string) $note ) : '';
        $table   = $wpdb->prefix . 'persian_oa_starred';
        $exists  = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM $table WHERE correspondence_id = %d AND user_id = %d",
                $correspondenceId,
                $userId
            )
        );
        if ( $exists ) {
            return $wpdb->update(
                $table,
                [ 'color' => $color, 'note' => $note ],
                [ 'correspondence_id' => $correspondenceId, 'user_id' => $userId ]
            );
        }
        return $wpdb->insert(
            $table,
            [
                'correspondence_id' => $correspondenceId,
                'user_id'           => $userId,
                'color'             => $color,
                'note'              => $note,
                'created_at'        => current_time( 'mysql' ),
            ]
        );
    }
    
    /**
     * Mark as read
     */
    public static function markAsRead($correspondenceId, $userId) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_read_receipts';
        
        // Check if already read
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE correspondence_id = %d AND user_id = %d",
            $correspondenceId,
            $userId
        ));
        
        if (!$exists) {
            return $wpdb->insert($table, [
                'correspondence_id' => $correspondenceId,
                'user_id' => $userId,
                'read_at' => current_time('mysql'),
                'ip_address' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : null
            ]);
        }
        
        return true;
    }
    
    /**
     * Get archive items
     */
    /**
     * Archive: approved/archived letters the user created, received, was CC'd on or referred.
     * date_from / date_to must be Gregorian Y-m-d.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    private static function buildArchiveWhere($userId, $filters) {
        global $wpdb;

        $where = [
            "(c.created_by = %d OR c.primary_recipient = %d
              OR EXISTS (SELECT 1 FROM {$wpdb->prefix}persian_oa_cc_recipients cc WHERE cc.correspondence_id = c.id AND cc.user_id = %d)
              OR EXISTS (SELECT 1 FROM {$wpdb->prefix}persian_oa_referrals r WHERE r.correspondence_id = c.id AND (r.to_user = %d OR r.from_user = %d)))",
            "c.status IN ('approved', 'archived')",
        ];
        $params = [$userId, $userId, $userId, $userId, $userId];
        
        // Apply filters
        if (!empty($filters['date_from'])) {
            $where[] = "c.letter_date >= %s";
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $where[] = "c.letter_date <= %s";
            $params[] = $filters['date_to'];
        }
        
        if (!empty($filters['category'])) {
            $where[] = "c.category = %s";
            $params[] = $filters['category'];
        }
        
        if (!empty($filters['search'])) {
            $where[] = "(c.subject LIKE %s OR c.number LIKE %s OR c.archive_code LIKE %s)";
            $search = '%' . $wpdb->esc_like($filters['search']) . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }
        
        return [ implode(' AND ', $where), $params ];
    }

    public static function getArchiveItems($userId, $filters = [], $page = 1, $perPage = 20) {
        global $wpdb;

        $offset = (max(1, (int) $page) - 1) * $perPage;
        list($where_clause, $params) = self::buildArchiveWhere($userId, $filters);

        $sql = "SELECT c.* FROM {$wpdb->prefix}persian_oa_correspondence c WHERE $where_clause ORDER BY c.letter_date DESC, c.id DESC LIMIT %d OFFSET %d";
        $params[] = $perPage;
        $params[] = $offset;
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }

    public static function getArchiveCount($userId, $filters = []) {
        global $wpdb;
        list($where_clause, $params) = self::buildArchiveWhere($userId, $filters);
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}persian_oa_correspondence c WHERE $where_clause", $params));
    }
    
    /**
     * Get statistics for dashboard
     */
    public static function getStatistics($userId) {
        $stats = [
            'inbox_total' => self::getInboxCount($userId),
            'inbox_unread' => self::getInboxCount($userId, true),
            'pending' => self::getPendingCount($userId),
            'starred' => self::getStarredCount($userId),
            'sent_today' => self::getSentTodayCount($userId),
            'overdue' => self::getOverdueCount($userId)
        ];
        
        return $stats;
    }
    
    /**
     * Get pending count (public for pagination and display)
     */
    public static function getPendingCount($userId) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_correspondence';
        
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table c WHERE " . self::pendingCondition(),
            $userId,
            $userId
        ));
    }
    
    /**
     * Get starred count
     */
    public static function getStarredCount($userId) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_starred';
        
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE user_id = %d",
            $userId
        ));
    }
    
    /**
     * Get sent today count
     */
    private static function getSentTodayCount($userId) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_correspondence';
        
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE created_by = %d AND DATE(created_at) = %s",
            $userId,
            current_time('Y-m-d')
        ));
    }
    
    /**
     * Get overdue count (primary recipient letters OR pending referrals past deadline)
     */
    private static function getOverdueCount($userId) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'persian_oa_correspondence';
        $refTable = $wpdb->prefix . 'persian_oa_referrals';
        $now = current_time('mysql');
        
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table c
             WHERE c.status NOT IN ('draft', 'archived', 'cancelled')
               AND (
                   (c.primary_recipient = %d AND c.deadline < %s AND c.replied_at IS NULL AND c.status NOT IN ('approved', 'rejected'))
                   OR EXISTS (
                       SELECT 1 FROM {$refTable} r
                       WHERE r.correspondence_id = c.id
                         AND r.to_user = %d
                         AND r.status = 'pending'
                         AND r.deadline IS NOT NULL
                         AND r.deadline < %s
                   )
               )",
            $userId,
            $now,
            $userId,
            $now
        ));
    }
}

