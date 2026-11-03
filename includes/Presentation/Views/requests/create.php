<?php
/**
 * Create workflow request.
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Application\Services\AttachmentUploadService;
use PersianOfficeAutomation\Common\UIHelper;

$workflows = $workflows ?? [];
?>

<div class="persian-oa-wrap">
	<div class="persian-oa-header">
		<div class="persian-oa-header-content">
			<div>
				<h1 class="persian-oa-title">
					<span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '📋' ) ); ?></span>
					ثبت درخواست فرآیندی
				</h1>
			</div>
			<a class="persian-oa-btn persian-oa-btn-outline" href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-requests' ) ); ?>">بازگشت</a>
		</div>
	</div>

	<div class="persian-oa-card">
		<div style="padding:28px;max-width:720px;">
			<?php if ( empty( $workflows ) ) : ?>
				<p>هیچ فرآیند فعالی تعریف نشده است. ابتدا از تنظیمات → گردش کار یک فرآیند بسازید.</p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="persian_oa_create_request">
					<?php wp_nonce_field( 'persian_oa_create_request', 'persian_oa_request_nonce' ); ?>

					<div class="persian-oa-form-group">
						<label class="persian-oa-label required">فرآیند</label>
						<select name="workflow_id" class="persian-oa-select" required>
							<?php foreach ( $workflows as $wf ) : ?>
								<option value="<?php echo esc_attr( $wf['id'] ); ?>">
									<?php echo esc_html( $wf['name'] . ' — ' . count( $wf['steps'] ?? [] ) . ' مرحله' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="persian-oa-form-group">
						<label class="persian-oa-label required">عنوان</label>
						<input type="text" name="title" class="persian-oa-input" required>
					</div>

					<div class="persian-oa-form-group">
						<label class="persian-oa-label">شرح</label>
						<textarea name="description" class="persian-oa-textarea" rows="5"></textarea>
					</div>

					<div class="persian-oa-form-grid">
						<div class="persian-oa-form-group">
							<label class="persian-oa-label">مبلغ (اختیاری)</label>
							<input type="number" step="0.01" name="amount" class="persian-oa-input">
						</div>
						<div class="persian-oa-form-group">
							<label class="persian-oa-label">از تاریخ</label>
							<input type="text" name="from_date" class="persian-oa-input jalali-datepicker" readonly>
						</div>
						<div class="persian-oa-form-group">
							<label class="persian-oa-label">تا تاریخ</label>
							<input type="text" name="to_date" class="persian-oa-input jalali-datepicker" readonly>
						</div>
					</div>

					<div class="persian-oa-form-group">
						<label class="persian-oa-label">پیوست</label>
						<input type="file" name="attachments[]" multiple accept="<?php echo esc_attr( AttachmentUploadService::acceptAttribute() ); ?>">
					</div>

					<button type="submit" class="persian-oa-btn persian-oa-btn-primary">ارسال برای تأیید</button>
				</form>
			<?php endif; ?>
		</div>
	</div>
</div>
