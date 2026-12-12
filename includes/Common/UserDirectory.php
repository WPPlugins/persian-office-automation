<?php
/**
 * Office member lookup (users who can work inside the automation system).
 *
 * @package PersianOfficeAutomation\Common
 */

namespace PersianOfficeAutomation\Common;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UserDirectory {

	/**
	 * Capabilities that make a user part of the office.
	 */
	const OFFICE_CAPS = [ 'manage_options', 'persian_oa_access', 'persian_oa_view_letter', 'persian_oa_create_letter', 'persian_oa_manage_all_letters' ];

	/** @var array<int, \WP_User>|null */
	private static $cache = null;

	/**
	 * @return array<int, \WP_User>
	 */
	public static function officeUsers(): array {
		if ( self::$cache === null ) {
			self::$cache = get_users(
				[
					'capability__in' => self::OFFICE_CAPS,
					'orderby'        => 'display_name',
					'order'          => 'ASC',
				]
			);
		}
		return self::$cache;
	}

	public static function isOfficeUser( int $userId ): bool {
		if ( $userId <= 0 ) {
			return false;
		}
		foreach ( self::OFFICE_CAPS as $cap ) {
			if ( user_can( $userId, $cap ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<int, mixed> $ids Raw user IDs.
	 * @return int[] Valid, unique office user IDs.
	 */
	public static function filterOfficeIds( array $ids ): array {
		$clean = [];
		foreach ( $ids as $id ) {
			$id = absint( $id );
			if ( $id > 0 && self::isOfficeUser( $id ) ) {
				$clean[ $id ] = $id;
			}
		}
		return array_values( $clean );
	}

	public static function displayName( int $userId ): string {
		$user = $userId > 0 ? get_userdata( $userId ) : false;
		return $user ? (string) $user->display_name : 'کاربر حذف شده';
	}
}
