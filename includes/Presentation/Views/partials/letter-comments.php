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
				<?php foreach ( $visible_comments as $c ) : ?>
					<?php
					$author = get_userdata( (int) $c->user_id );
					$is_reply = ! empty( $c->parent_id );
					?>
					<div style="border-bottom:1px solid #eee;padding:10px 0;<?php echo $is_reply ? 'margin-right:24px;' : ''; ?>">
						<strong><?php echo esc_html( $author ? $author->display_name : 'کاربر' ); ?></strong>
						<?php if ( ! empty( $c->is_private ) ) : ?>
							<span class="persian-oa-badge">خصوصی</span>
						<?php endif; ?>
						<small style="color:#94a3b8;"><?php echo esc_html( JalaliDate::format( $c->created_at, 'datetime' ) ); ?></small>
						<div><?php echo nl2br( esc_html( $c->comment ) ); ?></div>
						<button type="button" class="button-link" onclick="document.getElementById('persian-oa-comment-parent').value='<?php echo esc_js( (string) (int) $c->id ); ?>';">پاسخ</button>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px;">
				<input type="hidden" name="action" value="persian_oa_letter_comment">
				<input type="hidden" name="correspondence_id" value="<?php echo esc_attr( (string) $letter->getId() ); ?>">
				<input type="hidden" name="view_page" value="<?php echo esc_attr( $view_page ); ?>">
				<input type="hidden" name="parent_id" id="persian-oa-comment-parent" value="0">
				<?php wp_nonce_field( 'persian_oa_letter_comment', 'persian_oa_letter_comment_nonce' ); ?>
				<textarea name="comment" class="persian-oa-textarea" rows="3" required placeholder="نظر خود را بنویسید..."></textarea>
				<label style="display:flex;gap:8px;align-items:center;margin-top:8px;">
					<input type="checkbox" name="is_private" value="1">
					نظر خصوصی (فقط ثبت‌کننده، گیرنده اصلی و مدیر دبیرخانه)
				</label>
				<button type="submit" class="persian-oa-btn persian-oa-btn-outline" style="margin-top:8px;">ثبت نظر</button>
			</form>
		</div>
	</div>
<?php endif; ?>

<?php if ( ! empty( $letter_audit ) ) : ?>
	<div class="persian-oa-card persian-oa-mt-4">
		<div class="persian-oa-card-header"><h3>تاریخچه تغییرات</h3></div>
		<div class="persian-oa-card-body">
			<ul style="margin:0;padding-right:18px;">
				<?php foreach ( $letter_audit as $log ) : ?>
					<?php $u = get_userdata( (int) $log->user_id ); ?>
					<li>
						<?php echo esc_html( ( $u ? $u->display_name : 'کاربر' ) . ' — ' . $log->action . ' — ' . JalaliDate::format( $log->created_at, 'datetime' ) ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</div>
<?php endif; ?>
