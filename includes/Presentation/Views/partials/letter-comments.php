<?php
/**
 * Letter comments + referral response + audit snippet.
 * Expected: $letter, $letter_comments, $letter_audit, $pending_referral
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Application\Services\CorrespondenceService;
use PersianOfficeAutomation\Common\Constants;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\SettingsHelper;
use PersianOfficeAutomation\Common\UserDirectory;

$letter_comments   = $letter_comments ?? [];
$letter_audit      = $letter_audit ?? [];
$pending_referrals = isset( $pending_referrals ) && is_array( $pending_referrals )
	? $pending_referrals
	: ( ! empty( $pending_referral ) ? [ $pending_referral ] : [] );
$view_page         = $view_page ?? 'persian-oa-incoming-letters';
$ref_actions_map   = Constants::REFERRAL_ACTIONS;
?>

<?php foreach ( $pending_referrals as $pref ) : ?>
	<div class="persian-oa-card persian-oa-mt-4">
		<div class="persian-oa-card-header">
			<h3>پاسخ به ارجاع</h3>
		</div>
		<div class="persian-oa-card-body">
			<p style="margin-top:0;font-size:13px;color:#475569;">
				از طرف: <strong><?php echo esc_html( UserDirectory::displayName( (int) $pref->from_user ) ); ?></strong>
				• <span class="persian-oa-badge persian-oa-badge-primary"><?php echo esc_html( $ref_actions_map[ (string) $pref->referral_type ] ?? 'ارجاع' ); ?></span>
				<?php if ( ! empty( $pref->deadline ) ) : ?>
					• مهلت: <?php echo esc_html( JalaliDate::format( $pref->deadline, 'date' ) ); ?>
				<?php endif; ?>
			</p>
			<?php if ( ! empty( $pref->comments ) ) : ?>
				<div style="margin-bottom:10px;padding:8px 10px;background:#f8fafc;border-right:3px solid #6366f1;font-size:13px;">
					«<?php echo esc_html( (string) $pref->comments ); ?>»
				</div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="persian_oa_referral_response">
				<input type="hidden" name="referral_id" value="<?php echo esc_attr( (string) $pref->id ); ?>">
				<input type="hidden" name="correspondence_id" value="<?php echo esc_attr( (string) $letter->getId() ); ?>">
				<input type="hidden" name="view_page" value="<?php echo esc_attr( $view_page ); ?>">
				<?php wp_nonce_field( 'persian_oa_referral_response', 'persian_oa_referral_response_nonce' ); ?>
				<textarea name="response_text" class="persian-oa-textarea" rows="3" required placeholder="متن پاسخ ارجاع..."></textarea>
				<button type="submit" class="persian-oa-btn persian-oa-btn-primary" style="margin-top:8px;">ثبت پاسخ</button>
			</form>
		</div>
	</div>
<?php endforeach; ?>

<?php if ( SettingsHelper::allowLetterComments() ) : ?>
	<div class="persian-oa-card persian-oa-mt-4">
		<div class="persian-oa-card-header"><h3>نظرات نامه</h3></div>
		<div class="persian-oa-card-body">
			<?php
			$comment_service = new CorrespondenceService( new \PersianOfficeAutomation\Infrastructure\Repository\CorrespondenceRepository() );
			$visible_comments = [];
			foreach ( $letter_comments as $c ) {
				if ( ! empty( $c->is_private ) && ! $comment_service->canSeePrivateComment( $letter, get_current_user_id(), (int) $c->user_id ) ) {
					continue;
				}
				$visible_comments[] = $c;
			}
			?>
			<?php if ( empty( $visible_comments ) ) : ?>
				<p style="color:#64748b;">نظری ثبت نشده است.</p>
			<?php else : ?>
				<?php
				$children_by_parent = [];
				$top_level          = [];
				$visible_ids        = [];
				foreach ( $visible_comments as $vc ) {
					$visible_ids[ (int) $vc->id ] = true;
				}
				foreach ( $visible_comments as $vc ) {
					$pid = (int) ( $vc->parent_id ?? 0 );
					if ( $pid > 0 && isset( $visible_ids[ $pid ] ) ) {
						$children_by_parent[ $pid ][] = $vc;
					} else {
						$top_level[] = $vc;
					}
				}
				$render_comment = static function ( $c, int $depth ) use ( &$render_comment, $children_by_parent ) {
					$author      = get_userdata( (int) $c->user_id );
					$author_name = $author ? $author->display_name : 'کاربر';
					$indent      = min( $depth, 3 ) * 24;
					?>
					<div style="border-bottom:1px solid #eee;padding:10px 0;<?php echo $indent > 0 ? 'margin-right:' . (int) $indent . 'px;border-right:2px solid #e2e8f0;padding-right:12px;' : ''; ?>">
						<strong><?php echo esc_html( $author_name ); ?></strong>
						<?php if ( ! empty( $c->is_private ) ) : ?>
							<span class="persian-oa-badge">خصوصی</span>
						<?php endif; ?>
						<small style="color:#94a3b8;"><?php echo esc_html( JalaliDate::format( $c->created_at, 'datetime' ) ); ?></small>
						<div><?php echo nl2br( esc_html( $c->comment ) ); ?></div>
						<button type="button" class="button-link" onclick="persianOaSetCommentReply(<?php echo (int) $c->id; ?>, '<?php echo esc_js( $author_name ); ?>')">پاسخ</button>
					</div>
					<?php
					foreach ( $children_by_parent[ (int) $c->id ] ?? [] as $child ) {
						$render_comment( $child, $depth + 1 );
					}
				};
				foreach ( $top_level as $top_c ) {
					$render_comment( $top_c, 0 );
				}
				?>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px;">
				<input type="hidden" name="action" value="persian_oa_letter_comment">
				<input type="hidden" name="correspondence_id" value="<?php echo esc_attr( (string) $letter->getId() ); ?>">
				<input type="hidden" name="view_page" value="<?php echo esc_attr( $view_page ); ?>">
				<input type="hidden" name="parent_id" id="persian-oa-comment-parent" value="0">
				<?php wp_nonce_field( 'persian_oa_letter_comment', 'persian_oa_letter_comment_nonce' ); ?>
				<div id="persian-oa-comment-reply-banner" style="display:none;margin-bottom:8px;padding:6px 10px;background:#eef2ff;border-radius:6px;font-size:12px;color:#3730a3;justify-content:space-between;align-items:center;">
					<span id="persian-oa-comment-reply-label"></span>
					<button type="button" class="button-link" onclick="persianOaCancelCommentReply()" style="color:#dc2626;">انصراف</button>
				</div>
				<textarea name="comment" id="persian-oa-comment-textarea" class="persian-oa-textarea" rows="3" required placeholder="نظر خود را بنویسید..."></textarea>
				<label style="display:flex;gap:8px;align-items:center;margin-top:8px;">
					<input type="checkbox" name="is_private" value="1">
					نظر خصوصی (فقط ثبت‌کننده، گیرنده اصلی و مدیر دبیرخانه)
				</label>
				<button type="submit" class="persian-oa-btn persian-oa-btn-outline" style="margin-top:8px;">ثبت نظر</button>
			</form>
			<script>
			function persianOaSetCommentReply(id, author) {
				var p = document.getElementById('persian-oa-comment-parent');
				var b = document.getElementById('persian-oa-comment-reply-banner');
				var l = document.getElementById('persian-oa-comment-reply-label');
				var t = document.getElementById('persian-oa-comment-textarea');
				if (p) { p.value = String(id); }
				if (l) { l.textContent = 'در حال پاسخ به نظر ' + author; }
				if (b) { b.style.display = 'flex'; }
				if (t) { t.focus(); }
			}
			function persianOaCancelCommentReply() {
				var p = document.getElementById('persian-oa-comment-parent');
				var b = document.getElementById('persian-oa-comment-reply-banner');
				if (p) { p.value = '0'; }
				if (b) { b.style.display = 'none'; }
			}
			</script>
		</div>
	</div>
<?php endif; ?>

<?php if ( ! empty( $letter_audit ) ) : ?>
	<?php
	$audit_action_labels = [
		'create'            => 'ثبت نامه وارده',
		'update'            => 'ویرایش نامه وارده',
		'create_outgoing'   => 'ثبت نامه صادره',
		'update_outgoing'   => 'ویرایش نامه صادره',
		'approve_outgoing'  => 'تایید نامه صادره',
		'reject_outgoing'   => 'رد نامه صادره',
		'create_internal'   => 'ثبت نامه داخلی',
		'update_draft'      => 'ویرایش پیش‌نویس',
		'send_draft'        => 'ارسال پیش‌نویس',
		'refer'             => 'ارجاع نامه',
		'referral_response' => 'پاسخ به ارجاع',
		'reply_incoming'    => 'ثبت پاسخ نامه',
		'delete'            => 'حذف پیش‌نویس',
		'cancel'            => 'ابطال نامه',
		'delete_attachment' => 'حذف پیوست',
		'status_pending'    => 'تغییر وضعیت به در انتظار',
		'status_approved'   => 'تغییر وضعیت به تایید شده',
		'status_rejected'   => 'تغییر وضعیت به رد شده',
		'status_archived'   => 'تغییر وضعیت به بایگانی شده',
	];
	?>
	<div class="persian-oa-card persian-oa-mt-4">
		<div class="persian-oa-card-header"><h3>تاریخچه تغییرات</h3></div>
		<div class="persian-oa-card-body">
			<ul style="margin:0;padding-right:18px;">
				<?php foreach ( $letter_audit as $log ) : ?>
					<?php
					$u            = get_userdata( (int) $log->user_id );
					$action_label = $audit_action_labels[ (string) $log->action ] ?? (string) $log->action;
					?>
					<li>
						<?php echo esc_html( ( $u ? $u->display_name : 'کاربر' ) . ' — ' . $action_label . ' — ' . JalaliDate::format( $log->created_at, 'datetime' ) ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</div>
<?php endif; ?>
