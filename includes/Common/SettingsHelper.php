<?php
/**
 * General and advanced plugin settings.
 *
 * @package PersianOfficeAutomation\Common
 */

namespace PersianOfficeAutomation\Common;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SettingsHelper {

	const GENERAL_KEY  = 'persian_oa_general_settings';
	const ADVANCED_KEY = 'persian_oa_advanced_settings';

	/**
	 * @return array<string, mixed>
	 */
	public static function getGeneral(): array {
		$defaults = [
			'org_name'            => get_bloginfo( 'name' ),
			'ui_language'         => 'fa',
			'email_notifications' => 1,
		];
		return array_merge( $defaults, (array) get_option( self::GENERAL_KEY, [] ) );
	}

	/**
	 * @param array<string, mixed> $settings Settings to persist.
	 */
	public static function saveGeneral( array $settings ): void {
		$current = self::getGeneral();
		update_option(
			self::GENERAL_KEY,
			[
				'org_name'            => sanitize_text_field( (string) ( $settings['org_name'] ?? $current['org_name'] ) ),
				'ui_language'         => in_array( ( $settings['ui_language'] ?? 'fa' ), [ 'fa', 'en' ], true ) ? $settings['ui_language'] : 'fa',
				'email_notifications' => ! empty( $settings['email_notifications'] ) ? 1 : 0,
			]
		);
	}

	public static function isEmailEnabled(): bool {
		return ! empty( self::getGeneral()['email_notifications'] );
	}

	public static function getOrgName(): string {
		$name = (string) ( self::getGeneral()['org_name'] ?? '' );
		return $name !== '' ? $name : (string) get_bloginfo( 'name' );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function getAdvanced(): array {
		$defaults = [
			'notification_retention_days' => 30,
			'allow_letter_comments'       => 1,
			'enable_recurrence'           => 1,
		];
		return array_merge( $defaults, (array) get_option( self::ADVANCED_KEY, [] ) );
	}

	/**
	 * @param array<string, mixed> $settings Settings to persist.
	 */
	public static function saveAdvanced( array $settings ): void {
		$days = isset( $settings['notification_retention_days'] ) ? (int) $settings['notification_retention_days'] : 30;
		if ( $days < 7 ) {
			$days = 7;
		}
		if ( $days > 365 ) {
			$days = 365;
		}
		update_option(
			self::ADVANCED_KEY,
			[
				'notification_retention_days' => $days,
				'allow_letter_comments'       => ! empty( $settings['allow_letter_comments'] ) ? 1 : 0,
				'enable_recurrence'           => ! empty( $settings['enable_recurrence'] ) ? 1 : 0,
			]
		);
	}

	public static function allowLetterComments(): bool {
		return ! empty( self::getAdvanced()['allow_letter_comments'] );
	}

	public static function recurrenceEnabled(): bool {
		return ! empty( self::getAdvanced()['enable_recurrence'] );
	}
}
