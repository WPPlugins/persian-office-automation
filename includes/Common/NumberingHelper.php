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
	 * Next formatted number without consuming the sequence (form preview).
	 */
	public static function peekNumber( string $type ): string {
		$seq = (int) get_option( self::SEQ_PREFIX . $type, 0 ) + 1;
		return self::format( $type, $seq );
	}

	/**
	 * Increment sequence and return formatted number.
	 */
	public static function nextNumber( string $type ): string {
		$key = self::SEQ_PREFIX . $type;
		$seq = (int) get_option( $key, 0 ) + 1;
		update_option( $key, $seq, false );
		return self::format( $type, $seq );
	}

	/**
	 * Keep sequence at least as high as the numeric tail of a saved number.
	 */
	public static function syncSequence( string $type, string $number ): void {
		if ( preg_match( '/(\d+)\s*$/', $number, $matches ) ) {
			$n   = (int) $matches[1];
			$key = self::SEQ_PREFIX . $type;
			if ( $n > (int) get_option( $key, 0 ) ) {
				update_option( $key, $n, false );
			}
		}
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
