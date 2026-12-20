<?php
/**
 * Correspondence Repository Implementation
 * Table name from $wpdb->prefix; all user input is passed via prepare().
 *
 * @package OfficeAutomation
 * @phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
 * @phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from $wpdb->prefix.
 * @phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is prefixed, params prepared.
 */

namespace PersianOfficeAutomation\Infrastructure\Repository;

use PersianOfficeAutomation\Domain\Entity\Correspondence;
use PersianOfficeAutomation\Domain\Repository\CorrespondenceRepositoryInterface;

class CorrespondenceRepository implements CorrespondenceRepositoryInterface {
    
    private $wpdb;
    private $table;
    
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->table = $wpdb->prefix . 'persian_oa_correspondence';
    }
    
    /**
     * Find correspondence by ID
     */
    public function findById($id) {
        $result = $this->wpdb->get_row(
            $this->wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d", $id),
            ARRAY_A
        );
        
        if (!$result) {
            return null;
        }
        
        return Correspondence::fromArray($result);
    }
    
    /**
     * Find correspondence by number
     */
    public function findByNumber($number) {
        $result = $this->wpdb->get_row(
            $this->wpdb->prepare("SELECT * FROM {$this->table} WHERE number = %s", $number),
            ARRAY_A
        );
        
        if (!$result) {
            return null;
        }
        
        return Correspondence::fromArray($result);
    }
    
    /**
     * Get all correspondence by type
     */
    public function findByType($type, $filters = [], $limit = 50, $offset = 0) {
        $where = $this->wpdb->prepare("WHERE type = %s", $type);
        
        // Apply filters
        if (!empty($filters['status'])) {
            $where .= $this->wpdb->prepare(" AND status = %s", $filters['status']);
        }
        
        if (!empty($filters['priority'])) {
            $where .= $this->wpdb->prepare(" AND priority = %s", $filters['priority']);
        }
        
        if (!empty($filters['category'])) {
            $where .= $this->wpdb->prepare(" AND category = %s", $filters['category']);
        }
        
        if (!empty($filters['search'])) {
            $search = '%' . $this->wpdb->esc_like($filters['search']) . '%';
            $where .= $this->wpdb->prepare(" AND (subject LIKE %s OR number LIKE %s OR sender LIKE %s)", $search, $search, $search);
        }
        
        if (!empty($filters['date_from'])) {
            $where .= $this->wpdb->prepare(" AND letter_date >= %s", $filters['date_from']);
        }
        
        if (!empty($filters['date_to'])) {
            $where .= $this->wpdb->prepare(" AND letter_date <= %s", $filters['date_to']);
        }
        
        $sql = "SELECT * FROM {$this->wpdb->prefix}persian_oa_correspondence {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d";
        $results = $this->wpdb->get_results(
            $this->wpdb->prepare($sql, $limit, $offset),
            ARRAY_A
        );
        
        $entities = [];
        foreach ($results as $result) {
            $entities[] = Correspondence::fromArray($result);
        }
        
        return $entities;
    }
    
    /**
     * Save correspondence
     */
    public function save(Correspondence $correspondence) {
        $data = $correspondence->toArray();
        
        // Remove id and timestamps for insert
        unset($data['id']);
        unset($data['updated_at']);
        
        // Set created_at if not set
        if (empty($data['created_at'])) {
            $data['created_at'] = current_time('mysql');
        }
        
        $result = $this->wpdb->insert($this->table, $data);
        
        if ($result) {
            return $this->wpdb->insert_id;
        }
        
        return false;
    }
    
    /**
     * Update correspondence
     */
    public function update(Correspondence $correspondence, bool $allowCreatedAt = false) {
        $data = $correspondence->toArray();
        $id = $data['id'];
        
        // Remove id (and created_at unless explicitly allowed, e.g. sending a draft)
        unset($data['id']);
        if ( ! $allowCreatedAt ) {
            unset($data['created_at']);
        }
        
        // Update updated_at
        $data['updated_at'] = current_time('mysql');
        
        $result = $this->wpdb->update(
            $this->table,
            $data,
            ['id' => $id]
        );
        
        return $result !== false;
    }
    
    /**
     * Delete correspondence
     */
    public function delete($id) {
        // Related rows are removed; the audit log is kept as the permanent record of the deletion.
        foreach ( [ 'attachments', 'referrals', 'cc_recipients', 'comments', 'starred', 'read_receipts' ] as $related ) {
            $this->wpdb->delete( $this->wpdb->prefix . 'persian_oa_' . $related, [ 'correspondence_id' => $id ] );
        }

        $result = $this->wpdb->delete($this->table, ['id' => $id]);
        
        return $result !== false;
    }
    
    /**
     * Check if number exists
     */
    public function numberExists($number, $excludeId = null) {
        $sql = "SELECT COUNT(*) FROM {$this->wpdb->prefix}persian_oa_correspondence WHERE number = %s";
        $params = [$number];
        
        if ($excludeId !== null) {
            $sql .= " AND id != %d";
            $params[] = $excludeId;
        }
        
        $count = $this->wpdb->get_var($this->wpdb->prepare($sql, $params));
        
        return $count > 0;
    }
    
    /**
     * Generate next letter number
     */
    public function generateNextNumber($type, $prefix = '') {
        $sql = "SELECT number FROM {$this->wpdb->prefix}persian_oa_correspondence WHERE type = %s AND number LIKE %s ORDER BY id DESC LIMIT 1";
        $lastNumber = $this->wpdb->get_var(
            $this->wpdb->prepare($sql, $type, $prefix . '%')
        );
        
        if ($lastNumber) {
            // Extract numeric part
            $numericPart = preg_replace('/[^0-9]/', '', substr($lastNumber, strlen($prefix)));
            $nextNumber = intval($numericPart) + 1;
        } else {
            $nextNumber = 1;
        }
        
        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }
    
    /**
     * Get correspondence count by status
     */
    public function countByStatus($type, $status) {
        $sql = "SELECT COUNT(*) FROM {$this->wpdb->prefix}persian_oa_correspondence WHERE type = %s AND status = %s";
        return $this->wpdb->get_var($this->wpdb->prepare($sql, $type, $status));
    }

    /**
     * Find correspondence with deadline in range
     */
    public function findDeadlinesBetween($start, $end) {
        $sql = "SELECT * FROM {$this->wpdb->prefix}persian_oa_correspondence
                WHERE deadline >= %s AND deadline <= %s
                  AND (status IS NULL OR status NOT IN ('cancelled', 'archived', 'replied', 'rejected'))
                ORDER BY deadline ASC";
        $results = $this->wpdb->get_results($this->wpdb->prepare($sql, $start, $end), ARRAY_A);
        
        $entities = [];
        foreach ( $results ?: [] as $result ) {
            $entities[] = Correspondence::fromArray($result);
        }
        return $entities;
    }

    /**
     * Get dashboard counts (total, incoming, outgoing, pending).
     * When $excludeConfidentialFor is set, excludes confidential letters, other users' internal letters,
     * and (when $secretariatIds is provided) letters outside the user's accessible secretariats.
     *
     * @param int|null   $excludeConfidentialFor User ID to scope counts for, or null for supervisors.
     * @param int[]|null $secretariatIds         Accessible secretariat IDs for non-supervisors, or null to skip.
     * @return array{total: int, incoming: int, outgoing: int, pending: int}
     */
    public function getDashboardCounts( ?int $excludeConfidentialFor = null, ?array $secretariatIds = null ) {
        $scope = "status <> 'cancelled'";
        if ( $excludeConfidentialFor !== null && $excludeConfidentialFor > 0 ) {
            $uid   = (int) $excludeConfidentialFor;
            $cc    = $this->wpdb->prefix . 'persian_oa_cc_recipients';
            $ref   = $this->wpdb->prefix . 'persian_oa_referrals';
            $scope .= $this->wpdb->prepare(
                " AND (status <> 'draft' OR created_by = %d)
                  AND (
                    (type <> 'internal' AND (confidentiality NOT IN ('confidential','highly_confidential') OR confidentiality IS NULL))
                    OR created_by = %d
                    OR primary_recipient = %d
                    OR id IN (SELECT correspondence_id FROM {$cc} WHERE user_id = %d)
                    OR id IN (SELECT correspondence_id FROM {$ref} WHERE to_user = %d OR from_user = %d)
                )",
                $uid, $uid, $uid, $uid, $uid, $uid
            );

            if ( $secretariatIds !== null ) {
                $secIds = array_values( array_filter( array_map( 'intval', $secretariatIds ) ) );
                if ( ! empty( $secIds ) ) {
                    $placeholders = implode( ',', array_fill( 0, count( $secIds ), '%d' ) );
                    $scope .= $this->wpdb->prepare(
                        " AND (secretariat_id IN ({$placeholders}) OR created_by = %d OR primary_recipient = %d
                            OR id IN (SELECT correspondence_id FROM {$cc} WHERE user_id = %d)
                            OR id IN (SELECT correspondence_id FROM {$ref} WHERE to_user = %d OR from_user = %d))",
                        array_merge( $secIds, [ $uid, $uid, $uid, $uid, $uid ] )
                    );
                } else {
                    $scope .= $this->wpdb->prepare(
                        " AND (created_by = %d OR primary_recipient = %d
                            OR id IN (SELECT correspondence_id FROM {$cc} WHERE user_id = %d)
                            OR id IN (SELECT correspondence_id FROM {$ref} WHERE to_user = %d OR from_user = %d))",
                        $uid, $uid, $uid, $uid, $uid
                    );
                }
            }
        }
        $total    = (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE {$scope}" );
        $incoming = (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE type = 'incoming' AND {$scope}" );
        $outgoing = (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE type = 'outgoing' AND {$scope}" );
        $pending  = (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE status = 'pending' AND {$scope}" );
        return compact('total', 'incoming', 'outgoing', 'pending');
    }

    /**
     * Get monthly counts for a date range (for chart)
     *
     * @param string $startDate Y-m-d H:i:s
     * @param string $endDate   Y-m-d H:i:s
     * @return array{incoming: int, outgoing: int, internal: int}
     */
    public function getMonthlyCounts($startDate, $endDate) {
        $inc = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE type = 'incoming' AND status <> 'cancelled' AND created_at BETWEEN %s AND %s",
            $startDate,
            $endDate
        ));
        $out = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE type = 'outgoing' AND status <> 'cancelled' AND created_at BETWEEN %s AND %s",
            $startDate,
            $endDate
        ));
        $int = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE type = 'internal' AND status <> 'cancelled' AND created_at BETWEEN %s AND %s",
            $startDate,
            $endDate
        ));
        return ['incoming' => $inc, 'outgoing' => $out, 'internal' => $int];
    }

    /**
     * Get recent correspondence rows for dashboard (raw objects)
     *
     * @param int $limit
     * @return array<\stdClass>
     */
    public function getRecent($limit = 10) {
        $sql = "SELECT * FROM {$this->wpdb->prefix}persian_oa_correspondence WHERE status <> 'cancelled' ORDER BY created_at DESC LIMIT %d";
        return $this->wpdb->get_results($this->wpdb->prepare($sql, $limit), OBJECT);
    }

    /**
     * WHERE clause for register lists (incoming / outgoing).
     *
     * @param array<string, string> $filters status, priority, search.
     */
    private function buildTypeWhere( string $type, array $filters ): string {
        $where = $this->wpdb->prepare( 'WHERE type = %s', $type );
        if ( ! empty( $filters['secretariat_id'] ) ) {
            $where .= $this->wpdb->prepare( ' AND secretariat_id = %d', (int) $filters['secretariat_id'] );
        }
        if ( array_key_exists( 'secretariat_ids', $filters ) && is_array( $filters['secretariat_ids'] ) ) {
            $secIds = array_values( array_filter( array_map( 'intval', $filters['secretariat_ids'] ) ) );
            $uid    = isset( $filters['exclude_confidential_for'] ) ? (int) $filters['exclude_confidential_for'] : 0;
            if ( ! empty( $secIds ) ) {
                $placeholders = implode( ',', array_fill( 0, count( $secIds ), '%d' ) );
                if ( $uid > 0 ) {
                    $where .= $this->wpdb->prepare(
                        " AND (secretariat_id IN ({$placeholders}) OR created_by = %d OR primary_recipient = %d
                            OR id IN (SELECT correspondence_id FROM {$this->wpdb->prefix}persian_oa_cc_recipients WHERE user_id = %d)
                            OR id IN (SELECT correspondence_id FROM {$this->wpdb->prefix}persian_oa_referrals WHERE to_user = %d OR from_user = %d))",
                        array_merge( $secIds, [ $uid, $uid, $uid, $uid, $uid ] )
                    );
                } else {
                    $where .= $this->wpdb->prepare( " AND secretariat_id IN ({$placeholders})", $secIds );
                }
            } elseif ( $uid > 0 ) {
                $where .= $this->wpdb->prepare(
                    " AND (created_by = %d OR primary_recipient = %d
                        OR id IN (SELECT correspondence_id FROM {$this->wpdb->prefix}persian_oa_cc_recipients WHERE user_id = %d)
                        OR id IN (SELECT correspondence_id FROM {$this->wpdb->prefix}persian_oa_referrals WHERE to_user = %d OR from_user = %d))",
                    $uid, $uid, $uid, $uid, $uid
                );
            } else {
                $where .= ' AND 1 = 0';
            }
        }
        if ( ! empty( $filters['status'] ) ) {
            $where .= $this->wpdb->prepare( ' AND status = %s', $filters['status'] );
        }
        if ( ! empty( $filters['priority'] ) ) {
            if ( in_array( $filters['priority'], [ 'medium', 'normal' ], true ) ) {
                $where .= " AND priority IN ('medium','normal')";
            } else {
                $where .= $this->wpdb->prepare( ' AND priority = %s', $filters['priority'] );
            }
        }
        if ( ! empty( $filters['category'] ) ) {
            $where .= $this->wpdb->prepare( ' AND category = %s', $filters['category'] );
        }
        if ( ! empty( $filters['date_from'] ) ) {
            $where .= $this->wpdb->prepare( ' AND letter_date >= %s', $filters['date_from'] );
        }
        if ( ! empty( $filters['date_to'] ) ) {
            $where .= $this->wpdb->prepare( ' AND letter_date <= %s', $filters['date_to'] );
        }
        if ( ! empty( $filters['search'] ) ) {
            $like   = '%' . $this->wpdb->esc_like( $filters['search'] ) . '%';
            $where .= $this->wpdb->prepare(
                ' AND (subject LIKE %s OR number LIKE %s OR sender LIKE %s OR recipient LIKE %s OR reference_number LIKE %s OR tags LIKE %s OR keywords LIKE %s OR description LIKE %s OR content LIKE %s)',
                $like, $like, $like, $like, $like, $like, $like, $like, $like
            );
        }
        if ( ! empty( $filters['exclude_confidential_for'] ) ) {
            $uid    = (int) $filters['exclude_confidential_for'];
            $where .= $this->wpdb->prepare(
                " AND ( status <> 'draft' OR created_by = %d )
                  AND ( confidentiality NOT IN ('confidential','highly_confidential') OR confidentiality IS NULL OR created_by = %d OR primary_recipient = %d
                    OR id IN (SELECT correspondence_id FROM {$this->wpdb->prefix}persian_oa_cc_recipients WHERE user_id = %d)
                    OR id IN (SELECT correspondence_id FROM {$this->wpdb->prefix}persian_oa_referrals WHERE to_user = %d OR from_user = %d) )",
                $uid, $uid, $uid, $uid, $uid, $uid
            );
        }
        return $where;
    }

    /**
     * @param array<string, string> $filters See buildTypeWhere().
     * @return array<int, object> Raw rows.
     */
    public function paginateByType( string $type, array $filters, int $limit, int $offset ): array {
        $where = $this->buildTypeWhere( $type, $filters );
        $rows  = $this->wpdb->get_results(
            $this->wpdb->prepare( "SELECT * FROM {$this->table} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d", $limit, $offset )
        );
        return is_array( $rows ) ? $rows : [];
    }

    /**
     * @param array<string, string> $filters See buildTypeWhere().
     */
    public function countByTypeFiltered( string $type, array $filters ): int {
        $where = $this->buildTypeWhere( $type, $filters );
        return (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} {$where}" );
    }

    /**
     * WHERE clause for the internal-letters screen.
     * Inbox never shows drafts; the sent tab shows the user's own letters including drafts.
     */
    private function buildInternalWhere( int $userId, string $tab, string $search ): string {
        $cc    = $this->wpdb->prefix . 'persian_oa_cc_recipients';
        $where = "WHERE type = 'internal'";
        if ( $tab === 'sent' ) {
            $where .= $this->wpdb->prepare( ' AND created_by = %d', $userId );
        } elseif ( $tab === 'drafts' ) {
            $where .= $this->wpdb->prepare( " AND created_by = %d AND status = 'draft'", $userId );
        } else {
            $where .= $this->wpdb->prepare(
                " AND status <> 'draft' AND (primary_recipient = %d OR id IN (SELECT correspondence_id FROM {$cc} WHERE user_id = %d))",
                $userId,
                $userId
            );
        }
        if ( $search !== '' ) {
            $like   = '%' . $this->wpdb->esc_like( $search ) . '%';
            $where .= $this->wpdb->prepare( ' AND (subject LIKE %s OR content LIKE %s OR number LIKE %s)', $like, $like, $like );
        }
        return $where;
    }

    /**
     * @return Correspondence[]
     */
    public function paginateInternal( int $userId, string $tab, string $search, int $limit, int $offset ): array {
        $where = $this->buildInternalWhere( $userId, $tab, $search );
        $rows  = $this->wpdb->get_results(
            $this->wpdb->prepare( "SELECT * FROM {$this->table} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d", $limit, $offset ),
            ARRAY_A
        );
        return array_map( [ Correspondence::class, 'fromArray' ], $rows ?: [] );
    }

    public function countInternal( int $userId, string $tab, string $search ): int {
        return (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} " . $this->buildInternalWhere( $userId, $tab, $search ) );
    }

    /**
     * True when the user is a CC recipient or a referral party of the letter.
     */
    public function isParticipant( int $letterId, int $userId ): bool {
        $cc  = $this->wpdb->prefix . 'persian_oa_cc_recipients';
        $ref = $this->wpdb->prefix . 'persian_oa_referrals';
        return (bool) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT 1 FROM {$cc} WHERE correspondence_id = %d AND user_id = %d
                 UNION SELECT 1 FROM {$ref} WHERE correspondence_id = %d AND (to_user = %d OR from_user = %d) LIMIT 1",
                $letterId, $userId, $letterId, $userId, $userId
            )
        );
    }

    /**
     * @return int[]
     */
    public function getCcRecipientIds( int $letterId ): array {
        $ids = $this->wpdb->get_col(
            $this->wpdb->prepare( "SELECT user_id FROM {$this->wpdb->prefix}persian_oa_cc_recipients WHERE correspondence_id = %d", $letterId )
        );
        return array_map( 'intval', is_array( $ids ) ? $ids : [] );
    }

    /**
     * @return int[]
     */
    public function getReferralRecipientIds( int $letterId ): array {
        $ids = $this->wpdb->get_col(
            $this->wpdb->prepare( "SELECT to_user FROM {$this->wpdb->prefix}persian_oa_referrals WHERE correspondence_id = %d", $letterId )
        );
        return array_map( 'intval', is_array( $ids ) ? $ids : [] );
    }

    /**
     * @return array<int, object> Referral rows with from_name / to_name.
     */
    public function getReferrals( int $letterId ): array {
        $ref   = $this->wpdb->prefix . 'persian_oa_referrals';
        $users = $this->wpdb->users;
        $rows  = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT r.*, uf.display_name AS from_name, ut.display_name AS to_name
                 FROM {$ref} r
                 LEFT JOIN {$users} uf ON uf.ID = r.from_user
                 LEFT JOIN {$users} ut ON ut.ID = r.to_user
                 WHERE r.correspondence_id = %d ORDER BY r.referred_at ASC, r.id ASC",
                $letterId
            )
        );
        return is_array( $rows ) ? $rows : [];
    }

    /**
     * @param array<string, mixed> $data Referral columns.
     */
    public function addReferral( array $data ): int {
        $ok = $this->wpdb->insert( $this->wpdb->prefix . 'persian_oa_referrals', $data );
        return $ok ? (int) $this->wpdb->insert_id : 0;
    }

    /**
     * @return array<int, object>
     */
    public function getAttachments( int $letterId ): array {
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare( "SELECT * FROM {$this->wpdb->prefix}persian_oa_attachments WHERE correspondence_id = %d ORDER BY id ASC", $letterId )
        );
        return is_array( $rows ) ? $rows : [];
    }

    /**
     * @return object|null
     */
    public function findAttachment( int $attachmentId ) {
        return $this->wpdb->get_row(
            $this->wpdb->prepare( "SELECT * FROM {$this->wpdb->prefix}persian_oa_attachments WHERE id = %d", $attachmentId )
        );
    }

    public function deleteAttachment( int $attachmentId ): bool {
        return (bool) $this->wpdb->delete( $this->wpdb->prefix . 'persian_oa_attachments', [ 'id' => $attachmentId ] );
    }

    /**
     * User IDs that should hear about activity on a letter.
     *
     * @return int[]
     */
    public function getStakeholderIds( int $letterId ): array {
        $letter = $this->findById( $letterId );
        if ( ! $letter ) {
            return [];
        }
        $ids = array_merge(
            [ (int) $letter->getCreatedBy(), (int) $letter->getPrimaryRecipient() ],
            $this->getCcRecipientIds( $letterId ),
            $this->getReferralRecipientIds( $letterId )
        );
        return array_values( array_unique( array_filter( $ids ) ) );
    }
}















