<?php
/**
 * Internal Letters - List View
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 * phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list; GET params sanitized.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\UIHelper;

$currentUser = wp_get_current_user();
// $message set in InternalLetterController::renderInbox() after nonce verification.
$message = isset( $message ) ? (string) $message : '';
?>

<div class="persian-oa-wrap">
    <?php if ($message === 'success'): ?>
        <div class="persian-oa-alert persian-oa-alert-success" style="margin-bottom: 20px;">
            نامه با موفقیت ارسال شد.
        </div>
    <?php elseif ($message === 'reply_sent'): ?>
        <div class="persian-oa-alert persian-oa-alert-success" style="margin-bottom: 20px;">
            پاسخ نامه با موفقیت ارسال شد.
        </div>
    <?php elseif ($message === 'draft_saved'): ?>
        <div class="persian-oa-alert persian-oa-alert-info" style="margin-bottom: 20px;">
            پیش‌نویس ذخیره شد. از تب «پیش‌نویس‌ها» می‌توانید آن را ویرایش و ارسال کنید.
        </div>
    <?php elseif ($message === 'deleted'): ?>
        <div class="persian-oa-alert persian-oa-alert-success" style="margin-bottom: 20px;">
            پیش‌نویس حذف شد.
        </div>
    <?php elseif ($message === 'cancelled'): ?>
        <div class="persian-oa-alert persian-oa-alert-info" style="margin-bottom: 20px;">
            نامه باطل شد و در سوابق ثبت گردید.
        </div>
    <?php endif; ?>

    <!-- Header -->
    <div class="persian-oa-header">
        <div class="persian-oa-header-content">
            <div>
                <h1 class="persian-oa-title">
                    <span class="persian-oa-title-icon"><?php echo wp_kses_post( UIHelper::getTitleIcon( '📝' ) ); ?></span>
                    مکاتبات داخلی
                </h1>
                <p class="persian-oa-subtitle">
                    لیست پیام‌ها و نامه‌های داخلی سازمان
                </p>
            </div>
            <div style="display: flex; gap: 12px;">
                <?php if ( current_user_can( 'persian_oa_create_letter' ) || current_user_can( 'manage_options' ) ) : ?>
                <a class="persian-oa-btn persian-oa-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-internal&action=new' ) ); ?>">
                    ➕ نامه جدید
                </a>
                <?php endif; ?>
                <button type="button" class="persian-oa-btn persian-oa-btn-outline" onclick="location.reload()">
                    🔄 بروزرسانی
                </button>
            </div>
        </div>
    </div>

    <!-- Tabs -->
    <div class="persian-oa-internal-tabs">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-internal&tab=inbox' ) ); ?>" class="persian-oa-internal-tab <?php echo esc_attr( ( $activeTab === 'inbox' ) ? 'active' : '' ); ?>">
            <span class="persian-oa-internal-tab-icon">📥</span>
            <span class="persian-oa-internal-tab-label">صندوق ورودی</span>
            <?php if ($activeTab === 'inbox'): ?>
                <span class="persian-oa-internal-tab-indicator"></span>
            <?php endif; ?>
        </a>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-internal&tab=sent' ) ); ?>" class="persian-oa-internal-tab <?php echo esc_attr( ( $activeTab === 'sent' ) ? 'active' : '' ); ?>">
            <span class="persian-oa-internal-tab-icon">📤</span>
            <span class="persian-oa-internal-tab-label">ارسال شده</span>
            <?php if ($activeTab === 'sent'): ?>
                <span class="persian-oa-internal-tab-indicator"></span>
            <?php endif; ?>
        </a>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=persian-oa-internal&tab=drafts' ) ); ?>" class="persian-oa-internal-tab <?php echo esc_attr( ( $activeTab === 'drafts' ) ? 'active' : '' ); ?>">
            <span class="persian-oa-internal-tab-icon">📝</span>
            <span class="persian-oa-internal-tab-label">پیش‌نویس‌ها<?php echo $draft_count ? ' (' . esc_html( JalaliDate::convertNumbers( (string) $draft_count ) ) . ')' : ''; ?></span>
            <?php if ($activeTab === 'drafts'): ?>
                <span class="persian-oa-internal-tab-indicator"></span>
            <?php endif; ?>
        </a>
    </div>

    <!-- Filters -->
    <div class="persian-oa-card" style="margin-bottom: 24px; border-top-left-radius: 0;">
        <div style="padding: 20px;">
            <form method="get" action="" style="display: flex; gap: 12px; flex-wrap: wrap; align-items: center;">
                <input type="hidden" name="page" value="persian-oa-internal">
                <input type="hidden" name="tab" value="<?php echo esc_attr($activeTab); ?>">
				<?php wp_nonce_field( 'persian_oa_internal_list', 'persian_oa_list_nonce', false ); ?>
                
                <div style="flex: 1; min-width: 250px;">
                    <input type="text" name="s" class="persian-oa-input" placeholder="🔍 جستجو در موضوع یا متن..." 
                           value="<?php echo esc_attr($search); ?>" style="width: 100%;">
                </div>
                
                <button type="submit" class="persian-oa-btn persian-oa-btn-primary">
                    جستجو
                </button>
            </form>
        </div>
    </div>

    <!-- List -->
    <div class="persian-oa-card">
        <?php if (empty($letters)): ?>
            <div style="text-align: center; padding: 80px 20px;">
                <div style="font-size: 64px; margin-bottom: 20px;">📭</div>
                <h3 style="margin: 0 0 10px 0; color: var(--persian-oa-gray-700);">لیست خالی است</h3>
                <p style="color: var(--persian-oa-gray-500);">هیچ نامه‌ای یافت نشد.</p>
            </div>
        <?php else: ?>
            <div class="persian-oa-list">
                <?php foreach ($letters as $letter): 
                    $sender = get_userdata($letter->getCreatedBy());
                    $senderName = $sender ? $sender->display_name : 'کاربر ناشناس';
                    
                    $recipient = get_userdata($letter->getPrimaryRecipient());
                    $recipientName = $recipient ? $recipient->display_name : 'کاربر ناشناس';
                    
                    $targetName = ($activeTab !== 'inbox') ? $recipientName : $senderName;
                    $targetLabel = ($activeTab !== 'inbox') ? 'گیرنده:' : 'فرستنده:';
                    $itemUrl = $letter->getStatus() === 'draft'
                        ? admin_url( 'admin.php?page=persian-oa-internal&action=edit&id=' . $letter->getId() )
                        : UIHelper::letterViewUrl( 'internal', (int) $letter->getId() );
                    
                    $priorityIcons = [
                        'low' => '🟢',
                        'normal' => '🟡',
                        'medium' => '🟡',
                        'high' => '🟠',
                        'urgent' => '🔴'
                    ];
                    $priorityIcon = $priorityIcons[$letter->getPriority()] ?? '⚪';
                ?>
                    <div class="persian-oa-list-item" onclick="location.href='<?php echo esc_js( esc_url( $itemUrl ) ); ?>'">
                        <div class="persian-oa-list-item-content">
                            <div class="persian-oa-list-item-header">
                                <h3 class="persian-oa-list-item-title">
                                    <?php echo esc_html( $priorityIcon ); ?>
                                    <?php echo esc_html( $letter->getSubject() ); ?>
                                </h3>
                                <div class="persian-oa-list-item-meta">
                                    <?php if ( $letter->getStatus() === 'draft' ): ?>
                                        <span class="persian-oa-badge persian-oa-badge-warning">پیش‌نویس</span>
                                    <?php elseif ( $letter->getStatus() === 'cancelled' ): ?>
                                        <span class="persian-oa-badge persian-oa-badge-danger">باطل شده</span>
                                    <?php else: ?>
                                        <span class="persian-oa-badge persian-oa-badge-<?php echo esc_attr( ( $letter->getStatus() === 'read' ) ? 'success' : 'warning' ); ?>">
                                            <?php echo esc_html( ( $letter->getStatus() === 'read' ) ? 'خوانده شده' : 'خوانده نشده' ); ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if ( $letter->getRepliedAt() ) : ?>
                                        <span class="persian-oa-badge persian-oa-badge-success">پاسخ داده شده</span>
                                    <?php endif; ?>
                                    <span><?php echo esc_html( JalaliDate::timeAgo( $letter->getCreatedAt() ) ); ?></span>
                                </div>
                            </div>
                            <div class="persian-oa-list-item-details">
                                <span><strong>شماره:</strong> <?php echo esc_html( JalaliDate::convertNumbers( (string) $letter->getNumber() ) ); ?></span>
                                <span><strong><?php echo esc_html( $targetLabel ); ?></strong> <?php echo esc_html( $targetName ); ?></span>
                                <span>📅 <?php echo esc_html( JalaliDate::format( $letter->getLetterDate() ) ); ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php UIHelper::renderPagination( (int) $pagination['page'], (int) $pagination['total_pages'], $page_args ); ?>
        <?php endif; ?>
    </div>
</div>

