<?php
/**
 * Notifications page (variables from NotificationController::render()).
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 * phpcs:disable WordPress.Security.NonceVerification.Recommended -- Flash flag only.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Application\Services\NotificationService;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
?>

<div class="persian-oa-wrap">
	<?php if ( isset( $_GET['saved'] ) ) : ?>
		<div class="persian-oa-alert persian-oa-alert-success" style="margin-bottom:16px;">تنظیمات اعلان ذخیره شد.</div>
	<?php endif; ?>

	<div class="persian-oa-header">
		<div class="persian-oa-header-content">
			<div>
				<h1 class="persian-oa-title">
					<span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '🔔' ) ); ?></span>
					اعلان‌ها
				</h1>
				<p class="persian-oa-subtitle"><?php echo esc_html( JalaliDate::convertNumbers( (string) $unread_count ) ); ?> اعلان خوانده‌نشده</p>
			</div>
			<?php if ( $unread_count > 0 ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="persian_oa_notifications_mark_all">
					<?php wp_nonce_field( 'persian_oa_notifications_mark_all' ); ?>
					<button type="submit" class="persian-oa-btn persian-oa-btn-outline">✓ همه را خواندم</button>
				</form>
			<?php endif; ?>
		</div>
	</div>

	<div class="persian-oa-card persian-oa-mb-4">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="padding:20px;display:grid;gap:16px;max-width:720px;">
			<input type="hidden" name="action" value="persian_oa_notification_settings">
			<?php wp_nonce_field( 'persian_oa_notification_settings' ); ?>
			<label style="display:flex;gap:8px;align-items:center;">
				<input type="checkbox" name="notification_email" value="1" <?php checked( $wants_email ); ?> <?php disabled( ! $email_global ); ?>>
				اعلان‌ها به ایمیل من هم ارسال شود
			</label>
			<?php if ( ! $email_global ) : ?>
				<small style="color:#94a3b8;">ارسال ایمیل از تنظیمات عمومی افزونه غیرفعال است.</small>
			<?php endif; ?>
			<label style="display:flex;gap:8px;align-items:center;">
				<input type="checkbox" id="persian-oa-desktop-notify" name="notification_desktop" value="1" <?php checked( $wants_desktop ); ?>>
				اعلان دسکتاپ مرورگر هنگام رسیدن پیام جدید
			</label>
			<label style="display:flex;gap:8px;align-items:center;">
				<input type="checkbox" name="notification_sms" value="1" <?php checked( $wants_sms ); ?> <?php disabled( ! $sms_global ); ?>>
				ارسال پیامک
			</label>
			<?php if ( ! $sms_global ) : ?>
				<small style="color:#94a3b8;">پیامک از تنظیمات پیشرفته افزونه فعال نشده است.</small>
			<?php endif; ?>
			<label>شماره موبایل
				<input type="text" name="mobile" class="persian-oa-input" value="<?php echo esc_attr( $user_mobile ); ?>" inputmode="numeric" autocomplete="tel">
			</label>
			<label>پوسته صفحات افزونه
				<select name="theme" class="persian-oa-select">
					<option value="light" <?php selected( $user_theme, 'light' ); ?>>روشن</option>
					<option value="dark" <?php selected( $user_theme, 'dark' ); ?>>تیره</option>
				</select>
			</label>
			<label>امضای نامه
				<textarea name="signature" class="persian-oa-textarea" rows="3"><?php echo esc_textarea( $user_signature ); ?></textarea>
			</label>
			<fieldset style="border:1px solid #e5e7eb;border-radius:8px;padding:12px;">
				<legend>کارت‌های مخفی داشبورد</legend>
				<?php
				$card_labels = [
					'total'     => 'کل نامه‌ها',
					'incoming'  => 'نامه‌های وارده',
					'outgoing'  => 'نامه‌های صادره',
					'pending'   => 'در انتظار پاسخ',
				];
				foreach ( $card_labels as $card_key => $card_label ) :
					?>
					<label style="display:inline-flex;gap:6px;margin-left:12px;">
						<input type="checkbox" name="hide_cards[]" value="<?php echo esc_attr( $card_key ); ?>" <?php checked( in_array( $card_key, $hidden_cards, true ) ); ?>>
						<?php echo esc_html( $card_label ); ?>
					</label>
				<?php endforeach; ?>
			</fieldset>
			<button type="submit" class="persian-oa-btn persian-oa-btn-primary">ذخیره تنظیمات شخصی</button>
		</form>
	</div>
	<script>
	document.getElementById('persian-oa-desktop-notify') && document.getElementById('persian-oa-desktop-notify').addEventListener('change', function () {
		if (!this.checked || !window.Notification) {
			return;
		}
		if (Notification.permission === 'default') {
			Notification.requestPermission();
		} else if (Notification.permission === 'denied') {
			alert('مجوز اعلان مرورگر قبلاً مسدود شده است. لطفاً از تنظیمات مرورگر (آیکون قفل کنار آدرس) اعلان را برای این سایت فعال کنید.');
		}
	});
	</script>

	<div class="persian-oa-card">
		<?php if ( empty( $notifications ) ) : ?>
			<div style="text-align:center;padding:60px 20px;color:#64748b;">اعلانی ندارید.</div>
		<?php else : ?>
			<table class="persian-oa-table">
				<thead><tr><th>نوع</th><th>عنوان</th><th>متن</th><th>زمان</th><th></th></tr></thead>
				<tbody>
					<?php foreach ( $notifications as $n ) : ?>
						<tr class="<?php echo $n->is_read ? '' : 'persian-oa-notification-unread'; ?>">
							<td><span class="persian-oa-badge persian-oa-badge-primary"><?php echo esc_html( NotificationService::typeLabel( (string) $n->type ) ); ?></span></td>
							<td><?php echo esc_html( $n->title ); ?></td>
							<td><?php echo esc_html( wp_trim_words( wp_strip_all_tags( (string) $n->message ), 18 ) ); ?></td>
							<td style="white-space:nowrap;"><?php echo esc_html( JalaliDate::timeAgo( $n->created_at ) ); ?></td>
							<td style="white-space:nowrap;">
								<a class="persian-oa-btn persian-oa-btn-outline" style="padding:4px 10px;font-size:12px;" href="<?php echo esc_url( NotificationService::openUrl( (int) $n->id ) ); ?>">مشاهده</a>
								<a style="color:#dc2626;font-size:12px;margin-right:8px;" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=persian_oa_delete_notification&id=' . (int) $n->id ), 'persian_oa_delete_notification_' . (int) $n->id ) ); ?>" onclick="return confirm('آیا از حذف این اعلان اطمینان دارید؟');">حذف</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php UIHelper::renderPagination( (int) $pagination['page'], (int) $pagination['total_pages'], $page_args ); ?>
		<?php endif; ?>
	</div>
</div>
