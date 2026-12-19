<?php
/**
 * Users Management View
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Common\UIHelper;

if ( ! current_user_can( 'persian_oa_manage_users' ) ) {
	wp_die( 'شما مجوز مدیریت کاربران را ندارید.', '', [ 'response' => 403 ] );
}

$is_wp_admin     = current_user_can( 'manage_options' );
$current_user_id = get_current_user_id();

$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$args   = [
	'number'  => 30,
	'offset'  => ( $paged - 1 ) * 30,
	'orderby' => 'display_name',
	'order'   => 'ASC',
];
if ( $search !== '' ) {
	$args['search']         = '*' . $search . '*';
	$args['search_columns'] = [ 'user_login', 'user_email', 'display_name' ];
}
$user_query = new WP_User_Query( $args );
$users      = $user_query->get_results();
$total      = (int) $user_query->get_total();
$total_pages = max( 1, (int) ceil( $total / 30 ) );
$total_users = count_users();

$plugin_roles = $is_wp_admin
	? [
		'administrator'      => 'مدیر وردپرس',
		'persian_oa_manager' => 'مدیر دبیرخانه',
		'persian_oa_staff'   => 'کارشناس دبیرخانه',
		'persian_oa_user'    => 'کاربر دبیرخانه',
		'editor'             => 'ویرایشگر',
		'author'             => 'نویسنده',
		'subscriber'         => 'مشترک',
	]
	: [
		'persian_oa_manager' => 'مدیر دبیرخانه',
		'persian_oa_staff'   => 'کارشناس دبیرخانه',
		'persian_oa_user'    => 'کاربر دبیرخانه',
		'subscriber'         => 'مشترک',
	];
?>

<div class="persian-oa-wrap">
	<div class="persian-oa-header">
		<div class="persian-oa-header-content">
			<div>
				<h1 class="persian-oa-title">
					<span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '👥' ) ); ?></span>
					مدیریت کاربران
				</h1>
				<p class="persian-oa-subtitle">
					مجموع <?php echo esc_html( number_format_i18n( $total_users['total_users'] ) ); ?> کاربر —
					تخصیص نقش دبیرخانه و جستجو
				</p>
			</div>
			<?php if ( current_user_can( 'create_users' ) ) : ?>
			<button class="persian-oa-btn persian-oa-btn-primary" onclick="location.href='<?php echo esc_js( esc_url( admin_url( 'user-new.php' ) ) ); ?>'">
				➕ کاربر جدید
			</button>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( ! empty( $_GET['message'] ) && sanitize_text_field( wp_unslash( $_GET['message'] ) ) === 'saved' ) : ?>
		<div class="persian-oa-card" style="background:#d4edda;border-right:4px solid #28a745;margin-bottom:16px;padding:16px;">
			<strong>نقش کاربران ذخیره شد.</strong>
		</div>
	<?php endif; ?>

	<form method="get" style="margin-bottom:16px;display:flex;gap:8px;">
		<input type="hidden" name="page" value="persian-oa-users">
		<input type="search" name="s" class="persian-oa-input" value="<?php echo esc_attr( $search ); ?>" placeholder="جستجوی نام یا ایمیل...">
		<button class="persian-oa-btn persian-oa-btn-outline" type="submit">جستجو</button>
	</form>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="persian_oa_save_user_roles">
		<?php wp_nonce_field( 'persian_oa_save_user_roles', 'persian_oa_users_nonce' ); ?>

		<div style="display: grid; gap: 16px;">
			<?php foreach ( $users as $user ) : ?>
				<?php
				$user_roles   = array_values( (array) $user->roles );
				$managed_hit  = array_values( array_intersect( $user_roles, array_keys( $plugin_roles ) ) );
				$current_role = ! empty( $managed_hit ) ? $managed_hit[0] : ( ! empty( $user_roles ) ? $user_roles[0] : 'subscriber' );
				?>
				<div class="persian-oa-card">
					<div style="padding: 20px; display: flex; align-items: center; gap: 20px; flex-wrap: wrap;">
						<div style="width: 56px; height: 56px; border-radius: 50%; background: linear-gradient(135deg, var(--persian-oa-primary), var(--persian-oa-primary-dark)); color: white; display: flex; align-items: center; justify-content: center; font-size: 22px; font-weight: 700;">
							<?php echo esc_html( mb_substr( (string) $user->display_name, 0, 1 ) ); ?>
						</div>
						<div style="flex: 1;">
							<h3 style="margin: 0 0 6px;"><?php echo esc_html( $user->display_name ); ?></h3>
							<div style="font-size: 14px; color: var(--persian-oa-gray-600);">
								<?php echo esc_html( $user->user_email ); ?> • <?php echo esc_html( $user->user_login ); ?>
							</div>
						</div>
						<?php
						$managed_roles = array_keys( $plugin_roles );
						$has_other_role = ! empty( array_diff( (array) $user->roles, $managed_roles ) );
						$locked_user = ! $is_wp_admin && (
							(int) $user->ID === $current_user_id
							|| user_can( $user, 'manage_options' )
							|| user_can( $user, 'edit_posts' )
							|| $has_other_role
						);
						?>
						<?php if ( $locked_user ) : ?>
							<select class="persian-oa-select" style="min-width:200px;" disabled>
								<option selected><?php echo esc_html( $current_role === 'administrator' ? 'مدیر وردپرس' : ( $plugin_roles[ $current_role ] ?? $current_role ) ); ?></option>
							</select>
						<?php else : ?>
							<select name="user_role[<?php echo esc_attr( (string) $user->ID ); ?>]" class="persian-oa-select" style="min-width:200px;">
								<?php foreach ( $plugin_roles as $slug => $label ) : ?>
									<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $current_role, $slug ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
								<?php if ( ! isset( $plugin_roles[ $current_role ] ) ) : ?>
									<option value="<?php echo esc_attr( $current_role ); ?>" selected><?php echo esc_html( $current_role ); ?></option>
								<?php endif; ?>
							</select>
						<?php endif; ?>
						<?php if ( current_user_can( 'edit_user', $user->ID ) ) : ?>
							<a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>" class="persian-oa-btn persian-oa-btn-outline">ویرایش پروفایل</a>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>

		<button type="submit" class="persian-oa-btn persian-oa-btn-primary persian-oa-mt-4">💾 ذخیره نقش‌ها</button>
	</form>

	<?php if ( $total_pages > 1 ) : ?>
		<div style="margin-top:16px;display:flex;gap:8px;">
			<?php if ( $paged > 1 ) : ?>
				<a class="persian-oa-btn persian-oa-btn-outline" href="<?php echo esc_url( add_query_arg( [ 'page' => 'persian-oa-users', 's' => $search, 'paged' => $paged - 1 ] ) ); ?>">قبلی</a>
			<?php endif; ?>
			<span>صفحه <?php echo esc_html( (string) $paged ); ?> از <?php echo esc_html( (string) $total_pages ); ?></span>
			<?php if ( $paged < $total_pages ) : ?>
				<a class="persian-oa-btn persian-oa-btn-outline" href="<?php echo esc_url( add_query_arg( [ 'page' => 'persian-oa-users', 's' => $search, 'paged' => $paged + 1 ] ) ); ?>">بعدی</a>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>
