<?php
/**
 * Outgoing letters list template (variables from OutgoingLetterController::renderList()).
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 * @package OfficeAutomation
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
use PersianOfficeAutomation\Application\Services\LetterAccessService;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Domain\Entity\Correspondence;
use PersianOfficeAutomation\Presentation\Controllers\LetterActionController;

// $outgoing_message, $letters, $total, $status_counts, $pagination, $page_args, $filters, $current_user_id set by controller.
$outgoing_flash = [
    'success'   => 'نامه صادره با موفقیت ذخیره شد.',
    'deleted'   => 'پیش‌نویس حذف شد.',
    'cancelled' => 'نامه باطل شد و در سوابق اندیکاتور باقی ماند.',
];
$statusConfig = [
    'draft'     => [ 'label' => 'پیش‌نویس', 'class' => 'primary', 'icon' => '📝', 'color' => '#6366f1' ],
    'pending'   => [ 'label' => 'در انتظار تایید', 'class' => 'warning', 'icon' => '⏳', 'color' => '#f59e0b' ],
    'approved'  => [ 'label' => 'ارسال شده', 'class' => 'success', 'icon' => '✅', 'color' => '#10b981' ],
    'rejected'  => [ 'label' => 'رد شده', 'class' => 'danger', 'icon' => '❌', 'color' => '#ef4444' ],
    'archived'  => [ 'label' => 'بایگانی شده', 'class' => 'secondary', 'icon' => '🗄️', 'color' => '#64748b' ],
    'cancelled' => [ 'label' => 'باطل شده', 'class' => 'danger', 'icon' => '🚫', 'color' => '#991b1b' ],
];
$card_styles = [
    'draft'    => [ '#e0e7ff, #c7d2fe', '#4f46e5' ],
    'pending'  => [ '#fef3c7, #fde68a', '#92400e' ],
    'approved' => [ '#d1fae5, #a7f3d0', '#065f46' ],
    'rejected' => [ '#fee2e2, #fecaca', '#991b1b' ],
];
?>

<div class="persian-oa-wrap">
    <?php if ( isset( $outgoing_flash[ $outgoing_message ] ) ) : ?>
        <div class="persian-oa-alert persian-oa-alert-success" style="margin-bottom:16px;"><?php echo esc_html( $outgoing_flash[ $outgoing_message ] ); ?></div>
    <?php endif; ?>

    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '📤' ) ); ?></span>
                    نامه‌های صادره
                </h1>
                <p class="persian-oa-subtitle">
                    <?php echo esc_html( JalaliDate::convertNumbers( number_format( $total ) ) ); ?> نامه •
                    <?php echo esc_html( JalaliDate::now( 'l، j F Y' ) ); ?>
                </p>
            </div>
            <div style="display: flex; gap: 12px;">
                <?php if ( current_user_can( 'persian_oa_create_letter' ) || current_user_can( 'manage_options' ) ) { ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-outgoing&action=new' ) ); ?>" class="persian-oa-btn persian-oa-btn-primary">
                    ➕ نامه صادره جدید
                </a>
                <?php } ?>
                <?php if ( ! empty( $export_csv_url ) ) : ?>
                <a href="<?php echo esc_url( $export_csv_url ); ?>" class="persian-oa-btn persian-oa-btn-outline">📊 خروجی اکسل (CSV)</a>
                <?php endif; ?>
                <button class="persian-oa-btn persian-oa-btn-outline" onclick="window.print()">🖨️ چاپ لیست</button>
            </div>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 16px; margin-bottom: 24px;">
        <?php foreach ( $card_styles as $status_key => $style ) :
            $card_args = [ 'page' => 'persian-oa-outgoing', 'status' => $status_key, 'persian_oa_list_nonce' => wp_create_nonce( 'persian_oa_outgoing_list' ) ];
            if ( ! empty( $outgoing_secretariat ) ) {
                $card_args['secretariat_id'] = (int) $outgoing_secretariat;
            }
        ?>
            <a href="<?php echo esc_url( add_query_arg( $card_args, admin_url( 'admin.php' ) ) ); ?>"
               style="text-decoration:none;background: linear-gradient(135deg, <?php echo esc_attr( $style[0] ); ?>); padding: 20px; border-radius: var(--persian-oa-radius-lg); box-shadow: var(--persian-oa-shadow-sm);">
                <div style="font-size: 14px; color: <?php echo esc_attr( $style[1] ); ?>; font-weight: 600; margin-bottom: 8px;"><?php echo esc_html( $statusConfig[ $status_key ]['icon'] . ' ' . $statusConfig[ $status_key ]['label'] ); ?></div>
                <div style="font-size: 32px; font-weight: 800; color: <?php echo esc_attr( $style[1] ); ?>;"><?php echo esc_html( JalaliDate::convertNumbers( (string) $status_counts[ $status_key ] ) ); ?></div>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="persian-oa-card persian-oa-mb-4">
            <form method="get" style="padding: 20px; display: flex; gap: 12px; flex-wrap: wrap; align-items: center;">
            <input type="hidden" name="page" value="persian-oa-outgoing">
            <input type="text" name="s" class="persian-oa-input" style="flex:1;min-width:220px;" placeholder="🔍 موضوع، شماره، گیرنده یا عطف..." value="<?php echo esc_attr( $filters['search'] ); ?>">
            <?php if ( ! empty( $secretariats ) && count( $secretariats ) > 1 ) : ?>
            <select name="secretariat_id" class="persian-oa-select" style="width:180px;">
                <option value="0">همه دبیرخانه‌ها</option>
                <?php foreach ( $secretariats as $sec ) : ?>
                    <option value="<?php echo esc_attr( (string) $sec->id ); ?>" <?php selected( $outgoing_secretariat ?? 0, (int) $sec->id ); ?>>
                        <?php echo esc_html( (string) $sec->name ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            <select name="status" class="persian-oa-select" style="width:160px;">
                <option value="">همه وضعیت‌ها</option>
                <?php foreach ( $statusConfig as $status_key => $config ) : ?>
                    <option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( $filters['status'], $status_key ); ?>><?php echo esc_html( $config['label'] ); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="date_from" class="persian-oa-input" style="width:130px;" placeholder="از 1405/01/01" value="<?php echo esc_attr( $outgoing_date_from_raw ?? '' ); ?>">
            <input type="text" name="date_to" class="persian-oa-input" style="width:130px;" placeholder="تا 1405/12/29" value="<?php echo esc_attr( $outgoing_date_to_raw ?? '' ); ?>">
            <button type="submit" class="persian-oa-btn persian-oa-btn-primary">فیلتر</button>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-outgoing' ) ); ?>" class="persian-oa-btn persian-oa-btn-outline">پاک کردن</a>
        </form>
    </div>

    <?php if ( ! empty( $letters ) ) { ?>
        <div class="persian-oa-card">
            <?php foreach ( $letters as $letter ) {
                $entity = Correspondence::fromArray( (array) $letter );
                $config = $statusConfig[ $letter->status ] ?? $statusConfig['draft'];
                $can_edit_row    = LetterAccessService::canEdit( $entity, $current_user_id ) && ! in_array( (string) $letter->status, [ 'approved', 'archived', 'cancelled' ], true );
                $can_approve_row = $letter->status === 'pending' && LetterAccessService::canApproveOutgoing( $entity, $current_user_id );
            ?>
                <div style="padding: 24px 28px; border-bottom: 1px solid var(--persian-oa-gray-200); position: relative;">
                    <div style="position: absolute; right: -1px; top: 0; bottom: 0; width: 4px; background: linear-gradient(180deg, <?php echo esc_attr( $config['color'] ); ?>, transparent);"></div>
                    <div style="display: flex; justify-content: space-between; align-items: start; gap: 16px; flex-wrap: wrap;">
                        <div style="flex: 1;">
                            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 10px;">
                                <span style="font-size: 18px; font-weight: 800; color: var(--persian-oa-primary);">#<?php echo esc_html( JalaliDate::convertNumbers( $letter->number ) ); ?></span>
                                <span class="persian-oa-badge persian-oa-badge-<?php echo esc_attr( $config['class'] ); ?>"><?php echo esc_html( $config['icon'] . ' ' . $config['label'] ); ?></span>
                            </div>
                            <h3 style="font-size: 19px; font-weight: 700; color: var(--persian-oa-gray-900); margin: 0 0 8px 0;"><?php echo esc_html( $letter->subject ); ?></h3>
                            <div style="font-size: 14px; color: var(--persian-oa-gray-600);">
                                <?php if ( ! empty( $letter->recipient ) ) : ?>📤 گیرنده: <strong><?php echo esc_html( $letter->recipient ); ?></strong> • <?php endif; ?>
                                <?php if ( ! empty( $letter->reference_number ) ) : ?>↩️ عطف: <?php echo esc_html( JalaliDate::convertNumbers( $letter->reference_number ) ); ?> • <?php endif; ?>
                                📅 <?php echo esc_html( JalaliDate::format( $letter->letter_date ?: $letter->created_at, 'date' ) ); ?>
                            </div>
                        </div>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-outgoing&action=view&id=' . absint( $letter->id ) ) ); ?>" class="persian-oa-btn <?php echo esc_attr( $can_approve_row ? 'persian-oa-btn-success' : 'persian-oa-btn-outline' ); ?>" style="padding: 8px 16px; font-size: 13px;">
                                <?php echo esc_html( $can_approve_row ? '✅ بررسی و تایید' : '👁️ مشاهده' ); ?>
                            </a>
                            <?php if ( $can_edit_row ) { ?>
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-outgoing&action=edit&id=' . absint( $letter->id ) ) ); ?>" class="persian-oa-btn persian-oa-btn-primary" style="padding: 8px 16px; font-size: 13px;">✏️ ویرایش</a>
                            <?php } ?>
                            <?php if ( LetterAccessService::canDelete( $entity, $current_user_id ) ) { ?>
                                <a href="<?php echo esc_url( LetterActionController::deleteUrl( (int) $letter->id ) ); ?>" class="persian-oa-btn persian-oa-btn-outline" style="padding: 8px 16px; font-size: 13px; color: #dc2626; border-color: #dc2626;" onclick="return confirm('<?php echo esc_js( $letter->status === 'draft' ? 'آیا از حذف این پیش‌نویس اطمینان دارید؟' : 'این نامه باطل می‌شود و شماره آن در سوابق باقی می‌ماند. ادامه می‌دهید؟' ); ?>');"><?php echo esc_html( $letter->status === 'draft' ? '🗑️ حذف' : '🚫 ابطال' ); ?></a>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            <?php } ?>
            <?php UIHelper::renderPagination( (int) $pagination['page'], (int) $pagination['total_pages'], $page_args ); ?>
        </div>
    <?php } else { ?>
        <div class="persian-oa-card">
            <div style="padding: 80px; text-align: center;">
                <div style="font-size: 72px; margin-bottom: 24px;">📤</div>
                <h3 style="font-size: 24px; font-weight: 700; color: var(--persian-oa-gray-900); margin-bottom: 12px;">نامه‌ای یافت نشد</h3>
                <?php if ( current_user_can( 'persian_oa_create_letter' ) || current_user_can( 'manage_options' ) ) { ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-outgoing&action=new' ) ); ?>" class="persian-oa-btn persian-oa-btn-primary persian-oa-btn-lg">➕ ثبت نامه صادره جدید</a>
                <?php } ?>
            </div>
        </div>
    <?php } ?>
</div>
