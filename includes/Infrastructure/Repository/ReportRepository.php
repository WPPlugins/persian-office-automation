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
     * Get correspondence counts by type and status (excluding cancelled letters)
     * 
     * @return array
     */
    public function getCorrespondenceStats( $from = null, $to = null, ?int $secretariatId = null ) {
        $params = [];
        $where  = "status <> 'cancelled'" . $this->rangeClause( 'created_at', $from, $to, $params );
        if ( $secretariatId !== null && $secretariatId > 0 ) {
            $where   .= ' AND secretariat_id = %d';
            $params[] = $secretariatId;
        }
        $sql    = "SELECT type, status, COUNT(*) as count 
                FROM {$this->wpdb->prefix}persian_oa_correspondence 
                WHERE {$where}
                GROUP BY type, status";
        return $this->run( $sql, $params );
    }
    
    /**
     * Get correspondence counts by priority (excluding cancelled letters)
     * 
     * @return array
     */
    public function getCorrespondenceByPriority( $from = null, $to = null, ?int $secretariatId = null ) {
        $params = [];
        $where  = "status <> 'cancelled'" . $this->rangeClause( 'created_at', $from, $to, $params );
        if ( $secretariatId !== null && $secretariatId > 0 ) {
            $where   .= ' AND secretariat_id = %d';
            $params[] = $secretariatId;
        }
        $sql    = "SELECT priority, COUNT(*) as count 
                FROM {$this->wpdb->prefix}persian_oa_correspondence 
                WHERE {$where}
                GROUP BY priority";
        return $this->run( $sql, $params );
    }

    /**
     * Get monthly correspondence stats for the given range (or last 6 months), excluding cancelled letters.
     *
     * @param string|null $from Gregorian Y-m-d start date.
     * @param string|null $to   Gregorian Y-m-d end date.
     * @return array
     */
    public function getMonthlyStats( $from = null, $to = null, ?int $secretariatId = null ) {
        $params = [];
        $range  = $this->rangeClause( 'created_at', $from, $to, $params );
        if ( $range === '' ) {
            $since    = ( new \DateTimeImmutable( current_time( 'Y-m-01' ) . ' 00:00:00' ) )->modify( '-5 months' )->format( 'Y-m-d H:i:s' );
            $where    = "status <> 'cancelled' AND created_at >= %s";
            $params[] = $since;
        } else {
            $where = "status <> 'cancelled'" . $range;
        }
        if ( $secretariatId !== null && $secretariatId > 0 ) {
            $where   .= ' AND secretariat_id = %d';
            $params[] = $secretariatId;
        }
        $sql = "SELECT
                    DATE_FORMAT(created_at, '%Y-%m') as month,
                    type,
                    COUNT(*) as count
                FROM {$this->wpdb->prefix}persian_oa_correspondence
                WHERE {$where}
                GROUP BY month, type
                ORDER BY month ASC";
        return $this->run( $sql, $params );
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
        $now = current_time( 'mysql' );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $sql = $this->wpdb->prepare(
            "SELECT * FROM {$this->wpdb->prefix}persian_oa_meetings 
             WHERE meeting_date >= %s 
             ORDER BY meeting_date ASC 
             LIMIT %d",
            $now,
            $limit
        );
        return $this->wpdb->get_results($sql, ARRAY_A);
    }
}


