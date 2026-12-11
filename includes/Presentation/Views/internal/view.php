<?php
/**
 * Internal Letters - View Single
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 * phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view; letter from controller.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Common\ProtectedFileHelper;
use PersianOfficeAutomation\Presentation\Controllers\LetterActionController;

$internal_messages = [
    'referred' => 'ارجاع با موفقیت ثبت شد.',
];

if ( ! $letter ) {
    echo '<div class="persian-oa-wrap"><div class="persian-oa-alert persian-oa-alert-error">' . esc_html( 'نامه یافت نشد.' ) . '</div></div>';
    return;
}

$sender = get_userdata($letter->getCreatedBy());
$primary = get_userdata($letter->getPrimaryRecipient());
$recipient_names = [];
if ($primary) {
    $recipient_names[] = $primary->display_name;
}
global $wpdb;
$table_cc = $wpdb->prefix . 'persian_oa_cc_recipients';
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table from prefix.
$cc_ids = $wpdb->get_col($wpdb->prepare(
    "SELECT user_id FROM $table_cc WHERE correspondence_id = %d",
    $letter->getId()
));
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
$cc_ids = $cc_ids ?: [];
$cc_names = [];
foreach ($cc_ids as $uid) {
    $u = get_userdata((int) $uid);
    if ($u) {
        $recipient_names[] = $u->display_name;
        $cc_names[] = $u->display_name;
    }
}
$recipient_label = count($recipient_names) > 1 ? 'گیرندگان' : 'گیرنده';
$recipient_display = $recipient_names ? implode('، ', array_map('esc_html', $recipient_names)) : 'نامشخص';
$confidentiality_labels = ['normal' => 'عادی', 'confidential' => 'محرمانه', 'highly_confidential' => 'خیلی محرمانه'];
$confidentiality_text = $confidentiality_labels[$letter->getConfidentiality()] ?? 'عادی';
if (!isset($attachments)) {
    $attachments = [];
}

$status_labels = ['draft' => 'پیش‌نویس', 'sent' => 'ارسال شده', 'pending' => 'در انتظار'];
$status_class = $letter->getStatus() === 'draft' ? 'warning' : 'success';
$status_label = $status_labels[$letter->getStatus()] ?? 'نامشخص';

// Data for letterhead partial
$lh_letter        = $letter;
$lh_attachments   = $attachments ?? [];
$lh_letter_date   = JalaliDate::format( $letter->getCreatedAt(), 'date' );
$lh_letter_type   = 'internal';
$lh_paper_id      = 'persian-oa-internal-paper';
$lh_toggle_btn_id = 'persian-oa-internal-lh-toggle';
?>

<div class="persian-oa-wrap persian-oa-internal-view">
    <?php if ( isset( $internal_messages[ $view_message ?? '' ] ) ) : ?>
        <div class="persian-oa-alert persian-oa-alert-success" style="margin-bottom:16px;"><?php echo esc_html( $internal_messages[ $view_message ] ); ?></div>
    <?php endif; ?>
    <?php if ( $letter->getStatus() === 'draft' ) : ?>
        <div class="persian-oa-alert persian-oa-alert-info" style="margin-bottom:16px;">این نامه پیش‌نویس است و هنوز برای گیرندگان ارسال نشده است.</div>
    <?php endif; ?>
    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '✉️' ) ); ?></span>
                    <a href="?page=persian-oa-internal" class="persian-oa-title-link">مکاتبات داخلی</a>
                    <span class="persian-oa-breadcrumb-sep">/</span>
                    <span>مشاهده نامه</span>
                    <?php if ($letter->getStatus() === 'draft'): ?>
                        <span class="persian-oa-badge persian-oa-badge-<?php echo esc_attr( $status_class ); ?> persian-oa-badge-sm">
                            <?php echo esc_html( $status_label ); ?>
                        </span>
                    <?php endif; ?>
                </h1>
                <p class="persian-oa-subtitle">
                    <?php echo esc_html( $letter->getSubject() ); ?>
                </p>
            </div>
            <div class="persian-oa-header-actions">
                <?php if ( ! empty( $can_edit_draft ) ) : ?>
                    <a class="persian-oa-btn persian-oa-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-internal&action=edit&id=' . $letter->getId() ) ); ?>">✏️ ویرایش و ارسال پیش‌نویس</a>
                <?php endif; ?>
                <?php if ( ! empty( $can_refer ) ) : ?>
                    <button class="persian-oa-btn persian-oa-btn-outline" onclick="persianOaOpenReferral()">↪️ ارجاع</button>
                <?php endif; ?>
                <?php if ( ! empty( $can_delete ) ) : ?>
                    <a class="persian-oa-btn persian-oa-btn-outline" style="color:#dc2626;border-color:#dc2626;" href="<?php echo esc_url( LetterActionController::deleteUrl( (int) $letter->getId() ) ); ?>" onclick="return confirm('آیا از حذف این نامه اطمینان دارید؟');">🗑️ حذف</a>
                <?php endif; ?>
                <button class="persian-oa-btn persian-oa-btn-outline" id="persian-oa-internal-lh-toggle"
                        onclick="toggleLetterheadMode('persian-oa-internal-paper','persian-oa-internal-lh-toggle')">
                    📝 سربرگ
                </button>
                <a class="persian-oa-btn persian-oa-btn-outline" data-persian-oa-export-link="1" target="_blank" rel="noopener" href="<?php echo esc_url( \PersianOfficeAutomation\Presentation\Controllers\LetterActionController::exportUrl( (int) $letter->getId() ) ); ?>">📄 خروجی رسمی / PDF</a>
                <button class="persian-oa-btn persian-oa-btn-outline" onclick="window.print()">🖨️ چاپ</button>
                <a href="javascript:history.back()" class="persian-oa-btn persian-oa-btn-outline">← بازگشت</a>
            </div>
        </div>
    </div>

    <div class="persian-oa-view-container">
        <!-- Letter Content (Paper Style) -->
        <div class="persian-oa-paper" id="persian-oa-internal-paper">
            <?php require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/partials/letterhead-header.php'; ?>
            <div class="persian-oa-paper-header">
                <div class="persian-oa-paper-meta-row">
                    <div class="persian-oa-paper-meta-item">
                        <span class="persian-oa-meta-label">شماره:</span>
                        <span class="persian-oa-meta-value"><?php echo esc_html( JalaliDate::convertNumbers( $letter->getNumber() ) ); ?></span>
                    </div>
                    <div class="persian-oa-paper-meta-item">
                        <span class="persian-oa-meta-label">تاریخ:</span>
                        <span class="persian-oa-meta-value"><?php echo esc_html( JalaliDate::format( $letter->getCreatedAt() ) ); ?></span>
                    </div>
                    <div class="persian-oa-paper-meta-item">
                        <span class="persian-oa-meta-label">محرمانگی:</span>
                        <span class="persian-oa-meta-value"><?php echo esc_html( $confidentiality_text ); ?></span>
                    </div>
                </div>
                <div class="persian-oa-paper-subject">
                    <span class="persian-oa-meta-label">موضوع:</span>
                    <strong><?php echo esc_html( $letter->getSubject() ); ?></strong>
                </div>
            </div>

            <div class="persian-oa-paper-body">
                <?php echo wp_kses_post( $letter->getContent() ); ?>
            </div>

            <?php if (!empty($attachments)): ?>
                <div class="persian-oa-attachments-section">
                    <h3 class="persian-oa-attachments-title">📎 پیوست‌ها</h3>
                    <div class="persian-oa-attachment-list">
                        <?php
                        foreach ($attachments as $att):
                            $att_url = ProtectedFileHelper::download_url( ProtectedFileHelper::KIND_LETTER, (int) ( $att->id ?? 0 ) );
                        ?>
                            <a href="<?php echo esc_url($att_url); ?>" target="_blank" rel="noopener" class="persian-oa-attachment-item">
                                <span class="persian-oa-attachment-icon">📄</span>
                                <span class="persian-oa-attachment-name"><?php echo esc_html( isset($att->file_name) ? $att->file_name : '' ); ?></span>
                                <?php if (!empty($att->file_size)): ?>
                                    <span class="persian-oa-attachment-size"><?php echo esc_html( size_format((int) $att->file_size) ); ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/partials/letterhead-footer.php'; ?>

            <?php
            $current_user_id = get_current_user_id();
            $is_cc = $letter->getId() && in_array($current_user_id, array_map('intval', $cc_ids), true);
            $can_reply = $letter->getStatus() !== 'draft' && ( (int) $letter->getPrimaryRecipient() === (int) $current_user_id || $is_cc );
            $reply_url = $can_reply
                ? wp_nonce_url( admin_url( 'admin.php?page=persian-oa-internal&action=reply&id=' . $letter->getId() ), 'persian_oa_internal_reply' )
                : '';
            $reply_letter = $reply_letter ?? null;
            ?>
            <?php if ( $letter->getRepliedAt() ) : ?>
                <div class="persian-oa-reply-recorded">
                    <div class="persian-oa-reply-recorded-title">✅ پاسخ ثبت شده است</div>
                    <div class="persian-oa-reply-recorded-meta">
                        <span>تاریخ پاسخ: <?php echo esc_html( JalaliDate::format( $letter->getRepliedAt(), 'datetime' ) ); ?></span>
                        <?php if ( $letter->getReplyNumber() ) : ?>
                            <span>شماره پاسخ: <?php echo esc_html( JalaliDate::convertNumbers( $letter->getReplyNumber() ) ); ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ( $reply_letter ) : ?>
                        <a class="persian-oa-btn persian-oa-btn-outline" href="<?php echo esc_url( UIHelper::letterViewUrl( 'internal', (int) $reply_letter->getId() ) ); ?>">
                            مشاهده نامه پاسخ
                        </a>
                    <?php endif; ?>
                    <?php if ( $letter->getReplyContent() ) : ?>
                        <div class="persian-oa-reply-recorded-body">
                            <?php echo wp_kses_post( $letter->getReplyContent() ); ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ( $can_reply ) : ?>
                <div class="persian-oa-paper-actions">
                    <a class="persian-oa-btn persian-oa-btn-primary" href="<?php echo esc_url( $reply_url ); ?>">↩️ پاسخ به نامه</a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Sidebar -->
        <div class="persian-oa-sidebar">
            <div class="persian-oa-card persian-oa-participants-card">
                <div class="persian-oa-card-header">
                    <h3>👤 شرکت‌کنندگان</h3>
                </div>
                <div class="persian-oa-card-body">
                    <div class="persian-oa-participant-row">
                        <span class="persian-oa-participant-label">فرستنده</span>
                        <span class="persian-oa-participant-value"><?php echo $sender ? esc_html( $sender->display_name ) : esc_html( 'نامشخص' ); ?></span>
                    </div>
                    <div class="persian-oa-participant-row">
                        <span class="persian-oa-participant-label"><?php echo esc_html( $recipient_label ); ?></span>
                        <span class="persian-oa-participant-value"><?php echo esc_html( $recipient_display ); ?></span>
                    </div>
                    <?php if (!empty($cc_names)): ?>
                        <div class="persian-oa-participant-row">
                            <span class="persian-oa-participant-label">رونوشت (CC)</span>
                            <span class="persian-oa-participant-value"><?php echo esc_html( implode('، ', $cc_names) ); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="persian-oa-card persian-oa-meta-card">
                <div class="persian-oa-card-header">
                    <h3>📋 اطلاعات نامه</h3>
                </div>
                <div class="persian-oa-card-body">
                    <div class="persian-oa-meta-list">
                        <div class="persian-oa-meta-list-item">
                            <span>شماره نامه</span>
                            <strong><?php echo esc_html( JalaliDate::convertNumbers( $letter->getNumber() ) ); ?></strong>
                        </div>
                        <div class="persian-oa-meta-list-item">
                            <span>تاریخ ارسال</span>
                            <strong><?php echo esc_html( JalaliDate::format( $letter->getCreatedAt(), 'datetime' ) ); ?></strong>
                        </div>
                        <div class="persian-oa-meta-list-item">
                            <span>سطح محرمانگی</span>
                            <strong><?php echo esc_html( $confidentiality_text ); ?></strong>
                        </div>
                        <div class="persian-oa-meta-list-item">
                            <span>وضعیت</span>
                            <span class="persian-oa-badge persian-oa-badge-<?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $status_label ); ?></span>
                        </div>
                        <?php if ( $letter->getRepliedAt() ) : ?>
                        <div class="persian-oa-meta-list-item">
                            <span>پاسخ</span>
                            <span class="persian-oa-badge persian-oa-badge-success">ثبت شده</span>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($attachments)): ?>
                        <div class="persian-oa-meta-list-item">
                            <span>تعداد پیوست</span>
                            <strong><?php echo esc_html( (string) count( $attachments ) ); ?> فایل</strong>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php
            $view_page = $view_page ?? 'persian-oa-internal';
            require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/partials/letter-comments.php';
            require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/partials/referral-panel.php';
            ?>
        </div>
    </div>
</div>
