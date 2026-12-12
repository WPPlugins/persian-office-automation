<?php
/**
 * Secretariats Management View.
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 *
 * @package OfficeAutomation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Application\Services\SecretariatService;
use PersianOfficeAutomation\Common\UIHelper;

$editing          = $editing ?? null;
$secretariats     = $secretariats ?? [];
$users            = $users ?? [];
$letterheads      = $letterheads ?? [];
$edit_managers    = $editing ? SecretariatService::parseUserIds( $editing->manager_ids ?? '' ) : [];
$edit_members     = $editing ? SecretariatService::parseUserIds( $editing->member_ids ?? '' ) : [];
$flash_messages   = [
	'saved'   => 'دبیرخانه با موفقیت ذخیره شد.',
	'deleted' => 'دبیرخانه حذف شد.',
];
?>

<div class="persian-oa-wrap">
	<div class="persian-oa-header">
		<div class="persian-oa-header-content">
			<div>
				<h1 class="persian-oa-title">
					<span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '🏢' ) ); ?></span>
					مدیریت دبیرخانه‌ها
				</h1>
				<p class="persian-oa-subtitle">تعریف دبیرخانه‌های مستقل با اندیکاتور، الگوی شماره‌گذاری، سربرگ و اعضای اختصاصی</p>
			</div>
			<?php if ( $editing ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-secretariats' ) ); ?>" class="persian-oa-btn persian-oa-btn-outline">➕ دبیرخانه جدید</a>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( isset( $flash_messages[ $message ?? '' ] ) ) : ?>
		<div class="persian-oa-alert persian-oa-alert-success" style="margin-bottom:16px;"><?php echo esc_html( $flash_messages[ $message ] ); ?></div>
	<?php endif; ?>

	<?php if ( ! empty( $error_notice ) ) : ?>
		<div class="persian-oa-alert persian-oa-alert-danger" style="margin-bottom:16px;background:#fee2e2;color:#991b1b;padding:12px 16px;border-radius:8px;">
			<?php echo esc_html( (string) $error_notice ); ?>
		</div>
	<?php endif; ?>

	<div style="display:grid;grid-template-columns:1fr 1.3fr;gap:24px;align-items:start;">
		<!-- Form -->
		<div class="persian-oa-card">
			<div style="padding:24px;">
				<h3 style="margin-top:0;"><?php echo esc_html( $editing ? 'ویرایش دبیرخانه' : 'افزودن دبیرخانه جدید' ); ?></h3>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="persian_oa_save_secretariat">
					<?php wp_nonce_field( 'persian_oa_save_secretariat', 'persian_oa_secretariat_nonce' ); ?>
					<?php if ( $editing ) : ?>
						<input type="hidden" name="id" value="<?php echo esc_attr( (string) $editing->id ); ?>">
					<?php endif; ?>

					<div class="persian-oa-form-group">
						<label class="persian-oa-label required">نام دبیرخانه</label>
						<input type="text" name="name" class="persian-oa-input" required value="<?php echo esc_attr( $editing ? (string) $editing->name : '' ); ?>" placeholder="مثال: دبیرخانه منابع انسانی">
					</div>

					<div class="persian-oa-form-group persian-oa-mt-3">
						<label class="persian-oa-label required">کد دبیرخانه (انگلیسی)</label>
						<input type="text" name="code" class="persian-oa-input" required dir="ltr" value="<?php echo esc_attr( $editing ? (string) $editing->code : '' ); ?>" placeholder="مثال: HR">
						<small class="persian-oa-help-text">در الگوی شماره با متغیر <code>{code}</code> جایگزین می‌شود.</small>
					</div>

					<div class="persian-oa-form-group persian-oa-mt-3">
						<label class="persian-oa-label">توضیحات</label>
						<textarea name="description" class="persian-oa-textarea" rows="2"><?php echo esc_textarea( $editing ? (string) $editing->description : '' ); ?></textarea>
					</div>

					<div class="persian-oa-form-group persian-oa-mt-3">
						<label class="persian-oa-label">الگوی شماره نامه وارده</label>
						<input type="text" name="incoming_format" class="persian-oa-input" dir="ltr" value="<?php echo esc_attr( $editing ? (string) $editing->incoming_format : 'IN-{code}-{year}/{number}' ); ?>">
					</div>

					<div class="persian-oa-form-group persian-oa-mt-3">
						<label class="persian-oa-label">الگوی شماره نامه صادره</label>
						<input type="text" name="outgoing_format" class="persian-oa-input" dir="ltr" value="<?php echo esc_attr( $editing ? (string) $editing->outgoing_format : 'OUT-{code}-{year}/{number}' ); ?>">
					</div>

					<div class="persian-oa-form-group persian-oa-mt-3">
						<label class="persian-oa-label">الگوی شماره مکاتبه داخلی</label>
						<input type="text" name="internal_format" class="persian-oa-input" dir="ltr" value="<?php echo esc_attr( $editing ? (string) $editing->internal_format : 'INT-{code}-{year}/{number}' ); ?>">
						<small class="persian-oa-help-text">متغیرهای مجاز: <code>{code}</code>، <code>{year}</code>، <code>{month}</code>، <code>{day}</code>، <code>{number}</code></small>
					</div>

					<div class="persian-oa-form-group persian-oa-mt-3">
						<label class="persian-oa-label">سربرگ پیش‌فرض دبیرخانه</label>
						<select name="letterhead_id" class="persian-oa-select">
							<option value="0">— سربرگ پیش‌فرض سیستم —</option>
							<?php foreach ( $letterheads as $lh ) : ?>
								<option value="<?php echo esc_attr( (string) $lh->getId() ); ?>" <?php selected( $editing ? (int) $editing->letterhead_id : 0, (int) $lh->getId() ); ?>>
									<?php echo esc_html( (string) $lh->getName() ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="persian-oa-form-group persian-oa-mt-3">
						<label class="persian-oa-label">مدیران دبیرخانه</label>
						<select name="manager_ids[]" class="persian-oa-select" multiple size="4">
							<?php foreach ( $users as $u ) : ?>
								<option value="<?php echo esc_attr( (string) $u->ID ); ?>" <?php selected( in_array( (int) $u->ID, $edit_managers, true ) ); ?>>
									<?php echo esc_html( $u->display_name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="persian-oa-form-group persian-oa-mt-3">
						<label class="persian-oa-label">کارشناسان / اعضای مجاز</label>
						<select name="member_ids[]" class="persian-oa-select" multiple size="5">
							<?php foreach ( $users as $u ) : ?>
								<option value="<?php echo esc_attr( (string) $u->ID ); ?>" <?php selected( in_array( (int) $u->ID, $edit_members, true ) ); ?>>
									<?php echo esc_html( $u->display_name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<small class="persian-oa-help-text">اگر هیچ مدیر و عضوی انتخاب نشود، این دبیرخانه برای همه کاربران مجاز باز خواهد بود.</small>
					</div>

					<div class="persian-oa-form-group persian-oa-mt-3" style="display:flex;gap:18px;">
						<label><input type="checkbox" name="is_active" value="1" <?php checked( $editing ? ! empty( $editing->is_active ) : true ); ?>> فعال</label>
						<label><input type="checkbox" name="is_default" value="1" <?php checked( $editing && ! empty( $editing->is_default ) ); ?>> دبیرخانه پیش‌فرض</label>
					</div>

					<div class="persian-oa-mt-4">
						<button type="submit" class="persian-oa-btn persian-oa-btn-primary">💾 <?php echo esc_html( $editing ? 'ذخیره تغییرات' : 'ایجاد دبیرخانه' ); ?></button>
					</div>
				</form>
			</div>
		</div>

		<!-- List -->
		<div class="persian-oa-card">
			<div style="padding:24px;">
				<h3 style="margin-top:0;">فهرست دبیرخانه‌ها</h3>
				<div class="persian-oa-table-wrapper">
					<table class="persian-oa-table">
						<thead>
							<tr>
								<th>نام</th>
								<th>کد</th>
								<th>الگو (وارده / صادره)</th>
								<th>وضعیت</th>
								<th>عملیات</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $secretariats as $sec ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( (string) $sec->name ); ?></strong>
										<?php if ( ! empty( $sec->is_default ) ) : ?>
											<span class="persian-oa-badge persian-oa-badge-primary">پیش‌فرض</span>
										<?php endif; ?>
									</td>
									<td><code><?php echo esc_html( (string) $sec->code ); ?></code></td>
									<td dir="ltr" style="font-size:12px;">
										<div><?php echo esc_html( (string) $sec->incoming_format ); ?></div>
										<div style="color:#64748b;"><?php echo esc_html( (string) $sec->outgoing_format ); ?></div>
									</td>
									<td>
										<span class="persian-oa-badge persian-oa-badge-<?php echo esc_attr( ! empty( $sec->is_active ) ? 'success' : 'secondary' ); ?>">
											<?php echo esc_html( ! empty( $sec->is_active ) ? 'فعال' : 'غیرفعال' ); ?>
										</span>
									</td>
									<td style="white-space:nowrap;">
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-secretariats&edit=' . (int) $sec->id ) ); ?>" class="persian-oa-btn persian-oa-btn-outline" style="padding:4px 10px;font-size:12px;">✏️ ویرایش</a>
										<?php if ( empty( $sec->is_default ) ) : ?>
											<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=persian_oa_delete_secretariat&id=' . (int) $sec->id ), 'persian_oa_delete_secretariat_' . (int) $sec->id ) ); ?>" class="persian-oa-btn persian-oa-btn-outline" style="padding:4px 10px;font-size:12px;color:#dc2626;border-color:#dc2626;" onclick="return confirm('این دبیرخانه حذف شود؟');">🗑️ حذف</a>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
</div>
