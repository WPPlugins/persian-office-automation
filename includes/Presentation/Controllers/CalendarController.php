<?php
/**
 * Calendar Controller
 * 
 * @package OfficeAutomation
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use PersianOfficeAutomation\Application\Services\LetterAccessService;
use PersianOfficeAutomation\Infrastructure\Repository\MeetingRepository;
use PersianOfficeAutomation\Infrastructure\Repository\TaskRepository;
use PersianOfficeAutomation\Infrastructure\Repository\CorrespondenceRepository;
use PersianOfficeAutomation\Infrastructure\Repository\DailyNoteRepository;
use PersianOfficeAutomation\Common\JalaliDate;

class CalendarController {
    
    private $meetingRepo;
    private $taskRepo;
    private $letterRepo;
    private $dailyNoteRepo;
    
    public function __construct() {
        $this->meetingRepo = new MeetingRepository();
        $this->taskRepo = new TaskRepository();
        $this->letterRepo = new CorrespondenceRepository();
        $this->dailyNoteRepo = new DailyNoteRepository();
    }
    
    /**
     * Render Calendar View
     */
    public function render() {
        if ( ! current_user_can( 'persian_oa_access' ) ) {
            wp_die( 'شما مجوز دسترسی به این بخش را ندارید.', '', [ 'response' => 403 ] );
        }
        $current_user_id = get_current_user_id();
        
        // Date Params
        $nowJalali = JalaliDate::now('Y/m/d');
        // Convert to English numbers for calculation
        $nowJalali = JalaliDate::toEnglishNumbers($nowJalali);
        list($currentYear, $currentMonth, $currentDay) = explode('/', $nowJalali);
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET used for calendar navigation; sanitized and bounded.
        $year  = isset( $_GET['y'] ) ? absint( wp_unslash( $_GET['y'] ) ) : (int) $currentYear;
        $month = isset( $_GET['m'] ) ? absint( wp_unslash( $_GET['m'] ) ) : (int) $currentMonth;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        // Validation
        if ($month < 1) $month = 1;
        if ($month > 12) $month = 12;
        if ($year < 1300) $year = 1300;
        if ($year > 1500) $year = 1500;
        
        // Grid calculations
        $daysInMonth = JalaliDate::getDaysInJalaliMonth($year, $month);
        $firstDayOfWeek = JalaliDate::getFirstDayOfWeek($year, $month);
        
        // Date Range for Queries (Gregorian)
        $startDateJalali = sprintf('%d/%02d/01', $year, $month);
        $endDateJalali = sprintf('%d/%02d/%02d', $year, $month, $daysInMonth);
        
        $startDateGregorian = JalaliDate::jalaliToGregorianString($startDateJalali);
        $endDateGregorian = JalaliDate::jalaliToGregorianString($endDateJalali);
        
        // Append time for DB queries covering full days
        $dbStart = $startDateGregorian . ' 00:00:00';
        $dbEnd = $endDateGregorian . ' 23:59:59';
        
        // Fetch events (respecting module access capabilities)
        $meetings   = current_user_can( 'persian_oa_access_meetings' ) ? $this->meetingRepo->findBetween( $current_user_id, $dbStart, $dbEnd ) : [];
        $tasks      = current_user_can( 'persian_oa_access_tasks' ) ? $this->taskRepo->findBetween( $current_user_id, $dbStart, $dbEnd ) : [];
        $letters    = $this->letterRepo->findDeadlinesBetween( $dbStart, $dbEnd );
        $dailyNotes = $this->dailyNoteRepo->findBetween( $current_user_id, $startDateGregorian, $endDateGregorian );
        
        // Merge events
        $events = [];
        
        foreach ($meetings as $meeting) {
            $parts = $this->jalaliDateParts($meeting->getMeetingDate());
            if ( ! $parts ) {
                continue;
            }
            list( $jy, $jm, $jd ) = $parts;
            // Only add if in current view month (should be guaranteed by query but safe to check)
            if ((int)$jm == $month && (int)$jy == $year) {
                $dayIndex = (int)$jd;
                $meetingColor = $meeting->getColor();
                if (empty($meetingColor) || !preg_match('/^#[0-9a-fA-F]{6}$/', $meetingColor)) {
                    $meetingColor = '#3b82f6';
                }
                $events[$dayIndex][] = [
                    'id' => $meeting->getId(),
                    'title' => 'جلسه: ' . $meeting->getTitle(),
                    'time' => JalaliDate::format($meeting->getMeetingDate(), 'H:i'),
                    'type' => 'meeting',
                    'color' => $meetingColor,
                    'url' => admin_url('admin.php?page=persian-oa-meetings&action=view&id=' . $meeting->getId())
                ];
            }
        }
        
        foreach ($tasks as $task) {
            if ($task->getDeadline()) {
                $parts = $this->jalaliDateParts($task->getDeadline());
                if ( ! $parts ) {
                    continue;
                }
                list( $jy, $jm, $jd ) = $parts;
                if ((int)$jm == $month && (int)$jy == $year) {
                    $dayIndex = (int)$jd;
                    $events[$dayIndex][] = [
                        'id' => $task->getId(),
                        'title' => 'وظیفه: ' . $task->getTitle(),
                        'time' => JalaliDate::format($task->getDeadline(), 'H:i'),
                        'type' => 'task',
                        'color' => '#10b981', // Green
                        'url' => admin_url('admin.php?page=persian-oa-tasks&action=view&id=' . $task->getId())
                    ];
                }
            }
        }

        foreach ($letters as $letter) {
            if ( ! LetterAccessService::canView( $letter, $current_user_id ) ) {
                continue;
            }
            if ($letter->getDeadline()) {
                $parts = $this->jalaliDateParts($letter->getDeadline());
                if ( ! $parts ) {
                    continue;
                }
                list( $jy, $jm, $jd ) = $parts;
                if ((int)$jm == $month && (int)$jy == $year) {
                    $dayIndex = (int)$jd;
                    $letterType = $letter->getType();
                    if ( $letterType === 'outgoing' ) {
                        $letterUrl = admin_url( 'admin.php?page=persian-oa-outgoing&action=view&id=' . $letter->getId() );
                    } elseif ( $letterType === 'internal' ) {
                        $letterUrl = admin_url( 'admin.php?page=persian-oa-internal&action=view&id=' . $letter->getId() );
                    } else {
                        $letterUrl = admin_url( 'admin.php?page=persian-oa-incoming-letters&action=view&id=' . $letter->getId() );
                    }
                    $letterTimeRaw = JalaliDate::toEnglishNumbers( JalaliDate::format( $letter->getDeadline(), 'H:i' ) );
                    $letterTime    = ( $letterTimeRaw && $letterTimeRaw !== '-' && $letterTimeRaw !== '00:00' ) ? $letterTimeRaw : '23:59';
                    $events[$dayIndex][] = [
                        'id' => $letter->getId(),
                        'title' => 'مهلت نامه: ' . $letter->getSubject(),
                        'time' => $letterTime,
                        'type' => 'letter',
                        'color' => '#ef4444', // Red
                        'url' => $letterUrl,
                    ];
                }
            }
        }

        foreach ($dailyNotes as $dailyNote) {
            $parts = $this->jalaliDateParts( $dailyNote->getNoteDate() );
            if ( ! $parts ) {
                continue;
            }
            list( $jy, $jm, $jd ) = $parts;
            if ( (int) $jm === $month && (int) $jy === $year ) {
                $dayIndex = (int) $jd;
                $noteTitle = $dailyNote->getTitle() ? $dailyNote->getTitle() : wp_trim_words( wp_strip_all_tags( $dailyNote->getContent() ), 6, '...' );
                $events[ $dayIndex ][] = [
                    'id'    => $dailyNote->getId(),
                    'title' => 'یادداشت: ' . $noteTitle,
                    'time'  => JalaliDate::format( $dailyNote->getUpdatedAt(), 'H:i' ),
                    'type'  => 'daily_note',
                    'color' => '#8b5cf6',
                    'url'   => admin_url( 'admin.php?page=persian-oa-daily-notes&y=' . $year . '&m=' . $month . '&d=' . $dayIndex ),
                ];
            }
        }
        
        // Sort each day's events chronologically by time
        foreach ( $events as $dayKey => $dayList ) {
            usort(
                $dayList,
                static function ( $a, $b ) {
                    $ta = JalaliDate::toEnglishNumbers( (string) ( $a['time'] ?? '00:00' ) );
                    $tb = JalaliDate::toEnglishNumbers( (string) ( $b['time'] ?? '00:00' ) );
                    return strcmp( $ta, $tb );
                }
            );
            $events[ $dayKey ] = $dayList;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view mode & notice key; whitelisted.
        $view_mode_raw = isset( $_GET['view'] ) ? sanitize_text_field( wp_unslash( $_GET['view'] ) ) : '';
        $message_key   = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $calendar_view_mode = ( $view_mode_raw === 'agenda' ) ? 'agenda' : 'month';

        $calendarMessages = [
            'created' => '✅ رویداد با موفقیت ثبت شد.',
        ];
        $calendarMessage = $calendarMessages[ $message_key ] ?? '';

        // Navigation Links (preserving current view mode)
        $nextMonth = $month + 1;
        $nextYear  = $year;
        if ( $nextMonth > 12 ) {
            $nextMonth = 1;
            $nextYear++;
        }

        $prevMonth = $month - 1;
        $prevYear  = $year;
        if ( $prevMonth < 1 ) {
            $prevMonth = 12;
            $prevYear--;
        }

        $calendarBaseUrl = admin_url( 'admin.php?page=persian-oa-calendar' );
        $viewArgs        = $calendar_view_mode === 'agenda' ? [ 'view' => 'agenda' ] : [];

        $nextLink      = add_query_arg( array_merge( [ 'y' => $nextYear, 'm' => $nextMonth ], $viewArgs ), $calendarBaseUrl );
        $prevLink      = add_query_arg( array_merge( [ 'y' => $prevYear, 'm' => $prevMonth ], $viewArgs ), $calendarBaseUrl );
        $todayLink     = $viewArgs ? add_query_arg( $viewArgs, $calendarBaseUrl ) : $calendarBaseUrl;
        $monthViewLink = add_query_arg( [ 'y' => $year, 'm' => $month, 'view' => 'month' ], $calendarBaseUrl );
        $agendaViewLink = add_query_arg( [ 'y' => $year, 'm' => $month, 'view' => 'agenda' ], $calendarBaseUrl );

        require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/calendar.php';
    }

    /**
     * Parse a stored date into Jalali [year, month, day] or null.
     *
     * @param mixed $date
     * @return array{0:int,1:int,2:int}|null
     */
    private function jalaliDateParts( $date ) {
        $jDate = JalaliDate::toEnglishNumbers( JalaliDate::toJalali( $date, 'Y/m/d' ) );
        $parts = explode( '/', $jDate );
        if ( count( $parts ) !== 3 ) {
            return null;
        }
        return [ (int) $parts[0], (int) $parts[1], (int) $parts[2] ];
    }
}
