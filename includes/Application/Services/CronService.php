<?php
/**
 * Daily maintenance: notification cleanup and recurrence spawning.
 *
 * @package PersianOfficeAutomation\Application\Services
 * @phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * @phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * @phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 * @phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
 */

namespace PersianOfficeAutomation\Application\Services;

use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\SettingsHelper;
use PersianOfficeAutomation\Domain\Entity\Meeting;
use PersianOfficeAutomation\Domain\Entity\Task;
use PersianOfficeAutomation\Infrastructure\Repository\MeetingRepository;
use PersianOfficeAutomation\Infrastructure\Repository\TaskRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CronService {

	const HOOK = 'persian_oa_daily_maintenance';

	public static function register(): void {
		add_action( self::HOOK, [ self::class, 'run' ] );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	public static function unschedule(): void {
		$timestamp = wp_next_scheduled( self::HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::HOOK );
		}
	}

	public static function run(): void {
		$advanced = SettingsHelper::getAdvanced();
		NotificationService::cleanOldNotifications( (int) $advanced['notification_retention_days'] );
		self::sendDeadlineReminders();
		self::sendSlaReminders();

		if ( SettingsHelper::recurrenceEnabled() ) {
			self::spawnRecurringTasks();
			self::spawnRecurringMeetings();
		}
	}

	private static function spawnRecurringTasks(): void {
		global $wpdb;
		$table   = $wpdb->prefix . 'persian_oa_tasks';
		$now_sql = current_time( 'mysql' );
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE is_recurring = 1 AND recurrence_pattern IN ('daily','weekly','monthly') AND deadline IS NOT NULL AND deadline <= %s LIMIT 50",
				$now_sql
			),
			ARRAY_A
		);
		if ( ! $rows ) {
			return;
		}

		$repo = new TaskRepository();
		foreach ( $rows as $row ) {
			$interval = self::intervalSpec( (string) $row['recurrence_pattern'] );
			if ( ! $interval ) {
				continue;
			}
			try {
				$orig_deadline = new \DateTime( $row['deadline'] );
				$next          = clone $orig_deadline;
				$now           = new \DateTime( $now_sql );
				$steps         = 0;
				while ( $next <= $now && $steps < 1000 ) {
					$next->modify( $interval );
					$steps++;
				}
			} catch ( \Exception $e ) {
				continue;
			}

			$next_sql = $next->format( 'Y-m-d H:i:s' );
			$exists   = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE parent_id = %d AND deadline = %s",
					(int) $row['id'],
					$next_sql
				)
			);
			if ( $exists > 0 ) {
				$wpdb->update( $table, [ 'is_recurring' => 0 ], [ 'id' => (int) $row['id'] ] );
				continue;
			}

			$clone = Task::fromArray( $row );
			$clone->setId( null );
			$clone->setParentId( (int) $row['id'] );
			$clone->setStatus( 'todo' );
			$clone->setProgress( 0 );
			$clone->setCompletedAt( null );
			$clone->setSpentTime( 0 );
			if ( ! empty( $row['checklist'] ) ) {
				$items = json_decode( (string) $row['checklist'], true );
				if ( is_array( $items ) ) {
					foreach ( $items as &$item ) {
						if ( is_array( $item ) ) {
							$item['checked'] = false;
						}
					}
					unset( $item );
					$clone->setChecklist( wp_json_encode( $items ) );
				}
			}
			$clone->setIsRecurring( 1 );
			$clone->setRecurrencePattern( (string) $row['recurrence_pattern'] );
			$clone->setDeadline( $next_sql );
			if ( ! empty( $row['start_date'] ) ) {
				try {
					$orig_start = new \DateTime( $row['start_date'] );
					$offset_sec = $orig_deadline->getTimestamp() - $orig_start->getTimestamp();
					$new_start  = ( clone $next )->modify( ( $offset_sec >= 0 ? '-' : '+' ) . abs( $offset_sec ) . ' seconds' );
					$clone->setStartDate( $new_start->format( 'Y-m-d H:i:s' ) );
				} catch ( \Exception $e ) {
					$clone->setStartDate( $next_sql );
				}
			}

			$id = $repo->save( $clone );
			if ( ! $id ) {
				continue;
			}

			// Hand off recurrence to the newly spawned task and preserve this occurrence's deadline history.
			$wpdb->update( $table, [ 'is_recurring' => 0 ], [ 'id' => (int) $row['id'] ] );

			NotificationService::create(
				(int) $row['assigned_to'],
				NotificationService::TYPE_TASK_ASSIGNED,
				'وظیفه تکرارشونده جدید',
				'نوبت بعدی «' . $row['title'] . '» ایجاد شد.',
				'admin.php?page=persian-oa-tasks&action=view&id=' . (int) $id
			);
		}
	}

	private static function spawnRecurringMeetings(): void {
		global $wpdb;
		$table   = $wpdb->prefix . 'persian_oa_meetings';
		$now_sql = current_time( 'mysql' );
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE recurrence IN ('daily','weekly','monthly') AND status <> 'cancelled' AND meeting_date <= %s LIMIT 50",
				$now_sql
			),
			ARRAY_A
		);
		if ( ! $rows ) {
			return;
		}

		$repo = new MeetingRepository();
		foreach ( $rows as $row ) {
			$interval = self::intervalSpec( (string) $row['recurrence'] );
			if ( ! $interval ) {
				continue;
			}
			try {
				$orig_start = new \DateTime( $row['meeting_date'] );
				$next       = clone $orig_start;
				$now        = new \DateTime( $now_sql );
				$steps      = 0;
				while ( $next <= $now && $steps < 1000 ) {
					$next->modify( $interval );
					$steps++;
				}
				if ( $next <= $now ) {
					continue;
				}
				$end_sql = null;
				if ( ! empty( $row['end_date'] ) ) {
					$orig_end     = new \DateTime( $row['end_date'] );
					$duration_sec = max( 0, $orig_end->getTimestamp() - $orig_start->getTimestamp() );
					if ( $duration_sec > 0 ) {
						$end_sql = ( clone $next )->modify( '+' . $duration_sec . ' seconds' )->format( 'Y-m-d H:i:s' );
					}
				}
			} catch ( \Exception $e ) {
				continue;
			}

			$clone = Meeting::fromArray( $row );
			$clone->setId( null );
			$clone->setMeetingDate( $next->format( 'Y-m-d H:i:s' ) );
			$clone->setEndDate( $end_sql );
			$clone->setStatus( 'scheduled' );
			$clone->setMinutes( null );
			$clone->setDecisions( null );
			$clone->setRecurrence( (string) $row['recurrence'] );

			$save = $repo->save( $clone );
			if ( is_array( $save ) || ! $save ) {
				continue;
			}

			$wpdb->update( $table, [ 'recurrence' => 'none' ], [ 'id' => (int) $row['id'] ] );

			$participants = $repo->getParticipants( (int) $row['id'] );
			foreach ( $participants as $p ) {
				$uid = (int) ( is_object( $p ) ? $p->user_id : 0 );
				if ( $uid > 0 ) {
					$repo->addParticipant( (int) $save, $uid );
					NotificationService::create(
						$uid,
						NotificationService::TYPE_MEETING,
						'جلسه تکرارشونده',
						'جلسه بعدی «' . $row['title'] . '» زمان‌بندی شد.',
						'admin.php?page=persian-oa-meetings&action=view&id=' . (int) $save
					);
				}
			}
		}
	}

	/**
	 * Remind owners of letters, referrals and tasks that are due within a day or overdue (up to a week).
	 * Each item is reminded at most once per run window.
	 */
	private static function sendDeadlineReminders(): void {
		global $wpdb;
		$now     = current_time( 'mysql' );
		$prefix  = $wpdb->prefix . 'persian_oa_';
		$window  = 'BETWEEN DATE_SUB(%s, INTERVAL 7 DAY) AND DATE_ADD(%s, INTERVAL 1 DAY)';

		$letters = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, type, subject, deadline, primary_recipient AS user_id FROM {$prefix}correspondence
				 WHERE primary_recipient > 0 AND replied_at IS NULL AND deadline {$window}
				   AND status IN ('pending', 'sent', 'read') LIMIT 200",
				$now,
				$now
			)
		);
		$referrals = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id, c.type, c.subject, r.deadline, r.to_user AS user_id FROM {$prefix}referrals r
				 JOIN {$prefix}correspondence c ON c.id = r.correspondence_id
				 WHERE r.status = 'pending' AND r.deadline {$window} LIMIT 200",
				$now,
				$now
			)
		);
		foreach ( array_merge( (array) $letters, (array) $referrals ) as $row ) {
			$link = 'admin.php?page=' . ( $row->type === 'internal' ? 'persian-oa-internal' : ( $row->type === 'outgoing' ? 'persian-oa-outgoing' : 'persian-oa-incoming-letters' ) ) . '&action=view&id=' . (int) $row->id;
			self::remind( (int) $row->user_id, 'مهلت پاسخ نامه', 'نامه «' . $row->subject . '»', (string) $row->deadline, $link );
		}

		$tasks = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, title, deadline, assigned_to FROM {$prefix}tasks
				 WHERE assigned_to > 0 AND status <> 'completed' AND deadline {$window} LIMIT 200",
				$now,
				$now
			)
		);
		foreach ( (array) $tasks as $task ) {
			self::remind( (int) $task->assigned_to, 'مهلت وظیفه', 'وظیفه «' . $task->title . '»', (string) $task->deadline, 'admin.php?page=persian-oa-tasks&action=view&id=' . (int) $task->id );
		}
	}

	private static function sendSlaReminders(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_requests';
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} WHERE status = 'pending' AND current_approver > 0 LIMIT 200" );
		if ( ! $rows ) {
			return;
		}
		$now = time();
		foreach ( $rows as $request ) {
			$due = WorkflowService::slaDueAt( $request );
			if ( ! $due instanceof \DateTime ) {
				continue;
			}
			$due_ts = $due->getTimestamp();
			if ( $due_ts > $now + DAY_IN_SECONDS || $due_ts < $now - ( 7 * DAY_IN_SECONDS ) ) {
				continue;
			}
			self::remind(
				(int) $request->current_approver,
				'مهلت SLA درخواست',
				'درخواست «' . $request->title . '»',
				$due->format( 'Y-m-d H:i:s' ),
				'admin.php?page=persian-oa-requests&action=view&id=' . (int) $request->id
			);
		}
	}

	private static function remind( int $userId, string $title, string $subject, string $deadline, string $link ): void {
		if ( $userId <= 0 || NotificationService::existsRecent( $userId, NotificationService::TYPE_DEADLINE, $link, 20 ) ) {
			return;
		}
		$overdue = strtotime( $deadline ) < strtotime( current_time( 'mysql' ) );
		NotificationService::create(
			$userId,
			NotificationService::TYPE_DEADLINE,
			$overdue ? $title . ' گذشته است' : $title . ' نزدیک است',
			$subject . ( $overdue ? ' از مهلت گذشته است: ' : ' تا ' ) . JalaliDate::format( $deadline, 'date' ) . ( $overdue ? '' : ' مهلت دارد.' ),
			$link
		);
	}

	private static function intervalSpec( string $pattern ): string {
		$map = [
			'daily'   => '+1 day',
			'weekly'  => '+1 week',
			'monthly' => '+1 month',
		];
		return $map[ $pattern ] ?? '';
	}
}
