<?php
/**
 * Report Repository
 * Table names from $wpdb->prefix; no user input in SQL.
 *
 * @package OfficeAutomation
 * @phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
 * @phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 * @phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
 */

namespace PersianOfficeAutomation\Infrastructure\Repository;

class ReportRepository {
    
    private $wpdb;
    
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }
    
    /**
     * Get correspondence counts by type and status
     * 
     * @return array
     */
    public function getCorrespondenceStats( $from = null, $to = null ) {
        $params = [];
        $where  = '1=1' . $this->rangeClause( 'created_at', $from, $to, $params );
        $sql    = "SELECT type, status, COUNT(*) as count 
                FROM {$this->wpdb->prefix}persian_oa_correspondence 
                WHERE {$where}
                GROUP BY type, status";
        return $this->run( $sql, $params );
    }
    
    /**
     * Get correspondence counts by priority
     * 
     * @return array
     */
    public function getCorrespondenceByPriority( $from = null, $to = null ) {
        $params = [];
        $where  = '1=1' . $this->rangeClause( 'created_at', $from, $to, $params );
        $sql    = "SELECT priority, COUNT(*) as count 
                FROM {$this->wpdb->prefix}persian_oa_correspondence 
                WHERE {$where}
                GROUP BY priority";
        return $this->run( $sql, $params );
    }

    /**
     * Get monthly correspondence stats for the last 6 months
     * 
     * @return array
     */
    public function getMonthlyStats() {
        // Last 6 months
        $sql = "SELECT 
                    DATE_FORMAT(created_at, '%Y-%m') as month,
                    type,
                    COUNT(*) as count
                FROM {$this->wpdb->prefix}persian_oa_correspondence
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                GROUP BY month, type
                ORDER BY month ASC";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $this->wpdb->get_results($sql, ARRAY_A);
    }
    
    /**
     * Get task statistics
     * 
     * @return array
     */
    public function getTaskStats( $from = null, $to = null ) {
        $params = [];
        $where  = '1=1' . $this->rangeClause( 'created_at', $from, $to, $params );
        $sql    = "SELECT status, COUNT(*) as count 
                FROM {$this->wpdb->prefix}persian_oa_tasks 
                WHERE {$where}
                GROUP BY status";
        return $this->run( $sql, $params );
    }

    /**
     * @param array<int, string> $params
     */
    private function rangeClause( string $column, $from, $to, array &$params ): string {
        $sql = '';
        if ( is_string( $from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
            $sql     .= " AND {$column} >= %s";
            $params[] = $from . ' 00:00:00';
        }
        if ( is_string( $to ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
            $sql     .= " AND {$column} <= %s";
            $params[] = $to . ' 23:59:59';
        }
        return $sql;
    }

    /**
     * @param array<int, string> $params
     * @return array<int, array<string, mixed>>
     */
    private function run( string $sql, array $params ) {
        if ( $params ) {
            $sql = $this->wpdb->prepare( $sql, $params );
        }
        $rows = $this->wpdb->get_results( $sql, ARRAY_A );
        return is_array( $rows ) ? $rows : [];
    }
    
    /**
     * Get upcoming meetings
     * 
     * @param int $limit
     * @return array
     */
    public function getUpcomingMeetings($limit = 5) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $sql = $this->wpdb->prepare(
            "SELECT * FROM {$this->wpdb->prefix}persian_oa_meetings 
             WHERE meeting_date >= NOW() 
             ORDER BY meeting_date ASC 
             LIMIT %d",
            $limit
        );
        return $this->wpdb->get_results($sql, ARRAY_A);
    }
}


