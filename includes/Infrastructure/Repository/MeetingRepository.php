<?php
/**
 * Meeting Repository Implementation
 * Table names from $wpdb->prefix; all values via prepare().
 *
 * @package PersianOfficeAutomation\Infrastructure\Repository
 * @phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * @phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * @phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 * @phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
 */

namespace PersianOfficeAutomation\Infrastructure\Repository;

use PersianOfficeAutomation\Domain\Entity\Meeting;
use PersianOfficeAutomation\Domain\Repository\MeetingRepositoryInterface;

class MeetingRepository implements MeetingRepositoryInterface {
    
    private $table;
    private $participantsTable;
    
    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'persian_oa_meetings';
        $this->participantsTable = $wpdb->prefix . 'persian_oa_meeting_participants';
    }
    
    public function save(Meeting $meeting) {
        global $wpdb;
        
        $data = $meeting->toArray();
        unset($data['id']);
        unset($data['created_at']);
        unset($data['updated_at']);
        // Table from prefix. phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $result = $wpdb->insert($this->table, $data);
        
        if ($result) {
            return $wpdb->insert_id;
        }
        
        return ['error' => $wpdb->last_error ?: 'خطا در ذخیره جلسه در پایگاه داده.'];
    }
    
    public function update(Meeting $meeting) {
        global $wpdb;
        
        $data = $meeting->toArray();
        $id = $data['id'];
        unset($data['id']);
        unset($data['created_at']);
        unset($data['updated_at']);
        // Table from prefix. phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $result = $wpdb->update($this->table, $data, ['id' => $id]);
        
        return $result !== false;
    }
    
    public function findById($id) {
        global $wpdb;
        // Table from prefix. phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}persian_oa_meetings WHERE id = %d", $id), ARRAY_A);
        
        if ($row) {
            return Meeting::fromArray($row);
        }
        
        return null;
    }
    
    public function findByOrganizer($userId) {
        global $wpdb;
        // Table from prefix. phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}persian_oa_meetings WHERE organizer_id = %d ORDER BY meeting_date DESC",
            $userId
        ), ARRAY_A);

        return array_map([Meeting::class, 'fromArray'], $results ?: []);
    }

    public function findByOrganizerPaginated($userId, $limit, $offset) {
        global $wpdb;
        // Table from prefix. phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}persian_oa_meetings WHERE organizer_id = %d ORDER BY meeting_date DESC LIMIT %d OFFSET %d",
            $userId,
            (int) $limit,
            (int) $offset
        ), ARRAY_A);

        return array_map([Meeting::class, 'fromArray'], $results ?: []);
    }

    public function countByOrganizer($userId) {
        global $wpdb;
        // Table from prefix. phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}persian_oa_meetings WHERE organizer_id = %d",
            $userId
        ));
    }

    public function findUpcoming($userId) {
        global $wpdb;
        $now     = current_time( 'mysql' );
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DISTINCT m.* FROM {$this->table} m
                 LEFT JOIN {$this->participantsTable} p ON p.meeting_id = m.id
                 WHERE (m.organizer_id = %d OR p.user_id = %d)
                   AND m.meeting_date >= %s
                   AND m.status <> 'cancelled'
                 ORDER BY m.meeting_date ASC LIMIT 20",
                $userId,
                $userId,
                $now
            ),
            ARRAY_A
        );
        return array_map( [ Meeting::class, 'fromArray' ], $results ?: [] );
    }

    public function findByUserPaginated( $userId, $limit, $offset ) {
        global $wpdb;
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DISTINCT m.* FROM {$this->table} m
                 LEFT JOIN {$this->participantsTable} p ON p.meeting_id = m.id
                 WHERE m.organizer_id = %d OR p.user_id = %d
                 ORDER BY m.meeting_date DESC LIMIT %d OFFSET %d",
                $userId,
                $userId,
                (int) $limit,
                (int) $offset
            ),
            ARRAY_A
        );
        return array_map( [ Meeting::class, 'fromArray' ], $results ?: [] );
    }

    public function countByUser( $userId ) {
        global $wpdb;
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT m.id) FROM {$this->table} m
                 LEFT JOIN {$this->participantsTable} p ON p.meeting_id = m.id
                 WHERE m.organizer_id = %d OR p.user_id = %d",
                $userId,
                $userId
            )
        );
    }

    /**
     * Filtered meeting listing. Pass $userId = null for managers viewing all meetings.
     *
     * @param array{status?:string, search?:string} $filters
     * @return Meeting[]
     */
    public function findFilteredPaginated( ?int $userId, array $filters, int $limit, int $offset ): array {
        global $wpdb;
        list( $join, $where, $params ) = $this->buildFilteredParts( $userId, $filters );
        $params[] = $limit;
        $params[] = $offset;
        $sql      = "SELECT DISTINCT m.* FROM {$this->table} m {$join} WHERE {$where} ORDER BY m.meeting_date DESC LIMIT %d OFFSET %d";
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
        return array_map( [ Meeting::class, 'fromArray' ], $results ?: [] );
    }

    /**
     * @param array{status?:string, search?:string} $filters
     */
    public function countFiltered( ?int $userId, array $filters ): int {
        global $wpdb;
        list( $join, $where, $params ) = $this->buildFilteredParts( $userId, $filters );
        $sql = "SELECT COUNT(DISTINCT m.id) FROM {$this->table} m {$join} WHERE {$where}";
        if ( ! empty( $params ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            return (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return (int) $wpdb->get_var( $sql );
    }

    /**
     * @param array{status?:string, search?:string} $filters
     * @return array{0:string, 1:string, 2:array<int,mixed>}
     */
    private function buildFilteredParts( ?int $userId, array $filters ): array {
        global $wpdb;
        $join   = '';
        $where  = [ '1 = 1' ];
        $params = [];
        if ( $userId !== null && $userId > 0 ) {
            $join     = "LEFT JOIN {$this->participantsTable} p ON p.meeting_id = m.id";
            $where[]  = '(m.organizer_id = %d OR p.user_id = %d)';
            $params[] = $userId;
            $params[] = $userId;
        }
        if ( ! empty( $filters['status'] ) && in_array( $filters['status'], [ 'scheduled', 'held', 'cancelled' ], true ) ) {
            $where[]  = 'm.status = %s';
            $params[] = $filters['status'];
        }
        if ( ! empty( $filters['search'] ) ) {
            $like     = '%' . $wpdb->esc_like( (string) $filters['search'] ) . '%';
            $where[]  = '(m.title LIKE %s OR m.location LIKE %s OR m.description LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        return [ $join, implode( ' AND ', $where ), $params ];
    }

    public function isParticipant( $meetingId, $userId ) {
        global $wpdb;
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->participantsTable} WHERE meeting_id = %d AND user_id = %d",
                $meetingId,
                $userId
            )
        ) > 0;
    }

    public function updateAttendance( $meetingId, $userId, $attendance ) {
        global $wpdb;
        $allowed = [ 'pending', 'accepted', 'declined', 'tentative' ];
        if ( ! in_array( $attendance, $allowed, true ) ) {
            return false;
        }
        return $wpdb->update(
            $this->participantsTable,
            [ 'attendance' => $attendance ],
            [ 'meeting_id' => $meetingId, 'user_id' => $userId ]
        ) !== false;
    }
    
    public function addParticipant($meetingId, $userId) {
        global $wpdb;
        // Table from prefix. phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $wpdb->insert($this->participantsTable, [
            'meeting_id' => $meetingId,
            'user_id' => $userId,
            'attendance' => 'pending'
        ]);
    }
    
    public function getParticipants($meetingId) {
        global $wpdb;
        // Table names from prefix/wpdb. phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->get_results($wpdb->prepare(
            "SELECT p.*, u.display_name FROM {$wpdb->prefix}persian_oa_meeting_participants p 
             LEFT JOIN {$wpdb->users} u ON p.user_id = u.ID 
             WHERE meeting_id = %d", 
            $meetingId
        ));
    }

    public function findBetween($userId, $start, $end) {
        global $wpdb;
        // Table from prefix. phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT m.* FROM {$this->table} m
             LEFT JOIN {$this->participantsTable} p ON p.meeting_id = m.id
             WHERE (m.organizer_id = %d OR p.user_id = %d)
               AND m.meeting_date >= %s AND m.meeting_date <= %s
             ORDER BY m.meeting_date ASC",
            $userId, $userId, $start, $end
        ), ARRAY_A);
        return array_map([Meeting::class, 'fromArray'], $results ?: []);
    }

    /**
     * Remove a single participant from a meeting (preserving other participants' attendance).
     */
    public function removeParticipant( $meetingId, $userId ) {
        global $wpdb;
        $wpdb->delete(
            $this->participantsTable,
            [
                'meeting_id' => (int) $meetingId,
                'user_id'    => (int) $userId,
            ],
            [ '%d', '%d' ]
        );
    }

    /**
     * Remove all participants for a meeting (used before delete)
     */
    public function removeParticipants($meetingId) {
        global $wpdb;
        $table = $this->participantsTable;
        // Table from prefix. phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $wpdb->delete($table, ['meeting_id' => $meetingId], ['%d']);
    }

    /**
     * Delete a meeting and its participants
     */
    public function delete($id) {
        global $wpdb;
        $this->removeParticipants($id);
        // Table from prefix. phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $wpdb->delete($this->table, ['id' => $id], ['%d']) !== false;
    }
}


