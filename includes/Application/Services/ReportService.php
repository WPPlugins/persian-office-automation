<?php
/**
 * Report Service
 * Uses gmdate() and JalaliDate for timezone-safe dates.
 *
 * @package OfficeAutomation
 * @phpcs:disable WordPress.DateTime.RestrictedFunctions.date_date -- Use gmdate()/JalaliDate.
 */

namespace PersianOfficeAutomation\Application\Services;

use PersianOfficeAutomation\Infrastructure\Repository\ReportRepository;
use PersianOfficeAutomation\Common\JalaliDate;

class ReportService {
    
    private $repository;
    
    public function __construct() {
        $this->repository = new ReportRepository();
    }
    
    /**
     * Get dashboard statistics
     * 
     * @return array
     */
    public function getDashboardStats( $from = null, $to = null ) {
        $rawStats = $this->repository->getCorrespondenceStats( $from, $to );
        
        // Initialize summary structure
        $summary = [
            'total_incoming' => 0,
            'total_outgoing' => 0,
            'total_internal' => 0,
            'status_breakdown' => []
        ];
        
        foreach ($rawStats as $row) {
            $type = $row['type'];
            $count = (int)$row['count'];
            $status = $row['status'];
            
            if ($type === 'incoming') $summary['total_incoming'] += $count;
            if ($type === 'outgoing') $summary['total_outgoing'] += $count;
            if ($type === 'internal') $summary['total_internal'] += $count;
            
            if (!isset($summary['status_breakdown'][$status])) {
                $summary['status_breakdown'][$status] = 0;
            }
            $summary['status_breakdown'][$status] += $count;
        }
        
        return $summary;
    }
    
    /**
     * Get chart data for correspondence
     * 
     * @return array
     */
    public function getChartData( $from = null, $to = null ) {
        // Priority Data – Persian labels, fixed order for consistent chart colors
        $priorityStats = $this->repository->getCorrespondenceByPriority( $from, $to );
        $priorityMap = [
            'low'       => 'کم',
            'medium'    => 'متوسط',
            'high'      => 'زیاد',
            'urgent'    => 'فوری',
            'normal'    => 'عادی',
            'immediate' => 'فوری',
            'instant'   => 'آنی'
        ];
        $order = [ 'low', 'medium', 'high', 'urgent', 'normal', 'immediate', 'instant' ];
        $byKey = [];
        foreach ($priorityStats as $stat) {
            $key = $stat['priority'];
            $byKey[$key] = (int) $stat['count'];
        }
        $priorityLabels = [];
        $priorityData = [];
        foreach ($order as $key) {
            if ( isset( $byKey[$key] ) && $byKey[$key] > 0 ) {
                $priorityLabels[] = isset( $priorityMap[$key] ) ? $priorityMap[$key] : $key;
                $priorityData[] = $byKey[$key];
            }
        }
        // Any priority not in $order (e.g. from older data) append at end
        foreach ( $byKey as $key => $count ) {
            if ( in_array( $key, $order, true ) ) {
                continue;
            }
            $priorityLabels[] = isset( $priorityMap[$key] ) ? $priorityMap[$key] : $key;
            $priorityData[] = $count;
        }
        
        // Monthly Trends (honors optional $from / $to date range, anchored to first of month to avoid 31st-day drift)
        $monthlyStats = $this->repository->getMonthlyStats( $from, $to );
        $months = [];
        $datasets = [
            'incoming' => [],
            'outgoing' => [],
            'internal' => []
        ];

        $has_range = is_string( $from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from )
            || is_string( $to ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to );

        try {
            $todayFirst = new \DateTimeImmutable( current_time( 'Y-m-01' ) );
            if ( $has_range ) {
                $endMonth   = ( is_string( $to ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) )
                    ? new \DateTimeImmutable( substr( $to, 0, 7 ) . '-01' )
                    : $todayFirst;
                $startMonth = ( is_string( $from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) )
                    ? new \DateTimeImmutable( substr( $from, 0, 7 ) . '-01' )
                    : $endMonth->modify( '-5 months' );
                if ( $startMonth > $endMonth ) {
                    $tmp        = $startMonth;
                    $startMonth = $endMonth;
                    $endMonth   = $tmp;
                }
            } else {
                $endMonth   = $todayFirst;
                $startMonth = $endMonth->modify( '-5 months' );
            }

            $cursor = $startMonth;
            $guard  = 0;
            while ( $cursor <= $endMonth && $guard++ < 36 ) {
                $key   = $cursor->format( 'Y-m' );
                $label = JalaliDate::jdate( 'F Y', strtotime( $key . '-15' ) );
                $months[ $key ]               = $label;
                $datasets['incoming'][ $key ] = 0;
                $datasets['outgoing'][ $key ] = 0;
                $datasets['internal'][ $key ] = 0;
                $cursor                       = $cursor->modify( '+1 month' );
            }
        } catch ( \Exception $e ) {
            // Fallback below if date parsing fails
        }

        foreach ( $monthlyStats as $stat ) {
            $month = (string) ( $stat['month'] ?? '' );
            $type  = (string) ( $stat['type'] ?? '' );
            if ( $month !== '' && isset( $datasets[ $type ][ $month ] ) ) {
                $datasets[ $type ][ $month ] = (int) $stat['count'];
            }
        }
        
        return [
            'priority' => [
                'labels' => $priorityLabels,
                'data' => $priorityData
            ],
            'trends' => [
                'labels' => array_values($months),
                'incoming' => array_values($datasets['incoming']),
                'outgoing' => array_values($datasets['outgoing']),
                'internal' => array_values($datasets['internal'])
            ]
        ];
    }
    
    /**
     * Get task summary
     * 
     * @return array
     */
    public function getTaskSummary( $from = null, $to = null ) {
        $stats = $this->repository->getTaskStats( $from, $to );
        $summary = [
            'todo' => 0,
            'in_progress' => 0,
            'review' => 0,
            'done' => 0,
            'total' => 0
        ];
        
        foreach ($stats as $stat) {
            $count = (int)$stat['count'];
            $status = $stat['status'] ?? '';
            $summary['total'] += $count;

            if ($status === 'todo') $summary['todo'] += $count;
            if ($status === 'in_progress') $summary['in_progress'] += $count;
            if ($status === 'review') $summary['review'] += $count;
            if ($status === 'done' || $status === 'completed') $summary['done'] += $count;
        }
        
        return $summary;
    }
    
    /**
     * Get upcoming meetings
     *
     * @param int $limit Max number of meetings to return
     * @return array
     */
    public function getUpcomingMeetings($limit = 5) {
        $meetings = $this->repository->getUpcomingMeetings($limit);
        
        foreach ($meetings as &$meeting) {
            // Add formatted Jalali date
            $ts = strtotime((string) ($meeting['meeting_date'] ?? ''));
            $meeting['formatted_date'] = $ts !== false ? JalaliDate::jdate('l j F Y - H:i', $ts) : '-';
        }
        unset($meeting);
        
        return $meetings;
    }
}


