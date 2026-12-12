<?php
/**
 * Private upload storage under wp-content/uploads (direct HTTP denied).
 *
 * @package PersianOfficeAutomation
 */

namespace PersianOfficeAutomation\Application\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProtectedUploadService {

	const FOLDER = 'persian-oa-protected';

	const CONTEXT_LETTERS     = 'letters';
	const CONTEXT_TASKS       = 'tasks';
	const CONTEXT_LETTERHEADS = 'letterheads';
	const CONTEXT_ICONS       = 'icons';
	const CONTEXT_REQUESTS    = 'requests';

	const MIGRATION_OPTION = 'persian_oa_protected_uploads_migrated';

	/**
	 * Register upload-dir rewrite for WP media requests flagged as protected.
	 */
	public static function register_hooks(): void {
		add_filter( 'upload_dir', [ self::class, 'filter_upload_dir_from_request' ] );
		add_action( 'init', [ self::class, 'ensure_runtime_protection' ], 5 );
	}

	/**
	 * Keep deny files in place and migrate legacy public files once.
	 */
	public static function ensure_runtime_protection(): void {
		if ( get_option( self::MIGRATION_OPTION ) === '1' ) {
			return;
		}
		$service = new self();
		$service->ensure_protected_directory();
		$service->maybe_migrate_existing_files();
	}

	/**
	 * Create deny rules and migrate legacy public files (activation / upgrade).
	 */
	public static function bootstrap(): void {
		self::ensure_runtime_protection();
	}

