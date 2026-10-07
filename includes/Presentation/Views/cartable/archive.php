<?php
/**
 * Cartable - Archive View
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Common\Constants;
?>

<div class="persian-oa-wrap">
    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '🗄️' ) ); ?></span>
                    آرشیو
                </h1>
                <p class="persian-oa-subtitle">
                    نامه‌های بایگانی شده
                </p>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="persian-oa-card" style="margin-bottom: 24px;">
        <div style="padding: 20px;">
            <form method="get" action="" style="display: flex; gap: 12px; flex-wrap: wrap; align-items: center;">
                <input type="hidden" name="page" value="persian-oa-cartable-archive">
                <?php wp_nonce_field('persian_oa_filter_archive', 'persian_oa_filter_nonce', false); ?>
                
                <input type="text" name="s" class="persian-oa-input" placeholder="🔍 جستجو..." 
                       value="<?php echo esc_attr($filters['search'] ?? ''); ?>" style="flex: 1; min-width: 200px;">
                
                <input type="text" id="archive-date-from-jalali" class="persian-oa-input" placeholder="از تاریخ" readonly style="width: 150px; cursor:pointer; background:#fff;">
                <input type="hidden" id="archive-date-from" name="date_from" value="<?php echo esc_attr( $filters['date_from_gregorian'] ?? '' ); ?>">

                <input type="text" id="archive-date-to-jalali" class="persian-oa-input" placeholder="تا تاریخ" readonly style="width: 150px; cursor:pointer; background:#fff;">
                <input type="hidden" id="archive-date-to" name="date_to" value="<?php echo esc_attr( $filters['date_to_gregorian'] ?? '' ); ?>">
                
                <select name="category" class="persian-oa-input" style="width: 150px;">
                    <option value="">همه دسته‌ها</option>
                    <?php 
                    $categories = get_option('persian_oa_incoming_categories', Constants::LETTER_TYPES);
                    foreach ($categories as $key => $label): 
                    ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($filters['category'] ?? '', $key); ?>>
                            <?php echo esc_html($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <button type="submit" class="persian-oa-btn persian-oa-btn-primary">جستجو</button>
                <a href="?page=persian-oa-cartable-archive" class="persian-oa-btn persian-oa-btn-outline">پاک کردن</a>
            </form>
        </div>
    </div>

    <div class="persian-oa-card">
        <div style="padding: 0;">
            <?php if (empty($items)): ?>
                <div style="text-align: center; padding: 80px 20px;">
                    <div style="font-size: 64px; margin-bottom: 20px;">🗄️</div>
                    <h3 style="margin: 0 0 10px 0; color: var(--persian-oa-gray-700);">آرشیو خالی است</h3>
                </div>
            <?php else: ?>
                <div class="persian-oa-table-wrapper">
                    <table class="persian-oa-table">
                        <thead>
                            <tr>
                                <th>شماره</th>
                                <th>موضوع</th>
                                <th>دسته</th>
                                <th>کد بایگانی</th>
                                <th>تاریخ نامه</th>
                                <th>عملیات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $item): ?>
                                <tr>
                                    <td><strong style="color: var(--persian-oa-primary);">#<?php echo esc_html( $item->number ); ?></strong></td>
                                    <td><strong><?php echo esc_html( $item->subject ); ?></strong></td>
                                    <td>
                                        <?php 
                                        $categories = get_option('persian_oa_incoming_categories', Constants::LETTER_TYPES);
                                        $catLabel = $categories[$item->category] ?? $item->category;
                                        if (!$catLabel) $catLabel = 'نامشخص';
                                        ?>
                                        <span class="persian-oa-badge persian-oa-badge-primary"><?php echo esc_html($catLabel); ?></span>
                                    </td>
                                    <td><?php echo esc_html($item->archive_code ?: '-'); ?></td>
                                    <td><?php echo $item->letter_date ? esc_html( JalaliDate::format( $item->letter_date, 'date' ) ) : esc_html( '-' ); ?></td>
                                    <td>
                                        <a href="<?php echo esc_url( UIHelper::letterViewUrl( (string) $item->type, (int) $item->id ) ); ?>" class="persian-oa-btn persian-oa-btn-outline" style="padding: 6px 12px; font-size: 13px;">👁️ مشاهده</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php UIHelper::renderPagination( (int) $pagination['page'], (int) $pagination['total_pages'], $page_args ); ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php
wp_add_inline_script(
    'persian-oa-admin',
    "document.addEventListener('DOMContentLoaded', function () {
        if (typeof SimplePersianDatePicker === 'undefined') { return; }
        new SimplePersianDatePicker(document.getElementById('archive-date-from-jalali'), document.getElementById('archive-date-from'), { defaultToday: false });
        new SimplePersianDatePicker(document.getElementById('archive-date-to-jalali'), document.getElementById('archive-date-to'), { defaultToday: false });
    });"
);

