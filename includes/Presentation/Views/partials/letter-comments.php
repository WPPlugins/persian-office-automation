<?php
/**
 * Letter comments + referral response + audit snippet.
 * Expected: $letter, $letter_comments, $letter_audit, $pending_referral
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\SettingsHelper;

$letter_comments  = $letter_comments ?? [];
$letter_audit     = $letter_audit ?? [];
$pending_referral = $pending_referral ?? null;
$view_page        = $view_page ?? 'persian-oa-incoming-letters';
?>

<?php if ( $pending_referral ) : ?>
	<div class="persian-oa-card persian-oa-mt-4">
		<div class="persian-oa-card-header"><h3>پاسخ به ارجاع</h3></div>
		<div class="persian-oa-card-body">
			<p>این نامه به شما ارجاع شده است.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="persian_oa_referral_response">
				<input type="hidden" name="referral_id" value="<?php echo esc_attr( (string) $pending_referral->id ); ?>">
				<input type="hidden" name="correspondence_id" value="<?php echo esc_attr( (string) $letter->getId() ); ?>">
				<input type="hidden" name="view_page" value="<?php echo esc_attr( $view_page ); ?>">
				<?php wp_nonce_field( 'persian_oa_referral_response', 'persian_oa_referral_response_nonce' ); ?>
				<textarea name="response_text" class="persian-oa-textarea" rows="3" required placeholder="متن پاسخ ارجاع..."></textarea>
				<button type="submit" class="persian-oa-btn persian-oa-btn-primary" style="margin-top:8px;">ثبت پاسخ</button>
			</form>
		</div>
	</div>
<?php endif; ?>

<?php if ( SettingsHelper::allowLetterComments() ) : ?>
	<div class="persian-oa-card persian-oa-mt-4">
		<div class="persian-oa-card-header"><h3>نظرات نامه</h3></div>
		<div class="persian-oa-card-body">
			<?php if ( empty( $letter_comments ) ) : ?>
				<p style="color:#64748b;">نظری ثبت نشده است.</p>
			<?php else : ?>
				<?php foreach ( $letter_comments as $c ) : ?>
					<?php $author = get_userdata( (int) $c->user_id ); ?>
					<div style="border-bottom:1px solid #eee;padding:10px 0;">
						<strong><?php echo esc_html( $author ? $author->display_name : 'کاربر' ); ?></strong>
						<small style="color:#94a3b8;"><?php echo esc_html( JalaliDate::format( $c->created_at, 'datetime' ) ); ?></small>
						<div><?php echo nl2br( esc_html( $c->comment ) ); ?></div>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px;">
				<input type="hidden" name="action" value="persian_oa_letter_comment">
				<input type="hidden" name="correspondence_id" value="<?php echo esc_attr( (string) $letter->getId() ); ?>">
				<input type="hidden" name="view_page" value="<?php echo esc_attr( $view_page ); ?>">
				<?php wp_nonce_field( 'persian_oa_letter_comment', 'persian_oa_letter_comment_nonce' ); ?>
				<textarea name="comment" class="persian-oa-textarea" rows="3" required placeholder="نظر خود را بنویسید..."></textarea>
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
