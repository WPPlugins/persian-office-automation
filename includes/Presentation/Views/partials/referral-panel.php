<?php
/**
 * Referral history card + referral modal (shared by incoming, outgoing and internal views).
 * Expected: $letter, $referrals, $can_refer; optional $referral_show_history (default true).
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Common\Constants;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UserDirectory;

$referrals             = $referrals ?? [];
$can_refer             = ! empty( $can_refer );
$referral_show_history = $referral_show_history ?? true;
$referral_actions      = Constants::REFERRAL_ACTIONS;
$referral_status       = [ 'pending' => 'در انتظار پاسخ', 'responded' => 'پاسخ داده شده' ];
?>

<?php if ( $referral_show_history && ( ! empty( $referrals ) || $can_refer ) ) : ?>
	<div class="persian-oa-card persian-oa-mt-4">
		<div class="persian-oa-card-header" style="display:flex;justify-content:space-between;align-items:center;">
			<h3>↪️ ارجاعات</h3>
			<?php if ( $can_refer ) : ?>
				<button type="button" class="persian-oa-btn persian-oa-btn-primary" style="padding:6px 12px;font-size:13px;" onclick="persianOaOpenReferral()">ارجاع</button>
			<?php endif; ?>
		</div>
		<div class="persian-oa-card-body">
			<?php if ( empty( $referrals ) ) : ?>
				<p style="color:#64748b;margin:0;">این نامه هنوز ارجاع نشده است.</p>
			<?php else : ?>
				<?php foreach ( $referrals as $ref ) : ?>
					<div style="border-bottom:1px solid #eee;padding:10px 0;font-size:13px;">
						<strong><?php echo esc_html( (string) $ref->from_name ); ?></strong> ←
						<strong><?php echo esc_html( (string) $ref->to_name ); ?></strong>
						<span class="persian-oa-badge persian-oa-badge-primary"><?php echo esc_html( $referral_actions[ $ref->referral_type ] ?? 'ارجاع' ); ?></span>
						<span class="persian-oa-badge persian-oa-badge-<?php echo esc_attr( $ref->status === 'responded' ? 'success' : 'warning' ); ?>"><?php echo esc_html( $referral_status[ $ref->status ] ?? $ref->status ); ?></span>
						<div style="color:#94a3b8;margin-top:4px;">
							<?php echo esc_html( JalaliDate::format( $ref->referred_at, 'datetime' ) ); ?>
							<?php if ( ! empty( $ref->deadline ) ) : ?>
								• مهلت: <?php echo esc_html( JalaliDate::format( $ref->deadline, 'date' ) ); ?>
							<?php endif; ?>
						</div>
						<?php if ( $ref->comments ) : ?>
							<div style="margin-top:4px;">«<?php echo esc_html( $ref->comments ); ?>»</div>
						<?php endif; ?>
						<?php if ( ! empty( $ref->responded_at ) ) : ?>
							<div style="margin-top:4px;color:#166534;">پاسخ: <?php echo esc_html( (string) $ref->response_text ); ?></div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
	</div>
<?php endif; ?>

<?php if ( $can_refer ) : ?>
<div id="persian-oa-referral-modal" class="persian-oa-ref-modal" style="display:none;">
	<div class="persian-oa-ref-modal-content">
		<span class="persian-oa-ref-close" onclick="persianOaCloseReferral()">&times;</span>
		<h3 style="margin-top:0;">ارجاع نامه</h3>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="persian_oa_save_referral">
			<input type="hidden" name="correspondence_id" value="<?php echo esc_attr( (string) $letter->getId() ); ?>">
			<?php wp_nonce_field( 'persian_oa_save_referral', 'persian_oa_referral_nonce' ); ?>
			<div class="persian-oa-form-group">
				<label class="persian-oa-label required">ارجاع به</label>
				<select name="to_users[]" class="persian-oa-select" multiple size="6" required>
					<?php foreach ( UserDirectory::officeUsers() as $u ) : ?>
						<?php if ( (int) $u->ID === get_current_user_id() ) { continue; } ?>
						<option value="<?php echo esc_attr( (string) $u->ID ); ?>"><?php echo esc_html( $u->display_name ); ?></option>
					<?php endforeach; ?>
				</select>
				<small class="persian-oa-help-text">برای انتخاب چند نفر، Ctrl را نگه دارید.</small>
			</div>
			<div class="persian-oa-form-group">
				<label class="persian-oa-label">نوع ارجاع (هامش)</label>
				<select name="referral_action" class="persian-oa-select">
					<?php foreach ( $referral_actions as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, 'for_action' ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="persian-oa-form-group">
				<label class="persian-oa-label">مهلت پاسخ (اختیاری)</label>
				<input type="text" id="persian-oa-ref-deadline-jalali" class="persian-oa-input" readonly placeholder="انتخاب تاریخ" style="cursor:pointer;background:#fff;">
				<input type="hidden" id="persian-oa-ref-deadline-gregorian" name="deadline_gregorian">
			</div>
			<div class="persian-oa-form-group">
				<label class="persian-oa-label">توضیح</label>
				<textarea name="message" class="persian-oa-textarea" rows="3"></textarea>
			</div>
			<button type="submit" class="persian-oa-btn persian-oa-btn-primary">ثبت ارجاع</button>
		</form>
	</div>
</div>
<?php
wp_add_inline_style(
	'persian-oa-admin',
	'.persian-oa-ref-modal{position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.5);overflow:auto;}
	.persian-oa-ref-modal-content{background:#fff;margin:6% auto;padding:28px;width:min(520px,92%);border-radius:12px;box-shadow:0 10px 25px rgba(0,0,0,.2);}
	.persian-oa-ref-close{float:left;font-size:28px;cursor:pointer;color:#999;}'
);
wp_add_inline_script(
	'persian-oa-admin',
	"window.persianOaOpenReferral = function () { document.getElementById('persian-oa-referral-modal').style.display = 'block'; };
	window.persianOaCloseReferral = function () { document.getElementById('persian-oa-referral-modal').style.display = 'none'; };
	document.addEventListener('DOMContentLoaded', function () {
		var modal = document.getElementById('persian-oa-referral-modal');
		if (modal) { modal.addEventListener('click', function (e) { if (e.target === modal) { persianOaCloseReferral(); } }); }
		if (typeof SimplePersianDatePicker !== 'undefined' && document.getElementById('persian-oa-ref-deadline-jalali')) {
			new SimplePersianDatePicker(document.getElementById('persian-oa-ref-deadline-jalali'), document.getElementById('persian-oa-ref-deadline-gregorian'), { defaultToday: false });
		}
	});"
);
?>
<?php endif; ?>
