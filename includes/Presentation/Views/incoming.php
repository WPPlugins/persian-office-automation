<?php
/**
 * Incoming letters list template (variables from IncomingLetterController::renderList()).
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Common\Constants;
use PersianOfficeAutomation\Application\Services\LetterAccessService;
use PersianOfficeAutomation\Domain\Entity\Correspondence;
use PersianOfficeAutomation\Presentation\Controllers\LetterActionController;

// $incoming_message, $letters, $total, $pagination, $page_args, filters and $current_user_id set by controller.
if ( ! isset( $incoming_priority_filter ) ) {
	$incoming_priority_filter = '';
}

$incoming_flash = [
	'success'   => 'نامه با موفقیت ذخیره شد.',
	'deleted'   => 'پیش‌نویس حذف شد.',
	'cancelled' => 'نامه باطل شد و در سوابق اندیکاتور باقی ماند.',
];
if ( isset( $incoming_flash[ $incoming_message ] ) ) {
	echo '<div class="persian-oa-card persian-oa-mb-4" style="background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%); border-right: 4px solid #10b981;">';
	echo '<div style="padding: 20px;"><strong style="color: #065f46;">✅</strong> <span style="color: #047857;">' . esc_html( $incoming_flash[ $incoming_message ] ) . '</span></div>';
	echo '</div>';
}
?>

<div class="persian-oa-wrap">
    <!-- Header -->
    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '📥' ) ); ?></span>
                    نامه‌های وارده
                </h1>
                <p class="persian-oa-subtitle">
                    مجموع <?php echo esc_html( number_format( $total ) ); ?> نامه وارده در سیستم • 
                    تاریخ: <?php echo esc_html(JalaliDate::now('l، j F Y')); ?>
                </p>
            </div>
            <div style="display: flex; gap: 12px;">
                <?php if (current_user_can('persian_oa_create_letter') || current_user_can('manage_options')) { ?>
                <a href="?page=persian-oa-incoming-letters&action=new" class="persian-oa-btn persian-oa-btn-primary">
                    ➕ نامه وارده جدید
                </a>
                <?php } ?>
                <?php if ( ! empty( $export_csv_url ) ) : ?>
                <a href="<?php echo esc_url( $export_csv_url ); ?>" class="persian-oa-btn persian-oa-btn-outline">
                    📊 خروجی اکسل (CSV)
                </a>
                <?php endif; ?>
                <button class="persian-oa-btn persian-oa-btn-outline" onclick="window.print()">
                    🖨️ چاپ لیست
                </button>
            </div>
        </div>
    </div>

    <!-- Filters Card -->
    <div class="persian-oa-card persian-oa-mb-4" style="animation-delay: 0.1s;">
        <div style="padding: 24px;">
            <form method="get" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; align-items: end;">
                <input type="hidden" name="page" value="persian-oa-incoming-letters">
                
                <div style="grid-column: span 2;">
                    <label style="display: block; font-size: 13px; font-weight: 600; color: var(--persian-oa-gray-700); margin-bottom: 6px;">
                        🔍 جستجو
                    </label>
                    <input type="text" name="s" class="persian-oa-input" placeholder="موضوع، شماره، فرستنده، عطف، برچسب..." value="<?php echo esc_attr( $incoming_search_value ); ?>">
                </div>

                <?php if ( ! empty( $secretariats ) && count( $secretariats ) > 1 ) : ?>
                <div>
                    <label style="display: block; font-size: 13px; font-weight: 600; color: var(--persian-oa-gray-700); margin-bottom: 6px;">
                        🏢 دبیرخانه
                    </label>
                    <select name="secretariat_id" class="persian-oa-select">
                        <option value="0">همه دبیرخانه‌ها</option>
                        <?php foreach ( $secretariats as $sec ) : ?>
                            <option value="<?php echo esc_attr( (string) $sec->id ); ?>" <?php selected( $incoming_secretariat ?? 0, (int) $sec->id ); ?>>
                                <?php echo esc_html( (string) $sec->name ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div>
                    <label style="display: block; font-size: 13px; font-weight: 600; color: var(--persian-oa-gray-700); margin-bottom: 6px;">
                        📊 وضعیت
                    </label>
                    <select name="status" class="persian-oa-select">
                        <option value="">همه</option>
                        <option value="draft" <?php selected( $incoming_status_filter, 'draft' ); ?>>پیش‌نویس</option>
                        <option value="pending" <?php selected( $incoming_status_filter, 'pending' ); ?>>در انتظار</option>
                        <option value="approved" <?php selected( $incoming_status_filter, 'approved' ); ?>>تایید شده</option>
                        <option value="rejected" <?php selected( $incoming_status_filter, 'rejected' ); ?>>رد شده</option>
                        <option value="archived" <?php selected( $incoming_status_filter, 'archived' ); ?>>بایگانی شده</option>
                        <option value="cancelled" <?php selected( $incoming_status_filter, 'cancelled' ); ?>>باطل شده</option>
                    </select>
                </div>

                <div>
                    <label style="display: block; font-size: 13px; font-weight: 600; color: var(--persian-oa-gray-700); margin-bottom: 6px;">
                        ⚡ اولویت
                    </label>
                    <select name="priority" class="persian-oa-select">
                        <option value="">همه</option>
                        <option value="low" <?php selected( $incoming_priority_filter, 'low' ); ?>>کم</option>
                        <option value="medium" <?php selected( $incoming_priority_filter, 'medium' ); ?>>متوسط</option>
                        <option value="high" <?php selected( $incoming_priority_filter, 'high' ); ?>>زیاد</option>
                        <option value="urgent" <?php selected( $incoming_priority_filter, 'urgent' ); ?>>فوری</option>
                    </select>
                </div>

                <div>
                    <label style="display: block; font-size: 13px; font-weight: 600; color: var(--persian-oa-gray-700); margin-bottom: 6px;">
                        📋 دسته‌بندی
                    </label>
                    <select name="category" class="persian-oa-select">
                        <option value="">همه</option>
                        <?php foreach ( get_option( 'persian_oa_incoming_categories', Constants::LETTER_TYPES ) as $cat_key => $cat_lbl ) : ?>
                            <option value="<?php echo esc_attr( (string) $cat_key ); ?>" <?php selected( $incoming_category_filter ?? '', (string) $cat_key ); ?>>
                                <?php echo esc_html( (string) $cat_lbl ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label style="display: block; font-size: 13px; font-weight: 600; color: var(--persian-oa-gray-700); margin-bottom: 6px;">
                        📅 از تاریخ
                    </label>
                    <input type="text" name="date_from" class="persian-oa-input" placeholder="1405/01/01" value="<?php echo esc_attr( $incoming_date_from_raw ?? '' ); ?>">
                </div>

                <div>
                    <label style="display: block; font-size: 13px; font-weight: 600; color: var(--persian-oa-gray-700); margin-bottom: 6px;">
                        📅 تا تاریخ
                    </label>
                    <input type="text" name="date_to" class="persian-oa-input" placeholder="1405/12/29" value="<?php echo esc_attr( $incoming_date_to_raw ?? '' ); ?>">
                </div>

                <div style="display:flex;gap:8px;">
                    <button type="submit" class="persian-oa-btn persian-oa-btn-primary">فیلتر</button>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-incoming-letters' ) ); ?>" class="persian-oa-btn persian-oa-btn-outline">پاک</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Letters Grid -->
    <?php if (!empty($letters)) { ?>
        <div style="display: grid; gap: 20px;">
            <?php foreach ($letters as $letter) { 
                $letter_entity = Correspondence::fromArray( (array) $letter );
                $statusColors = [
                    'pending' => 'warning',
                    'approved' => 'success',
                    'rejected' => 'danger',
                    'draft' => 'primary',
                    'archived' => 'secondary',
                    'cancelled' => 'danger'
                ];
                $statusLabels = [
                    'pending' => 'در انتظار پاسخ',
                    'approved' => 'تایید و پاسخ داده شده',
                    'rejected' => 'رد شده',
                    'draft' => 'پیش‌نویس',
                    'archived' => 'بایگانی شده',
                    'cancelled' => 'باطل شده'
                ];
                $priorityIcons = [
                    'low' => '🟢',
                    'normal' => '🟡',
                    'medium' => '🟡',
                    'high' => '🟠',
                    'urgent' => '🔴'
                ];
                $priorityLabels = [
                    'low' => 'کم',
                    'normal' => 'عادی',
                    'medium' => 'متوسط',
                    'high' => 'زیاد',
                    'urgent' => 'فوری'
                ];
            ?>
                <div class="persian-oa-card" style="animation-delay: 0.<?php echo esc_attr( (string) array_search( $letter, $letters, true ) ); ?>s;">
                    <div style="padding: 28px; position: relative;">
                        <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 20px;">
                            <div>
                                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                                    <span style="font-size: 20px; font-weight: 800; color: var(--persian-oa-primary);">
                                        #<?php echo esc_html( JalaliDate::convertNumbers( $letter->number ) ); ?>
                                    </span>
                                    <span class="persian-oa-badge persian-oa-badge-<?php echo esc_attr( $statusColors[ $letter->status ] ?? 'primary' ); ?>">
                                        <?php echo esc_html( $statusLabels[ $letter->status ] ?? 'نامشخص' ); ?>
                                    </span>
                                    <?php if (!empty($letter->priority)) { ?>
                                        <span class="persian-oa-badge persian-oa-badge-warning">
                                            <?php echo esc_html($priorityIcons[$letter->priority] ?? ''); ?> <?php echo esc_html($priorityLabels[$letter->priority] ?? $letter->priority); ?>
                                        </span>
                                    <?php } ?>
                                </div>
                                
                                <h3 style="font-size: 22px; font-weight: 700; color: var(--persian-oa-gray-900); margin: 0 0 12px 0;">
                                    <?php echo esc_html($letter->subject); ?>
                                </h3>
                                
                                <div style="display: flex; gap: 24px; color: var(--persian-oa-gray-600); font-size: 14px;">
                                    <?php 
                                        $categories = get_option('persian_oa_incoming_categories', Constants::LETTER_TYPES);
                                        $catLabel = $categories[$letter->category] ?? $letter->category;
                                    ?>
                                    <?php if ($catLabel): ?>
                                        <span>📋 <strong><?php echo esc_html($catLabel); ?></strong></span>
                                    <?php endif; ?>
                                    <span>👤 فرستنده: <strong><?php echo esc_html($letter->sender ?? 'نامشخص'); ?></strong></span>
                                    <span>📅 تاریخ: <strong><?php echo esc_html( JalaliDate::format( $letter->letter_date ?: $letter->created_at, 'date' ) ); ?></strong></span>
                                    <span>🕐 زمان: <strong><?php echo esc_html(JalaliDate::timeAgo($letter->created_at)); ?></strong></span>
                                </div>
                            </div>
                            
                            <div style="display: flex; gap: 8px;">
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-incoming-letters&action=view&id=' . absint( $letter->id ) ) ); ?>" class="persian-oa-btn persian-oa-btn-outline" style="padding: 10px 16px; font-size: 14px;">
                                    👁️ مشاهده
                                </a>
                                <?php if ( LetterAccessService::canEdit( $letter_entity, $current_user_id ) ) { ?>
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-incoming-letters&action=edit&id=' . absint( $letter->id ) ) ); ?>" class="persian-oa-btn persian-oa-btn-primary" style="padding: 10px 16px; font-size: 14px;">
                                    ✏️ ویرایش
                                </a>
                                <?php } ?>
                                <?php if ( LetterAccessService::canDelete( $letter_entity, $current_user_id ) ) { ?>
                                <a href="<?php echo esc_url( LetterActionController::deleteUrl( (int) $letter->id ) ); ?>" class="persian-oa-btn persian-oa-btn-outline" style="padding: 10px 16px; font-size: 14px; color: #dc2626; border-color: #dc2626;" onclick="return confirm('<?php echo esc_js( $letter->status === 'draft' ? 'آیا از حذف این پیش‌نویس اطمینان دارید؟' : 'این نامه باطل می‌شود و شماره آن در سوابق باقی می‌ماند. ادامه می‌دهید؟' ); ?>');">
                                    <?php echo esc_html( $letter->status === 'draft' ? '🗑️ حذف' : '🚫 ابطال' ); ?>
                                </a>
                                <?php } ?>
                            </div>
                        </div>
                        
                        <?php if (!empty($letter->description)) { ?>
                            <div style="padding: 16px; background: var(--persian-oa-gray-50); border-radius: 12px; font-size: 15px; color: var(--persian-oa-gray-700); line-height: 1.6;">
                                <?php echo esc_html( mb_substr( (string) $letter->description, 0, 200 ) ); ?>
                                <?php if ( mb_strlen( (string) $letter->description ) > 200 ) echo esc_html( '...' ); ?>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            <?php } ?>
        </div>
        <?php UIHelper::renderPagination( (int) $pagination['page'], (int) $pagination['total_pages'], $page_args ); ?>
    <?php } else { ?>
        <div class="persian-oa-card">
            <div style="padding: 80px; text-align: center;">
                <div style="font-size: 72px; margin-bottom: 24px; animation: float 3s ease-in-out infinite;">📥</div>
                <h3 style="font-size: 24px; font-weight: 700; color: var(--persian-oa-gray-900); margin-bottom: 12px;">
                    هیچ نامه وارده‌ای یافت نشد
                </h3>
                <p style="font-size: 16px; color: var(--persian-oa-gray-600); margin-bottom: 32px;">
                    با کلیک روی دکمه بالا، اولین نامه وارده را ثبت کنید
                </p>
                <?php if (current_user_can('persian_oa_create_letter') || current_user_can('manage_options')) { ?>
                <a href="?page=persian-oa-incoming-letters&action=new" class="persian-oa-btn persian-oa-btn-primary persian-oa-btn-lg">
                    ➕ ثبت نامه وارده جدید
                </a>
                <?php } ?>
            </div>
        </div>
    <?php } ?>
</div>


