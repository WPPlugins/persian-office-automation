<?php
/**
 * Authorization rules for tasks.
 *
 * View/work: assignee, creator, the assignee's manager (org chart) or an administrator.
 * Edit/delete: creator, the assignee's manager or an administrator.
 *
 * @package PersianOfficeAutomation\Application\Services
 */

namespace PersianOfficeAutomation\Application\Services;

use PersianOfficeAutomation\Domain\Entity\Task;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TaskAccessService {

	private static function isAdmin( int $userId ): bool {
		return user_can( $userId, 'persian_oa_manage_tasks' ) || user_can( $userId, 'manage_options' );
	}

	private static function isManagerOfAssignee( Task $task, int $userId ): bool {
		$assignee = (int) $task->getAssignedTo();
		return $assignee > 0 && OrgChartService::getManagerId( $assignee ) === $userId;
	}

	private static function hasTaskAccess( int $userId ): bool {
		return $userId > 0 && ( user_can( $userId, 'persian_oa_access_tasks' ) || user_can( $userId, 'manage_options' ) );
	}

	public static function canView( $task, int $userId ): bool {
		if ( ! $task instanceof Task || ! self::hasTaskAccess( $userId ) ) {
			return false;
		}
		return self::isAdmin( $userId )
			|| (int) $task->getAssignedTo() === $userId
			|| (int) $task->getAssignedBy() === $userId
			|| self::isManagerOfAssignee( $task, $userId );
	}

	/**
	 * Status, checklist, comments and time logs.
	 */
	public static function canWork( $task, int $userId ): bool {
		return self::canView( $task, $userId );
	}

	public static function canEdit( $task, int $userId ): bool {
		if ( ! $task instanceof Task || ! self::hasTaskAccess( $userId ) ) {
			return false;
		}
		return self::isAdmin( $userId )
			|| (int) $task->getAssignedBy() === $userId
			|| self::isManagerOfAssignee( $task, $userId );
	}

	public static function canDelete( $task, int $userId ): bool {
		return self::canEdit( $task, $userId );
	}

	/**
	 * User IDs whose manager (org chart) is the given user.
	 *
	 * @return int[]
	 */
	public static function subordinateIds( int $managerId ): array {
		if ( $managerId <= 0 ) {
			return [];
		}
		$ids = get_users(
			[
				'meta_key'   => OrgChartService::META_MANAGER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'meta_value' => $managerId, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
				'fields'     => 'ID',
			]
		);
		return array_map( 'intval', $ids );
	}
}
