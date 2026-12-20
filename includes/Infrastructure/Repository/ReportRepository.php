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
     * @param string|null $from
     * @param string|null $to
     * @param int|null    $secretariatId
     * @param int[]|null  $secretariatIds
     * @return array
     */
    public function getCorrespondenceStats( $from = null, $to = null, ?int $secretariatId = null, ?array $secretariatIds = null ) {
        $params = [];
        $where  = "status <> 'cancelled'"
            . $this->rangeClause( 'created_at', $from, $to, $params )
            . $this->secretariatClause( $secretariatId, $secretariatIds, $params );
        $sql    = "SELECT type, status, COUNT(*) as count 
                FROM {$this->wpdb->prefix}persian_oa_correspondence 
                WHERE {$where}
                GROUP BY type, status";
        return $this->run( $sql, $params );
    }
    
    /**
     * Get correspondence counts by priority (excluding cancelled letters)
     *
     * @param string|null $from
     * @param string|null $to
     * @param int|null    $secretariatId
     * @param int[]|null  $secretariatIds
     * @return array
     */
    public function getCorrespondenceByPriority( $from = null, $to = null, ?int $secretariatId = null, ?array $secretariatIds = null ) {
        $params = [];
        $where  = "status <> 'cancelled'"
            . $this->rangeClause( 'created_at', $from, $to, $params )
            . $this->secretariatClause( $secretariatId, $secretariatIds, $params );
        $sql    = "SELECT priority, COUNT(*) as count 
                FROM {$this->wpdb->prefix}persian_oa_correspondence 
                WHERE {$where}
                GROUP BY priority";
        return $this->run( $sql, $params );
    }

    /**
     * Get daily correspondence counts by type for accurate Jalali monthly bucketing.
     *
     * @param string|null $from           Gregorian Y-m-d start date.
     * @param string|null $to             Gregorian Y-m-d end date.
     * @param int|null    $secretariatId  Optional single secretariat filter.
     * @param int[]|null  $secretariatIds Optional allowed secretariat IDs scope.
     * @return array<int, array<string, mixed>>
     */
    public function getDailyStats( $from = null, $to = null, ?int $secretariatId = null, ?array $secretariatIds = null ) {
        $params = [];
        $where  = "status <> 'cancelled'"
            . $this->rangeClause( 'created_at', $from, $to, $params )
            . $this->secretariatClause( $secretariatId, $secretariatIds, $params );
        $sql    = "SELECT
                    DATE(created_at) as created_day,
                    type,
                    COUNT(*) as count
                FROM {$this->wpdb->prefix}persian_oa_correspondence
                WHERE {$where}
                GROUP BY created_day, type
                ORDER BY created_day ASC";
        return $this->run( $sql, $params );
    }

    /**
     * Get monthly correspondence stats for the given range (or last 6 months), excluding cancelled letters.
     *
     * @param string|null $from Gregorian Y-m-d start date.
     * @param string|null $to   Gregorian Y-m-d end date.
     * @param int|null    $secretariatId
     * @param int[]|null  $secretariatIds
     * @return array
     */
    public function getMonthlyStats( $from = null, $to = null, ?int $secretariatId = null, ?array $secretariatIds = null ) {
        $params = [];
        $range  = $this->rangeClause( 'created_at', $from, $to, $params );
        if ( $range === '' ) {
            $since    = ( new \DateTimeImmutable( current_time( 'Y-m-01' ) . ' 00:00:00' ) )->modify( '-5 months' )->format( 'Y-m-d H:i:s' );
            $where    = "status <> 'cancelled' AND created_at >= %s";
            $params[] = $since;
        } else {
            $where = "status <> 'cancelled'" . $range;
        }
        $where .= $this->secretariatClause( $secretariatId, $secretariatIds, $params );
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
     * @param array<int, mixed> $params
     */
    private function rangeClause( string $column, $from, $to, array &$params ): string {
        $validFrom = is_string( $from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : null;
        $validTo   = is_string( $to ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : null;
        if ( $validFrom !== null && $validTo !== null && $validFrom > $validTo ) {
            $tmp       = $validFrom;
            $validFrom = $validTo;
            $validTo   = $tmp;
        }
        $sql = '';
        if ( $validFrom !== null ) {
            $sql     .= " AND {$column} >= %s";
            $params[] = $validFrom . ' 00:00:00';
        }
        if ( $validTo !== null ) {
            $sql     .= " AND {$column} <= %s";
            $params[] = $validTo . ' 23:59:59';
        }
        return $sql;
    }

    /**
     * @param int|null          $secretariatId
     * @param int[]|null        $secretariatIds
     * @param array<int, mixed> $params
     */
    private function secretariatClause( ?int $secretariatId, ?array $secretariatIds, array &$params ): string {
        $sql = '';
        if ( $secretariatId !== null && $secretariatId > 0 ) {
            $sql     .= ' AND secretariat_id = %d';
            $params[] = $secretariatId;
        }
        if ( $secretariatIds !== null ) {
            $ids = array_values( array_unique( array_filter( array_map( 'intval', $secretariatIds ) ) ) );
            if ( empty( $ids ) ) {
                return ' AND 1=0';
            }
            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            $sql         .= " AND secretariat_id IN ({$placeholders})";
            foreach ( $ids as $id ) {
                $params[] = $id;
            }
        }
        return $sql;
    }

    /**
     * @param array<int, mixed> $params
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
     * Get upcoming meetings (excluding cancelled meetings)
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
               AND status <> 'cancelled'
             ORDER BY meeting_date ASC 
             LIMIT %d",
            $now,
            $limit
        );
        $rows = $this->wpdb->get_results( $sql, ARRAY_A );
        return is_array( $rows ) ? $rows : [];
    }
}


