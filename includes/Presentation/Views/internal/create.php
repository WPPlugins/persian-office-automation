<?php
/**
 * Internal Letters - Create View
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Common\ProtectedFileHelper;
use PersianOfficeAutomation\Application\Services\AttachmentUploadService;
use PersianOfficeAutomation\Presentation\Controllers\LetterActionController;

$users = $users ?? [];
$list_url = admin_url('admin.php?page=persian-oa-internal');
$is_reply = ! empty( $is_reply );
$editing_letter = $editing_letter ?? null;
$prefill_cc_ids = array_map( 'intval', $prefill_cc_ids ?? [] );
$prefill_content = isset( $prefill_content ) ? (string) $prefill_content : '';
$existing_attachments = $existing_attachments ?? [];
$reply_to_id = isset( $reply_to_id ) ? (int) $reply_to_id : 0;
$reply_original = $reply_original ?? null;
$prefill_recipient_id = isset( $prefill_recipient_id ) ? (int) $prefill_recipient_id : 0;
$prefill_subject = isset( $prefill_subject ) ? (string) $prefill_subject : '';
$prefill_priority = isset( $prefill_priority ) ? (string) $prefill_priority : 'normal';
$prefill_confidentiality = isset( $prefill_confidentiality ) ? (string) $prefill_confidentiality : 'normal';
$back_url = $list_url;
if ( $is_reply && $reply_to_id ) {
    $back_url = UIHelper::letterViewUrl( 'internal', $reply_to_id );
} elseif ( $editing_letter ) {
    $back_url = admin_url( 'admin.php?page=persian-oa-internal&tab=drafts' );
}
$form_title = $is_reply ? 'پاسخ به نامه' : ( $editing_letter ? 'ویرایش پیش‌نویس' : 'نامه جدید' );
?>

<div class="persian-oa-wrap persian-oa-internal-create">
    <!-- Header -->
    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post(UIHelper::getTitleIcon($is_reply ? '↩️' : '✉️')); ?></span>
                    <?php echo esc_html( $form_title ); ?>
                    <?php if ( $editing_letter ) : ?>
                        <span class="persian-oa-badge persian-oa-badge-warning" style="font-size:13px;"><?php echo esc_html( JalaliDate::convertNumbers( $editing_letter->getNumber() ) ); ?></span>
                    <?php endif; ?>
                </h1>
                <p class="persian-oa-subtitle">
                    <a href="<?php echo esc_url( $list_url ); ?>" class="persian-oa-breadcrumb-link">مکاتبات داخلی</a>
                    <span class="persian-oa-breadcrumb-sep">/</span>
                    <?php echo $is_reply ? esc_html( 'ارسال پاسخ به فرستنده' ) : esc_html( 'ارسال نامه به همکار' ); ?>
                </p>
            </div>
            <a href="<?php echo esc_url( $back_url ); ?>" class="persian-oa-btn persian-oa-btn-outline">
                ← <?php echo $is_reply ? esc_html( 'بازگشت به نامه' ) : esc_html( 'بازگشت به لیست' ); ?>
            </a>
        </div>
    </div>

    <div class="persian-oa-card persian-oa-form-card">
        <div class="persian-oa-form-card-body">
            <?php if ( ! empty( $form_errors ) && is_array( $form_errors ) ) : ?>
                <div class="persian-oa-alert persian-oa-alert-danger" style="margin-bottom:20px;">
                    <strong>⚠️ لطفاً خطاهای زیر را برطرف کنید:</strong>
                    <ul style="margin:8px 0 0 0;padding-right:20px;">
                        <?php foreach ( $form_errors as $err_msg ) : ?>
                            <li><?php echo esc_html( (string) $err_msg ); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="persian-oa-form persian-oa-letter-form" enctype="multipart/form-data">
                <input type="hidden" name="action" value="persian_oa_create_internal_letter">
                <?php wp_nonce_field('persian_oa_create_internal_letter_nonce', '_wpnonce'); ?>
                <?php if ( $is_reply && $reply_to_id ) : ?>
                    <input type="hidden" name="reply_to_id" value="<?php echo esc_attr( (string) $reply_to_id ); ?>">
                <?php endif; ?>
                <?php if ( $editing_letter ) : ?>
                    <input type="hidden" name="letter_id" value="<?php echo esc_attr( (string) $editing_letter->getId() ); ?>">
                <?php endif; ?>

                <?php if ( $is_reply && $reply_original ) : ?>
                <div class="persian-oa-form-section persian-oa-reply-original">
                    <h3 class="persian-oa-form-section-title">
                        <span class="dashicons dashicons-email-alt"></span>
                        نامه اصلی
                    </h3>
                    <div class="persian-oa-reply-original-card">
                        <div class="persian-oa-reply-original-meta">
                            <span><strong>شماره:</strong> <?php echo esc_html( JalaliDate::convertNumbers( $reply_original->getNumber() ) ); ?></span>
                            <span><strong>موضوع:</strong> <?php echo esc_html( $reply_original->getSubject() ); ?></span>
                            <span><strong>تاریخ:</strong> <?php echo esc_html( JalaliDate::format( $reply_original->getCreatedAt() ) ); ?></span>
                        </div>
                        <div class="persian-oa-reply-original-body">
                            <?php echo wp_kses_post( $reply_original->getContent() ); ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Section: گیرنده و تنظیمات -->
                <div class="persian-oa-form-section">
                    <h3 class="persian-oa-form-section-title">
                        <span class="dashicons dashicons-admin-users"></span>
                        گیرنده و تنظیمات
                    </h3>
                    <div class="persian-oa-form-grid persian-oa-form-grid-2">
                        <div class="persian-oa-form-group">
                            <label class="persian-oa-label required" for="recipient_id">گیرنده</label>
                            <select name="recipient_id" id="recipient_id" class="persian-oa-input persian-oa-select" required>
                                <option value="">— انتخاب گیرنده —</option>
                                <?php foreach ($users as $user) : ?>
                                    <?php if ((int) $user->ID !== get_current_user_id()) : ?>
                                        <option value="<?php echo esc_attr((string) $user->ID); ?>" <?php selected( $prefill_recipient_id, (int) $user->ID ); ?>>
                                            <?php echo esc_html($user->display_name); ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="persian-oa-form-group">
                            <label class="persian-oa-label" for="priority">اولویت</label>
                            <select name="priority" id="priority" class="persian-oa-input persian-oa-select">
                                <option value="normal" <?php selected( $prefill_priority, 'normal' ); ?>>عادی</option>
                                <option value="high" <?php selected( $prefill_priority, 'high' ); ?>>فوری</option>
                                <option value="urgent" <?php selected( $prefill_priority, 'urgent' ); ?>>آنی</option>
                            </select>
                        </div>
                        <div class="persian-oa-form-group">
                            <label class="persian-oa-label" for="confidentiality">سطح محرمانگی</label>
                            <select name="confidentiality" id="confidentiality" class="persian-oa-input persian-oa-select">
                                <option value="normal" <?php selected( $prefill_confidentiality, 'normal' ); ?>>عادی</option>
                                <option value="confidential" <?php selected( $prefill_confidentiality, 'confidential' ); ?>>محرمانه</option>
                                <option value="highly_confidential" <?php selected( $prefill_confidentiality, 'highly_confidential' ); ?>>خیلی محرمانه</option>
                            </select>
                        </div>
                    </div>
                    <div class="persian-oa-form-group" style="margin-top: 20px;">
                        <label class="persian-oa-label" for="cc_recipients">رونوشت به (CC)</label>
                        <select name="cc_recipients[]" id="cc_recipients" class="persian-oa-input persian-oa-select" multiple size="4">
                            <?php foreach ($users as $user) : ?>
                                <?php if ((int) $user->ID !== get_current_user_id()) : ?>
                                    <option value="<?php echo esc_attr((string) $user->ID); ?>" <?php selected( in_array( (int) $user->ID, $prefill_cc_ids, true ) ); ?>>
                                        <?php echo esc_html($user->display_name); ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <p class="persian-oa-field-hint">برای انتخاب چند نفر، Ctrl (ویندوز) یا ⌘ (مک) را نگه دارید.</p>
                    </div>
                </div>

                <!-- Section: موضوع -->
                <div class="persian-oa-form-section">
                    <h3 class="persian-oa-form-section-title">
                        <span class="dashicons dashicons-edit-large"></span>
                        موضوع نامه
                    </h3>
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label required" for="subject">موضوع</label>
                        <input type="text" name="subject" id="subject" class="persian-oa-input" required
                               placeholder="موضوع نامه را به صورت خلاصه وارد کنید..."
                               value="<?php echo esc_attr( $prefill_subject ); ?>"
                               autofocus>
                    </div>
                </div>

                <!-- Section: متن نامه - CKEditor 5 -->
                <div class="persian-oa-form-section persian-oa-form-section-editor">
                    <h3 class="persian-oa-form-section-title">
                        <span class="dashicons dashicons-editor-alignleft"></span>
                        متن نامه
                    </h3>
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label required" for="persian-oa-internal-letter-content">متن نامه</label>
                        <div class="persian-oa-ckeditor-wrapper">
                            <textarea name="content" id="persian-oa-internal-letter-content" class="persian-oa-textarea persian-oa-editor-source" rows="14" placeholder="متن نامه را اینجا بنویسید..."><?php echo esc_textarea( $prefill_content ); ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Section: پیوست -->
                <div class="persian-oa-form-section">
                    <h3 class="persian-oa-form-section-title">
                        <span class="dashicons dashicons-paperclip"></span>
                        پیوست فایل
                    </h3>
                    <div class="persian-oa-form-group">
                        <label class="persian-oa-label" for="attachments">فایل‌های پیوست</label>
                        <div class="persian-oa-file-upload">
                            <input type="file" name="attachments[]" id="attachments" class="persian-oa-file-input" multiple accept="<?php echo esc_attr( AttachmentUploadService::acceptAttribute() ); ?>">
                            <label for="attachments" class="persian-oa-file-label">
                                📎 انتخاب فایل‌ها
                                <span class="persian-oa-file-hint">PDF, Word, Excel, تصویر, ZIP (حداکثر <?php echo esc_html((string) get_option('persian_oa_max_upload_size', 10)); ?>MB)</span>
                            </label>
                        </div>
                        <div id="persian-oa-internal-file-list" class="persian-oa-file-list"></div>
                        <?php foreach ( $existing_attachments as $att ) : ?>
                            <div class="persian-oa-file-item" style="margin-top:6px;">
                                <a href="<?php echo esc_url( ProtectedFileHelper::download_url( ProtectedFileHelper::KIND_LETTER, (int) $att->id ) ); ?>" target="_blank" rel="noopener">📄 <?php echo esc_html( $att->file_name ); ?></a>
                                <a href="<?php echo esc_url( LetterActionController::deleteAttachmentUrl( (int) $att->id ) ); ?>" style="color:#dc2626;margin-right:8px;" onclick="return confirm('این پیوست حذف شود؟');">✕ حذف</a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Actions -->
                <div class="persian-oa-form-actions persian-oa-form-actions-footer">
                    <button type="submit" name="submit_action" value="send" class="persian-oa-btn persian-oa-btn-primary persian-oa-btn-lg">
                        <span class="dashicons dashicons-email-alt"></span>
                        <?php echo $is_reply ? esc_html( 'ارسال پاسخ' ) : esc_html( 'ارسال نامه' ); ?>
                    </button>
                    <button type="submit" name="submit_action" value="draft" formnovalidate class="persian-oa-btn persian-oa-btn-outline persian-oa-btn-lg">
                        <span class="dashicons dashicons-saved"></span>
                        ذخیره پیش‌نویس
                    </button>
                    <a href="<?php echo esc_url( $back_url ); ?>" class="persian-oa-btn persian-oa-btn-outline">
                        انصراف
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>
<?php
wp_add_inline_script('persian-oa-admin', "
(function() {
    var fileInput = document.getElementById('attachments');
    var fileList = document.getElementById('persian-oa-internal-file-list');
    var maxSizeMB = " . esc_js( (string) get_option( 'persian_oa_max_upload_size', 10 ) ) . ";
    var maxSizeBytes = parseFloat(maxSizeMB) * 1024 * 1024;
    var allowedTypes = " . wp_json_encode( AttachmentUploadService::allowedExtensions() ) . ";
    if (fileInput && fileList) {
        fileInput.addEventListener('change', function() {
            fileList.innerHTML = '';
            var files = Array.prototype.slice.call(this.files);
            var hasError = false;
            files.forEach(function(f) {
                var span = document.createElement('span');
                span.className = 'persian-oa-file-item';
                var ext = (f.name.split('.').pop() || '').toLowerCase();
                var sizeLabel = f.size < 1024 ? f.size + ' B' : (f.size < 1024*1024 ? (f.size/1024).toFixed(1) + ' KB' : (f.size/1024/1024).toFixed(1) + ' MB');
                if (f.size > maxSizeBytes) {
                    span.style.color = '#c33';
                    span.style.border = '1px solid #c33';
                    span.textContent = '\u274C ' + f.name + ' (' + sizeLabel + ' - بیش از حد مجاز)';
                    hasError = true;
                } else if (allowedTypes.indexOf(ext) === -1) {
                    span.style.color = '#c33';
                    span.style.border = '1px solid #c33';
                    span.textContent = '\u274C ' + f.name + ' (فرمت مجاز نیست)';
                    hasError = true;
                } else {
                    span.textContent = '\uD83D\uDCC4 ' + f.name + ' (' + sizeLabel + ')';
                }
                fileList.appendChild(span);
            });
            document.querySelectorAll('.persian-oa-letter-form button[type=\"submit\"]').forEach(function(btn) {
                btn.disabled = hasError;
            });
            if (hasError) {
                var warn = document.createElement('div');
                warn.style.cssText = 'padding:10px 12px;background:#fee2e2;border:1px solid #dc2626;border-radius:6px;margin-bottom:8px;color:#991b1b;display:flex;justify-content:space-between;align-items:center;width:100%;';
                var txt = document.createElement('span');
                txt.textContent = '⚠️ برخی فایل‌های انتخابی مجاز نیستند.';
                var clr = document.createElement('button');
                clr.type = 'button';
                clr.className = 'button button-small';
                clr.textContent = 'پاک کردن فایل‌ها';
                clr.addEventListener('click', function() {
                    fileInput.value = '';
                    fileInput.dispatchEvent(new Event('change'));
                });
                warn.appendChild(txt);
                warn.appendChild(clr);
                fileList.insertBefore(warn, fileList.firstChild);
            }
        });
    }
})();
document.addEventListener('DOMContentLoaded', function() {
    var el = document.getElementById('persian-oa-internal-letter-content');
    if (!el || typeof ClassicEditor === 'undefined') return;
    ClassicEditor.create(el, {
        language: 'fa',
        placeholder: 'متن نامه را اینجا بنویسید...',
        toolbar: [ 'heading', '|', 'bold', 'italic', 'link', 'bulletedList', 'numberedList', 'blockQuote', '|', 'undo', 'redo' ],
        heading: {
            options: [
                { model: 'paragraph', title: 'پاراگراف', class: 'ck-heading_paragraph' },
                { model: 'heading2', view: 'h2', title: 'عنوان ۲', class: 'ck-heading_heading2' },
                { model: 'heading3', view: 'h3', title: 'عنوان ۳', class: 'ck-heading_heading3' }
            ]
        }
    }).then(function(editor) {
        editor.model.document.on('change:data', function() {
            el.value = editor.getData();
        });
    }).catch(function(err) {
        console.error('CKEditor internal letter:', err);
    });
});
");
?>
