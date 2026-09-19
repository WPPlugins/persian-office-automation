<?php
/**
 * Organizational chart (manager / department) stored as user meta.
 *
 * @package PersianOfficeAutomation\Application\Services
 */

namespace PersianOfficeAutomation\Application\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OrgChartService {

	const META_MANAGER    = 'persian_oa_manager_id';
	const META_DEPARTMENT = 'persian_oa_department';
	const META_JOB_TITLE  = 'persian_oa_job_title';

	public static function getManagerId( int $userId ): int {
		return (int) get_user_meta( $userId, self::META_MANAGER, true );
	}

	public static function getDepartment( int $userId ): string {
		return (string) get_user_meta( $userId, self::META_DEPARTMENT, true );
	}

	public static function getJobTitle( int $userId ): string {
		return (string) get_user_meta( $userId, self::META_JOB_TITLE, true );
	}

	public static function wouldCreateCycle( int $userId, int $managerId ): bool {
		if ( $managerId <= 0 || $userId <= 0 ) {
			return false;
		}
		if ( $managerId === $userId ) {
			return true;
		}
		$seen  = [ $userId => true ];
		$walk  = $managerId;
		$guard = 0;
		while ( $walk > 0 && $guard++ < 50 ) {
			if ( isset( $seen[ $walk ] ) ) {
				return true;
			}
			$seen[ $walk ] = true;
			$walk          = self::getManagerId( $walk );
		}
		return false;
	}

	/**
	 * @param int    $userId     User.
	 * @param int    $managerId  Manager user ID (0 = none).
	 * @param string $department Department name.
	 * @param string $jobTitle   Job title.
	 */
	public static function saveNode( int $userId, int $managerId, string $department, string $jobTitle ): bool {
		if ( $userId <= 0 || ! get_userdata( $userId ) ) {
			return false;
		}
		if ( $managerId > 0 && ( ! get_userdata( $managerId ) || self::wouldCreateCycle( $userId, $managerId ) ) ) {
			$managerId = 0;
		}
		update_user_meta( $userId, self::META_MANAGER, $managerId );
		update_user_meta( $userId, self::META_DEPARTMENT, sanitize_text_field( $department ) );
		update_user_meta( $userId, self::META_JOB_TITLE, sanitize_text_field( $jobTitle ) );
		return true;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function getNodes(): array {
		$users = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC' ] );
		$nodes = [];
		foreach ( $users as $user ) {
			$nodes[] = [
				'id'         => (int) $user->ID,
				'name'       => $user->display_name,
				'email'      => $user->user_email,
				'manager_id' => self::getManagerId( (int) $user->ID ),
				'department' => self::getDepartment( (int) $user->ID ),
				'title'      => self::getJobTitle( (int) $user->ID ),
			];
		}
		return $nodes;
	}

	/**
	 * Nested tree for rendering.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function getTree(): array {
		$nodes = self::getNodes();
		$byId  = [];
		foreach ( $nodes as $node ) {
			$node['children']        = [];
			$byId[ $node['id'] ]     = $node;
		}
		$roots = [];
		foreach ( $byId as $id => $node ) {
			$managerId = (int) $node['manager_id'];
			if ( $managerId > 0 && isset( $byId[ $managerId ] ) ) {
				$byId[ $managerId ]['children'][] = &$byId[ $id ];
			} else {
				$roots[] = &$byId[ $id ];
			}
		}
		return $roots;
	}
}
