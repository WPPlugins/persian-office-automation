<?php
/**
 * Build authorized download URLs for plugin files.
 *
 * @package PersianOfficeAutomation
 */

namespace PersianOfficeAutomation\Common;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProtectedFileHelper {

	const ACTION = 'persian_oa_download';

	const KIND_LETTER       = 'letter';
	const KIND_TASK_COMMENT = 'task_comment';
	const KIND_LETTERHEAD   = 'letterhead';
	const KIND_ICON         = 'icon';

	/**
	 * @param string $kind One of the KIND_* constants.
	 * @param int    $id   Related record ID.
	 */
	public static function download_url( string $kind, int $id ): string {
		if ( $id <= 0 || ! self::is_valid_kind( $kind ) ) {
			return '';
		}

		return add_query_arg(
			[
				'action' => self::ACTION,
				'kind'   => $kind,
				'id'     => $id,
			],
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * @param string $kind Kind key.
	 */
	public static function is_valid_kind( string $kind ): bool {
		return in_array(
			$kind,
			[ self::KIND_LETTER, self::KIND_TASK_COMMENT, self::KIND_LETTERHEAD, self::KIND_ICON ],
			true
		);
	}
}
