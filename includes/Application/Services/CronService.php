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

		if ( SettingsHelper::recurrenceEnabled() ) {
			self::spawnRecurringTasks();
			self::spawnRecurringMeetings();
		}
	}

	private static function spawnRecurringTasks(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_tasks';
		$rows  = $wpdb->get_results(
			"SELECT * FROM {$table} WHERE is_recurring = 1 AND recurrence_pattern IN ('daily','weekly','monthly') AND deadline IS NOT NULL AND deadline <= NOW() LIMIT 50",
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
				$next = new \DateTime( $row['deadline'] );
				$now  = new \DateTime( current_time( 'mysql' ) );
				while ( $next <= $now ) {
					$next->modify( $interval );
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
				$wpdb->update( $table, [ 'deadline' => $next_sql ], [ 'id' => (int) $row['id'] ] );
				continue;
			}

			$clone = Task::fromArray( $row );
			$clone->setId( null );
			$clone->setParentId( (int) $row['id'] );
			$clone->setStatus( 'todo' );
			$clone->setProgress( 0 );
			$clone->setCompletedAt( null );
			$clone->setSpentTime( 0 );
			$clone->setIsRecurring( 0 );
			$clone->setRecurrencePattern( '' );
			$clone->setDeadline( $next_sql );
			if ( ! empty( $row['start_date'] ) ) {
				try {
					$start = new \DateTime( $row['start_date'] );
					$start->modify( $interval );
					$clone->setStartDate( $start->format( 'Y-m-d H:i:s' ) );
				} catch ( \Exception $e ) {
					$clone->setStartDate( $next_sql );
				}
			}

			$id = $repo->save( $clone );
			$wpdb->update( $table, [ 'deadline' => $next_sql ], [ 'id' => (int) $row['id'] ] );

			if ( $id ) {
				NotificationService::create(
					(int) $row['assigned_to'],
					NotificationService::TYPE_TASK_ASSIGNED,
					'وظیفه تکرارشونده جدید',
					'نوبت بعدی «' . $row['title'] . '» ایجاد شد.',
					'admin.php?page=persian-oa-tasks&action=view&id=' . (int) $id
				);
			}
		}
	}

	private static function spawnRecurringMeetings(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_meetings';
		$rows  = $wpdb->get_results(
			"SELECT * FROM {$table} WHERE recurrence IN ('daily','weekly','monthly') AND meeting_date <= NOW() LIMIT 50",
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
				$next = new \DateTime( $row['meeting_date'] );
				$now  = new \DateTime( current_time( 'mysql' ) );
				while ( $next <= $now ) {
					$next->modify( $interval );
				}
				$end_sql = null;
				if ( ! empty( $row['end_date'] ) ) {
					$end = new \DateTime( $row['end_date'] );
					$end->modify( $interval );
					while ( $end <= $next ) {
						$end->modify( $interval );
					}
					$end_sql = $end->format( 'Y-m-d H:i:s' );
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

	private static function intervalSpec( string $pattern ): string {
		$map = [
			'daily'   => '+1 day',
			'weekly'  => '+1 week',
			'monthly' => '+1 month',
		];
		return $map[ $pattern ] ?? '';
	}
}
