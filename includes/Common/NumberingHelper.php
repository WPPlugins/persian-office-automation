<?php
/**
 * Letter numbering formats and sequences (per secretariat and yearly).
 *
 * @package PersianOfficeAutomation\Common
 */

namespace PersianOfficeAutomation\Common;

use PersianOfficeAutomation\Application\Services\SecretariatService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NumberingHelper {

	const OPTION_KEY = 'persian_oa_numbering_formats';
	const SEQ_PREFIX = 'persian_oa_number_seq_';

	/**
	 * @return array<string, string>
	 */
	public static function defaults(): array {
		return [
			'incoming' => 'IN-{year}/{number}',
			'outgoing' => 'OUT-{year}/{number}',
			'internal' => 'INT-{year}/{number}',
		];
	}

	/**
	 * @return array<string, string>
	 */
	public static function getFormats(): array {
		$saved = (array) get_option( self::OPTION_KEY, [] );
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * @param array<string, string> $formats Formats keyed by letter type.
	 */
	public static function saveFormats( array $formats ): void {
		$clean = self::defaults();
		foreach ( array_keys( $clean ) as $type ) {
			if ( ! empty( $formats[ $type ] ) ) {
				$clean[ $type ] = sanitize_text_field( (string) $formats[ $type ] );
			}
		}
		update_option( self::OPTION_KEY, $clean );
	}

	/**
	 * Jalali year used to reset the counter.
	 */
	public static function currentYear(): string {
		$year = preg_replace( '/\D/', '', JalaliDate::toEnglishNumbers( JalaliDate::now( 'Y' ) ) );
		return is_string( $year ) && $year !== '' ? $year : gmdate( 'Y' );
	}

	/**
	 * Option key for a yearly sequence. Default secretariat (0 or 1) preserves legacy key format.
	 */
	public static function sequenceOptionKey( string $type, string $year, int $secretariatId = 0 ): string {
		$clean_type = sanitize_key( $type );
		$clean_year = preg_replace( '/\D/', '', $year );
		if ( $secretariatId > 1 ) {
			return self::SEQ_PREFIX . 's' . $secretariatId . '_' . $clean_type . '_' . $clean_year;
		}
		return self::SEQ_PREFIX . $clean_type . '_' . $clean_year;
	}

	/**
	 * First year after an upgrade continues the old global counter.
	 * Later years start at zero so the next number is 0001.
	 *
	 * @param int|null $storedYearCounter Stored value for this year, or null when the option is missing.
	 * @param int|null $legacyCounter     Old counter that was not scoped to a year.
	 */
	public static function resolveInitialCounter( $storedYearCounter, $legacyCounter, bool $legacyMigrated ): int {
		if ( $storedYearCounter !== null ) {
			return (int) $storedYearCounter;
		}
		if ( ! $legacyMigrated && $legacyCounter !== null ) {
			return (int) $legacyCounter;
		}
		return 0;
	}

	/**
	 * Extract the numeric sequence from a formatted letter number using its pattern,
	 * avoiding false matches on {year}, {month}, {day} or {code} when {number} is not at the end.
	 */
	public static function extractSequenceFromNumber( string $number, string $pattern ): ?int {
		$number = trim( $number );
		if ( $number === '' ) {
			return null;
		}

		if ( strpos( $pattern, '{number}' ) !== false ) {
			$tokens = [
				'\{year\}'   => '\d{2,4}',
				'\{month\}'  => '\d{1,2}',
				'\{day\}'    => '\d{1,2}',
				'\{code\}'   => '[A-Za-z0-9_\-]+',
				'\{number\}' => '(?P<seq>\d+)',
			];
			$regex = preg_quote( $pattern, '/' );
			$regex = str_replace( array_keys( $tokens ), array_values( $tokens ), $regex );
			if ( preg_match( '/^' . $regex . '$/', $number, $matches ) && isset( $matches['seq'] ) ) {
				return (int) $matches['seq'];
			}
		}

		if ( preg_match( '/(\d+)\s*$/', $number, $matches ) ) {
			return (int) $matches[1];
		}

		return null;
	}

	/**
	 * Resolve pattern and secretariat code for a given type and secretariat.
	 *
	 * @return array{pattern: string, code: string}
	 */
	public static function resolvePattern( string $type, int $secretariatId = 0 ): array {
		$formats = self::getFormats();
		$pattern = $formats[ $type ] ?? ( self::defaults()[ $type ] ?? '{year}/{number}' );
		$code    = 'MAIN';

		if ( $secretariatId > 0 && class_exists( SecretariatService::class ) ) {
			$sec = SecretariatService::findById( $secretariatId );
			if ( $sec ) {
				$code = ! empty( $sec->code ) ? (string) $sec->code : 'MAIN';
				$col  = $type . '_format';
				if ( ! empty( $sec->$col ) ) {
					$pattern = (string) $sec->$col;
				}
			}
		}

		return [
			'pattern' => $pattern,
			'code'    => $code,
		];
	}

	/**
	 * Next formatted number without consuming the sequence (form preview).
	 */
	public static function peekNumber( string $type, int $secretariatId = 0 ): string {
		return self::format( $type, self::readCounter( $type, $secretariatId ) + 1, $secretariatId );
	}

	/**
	 * Atomically increment sequence and return formatted number.
	 */
	public static function nextNumber( string $type, int $secretariatId = 0 ): string {
		$key = self::yearKey( $type, $secretariatId );
		// Ensure option row exists before atomic increment.
		$current = self::readCounter( $type, $secretariatId );

		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->options ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s",
					$key
				)
			);
			if ( $updated ) {
				wp_cache_delete( $key, 'options' );
				wp_cache_delete( 'alloptions', 'options' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$seq = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT CAST(option_value AS UNSIGNED) FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
						$key
					)
				);
				if ( $seq > 0 ) {
					return self::format( $type, $seq, $secretariatId );
				}
			}
		}

		$seq = $current + 1;
		update_option( $key, $seq, false );
		return self::format( $type, $seq, $secretariatId );
	}

	/**
	 * Keep sequence at least as high as the numeric sequence extracted from a saved number.
	 */
	public static function syncSequence( string $type, string $number, int $secretariatId = 0 ): void {
		$resolved = self::resolvePattern( $type, $secretariatId );
		$n        = self::extractSequenceFromNumber( $number, $resolved['pattern'] );
		if ( $n !== null && $n > 0 ) {
			$key = self::yearKey( $type, $secretariatId );
			if ( $n > (int) get_option( $key, 0 ) ) {
				update_option( $key, $n, false );
			}
		}
	}

	private static function yearKey( string $type, int $secretariatId = 0 ): string {
		return self::sequenceOptionKey( $type, self::currentYear(), $secretariatId );
	}

	private static function readCounter( string $type, int $secretariatId = 0 ): int {
		$key    = self::yearKey( $type, $secretariatId );
		$raw    = get_option( $key, null );
		$stored = ( $raw === null || $raw === false ) ? null : (int) $raw;

		if ( $secretariatId > 1 ) {
			if ( $stored === null ) {
				update_option( $key, 0, false );
				return 0;
			}
			return $stored;
		}

		$legacyRaw = get_option( self::SEQ_PREFIX . $type, null );
		$legacy    = ( $legacyRaw === null || $legacyRaw === false ) ? null : (int) $legacyRaw;
		$migrated  = get_option( 'persian_oa_number_year_migrated', [] );
		$done      = is_array( $migrated ) && ! empty( $migrated[ $type ] );
		$initial   = self::resolveInitialCounter( $stored, $legacy, $done );

		if ( $stored === null ) {
			update_option( $key, $initial, false );
			if ( ! $done && $legacy !== null ) {
				$migrated          = is_array( $migrated ) ? $migrated : [];
				$migrated[ $type ] = self::currentYear();
				update_option( 'persian_oa_number_year_migrated', $migrated, false );
			}
		}

		return (int) get_option( $key, 0 );
	}

	public static function format( string $type, int $sequence, int $secretariatId = 0 ): string {
		$resolved = self::resolvePattern( $type, $secretariatId );
		$pattern  = $resolved['pattern'];
		$code     = $resolved['code'];

		$now   = JalaliDate::toEnglishNumbers( JalaliDate::now( 'Y/m/d' ) );
		$parts = explode( '/', $now );
		$year  = $parts[0] ?? '';
		$month = isset( $parts[1] ) ? str_pad( $parts[1], 2, '0', STR_PAD_LEFT ) : '01';
		$day   = isset( $parts[2] ) ? str_pad( $parts[2], 2, '0', STR_PAD_LEFT ) : '01';

		return str_replace(
			[ '{code}', '{year}', '{month}', '{day}', '{number}' ],
			[ $code, $year, $month, $day, str_pad( (string) $sequence, 4, '0', STR_PAD_LEFT ) ],
			$pattern
		);
	}
}
