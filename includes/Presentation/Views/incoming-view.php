<?php
/**
 * Incoming Letter Read-Only View
 * Variables from IncomingLetterController::renderView().
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 * @package OfficeAutomation
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Common\Constants;
use PersianOfficeAutomation\Common\ProtectedFileHelper;
use PersianOfficeAutomation\Common\UserDirectory;
use PersianOfficeAutomation\Presentation\Controllers\LetterActionController;

if (!isset($letter) || !$letter) {
    wp_die('نامه مورد نظر یافت نشد.');
}

$categories = get_option('persian_oa_incoming_categories', Constants::LETTER_TYPES);
$catLabel = $categories[$letter->getCategory()] ?? $letter->getCategory();
$referral_actions = Constants::REFERRAL_ACTIONS;

$statusColors = [
    'pending' => 'warning',
    'approved' => 'success',
    'rejected' => 'danger',
    'draft' => 'primary',
    'archived' => 'secondary'
];
$statusLabels = [
    'pending' => 'در انتظار پاسخ',
    'approved' => 'تایید شده',
    'rejected' => 'رد شده',
    'draft' => 'پیش‌نویس',
    'archived' => 'بایگانی شده'
];
$statusClass = $statusColors[$letter->getStatus()] ?? 'primary';
$statusLabel = $statusLabels[$letter->getStatus()] ?? 'نامشخص';

$view_messages = [
    'referred'       => 'ارجاع با موفقیت ثبت شد.',
    'replied'        => 'پاسخ نامه ثبت شد.',
    'status_changed' => 'وضعیت نامه به‌روزرسانی شد.',
];

$letterDate = $letter->getLetterDate();
if (empty($letterDate) || $letterDate === '0000-00-00' || $letterDate === '0000-00-00 00:00:00') {
    $letterDate = $letter->getCreatedAt();
}

// Data for letterhead partial
$lh_letter      = $letter;
$lh_attachments = $attachments ?? [];
$lh_letter_date = JalaliDate::format( $letterDate, 'date' );
$lh_letter_type = 'incoming';
$lh_paper_id    = 'persian-oa-paper-content';
$lh_toggle_btn_id = 'persian-oa-letterhead-toggle';

$detail_rows = array_filter( [
    'دسته‌بندی'         => $catLabel,
    'تاریخ دریافت'      => $letter->getReceivedAt() ? JalaliDate::format( $letter->getReceivedAt(), 'date' ) : '',
    'مهلت پاسخ'         => $letter->getDeadline() ? JalaliDate::format( $letter->getDeadline(), 'date' ) : '',
    'گیرنده اصلی'       => $letter->getPrimaryRecipient() ? UserDirectory::displayName( (int) $letter->getPrimaryRecipient() ) : '',
    'واحد فرستنده'      => $letter->getSenderDepartment(),
    'کد بایگانی'        => $letter->getArchiveCode(),
    'محل نگهداری'       => trim( $letter->getPhysicalLocation() . ' ' . $letter->getShelfFolder() ),
    'برچسب‌ها'          => $letter->getTags(),
] );
?>

<div class="persian-oa-wrap">
    <?php if ( isset( $view_messages[ $view_message ?? '' ] ) ) : ?>
        <div class="persian-oa-alert persian-oa-alert-success" style="margin-bottom:16px;"><?php echo esc_html( $view_messages[ $view_message ] ); ?></div>
    <?php endif; ?>

    <!-- Header Actions -->
    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '📄' ) ); ?></span>
                    مشاهده نامه وارده
                    <span class="persian-oa-badge persian-oa-badge-<?php echo esc_attr( $statusClass ); ?>" style="font-size: 14px; margin-right: 12px; vertical-align: middle;">
                        <?php echo esc_html( $statusLabel ); ?>
                    </span>
                </h1>
                <p class="persian-oa-subtitle">
                    شماره: <?php echo esc_html( JalaliDate::convertNumbers( $letter->getNumber() ) ); ?> •
                    تاریخ: <?php echo esc_html( JalaliDate::format( $letterDate, 'date' ) ); ?>
                </p>
            </div>
            <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                <button class="persian-oa-btn persian-oa-btn-outline" id="persian-oa-letterhead-toggle" onclick="toggleLetterheadMode('persian-oa-paper-content','persian-oa-letterhead-toggle')">
                    📝 سربرگ
                </button>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-incoming-letters' ) ); ?>" class="persian-oa-btn persian-oa-btn-outline">
                    ← بازگشت
                </a>
                <a class="persian-oa-btn persian-oa-btn-outline" target="_blank" rel="noopener" href="<?php echo esc_url( \PersianOfficeAutomation\Presentation\Controllers\LetterActionController::exportUrl( (int) $letter->getId() ) ); ?>">خروجی رسمی</a>
                <button class="persian-oa-btn persian-oa-btn-outline" onclick="window.print()">
                    🖨️ چاپ
                </button>
                <?php if ( $can_edit ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-incoming-letters&action=edit&id=' . (int) $letter->getId() ) ); ?>" class="persian-oa-btn persian-oa-btn-outline">✏️ ویرایش</a>
                <?php endif; ?>
                <?php if ( $can_refer ) : ?>
                    <button class="persian-oa-btn persian-oa-btn-primary" onclick="persianOaOpenReferral()">↪️ ارجاع نامه</button>
                <?php endif; ?>
                <?php if ( $can_delete ) : ?>
                    <a href="<?php echo esc_url( LetterActionController::deleteUrl( (int) $letter->getId() ) ); ?>" class="persian-oa-btn persian-oa-btn-outline" style="color:#dc2626;border-color:#dc2626;" onclick="return confirm('آیا از حذف این نامه اطمینان دارید؟');">🗑️ حذف</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="persian-oa-view-container">
        <!-- Letter Content (Paper Style) -->
        <div class="persian-oa-paper" id="persian-oa-paper-content">
            <?php require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/partials/letterhead-header.php'; ?>

            <div class="persian-oa-paper-header">
                <div class="persian-oa-paper-meta-row">
                    <div class="persian-oa-paper-meta-item">
                        <span class="persian-oa-meta-label">شماره نامه:</span>
                        <span class="persian-oa-meta-value"><?php echo esc_html(JalaliDate::convertNumbers($letter->getNumber())); ?></span>
                    </div>
                    <div class="persian-oa-paper-meta-item">
                        <span class="persian-oa-meta-label">تاریخ:</span>
                        <span class="persian-oa-meta-value"><?php echo esc_html( JalaliDate::format( $letterDate, 'date' ) ); ?></span>
                    </div>
                    <div class="persian-oa-paper-meta-item">
                        <span class="persian-oa-meta-label">پیوست:</span>
                        <span class="persian-oa-meta-value"><?php echo esc_html( ! empty( $attachments ) ? 'دارد' : 'ندارد' ); ?></span>
                    </div>
                </div>
                
                <div class="persian-oa-paper-meta-row" style="margin-top: 8px;">
                     <div class="persian-oa-paper-meta-item">
                        <span class="persian-oa-meta-label">فرستنده:</span>
                        <span class="persian-oa-meta-value"><?php echo esc_html($letter->getSender()); ?></span>
                    </div>
                    <?php if ($letter->getReferenceNumber()): ?>
                    <div class="persian-oa-paper-meta-item">
                        <span class="persian-oa-meta-label">عطف به:</span>
                        <span class="persian-oa-meta-value"><?php echo esc_html(JalaliDate::convertNumbers($letter->getReferenceNumber())); ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="persian-oa-paper-subject">
                    <span class="persian-oa-meta-label">موضوع:</span>
                    <strong><?php echo esc_html($letter->getSubject()); ?></strong>
                </div>
            </div>

            <div class="persian-oa-paper-body">
                <?php echo wp_kses_post(wpautop($letter->getContent() ?: $letter->getDescription())); ?>
            </div>

            <div class="persian-oa-paper-footer">
                <div class="persian-oa-info-row">
                    <strong>اولویت:</strong>
                    <?php echo esc_html( UIHelper::priorityLabel( $letter->getPriority() ) ); ?>
                </div>
                <div class="persian-oa-info-row">
                    <strong>محرمانگی:</strong>
                    <?php
                        $confidentiality = array( 'normal' => 'عادی', 'confidential' => 'محرمانه', 'highly_confidential' => 'سری' );
                        echo esc_html( $confidentiality[ $letter->getConfidentiality() ] ?? 'عادی' );
                    ?>
                </div>
            </div>

            <?php if (!empty($attachments)): ?>
            <div class="persian-oa-attachments-section">
                <h3>📎 پیوست‌ها</h3>
                <div class="persian-oa-attachment-list">
                    <?php foreach ($attachments as $attachment): ?>
                        <a href="<?php echo esc_url( ProtectedFileHelper::download_url( ProtectedFileHelper::KIND_LETTER, (int) $attachment->id ) ); ?>" target="_blank" class="persian-oa-attachment-item">
                            <span class="persian-oa-attachment-icon">📄</span>
                            <span class="persian-oa-attachment-name"><?php echo esc_html($attachment->file_name); ?></span>
                            <span class="persian-oa-attachment-size">(<?php echo esc_html( size_format( $attachment->file_size ) ); ?>)</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Sidebar -->
        <div class="persian-oa-sidebar">
            <?php if ( ! empty( $detail_rows ) || $letter->getInstruction() ) : ?>
            <div class="persian-oa-card">
                <div class="persian-oa-card-header"><h3>📋 مشخصات نامه</h3></div>
                <div class="persian-oa-card-body">
                    <?php foreach ( $detail_rows as $label => $value ) : ?>
                        <div style="display:flex;justify-content:space-between;gap:12px;padding:6px 0;border-bottom:1px solid #f1f5f9;font-size:13px;">
                            <span style="color:#64748b;"><?php echo esc_html( $label ); ?></span>
                            <strong><?php echo esc_html( (string) $value ); ?></strong>
                        </div>
                    <?php endforeach; ?>
                    <?php if ( $letter->getInstruction() ) : ?>
                        <div style="margin-top:12px;padding:10px;background:#fffbeb;border-right:3px solid #f59e0b;border-radius:6px;font-size:13px;">
                            <strong>دستورالعمل:</strong>
                            <div><?php echo nl2br( esc_html( (string) $letter->getInstruction() ) ); ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Reply -->
            <div class="persian-oa-card persian-oa-mt-4">
                <div class="persian-oa-card-header"><h3>✉️ پاسخ نامه</h3></div>
                <div class="persian-oa-card-body">
                    <?php if ( $letter->getRepliedAt() ) : ?>
                        <p style="margin:0 0 6px;color:#166534;"><strong>✅ پاسخ ثبت شده</strong> — <?php echo esc_html( JalaliDate::format( $letter->getRepliedAt(), 'datetime' ) ); ?></p>
                        <?php if ( $letter->getReplyNumber() ) : ?>
                            <p style="margin:0 0 6px;">شماره نامه پاسخ: <?php echo esc_html( JalaliDate::convertNumbers( (string) $letter->getReplyNumber() ) ); ?></p>
                        <?php endif; ?>
                        <?php if ( $letter->getReplyContent() ) : ?>
                            <div style="font-size:13px;"><?php echo wp_kses_post( wpautop( (string) $letter->getReplyContent() ) ); ?></div>
                        <?php endif; ?>
                    <?php elseif ( $can_reply ) : ?>
                        <?php if ( current_user_can( 'persian_oa_create_letter' ) || current_user_can( 'manage_options' ) ) : ?>
                            <a class="persian-oa-btn persian-oa-btn-primary" style="width:100%;justify-content:center;margin-bottom:12px;"
                               href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-outgoing&action=new&reply_to=' . (int) $letter->getId() ) ); ?>">📤 پاسخ با نامه صادره</a>
                        <?php endif; ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                            <input type="hidden" name="action" value="persian_oa_record_letter_reply">
                            <input type="hidden" name="letter_id" value="<?php echo esc_attr( (string) $letter->getId() ); ?>">
                            <?php wp_nonce_field( 'persian_oa_record_reply' ); ?>
                            <textarea name="reply_text" class="persian-oa-textarea" rows="3" required placeholder="شرح پاسخ یا اقدام انجام‌شده (بدون نامه صادره)..."></textarea>
                            <button type="submit" class="persian-oa-btn persian-oa-btn-outline" style="margin-top:8px;">ثبت پاسخ / اقدام</button>
                        </form>
                    <?php else : ?>
                        <p style="color:#64748b;margin:0;">هنوز پاسخی ثبت نشده است.</p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ( $can_edit ) : ?>
            <div class="persian-oa-card persian-oa-mt-4">
                <div class="persian-oa-card-header"><h3>🔁 تغییر وضعیت</h3></div>
                <div class="persian-oa-card-body">
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:8px;">
                        <input type="hidden" name="action" value="persian_oa_letter_status">
                        <input type="hidden" name="letter_id" value="<?php echo esc_attr( (string) $letter->getId() ); ?>">
                        <?php wp_nonce_field( 'persian_oa_letter_status' ); ?>
                        <select name="status" class="persian-oa-select">
                            <?php foreach ( [ 'pending', 'approved', 'rejected', 'archived' ] as $status_key ) : ?>
                                <option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( $letter->getStatus(), $status_key ); ?>><?php echo esc_html( $statusLabels[ $status_key ] ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="persian-oa-btn persian-oa-btn-outline">ثبت</button>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <!-- Workflow Timeline -->
            <div class="persian-oa-card persian-oa-mt-4">
                <div class="persian-oa-card-header">
                    <h3>🔄 گردش کار</h3>
                </div>
                <div class="persian-oa-workflow-timeline">
                    <div class="persian-oa-timeline-item">
                        <div class="persian-oa-timeline-marker start"></div>
                        <div class="persian-oa-timeline-content">
                            <div class="persian-oa-timeline-header">
                                <strong>ثبت در سیستم</strong>
                                <span class="persian-oa-timeline-date"><?php echo esc_html( JalaliDate::format( $letter->getCreatedAt(), 'datetime' ) ); ?></span>
                            </div>
                            <div class="persian-oa-timeline-user">
                                توسط: <?php echo esc_html( UserDirectory::displayName( (int) $letter->getCreatedBy() ) ); ?>
                            </div>
                        </div>
                    </div>

                    <?php foreach ( $referrals ?? [] as $referral ) : ?>
                    <div class="persian-oa-timeline-item">
                        <div class="persian-oa-timeline-marker"></div>
                        <div class="persian-oa-timeline-content">
                            <div class="persian-oa-timeline-header">
                                <strong>ارجاع به <?php echo esc_html( (string) $referral->to_name ); ?></strong>
                                <span class="persian-oa-timeline-date"><?php echo esc_html( JalaliDate::format( $referral->referred_at, 'datetime' ) ); ?></span>
                            </div>
                            <div class="persian-oa-timeline-user">
                                از طرف: <?php echo esc_html( (string) $referral->from_name ); ?>
                                • <?php echo esc_html( $referral_actions[ $referral->referral_type ] ?? 'ارجاع' ); ?>
                                <?php if ( ! empty( $referral->deadline ) ) : ?>
                                    • مهلت: <?php echo esc_html( JalaliDate::format( $referral->deadline, 'date' ) ); ?>
                                <?php endif; ?>
                            </div>
                            <?php if ($referral->comments): ?>
                                <div class="persian-oa-timeline-message">"<?php echo esc_html($referral->comments); ?>"</div>
                            <?php endif; ?>
                            <?php if ( ! empty( $referral->responded_at ) ) : ?>
                                <div class="persian-oa-timeline-message">پاسخ: <?php echo esc_html( $referral->response_text ); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (!empty($cc_recipients)): ?>
            <div class="persian-oa-card persian-oa-mt-4">
                <div class="persian-oa-card-header">
                    <h3>👥 رونوشت‌ها</h3>
                </div>
                <div class="persian-oa-card-body">
                    <ul class="persian-oa-list">
                        <?php foreach ($cc_recipients as $uid): ?>
                            <li><?php echo esc_html( UserDirectory::displayName( (int) $uid ) ); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
            <?php endif; ?>

            <?php
            $view_page = $view_page ?? 'persian-oa-incoming-letters';
            require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/partials/letter-comments.php';
            $referral_show_history = false;
            require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/partials/referral-panel.php';
            ?>
        </div>
    </div>
</div>

<?php
wp_add_inline_style('persian-oa-admin', '
.persian-oa-view-container { display: grid; grid-template-columns: 2fr 1fr; gap: 24px; margin-top: 24px; }
@media (max-width: 1000px) { .persian-oa-view-container { grid-template-columns: 1fr; } }
.persian-oa-paper { background: #fff; padding: 60px; border-radius: 2px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); min-height: 800px; position: relative; }
.persian-oa-paper-header { border-bottom: 2px solid #000; padding-bottom: 20px; margin-bottom: 40px; }
.persian-oa-paper-meta-row { display: flex; justify-content: space-between; font-size: 14px; }
.persian-oa-paper-meta-item { display: flex; gap: 8px; }
.persian-oa-meta-label { font-weight: bold; }
.persian-oa-paper-subject { margin-top: 20px; font-size: 16px; }
.persian-oa-paper-body { font-size: 16px; line-height: 2; text-align: justify; margin-bottom: 60px; white-space: pre-wrap; }
.persian-oa-paper-footer { border-top: 1px solid #eee; padding-top: 20px; margin-top: auto; display: flex; gap: 24px; font-size: 13px; color: #666; }
.persian-oa-attachments-section { margin-top: 40px; padding-top: 20px; border-top: 1px dashed #ccc; }
.persian-oa-attachment-item { display: inline-flex; align-items: center; gap: 8px; padding: 8px 12px; background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 6px; margin-right: 8px; margin-bottom: 8px; text-decoration: none; color: #333; transition: all 0.2s; }
.persian-oa-attachment-item:hover { background: #e9ecef; transform: translateY(-2px); }
.persian-oa-workflow-timeline { position: relative; padding: 20px 0; }
.persian-oa-workflow-timeline::before { content: ""; position: absolute; right: 20px; top: 0; bottom: 0; width: 2px; background: #e9ecef; }
.persian-oa-timeline-item { position: relative; padding-right: 40px; margin-bottom: 24px; }
.persian-oa-timeline-marker { position: absolute; right: 14px; top: 6px; width: 14px; height: 14px; background: #fff; border: 3px solid var(--persian-oa-primary); border-radius: 50%; z-index: 2; }
.persian-oa-timeline-marker.start { border-color: var(--persian-oa-success); }
.persian-oa-timeline-content { background: #f8f9fa; padding: 12px; border-radius: 8px; border: 1px solid #e9ecef; }
.persian-oa-timeline-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px; font-size: 13px; }
.persian-oa-timeline-date { font-size: 11px; color: #999; }
.persian-oa-timeline-user { font-size: 12px; color: #666; }
.persian-oa-timeline-message { margin-top: 8px; font-size: 13px; font-style: italic; color: #555; background: #fff; padding: 8px; border-radius: 4px; border-right: 3px solid var(--persian-oa-primary); }
@media print {
    .persian-oa-header, .persian-oa-sidebar, #adminmenuback, #adminmenuwrap, #wpadminbar, #wpfooter { display: none !important; }
    #wpcontent, #wpbody-content { margin-left: 0 !important; padding: 0 !important; }
    .persian-oa-wrap { padding: 0 !important; margin: 0 !important; background: white !important; }
    .persian-oa-view-container { display: block !important; }
    .persian-oa-paper { box-shadow: none !important; padding: 0 !important; border: none !important; }
}
.persian-oa-letterhead-mode { padding-top: 40px !important; }
.persian-oa-letterhead-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 40px; padding-bottom: 20px; border-bottom: 2px solid #000; }
.persian-oa-lh-right { display: flex; flex-direction: column; align-items: center; width: 200px; }
.persian-oa-lh-logo { max-width: 80px; max-height: 80px; margin-bottom: 10px; }
.persian-oa-lh-org-name { font-weight: bold; font-size: 16px; text-align: center; }
.persian-oa-lh-center { flex: 1; display: flex; justify-content: center; padding-top: 20px; }
.persian-oa-lh-basmala { font-family: "Nastaliq", "IranNastaliq", serif; font-size: 24px; }
.persian-oa-lh-left { width: 200px; font-size: 14px; }
.persian-oa-lh-meta-row { display: flex; justify-content: space-between; margin-bottom: 8px; }
.persian-oa-letterhead-footer { border-top: 2px solid #000; margin-top: 60px; padding-top: 10px; text-align: center; font-size: 12px; color: #333; }
.persian-oa-letterhead-mode .persian-oa-paper-header { border-bottom: none; margin-bottom: 20px; padding-bottom: 0; }
.persian-oa-letterhead-mode .persian-oa-paper-meta-row:first-child { display: none; }
.persian-oa-letterhead-mode .persian-oa-paper-footer { display: none; }
');
?>