	/**
	 * @param array<string, mixed> $uploads WordPress upload_dir array.
	 * @return array<string, mixed>
	 */
	public static function filter_upload_dir_from_request( array $uploads ): array {
		if ( empty( $_REQUEST['persian_oa_protected'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing flag only.
			return $uploads;
		}

		if ( ! is_user_logged_in() || ! current_user_can( 'persian_oa_access' ) ) {
			return $uploads;
		}

		$context = sanitize_key( wp_unslash( (string) $_REQUEST['persian_oa_protected'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! self::is_valid_context( $context ) ) {
			return $uploads;
		}

		return self::map_upload_dir( $uploads, $context );
	}

	/**
	 * @param string $context Storage context.
	 */
	public static function is_valid_context( string $context ): bool {
		return in_array(
			$context,
			[ self::CONTEXT_LETTERS, self::CONTEXT_TASKS, self::CONTEXT_LETTERHEADS, self::CONTEXT_ICONS, self::CONTEXT_REQUESTS ],
			true
		);
	}

	/**
	 * @param array<string, mixed> $uploads WordPress upload_dir array.
	 * @param string               $context Storage context.
	 * @return array<string, mixed>
	 */
	public static function map_upload_dir( array $uploads, string $context ): array {
		$subdir             = '/' . self::FOLDER . '/' . $context . ( isset( $uploads['subdir'] ) ? $uploads['subdir'] : '' );
		$uploads['subdir']  = $subdir;
		$uploads['path']    = $uploads['basedir'] . $subdir;
		$uploads['url']     = $uploads['baseurl'] . $subdir;
		return $uploads;
	}

	/**
	 * @param string[] $extensions Allowed extensions.
	 * @return array<string, string>
	 */
	public static function get_allowed_mime_types( $extensions ): array {
		$mime_map = [
			'pdf'  => 'application/pdf',
			'doc'  => 'application/msword',
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xls'  => 'application/vnd.ms-excel',
			'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'gif'  => 'image/gif',
			'webp' => 'image/webp',
			'svg'  => 'image/svg+xml',
			'zip'  => 'application/zip',
		];

		$allowed = [];
		foreach ( (array) $extensions as $ext ) {
			$ext = strtolower( (string) $ext );
			if ( isset( $mime_map[ $ext ] ) ) {
				$allowed[ $ext ] = $mime_map[ $ext ];
			}
		}

		return $allowed;
	}

	/**
	 * Create the private tree and write server deny rules.
	 */
	public function ensure_protected_directory(): void {
		$root = $this->get_protected_root();
		if ( $root === '' ) {
			return;
		}

		if ( ! is_dir( $root ) ) {
			wp_mkdir_p( $root );
		}

		foreach ( [ self::CONTEXT_LETTERS, self::CONTEXT_TASKS, self::CONTEXT_LETTERHEADS, self::CONTEXT_ICONS, self::CONTEXT_REQUESTS ] as $context ) {
			$dir = $root . '/' . $context;
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
			$this->write_protection_files( $dir );
		}

		$this->write_protection_files( $root );
	}

	/**
	 * @param array<string, mixed> $file     $_FILES-style array.
	 * @param string               $context  Storage context.
	 * @param array<string, mixed> $overrides wp_handle_upload overrides.
	 * @return array<string, mixed>
	 */
	public function handle_upload( array $file, string $context, array $overrides = [] ): array {
		if ( ! self::is_valid_context( $context ) ) {
			return [ 'error' => 'Invalid upload context.' ];
		}

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$this->ensure_protected_directory();

		$overrides['test_form'] = false;

		return $this->with_protected_dir(
			$context,
			static function () use ( $file, $overrides ) {
				return wp_handle_upload( $file, $overrides );
			}
		);
	}

	/**
	 * @param string   $context  Storage context.
	 * @param callable $callback Work to run with upload_dir remapped.
	 * @return mixed
	 */
	public function with_protected_dir( string $context, callable $callback ) {
		if ( ! self::is_valid_context( $context ) ) {
			return $callback();
		}

		$this->ensure_protected_directory();

		$filter = static function ( array $uploads ) use ( $context ): array {
			return self::map_upload_dir( $uploads, $context );
		};

		add_filter( 'upload_dir', $filter );
		try {
			return $callback();
		} finally {
			remove_filter( 'upload_dir', $filter );
		}
	}

	/**
	 * Move a public uploads file/URL into the private tree. Returns the new absolute path or empty string.
	 *
	 * @param string $stored URL or filesystem path.
	 * @param string $context Storage context.
	 */
	public function import_to_protected( string $stored, string $context ): string {
		$path = $this->stored_value_to_path( $stored );
		if ( $path === '' || ! $this->is_safe_uploads_path( $path ) ) {
			return '';
		}

		if ( $this->is_protected_path( $path ) ) {
			return $path;
		}

		$moved = $this->move_to_protected( $path, $context );
		return $moved !== '' ? $moved : $path;
	}

	/**
	 * Convert a stored path or public URL to a local filesystem path.
	 *
	 * @param string $stored Path or URL.
	 */
	public function stored_value_to_path( string $stored ): string {
		$stored = trim( $stored );
		if ( $stored === '' ) {
			return '';
		}

		if ( preg_match( '#^https?://#i', $stored ) ) {
			return $this->url_to_path( $stored );
		}

		return $stored;
	}

	/**
	 * @param string $path Absolute path.
	 */
	public function is_protected_path( string $path ): bool {
		$normalized = rtrim( $this->normalize_path( $path ), '/' );
		$root       = rtrim( $this->normalize_path( $this->get_protected_root() ), '/' );
		return $normalized !== '' && $root !== '' && ( $normalized === $root || strpos( $normalized, $root . '/' ) === 0 );
	}

	/**
	 * True when the path is a real file inside the WordPress uploads directory.
	 *
	 * @param string $path Absolute path.
	 */
	public function is_safe_uploads_path( string $path ): bool {
		$real = realpath( $path );
		$base = realpath( $this->get_uploads_basedir() );
		if ( ! $real || ! $base || ! is_file( $real ) ) {
			return false;
		}

		$real = rtrim( $this->normalize_path( $real ), '/' );
		$base = rtrim( $this->normalize_path( $base ), '/' );
		return strpos( $real, $base . '/' ) === 0;
	}

	/**
	 * @param string $path Candidate path.
	 */
	public function resolve_safe_path( string $path ): string {
		$path = $this->stored_value_to_path( $path );
		if ( $path === '' || ! $this->is_safe_uploads_path( $path ) ) {
			return '';
		}

		$real = realpath( $path );
		return $real ? $real : '';
	}

	/**
	 * Move existing plugin files out of the public YYYY/MM tree (once).
	 */
	public function maybe_migrate_existing_files(): void {
		if ( get_option( self::MIGRATION_OPTION ) === '1' ) {
			return;
		}

		$this->ensure_protected_directory();
		$this->migrate_letter_attachments();
		$this->migrate_task_comment_files();
		$this->migrate_letterhead_logos();
		$this->migrate_title_icon();

		update_option( self::MIGRATION_OPTION, '1', false );
	}

	/**
	 * @return string Absolute path of the private root, or empty.
	 */
	public function get_protected_root(): string {
		$base = $this->get_uploads_basedir();
		return $base !== '' ? $base . '/' . self::FOLDER : '';
	}

	/**
	 * @return string Uploads basedir.
	 */
	private function get_uploads_basedir(): string {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}
		return (string) $uploads['basedir'];
	}

	/**
	 * @param string $url Public uploads URL.
	 */
	private function url_to_path( string $url ): string {
		$uploads = wp_upload_dir();
		$baseurl = isset( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : '';
		$basedir = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
		if ( $baseurl === '' || $basedir === '' ) {
			return '';
		}

		$normalized_url  = strtok( $url, '?' );
		$normalized_base = untrailingslashit( $baseurl );
		if ( $normalized_url && strpos( $normalized_url, $normalized_base ) === 0 ) {
			$relative = substr( $normalized_url, strlen( $normalized_base ) );
			return $basedir . str_replace( '/', DIRECTORY_SEPARATOR, $relative );
		}

		$attachment_id = attachment_url_to_postid( $url );
		if ( $attachment_id ) {
			$file = get_attached_file( $attachment_id );
			return $file ? (string) $file : '';
		}

		return '';
	}

	/**
	 * @param string $source Absolute source path.
	 * @param string $context Storage context.
	 */
	private function move_to_protected( string $source, string $context ): string {
		if ( ! self::is_valid_context( $context ) ) {
			return '';
		}

		$dest_dir = $this->get_protected_root() . '/' . $context . '/' . gmdate( 'Y' ) . '/' . gmdate( 'm' );
		if ( ! wp_mkdir_p( $dest_dir ) ) {
			return '';
		}

		$filename = wp_unique_filename( $dest_dir, basename( $source ) );
		$dest     = $dest_dir . '/' . $filename;

		$filesystem = $this->filesystem();
		if ( $filesystem && $filesystem->move( $source, $dest, true ) ) {
			return $dest;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Used only when WP_Filesystem::move() cannot connect.
		$moved = @rename( $source, $dest );
		if ( ! $moved && @copy( $source, $dest ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Used only when WP_Filesystem::move() cannot connect.
			$moved = @unlink( $source );
		}

		return $moved ? $dest : '';
	}

	private function migrate_letter_attachments(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_attachments';
		if ( ! $this->table_exists( $table ) ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( "SELECT id, file_path FROM {$table}" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			$new_path = $this->import_to_protected( (string) $row->file_path, self::CONTEXT_LETTERS );
			if ( $new_path === '' || $new_path === $row->file_path ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->update( $table, [ 'file_path' => $new_path ], [ 'id' => (int) $row->id ], [ '%s' ], [ '%d' ] );
		}
	}

	private function migrate_task_comment_files(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_task_comments';
		if ( ! $this->table_exists( $table ) ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( "SELECT id, file_attachment FROM {$table} WHERE file_attachment IS NOT NULL AND file_attachment != ''" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			$new_path = $this->import_to_protected( (string) $row->file_attachment, self::CONTEXT_TASKS );
			if ( $new_path === '' || $new_path === $row->file_attachment ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->update( $table, [ 'file_attachment' => $new_path ], [ 'id' => (int) $row->id ], [ '%s' ], [ '%d' ] );
		}
	}

	private function migrate_letterhead_logos(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_letterheads';
		if ( ! $this->table_exists( $table ) ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$ids = $wpdb->get_col( "SELECT logo_attachment_id FROM {$table} WHERE logo_attachment_id IS NOT NULL AND logo_attachment_id > 0" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if ( ! is_array( $ids ) ) {
			return;
		}

		foreach ( $ids as $attachment_id ) {
			$this->relocate_wp_attachment( (int) $attachment_id, self::CONTEXT_LETTERHEADS );
		}
	}

	private function migrate_title_icon(): void {
		$attachment_id = (int) get_option( 'persian_oa_title_icon_attachment_id', 0 );
		if ( $attachment_id > 0 ) {
			$this->relocate_wp_attachment( $attachment_id, self::CONTEXT_ICONS );
		}
	}

	/**
	 * @param int    $attachment_id WP attachment ID.
	 * @param string $context       Storage context.
	 */
	private function relocate_wp_attachment( int $attachment_id, string $context ): void {
		if ( ! function_exists( 'update_attached_file' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$file = get_attached_file( $attachment_id );
		if ( ! $file || $this->is_protected_path( $file ) ) {
			return;
		}

		$meta     = wp_get_attachment_metadata( $attachment_id );
		$source_dir = dirname( $file );
		$moved    = $this->import_to_protected( $file, $context );
		if ( $moved === '' ) {
			return;
		}

		update_attached_file( $attachment_id, $moved );

		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size ) {
				if ( empty( $size['file'] ) ) {
					continue;
				}
				$thumb = $source_dir . '/' . $size['file'];
				if ( is_file( $thumb ) ) {
					$this->import_to_protected( $thumb, $context );
				}
			}
			$meta['file'] = _wp_relative_upload_path( $moved );
			wp_update_attachment_metadata( $attachment_id, $meta );
		}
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

	/**
	 * @param string $directory Directory to protect.
	 */
	private function write_protection_files( string $directory ): void {
		if ( ! is_dir( $directory ) ) {
			return;
		}

		$htaccess = $directory . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			$rules  = "# Persian Office Automation — deny public access\n";
			$rules .= "<IfModule mod_authz_core.c>\n";
			$rules .= "    Require all denied\n";
			$rules .= "</IfModule>\n";
			$rules .= "<IfModule !mod_authz_core.c>\n";
			$rules .= "    Order deny,allow\n";
			$rules .= "    Deny from all\n";
			$rules .= "</IfModule>\n";
			$rules .= "Options -Indexes\n";
			$this->write_file( $htaccess, $rules );
		}

		$index = $directory . '/index.php';
		if ( ! file_exists( $index ) ) {
			$this->write_file( $index, "<?php\n// Silence is golden.\n" );
		}

		$webconfig = $directory . '/web.config';
		if ( ! file_exists( $webconfig ) ) {
			$xml  = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
			$xml .= "<configuration>\n";
			$xml .= "  <system.webServer>\n";
			$xml .= "    <security>\n";
			$xml .= "      <authorization>\n";
			$xml .= "        <remove users=\"*\" roles=\"\" verbs=\"\" />\n";
			$xml .= "        <add accessType=\"Deny\" users=\"*\" />\n";
			$xml .= "      </authorization>\n";
			$xml .= "    </security>\n";
			$xml .= "  </system.webServer>\n";
			$xml .= "</configuration>\n";
			$this->write_file( $webconfig, $xml );
		}
	}

	/**
	 * Direct WordPress filesystem, when the host allows it.
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	private function filesystem() {
		global $wp_filesystem;

		if ( $wp_filesystem instanceof \WP_Filesystem_Base ) {
			return $wp_filesystem;
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! WP_Filesystem() ) {
			return null;
		}

		global $wp_filesystem;

		return $wp_filesystem instanceof \WP_Filesystem_Base ? $wp_filesystem : null;
	}

	/**
	 * @param string $path Destination file.
	 * @param string $contents File contents.
	 */
	private function write_file( string $path, string $contents ): void {
		$filesystem = $this->filesystem();
		if ( $filesystem && $filesystem->put_contents( $path, $contents, FS_CHMOD_FILE ) ) {
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Used only when the direct filesystem API is unavailable.
		file_put_contents( $path, $contents );
	}

	/**
	 * @param string $path Path to normalize.
	 */
	private function normalize_path( string $path ): string {
		return strtolower( str_replace( '\\', '/', $path ) );
	}
}
