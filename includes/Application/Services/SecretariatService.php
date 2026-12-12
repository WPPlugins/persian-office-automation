<?php
/**
 * Multi-Secretariat Management Service.
 *
 * @package PersianOfficeAutomation\Application\Services
 */

namespace PersianOfficeAutomation\Application\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SecretariatService {

	/** @var array<int, object>|null */
	private static $cacheAll = null;

	public static function clearCache(): void {
		self::$cacheAll = null;
	}

	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'persian_oa_secretariats';
	}

	private static function tableExists(): bool {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return false;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
	}

	/**
	 * @return array<int, object>
	 */
	public static function getAll( bool $onlyActive = false ): array {
		if ( self::$cacheAll === null ) {
			if ( ! self::tableExists() ) {
				self::$cacheAll = [];
			} else {
				global $wpdb;
				$table = self::table();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY is_default DESC, id ASC" );
				self::$cacheAll = is_array( $rows ) ? $rows : [];
			}
		}

		if ( ! $onlyActive ) {
			return self::$cacheAll;
		}

		return array_values(
			array_filter(
				self::$cacheAll,
				static function ( $sec ) {
					return ! empty( $sec->is_active );
				}
			)
		);
	}

	/**
	 * @return object|null
	 */
	public static function findById( int $id ) {
		if ( $id <= 0 ) {
			return null;
		}
		foreach ( self::getAll( false ) as $sec ) {
			if ( (int) $sec->id === $id ) {
				return $sec;
			}
		}
		return null;
	}

	/**
	 * @return object|null
	 */
	public static function getDefault() {
		foreach ( self::getAll( false ) as $sec ) {
			if ( ! empty( $sec->is_default ) ) {
				return $sec;
			}
		}
		$all = self::getAll( true );
		return $all[0] ?? null;
	}

	public static function getDefaultId(): int {
		$def = self::getDefault();
		return $def ? (int) $def->id : 1;
	}

	public static function getName( int $id ): string {
		$sec = self::findById( $id );
		return $sec ? (string) $sec->name : 'دبیرخانه مرکزی';
	}

	/**
	 * Parse stored JSON / CSV user IDs into a clean int array.
	 *
	 * @param mixed $raw Raw DB value.
	 * @return int[]
	 */
	public static function parseUserIds( $raw ): array {
		if ( empty( $raw ) ) {
			return [];
		}
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				$raw = $decoded;
			} else {
				$raw = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
			}
		}
		if ( ! is_array( $raw ) ) {
			return [];
		}
		return array_values( array_unique( array_filter( array_map( 'intval', $raw ) ) ) );
	}

	/**
	 * Whether a user may operate within a secretariat.
	 * Supervisors have access to all secretariats. If a secretariat has no
	 * managers and no members configured, it is open to all office users.
	 */
	public static function userCanAccess( int $secretariatId, int $userId ): bool {
		if ( $userId <= 0 ) {
			return false;
		}
		if ( LetterAccessService::isSupervisor( $userId ) ) {
			return true;
		}
		if ( $secretariatId <= 0 ) {
			return true;
		}
		$sec = self::findById( $secretariatId );
		if ( ! $sec ) {
			return false;
		}
		$managers = self::parseUserIds( $sec->manager_ids ?? '' );
		$members  = self::parseUserIds( $sec->member_ids ?? '' );
		if ( empty( $managers ) && empty( $members ) ) {
			return true;
		}
		return in_array( $userId, $managers, true ) || in_array( $userId, $members, true );
	}

	public static function isSecretariatManager( int $secretariatId, int $userId ): bool {
		if ( $userId <= 0 ) {
			return false;
		}
		if ( LetterAccessService::isSupervisor( $userId ) ) {
			return true;
		}
		$sec = self::findById( $secretariatId );
		if ( ! $sec ) {
			return false;
		}
		return in_array( $userId, self::parseUserIds( $sec->manager_ids ?? '' ), true );
	}

	/**
	 * Active secretariats accessible to a given user.
	 *
	 * @return array<int, object>
	 */
	public static function getAccessibleForUser( int $userId ): array {
		$active = self::getAll( true );
		if ( LetterAccessService::isSupervisor( $userId ) ) {
			return $active;
		}
		return array_values(
			array_filter(
				$active,
				static function ( $sec ) use ( $userId ) {
					return self::userCanAccess( (int) $sec->id, $userId );
				}
			)
		);
	}

	/**
	 * @return int[]
	 */
	public static function getAccessibleIdsForUser( int $userId ): array {
		return array_map(
			static function ( $sec ) {
				return (int) $sec->id;
			},
			self::getAccessibleForUser( $userId )
		);
	}

	/**
	 * Resolve a valid secretariat ID for saving a letter.
	 */
	public static function resolveForUser( int $requestedId, int $userId ): int {
		if ( $requestedId > 0 ) {
			$sec = self::findById( $requestedId );
			if ( $sec && ! empty( $sec->is_active ) && self::userCanAccess( $requestedId, $userId ) ) {
				return $requestedId;
			}
		}
		$accessible = self::getAccessibleForUser( $userId );
		if ( ! empty( $accessible ) ) {
			return (int) $accessible[0]->id;
		}
		return LetterAccessService::isSupervisor( $userId ) ? self::getDefaultId() : 0;
	}

	/**
	 * Create or update a secretariat.
	 *
	 * @param array<string, mixed> $data Input payload.
	 * @return array{success: bool, id?: int, message: string}
	 */
	public static function save( array $data ): array {
		global $wpdb;
		$table = self::table();

		$id              = isset( $data['id'] ) ? absint( $data['id'] ) : 0;
		$name            = sanitize_text_field( (string) ( $data['name'] ?? '' ) );
		$code            = strtoupper( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $data['code'] ?? '' ) ) );
		$description     = sanitize_textarea_field( (string) ( $data['description'] ?? '' ) );
		$incoming_format = sanitize_text_field( (string) ( $data['incoming_format'] ?? 'IN-{code}-{year}/{number}' ) );
		$outgoing_format = sanitize_text_field( (string) ( $data['outgoing_format'] ?? 'OUT-{code}-{year}/{number}' ) );
		$internal_format = sanitize_text_field( (string) ( $data['internal_format'] ?? 'INT-{code}-{year}/{number}' ) );
		$letterhead_id   = isset( $data['letterhead_id'] ) && absint( $data['letterhead_id'] ) > 0 ? absint( $data['letterhead_id'] ) : null;
		$manager_ids     = self::parseUserIds( $data['manager_ids'] ?? [] );
		$member_ids      = self::parseUserIds( $data['member_ids'] ?? [] );
		$is_default      = ! empty( $data['is_default'] ) ? 1 : 0;
		$is_active       = isset( $data['is_active'] ) ? ( ! empty( $data['is_active'] ) ? 1 : 0 ) : 1;

		if ( $name === '' ) {
			return [ 'success' => false, 'message' => 'نام دبیرخانه الزامی است.' ];
		}
		if ( $code === '' ) {
			return [ 'success' => false, 'message' => 'کد انگلیسی دبیرخانه الزامی است (مثال: HR یا FIN).' ];
		}

		// Unique code check.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$dup = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE code = %s AND id != %d LIMIT 1",
				$code,
				$id
			)
		);
		if ( $dup > 0 ) {
			return [ 'success' => false, 'message' => 'این کد دبیرخانه قبلاً ثبت شده است.' ];
		}

		if ( $is_default ) {
			$is_active = 1;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( "UPDATE {$table} SET is_default = 0" );
		}

		$row = [
			'name'            => $name,
			'code'            => $code,
			'description'     => $description,
			'incoming_format' => $incoming_format !== '' ? $incoming_format : 'IN-{code}-{year}/{number}',
			'outgoing_format' => $outgoing_format !== '' ? $outgoing_format : 'OUT-{code}-{year}/{number}',
			'internal_format' => $internal_format !== '' ? $internal_format : 'INT-{code}-{year}/{number}',
			'letterhead_id'   => $letterhead_id,
			'manager_ids'     => wp_json_encode( $manager_ids ),
			'member_ids'      => wp_json_encode( $member_ids ),
			'is_default'      => $is_default,
			'is_active'       => $is_active,
			'updated_at'      => current_time( 'mysql' ),
		];

		if ( $id > 0 ) {
			$existing = self::findById( $id );
			if ( ! $existing ) {
				return [ 'success' => false, 'message' => 'دبیرخانه مورد نظر یافت نشد.' ];
			}
			if ( ! empty( $existing->is_default ) && ! $is_default ) {
				$row['is_default'] = 1;
				$row['is_active']  = 1;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ok = $wpdb->update( $table, $row, [ 'id' => $id ] );
			self::clearCache();
			return $ok !== false
				? [ 'success' => true, 'id' => $id, 'message' => 'دبیرخانه با موفقیت ویرایش شد.' ]
				: [ 'success' => false, 'message' => 'خطا در ویرایش دبیرخانه.' ];
		}

		$row['created_at'] = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->insert( $table, $row );
		self::clearCache();
		if ( ! $ok ) {
			return [ 'success' => false, 'message' => 'خطا در ایجاد دبیرخانه.' ];
		}
		return [ 'success' => true, 'id' => (int) $wpdb->insert_id, 'message' => 'دبیرخانه با موفقیت ایجاد شد.' ];
	}

	/**
	 * Delete a secretariat (blocked if default or has correspondence).
	 *
	 * @return array{success: bool, message: string}
	 */
	public static function delete( int $id ): array {
		global $wpdb;
		$sec = self::findById( $id );
		if ( ! $sec ) {
			return [ 'success' => false, 'message' => 'دبیرخانه یافت نشد.' ];
		}
		if ( ! empty( $sec->is_default ) ) {
			return [ 'success' => false, 'message' => 'دبیرخانه پیش‌فرض قابل حذف نیست.' ];
		}

		$corr_table = $wpdb->prefix . 'persian_oa_correspondence';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$corr_table} WHERE secretariat_id = %d", $id ) );
		if ( $used > 0 ) {
			return [ 'success' => false, 'message' => 'این دبیرخانه دارای نامه ثبت‌شده است و قابل حذف نیست؛ می‌توانید آن را غیرفعال کنید.' ];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->delete( self::table(), [ 'id' => $id ] );
		self::clearCache();
		return $ok !== false
			? [ 'success' => true, 'message' => 'دبیرخانه حذف شد.' ]
			: [ 'success' => false, 'message' => 'خطا در حذف دبیرخانه.' ];
	}
}
