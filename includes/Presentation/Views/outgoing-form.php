<?php
/**
 * Outgoing Letter Form View
 * Variables from OutgoingLetterController::renderForm().
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 * @package OfficeAutomation
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
use PersianOfficeAutomation\Application\DTO\OutgoingLetterDTO;
use PersianOfficeAutomation\Application\Services\AttachmentUploadService;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\ProtectedFileHelper;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Presentation\Controllers\LetterActionController;

$is_edit      = isset( $letter ) && $letter;
$old_input    = isset( $old_input ) && is_array( $old_input ) ? $old_input : [];
$secretariat_previews = isset( $secretariat_previews ) && is_array( $secretariat_previews ) ? $secretariat_previews : [];
$out_val      = static function ( string $key, string $fallback = '' ) use ( $old_input ): string {
    return array_key_exists( $key, $old_input ) ? (string) $old_input[ $key ] : $fallback;
};
$reply_source = $reply_source ?? null;
$rejection_reason = isset( $rejection_reason ) ? (string) $rejection_reason : '';
$page_title   = $is_edit ? 'ویرایش نامه صادره' : ( $reply_source ? 'پاسخ به نامه وارده' : 'ثبت نامه صادره جدید' );
$page_icon    = $is_edit ? '✏️' : '➕';

$v_subject         = $out_val( 'subject', $is_edit ? (string) $letter->getSubject() : ( $reply_source ? 'پاسخ: ' . $reply_source->getSubject() : '' ) );
$v_recipient       = $out_val( 'recipient', $is_edit ? (string) $letter->getRecipient() : ( $reply_source ? (string) $reply_source->getSender() : '' ) );
$v_reference       = $out_val( 'reference_number', $is_edit ? (string) $letter->getReferenceNumber() : ( $reply_source ? (string) $reply_source->getNumber() : '' ) );
$v_priority        = $out_val( 'priority', $is_edit ? (string) $letter->getPriority() : 'normal' );
$v_confidentiality = $out_val( 'confidentiality', $is_edit ? (string) $letter->getConfidentiality() : 'normal' );
$v_method          = $out_val( 'delivery_method', $is_edit ? (string) $letter->getDeliveryMethod() : '' );
$v_sent_at         = $out_val( 'sent_at_gregorian', $is_edit && $letter->getSentAt() ? substr( (string) $letter->getSentAt(), 0, 10 ) : '' );
$v_content         = $out_val( 'content', $is_edit ? (string) $letter->getContent() : '' );
$v_notes           = $out_val( 'notes', $is_edit ? (string) $letter->getNotes() : '' );
$v_signer          = array_key_exists( 'signer', $old_input ) ? (int) $old_input['signer'] : ( $is_edit ? (int) $letter->getPrimaryRecipient() : get_current_user_id() );
$cc_recipients     = array_key_exists( 'cc_recipients', $old_input ) && is_array( $old_input['cc_recipients'] ) ? array_map( 'intval', $old_input['cc_recipients'] ) : array_map( 'intval', $cc_recipients ?? [] );
?>

<div class="persian-oa-wrap">
    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( esc_html( $page_icon ) ) ); ?></span>
                    <?php echo esc_html( $page_title ); ?>
                </h1>
                <p class="persian-oa-subtitle">تاریخ: <?php echo esc_html( JalaliDate::now( 'l، j F Y' ) ); ?></p>
            </div>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-outgoing' ) ); ?>" class="persian-oa-btn persian-oa-btn-outline">← بازگشت به لیست</a>
        </div>
    </div>

    <?php if ( ! empty( $errors ) ) : ?>
    <div class="persian-oa-card persian-oa-mb-4" style="background: #fee; border-right: 4px solid #c33;">
        <div style="padding: 20px;">
            <h3 style="color: #c33; margin: 0 0 12px 0;">❌ خطاهای فرم:</h3>
            <ul style="margin: 0; padding-right: 20px; color: #c33;">
                <?php foreach ( $errors as $error ) : ?>
                    <li><?php echo esc_html( $error ); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <?php if ( $rejection_reason !== '' ) : ?>
    <div class="persian-oa-card persian-oa-mb-4" style="background:#fef2f2;border-right:4px solid #dc2626;">
        <div style="padding:16px 20px;color:#991b1b;">
            <strong>❌ علت رد نامه توسط امضاکننده:</strong>
            <div style="margin-top:6px;"><?php echo nl2br( esc_html( $rejection_reason ) ); ?></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ( $reply_source ) : ?>
    <div class="persian-oa-alert persian-oa-alert-info" style="margin-bottom:16px;">
        این نامه در پاسخ به نامه وارده شماره <strong><?php echo esc_html( JalaliDate::convertNumbers( $reply_source->getNumber() ) ); ?></strong> ثبت می‌شود و پس از تأیید، نامه وارده «پاسخ داده شده» علامت می‌خورد.
    </div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="persian-oa-letter-form">
        <input type="hidden" name="action" value="persian_oa_save_outgoing_letter">
        <?php wp_nonce_field( 'persian_oa_save_outgoing_letter', 'persian_oa_outgoing_nonce' ); ?>
        <?php if ( $is_edit ) : ?>
            <input type="hidden" name="id" value="<?php echo esc_attr( (string) $letter->getId() ); ?>">
        <?php endif; ?>

        <div class="persian-oa-tabs-container">
            <div class="persian-oa-tabs">
                <button type="button" class="persian-oa-tab active" data-tab="basic">📋 اطلاعات اولیه</button>
                <button type="button" class="persian-oa-tab" data-tab="content">📝 محتوا و پیوست</button>
                <button type="button" class="persian-oa-tab" data-tab="workflow">🔄 امضا، رونوشت و ارسال</button>
            </div>
        </div>

        <!-- Tab 1: Basic Information -->
        <div class="persian-oa-card persian-oa-tab-content active" data-tab-content="basic">
            <div style="padding: 32px;">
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

                    <?php
                    $outgoing_number = $in_val( 'letter_number', $is_edit ? (string) $letter->getNumber() : (string) ( $next_number ?? '' ) );
                    $v_letter_date   = $in_val( 'letter_date', $is_edit && $letter->getLetterDate() ? JalaliDate::format( $letter->getLetterDate(), 'date' ) : JalaliDate::now( 'Y/m/d' ) );
                    $v_letter_date_g = $in_val( 'letter_date_gregorian', $is_edit && $letter->getLetterDate() ? substr( (string) $letter->getLetterDate(), 0, 10 ) : current_time( 'Y-m-d' ) );
                    ?>
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label<?php echo esc_attr( $is_edit ? ' required' : '' ); ?>">شماره نامه صادره</label>
                        <input type="text" id="persian-oa-number-preview" <?php echo $is_edit ? 'name="letter_number" required' : 'readonly'; ?> class="persian-oa-input"
                               value="<?php echo esc_attr( $outgoing_number !== '' ? JalaliDate::convertNumbers( $outgoing_number ) : '' ); ?>">
                        <small class="persian-oa-help-text"><?php echo esc_html( $is_edit ? 'شماره یکتای نامه در سیستم' : 'شماره یکتا بر اساس دبیرخانه انتخابی به‌صورت خودکار تخصیص می‌یابد' ); ?></small>
                    </div>

                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label required">تاریخ نامه</label>
                        <input type="text" id="letter-date-jalali" name="letter_date" class="persian-oa-input jalali-datepicker"
                               value="<?php echo esc_attr( $v_letter_date ); ?>"
                               required readonly style="cursor: pointer; background-color: #ffffff;">
                        <input type="hidden" id="letter-date-gregorian" name="letter_date_gregorian"
                               value="<?php echo esc_attr( $v_letter_date_g ); ?>">
                    </div>

                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label required">اولویت</label>
                        <select name="priority" class="persian-oa-select" required>
                            <?php foreach ( [ 'normal', 'high', 'urgent' ] as $priority_key ) : ?>
                                <option value="<?php echo esc_attr( $priority_key ); ?>" <?php selected( $v_priority, $priority_key ); ?>><?php echo esc_html( UIHelper::priorityLabel( $priority_key ) ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">سطح محرمانگی</label>
                        <select name="confidentiality" class="persian-oa-select">
                            <option value="normal" <?php selected( $v_confidentiality, 'normal' ); ?>>عادی</option>
                            <option value="confidential" <?php selected( $v_confidentiality, 'confidential' ); ?>>محرمانه</option>
                            <option value="highly_confidential" <?php selected( $v_confidentiality, 'highly_confidential' ); ?>>خیلی محرمانه</option>
                        </select>
                    </div>

                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">عطف به (شماره نامه مرتبط)</label>
                        <input type="text" name="reference_number" class="persian-oa-input" value="<?php echo esc_attr( $v_reference ); ?>" placeholder="مثال: IN-1405/0012">
                        <small class="persian-oa-help-text">اگر شماره یک نامه وارده باشد، پس از تأیید این نامه، آن نامه «پاسخ داده شده» می‌شود.</small>
                    </div>
                </div>

                <div class="persian-oa-form-group persian-oa-mt-4">
                    <label class="persian-oa-label required">موضوع نامه</label>
                    <input type="text" name="subject" class="persian-oa-input" value="<?php echo esc_attr( $v_subject ); ?>" required>
                </div>

                <div class="persian-oa-form-group persian-oa-mt-4">
                    <label class="persian-oa-label required">گیرنده (سازمان / شخص)</label>
                    <input type="text" name="recipient" class="persian-oa-input" value="<?php echo esc_attr( $v_recipient ); ?>" required>
                </div>
            </div>
        </div>

        <!-- Tab 2: Content -->
        <div class="persian-oa-card persian-oa-tab-content" data-tab-content="content">
            <div style="padding: 32px;">
                <div class="persian-oa-form-group">
                    <label class="persian-oa-label required">متن نامه</label>
                    <textarea name="content" id="editor-content" class="persian-oa-textarea" style="visibility:hidden; height:0;"><?php echo esc_textarea( $v_content ); ?></textarea>
                </div>

                <div class="persian-oa-form-group persian-oa-mt-4">
                    <label class="persian-oa-label">پیوست‌ها</label>
                    <div class="persian-oa-file-upload">
                        <input type="file" name="attachments[]" id="attachments" class="persian-oa-file-input" multiple accept="<?php echo esc_attr( AttachmentUploadService::acceptAttribute() ); ?>">
                        <label for="attachments" class="persian-oa-file-label">
                            📎 انتخاب فایل‌ها
                            <span style="font-size: 13px; color: var(--persian-oa-gray-600);">حداکثر <?php echo esc_html( (string) get_option( 'persian_oa_max_upload_size', 10 ) ); ?>MB برای هر فایل</span>
                        </label>
                    </div>
                    <div id="file-list" class="persian-oa-file-list"></div>

                    <?php if ( ! empty( $attachments ) ) : ?>
                        <div class="persian-oa-mt-3">
                            <strong>فایل‌های موجود:</strong>
                            <?php foreach ( $attachments as $att ) : ?>
                                <div class="persian-oa-file-item">
                                    <a href="<?php echo esc_url( ProtectedFileHelper::download_url( ProtectedFileHelper::KIND_LETTER, (int) $att->id ) ); ?>" target="_blank" rel="noopener">📄 <?php echo esc_html( $att->file_name ); ?></a>
                                    <span class="persian-oa-file-size">(<?php echo esc_html( size_format( (int) $att->file_size ) ); ?>)</span>
                                    <a href="<?php echo esc_url( LetterActionController::deleteAttachmentUrl( (int) $att->id ) ); ?>" style="color:#dc2626;margin-right:8px;" onclick="return confirm('این پیوست حذف شود؟');">✕ حذف</a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Tab 3: Signer, CC and dispatch -->
        <div class="persian-oa-card persian-oa-tab-content" data-tab-content="workflow">
            <div style="padding: 32px;">
                <div class="persian-oa-form-grid">
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label required">امضا کننده (تأییدکننده)</label>
                        <select name="signer" class="persian-oa-select" required>
                            <option value="">انتخاب کنید</option>
                            <?php foreach ( $users as $user ) : ?>
                                <option value="<?php echo esc_attr( (string) $user->ID ); ?>" <?php selected( $v_signer, (int) $user->ID ); ?>><?php echo esc_html( $user->display_name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="persian-oa-help-text">با «ارسال برای تایید»، نامه در کارتابل این شخص قرار می‌گیرد.</small>
                    </div>

                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">روش ارسال</label>
                        <select name="delivery_method" class="persian-oa-select">
                            <option value="">— انتخاب —</option>
                            <?php foreach ( OutgoingLetterDTO::DELIVERY_METHODS as $method_key => $method_label ) : ?>
                                <option value="<?php echo esc_attr( $method_key ); ?>" <?php selected( $v_method, $method_key ); ?>><?php echo esc_html( $method_label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label">تاریخ ارسال</label>
                        <input type="text" id="sent-at-jalali" name="sent_at" class="persian-oa-input"
                               value="<?php echo esc_attr( $v_sent_at !== '' ? JalaliDate::format( $v_sent_at, 'date' ) : '' ); ?>"
                               readonly placeholder="پس از تأیید خودکار ثبت می‌شود" style="cursor:pointer;background:#fff;">
                        <input type="hidden" id="sent-at-gregorian" name="sent_at_gregorian" value="<?php echo esc_attr( $v_sent_at ); ?>">
                    </div>
                </div>

                <div class="persian-oa-form-group persian-oa-mt-4">
                    <label class="persian-oa-label">رونوشت داخلی (CC)</label>
                    <select name="cc_recipients[]" class="persian-oa-select" multiple size="5">
                        <?php foreach ( $users as $user ) : ?>
                            <option value="<?php echo esc_attr( (string) $user->ID ); ?>" <?php selected( in_array( (int) $user->ID, $cc_recipients, true ) ); ?>><?php echo esc_html( $user->display_name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="persian-oa-help-text">برای انتخاب چند نفر، Ctrl را نگه دارید.</small>
                </div>

                <div class="persian-oa-form-group persian-oa-mt-4">
                    <label class="persian-oa-label">یادداشت‌های داخلی</label>
                    <textarea name="notes" class="persian-oa-textarea" rows="3" placeholder="یادداشت‌های خصوصی (فقط برای مدیران، ثبت‌کننده و امضاکننده)"><?php echo esc_textarea( $v_notes ); ?></textarea>
                </div>
            </div>
        </div>

        <div class="persian-oa-card">
            <div style="padding: 24px; display: flex; gap: 12px; justify-content: flex-end; background: var(--persian-oa-gray-50); border-top: 2px solid var(--persian-oa-gray-200);">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-outgoing' ) ); ?>" class="persian-oa-btn persian-oa-btn-outline persian-oa-btn-lg">❌ انصراف</a>
                <button type="submit" name="save_draft" formnovalidate class="persian-oa-btn persian-oa-btn-outline persian-oa-btn-lg">💾 ذخیره پیش‌نویس</button>
                <button type="submit" name="submit_approval" class="persian-oa-btn persian-oa-btn-primary persian-oa-btn-lg">📨 ارسال برای تایید</button>
            </div>
        </div>
    </form>
</div>

<?php
wp_add_inline_script( 'persian-oa-admin', "
jQuery(document).ready(function($) {
    $('.persian-oa-tab').on('click', function() {
        var tab = $(this).data('tab');
        $('.persian-oa-tab').removeClass('active');
        $(this).addClass('active');
        $('.persian-oa-tab-content').removeClass('active');
        $('.persian-oa-tab-content[data-tab-content=\"' + tab + '\"]').addClass('active');
    });

    var secPreviews = " . wp_json_encode( array_map( [ JalaliDate::class, 'convertNumbers' ], $secretariat_previews ) ) . ";
    $('#persian-oa-secretariat-select').on('change', function() {
        var preview = secPreviews[$(this).val()];
        if (preview && !$('#persian-oa-number-preview').attr('name')) {
            $('#persian-oa-number-preview').val(preview);
        }
    });

    $('#attachments').on('change', function() {
        var list = $('#file-list').empty();
        var maxSizeMB = " . esc_js( (string) get_option( 'persian_oa_max_upload_size', 10 ) ) . ";
        var maxSizeBytes = maxSizeMB * 1024 * 1024;
        var allowedTypes = " . wp_json_encode( AttachmentUploadService::allowedExtensions() ) . ";
        var hasError = false;
        Array.prototype.forEach.call(this.files, function(file) {
            var sizeMB = (file.size / 1048576).toFixed(2);
            var ext = file.name.split('.').pop().toLowerCase();
            if (file.size > maxSizeBytes) {
                list.append($('<div class=\"persian-oa-file-item\" style=\"color:#c33;border:1px solid #c33;\"></div>').text('❌ ' + file.name + ' (' + sizeMB + ' MB - بیش از حد مجاز)'));
                hasError = true;
            } else if (allowedTypes.indexOf(ext) === -1) {
                list.append($('<div class=\"persian-oa-file-item\" style=\"color:#c33;border:1px solid #c33;\"></div>').text('❌ ' + file.name + ' (فرمت مجاز نیست)'));
                hasError = true;
            } else {
                list.append($('<div class=\"persian-oa-file-item\"></div>').text('📎 ' + file.name + ' (' + sizeMB + ' MB)'));
            }
        });
        $('button[type=\"submit\"]').prop('disabled', hasError);
        if (hasError) {
            list.prepend('<div style=\"padding:10px;background:#fee;border:1px solid #c33;border-radius:4px;margin-bottom:8px;color:#c33;\">⚠️ برخی فایل‌ها نامعتبر هستند.</div>');
        }
    });

    if (typeof SimplePersianDatePicker !== 'undefined') {
        new SimplePersianDatePicker(document.getElementById('letter-date-jalali'), document.getElementById('letter-date-gregorian'), { defaultToday: true });
        new SimplePersianDatePicker(document.getElementById('sent-at-jalali'), document.getElementById('sent-at-gregorian'), { defaultToday: false });
    }

    if (typeof ClassicEditor !== 'undefined') {
        var source = document.querySelector('#editor-content');
        ClassicEditor.create(source, {
            language: 'fa',
            toolbar: [ 'heading', '|', 'bold', 'italic', 'link', 'bulletedList', 'numberedList', 'blockQuote', '|', 'undo', 'redo' ]
        }).then(function(editor) {
            editor.model.document.on('change:data', function() { source.value = editor.getData(); });
            $('.persian-oa-letter-form').on('submit', function() { source.value = editor.getData(); });
        });
    }
    var outgoingFormEl = document.querySelector('.persian-oa-letter-form');
    if (outgoingFormEl) {
        outgoingFormEl.addEventListener('invalid', function(e) {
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
});
" );
?>
