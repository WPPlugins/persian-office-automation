<?php
/**
 * Workflow requests list.
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Application\Services\WorkflowService;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;

$mine    = $mine ?? [];
$pending = $pending ?? [];
$all     = $all ?? [];

$status_labels = [
	'pending'  => 'در انتظار',
	'approved' => 'تأیید شده',
	'rejected' => 'رد شده',
];
?>

<div class="persian-oa-wrap">
	<div class="persian-oa-header">
		<div class="persian-oa-header-content">
			<div>
				<h1 class="persian-oa-title">
					<span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '📋' ) ); ?></span>
					درخواست‌های فرآیندی
				</h1>
				<p class="persian-oa-subtitle">ثبت درخواست روی گردش‌کارهای تعریف‌شده و پیگیری تأییدها</p>
			</div>
			<?php if ( current_user_can( 'persian_oa_create_request' ) ) : ?>
			<a class="persian-oa-btn persian-oa-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-requests&action=new' ) ); ?>">➕ درخواست جدید</a>
			<?php endif; ?>
		</div>
	</div>

	<div class="persian-oa-card persian-oa-mb-4">
		<div style="padding:20px;">
			<h3 style="margin-top:0;">در انتظار تأیید من (<?php echo esc_html( (string) count( $pending ) ); ?>)</h3>
			<?php if ( empty( $pending ) ) : ?>
				<p style="color:var(--persian-oa-gray-600);">موردی برای تأیید ندارید.</p>
			<?php else : ?>
				<table class="persian-oa-table">
					<thead><tr><th>عنوان</th><th>درخواست‌کننده</th><th>مرحله</th><th>تاریخ</th><th></th></tr></thead>
					<tbody>
						<?php foreach ( $pending as $item ) : ?>
							<?php $requester = get_userdata( (int) $item->requester_id ); ?>
							<tr>
								<td><?php echo esc_html( $item->title ); ?></td>
								<td><?php echo esc_html( $requester ? $requester->display_name : '-' ); ?></td>
								<td><?php echo esc_html( (string) $item->workflow_step ); ?></td>
								<td><?php echo esc_html( JalaliDate::format( $item->created_at, 'datetime' ) ); ?></td>
								<td><a class="persian-oa-btn persian-oa-btn-outline" href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-requests&action=view&id=' . (int) $item->id ) ); ?>">بررسی</a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>

	<div class="persian-oa-card persian-oa-mb-4">
		<div style="padding:20px;">
			<h3 style="margin-top:0;">درخواست‌های من</h3>
			<?php if ( empty( $mine ) ) : ?>
				<p style="color:var(--persian-oa-gray-600);">هنوز درخواستی ثبت نکرده‌اید.</p>
			<?php else : ?>
				<table class="persian-oa-table">
					<thead><tr><th>عنوان</th><th>وضعیت</th><th>تاریخ</th><th></th></tr></thead>
					<tbody>
						<?php foreach ( $mine as $item ) : ?>
							<tr>
								<td><?php echo esc_html( $item->title ); ?></td>
								<td><?php echo esc_html( $status_labels[ $item->status ] ?? $item->status ); ?></td>
								<td><?php echo esc_html( JalaliDate::format( $item->created_at, 'datetime' ) ); ?></td>
								<td><a class="persian-oa-btn persian-oa-btn-outline" href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-requests&action=view&id=' . (int) $item->id ) ); ?>">مشاهده</a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( current_user_can( 'persian_oa_manage_workflows' ) && ! empty( $all ) ) : ?>
		<div class="persian-oa-card">
			<div style="padding:20px;">
				<h3 style="margin-top:0;">همه درخواست‌ها</h3>
				<table class="persian-oa-table">
					<thead><tr><th>عنوان</th><th>فرآیند</th><th>وضعیت</th><th>تاریخ</th><th></th></tr></thead>
					<tbody>
						<?php foreach ( $all as $item ) : ?>
							<?php $wf = WorkflowService::getDefinition( (string) $item->type ); ?>
							<tr>
								<td><?php echo esc_html( $item->title ); ?></td>
								<td><?php echo esc_html( $wf['name'] ?? $item->type ); ?></td>
								<td><?php echo esc_html( $status_labels[ $item->status ] ?? $item->status ); ?></td>
								<td><?php echo esc_html( JalaliDate::format( $item->created_at, 'datetime' ) ); ?></td>
								<td><a class="persian-oa-btn persian-oa-btn-outline" href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-requests&action=view&id=' . (int) $item->id ) ); ?>">مشاهده</a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
	<?php endif; ?>
</div>
