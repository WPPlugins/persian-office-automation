<?php
/**
 * Meeting detail, minutes, attendance.
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;

$meeting      = $meeting ?? null;
$participants = $participants ?? [];
if ( ! $meeting ) {
	wp_die( 'جلسه یافت نشد.' );
}

$is_organizer = (int) $meeting->getOrganizerId() === get_current_user_id() || current_user_can( 'persian_oa_manage_meetings' ) || current_user_can( 'manage_options' );
$my_attendance = 'pending';
foreach ( $participants as $p ) {
	if ( (int) $p->user_id === get_current_user_id() ) {
		$my_attendance = $p->attendance ?? 'pending';
	}
}

$status_labels = [
	'scheduled' => 'برنامه‌ریزی شده',
	'held'      => 'برگزار شده',
	'cancelled' => 'لغو شده',
];
$recurrence_labels = [
	'none'    => 'بدون تکرار',
	'daily'   => 'روزانه',
	'weekly'  => 'هفتگی',
	'monthly' => 'ماهانه',
];
$attendance_labels = [
	'pending'  => 'در انتظار',
	'accepted' => 'حضور',
	'declined' => 'عدم حضور',
	'tentative'=> 'احتمالی',
];
$organizer = get_userdata( (int) $meeting->getOrganizerId() );
?>

<div class="persian-oa-wrap">
	<?php
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flash message key.
	$view_msg = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';
	$view_msgs = [
		'minutes_saved'    => 'صورتجلسه و مصوبات با موفقیت ذخیره شد.',
		'attendance_saved' => 'وضعیت حضور شما با موفقیت ثبت شد.',
	];
	if ( isset( $view_msgs[ $view_msg ] ) ) :
	?>
		<div class="persian-oa-alert persian-oa-alert-success" style="margin-bottom:16px;"><?php echo esc_html( $view_msgs[ $view_msg ] ); ?></div>
	<?php endif; ?>
	<div class="persian-oa-header">
		<div class="persian-oa-header-content">
			<div>
				<h1 class="persian-oa-title">
					<span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '📅' ) ); ?></span>
					<?php echo esc_html( $meeting->getTitle() ); ?>
				</h1>
				<p class="persian-oa-subtitle">
					<?php echo esc_html( JalaliDate::format( $meeting->getMeetingDate(), 'datetime' ) ); ?>
					<?php if ( $meeting->getEndDate() ) : ?>
						تا <?php echo esc_html( JalaliDate::format( $meeting->getEndDate(), 'datetime' ) ); ?>
					<?php endif; ?>
					• <?php echo esc_html( $meeting->getLocation() ); ?>
					• <?php echo esc_html( $status_labels[ $meeting->getStatus() ] ?? $meeting->getStatus() ); ?>
					<?php if ( $meeting->getRecurrence() && $meeting->getRecurrence() !== 'none' ) : ?>
						• تکرار: <?php echo esc_html( $recurrence_labels[ $meeting->getRecurrence() ] ?? $meeting->getRecurrence() ); ?>
					<?php endif; ?>
				</p>
			</div>
			<div style="display:flex;gap:8px;">
				<?php if ( $is_organizer ) : ?>
					<a class="persian-oa-btn persian-oa-btn-outline" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=persian-oa-meetings&action=edit&id=' . $meeting->getId() ), 'persian_oa_meeting_edit' ) ); ?>">ویرایش</a>
				<?php endif; ?>
				<a class="persian-oa-btn persian-oa-btn-outline" href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-meetings' ) ); ?>">بازگشت</a>
			</div>
		</div>
	</div>

	<div class="persian-oa-card persian-oa-mb-4">
		<div style="padding:24px;">
			<p><strong>برگزارکننده:</strong> <?php echo esc_html( $organizer ? $organizer->display_name : '-' ); ?></p>
			<div><?php echo wp_kses_post( wpautop( (string) $meeting->getDescription() ) ); ?></div>
		</div>
	</div>

	<div class="persian-oa-card persian-oa-mb-4">
		<div style="padding:24px;">
			<h3 style="margin-top:0;">شرکت‌کنندگان و حضور</h3>
			<?php if ( ! empty( $participants ) ) : ?>
				<table class="persian-oa-table">
					<thead><tr><th>نام</th><th>وضعیت حضور</th></tr></thead>
					<tbody>
						<?php foreach ( $participants as $p ) : ?>
							<tr>
								<td><?php echo esc_html( $p->display_name ?? '-' ); ?></td>
								<td><?php echo esc_html( $attendance_labels[ $p->attendance ?? 'pending' ] ?? $p->attendance ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p style="color: var(--persian-oa-gray-600); margin: 0;">هیچ شرکت‌کننده‌ای برای این جلسه ثبت نشده است.</p>
			<?php endif; ?>

			<?php
			$is_participant = false;
			foreach ( $participants as $p ) {
				if ( (int) $p->user_id === get_current_user_id() ) {
					$is_participant = true;
				}
			}
			?>
			<?php if ( $is_participant ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px;display:flex;gap:8px;align-items:center;">
					<input type="hidden" name="action" value="persian_oa_meeting_attendance">
					<input type="hidden" name="meeting_id" value="<?php echo esc_attr( (string) $meeting->getId() ); ?>">
					<?php wp_nonce_field( 'persian_oa_meeting_attendance', 'persian_oa_attendance_nonce' ); ?>
					<label>پاسخ شما:</label>
					<select name="attendance" class="persian-oa-select" style="max-width:200px;">
						<option value="pending" <?php selected( $my_attendance, 'pending' ); ?>>در انتظار</option>
						<option value="accepted" <?php selected( $my_attendance, 'accepted' ); ?>>حضور دارم</option>
						<option value="declined" <?php selected( $my_attendance, 'declined' ); ?>>نمی‌توانم شرکت کنم</option>
						<option value="tentative" <?php selected( $my_attendance, 'tentative' ); ?>>احتمالی</option>
					</select>
					<button class="persian-oa-btn persian-oa-btn-primary" type="submit">ثبت پاسخ</button>
				</form>
			<?php endif; ?>
		</div>
	</div>

	<div class="persian-oa-card">
		<div style="padding:24px;">
			<h3 style="margin-top:0;">صورتجلسه و مصوبات</h3>
			<?php if ( $is_organizer ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="persian_oa_save_minutes">
					<input type="hidden" name="meeting_id" value="<?php echo esc_attr( (string) $meeting->getId() ); ?>">
					<?php wp_nonce_field( 'persian_oa_save_minutes', 'persian_oa_minutes_nonce' ); ?>
					<div class="persian-oa-form-group">
						<label class="persian-oa-label">صورتجلسه</label>
						<textarea name="minutes" class="persian-oa-textarea" rows="6"><?php echo esc_textarea( (string) $meeting->getMinutes() ); ?></textarea>
					</div>
					<div class="persian-oa-form-group">
						<label class="persian-oa-label">مصوبات</label>
						<textarea name="decisions" class="persian-oa-textarea" rows="5"><?php echo esc_textarea( (string) $meeting->getDecisions() ); ?></textarea>
					</div>
					<button class="persian-oa-btn persian-oa-btn-primary" type="submit">ذخیره صورتجلسه</button>
				</form>
			<?php else : ?>
				<h4>صورتجلسه</h4>
				<div><?php echo $meeting->getMinutes() ? wp_kses_post( wpautop( $meeting->getMinutes() ) ) : '<p>هنوز ثبت نشده.</p>'; ?></div>
				<h4>مصوبات</h4>
				<div><?php echo $meeting->getDecisions() ? wp_kses_post( wpautop( $meeting->getDecisions() ) ) : '<p>هنوز ثبت نشده.</p>'; ?></div>
			<?php endif; ?>
		</div>
	</div>
</div>
