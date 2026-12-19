<?php
/**
 * Organizational chart (manager / department) stored as user meta.
 *
 * @package PersianOfficeAutomation\Application\Services
 */

namespace PersianOfficeAutomation\Application\Services;

use PersianOfficeAutomation\Common\UserDirectory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OrgChartService {

	const META_MANAGER      = 'persian_oa_manager_id';
	const META_DEPARTMENT   = 'persian_oa_department';
	const META_JOB_TITLE    = 'persian_oa_job_title';
	const OPTION_DEPARTMENTS = 'persian_oa_departments';
	const OPTION_VACANCIES   = 'persian_oa_org_vacancies';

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
	 * Save multiple org chart nodes atomically with respect to cycle detection,
	 * so swapping two users' hierarchy in one save does not falsely trigger a cycle.
	 *
	 * @param array<int|string, array<string, mixed>> $rows Keyed by user ID.
	 * @return int[] User IDs whose manager assignment was cleared due to a cycle.
	 */
	public static function saveNodesBatch( array $rows ): array {
		$proposedManagers = [];
		$cleanRows        = [];

		foreach ( $rows as $userId => $row ) {
			$uid = (int) $userId;
			if ( $uid <= 0 || ! is_array( $row ) || ! get_userdata( $uid ) ) {
				continue;
			}
			$managerId = isset( $row['manager_id'] ) ? (int) $row['manager_id'] : 0;
			if ( $managerId > 0 && ( $managerId === $uid || ! UserDirectory::isOfficeUser( $managerId ) ) ) {
				$managerId = 0;
			}
			$proposedManagers[ $uid ] = $managerId;
			$cleanRows[ $uid ]        = [
				'manager_id' => $managerId,
				'department' => isset( $row['department'] ) ? sanitize_text_field( (string) $row['department'] ) : '',
				'title'      => isset( $row['title'] ) ? sanitize_text_field( (string) $row['title'] ) : '',
			];
		}

		// Break genuine cycles on the proposed graph (combining submitted values with existing DB values).
		$cyclicUsers = [];
		foreach ( $cleanRows as $uid => $data ) {
			$managerId = $data['manager_id'];
			if ( $managerId <= 0 ) {
				continue;
			}
			$seen  = [ $uid => true ];
			$walk  = $managerId;
			$guard = 0;
			while ( $walk > 0 && $guard++ < 50 ) {
				if ( isset( $seen[ $walk ] ) ) {
					$cleanRows[ $uid ]['manager_id'] = 0;
					$proposedManagers[ $uid ]        = 0;
					$cyclicUsers[]                   = $uid;
					break;
				}
				$seen[ $walk ] = true;
				$walk          = array_key_exists( $walk, $proposedManagers )
					? $proposedManagers[ $walk ]
					: self::getManagerId( $walk );
			}
		}

		foreach ( $cleanRows as $uid => $data ) {
			update_user_meta( $uid, self::META_MANAGER, $data['manager_id'] );
			update_user_meta( $uid, self::META_DEPARTMENT, $data['department'] );
			update_user_meta( $uid, self::META_JOB_TITLE, $data['title'] );
		}

		return $cyclicUsers;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function getNodes(): array {
		$users = UserDirectory::officeUsers();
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
		foreach ( self::getVacancies() as $vacancy ) {
			$card = [
				'id'         => 'vacant-' . $vacancy['id'],
				'name'       => 'پست خالی',
				'title'      => $vacancy['title'],
				'department' => $vacancy['department'],
				'children'   => [],
			];
			$managerId = (int) $vacancy['manager_id'];
			if ( $managerId > 0 && isset( $byId[ $managerId ] ) ) {
				$byId[ $managerId ]['children'][] = $card;
			} else {
				$roots[] = $card;
			}
		}
		return $roots;
	}

	/**
	 * @return string[]
	 */
	public static function getDepartments(): array {
		$saved = get_option( self::OPTION_DEPARTMENTS, [] );
		if ( ! is_array( $saved ) ) {
			return [];
		}
		$names = [];
		foreach ( $saved as $name ) {
			$name = sanitize_text_field( (string) $name );
			if ( $name !== '' ) {
				$names[] = $name;
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * @param string[] $names Department names, one entry each.
	 */
	public static function saveDepartments( array $names ): void {
		update_option( self::OPTION_DEPARTMENTS, self::cleanNames( $names ), false );
	}

	/**
	 * @return array<int, array{id: string, title: string, department: string, manager_id: int}>
	 */
	public static function getVacancies(): array {
		$saved = get_option( self::OPTION_VACANCIES, [] );
		if ( ! is_array( $saved ) ) {
			return [];
		}
		$rows = [];
		foreach ( $saved as $row ) {
			if ( ! is_array( $row ) || empty( $row['title'] ) ) {
				continue;
			}
			$rows[] = [
				'id'         => sanitize_key( (string) ( $row['id'] ?? '' ) ),
				'title'      => sanitize_text_field( (string) $row['title'] ),
				'department' => sanitize_text_field( (string) ( $row['department'] ?? '' ) ),
				'manager_id' => (int) ( $row['manager_id'] ?? 0 ),
			];
		}
		return $rows;
	}

	/**
	 * @param array<int, array<string, mixed>> $rows Vacant positions.
	 */
	public static function saveVacancies( array $rows ): void {
		$clean = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! empty( $row['delete'] ) ) {
				continue;
			}
			$title = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
			if ( $title === '' ) {
				continue;
			}
			$id = sanitize_key( (string) ( $row['id'] ?? '' ) );
			if ( $id === '' ) {
				$id = 'v' . wp_generate_password( 6, false, false );
			}
			$clean[] = [
				'id'         => $id,
				'title'      => $title,
				'department' => sanitize_text_field( (string) ( $row['department'] ?? '' ) ),
				'manager_id' => (int) ( $row['manager_id'] ?? 0 ),
			];
		}
		update_option( self::OPTION_VACANCIES, $clean, false );
	}

	/**
	 * @param string[] $names
	 * @return string[]
	 */
	private static function cleanNames( array $names ): array {
		$clean = [];
		foreach ( $names as $name ) {
			$name = sanitize_text_field( (string) $name );
			if ( $name !== '' ) {
				$clean[] = $name;
			}
		}
		return array_values( array_unique( $clean ) );
	}
}
