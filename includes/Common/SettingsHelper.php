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

	/**
	 * @return array{enabled: int, webhook_url: string}
	 */
	public static function getSms(): array {
		$saved = (array) get_option( 'persian_oa_sms_settings', [] );
		$url   = isset( $saved['webhook_url'] ) ? esc_url_raw( (string) $saved['webhook_url'] ) : '';
		return [
			'enabled'     => ! empty( $saved['enabled'] ) ? 1 : 0,
			'webhook_url' => is_string( $url ) ? $url : '',
		];
	}

	public static function smsTokenIsSet(): bool {
		return (string) get_option( 'persian_oa_sms_token', '' ) !== '';
	}

	/** @var bool|null */
	private static $smsWebhookOk = null;

	public static function isSmsEnabled(): bool {
		$sms = self::getSms();
		if ( empty( $sms['enabled'] ) ) {
			return false;
		}
		if ( self::$smsWebhookOk === null ) {
			self::$smsWebhookOk = self::isSafeWebhook( $sms['webhook_url'] );
		}
		return self::$smsWebhookOk;
	}

	/**
	 * @return true|string True, or a Persian error message.
	 */
	public static function saveSms( bool $enabled, string $url, string $token ) {
		$url = esc_url_raw( trim( $url ) );
		if ( $enabled && ! self::isSafeWebhook( $url ) ) {
			return 'آدرس وب‌هوک پیامک باید https باشد و به یک میزبان عمومی اشاره کند.';
		}
		update_option(
			'persian_oa_sms_settings',
			[
				'enabled'     => $enabled ? 1 : 0,
				'webhook_url' => $url,
			],
			false
		);
		if ( $token !== '' ) {
			update_option( 'persian_oa_sms_token', sanitize_text_field( $token ), false );
		}
		return true;
	}

	public static function smsToken(): string {
		return (string) get_option( 'persian_oa_sms_token', '' );
	}

	public static function isSafeWebhook( string $url ): bool {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ( $parts['scheme'] ?? '' ) !== 'https' || empty( $parts['host'] ) ) {
			return false;
		}
		$host = strtolower( trim( (string) $parts['host'], '[]' ) );
		if ( $host === '' || $host === 'localhost' || substr( $host, -6 ) === '.local' || substr( $host, -9 ) === '.internal' ) {
			return false;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return (bool) filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}

		$ips = [];
		if ( function_exists( 'dns_get_record' ) ) {
			$records = @dns_get_record( $host, DNS_A | DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS lookup may warn on unreachable hosts.
			if ( is_array( $records ) ) {
				foreach ( $records as $record ) {
					if ( ! empty( $record['ip'] ) ) {
						$ips[] = (string) $record['ip'];
					}
					if ( ! empty( $record['ipv6'] ) ) {
						$ips[] = (string) $record['ipv6'];
					}
				}
			}
		}
		if ( empty( $ips ) ) {
			$resolved = gethostbyname( $host );
			if ( $resolved !== $host && filter_var( $resolved, FILTER_VALIDATE_IP ) ) {
				$ips[] = $resolved;
			}
		}
		if ( empty( $ips ) ) {
			return false;
		}
		foreach ( $ips as $ip ) {
			if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return false;
			}
		}
		return true;
	}
}
