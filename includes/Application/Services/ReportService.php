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
     * @param string|null $from
     * @param string|null $to
     * @param int|null    $secretariatId
     * @param int[]|null  $secretariatIds
     * @return array
     */
    public function getDashboardStats( $from = null, $to = null, ?int $secretariatId = null, ?array $secretariatIds = null ) {
        $rawStats = $this->repository->getCorrespondenceStats( $from, $to, $secretariatId, $secretariatIds );
        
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
     * @param string|null $from
     * @param string|null $to
     * @param int|null    $secretariatId
     * @param int[]|null  $secretariatIds
     * @return array
     */
    public function getChartData( $from = null, $to = null, ?int $secretariatId = null, ?array $secretariatIds = null ) {
        // Priority Data – Persian labels, merged synonyms, semantic colors per priority
        $priorityStats = $this->repository->getCorrespondenceByPriority( $from, $to, $secretariatId, $secretariatIds );
        $priorityMap = [
            'low'     => 'کم',
            'normal'  => 'عادی',
            'medium'  => 'متوسط',
            'high'    => 'زیاد',
            'urgent'  => 'فوری',
            'instant' => 'آنی',
        ];
        $priorityColorMap = [
            'low'     => '#22c55e',
            'normal'  => '#10b981',
            'medium'  => '#eab308',
            'high'    => '#f97316',
            'urgent'  => '#ef4444',
            'instant' => '#b91c1c',
        ];
        $order = [ 'low', 'normal', 'medium', 'high', 'urgent', 'instant' ];
        $byKey = [];
        foreach ( $priorityStats as $stat ) {
            $key = (string) ( $stat['priority'] ?? '' );
            if ( $key === '' ) {
                $key = 'normal';
            }
            // Merge synonym 'immediate' into 'urgent' so 'فوری' is not duplicated.
            if ( $key === 'immediate' ) {
                $key = 'urgent';
            }
            if ( ! isset( $byKey[ $key ] ) ) {
                $byKey[ $key ] = 0;
            }
            $byKey[ $key ] += (int) $stat['count'];
        }
        $priorityLabels = [];
        $priorityData   = [];
        $priorityColors = [];
        foreach ( $order as $key ) {
            if ( isset( $byKey[ $key ] ) && $byKey[ $key ] > 0 ) {
                $priorityLabels[] = $priorityMap[ $key ] ?? $key;
                $priorityData[]   = $byKey[ $key ];
                $priorityColors[] = $priorityColorMap[ $key ] ?? '#6366f1';
            }
        }
        // Any priority not in $order (e.g. from older data) append at end
        foreach ( $byKey as $key => $count ) {
            if ( $count <= 0 || in_array( $key, $order, true ) ) {
                continue;
            }
            $priorityLabels[] = $priorityMap[ $key ] ?? $key;
            $priorityData[]   = $count;
            $priorityColors[] = '#6366f1';
        }
        
        // Monthly Trends — exact Jalali month boundaries (matches main Dashboard)
        $validFrom = is_string( $from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : null;
        $validTo   = is_string( $to ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : null;
        if ( $validFrom !== null && $validTo !== null && $validFrom > $validTo ) {
            $tmp       = $validFrom;
            $validFrom = $validTo;
            $validTo   = $tmp;
        }

        $jalaliMonthNames = [
            1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد',
            4 => 'تیر', 5 => 'مرداد', 6 => 'شهریور',
            7 => 'مهر', 8 => 'آبان', 9 => 'آذر',
            10 => 'دی', 11 => 'بهمن', 12 => 'اسفند',
        ];

        $todayStr = current_time( 'Y-m-d' );
        list( $todayGY, $todayGM, $todayGD ) = array_map( 'intval', explode( '-', $todayStr ) );
        list( $todayJY, $todayJM )           = JalaliDate::gregorianToJalali( $todayGY, $todayGM, $todayGD );

        $shiftJalaliMonth = static function ( int $jy, int $jm, int $delta ): array {
            $total = ( $jy * 12 + ( $jm - 1 ) ) + $delta;
            $newY  = (int) floor( $total / 12 );
            $newM  = ( $total % 12 ) + 1;
            if ( $newM <= 0 ) {
                $newM += 12;
                $newY -= 1;
            }
            return [ $newY, $newM ];
        };

        $gregorianToJalaliYM = static function ( string $ymd ): array {
            list( $gy, $gm, $gd ) = array_map( 'intval', explode( '-', $ymd ) );
            list( $jy, $jm )      = JalaliDate::gregorianToJalali( $gy, $gm, $gd );
            return [ (int) $jy, (int) $jm ];
        };

        if ( $validFrom !== null && $validTo !== null ) {
            list( $startJY, $startJM ) = $gregorianToJalaliYM( $validFrom );
            list( $endJY, $endJM )     = $gregorianToJalaliYM( $validTo );
        } elseif ( $validFrom !== null ) {
            list( $startJY, $startJM ) = $gregorianToJalaliYM( $validFrom );
            $endJY                     = $todayJY;
            $endJM                     = $todayJM;
            if ( $startJY > $endJY || ( $startJY === $endJY && $startJM > $endJM ) ) {
                $endJY = $startJY;
                $endJM = $startJM;
            }
        } elseif ( $validTo !== null ) {
            list( $endJY, $endJM )     = $gregorianToJalaliYM( $validTo );
            list( $startJY, $startJM ) = $shiftJalaliMonth( $endJY, $endJM, -5 );
        } else {
            $endJY                     = $todayJY;
            $endJM                     = $todayJM;
            list( $startJY, $startJM ) = $shiftJalaliMonth( $endJY, $endJM, -5 );
        }

        $months   = [];
        $datasets = [
            'incoming' => [],
            'outgoing' => [],
            'internal' => [],
        ];

        $curY  = $startJY;
        $curM  = $startJM;
        $guard = 0;
        while ( ( $curY < $endJY || ( $curY === $endJY && $curM <= $endJM ) ) && $guard++ < 36 ) {
            $key                         = sprintf( '%04d-%02d', $curY, $curM );
            $months[ $key ]              = $jalaliMonthNames[ $curM ] . ' ' . JalaliDate::convertNumbers( (string) $curY );
            $datasets['incoming'][ $key ] = 0;
            $datasets['outgoing'][ $key ] = 0;
            $datasets['internal'][ $key ] = 0;
            list( $curY, $curM )          = $shiftJalaliMonth( $curY, $curM, 1 );
        }

        // Compute exact Gregorian bounds for the SQL query
        list( $minGY, $minGM, $minGD ) = JalaliDate::jalaliToGregorian( $startJY, $startJM, 1 );
        $minGregorian                  = sprintf( '%04d-%02d-%02d', $minGY, $minGM, $minGD );
        $endDays                       = JalaliDate::getDaysInJalaliMonth( $endJY, $endJM );
        list( $maxGY, $maxGM, $maxGD ) = JalaliDate::jalaliToGregorian( $endJY, $endJM, $endDays );
        $maxGregorian                  = sprintf( '%04d-%02d-%02d', $maxGY, $maxGM, $maxGD );

        $queryFrom = $validFrom !== null ? $validFrom : $minGregorian;
        $queryTo   = $validTo !== null ? $validTo : $maxGregorian;

        $dailyStats = $this->repository->getDailyStats( $queryFrom, $queryTo, $secretariatId, $secretariatIds );
        foreach ( $dailyStats as $stat ) {
            $day  = (string) ( $stat['created_day'] ?? '' );
            $type = (string) ( $stat['type'] ?? '' );
            if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) || ! isset( $datasets[ $type ] ) ) {
                continue;
            }
            list( $jy, $jm ) = $gregorianToJalaliYM( $day );
            $jKey            = sprintf( '%04d-%02d', $jy, $jm );
            if ( isset( $datasets[ $type ][ $jKey ] ) ) {
                $datasets[ $type ][ $jKey ] += (int) $stat['count'];
            }
        }
        
        return [
            'priority' => [
                'labels' => $priorityLabels,
                'data'   => $priorityData,
                'colors' => $priorityColors,
            ],
            'trends' => [
                'labels'   => array_values( $months ),
                'incoming' => array_values( $datasets['incoming'] ),
                'outgoing' => array_values( $datasets['outgoing'] ),
                'internal' => array_values( $datasets['internal'] ),
            ],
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


