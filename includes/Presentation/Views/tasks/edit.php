<?php
/**
 * Edit Task View
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 * @package OfficeAutomation
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
use PersianOfficeAutomation\Application\Services\TaskAccessService;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Infrastructure\Repository\TaskRepository;

$taskRepo        = new TaskRepository();
$current_user_id = get_current_user_id();
$allTasks        = array_values( array_filter( $taskRepo->findAll( 100 ), static function ( $candidate ) use ( $current_user_id ) {
    return TaskAccessService::canView( $candidate, $current_user_id );
} ) );
$deps            = $taskRepo->getDependencies( $task->getId() );
$dep_ids         = array_map( static function ( $d ) { return (int) $d['dependency_id']; }, $deps );
$known_task_ids  = array_map( static function ( $t ) { return (int) $t->getId(); }, $allTasks );
$required_ids    = array_unique( array_filter( array_merge( [ (int) $task->getParentId() ], $dep_ids ) ) );
foreach ( $required_ids as $req_id ) {
    if ( ! in_array( $req_id, $known_task_ids, true ) ) {
        $extra_task = $taskRepo->findById( $req_id );
        if ( $extra_task && TaskAccessService::canView( $extra_task, $current_user_id ) ) {
            $allTasks[]       = $extra_task;
            $known_task_ids[] = $req_id;
        }
    }
}
$users    = $users ?? [];
$errors   = $errors ?? [];
$estimate_hours = $task->getEstimatedTime() ? round( (int) $task->getEstimatedTime() / 60, 2 ) : '';

// $task, $users and $errors are passed from TaskController::renderEdit()
?>

<div class="persian-oa-wrap">
    <!-- Header -->
    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '✏️' ) ); ?></span>
                    ویرایش وظیفه: <?php echo esc_html($task->getTitle()); ?>
                </h1>
            </div>
            <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-tasks&action=view&id=' . $task->getId())); ?>" class="persian-oa-btn persian-oa-btn-outline">
                ← بازگشت
            </a>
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
            <input type="hidden" name="action" value="persian_oa_edit_task">
            <input type="hidden" name="id" value="<?php echo esc_attr( (string) $task->getId() ); ?>">
            <?php wp_nonce_field('persian_oa_edit_task', 'persian_oa_task_nonce'); ?>
            
            <div class="persian-oa-form-grid">
                <!-- عنوان -->
                <div class="persian-oa-form-group" style="grid-column: span 2;">
                    <label class="persian-oa-label required">عنوان وظیفه</label>
                    <input type="text" name="title" class="persian-oa-input" required value="<?php echo esc_attr($task->getTitle()); ?>">
                </div>

                <!-- مسئول -->
                <div class="persian-oa-form-group">
                    <label class="persian-oa-label required">مسئول انجام</label>
                    <select name="assigned_to" class="persian-oa-select" required>
                        <option value="">انتخاب مسئول انجام...</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?php echo esc_attr( (string) $user->ID ); ?>" <?php selected( $user->ID, $task->getAssignedTo() ); ?>>
                                <?php echo esc_html($user->display_name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- وظیفه والد -->
                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">زیرمجموعه وظیفه (والد)</label>
                    <select name="parent_id" class="persian-oa-select">
                        <option value="">بدون والد</option>
                        <?php foreach ($allTasks as $t): ?>
                            <?php if ($t->getId() == $task->getId()) continue; // Prevent self-parenting ?>
                            <option value="<?php echo esc_attr($t->getId()); ?>" <?php selected($t->getId(), $task->getParentId()); ?>>
                                <?php echo esc_html($t->getTitle()); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- تاریخ شروع -->
                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">تاریخ شروع</label>
                    <div class="persian-oa-input-group" style="display:flex;gap:6px;align-items:center;">
                        <span class="persian-oa-input-icon dashicons dashicons-calendar-alt"></span>
                        <input type="text" id="start-date-jalali" name="start_date" class="persian-oa-input jalali-datepicker" 
                               readonly placeholder="انتخاب تاریخ" style="cursor: pointer; background-color: #ffffff; flex:1;"
                               value="<?php echo esc_attr( $task->getStartDate() ? JalaliDate::toJalali( $task->getStartDate() ) : '' ); ?>">
                        <button type="button" class="persian-oa-btn persian-oa-btn-outline" style="padding:6px 10px;" title="پاک کردن تاریخ" onclick="document.getElementById('start-date-jalali').value='';document.getElementById('start-date-gregorian').value='';">×</button>
                    </div>
                    <input type="hidden" id="start-date-gregorian" name="start_date_gregorian" value="<?php echo esc_attr($task->getStartDate()); ?>">
                </div>

                <!-- مهلت -->
                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">مهلت انجام (ددلاین)</label>
                    <div class="persian-oa-input-group" style="display:flex;gap:6px;align-items:center;">
                        <span class="persian-oa-input-icon dashicons dashicons-calendar-alt"></span>
                        <input type="text" id="deadline-jalali" name="deadline" class="persian-oa-input jalali-datepicker" 
                               readonly placeholder="انتخاب تاریخ" style="cursor: pointer; background-color: #ffffff; flex:1;"
                               value="<?php echo esc_attr( $task->getDeadline() ? JalaliDate::toJalali( $task->getDeadline() ) : '' ); ?>">
                        <button type="button" class="persian-oa-btn persian-oa-btn-outline" style="padding:6px 10px;" title="پاک کردن تاریخ" onclick="document.getElementById('deadline-jalali').value='';document.getElementById('deadline-gregorian').value='';">×</button>
                    </div>
                    <input type="hidden" id="deadline-gregorian" name="deadline_gregorian" value="<?php echo esc_attr($task->getDeadline()); ?>">
                </div>

                <!-- تخمین زمان -->
                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">تخمین زمان (ساعت)</label>
                    <input type="number" name="estimated_time" class="persian-oa-input" min="0" step="0.25" value="<?php echo esc_attr( (string) $estimate_hours ); ?>">
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">برچسب‌ها</label>
                    <input type="text" name="tags" class="persian-oa-input" value="<?php echo esc_attr( (string) $task->getTags() ); ?>" placeholder="با کاما جدا کنید">
                </div>

                <!-- دسته‌بندی -->
                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">دسته بندی / پروژه</label>
                    <input type="text" name="category" class="persian-oa-input" list="category-suggestions" value="<?php echo esc_attr($task->getCategory()); ?>">
                    <datalist id="category-suggestions">
                        <option value="عمومی">
                        <option value="توسعه نرم‌افزار">
                        <option value="اداری">
                        <option value="پشتیبانی">
                        <option value="مارکتینگ">
                    </datalist>
                </div>

                <!-- اولویت -->
                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">اولویت</label>
                    <div class="persian-oa-priority-selector">
                        <label class="priority-option low">
                            <input type="radio" name="priority" value="low" <?php checked($task->getPriority(), 'low'); ?>>
                            <span class="badge">کم</span>
                        </label>
                        <label class="priority-option medium">
                            <input type="radio" name="priority" value="medium" <?php checked($task->getPriority(), 'medium'); ?>>
                            <span class="badge">متوسط</span>
                        </label>
                        <label class="priority-option high">
                            <input type="radio" name="priority" value="high" <?php checked($task->getPriority(), 'high'); ?>>
                            <span class="badge">زیاد</span>
                        </label>
                        <label class="priority-option urgent">
                            <input type="radio" name="priority" value="urgent" <?php checked($task->getPriority(), 'urgent'); ?>>
                            <span class="badge">فوری</span>
                        </label>
                    </div>
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">نامه مرتبط</label>
                    <select name="correspondence_id" class="persian-oa-select">
                        <option value="">بدون نامه</option>
                        <?php
                        global $wpdb;
                        $current_uid = get_current_user_id();
                        $recent_letters = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}persian_oa_correspondence WHERE status NOT IN ('draft', 'cancelled') ORDER BY id DESC LIMIT 120" );
                        $linked_letter_id = (int) $task->getCorrespondenceId();
                        if ( $linked_letter_id > 0 ) {
                            $has_linked = false;
                            foreach ( $recent_letters as $lr ) {
                                if ( (int) $lr->id === $linked_letter_id ) {
                                    $has_linked = true;
                                    break;
                                }
                            }
                            if ( ! $has_linked ) {
                                $linked_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}persian_oa_correspondence WHERE id = %d", $linked_letter_id ) );
                                if ( $linked_row ) {
                                    array_unshift( $recent_letters, $linked_row );
                                }
                            }
                        }
                        foreach ( $recent_letters as $letter_row ) :
                            $letter_entity = \PersianOfficeAutomation\Domain\Entity\Correspondence::fromArray( (array) $letter_row );
                            if ( (int) $task->getCorrespondenceId() !== (int) $letter_row->id && ! \PersianOfficeAutomation\Application\Services\LetterAccessService::canView( $letter_entity, $current_uid ) ) {
                                continue;
                            }
                        ?>
                            <option value="<?php echo esc_attr( (string) $letter_row->id ); ?>" <?php selected( (int) $task->getCorrespondenceId(), (int) $letter_row->id ); ?>>
                                <?php echo esc_html( $letter_row->number . ' — ' . $letter_row->subject ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">تکرارشونده</label>
                    <label class="persian-oa-checkbox-label">
                        <input type="checkbox" id="persian-oa-recurring-check" name="is_recurring" value="1" <?php checked( ! empty( $task->getIsRecurring() ) ); ?>>
                        این وظیفه تکرار شونده است
                    </label>
                    <select id="persian-oa-recurring-pattern" name="recurrence_pattern" class="persian-oa-select" style="margin-top:10px;<?php echo empty( $task->getIsRecurring() ) ? 'display:none;' : ''; ?>">
                        <option value="daily" <?php selected( $task->getRecurrencePattern(), 'daily' ); ?>>روزانه</option>
                        <option value="weekly" <?php selected( $task->getRecurrencePattern(), 'weekly' ); ?>>هفتگی</option>
                        <option value="monthly" <?php selected( $task->getRecurrencePattern(), 'monthly' ); ?>>ماهانه</option>
                    </select>
                </div>

                <!-- وضعیت -->
                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">وضعیت</label>
                    <select name="status" class="persian-oa-select">
                        <option value="todo" <?php selected($task->getStatus(), 'todo'); ?>>برای انجام</option>
                        <option value="in_progress" <?php selected($task->getStatus(), 'in_progress'); ?>>در حال انجام</option>
                        <option value="review" <?php selected($task->getStatus(), 'review'); ?>>در حال بررسی</option>
                        <option value="completed" <?php selected($task->getStatus(), 'completed'); ?>>تکمیل شده</option>
                    </select>
                </div>
            </div>

            <!-- توضیحات -->
            <div class="persian-oa-form-group persian-oa-mt-4">
                <label class="persian-oa-label">توضیحات تکمیلی</label>
                <textarea name="description" class="persian-oa-textarea" rows="5"><?php echo esc_textarea($task->getDescription()); ?></textarea>
            </div>

            <div class="persian-oa-form-group persian-oa-mt-4">
                <label class="persian-oa-label">وابسته به وظایف (باید قبل از تکمیل این کار انجام شوند)</label>
                <select name="dependencies[]" class="persian-oa-select" multiple size="6">
                    <?php
                    foreach ( $allTasks as $t ) :
                        if ( (int) $t->getId() === (int) $task->getId() ) { continue; }
                    ?>
                        <option value="<?php echo esc_attr( (string) $t->getId() ); ?>" <?php selected( in_array( (int) $t->getId(), $dep_ids, true ) ); ?>>
                            <?php echo esc_html( $t->getTitle() ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Action Buttons -->
            <div style="margin-top: 32px; display: flex; justify-content: flex-end; gap: 12px; border-top: 1px solid #e2e8f0; padding-top: 24px;">
                <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-tasks&action=view&id=' . $task->getId())); ?>" class="persian-oa-btn persian-oa-btn-outline">
                    انصراف
                </a>
                <button type="submit" class="persian-oa-btn persian-oa-btn-primary" style="min-width: 140px;">
                    💾 ذخیره تغییرات
                </button>
            </div>
        </form>
    </div>
</div>