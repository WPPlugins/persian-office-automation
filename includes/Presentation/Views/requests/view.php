<?php
/**
 * View / decide a workflow request.
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\ProtectedFileHelper;
use PersianOfficeAutomation\Common\UIHelper;

$request   = $request ?? null;
$approvals = $approvals ?? [];
$workflow  = $workflow ?? null;
$due       = $due ?? null;
if ( ! $request ) {
	wp_die( 'درخواست یافت نشد.' );
}

$requester = get_userdata( (int) $request->requester_id );
$can_decide = $request->status === 'pending' && ( (int) $request->current_approver === get_current_user_id() || current_user_can( 'persian_oa_manage_workflows' ) );
$status_labels = [
	'pending'  => 'در انتظار',
	'approved' => 'تأیید شده',
	'rejected' => 'رد شده',
	'returned' => 'برگشت برای اصلاح',
];
?>

<div class="persian-oa-wrap">
	<div class="persian-oa-header">
		<div class="persian-oa-header-content">
			<div>
				<h1 class="persian-oa-title">
					<span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '📋' ) ); ?></span>
					<?php echo esc_html( $request->title ); ?>
				</h1>
				<p class="persian-oa-subtitle">
					فرآیند: <?php echo esc_html( $workflow['name'] ?? $request->type ); ?>
					• وضعیت: <?php echo esc_html( $status_labels[ $request->status ] ?? $request->status ); ?>
					<?php if ( $due ) : ?>
						• مهلت SLA: <?php echo esc_html( JalaliDate::format( $due->format( 'Y-m-d H:i:s' ), 'datetime' ) ); ?>
					<?php endif; ?>
				</p>
			</div>
			<a class="persian-oa-btn persian-oa-btn-outline" href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-requests' ) ); ?>">بازگشت</a>
		</div>
	</div>

	<div class="persian-oa-card persian-oa-mb-4">
		<div style="padding:24px;">
			<p><strong>درخواست‌کننده:</strong> <?php echo esc_html( $requester ? $requester->display_name : '-' ); ?></p>
			<p><strong>تاریخ ثبت:</strong> <?php echo esc_html( JalaliDate::format( $request->created_at, 'datetime' ) ); ?></p>
			<?php if ( $request->amount ) : ?>
				<p><strong>مبلغ:</strong> <?php echo esc_html( number_format_i18n( (float) $request->amount ) ); ?></p>
			<?php endif; ?>
			<?php if ( $request->from_date || $request->to_date ) : ?>
				<p><strong>بازه:</strong>
					<?php echo esc_html( $request->from_date ? JalaliDate::format( $request->from_date, 'date' ) : '-' ); ?>
					تا
					<?php echo esc_html( $request->to_date ? JalaliDate::format( $request->to_date, 'date' ) : '-' ); ?>
				</p>
			<?php endif; ?>
			<div><?php echo wp_kses_post( wpautop( (string) $request->description ) ); ?></div>
			<?php
			$request_files = json_decode( (string) $request->attachments, true );
			if ( is_array( $request_files ) && $request_files ) :
				?>
				<p><strong>پیوست‌ها:</strong></p>
				<ul>
					<?php foreach ( $request_files as $file_index => $request_file ) : ?>
						<li><a href="<?php echo esc_url( ProtectedFileHelper::download_url( ProtectedFileHelper::KIND_REQUEST, (int) $request->id, (int) $file_index ) ); ?>"><?php echo esc_html( (string) ( $request_file['name'] ?? 'فایل' ) ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>

	<div class="persian-oa-card persian-oa-mb-4">
		<div style="padding:24px;">
			<h3 style="margin-top:0;">مراحل تأیید</h3>
			<table class="persian-oa-table">
				<thead><tr><th>مرحله</th><th>تأییدکننده</th><th>وضعیت</th><th>نظر</th><th>تاریخ</th></tr></thead>
				<tbody>
					<?php foreach ( $approvals as $row ) : ?>
						<?php $approver = get_userdata( (int) $row->approver_id ); ?>
						<tr>
							<td><?php echo esc_html( (string) $row->step_number ); ?></td>
							<td><?php echo esc_html( $approver ? $approver->display_name : '-' ); ?></td>
							<td><?php echo esc_html( $status_labels[ $row->status ] ?? $row->status ); ?></td>
							<td><?php echo esc_html( $row->comments ?: '-' ); ?></td>
							<td><?php echo $row->approved_at ? esc_html( JalaliDate::format( $row->approved_at, 'datetime' ) ) : '—'; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>

	<?php if ( $can_decide ) : ?>
		<div class="persian-oa-card">
			<div style="padding:24px;max-width:640px;">
				<h3 style="margin-top:0;">اقدام شما</h3>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="persian_oa_decide_request">
					<input type="hidden" name="request_id" value="<?php echo esc_attr( (string) $request->id ); ?>">
					<?php wp_nonce_field( 'persian_oa_decide_request', 'persian_oa_request_decide_nonce' ); ?>
					<textarea name="comments" class="persian-oa-textarea" rows="3" placeholder="توضیح تأیید یا رد..."></textarea>
					<div style="display:flex;gap:12px;margin-top:12px;">
						<button type="submit" name="decision" value="approved" class="persian-oa-btn persian-oa-btn-primary">تأیید</button>
						<button type="submit" name="decision" value="rejected" class="persian-oa-btn persian-oa-btn-outline" style="color:#b91c1c;">رد</button>
						<button type="submit" name="decision" value="returned" class="persian-oa-btn persian-oa-btn-outline">برگشت به مرحله قبل</button>
					</div>
				</form>
			</div>
		</div>
	<?php endif; ?>
</div>
