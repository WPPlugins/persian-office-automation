<?php
/**
 * Calendar View
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 * @package OfficeAutomation
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;

// $calendar_view_mode set by CalendarController::render().
if ( ! isset( $calendar_view_mode ) || ! in_array( $calendar_view_mode, [ 'month', 'agenda' ], true ) ) {
	$calendar_view_mode = 'month';
}

$monthNames = [
    1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد',
    4 => 'تیر', 5 => 'مرداد', 6 => 'شهریور',
    7 => 'مهر', 8 => 'آبان', 9 => 'آذر',
    10 => 'دی', 11 => 'بهمن', 12 => 'اسفند'
];

$persian_oa_calendar_meeting_new_base = add_query_arg(
	[
		'page'        => 'persian-oa-meetings',
		'action'      => 'new',
		'redirect_to' => 'calendar',
		'_wpnonce'    => wp_create_nonce( 'persian_oa_create_meeting_get' ),
	],
	admin_url( 'admin.php' )
);
$persian_oa_calendar_task_new_base = add_query_arg(
	[
		'page'        => 'persian-oa-tasks',
		'action'      => 'new',
		'redirect_to' => 'calendar',
		'_wpnonce'    => wp_create_nonce( 'persian_oa_create_task_get' ),
	],
	admin_url( 'admin.php' )
);
$persian_oa_calendar_daily_note_base = add_query_arg(
	[
		'page' => 'persian-oa-daily-notes',
	],
	admin_url( 'admin.php' )
);

?>

<div class="persian-oa-wrap persian-oa-calendar-page">
<style>
.persian-oa-calendar-page.persian-oa-wrap {
    overflow-x: visible;
}
.persian-oa-calendar-page .persian-oa-header-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}
.persian-oa-calendar-page .persian-oa-calendar-toolbar {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}
.persian-oa-calendar-page .persian-oa-cal-nav,
.persian-oa-calendar-page .persian-oa-calendar-month-label {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 8px 14px;
    border: 1px solid #d1d5db;
    border-radius: 10px;
    background: #fff;
    color: #111827;
    text-decoration: none !important;
    font-weight: 600;
    font-size: 13px;
    line-height: 1.4;
    width: auto;
    min-width: 0;
    height: auto;
    box-shadow: none;
}
.persian-oa-calendar-page .persian-oa-cal-nav:hover {
    border-color: #10b981;
    color: #047857;
    background: #ecfdf5;
}
.persian-oa-calendar-page .persian-oa-cal-nav.is-active {
    background: #10b981;
    border-color: #10b981;
    color: #fff;
}
.persian-oa-calendar-page .persian-oa-calendar-month-label {
    min-width: 150px;
    font-weight: 700;
}
.persian-oa-calendar-page .persian-oa-header-actions *::before,
.persian-oa-calendar-page .persian-oa-header-actions *::after {
    content: none !important;
    display: none !important;
}
.persian-oa-calendar-page .persian-oa-calendar-board {
    padding: 0;
    overflow: hidden;
}
.persian-oa-calendar-page .persian-oa-calendar-board.persian-oa-card,
.persian-oa-calendar-page .persian-oa-calendar-board.persian-oa-card:hover {
    transform: none;
}
.persian-oa-calendar-page .persian-oa-calendar-board.persian-oa-card::before,
.persian-oa-calendar-page .persian-oa-calendar-board.persian-oa-card:hover::before {
    opacity: 0;
}
.persian-oa-calendar-page .persian-oa-calendar-grid-header,
.persian-oa-calendar-page .persian-oa-calendar-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
}
.persian-oa-calendar-page .persian-oa-calendar-grid-header {
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
}
.persian-oa-calendar-page .persian-oa-calendar-grid-header div {
    padding: 12px 6px;
    text-align: center;
    font-weight: 700;
    color: #64748b;
    font-size: 13px;
    border-left: 1px solid #e2e8f0;
}
.persian-oa-calendar-page .persian-oa-calendar-grid-header div:first-child {
    border-left: none;
}
.persian-oa-calendar-page .persian-oa-calendar-grid-header .friday {
    color: #ef4444;
    background: #fef2f2;
}
.persian-oa-calendar-page .persian-oa-calendar-grid {
    background: #fff;
}
.persian-oa-calendar-page .persian-oa-calendar-cell {
    min-height: 120px;
    padding: 8px;
    position: relative;
    cursor: pointer;
    transition: background 0.2s;
    border-left: 1px solid #e2e8f0;
    border-bottom: 1px solid #e2e8f0;
    overflow: hidden;
}
.persian-oa-calendar-page .persian-oa-calendar-cell:nth-child(7n+1) {
    border-left: none;
}
.persian-oa-calendar-page .persian-oa-calendar-cell.empty {
    background: #fafafa;
    cursor: default;
    min-height: 120px;
}
.persian-oa-calendar-page .persian-oa-calendar-cell:not(.empty):hover {
    background: #f8fafc;
}
.persian-oa-calendar-page .persian-oa-calendar-cell:not(.empty):hover .persian-oa-cell-add-overlay {
    opacity: 1;
}
.persian-oa-calendar-page .persian-oa-calendar-cell.friday {
    background: #fef2f2;
}
.persian-oa-calendar-page .persian-oa-calendar-cell.today {
    background: #eff6ff;
    box-shadow: inset 0 0 0 2px #3b82f6;
}
.persian-oa-calendar-page .persian-oa-cell-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 4px;
    margin-bottom: 8px;
}
.persian-oa-calendar-page .persian-oa-day-number {
    font-weight: 700;
    font-size: 16px;
    color: #334155;
    line-height: 1.2;
}
.persian-oa-calendar-page .friday .persian-oa-day-number {
    color: #ef4444;
}
.persian-oa-calendar-page .persian-oa-today-badge {
    font-size: 10px;
    background: #3b82f6;
    color: #fff;
    padding: 2px 6px;
    border-radius: 4px;
    white-space: nowrap;
}
.persian-oa-calendar-page .persian-oa-cell-events {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}
.persian-oa-calendar-page .persian-oa-event-item {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 4px 6px;
    border-radius: 4px;
    font-size: 11px;
    text-decoration: none;
    overflow: hidden;
    white-space: nowrap;
    min-width: 0;
}
.persian-oa-calendar-page .persian-oa-event-item:hover {
    filter: brightness(0.95);
}
.persian-oa-calendar-page .persian-oa-event-item .time {
    opacity: 0.8;
    font-size: 10px;
    flex-shrink: 0;
}
.persian-oa-calendar-page .persian-oa-event-item .title {
    font-weight: 500;
    overflow: hidden;
    text-overflow: ellipsis;
    min-width: 0;
}
.persian-oa-calendar-page .persian-oa-cell-add-overlay {
    position: absolute;
    bottom: 8px;
    left: 8px;
    width: 24px;
    height: 24px;
    background: #3b82f6;
    color: #fff;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.2s;
    pointer-events: none;
}
.persian-oa-calendar-page .persian-oa-cell-add-overlay .dashicons {
    font-size: 16px;
    width: 16px;
    height: 16px;
}
.persian-oa-calendar-page .persian-oa-agenda-row {
    padding: 16px;
    border-bottom: 1px solid #eee;
    display: flex;
    align-items: center;
    gap: 16px;
}
.persian-oa-calendar-page .persian-oa-agenda-empty {
    padding: 40px;
    text-align: center;
    color: #94a3b8;
}
.persian-oa-calendar-page .persian-oa-header {
    overflow: visible;
}
.persian-oa-event-modal.persian-oa-modal {
    position: fixed;
    inset: 0;
    width: 100%;
    height: 100%;
    background: rgba(15, 23, 42, 0.45);
    z-index: 100000;
    align-items: center;
    justify-content: center;
}
.persian-oa-event-modal .persian-oa-modal-content {
    background: #fff;
    border-radius: 12px;
    width: 90%;
    max-width: 400px;
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.12);
    overflow: hidden;
}
.persian-oa-event-modal .persian-oa-modal-header {
    padding: 16px 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.persian-oa-event-modal .persian-oa-modal-header h3 {
    margin: 0;
    font-size: 16px;
}
.persian-oa-event-modal .persian-oa-modal-body {
    padding: 24px;
}
.persian-oa-event-modal .persian-oa-modal-close {
    cursor: pointer;
    font-size: 24px;
    color: #94a3b8;
    line-height: 1;
}
.persian-oa-event-modal .persian-oa-modal-actions {
    display: grid;
    gap: 10px;
    margin-top: 20px;
}
.persian-oa-event-modal .button-large {
    text-align: center;
    justify-content: center;
}
@media (max-width: 1100px) {
    .persian-oa-calendar-page .persian-oa-calendar-cell {
        min-height: 96px;
        padding: 6px;
    }
    .persian-oa-calendar-page .persian-oa-event-item .time {
        display: none;
    }
}
@media (max-width: 782px) {
    .persian-oa-calendar-page .persian-oa-header-content {
        flex-direction: column;
        align-items: flex-start;
    }
    .persian-oa-calendar-page .persian-oa-calendar-grid-header div {
        padding: 8px 2px;
        font-size: 11px;
    }
    .persian-oa-calendar-page .persian-oa-day-number {
        font-size: 13px;
    }
    .persian-oa-calendar-page .persian-oa-today-badge {
        display: none;
    }
}
</style>

    <?php if ( ! empty( $calendarMessage ) ) : ?>
        <div class="persian-oa-alert persian-oa-alert-success" style="margin-bottom: 20px;">
            <?php echo esc_html( $calendarMessage ); ?>
        </div>
    <?php endif; ?>

    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '📅' ) ); ?></span>
                    تقویم کاری
                </h1>
                <p class="persian-oa-subtitle">
                    مدیریت زمان و برنامه‌ریزی
                </p>
            </div>
            <div class="persian-oa-header-actions">
                <div class="persian-oa-calendar-toolbar">
                    <a href="<?php echo esc_url( $monthViewLink ); ?>" class="persian-oa-cal-nav <?php echo esc_attr( $calendar_view_mode === 'month' ? 'is-active' : '' ); ?>">ماهانه</a>
                    <a href="<?php echo esc_url( $agendaViewLink ); ?>" class="persian-oa-cal-nav <?php echo esc_attr( $calendar_view_mode === 'agenda' ? 'is-active' : '' ); ?>">لیست رویدادها</a>
                    <a href="<?php echo esc_url( $todayLink ); ?>" class="persian-oa-cal-nav">امروز</a>
                </div>
                <div class="persian-oa-calendar-toolbar">
                    <a href="<?php echo esc_url( $prevLink ); ?>" class="persian-oa-cal-nav">ماه قبل</a>
                    <span class="persian-oa-calendar-month-label">
                        <?php echo esc_html( $monthNames[ $month ] . ' ' . JalaliDate::convertNumbers( (string) $year ) ); ?>
                    </span>
                    <a href="<?php echo esc_url( $nextLink ); ?>" class="persian-oa-cal-nav">ماه بعد</a>
                </div>
            </div>
        </div>
    </div>

    <?php if ( $calendar_view_mode === 'month' ) : ?>
        <div class="persian-oa-card persian-oa-card-static persian-oa-calendar-board">
            <div class="persian-oa-calendar-grid-header">
                <div>شنبه</div>
                <div>یکشنبه</div>
                <div>دوشنبه</div>
                <div>سه‌شنبه</div>
                <div>چهارشنبه</div>
                <div>پنج‌شنبه</div>
                <div class="friday">جمعه</div>
            </div>

            <div class="persian-oa-calendar-grid">
                <?php
                for ( $i = 0; $i < $firstDayOfWeek; $i++ ) {
                    echo '<div class="persian-oa-calendar-cell empty" aria-hidden="true"></div>';
                }

                for ( $d = 1; $d <= $daysInMonth; $d++ ) :
                    $dayEvents  = isset( $events[ $d ] ) ? $events[ $d ] : [];
                    $isToday    = ( (int) $year === (int) $currentYear && (int) $month === (int) $currentMonth && (int) $d === (int) $currentDay );
                    $dateString = sprintf( '%04d/%02d/%02d', $year, $month, $d );
                    $isFriday   = ( ( $firstDayOfWeek + $d - 1 ) % 7 ) === 6;
                    $cellClass  = 'persian-oa-calendar-cell';
                    if ( $isToday ) {
                        $cellClass .= ' today';
                    }
                    if ( $isFriday ) {
                        $cellClass .= ' friday';
                    }
                    ?>
                    <div class="<?php echo esc_attr( $cellClass ); ?>"
                         role="button"
                         tabindex="0"
                         data-date="<?php echo esc_attr( $dateString ); ?>"
                         onclick="persianOaOpenEventModal('<?php echo esc_attr( $dateString ); ?>')">
                        <div class="persian-oa-cell-header">
                            <span class="persian-oa-day-number"><?php echo esc_html( JalaliDate::convertNumbers( (string) $d ) ); ?></span>
                            <?php if ( $isToday ) : ?>
                                <span class="persian-oa-today-badge">امروز</span>
                            <?php endif; ?>
                        </div>
                        <div class="persian-oa-cell-events">
                            <?php foreach ( $dayEvents as $event ) : ?>
                                <a href="<?php echo esc_url( $event['url'] ); ?>" class="persian-oa-event-item"
                                   style="background-color: <?php echo esc_attr( $event['color'] ); ?>20; color: <?php echo esc_attr( $event['color'] ); ?>; border-right: 2px solid <?php echo esc_attr( $event['color'] ); ?>;"
                                   onclick="event.stopPropagation();">
                                    <span class="time"><?php echo esc_html( JalaliDate::convertNumbers( $event['time'] ) ); ?></span>
                                    <span class="title"><?php echo esc_html( $event['title'] ); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <div class="persian-oa-cell-add-overlay">
                            <span class="dashicons dashicons-plus"></span>
                        </div>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
    <?php else : ?>
        <div class="persian-oa-card persian-oa-card-static">
            <div class="persian-oa-card-header">
                <h3>لیست رویدادهای <?php echo esc_html( $monthNames[ $month ] ); ?></h3>
            </div>
            <div>
                <?php
                $hasEvents = false;
                for ( $d = 1; $d <= $daysInMonth; $d++ ) {
                    if ( empty( $events[ $d ] ) ) {
                        continue;
                    }
                    $hasEvents = true;
                    foreach ( $events[ $d ] as $event ) {
                        $typeLabels = [
                            'meeting'    => 'جلسه',
                            'task'       => 'وظیفه',
                            'letter'     => 'نامه',
                            'daily_note' => 'یادداشت',
                        ];
                        ?>
                        <div class="persian-oa-agenda-row">
                            <div style="min-width: 100px; text-align: center; border-left: 1px solid #eee; padding-left: 16px;">
                                <div style="font-weight: bold; font-size: 18px; color: #334155;">
                                    <?php echo esc_html( JalaliDate::convertNumbers( (string) $d ) ); ?>
                                </div>
                                <div style="font-size: 12px; color: #64748b;">
                                    <?php echo esc_html( $monthNames[ $month ] ); ?>
                                </div>
                            </div>
                            <div style="flex-grow: 1; min-width: 0;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px; flex-wrap: wrap;">
                                    <span style="font-size: 12px; padding: 2px 6px; border-radius: 4px; background: <?php echo esc_attr( $event['color'] ); ?>20; color: <?php echo esc_attr( $event['color'] ); ?>;">
                                        <?php echo esc_html( $typeLabels[ $event['type'] ] ?? 'رویداد' ); ?>
                                    </span>
                                    <span style="color: #64748b; font-size: 12px;">
                                        ساعت <?php echo esc_html( JalaliDate::convertNumbers( $event['time'] ) ); ?>
                                    </span>
                                </div>
                                <a href="<?php echo esc_url( $event['url'] ); ?>" style="font-weight: bold; color: #1e293b; text-decoration: none; font-size: 15px;">
                                    <?php echo esc_html( $event['title'] ); ?>
                                </a>
                            </div>
                            <div>
                                <a href="<?php echo esc_url( $event['url'] ); ?>" class="button">مشاهده</a>
                            </div>
                        </div>
                        <?php
                    }
                }

                if ( ! $hasEvents ) :
                    ?>
                    <div class="persian-oa-agenda-empty">
                        <span class="dashicons dashicons-calendar-alt" style="font-size: 48px; width: 48px; height: 48px; margin-bottom: 16px;"></span>
                        <p>هیچ رویدادی در این ماه یافت نشد.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<div id="persian-oa-event-modal" class="persian-oa-modal persian-oa-event-modal" style="display: none;" hidden>
        <div class="persian-oa-modal-content" style="max-width: 400px;">
            <div class="persian-oa-modal-header">
                <h3>افزودن رویداد جدید</h3>
                <span class="persian-oa-modal-close" role="button" tabindex="0" onclick="persianOaCloseEventModal()">&times;</span>
            </div>
            <div class="persian-oa-modal-body">
                <p>برای تاریخ: <strong id="modal-date-display">-</strong></p>
                <div class="persian-oa-modal-actions">
                    <?php if ( current_user_can( 'persian_oa_create_meetings' ) ) : ?>
                    <a href="javascript:void(0);" id="btn-create-meeting" class="button button-primary button-large">
                        <span class="dashicons dashicons-groups"></span> ثبت جلسه جدید
                    </a>
                    <?php endif; ?>
                    <?php if ( current_user_can( 'persian_oa_create_tasks' ) ) : ?>
                    <a href="javascript:void(0);" id="btn-create-task" class="button button-secondary button-large">
                        <span class="dashicons dashicons-list-view"></span> ثبت وظیفه جدید
                    </a>
                    <?php endif; ?>
                    <a href="javascript:void(0);" id="btn-create-daily-note" class="button button-secondary button-large">
                        <span class="dashicons dashicons-book-alt"></span> یادداشت روزانه
                    </a>
                </div>
            </div>
        </div>
    </div>

<script>
(function () {
    var meetingBase = <?php echo wp_json_encode( $persian_oa_calendar_meeting_new_base ); ?>;
    var taskBase = <?php echo wp_json_encode( $persian_oa_calendar_task_new_base ); ?>;
    var noteBase = <?php echo wp_json_encode( $persian_oa_calendar_daily_note_base ); ?>;

    function toPersianDigits(str) {
        var digits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        return String(str).replace(/\d/g, function (d) {
            return digits[Number(d)];
        });
    }

    function setModalVisible(visible) {
        var modal = document.getElementById('persian-oa-event-modal');
        if (!modal) {
            return;
        }
        modal.style.display = visible ? 'flex' : 'none';
        if (visible) {
            modal.removeAttribute('hidden');
        } else {
            modal.setAttribute('hidden', 'hidden');
        }
    }

    window.persianOaOpenEventModal = function (date) {
        var modal = document.getElementById('persian-oa-event-modal');
        var display = document.getElementById('modal-date-display');
        if (!modal || !display) {
            return;
        }
        display.textContent = toPersianDigits(date);
        var meetingBtn = document.getElementById('btn-create-meeting');
        var taskBtn = document.getElementById('btn-create-task');
        var noteBtn = document.getElementById('btn-create-daily-note');
        if (meetingBtn) {
            meetingBtn.href = meetingBase + '&date=' + encodeURIComponent(date);
        }
        if (taskBtn) {
            taskBtn.href = taskBase + '&deadline=' + encodeURIComponent(date);
        }
        var parts = String(date).split('/');
        var noteLink = noteBase;
        if (parts.length === 3) {
            noteLink += '&y=' + encodeURIComponent(parts[0]) + '&m=' + encodeURIComponent(parts[1]) + '&d=' + encodeURIComponent(parts[2]);
        }
        if (noteBtn) {
            noteBtn.href = noteLink;
        }
        setModalVisible(true);
    };

    window.persianOaCloseEventModal = function () {
        setModalVisible(false);
    };

    window.openEventModal = window.persianOaOpenEventModal;
    window.closeEventModal = window.persianOaCloseEventModal;

    document.addEventListener('click', function (event) {
        var modal = document.getElementById('persian-oa-event-modal');
        if (modal && event.target === modal) {
            setModalVisible(false);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            var modal = document.getElementById('persian-oa-event-modal');
            if (modal && !modal.hasAttribute('hidden')) {
                setModalVisible(false);
            }
            return;
        }
        if (event.key === 'Enter' || event.key === ' ') {
            var target = event.target;
            if (!target) {
                return;
            }
            if (target.classList && target.classList.contains('persian-oa-calendar-cell') && target.dataset && target.dataset.date) {
                event.preventDefault();
                window.persianOaOpenEventModal(target.dataset.date);
            } else if (target.classList && target.classList.contains('persian-oa-modal-close')) {
                event.preventDefault();
                setModalVisible(false);
            }
        }
    });
})();
</script>
<?php // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
