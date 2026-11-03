<?php
/**
 * Authorized download endpoint for plugin uploads.
 *
 * @package PersianOfficeAutomation
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\Services\FileAccessService;
use PersianOfficeAutomation\Common\ProtectedFileHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FileDownloadController {

	/**
	 * @var FileAccessService
	 */
	private $access;

	public function __construct() {
		$this->access = new FileAccessService();

		add_action( 'admin_post_' . ProtectedFileHelper::ACTION, [ $this, 'handle_download' ] );
		add_action( 'admin_post_nopriv_' . ProtectedFileHelper::ACTION, [ $this, 'handle_guest' ] );
		add_action( 'template_redirect', [ $this, 'block_direct_protected_url' ] );
	}

	/**
	 * Logged-in download.
	 */
	public function handle_download(): void {
		$kind  = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Auth is capability-based.
		$id    = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$index = isset( $_GET['index'] ) ? absint( wp_unslash( $_GET['index'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$this->access->serve( $kind, $id, $index );
	}

	/**
	 * Guests must sign in before any file is served.
	 */
	public function handle_guest(): void {
		auth_redirect();
		exit;
	}

	/**
	 * Fallback if a request for the private folder reaches WordPress.
	 */
	public function block_direct_protected_url(): void {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}

		$uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		if ( strpos( $uri, 'persian-oa-protected' ) === false ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			auth_redirect();
			exit;
		}

		wp_die(
			esc_html__( 'دسترسی مستقیم به این فایل مجاز نیست.', 'persian-office-automation' ),
			esc_html__( 'دسترسی غیرمجاز', 'persian-office-automation' ),
			[ 'response' => 403 ]
		);
	}
}
