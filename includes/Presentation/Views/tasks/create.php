<?php
/**
 * Create Task View (variables from TaskController::renderCreate()).
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 * phpcs:disable WordPress.Security.NonceVerification.Recommended -- Form has nonce; GET only for default deadline/redirect.
 * @package OfficeAutomation
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Infrastructure\Repository\TaskRepository;

$taskRepo = new TaskRepository();
$allTasks = $taskRepo->findAll(100);
$users    = $users ?? [];
$errors   = $errors ?? [];

$defaultDate = '';
$defaultDateGregorian = '';
$redirectTo = '';

if ( isset( $_GET['deadline'] ) || isset( $_GET['redirect_to'] ) ) {
    if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'persian_oa_create_task_get' ) ) {
        wp_die( esc_html__( 'Security check failed.', 'persian-office-automation' ) );
    }
    
    if ( isset( $_GET['deadline'] ) ) {
        $defaultDate = sanitize_text_field( wp_unslash( $_GET['deadline'] ) );
        $defaultDateGregorian = JalaliDate::jalaliToGregorianString( $defaultDate );
    }
    
    if ( isset( $_GET['redirect_to'] ) ) {
        $redirectTo = sanitize_text_field( wp_unslash( $_GET['redirect_to'] ) );
    }
}
$back_url = $redirectTo === 'calendar' ? admin_url( 'admin.php?page=persian-oa-calendar' ) : admin_url( 'admin.php?page=persian-oa-tasks' );
$status_options = [ 'todo' => 'برای انجام', 'in_progress' => 'در حال انجام', 'review' => 'در حال بررسی', 'completed' => 'تکمیل شده' ];
?>

<div class="persian-oa-wrap">
    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '➕' ) ); ?></span>
                    تعریف وظیفه جدید
                </h1>
                <p class="persian-oa-subtitle">تخصیص کار و مدیریت مهلت‌ها</p>
            </div>
            <a href="<?php echo esc_url( $back_url ); ?>" class="persian-oa-btn persian-oa-btn-outline">← بازگشت</a>
        </div>
    </div>

    <?php if ( ! empty( $errors ) ) : ?>
        <div class="persian-oa-card persian-oa-mb-4" style="background:#fee;border-right:4px solid #c33;">
            <ul style="margin:0;padding:16px 36px 16px 16px;color:#c33;">
                <?php foreach ( $errors as $error ) : ?>
                    <li><?php echo esc_html( $error ); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="persian-oa-card">
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="padding: 32px;">
            <input type="hidden" name="action" value="persian_oa_create_task">
            <?php wp_nonce_field('persian_oa_create_task', 'persian_oa_task_nonce'); ?>
            
            <?php if($redirectTo): ?>
                <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirectTo); ?>">
            <?php endif; ?>

            <div class="persian-oa-form-grid">
                <div class="persian-oa-form-group" style="grid-column: span 2;">
                    <label class="persian-oa-label required">عنوان وظیفه</label>
                    <input type="text" name="title" class="persian-oa-input" required placeholder="عنوان کار را دقیق وارد کنید..." autofocus>
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label required">مسئول انجام</label>
                    <select name="assigned_to" class="persian-oa-select" required>
                        <option value="">انتخاب مسئول انجام...</option>
                        <?php foreach ( $users as $user ) : ?>
                            <option value="<?php echo esc_attr( (string) $user->ID ); ?>" <?php selected( (int) $user->ID, get_current_user_id() ); ?>><?php echo esc_html( $user->display_name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">زیرمجموعه وظیفه (والد)</label>
                    <select name="parent_id" class="persian-oa-select">
                        <option value="">بدون والد</option>
                        <?php foreach ( $allTasks as $t ) : ?>
                            <option value="<?php echo esc_attr( (string) $t->getId() ); ?>" <?php selected( (int) $t->getId(), (int) $prefill_parent ); ?>><?php echo esc_html( $t->getTitle() ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">تاریخ شروع</label>
                    <div class="persian-oa-input-group">
                        <span class="persian-oa-input-icon dashicons dashicons-calendar-alt"></span>
                        <input type="text" id="start-date-jalali" name="start_date" class="persian-oa-input jalali-datepicker" readonly placeholder="انتخاب تاریخ" style="cursor: pointer; background-color: #ffffff;">
                    </div>
                    <input type="hidden" id="start-date-gregorian" name="start_date_gregorian">
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">مهلت انجام (ددلاین)</label>
                    <div class="persian-oa-input-group">
                        <span class="persian-oa-input-icon dashicons dashicons-calendar-alt"></span>
                        <input type="text" id="deadline-jalali" name="deadline" class="persian-oa-input jalali-datepicker" readonly placeholder="انتخاب تاریخ" style="cursor: pointer; background-color: #ffffff;" value="<?php echo esc_attr( $defaultDate ); ?>">
                    </div>
                    <input type="hidden" id="deadline-gregorian" name="deadline_gregorian" value="<?php echo esc_attr( $defaultDateGregorian ); ?>">
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">تکرار</label>
                    <label class="persian-oa-checkbox-label">
                        <input type="checkbox" name="is_recurring" value="1" id="persian-oa-recurring-check">
                        این وظیفه تکرار شونده است
                    </label>
                    <select name="recurrence_pattern" id="persian-oa-recurring-pattern" class="persian-oa-select" style="margin-top: 10px; display: none;">
                        <option value="daily">روزانه</option>
                        <option value="weekly">هفتگی</option>
                        <option value="monthly">ماهانه</option>
                    </select>
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">تخمین زمان (ساعت)</label>
                    <input type="number" name="estimated_time" class="persian-oa-input" min="0" step="0.25" placeholder="مثلاً 1.5">
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">نامه مرتبط</label>
                    <select name="correspondence_id" class="persian-oa-select">
                        <option value="">بدون نامه</option>
                        <?php
                        global $wpdb;
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table from prefix.
                        $recent_letters = $wpdb->get_results( "SELECT id, number, subject FROM {$wpdb->prefix}persian_oa_correspondence WHERE status <> 'draft' ORDER BY id DESC LIMIT 80" );
                        foreach ( $recent_letters as $letter_row ) :
                        ?>
                            <option value="<?php echo esc_attr( (string) $letter_row->id ); ?>" <?php selected( (int) $letter_row->id, (int) $prefill_letter ); ?>><?php echo esc_html( $letter_row->number . ' — ' . $letter_row->subject ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">دسته بندی / پروژه</label>
                    <input type="text" name="category" class="persian-oa-input" list="category-suggestions" placeholder="نام پروژه یا دسته">
                    <datalist id="category-suggestions">
                        <option value="عمومی">
                        <option value="اداری">
                        <option value="مالی">
                        <option value="پشتیبانی">
                    </datalist>
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">برچسب‌ها</label>
                    <input type="text" name="tags" class="persian-oa-input" placeholder="با کاما جدا کنید: فوری, مشتری">
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">اولویت</label>
                    <div class="persian-oa-priority-selector">
                        <?php foreach ( [ 'low' => 'کم', 'medium' => 'متوسط', 'high' => 'زیاد', 'urgent' => 'فوری' ] as $priority_key => $priority_label ) : ?>
                            <label class="priority-option <?php echo esc_attr( $priority_key ); ?>">
                                <input type="radio" name="priority" value="<?php echo esc_attr( $priority_key ); ?>" <?php checked( $priority_key, 'medium' ); ?>>
                                <span class="badge"><?php echo esc_html( $priority_label ); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">وضعیت اولیه</label>
                    <select name="status" class="persian-oa-select">
                        <?php foreach ( $status_options as $status_key => $status_label ) : ?>
                            <option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( $prefill_status, $status_key ); ?>><?php echo esc_html( $status_label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="persian-oa-form-group persian-oa-mt-4">
                <label class="persian-oa-label">توضیحات تکمیلی</label>
                <textarea name="description" class="persian-oa-textarea" rows="5" placeholder="شرح کامل کار، نیازمندی‌ها و جزئیات..."></textarea>
            </div>

            <div class="persian-oa-form-grid persian-oa-mt-4">
                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">چک‌لیست (هر مورد در یک خط)</label>
                    <textarea name="checklist_items" class="persian-oa-textarea" rows="5" placeholder="تهیه پیش‌نویس&#10;بررسی با مدیر&#10;ارسال نهایی"></textarea>
                </div>
                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">وابسته به وظایف (باید قبل از تکمیل این کار انجام شوند)</label>
                    <select name="dependencies[]" class="persian-oa-select" multiple size="5">
                        <?php foreach ( $allTasks as $t ) : ?>
                            <option value="<?php echo esc_attr( (string) $t->getId() ); ?>"><?php echo esc_html( $t->getTitle() ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="margin-top: 32px; display: flex; justify-content: flex-end; gap: 12px; border-top: 1px solid #e2e8f0; padding-top: 24px;">
                <a href="<?php echo esc_url( $back_url ); ?>" class="persian-oa-btn persian-oa-btn-outline">انصراف</a>
                <button type="submit" class="persian-oa-btn persian-oa-btn-primary" style="min-width: 140px;">💾 ذخیره وظیفه</button>
            </div>
        </form>
    </div>
</div>

<?php
wp_add_inline_style('persian-oa-tasks', '
.persian-oa-input-group { position: relative; display: flex; align-items: center; }
.persian-oa-input-icon { position: absolute; right: 12px; color: #94a3b8; z-index: 1; }
.persian-oa-input-group .persian-oa-input { padding-right: 36px; }
.persian-oa-priority-selector { display: flex; gap: 8px; }
.priority-option input { display: none; }
.priority-option .badge { display: inline-block; padding: 6px 16px; border-radius: 6px; font-size: 13px; cursor: pointer; background: #f1f5f9; color: #64748b; border: 1px solid transparent; transition: all 0.2s; }
.priority-option.low input:checked + .badge { background: #eff6ff; color: #3b82f6; border-color: #bfdbfe; }
.priority-option.medium input:checked + .badge { background: #f0fdf4; color: #10b981; border-color: #bbf7d0; }
.priority-option.high input:checked + .badge { background: #fff7ed; color: #f59e0b; border-color: #fed7aa; }
.priority-option.urgent input:checked + .badge { background: #fef2f2; color: #ef4444; border-color: #fecaca; }
');
