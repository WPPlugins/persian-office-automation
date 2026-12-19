<?php
/**
 * Outgoing Letter Read-Only View
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 * @package OfficeAutomation
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;
use PersianOfficeAutomation\Common\ProtectedFileHelper;
use PersianOfficeAutomation\Application\DTO\OutgoingLetterDTO;
use PersianOfficeAutomation\Application\Services\NotificationService;
use PersianOfficeAutomation\Application\Services\SecretariatService;
use PersianOfficeAutomation\Common\UserDirectory;
use PersianOfficeAutomation\Presentation\Controllers\LetterActionController;

if (!isset($letter) || !$letter) {
    wp_die('نامه مورد نظر یافت نشد.');
}

$statusColors = [
    'draft' => 'primary',
    'pending' => 'warning',
    'approved' => 'success',
    'rejected' => 'danger',
    'archived' => 'secondary',
    'cancelled' => 'danger'
];
$statusLabels = [
    'draft' => 'پیش‌نویس',
    'pending' => 'در انتظار تایید',
    'approved' => 'ارسال شده',
    'rejected' => 'رد شده',
    'archived' => 'بایگانی شده',
    'cancelled' => 'باطل شده'
];
$view_messages = [
    'approved'       => 'نامه تأیید و ارسال شد.',
    'rejected'       => 'نامه رد شد و به ثبت‌کننده اطلاع داده شد.',
    'referred'       => 'ارجاع با موفقیت ثبت شد.',
    'status_changed' => 'نامه بایگانی شد.',
];
$delivery_label = OutgoingLetterDTO::DELIVERY_METHODS[ (string) $letter->getDeliveryMethod() ] ?? '';
$confidentiality_labels = [ 'normal' => 'عادی', 'confidential' => 'محرمانه', 'highly_confidential' => 'خیلی محرمانه' ];
$signer_signature = NotificationService::userSignature( (int) $letter->getPrimaryRecipient() );
$cc_names = array_map( static function ( $uid ) {
    return UserDirectory::displayName( (int) $uid );
}, $cc_recipients ?? [] );
$statusClass = $statusColors[$letter->getStatus()] ?? 'primary';
$statusLabel = $statusLabels[$letter->getStatus()] ?? 'نامشخص';

$letterDate = $letter->getLetterDate();
if (empty($letterDate) || $letterDate === '0000-00-00' || $letterDate === '0000-00-00 00:00:00') {
    $letterDate = $letter->getCreatedAt();
}

$signer_name = '';
if ($letter->getPrimaryRecipient()) {
    $signer = get_userdata($letter->getPrimaryRecipient());
    $signer_name = $signer ? $signer->display_name : 'نامشخص';
}

$priorityLabel = UIHelper::priorityLabel( $letter->getPriority() );

// Data for letterhead partial
$lh_letter        = $letter;
$lh_attachments   = $attachments ?? [];
$lh_letter_date   = JalaliDate::format( $letterDate, 'date' );
$lh_letter_type   = 'outgoing';
$lh_paper_id      = 'persian-oa-outgoing-paper';
$lh_toggle_btn_id = 'persian-oa-outgoing-lh-toggle';
?>

<div class="persian-oa-wrap">
    <?php if ( isset( $view_messages[ $view_message ?? '' ] ) ) : ?>
        <div class="persian-oa-alert persian-oa-alert-success" style="margin-bottom:16px;"><?php echo esc_html( $view_messages[ $view_message ] ); ?></div>
    <?php endif; ?>
    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post(UIHelper::getTitleIcon('📤')); ?></span>
                    مشاهده نامه صادره
                    <span class="persian-oa-badge persian-oa-badge-<?php echo esc_attr($statusClass); ?>" style="font-size: 14px; margin-right: 12px; vertical-align: middle;">
                        <?php echo esc_html($statusLabel); ?>
                    </span>
                </h1>
                <p class="persian-oa-subtitle">
                    شماره: <?php echo esc_html(JalaliDate::convertNumbers($letter->getNumber())); ?> •
                    تاریخ: <?php echo esc_html(JalaliDate::format($letterDate, 'date')); ?> •
                    گیرنده: <?php echo esc_html($letter->getRecipient() ?: '—'); ?>
                </p>
            </div>
            <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                <?php if ( $can_edit ) { ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-outgoing&action=edit&id=' . $letter->getId())); ?>" class="persian-oa-btn persian-oa-btn-primary">
                    ✏️ ویرایش
                </a>
                <?php } ?>
                <?php if ( $can_refer ) { ?>
                <button class="persian-oa-btn persian-oa-btn-outline" onclick="persianOaOpenReferral()">↪️ ارجاع</button>
                <?php } ?>
                <?php if ( $can_archive ) { ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
                    <input type="hidden" name="action" value="persian_oa_letter_status">
                    <input type="hidden" name="letter_id" value="<?php echo esc_attr( (string) $letter->getId() ); ?>">
                    <input type="hidden" name="status" value="archived">
                    <?php wp_nonce_field( 'persian_oa_letter_status' ); ?>
                    <button type="submit" class="persian-oa-btn persian-oa-btn-outline">🗄️ بایگانی</button>
                </form>
                <?php } ?>
                <?php if ( $can_delete ) { ?>
                <a href="<?php echo esc_url( LetterActionController::deleteUrl( (int) $letter->getId() ) ); ?>" class="persian-oa-btn persian-oa-btn-outline" style="color:#dc2626;border-color:#dc2626;" onclick="return confirm('<?php echo esc_js( $letter->getStatus() === 'draft' ? 'آیا از حذف این پیش‌نویس اطمینان دارید؟' : 'این نامه باطل می‌شود و شماره آن در سوابق باقی می‌ماند. ادامه می‌دهید؟' ); ?>');"><?php echo esc_html( $letter->getStatus() === 'draft' ? '🗑️ حذف' : '🚫 ابطال' ); ?></a>
                <?php } ?>
                <button class="persian-oa-btn persian-oa-btn-outline" id="persian-oa-outgoing-lh-toggle"
                        onclick="toggleLetterheadMode('persian-oa-outgoing-paper','persian-oa-outgoing-lh-toggle')">
                    📝 سربرگ
                </button>
                <a href="<?php echo esc_url(admin_url('admin.php?page=persian-oa-outgoing')); ?>" class="persian-oa-btn persian-oa-btn-outline">
                    ← بازگشت
                </a>
                <a class="persian-oa-btn persian-oa-btn-outline" data-persian-oa-export-link="1" target="_blank" rel="noopener" href="<?php echo esc_url( LetterActionController::exportUrl( (int) $letter->getId() ) ); ?>">📄 خروجی رسمی / PDF</a>
                <button class="persian-oa-btn persian-oa-btn-outline" onclick="window.print()">
                    🖨️ چاپ
                </button>
            </div>
        </div>
    </div>

    <div class="persian-oa-view-container persian-oa-outgoing-view-container">
        <div class="persian-oa-paper" id="persian-oa-outgoing-paper" style="position: relative;">
            <?php require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/partials/letterhead-header.php'; ?>
            <div class="persian-oa-outgoing-paper-inner">
                <div class="persian-oa-outgoing-meta-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 24px; padding-bottom: 24px; border-bottom: 2px solid var(--persian-oa-gray-200);">
                    <div class="persian-oa-lh-dup-meta">
                        <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 4px;">شماره نامه</div>
                        <strong style="font-size: 18px; color: var(--persian-oa-primary);"><?php echo esc_html(JalaliDate::convertNumbers($letter->getNumber())); ?></strong>
                    </div>
                    <div class="persian-oa-lh-dup-meta">
                        <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 4px;">تاریخ</div>
                        <strong><?php echo esc_html(JalaliDate::format($letterDate, 'date')); ?></strong>
                    </div>
                    <div>
                        <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 4px;">دبیرخانه</div>
                        <strong><?php echo esc_html( SecretariatService::getName( (int) $letter->getSecretariatId() ) ); ?></strong>
                    </div>
                    <div>
                        <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 4px;">گیرنده</div>
                        <strong><?php echo esc_html($letter->getRecipient() ?: '—'); ?></strong>
                    </div>
                    <div>
                        <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 4px;">امضا کننده</div>
                        <strong><?php echo esc_html($signer_name); ?></strong>
                    </div>
                    <div>
                        <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 4px;">اولویت</div>
                        <strong><?php echo esc_html($priorityLabel); ?></strong>
                    </div>
                    <div>
                        <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 4px;">محرمانگی</div>
                        <strong><?php echo esc_html( $confidentiality_labels[ $letter->getConfidentiality() ] ?? 'عادی' ); ?></strong>
                    </div>
                    <?php if ( $letter->getReferenceNumber() ) : ?>
                    <div>
                        <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 4px;">عطف به</div>
                        <?php if ( ! empty( $reference_letter ) ) : ?>
                            <a href="<?php echo esc_url( UIHelper::letterViewUrl( (string) $reference_letter->getType(), (int) $reference_letter->getId() ) ); ?>" style="font-weight:700;color:var(--persian-oa-primary);">
                                <?php echo esc_html( JalaliDate::convertNumbers( (string) $letter->getReferenceNumber() ) ); ?> ↗
                            </a>
                        <?php else : ?>
                            <strong><?php echo esc_html( JalaliDate::convertNumbers( (string) $letter->getReferenceNumber() ) ); ?></strong>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php if ( $delivery_label ) : ?>
                    <div>
                        <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 4px;">روش ارسال</div>
                        <strong><?php echo esc_html( $delivery_label ); ?></strong>
                    </div>
                    <?php endif; ?>
                    <?php if ( $letter->getSentAt() ) : ?>
                    <div>
                        <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 4px;">تاریخ ارسال</div>
                        <strong><?php echo esc_html( JalaliDate::format( $letter->getSentAt(), 'date' ) ); ?></strong>
                    </div>
                    <?php endif; ?>
                    <?php if ( ! empty( $cc_names ) ) : ?>
                    <div>
                        <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 4px;">رونوشت</div>
                        <strong><?php echo esc_html( implode( '، ', $cc_names ) ); ?></strong>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if ( ! empty( $rejection_reason ) ) : ?>
                <div class="persian-oa-no-print" style="margin-bottom:24px;padding:16px 20px;border-right:4px solid #dc2626;border-radius:8px;background:#fef2f2;color:#991b1b;">
                    <strong>❌ علت رد نامه توسط امضاکننده:</strong>
                    <div style="margin-top:6px;"><?php echo nl2br( esc_html( (string) $rejection_reason ) ); ?></div>
                </div>
                <?php endif; ?>

                <?php if ( $can_approve ) : ?>
                <div class="persian-oa-no-print" style="margin-bottom:24px;padding:20px;border:2px solid #f59e0b;border-radius:12px;background:#fffbeb;">
                    <h3 style="margin:0 0 12px;">✍️ تأیید و امضای نامه</h3>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <input type="hidden" name="action" value="persian_oa_outgoing_decision">
                        <input type="hidden" name="letter_id" value="<?php echo esc_attr( (string) $letter->getId() ); ?>">
                        <?php wp_nonce_field( 'persian_oa_outgoing_decision' ); ?>
                        <textarea name="comment" class="persian-oa-textarea" rows="2" placeholder="توضیح (برای رد کردن الزامی است)"></textarea>
                        <div style="display:flex;gap:12px;margin-top:10px;">
                            <button type="submit" name="decision" value="approved" class="persian-oa-btn persian-oa-btn-success">✅ تأیید و ارسال</button>
                            <button type="submit" name="decision" value="rejected" class="persian-oa-btn persian-oa-btn-outline" style="color:#b91c1c;border-color:#fecaca;">❌ رد و بازگشت به ثبت‌کننده</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>

                <div style="margin-bottom: 24px;">
                    <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 8px;">موضوع</div>
                    <h2 style="font-size: 22px; font-weight: 700; color: var(--persian-oa-gray-900); margin: 0;">
                        <?php echo esc_html($letter->getSubject()); ?>
                    </h2>
                </div>

                <div style="background: var(--persian-oa-gray-50); padding: 24px; border-radius: 12px; margin-bottom: 24px;">
                    <div style="font-size: 12px; color: var(--persian-oa-gray-500); margin-bottom: 12px;">متن نامه</div>
                    <div class="persian-oa-letter-content" style="font-size: 16px; line-height: 1.8; color: var(--persian-oa-gray-800);">
                        <?php echo wp_kses_post(wpautop($letter->getContent() ?: '—')); ?>
                        <?php if ( $signer_signature !== '' && in_array( (string) $letter->getStatus(), [ 'approved', 'archived' ], true ) ) : ?>
                            <div style="margin-top:24px;white-space:pre-wrap;"><?php echo esc_html( $signer_signature ); ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ( ! empty( $can_see_notes ) && ! empty( $letter->getNotes() ) ) { ?>
                <div class="persian-oa-no-print" style="padding: 16px; background: #fef3c7; border-radius: 8px; border-right: 4px solid #f59e0b;">
                    <div style="font-size: 12px; color: #92400e; margin-bottom: 8px;">🔒 یادداشت‌های داخلی (محرمانه)</div>
                    <div><?php echo wp_kses_post(nl2br(esc_html($letter->getNotes()))); ?></div>
                </div>
                <?php } ?>

                <?php if (!empty($attachments)) { ?>
                <div style="margin-top: 24px; padding-top: 24px; border-top: 2px solid var(--persian-oa-gray-200);">
                    <h3 style="font-size: 16px; font-weight: 600; margin-bottom: 12px;">📎 پیوست‌ها</h3>
                    <div style="display: flex; flex-wrap: wrap; gap: 12px;">
                        <?php
                        foreach ($attachments as $att) {
                            $path = $att->file_path ?? '';
                            $name = $att->file_name ?? basename($path);
                            $size = isset($att->file_size) ? size_format($att->file_size) : '';
                            $url  = ProtectedFileHelper::download_url( ProtectedFileHelper::KIND_LETTER, (int) ( $att->id ?? 0 ) );
                            ?>
                        <a href="<?php echo esc_url($url); ?>" target="_blank" class="persian-oa-btn persian-oa-btn-outline" style="padding: 8px 16px;">
                            📄 <?php echo esc_html($name); ?><?php echo $size ? ' (' . esc_html($size) . ')' : ''; ?>
                        </a>
                        <?php } ?>
                    </div>
                </div>
                <?php } ?>
            </div>
            <?php require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/partials/letterhead-footer.php'; ?>
        </div>
        <div class="persian-oa-sidebar persian-oa-letter-extras">
            <?php
            $view_page = $view_page ?? 'persian-oa-outgoing';
            require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/partials/letter-comments.php';
            require PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/partials/referral-panel.php';
            ?>
        </div>
    </div>
</div>
