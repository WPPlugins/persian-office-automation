<?php
/**
 * Validates and stores request file uploads in protected storage.
 *
 * Callers must verify the request nonce before using this service.
 *
 * @package PersianOfficeAutomation\Application\Services
 * phpcs:disable WordPress.Security.NonceVerification.Missing
 */

namespace PersianOfficeAutomation\Application\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AttachmentUploadService {

	const DEFAULT_TYPES = [ 'pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'zip', 'xls', 'xlsx' ];

	/**
	 * @return string[]
	 */
	public static function allowedExtensions(): array {
		$types = get_option( 'persian_oa_allowed_types', self::DEFAULT_TYPES );
		$types = is_array( $types ) && ! empty( $types ) ? $types : self::DEFAULT_TYPES;
		return array_values( array_unique( array_map( 'strtolower', array_map( 'strval', $types ) ) ) );
	}

	public static function maxBytes(): int {
		return max( 1, (int) get_option( 'persian_oa_max_upload_size', 10 ) ) * 1024 * 1024;
	}

	/**
	 * Value for an <input type="file" accept="..."> attribute.
	 */
	public static function acceptAttribute(): string {
		return implode( ',', array_map( static function ( $ext ) {
			return '.' . $ext;
		}, self::allowedExtensions() ) );
	}

	/**
	 * Store every file posted under $field (single or multiple input).
	 *
	 * @return array{attachments: array<int, array<string, mixed>>, error: string}
	 */
	public static function fromRequest( string $field, string $context ): array {
		$result = [ 'attachments' => [], 'error' => '' ];
		if ( empty( $_FILES[ $field ] ) || ! is_array( $_FILES[ $field ] ) ) {
			return $result;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized in normalizeFiles().
		foreach ( self::normalizeFiles( wp_unslash( $_FILES[ $field ] ) ) as $file ) {
			if ( $file['error'] === UPLOAD_ERR_NO_FILE ) {
				continue;
			}
			$stored = self::storeOne( $file, $context );
			if ( isset( $stored['error'] ) ) {
				self::deleteStoredFiles( $result['attachments'] );
				$result['attachments'] = [];
				$result['error']       = $stored['error'];
				return $result;
			}
			$result['attachments'][] = $stored;
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $file Normalized single file.
	 * @return array<string, mixed>
	 */
	private static function storeOne( array $file, string $context ): array {
		if ( $file['error'] !== UPLOAD_ERR_OK || $file['tmp_name'] === '' || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return [ 'error' => sprintf( 'بارگذاری فایل «%s» ناموفق بود.', $file['name'] ) ];
		}
		if ( $file['size'] > self::maxBytes() ) {
			return [ 'error' => sprintf( 'حجم فایل «%s» بیش از حد مجاز (%d مگابایت) است.', $file['name'], self::maxBytes() / 1048576 ) ];
		}

		$extensions = self::allowedExtensions();
		$ext        = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, $extensions, true ) ) {
			return [ 'error' => sprintf( 'نوع فایل «%s» مجاز نیست. فرمت‌های مجاز: %s', $file['name'], implode( ', ', $extensions ) ) ];
		}

		$upload = ( new ProtectedUploadService() )->handle_upload(
			$file,
			$context,
			[ 'mimes' => ProtectedUploadService::get_allowed_mime_types( $extensions ) ]
		);
		if ( isset( $upload['error'] ) ) {
			return [ 'error' => 'خطا در بارگذاری فایل: ' . $upload['error'] ];
		}

		return [
			'name' => $file['name'],
			'path' => (string) $upload['file'],
			'type' => isset( $upload['type'] ) ? (string) $upload['type'] : '',
			'size' => $file['size'],
		];
	}

	/**
	 * @param array<string, mixed> $raw $_FILES entry.
	 * @return array<int, array<string, mixed>>
	 */
	private static function normalizeFiles( array $raw ): array {
		$files = [];
		if ( isset( $raw['name'] ) && is_array( $raw['name'] ) ) {
			foreach ( array_keys( $raw['name'] ) as $i ) {
				$files[] = self::sanitizeFile(
					[
						'name'     => $raw['name'][ $i ] ?? '',
						'type'     => $raw['type'][ $i ] ?? '',
						'tmp_name' => $raw['tmp_name'][ $i ] ?? '',
						'error'    => $raw['error'][ $i ] ?? UPLOAD_ERR_NO_FILE,
						'size'     => $raw['size'][ $i ] ?? 0,
					]
				);
			}
			return $files;
		}
		return [ self::sanitizeFile( $raw ) ];
	}

	/**
	 * @param array<string, mixed> $file Raw single file.
	 * @return array<string, mixed>
	 */
	private static function sanitizeFile( array $file ): array {
		return [
			'name'     => sanitize_file_name( (string) ( $file['name'] ?? '' ) ),
			'type'     => sanitize_mime_type( (string) ( $file['type'] ?? '' ) ),
			'tmp_name' => (string) ( $file['tmp_name'] ?? '' ),
			'error'    => (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ),
			'size'     => (int) ( $file['size'] ?? 0 ),
		];
	}

	/**
	 * Remove a stored file if it lives inside the uploads tree.
	 */
	public static function deleteStoredFile( string $path ): void {
		$safe = ( new ProtectedUploadService() )->resolve_safe_path( $path );
		if ( $safe !== '' && is_file( $safe ) ) {
			wp_delete_file( $safe );
		}
	}

	/**
	 * Remove a batch of stored attachment arrays returned by fromRequest().
	 *
	 * @param array<int, array<string, mixed>> $attachments Stored attachment payloads.
	 */
	public static function deleteStoredFiles( array $attachments ): void {
		foreach ( $attachments as $item ) {
			if ( is_array( $item ) && ! empty( $item['path'] ) ) {
				self::deleteStoredFile( (string) $item['path'] );
			}
		}
	}
}
