<?php
/**
 * Incoming Letter Form View
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.DateTime.RestrictedFunctions.date_date
 * @package OfficeAutomation
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Common\Constants;
use PersianOfficeAutomation\Common\ProtectedFileHelper;
use PersianOfficeAutomation\Application\Services\AttachmentUploadService;
use PersianOfficeAutomation\Presentation\Controllers\LetterActionController;

$is_edit = isset($letter) && $letter;
$old_input = isset( $old_input ) && is_array( $old_input ) ? $old_input : [];
$secretariat_previews = isset( $secretariat_previews ) && is_array( $secretariat_previews ) ? $secretariat_previews : [];
$in_val = static function ( string $key, string $fallback = '' ) use ( $old_input ): string {
    return array_key_exists( $key, $old_input ) ? (string) $old_input[ $key ] : $fallback;
};
$v_number      = $in_val( 'number', $is_edit ? (string) $letter->getNumber() : (string) $next_number );
$v_letter_date = $in_val( 'letter_date', $is_edit && $letter->getLetterDate() ? JalaliDate::format( $letter->getLetterDate(), 'date' ) : '' );
$v_letter_date_g = $in_val( 'letter_date_gregorian', $is_edit && $letter->getLetterDate() ? substr( (string) $letter->getLetterDate(), 0, 10 ) : '' );
$v_received_at = $in_val( 'received_at', $is_edit && $letter->getReceivedAt() ? JalaliDate::format( $letter->getReceivedAt(), 'date' ) : JalaliDate::now( 'Y/m/d' ) );
$v_received_at_g = $in_val( 'received_at_gregorian', $is_edit && $letter->getReceivedAt() ? substr( (string) $letter->getReceivedAt(), 0, 10 ) : current_time( 'Y-m-d' ) );
$v_deadline    = $in_val( 'deadline', $is_edit && $letter->getDeadline() ? JalaliDate::format( $letter->getDeadline(), 'date' ) : '' );
$v_deadline_g  = $in_val( 'deadline_gregorian', $is_edit && $letter->getDeadline() ? substr( (string) $letter->getDeadline(), 0, 10 ) : '' );
$v_subject     = $in_val( 'subject', $is_edit ? (string) $letter->getSubject() : '' );
$v_ref_num     = $in_val( 'reference_number', $is_edit ? (string) $letter->getReferenceNumber() : '' );
$v_sender      = $in_val( 'sender', $is_edit ? (string) $letter->getSender() : '' );
$v_sender_dept = $in_val( 'sender_department', $is_edit ? (string) $letter->getSenderDepartment() : '' );
$v_sender_ph   = $in_val( 'sender_phone', $is_edit ? (string) $letter->getSenderPhone() : '' );
$v_sender_em   = $in_val( 'sender_email', $is_edit ? (string) $letter->getSenderEmail() : '' );
$v_category    = $in_val( 'category', $is_edit ? (string) $letter->getCategory() : '' );
$v_priority    = $in_val( 'priority', $is_edit ? (string) $letter->getPriority() : 'medium' );
$v_conf        = $in_val( 'confidentiality', $is_edit ? (string) $letter->getConfidentiality() : 'normal' );
$v_status      = $in_val( 'status', $is_edit ? (string) $letter->getStatus() : 'draft' );
$v_description = $in_val( 'description', $is_edit ? (string) $letter->getDescription() : '' );
$v_content     = $in_val( 'content', $is_edit ? (string) $letter->getContent() : '' );
$v_tags        = $in_val( 'tags', $is_edit ? (string) $letter->getTags() : '' );
$v_keywords    = $in_val( 'keywords', $is_edit ? (string) $letter->getKeywords() : '' );
$v_primary_rec = array_key_exists( 'primary_recipient', $old_input ) ? (int) $old_input['primary_recipient'] : ( $is_edit ? (int) $letter->getPrimaryRecipient() : 0 );
$v_cc_list     = array_key_exists( 'cc_recipients', $old_input ) && is_array( $old_input['cc_recipients'] ) ? array_map( 'intval', $old_input['cc_recipients'] ) : array_map( 'intval', $cc_recipients ?? [] );
$v_instruction = $in_val( 'instruction', $is_edit ? (string) $letter->getInstruction() : '' );
$v_notes       = $in_val( 'notes', $is_edit ? (string) $letter->getNotes() : '' );
$v_archive     = $in_val( 'archive_code', $is_edit ? (string) $letter->getArchiveCode() : '' );
$v_location    = $in_val( 'physical_location', $is_edit ? (string) $letter->getPhysicalLocation() : '' );
$v_shelf       = $in_val( 'shelf_folder', $is_edit ? (string) $letter->getShelfFolder() : '' );
$page_title = $is_edit ? 'ویرایش نامه وارده' : 'ثبت نامه وارده جدید';
$page_icon = $is_edit ? '✏️' : '➕';
?>

<div class="persian-oa-wrap">
    <!-- Header -->
    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( esc_html( $page_icon ) ) ); ?></span>
                    <?php echo esc_html( $page_title ); ?>
                </h1>
                <p class="persian-oa-subtitle">
                    تاریخ: <?php echo esc_html( JalaliDate::now( 'l، j F Y' ) ); ?>
                </p>
            </div>
            <a href="?page=persian-oa-incoming-letters" class="persian-oa-btn persian-oa-btn-outline">
                ← بازگشت به لیست
            </a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
    <div class="persian-oa-card persian-oa-mb-4" style="background: #fee; border-right: 4px solid #c33;">
        <div style="padding: 20px;">
            <h3 style="color: #c33; margin: 0 0 12px 0;">❌ خطاهای فرم:</h3>
            <ul style="margin: 0; padding-right: 20px; color: #c33;">
                <?php foreach ($errors as $error): ?>
                    <li><?php echo esc_html($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="persian-oa-letter-form">
        <input type="hidden" name="action" value="persian_oa_save_incoming_letter">
        <?php wp_nonce_field( 'persian_oa_save_incoming_letter', 'persian_oa_incoming_nonce' ); ?>
        <?php if ($is_edit): ?>
            <input type="hidden" name="id" value="<?php echo esc_attr($letter->getId()); ?>">
        <?php endif; ?>

        <!-- Tabs -->
        <div class="persian-oa-tabs-container">
            <div class="persian-oa-tabs">
                <button type="button" class="persian-oa-tab active" data-tab="basic">
                    📋 اطلاعات اولیه
                </button>
                <button type="button" class="persian-oa-tab" data-tab="content">
                    📝 محتوا و توضیحات
                </button>
                <button type="button" class="persian-oa-tab" data-tab="workflow">
                    🔄 گردش کار
                </button>
                <button type="button" class="persian-oa-tab" data-tab="archive">
                    📁 بایگانی
                </button>
            </div>
        </div>

        <!-- Tab 1: Basic Information -->
        <div class="persian-oa-card persian-oa-tab-content active" data-tab-content="basic">
            <div style="padding: 32px;">
                <h3 style="font-size: 18px; font-weight: 700; color: var(--persian-oa-gray-900); margin: 0 0 24px 0; padding-bottom: 16px; border-bottom: 2px solid var(--persian-oa-gray-200);">
                    📋 اطلاعات اولیه نامه
                </h3>

                <div class="persian-oa-form-grid">
                    <?php if ( ! empty( $secretariats ) && count( $secretariats ) > 1 ) : ?>
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label required">دبیرخانه</label>
                        <select name="secretariat_id" id="persian-oa-secretariat-select" class="persian-oa-select" required>
                            <?php foreach ( $secretariats as $sec ) : ?>
                                <option value="<?php echo esc_attr( (string) $sec->id ); ?>" <?php selected( $default_sec_id ?? 1, (int) $sec->id ); ?>>
                                    <?php echo esc_html( (string) $sec->name ); ?> (<?php echo esc_html( (string) $sec->code ); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php else : ?>
                        <input type="hidden" name="secretariat_id" value="<?php echo esc_attr( (string) ( $default_sec_id ?? 1 ) ); ?>">
                    <?php endif; ?>

                    <!-- شماره نامه -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label<?php echo esc_attr( $is_edit ? ' required' : '' ); ?>">شماره نامه وارده</label>
                        <input type="text" id="persian-oa-number-preview" <?php echo $is_edit ? 'name="number" required' : 'readonly'; ?> class="persian-oa-input" 
                               value="<?php echo esc_attr( JalaliDate::convertNumbers( $v_number ) ); ?>" 
                               placeholder="<?php echo esc_attr( $is_edit ? 'مثال: IN-1403/0001' : '' ); ?>">
                        <small class="persian-oa-help-text"><?php echo esc_html( $is_edit ? 'شماره یکتای نامه در سیستم' : 'شماره یکتا بر اساس دبیرخانه انتخابی به‌صورت خودکار تخصیص می‌یابد' ); ?></small>
                    </div>

                    <!-- شماره نامه مرجع -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">شماره نامه مرجع</label>
                        <input type="text" name="reference_number" class="persian-oa-input" 
                               value="<?php echo esc_attr( $v_ref_num !== '' ? JalaliDate::convertNumbers( $v_ref_num ) : '' ); ?>" 
                               placeholder="شماره نامه از سازمان مبدا">
                        <small class="persian-oa-help-text">شماره اصلی نامه از سازمان فرستنده</small>
                    </div>

                    <!-- تاریخ نامه -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label required">تاریخ نامه</label>
                        <input type="text" id="letter-date-jalali" name="letter_date" class="persian-oa-input jalali-datepicker" 
                               value="<?php echo esc_attr( $v_letter_date ); ?>" 
                               required readonly placeholder="انتخاب تاریخ" style="cursor: pointer; background-color: #ffffff;">
                        <input type="hidden" id="letter-date-gregorian" name="letter_date_gregorian" 
                               value="<?php echo esc_attr( $v_letter_date_g ); ?>">
                        <small class="persian-oa-help-text">تاریخ درج شده روی نامه</small>
                    </div>

                    <!-- تاریخ دریافت -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">تاریخ دریافت</label>
                        <input type="text" id="received-date-jalali" name="received_at" class="persian-oa-input jalali-datepicker" 
                               value="<?php echo esc_attr( $v_received_at ); ?>" 
                               readonly placeholder="انتخاب تاریخ" style="cursor: pointer; background-color: #ffffff;">
                        <input type="hidden" id="received-date-gregorian" name="received_at_gregorian" 
                               value="<?php echo esc_attr( $v_received_at_g ); ?>">
                        <small class="persian-oa-help-text">تاریخ دریافت نامه در دبیرخانه</small>
                    </div>
                </div>

                <!-- موضوع -->
                <div class="persian-oa-form-group persian-oa-mt-4">
                    <label class="persian-oa-label required">موضوع نامه</label>
                    <input type="text" name="subject" class="persian-oa-input" 
                           value="<?php echo esc_attr( $v_subject ); ?>" 
                           required placeholder="خلاصه موضوع نامه را وارد کنید">
                    <small class="persian-oa-help-text">حداقل 5 کاراکتر</small>
                </div>

                <div class="persian-oa-form-grid persian-oa-mt-4">
                    <!-- فرستنده -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label required">نام فرستنده / سازمان</label>
                        <input type="text" name="sender" class="persian-oa-input" 
                               value="<?php echo esc_attr( $v_sender ); ?>" 
                               required placeholder="نام شخص یا سازمان فرستنده">
                    </div>

                    <!-- واحد فرستنده -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">واحد / بخش فرستنده</label>
                        <input type="text" name="sender_department" class="persian-oa-input" 
                               value="<?php echo esc_attr( $v_sender_dept ); ?>" 
                               placeholder="نام واحد یا بخش">
                    </div>

                    <!-- تلفن فرستنده -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">شماره تماس</label>
                        <input type="text" name="sender_phone" class="persian-oa-input" 
                               value="<?php echo esc_attr( $v_sender_ph ); ?>" 
                               placeholder="021-12345678">
                    </div>

                    <!-- ایمیل فرستنده -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">ایمیل</label>
                        <input type="email" name="sender_email" class="persian-oa-input" 
                               value="<?php echo esc_attr( $v_sender_em ); ?>" 
                               placeholder="email@example.com">
                    </div>
                </div>

                <div class="persian-oa-form-grid persian-oa-mt-4">
                    <!-- دسته‌بندی -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">نوع نامه</label>
                        <select name="category" class="persian-oa-select" id="letter-type-select">
                            <option value="">انتخاب کنید</option>
                            <?php 
                            // Use settings if available, otherwise use defaults
                            $categories = get_option('persian_oa_incoming_categories', Constants::LETTER_TYPES);
                            
                            foreach ($categories as $key => $label): 
                                $selected = ($v_category === (string)$key) ? 'selected' : '';
                            ?>
                                <option value="<?php echo esc_attr( $key ); ?>" <?php echo esc_attr( $selected ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- اولویت -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label required">اولویت</label>
                        <select name="priority" class="persian-oa-select" required>
                            <option value="low" <?php selected( $v_priority, 'low' ); ?>>🟢 کم</option>
                            <option value="medium" <?php selected( $v_priority, 'medium' ); ?>>🟡 متوسط</option>
                            <option value="high" <?php selected( $v_priority, 'high' ); ?>>🟠 زیاد</option>
                            <option value="urgent" <?php selected( $v_priority, 'urgent' ); ?>>🔴 فوری</option>
                        </select>
                    </div>

                    <!-- محرمانگی -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">سطح محرمانگی</label>
                        <select name="confidentiality" class="persian-oa-select">
                            <option value="normal" <?php selected( $v_conf, 'normal' ); ?>>عادی</option>
                            <option value="confidential" <?php selected( $v_conf, 'confidential' ); ?>>محرمانه</option>
                            <option value="highly_confidential" <?php selected( $v_conf, 'highly_confidential' ); ?>>خیلی محرمانه</option>
                        </select>
                    </div>

                    <!-- وضعیت -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label required">وضعیت</label>
                        <select name="status" class="persian-oa-select" required>
                            <option value="draft" <?php selected( $v_status, 'draft' ); ?>>📝 پیش‌نویس</option>
                            <option value="pending" <?php selected( $v_status, 'pending' ); ?>>⏳ در انتظار</option>
                            <option value="approved" <?php selected( $v_status, 'approved' ); ?>>✅ تایید شده</option>
                            <option value="rejected" <?php selected( $v_status, 'rejected' ); ?>>❌ رد شده</option>
                            <option value="archived" <?php selected( $v_status, 'archived' ); ?>>🗄️ بایگانی شده</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 2: Content -->
        <div class="persian-oa-card persian-oa-tab-content" data-tab-content="content">
            <div style="padding: 32px;">
                <h3 style="font-size: 18px; font-weight: 700; color: var(--persian-oa-gray-900); margin: 0 0 24px 0; padding-bottom: 16px; border-bottom: 2px solid var(--persian-oa-gray-200);">
                    📝 محتوا و پیوست‌ها
                </h3>

                <!-- خلاصه -->
                <div class="persian-oa-form-group">
                    <label class="persian-oa-label">خلاصه / توضیح مختصر</label>
                    <textarea name="description" id="editor-description" class="persian-oa-textarea" rows="3" placeholder="توضیح کوتاه برای نمایش در لیست نامه‌ها..."><?php echo esc_textarea( $v_description ); ?></textarea>
                    <small class="persian-oa-help-text">توضیح کوتاه (متن ساده) برای نمایش در لیست نامه‌ها</small>
                </div>

                <!-- محتوای کامل -->
                <div class="persian-oa-form-group persian-oa-mt-4">
                    <label class="persian-oa-label">متن کامل نامه</label>
                    <textarea name="content" id="editor-content" class="persian-oa-textarea" rows="6"><?php echo esc_textarea( $v_content ); ?></textarea>
                    <small class="persian-oa-help-text">متن کامل و تفصیلی نامه</small>
                </div>

                <!-- پیوست‌ها -->
                <div class="persian-oa-form-group persian-oa-mt-4">
                    <label class="persian-oa-label">پیوست فایل</label>
                    <div class="persian-oa-file-upload">
                        <input type="file" name="attachments[]" id="attachments" class="persian-oa-file-input" multiple accept="<?php echo esc_attr( AttachmentUploadService::acceptAttribute() ); ?>">
                        <label for="attachments" class="persian-oa-file-label">
                            📎 انتخاب فایل‌ها
                            <span style="font-size: 13px; color: var(--persian-oa-gray-600);">PDF, Word, Excel, تصویر, ZIP (حداکثر <?php echo esc_html(get_option('persian_oa_max_upload_size', 10)); ?>MB)</span>
                        </label>
                    </div>
                    <div id="file-list" class="persian-oa-file-list"></div>
                    
                    <?php if ($is_edit && !empty($attachments)): ?>
                        <div class="persian-oa-existing-files persian-oa-mt-3">
                            <strong>فایل‌های موجود:</strong>
                            <?php foreach ($attachments as $attachment): ?>
                                <div class="persian-oa-file-item">
                                    <a href="<?php echo esc_url( ProtectedFileHelper::download_url( ProtectedFileHelper::KIND_LETTER, (int) $attachment->id ) ); ?>" target="_blank" rel="noopener">
                                        📄 <?php echo esc_html($attachment->file_name); ?>
                                    </a>
                                    <span class="persian-oa-file-size">(<?php echo esc_html( size_format( $attachment->file_size ) ); ?>)</span>
                                    <a href="<?php echo esc_url( LetterActionController::deleteAttachmentUrl( (int) $attachment->id ) ); ?>" style="color:#dc2626;margin-right:8px;" onclick="return confirm('این پیوست حذف شود؟');">✕ حذف</a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- تگ‌ها و کلمات کلیدی -->
                <div class="persian-oa-form-grid persian-oa-mt-4">
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">تگ‌ها</label>
                        <input type="text" name="tags" class="persian-oa-input" 
                               value="<?php echo esc_attr( $v_tags ); ?>" 
                               placeholder="تگ1، تگ2، تگ3">
                        <small class="persian-oa-help-text">با کاما از هم جدا کنید</small>
                    </div>

                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">کلمات کلیدی</label>
                        <input type="text" name="keywords" class="persian-oa-input" 
                               value="<?php echo esc_attr( $v_keywords ); ?>" 
                               placeholder="کلیدواژه1، کلیدواژه2">
                        <small class="persian-oa-help-text">برای جستجوی بهتر</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 3: Workflow -->
        <div class="persian-oa-card persian-oa-tab-content" data-tab-content="workflow">
            <div style="padding: 32px;">
                <h3 style="font-size: 18px; font-weight: 700; color: var(--persian-oa-gray-900); margin: 0 0 24px 0; padding-bottom: 16px; border-bottom: 2px solid var(--persian-oa-gray-200);">
                    🔄 گردش کار و ارجاع
                </h3>

                <div class="persian-oa-form-grid">
                    <!-- گیرنده اصلی -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">گیرنده اصلی</label>
                        <select name="primary_recipient" class="persian-oa-select">
                            <option value="">انتخاب کنید</option>
                            <?php foreach ($users as $user): ?>
                                <option value="<?php echo esc_attr( (string) $user->ID ); ?>"
                                        <?php selected( $v_primary_rec, (int) $user->ID ); ?>>
                                    <?php echo esc_html( $user->display_name ); ?> (<?php echo esc_html( $user->user_email ); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="persian-oa-help-text">مسئول اصلی پاسخگویی به نامه</small>
                    </div>

                    <!-- مهلت پاسخ -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">مهلت پاسخگویی</label>
                        <div style="display:flex;gap:8px;align-items:center;">
                            <input type="text" id="deadline-jalali" name="deadline" class="persian-oa-input jalali-datepicker" 
                                   value="<?php echo esc_attr( $v_deadline ); ?>" 
                                   readonly placeholder="انتخاب تاریخ" style="cursor: pointer; background-color: #ffffff; flex:1;">
                            <button type="button" class="persian-oa-btn persian-oa-btn-outline" style="padding:8px 12px;" title="پاک کردن تاریخ" onclick="document.getElementById('deadline-jalali').value='';document.getElementById('deadline-gregorian').value='';">×</button>
                        </div>
                        <input type="hidden" id="deadline-gregorian" name="deadline_gregorian" 
                               value="<?php echo esc_attr( $v_deadline_g ); ?>">
                        <small class="persian-oa-help-text">تاریخ پایان مهلت پاسخ</small>
                    </div>
                </div>

                <!-- رونوشت به -->
                <div class="persian-oa-form-group persian-oa-mt-4">
                    <label class="persian-oa-label">رونوشت به (CC)</label>
                    <select name="cc_recipients[]" class="persian-oa-select" multiple size="6">
                        <?php foreach ($users as $user): ?>
                            <option value="<?php echo esc_attr( (string) $user->ID ); ?>"
                                    <?php selected( in_array( (int) $user->ID, $v_cc_list, true ) ); ?>>
                                <?php echo esc_html( $user->display_name ); ?> (<?php echo esc_html( $user->user_email ); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="persian-oa-help-text">برای انتخاب چند نفر، Ctrl را نگه دارید</small>
                </div>

                <!-- دستورالعمل -->
                <div class="persian-oa-form-group persian-oa-mt-4">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <label class="persian-oa-label" style="margin-bottom: 0;">دستورالعمل مدیر</label>
                        <select id="referral-action-select" class="persian-oa-select" style="width: auto; min-width: 200px; padding: 4px 8px; font-size: 13px;">
                            <option value="">انتخاب دستور سریع...</option>
                            <?php foreach (Constants::REFERRAL_ACTIONS as $key => $label): ?>
                                <option value="<?php echo esc_attr($label); ?>"><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <textarea name="instruction" id="instruction-text" class="persian-oa-textarea" rows="4" placeholder="دستورالعمل‌ها و توضیحات برای گیرنده..."><?php echo esc_textarea( $v_instruction ); ?></textarea>
                    <small class="persian-oa-help-text">راهنمایی برای نحوه رسیدگی به نامه</small>
                </div>

                <!-- یادداشت‌های داخلی -->
                <div class="persian-oa-form-group persian-oa-mt-4">
                    <label class="persian-oa-label">یادداشت‌های داخلی</label>
                    <textarea name="notes" class="persian-oa-textarea" rows="3" placeholder="یادداشت‌های خصوصی (فقط برای مدیران و ثبت‌کننده قابل مشاهده)"><?php echo esc_textarea( $v_notes ); ?></textarea>
                    <small class="persian-oa-help-text">این یادداشت‌ها فقط برای استفاده داخلی است</small>
                </div>
            </div>
        </div>

        <!-- Tab 4: Archive -->
        <div class="persian-oa-card persian-oa-tab-content" data-tab-content="archive">
            <div style="padding: 32px;">
                <h3 style="font-size: 18px; font-weight: 700; color: var(--persian-oa-gray-900); margin: 0 0 24px 0; padding-bottom: 16px; border-bottom: 2px solid var(--persian-oa-gray-200);">
                    📁 اطلاعات بایگانی
                </h3>

                <div class="persian-oa-form-grid">
                    <!-- کد بایگانی -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">کد بایگانی</label>
                        <input type="text" name="archive_code" class="persian-oa-input" 
                               value="<?php echo esc_attr( $v_archive ); ?>" 
                               placeholder="مثال: ARC-1403-001">
                        <small class="persian-oa-help-text">کد یکتای بایگانی</small>
                    </div>

                    <!-- محل بایگانی -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">محل بایگانی فیزیکی</label>
                        <input type="text" name="physical_location" class="persian-oa-input" 
                               value="<?php echo esc_attr( $v_location ); ?>" 
                               placeholder="مثال: انبار شماره 2">
                        <small class="persian-oa-help-text">محل نگهداری نسخه فیزیکی</small>
                    </div>

                    <!-- قفسه / فولدر -->
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">قفسه / فولدر</label>
                        <input type="text" name="shelf_folder" class="persian-oa-input" 
                               value="<?php echo esc_attr( $v_shelf ); ?>" 
                               placeholder="مثال: قفسه A، ردیف 3">
                        <small class="persian-oa-help-text">مشخصات دقیق محل نگهداری</small>
                    </div>
                </div>

                <div class="persian-oa-info-box persian-oa-mt-4">
                    <strong>💡 نکته:</strong> اطلاعات بایگانی برای پیگیری و یافتن نسخه فیزیکی نامه استفاده می‌شود.
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="persian-oa-card">
            <div style="padding: 24px; display: flex; gap: 12px; justify-content: flex-end; background: var(--persian-oa-gray-50); border-top: 2px solid var(--persian-oa-gray-200);">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-incoming-letters' ) ); ?>" class="persian-oa-btn persian-oa-btn-outline persian-oa-btn-lg">
                    ❌ انصراف
                </a>
                <?php if ( ! $is_edit || $letter->getStatus() === 'draft' ) : ?>
                <button type="submit" name="submit_mode" value="draft" class="persian-oa-btn persian-oa-btn-outline persian-oa-btn-lg">
                    💾 ذخیره پیش‌نویس
                </button>
                <?php endif; ?>
                <button type="submit" name="submit_mode" value="final" class="persian-oa-btn persian-oa-btn-primary persian-oa-btn-lg">
                    ✅ <?php echo esc_html( $is_edit ? 'ذخیره تغییرات' : 'ثبت نهایی' ); ?>
                </button>
            </div>
        </div>
    </form>
</div>

<?php
wp_add_inline_script('persian-oa-admin', "
jQuery(document).ready(function($) {
    
    // Update preview number when secretariat changes (new letter only)
    var secPreviews = " . wp_json_encode( array_map( [ JalaliDate::class, 'convertNumbers' ], $secretariat_previews ) ) . ";
    $('#persian-oa-secretariat-select').on('change', function() {
        var preview = secPreviews[$(this).val()];
        if (preview && !$('#persian-oa-number-preview').attr('name')) {
            $('#persian-oa-number-preview').val(preview);
        }
    });

    // Letter Type Selection
    $('#letter-type-select').on('change', function() {
        var type = $(this).val();
        var text = $(this).find('option:selected').text();
        var subjectInput = $('input[name=\"subject\"]');
        
        if (type && !subjectInput.val()) {
            subjectInput.val(text);
        }
    });

    // Referral Action Selection
    $('#referral-action-select').on('change', function() {
        var action = $(this).val();
        var textarea = $('#instruction-text');
        var currentVal = textarea.val();
        
        if (action) {
            if (currentVal) {
                textarea.val(currentVal + '\\n' + action);
            } else {
                textarea.val(action);
            }
            // Reset select
            $(this).val('');
        }
    });
    
    // Tab switching
    $('.persian-oa-tab').on('click', function() {
        var tab = $(this).data('tab');
        $('.persian-oa-tab').removeClass('active');
        $(this).addClass('active');
        $('.persian-oa-tab-content').removeClass('active');
        $('.persian-oa-tab-content[data-tab-content=\"' + tab + '\"]').addClass('active');
    });

    // Reveal tab containing the first invalid required input before HTML5 validation blocks submit silently
    var incomingFormEl = document.querySelector('.persian-oa-letter-form');
    if (incomingFormEl) {
        incomingFormEl.addEventListener('invalid', function(e) {
            var tabContent = e.target.closest('.persian-oa-tab-content');
            if (tabContent && !tabContent.classList.contains('active')) {
                var tabName = tabContent.getAttribute('data-tab-content');
                $('.persian-oa-tab').removeClass('active');
                $('.persian-oa-tab[data-tab=\"' + tabName + '\"]').addClass('active');
                $('.persian-oa-tab-content').removeClass('active');
                tabContent.classList.add('active');
            }
        }, true);
    }
    
    // File upload preview
    $('#attachments').on('change', function() {
        var files = this.files;
        var fileList = $('#file-list');
        fileList.empty();
        
        var maxSizeMB = " . esc_js(get_option('persian_oa_max_upload_size', 10)) . ";
        var maxSizeBytes = maxSizeMB * 1024 * 1024;
        var allowedTypes = " . wp_json_encode( AttachmentUploadService::allowedExtensions() ) . ";
        var hasError = false;
        
        for (var i = 0; i < files.length; i++) {
            var file = files[i];
            var size = (file.size / 1024 / 1024).toFixed(2);
            var ext = file.name.split('.').pop().toLowerCase();
            var item = $('<div class=\"persian-oa-file-item\"></div>');
            var sizeSpan = $('<span class=\"persian-oa-file-size\"></span>');
            
            if (file.size > maxSizeBytes) {
                item.css({ color: '#c33', border: '1px solid #c33' }).text('❌ ' + file.name + ' ');
                sizeSpan.text('(' + size + ' MB - بیش از حد مجاز)');
                hasError = true;
            } else if (allowedTypes.indexOf(ext) === -1) {
                item.css({ color: '#c33', border: '1px solid #c33' }).text('❌ ' + file.name + ' ');
                sizeSpan.text('(فرمت مجاز نیست)');
                hasError = true;
            } else {
                item.text('📄 ' + file.name + ' ');
                sizeSpan.text('(' + size + ' MB)');
            }
            item.append(sizeSpan);
            fileList.append(item);
        }
        
        $('button[type=\"submit\"]').prop('disabled', hasError);
        if (hasError) {
            var warn = $('<div style=\"padding:12px;background:#fee;border:1px solid #c33;border-radius:4px;margin-bottom:12px;color:#c33;display:flex;justify-content:space-between;align-items:center;\"><span>⚠️ برخی فایل‌ها نامعتبر هستند.</span></div>');
            var clearBtn = $('<button type=\"button\" class=\"button button-small\">پاک کردن فایل‌ها</button>').on('click', function() {
                $('#attachments').val('').trigger('change');
            });
            warn.append(clearBtn);
            fileList.prepend(warn);
        }
    });
    
    // Initialize Date Pickers
    if (typeof SimplePersianDatePicker !== 'undefined') {
        
        // تاریخ نامه
        new SimplePersianDatePicker(
            document.getElementById('letter-date-jalali'),
            document.getElementById('letter-date-gregorian'),
            { defaultToday: true }
        );
        
        // تاریخ دریافت
        new SimplePersianDatePicker(
            document.getElementById('received-date-jalali'),
            document.getElementById('received-date-gregorian'),
            { defaultToday: true }
        );
        
        // مهلت پاسخ
        new SimplePersianDatePicker(
            document.getElementById('deadline-jalali'),
            document.getElementById('deadline-gregorian'),
            { defaultToday: false }
        );
        
    } else {
        console.error('❌ SimplePersianDatePicker not loaded');
    }

    // Initialize CKEditor 5
    if (typeof ClassicEditor !== 'undefined') {
        const editorConfig = {
            language: 'fa',
            toolbar: [ 'heading', '|', 'bold', 'italic', 'link', 'bulletedList', 'numberedList', 'blockQuote', '|', 'undo', 'redo' ],
            heading: {
                options: [
                    { model: 'paragraph', title: 'پاراگراف', class: 'ck-heading_paragraph' },
                    { model: 'heading1', view: 'h1', title: 'تیتر ۱', class: 'ck-heading_heading1' },
                    { model: 'heading2', view: 'h2', title: 'تیتر ۲', class: 'ck-heading_heading2' },
                    { model: 'heading3', view: 'h3', title: 'تیتر ۳', class: 'ck-heading_heading3' }
                ]
            }
        };

        ['editor-content'].forEach(id => {
            const element = document.getElementById(id);
            if (element) {
                ClassicEditor
                    .create(element, editorConfig)
                    .then(editor => {
                        editor.model.document.on('change:data', () => {
                            element.value = editor.getData();
                        });
                        $('.persian-oa-letter-form').on('submit', () => {
                            element.value = editor.getData();
                        });
                    })
                    .catch(error => {
                        console.error('❌ CKEditor error:', error);
                    });
            }
        });
    } else {
        console.error('❌ ClassicEditor is not defined');
    }
});
");
?>







