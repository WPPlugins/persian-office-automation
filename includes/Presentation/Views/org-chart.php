<?php
/**
 * Organizational chart editor and tree.
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Application\Services\OrgChartService;

$nodes = OrgChartService::getNodes();
$tree  = OrgChartService::getTree();

if ( ! function_exists( 'persian_oa_render_org_branch' ) ) {
	/**
	 * @param array<string, mixed> $node Tree node.
	 */
	function persian_oa_render_org_branch( array $node ): void {
		?>
		<li>
			<div class="persian-oa-org-card">
				<strong><?php echo esc_html( $node['name'] ); ?></strong>
				<?php if ( ! empty( $node['title'] ) ) : ?>
					<span><?php echo esc_html( $node['title'] ); ?></span>
				<?php endif; ?>
				<?php if ( ! empty( $node['department'] ) ) : ?>
					<small><?php echo esc_html( $node['department'] ); ?></small>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $node['children'] ) ) : ?>
				<ul>
					<?php foreach ( $node['children'] as $child ) : ?>
						<?php persian_oa_render_org_branch( $child ); ?>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</li>
		<?php
	}
}
?>

<div class="persian-oa-wrap">
	<div class="persian-oa-header">
		<div class="persian-oa-header-content">
			<div>
				<h1 class="persian-oa-title">
					<span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '🌳' ) ); ?></span>
					چارت سازمانی
				</h1>
				<p class="persian-oa-subtitle">تعیین مدیر مستقیم و واحد برای ارجاع خودکار در گردش کار</p>
			</div>
		</div>
	</div>

	<?php if ( ! empty( $_GET['message'] ) && sanitize_text_field( wp_unslash( $_GET['message'] ) ) === 'saved' ) : ?>
		<div class="persian-oa-card" style="background:#d4edda;border-right:4px solid #28a745;margin-bottom:16px;padding:16px;">
			<strong>چارت سازمانی ذخیره شد.</strong>
		</div>
	<?php endif; ?>

	<div class="persian-oa-card" style="margin-bottom:20px;">
		<div style="padding:24px;">
			<h3 style="margin-top:0;">ویرایش ساختار</h3>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="persian_oa_save_org_chart">
				<?php wp_nonce_field( 'persian_oa_save_org_chart', 'persian_oa_org_nonce' ); ?>
				<div class="persian-oa-table-wrapper">
					<table class="persian-oa-table">
						<thead>
							<tr>
								<th>کاربر</th>
								<th>سمت</th>
								<th>واحد / دپارتمان</th>
								<th>مدیر مستقیم</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $nodes as $node ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( $node['name'] ); ?></strong><br>
										<small><?php echo esc_html( $node['email'] ); ?></small>
									</td>
									<td>
										<input type="text" class="persian-oa-input" name="nodes[<?php echo esc_attr( (string) $node['id'] ); ?>][title]" value="<?php echo esc_attr( $node['title'] ); ?>">
									</td>
									<td>
										<input type="text" class="persian-oa-input" name="nodes[<?php echo esc_attr( (string) $node['id'] ); ?>][department]" value="<?php echo esc_attr( $node['department'] ); ?>">
									</td>
									<td>
										<select class="persian-oa-select" name="nodes[<?php echo esc_attr( (string) $node['id'] ); ?>][manager_id]">
											<option value="0">— بدون مدیر —</option>
											<?php foreach ( $nodes as $other ) : ?>
												<?php if ( (int) $other['id'] === (int) $node['id'] ) { continue; } ?>
												<option value="<?php echo esc_attr( (string) $other['id'] ); ?>" <?php selected( (int) $node['manager_id'], (int) $other['id'] ); ?>>
													<?php echo esc_html( $other['name'] ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<button type="submit" class="persian-oa-btn persian-oa-btn-primary persian-oa-mt-4">💾 ذخیره چارت</button>
			</form>
		</div>
	</div>

	<div class="persian-oa-card">
		<div style="padding:24px;">
			<h3 style="margin-top:0;">نمای درختی</h3>
			<?php if ( empty( $tree ) ) : ?>
				<p>کاربری برای نمایش وجود ندارد.</p>
			<?php else : ?>
				<ul class="persian-oa-org-tree">
					<?php foreach ( $tree as $root ) : ?>
						<?php persian_oa_render_org_branch( $root ); ?>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>
</div>

<?php
wp_add_inline_style(
	'persian-oa-admin',
	'.persian-oa-org-tree,.persian-oa-org-tree ul{list-style:none;padding-right:20px;margin:0;}
	.persian-oa-org-card{background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 14px;margin:8px 0;display:inline-flex;flex-direction:column;gap:2px;}
	.persian-oa-org-card small{color:#64748b;}'
);
