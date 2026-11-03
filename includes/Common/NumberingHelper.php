<?php
/**
 * Letter numbering formats and sequences.
 *
 * @package PersianOfficeAutomation\Common
 */

namespace PersianOfficeAutomation\Common;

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

	public static function sequenceOptionKey( string $type, string $year ): string {
		return self::SEQ_PREFIX . sanitize_key( $type ) . '_' . preg_replace( '/\D/', '', $year );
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
	 * Next formatted number without consuming the sequence (form preview).
	 */
	public static function peekNumber( string $type ): string {
		return self::format( $type, self::readCounter( $type ) + 1 );
	}

	/**
	 * Increment sequence and return formatted number.
	 */
	public static function nextNumber( string $type ): string {
		$seq = self::readCounter( $type ) + 1;
		update_option( self::yearKey( $type ), $seq, false );
		return self::format( $type, $seq );
	}

	/**
	 * Keep sequence at least as high as the numeric tail of a saved number.
	 */
	public static function syncSequence( string $type, string $number ): void {
		if ( preg_match( '/(\d+)\s*$/', $number, $matches ) ) {
			$n   = (int) $matches[1];
			$key = self::yearKey( $type );
			if ( $n > (int) get_option( $key, 0 ) ) {
				update_option( $key, $n, false );
			}
		}
	}

	private static function yearKey( string $type ): string {
		return self::sequenceOptionKey( $type, self::currentYear() );
	}

	private static function readCounter( string $type ): int {
		$key       = self::yearKey( $type );
		$raw       = get_option( $key, null );
		$stored    = ( $raw === null || $raw === false ) ? null : (int) $raw;
		$legacyRaw = get_option( self::SEQ_PREFIX . $type, null );
		$legacy    = ( $legacyRaw === null || $legacyRaw === false ) ? null : (int) $legacyRaw;
		$migrated  = get_option( 'persian_oa_number_year_migrated', [] );
		$done      = is_array( $migrated ) && ! empty( $migrated[ $type ] );
		$initial   = self::resolveInitialCounter( $stored, $legacy, $done );

		if ( $stored === null ) {
			update_option( $key, $initial, false );
			if ( ! $done && $legacy !== null ) {
				$migrated            = is_array( $migrated ) ? $migrated : [];
				$migrated[ $type ]   = self::currentYear();
				update_option( 'persian_oa_number_year_migrated', $migrated, false );
			}
		}

		return (int) get_option( $key, 0 );
	}

	public static function format( string $type, int $sequence ): string {
		$formats = self::getFormats();
		$pattern = $formats[ $type ] ?? ( self::defaults()[ $type ] ?? '{year}/{number}' );

		$now = JalaliDate::toEnglishNumbers( JalaliDate::now( 'Y/m/d' ) );
		$parts = explode( '/', $now );
		$year  = $parts[0] ?? '';
		$month = isset( $parts[1] ) ? str_pad( $parts[1], 2, '0', STR_PAD_LEFT ) : '01';
		$day   = isset( $parts[2] ) ? str_pad( $parts[2], 2, '0', STR_PAD_LEFT ) : '01';

		return str_replace(
			[ '{year}', '{month}', '{day}', '{number}' ],
			[ $year, $month, $day, str_pad( (string) $sequence, 4, '0', STR_PAD_LEFT ) ],
			$pattern
		);
	}
}
