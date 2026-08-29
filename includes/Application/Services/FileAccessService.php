<?php
/**
 * Authorize and stream plugin-owned files.
 *
 * @package PersianOfficeAutomation
 */

namespace PersianOfficeAutomation\Application\Services;

use PersianOfficeAutomation\Common\ProtectedFileHelper;
use PersianOfficeAutomation\Infrastructure\Repository\CorrespondenceRepository;
use PersianOfficeAutomation\Infrastructure\Repository\TaskRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FileAccessService {

	/**
	 * @var ProtectedUploadService
	 */
	private $uploads;

	/**
	 * @var CorrespondenceRepository
	 */
	private $letters;

	/**
	 * @var TaskRepository
	 */
	private $tasks;

	public function __construct() {
		$this->uploads = new ProtectedUploadService();
		$this->letters = new CorrespondenceRepository();
		$this->tasks   = new TaskRepository();
	}

	/**
	 * Stream a file after login and permission checks.
	 *
	 * @param string $kind Download kind.
	 * @param int    $id   Record ID.
	 */
	public function serve( string $kind, int $id ): void {
		if ( ! is_user_logged_in() ) {
			auth_redirect();
			exit;
		}

		if ( ! ProtectedFileHelper::is_valid_kind( $kind ) || $id <= 0 ) {
			$this->deny();
		}

		$user_id = get_current_user_id();
		$file    = null;

		switch ( $kind ) {
			case ProtectedFileHelper::KIND_LETTER:
				$file = $this->resolve_letter_attachment( $id, $user_id );
				break;
			case ProtectedFileHelper::KIND_TASK_COMMENT:
				$file = $this->resolve_task_comment( $id, $user_id );
				break;
			case ProtectedFileHelper::KIND_LETTERHEAD:
				$file = $this->resolve_letterhead_logo( $id );
				break;
			case ProtectedFileHelper::KIND_ICON:
				$file = $this->resolve_title_icon( $id );
				break;
		}

		if ( ! is_array( $file ) || empty( $file['path'] ) ) {
			$this->deny();
		}

		$this->stream( $file['path'], (string) $file['name'], ! empty( $file['inline'] ) );
	}

	/**
	 * @param int $user_id Current user.
	 * @param object $letter Correspondence entity.
	 */
	public function user_can_access_letter( $letter, int $user_id ): bool {
		if ( ! $letter || $user_id <= 0 ) {
			return false;
		}

		if ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'persian_oa_manage_all_letters' ) ) {
			return true;
		}

		if ( (int) $letter->getCreatedBy() === $user_id ) {
			return true;
		}

		if ( (int) $letter->getPrimaryRecipient() === $user_id ) {
			return true;
		}

		if ( $this->user_is_letter_participant( (int) $letter->getId(), $user_id ) ) {
			return true;
		}

		$type = $letter->getType();
		if ( in_array( $type, [ 'incoming', 'outgoing' ], true ) && user_can( $user_id, 'persian_oa_view_letter' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * @param object $task Task entity.
	 * @param int    $user_id Current user.
	 */
	public function user_can_access_task( $task, int $user_id ): bool {
		if ( ! $task || $user_id <= 0 ) {
			return false;
		}

		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		return (int) $task->getAssignedTo() === $user_id
			|| (int) $task->getAssignedBy() === $user_id;
	}

	/**
	 * @param int $attachment_id Attachment row ID.
	 * @param int $user_id Current user.
	 * @return array{path:string,name:string,inline:bool}|null
	 */
	private function resolve_letter_attachment( int $attachment_id, int $user_id ): ?array {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_attachments';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $attachment_id )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! $row ) {
			return null;
		}

		$letter = $this->letters->findById( (int) $row->correspondence_id );
		if ( ! $this->user_can_access_letter( $letter, $user_id ) ) {
			return null;
		}

		$path = $this->uploads->resolve_safe_path( (string) $row->file_path );
		if ( $path === '' ) {
			return null;
		}

		$name = ! empty( $row->file_name ) ? (string) $row->file_name : basename( $path );
		return [
			'path'   => $path,
			'name'   => $name,
			'inline' => $this->should_inline( $path, isset( $row->file_type ) ? (string) $row->file_type : '' ),
		];
	}

	/**
	 * @param int $comment_id Comment ID.
	 * @param int $user_id Current user.
	 * @return array{path:string,name:string,inline:bool}|null
	 */
	private function resolve_task_comment( int $comment_id, int $user_id ): ?array {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_task_comments';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $comment_id )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! $row || empty( $row->file_attachment ) ) {
			return null;
		}

		$task = $this->tasks->findById( (int) $row->task_id );
		if ( ! $this->user_can_access_task( $task, $user_id ) ) {
			return null;
		}

		$path = $this->uploads->resolve_safe_path( (string) $row->file_attachment );
		if ( $path === '' ) {
			return null;
		}

		return [
			'path'   => $path,
			'name'   => basename( $path ),
			'inline' => $this->should_inline( $path, '' ),
		];
	}

	/**
	 * @param int $attachment_id WP attachment ID.
	 * @return array{path:string,name:string,inline:bool}|null
	 */
	private function resolve_letterhead_logo( int $attachment_id ): ?array {
		if ( ! $this->is_known_letterhead_logo( $attachment_id ) ) {
			return null;
		}

		return $this->resolve_wp_attachment( $attachment_id );
	}

	/**
	 * @param int $attachment_id WP attachment ID.
	 * @return array{path:string,name:string,inline:bool}|null
	 */
	private function resolve_title_icon( int $attachment_id ): ?array {
		$stored = (int) get_option( 'persian_oa_title_icon_attachment_id', 0 );
		if ( $stored !== $attachment_id ) {
			return null;
		}

		return $this->resolve_wp_attachment( $attachment_id );
	}

	/**
	 * @param int $attachment_id WP attachment ID.
	 * @return array{path:string,name:string,inline:bool}|null
	 */
	private function resolve_wp_attachment( int $attachment_id ): ?array {
		$file = get_attached_file( $attachment_id );
		if ( ! $file ) {
			return null;
		}

		$path = $this->uploads->resolve_safe_path( $file );
		if ( $path === '' ) {
			return null;
		}

		return [
			'path'   => $path,
			'name'   => basename( $path ),
			'inline' => true,
		];
	}

	/**
	 * @param int $attachment_id WP attachment ID.
	 */
	private function is_known_letterhead_logo( int $attachment_id ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_letterheads';
		if ( ! $this->table_exists( $table ) ) {
			return false;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$found = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$table} WHERE logo_attachment_id = %d LIMIT 1",
				$attachment_id
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return $found === 1;
	}

	/**
	 * @param int $letter_id Correspondence ID.
	 * @param int $user_id Current user.
	 */
	private function user_is_letter_participant( int $letter_id, int $user_id ): bool {
		global $wpdb;

		$cc_table = $wpdb->prefix . 'persian_oa_cc_recipients';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$is_cc = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$cc_table} WHERE correspondence_id = %d AND user_id = %d LIMIT 1",
				$letter_id,
				$user_id
			)
		);
		if ( $is_cc ) {
			return true;
		}

		$ref_table = $wpdb->prefix . 'persian_oa_referrals';
		if ( ! $this->table_exists( $ref_table ) ) {
			return false;
		}

		$is_ref = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$ref_table} WHERE correspondence_id = %d AND (to_user = %d OR from_user = %d) LIMIT 1",
				$letter_id,
				$user_id,
				$user_id
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return $is_ref === 1;
	}

	/**
	 * @param string $path Absolute path.
	 * @param string $hint Stored MIME hint.
	 */
	private function should_inline( string $path, string $hint ): bool {
		$mime = $this->detect_mime( $path, $hint );
		return (bool) preg_match( '#^(image/|application/pdf)#', $mime );
	}

	/**
	 * @param string $path Absolute path.
	 * @param string $hint Stored MIME hint.
	 */
	private function detect_mime( string $path, string $hint ): string {
		$hint = strtolower( trim( $hint ) );
		if ( $hint !== '' && strpos( $hint, '/' ) !== false ) {
			return $hint;
		}

		$check = wp_check_filetype( $path );
		if ( ! empty( $check['type'] ) ) {
			return (string) $check['type'];
		}

		if ( function_exists( 'mime_content_type' ) ) {
			$detected = mime_content_type( $path );
			if ( is_string( $detected ) && $detected !== '' ) {
				return $detected;
			}
		}

		return 'application/octet-stream';
	}

	/**
	 * @param string $path Absolute path.
	 * @param string $download_name Display filename.
	 * @param bool   $inline Preview in browser when safe.
	 */
	private function stream( string $path, string $download_name, bool $inline ): void {
		$mime     = $this->detect_mime( $path, '' );
		$filename = $download_name !== '' ? $download_name : basename( $path );
		$ascii    = sanitize_file_name( $filename );
		if ( $ascii === '' ) {
			$ascii = 'download';
		}

		$disposition = $inline ? 'inline' : 'attachment';

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: ' . $disposition . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode( $filename ) );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate' );
		header( 'Pragma: no-cache' );

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Authorized binary download.
		readfile( $path );
		exit;
	}

	/**
	 * @param string $table Full table name.
	 */
	private function table_exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		return $found === $table;
	}

	private function deny(): void {
		wp_die(
			esc_html__( 'شما مجوز دسترسی به این فایل را ندارید.', 'persian-office-automation' ),
			esc_html__( 'دسترسی غیرمجاز', 'persian-office-automation' ),
			[ 'response' => 403 ]
		);
	}
}
