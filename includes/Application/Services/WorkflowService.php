<?php
/**
 * Business-process request workflow engine.
 *
 * @package PersianOfficeAutomation\Application\Services
 * @phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * @phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * @phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 * @phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
 */

namespace PersianOfficeAutomation\Application\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WorkflowService {

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function getDefinitions( bool $active_only = false ): array {
		$defs = get_option( 'persian_oa_workflow_definitions', [] );
		if ( ! is_array( $defs ) ) {
			return [];
		}
		if ( $active_only ) {
			$defs = array_values(
				array_filter(
					$defs,
					static function ( $def ) {
						return ! empty( $def['is_active'] );
					}
				)
			);
		}
		return $defs;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function getDefinition( string $id ) {
		foreach ( self::getDefinitions() as $def ) {
			if ( ( $def['id'] ?? '' ) === $id ) {
				return $def;
			}
		}
		return null;
	}

	/**
	 * @param array<string, mixed> $data Request payload.
	 * @return array<string, mixed>
	 */
	public static function createRequest( string $workflow_id, array $data ): array {
		$wf = self::getDefinition( $workflow_id );
		if ( ! $wf || empty( $wf['is_active'] ) ) {
			return [ 'success' => false, 'message' => 'فرآیند یافت نشد یا غیرفعال است.' ];
		}
		$steps = isset( $wf['steps'] ) && is_array( $wf['steps'] ) ? $wf['steps'] : [];
		if ( empty( $steps ) ) {
			return [ 'success' => false, 'message' => 'این فرآیند مرحله‌ای برای تأیید ندارد.' ];
		}

		$title = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
		if ( $title === '' ) {
			$title = (string) ( $wf['name'] ?? 'درخواست' );
		}

		$attachments = isset( $data['attachments'] ) && is_array( $data['attachments'] ) ? $data['attachments'] : [];
		$requester = get_current_user_id();
		$approver  = self::resolveApprover( $steps[0], $requester );
		if ( ! $approver ) {
			return [ 'success' => false, 'message' => 'تأییدکننده‌ای برای مرحله اول پیدا نشد. چارت سازمانی یا نقش را بررسی کنید.' ];
		}

		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_requests';
		$ok    = $wpdb->insert(
			$table,
			[
				'type'             => sanitize_key( $workflow_id ),
				'title'            => $title,
				'description'      => wp_kses_post( (string) ( $data['description'] ?? '' ) ),
				'requester_id'     => $requester,
				'status'           => 'pending',
				'amount'           => isset( $data['amount'] ) && $data['amount'] !== '' ? (float) $data['amount'] : null,
				'from_date'        => ! empty( $data['from_date'] ) ? sanitize_text_field( (string) $data['from_date'] ) : null,
				'to_date'          => ! empty( $data['to_date'] ) ? sanitize_text_field( (string) $data['to_date'] ) : null,
				'workflow_step'    => 1,
				'current_approver' => $approver,
				'attachments'      => $attachments ? wp_json_encode( $attachments ) : null,
				'created_at'       => current_time( 'mysql' ),
				'updated_at'       => current_time( 'mysql' ),
			]
		);

		if ( ! $ok ) {
			return [ 'success' => false, 'message' => 'خطا در ثبت درخواست.' ];
		}

		$request_id = (int) $wpdb->insert_id;
		self::insertApproval( $request_id, 1, $approver );

		$requester_user = get_userdata( $requester );
		NotificationService::create(
			$approver,
			NotificationService::TYPE_REQUEST,
			'درخواست جدید برای تأیید',
			( $requester_user ? $requester_user->display_name : 'کاربر' ) . ' درخواست «' . $title . '» را ثبت کرد.',
			'admin.php?page=persian-oa-requests&action=view&id=' . $request_id
		);

		return [ 'success' => true, 'id' => $request_id, 'message' => 'درخواست ثبت و برای تأیید ارسال شد.' ];
	}

	/**
	 * @param array<string, mixed> $step Workflow step.
	 */
	public static function resolveApprover( array $step, int $requester_id ): int {
		$type       = isset( $step['type'] ) ? (string) $step['type'] : 'role';
		$value      = isset( $step['value'] ) ? (string) $step['value'] : '';
		$settings   = get_option( 'persian_oa_workflow_general_settings', [] );
		$allow_self = ! empty( $settings['allow_self_approval'] );

		if ( $type === 'user' ) {
			$uid = (int) $value;
			if ( $uid <= 0 || ! get_userdata( $uid ) ) {
				return self::firstAdminId();
			}
			if ( ! $allow_self && $uid === $requester_id ) {
				$manager = OrgChartService::getManagerId( $uid );
				return $manager > 0 ? $manager : self::firstAdminId();
			}
			return $uid;
		}

		if ( $type === 'manager' || $type === 'direct_manager' ) {
			$manager = OrgChartService::getManagerId( $requester_id );
			if ( $manager > 0 && ( $allow_self || $manager !== $requester_id ) ) {
				return $manager;
			}
			return self::firstAdminId();
		}

		$users = get_users(
			[
				'role'   => sanitize_key( $value ),
				'fields' => 'ID',
				'number' => 30,
			]
		);
		foreach ( $users as $uid ) {
			$uid = (int) $uid;
			if ( $uid > 0 && ( $allow_self || $uid !== $requester_id ) ) {
				return $uid;
			}
		}

		return self::firstAdminId();
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function decide( int $request_id, string $decision, string $comments ): array {
		$request = self::getRequest( $request_id );
		if ( ! $request ) {
			return [ 'success' => false, 'message' => 'درخواست یافت نشد.' ];
		}
		$user_id = get_current_user_id();
		if ( ! user_can( $user_id, 'persian_oa_access' ) && ! user_can( $user_id, 'manage_options' ) ) {
			return [ 'success' => false, 'message' => 'شما مجوز دسترسی به این بخش را ندارید.' ];
		}
		if ( (int) $request->current_approver !== $user_id && ! user_can( $user_id, 'persian_oa_manage_workflows' ) && ! user_can( $user_id, 'manage_options' ) ) {
			return [ 'success' => false, 'message' => 'شما تأییدکننده این مرحله نیستید.' ];
		}
		if ( $request->status !== 'pending' ) {
			return [ 'success' => false, 'message' => 'این درخواست دیگر در انتظار تأیید نیست.' ];
		}

		$wf    = self::getDefinition( (string) $request->type );
		$steps = $wf && isset( $wf['steps'] ) && is_array( $wf['steps'] ) ? $wf['steps'] : [];
		$step  = (int) $request->workflow_step;

		global $wpdb;
		$approvals = $wpdb->prefix . 'persian_oa_workflow_approvals';
		$requests  = $wpdb->prefix . 'persian_oa_requests';

		$wpdb->update(
			$approvals,
			[
				'status'      => $decision === 'approved' ? 'approved' : ( $decision === 'returned' ? 'returned' : 'rejected' ),
				'comments'    => sanitize_textarea_field( $comments ),
				'approved_at' => current_time( 'mysql' ),
			],
			[
				'request_id'  => $request_id,
				'step_number' => $step,
				'approver_id' => (int) $request->current_approver,
			]
		);

		$link = 'admin.php?page=persian-oa-requests&action=view&id=' . $request_id;

		if ( $decision === 'returned' ) {
			if ( $step <= 1 ) {
				$wpdb->update(
					$requests,
					[
						'status'           => 'returned',
						'current_approver' => 0,
						'updated_at'       => current_time( 'mysql' ),
					],
					[ 'id' => $request_id ]
				);
				NotificationService::create(
					(int) $request->requester_id,
					NotificationService::TYPE_REJECTED,
					'درخواست برای اصلاح برگشت',
					'درخواست «' . $request->title . '» به شما برگشت داده شد.',
					$link
				);
				return [ 'success' => true, 'message' => 'درخواست به ثبت‌کننده برگشت داده شد.' ];
			}
			$prev_step     = $step - 1;
			$prev_approver = self::resolveApprover( $steps[ $prev_step - 1 ], (int) $request->requester_id );
			self::insertApproval( $request_id, $prev_step, $prev_approver );
			$wpdb->update(
				$requests,
				[
					'workflow_step'    => $prev_step,
					'current_approver' => $prev_approver,
					'updated_at'       => current_time( 'mysql' ),
				],
				[ 'id' => $request_id ]
			);
			NotificationService::create(
				$prev_approver,
				NotificationService::TYPE_REQUEST,
				'درخواست به مرحله قبل برگشت',
				'درخواست «' . $request->title . '» برای بررسی دوباره نزد شماست.',
				$link
			);
			return [ 'success' => true, 'message' => 'درخواست به مرحله قبل برگشت.' ];
		}

		if ( $decision !== 'approved' ) {
			$wpdb->update(
				$requests,
				[
					'status'           => 'rejected',
					'current_approver' => 0,
					'updated_at'       => current_time( 'mysql' ),
				],
				[ 'id' => $request_id ]
			);
			NotificationService::create(
				(int) $request->requester_id,
				NotificationService::TYPE_REJECTED,
				'درخواست رد شد',
				'درخواست «' . $request->title . '» رد شد.',
				$link
			);
			return [ 'success' => true, 'message' => 'درخواست رد شد.' ];
		}

		if ( $step >= count( $steps ) ) {
			$wpdb->update(
				$requests,
				[
					'status'           => 'approved',
					'current_approver' => 0,
					'updated_at'       => current_time( 'mysql' ),
				],
				[ 'id' => $request_id ]
			);
			NotificationService::create(
				(int) $request->requester_id,
				NotificationService::TYPE_APPROVED,
				'درخواست تأیید شد',
				'درخواست «' . $request->title . '» به‌طور کامل تأیید شد.',
				$link
			);
			return [ 'success' => true, 'message' => 'درخواست به‌طور کامل تأیید شد.' ];
		}

		$next_step     = $step + 1;
		$next_approver = self::resolveApprover( $steps[ $next_step - 1 ], (int) $request->requester_id );
		self::insertApproval( $request_id, $next_step, $next_approver );
		$wpdb->update(
			$requests,
			[
				'workflow_step'    => $next_step,
				'current_approver' => $next_approver,
				'updated_at'       => current_time( 'mysql' ),
			],
			[ 'id' => $request_id ]
		);

		NotificationService::create(
			$next_approver,
			NotificationService::TYPE_REQUEST,
			'درخواست در انتظار تأیید شما',
			'درخواست «' . $request->title . '» به مرحله بعد رسید.',
			$link
		);

		return [ 'success' => true, 'message' => 'مرحله تأیید شد و به مرحله بعد رفت.' ];
	}

	/**
	 * @return object|null
	 */
	public static function getRequest( int $id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_requests';
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
		return $row ?: null;
	}

	/**
	 * @return array<int, object>
	 */
	public static function getApprovals( int $request_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_workflow_approvals';
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE request_id = %d ORDER BY step_number ASC, id ASC", $request_id )
		);
		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * @return array<int, object>
	 */
	public static function getMyRequests( int $user_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_requests';
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE requester_id = %d ORDER BY created_at DESC LIMIT 100", $user_id )
		);
		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * @return array<int, object>
	 */
	public static function getPendingForUser( int $user_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_requests';
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE current_approver = %d AND status = 'pending' ORDER BY created_at DESC LIMIT 100",
				$user_id
			)
		);
		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * @return array<int, object>
	 */
	public static function getAllRequests(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'persian_oa_requests';
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT 200" );
		return is_array( $rows ) ? $rows : [];
	}

	public static function userCanView( object $request, int $user_id ): bool {
		if ( $user_id <= 0 || ( ! user_can( $user_id, 'persian_oa_access' ) && ! user_can( $user_id, 'manage_options' ) ) ) {
			return false;
		}
		if ( user_can( $user_id, 'persian_oa_manage_workflows' ) || user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		if ( (int) $request->requester_id === $user_id || (int) $request->current_approver === $user_id ) {
			return true;
		}
		foreach ( self::getApprovals( (int) $request->id ) as $row ) {
			if ( (int) $row->approver_id === $user_id ) {
				return true;
			}
		}
		return false;
	}

	public static function slaDueAt( object $request ) {
		$wf  = self::getDefinition( (string) $request->type );
		$sla = $wf ? (int) ( $wf['sla'] ?? 24 ) : 24;
		if ( $sla < 1 ) {
			$sla = 24;
		}
		$settings = get_option( 'persian_oa_workflow_general_settings', [] );
		$mode     = isset( $settings['holiday_counting'] ) ? (string) $settings['holiday_counting'] : 'stop';

		try {
			$dt = new \DateTime( $request->created_at, wp_timezone() );
		} catch ( \Exception $e ) {
			return null;
		}

		if ( $mode !== 'stop' ) {
			$dt->modify( '+' . $sla . ' hours' );
			return $dt;
		}

		$left = $sla;
		while ( $left > 0 ) {
			$dt->modify( '+1 hour' );
			$w = (int) $dt->format( 'w' ); // 0 Sun ... 5 Fri, 4 Thu
			if ( $w === 5 || $w === 4 ) {
				continue;
			}
			--$left;
		}
		return $dt;
	}

	private static function insertApproval( int $request_id, int $step, int $approver_id ): void {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'persian_oa_workflow_approvals',
			[
				'request_id'  => $request_id,
				'step_number' => $step,
				'approver_id' => $approver_id,
				'status'      => 'pending',
			]
		);
	}

	private static function firstAdminId(): int {
		$admins = get_users( [ 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ] );
		return ! empty( $admins ) ? (int) $admins[0] : 0;
	}
}
