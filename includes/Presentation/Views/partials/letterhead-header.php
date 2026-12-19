<?php
/**
 * Letterhead Header Partial
 *
 * Variables expected:
 *   $lh_letter          - Correspondence entity (has getNumber(), getLetterDate() etc.)
 *   $lh_attachments     - array of attachments
 *   $lh_letter_date     - formatted date string (Jalali)
 *   $lh_letter_type     - 'incoming' | 'outgoing' | 'internal'
 *   $lh_paper_id        - HTML id of the paper element
 *   $lh_toggle_btn_id   - HTML id of the toggle button
 *
 * Note: Always include partials/letterhead-footer.php at the bottom of the paper container.
 *
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 *
 * @package OfficeAutomation
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

use PersianOfficeAutomation\Application\Services\SecretariatService;
use PersianOfficeAutomation\Infrastructure\Repository\LetterheadRepository;
use PersianOfficeAutomation\Common\JalaliDate;
use PersianOfficeAutomation\Common\SettingsHelper;

$_lh_repo    = new LetterheadRepository();
$_lh_list    = $_lh_repo->findByApplyTo( $lh_letter_type );
$_default_lh = ! empty( $_lh_list ) ? $_lh_list[0] : null;
if ( ! empty( $_lh_list ) && isset( $lh_letter ) && is_object( $lh_letter ) && method_exists( $lh_letter, 'getSecretariatId' ) ) {
    $_sec = SecretariatService::findById( (int) $lh_letter->getSecretariatId() );
    if ( $_sec && ! empty( $_sec->letterhead_id ) ) {
        foreach ( $_lh_list as $_candidate ) {
            if ( (int) $_candidate->getId() === (int) $_sec->letterhead_id ) {
                $_default_lh = $_candidate;
                break;
            }
        }
    }
}

$_default_org = SettingsHelper::getOrgName();
$_logo_url    = '';
$_org_name    = $_default_org;
$_org_sub     = '';
$_basmala     = 'بسمه تعالی';
$_footer_txt  = get_bloginfo( 'description' );
$_hdr_color   = '#000000';
$_show_logo   = true;
$_show_bas    = true;
$_show_foot   = true;
$_lh_id       = 0;

if ( $_default_lh ) {
    $_logo_url   = $_default_lh->getLogoUrl();
    $_org_name   = $_default_lh->getOrgName() ?: $_default_org;
    $_org_sub    = $_default_lh->getOrgSubtitle();
    $_basmala    = $_default_lh->getBasmala();
    $_footer_txt = $_default_lh->getFooterText();
    $_hdr_color  = $_default_lh->getHeaderColor() ?: '#000000';
    $_show_logo  = $_default_lh->showLogo();
    $_show_bas   = $_default_lh->showBasmala();
    $_show_foot  = $_default_lh->showFooter();
    $_lh_id      = (int) $_default_lh->getId();
}

$_letter_number = $lh_letter ? JalaliDate::convertNumbers( (string) $lh_letter->getNumber() ) : '';
$_letter_date   = $lh_letter_date ?? '';
$_has_attach    = ! empty( $lh_attachments );
$_paper_id_val  = isset( $lh_paper_id ) ? (string) $lh_paper_id : 'persian-oa-paper-content';

// Expose state for partials/letterhead-footer.php
$lh_resolved_footer = [
    'paper_id'    => $_paper_id_val,
    'color'       => $_hdr_color,
    'footer_text' => $_footer_txt,
    'show_footer' => $_show_foot && trim( (string) $_footer_txt ) !== '',
];
?>

<!-- ===== Letterhead Header (hidden by default until letterhead mode is toggled) ===== -->
<div class="persian-oa-letterhead-header" id="<?php echo esc_attr( $_paper_id_val . '-lh-header' ); ?>" style="display: none;">
    <div class="persian-oa-lh-right">
        <img src="<?php echo esc_url( $_logo_url ); ?>"
             alt="لوگو"
             class="persian-oa-lh-logo"
             style="<?php echo ( $_show_logo && $_logo_url ) ? '' : 'display:none;'; ?>">
        <div class="persian-oa-lh-org-name"><?php echo esc_html( $_org_name ); ?></div>
        <div class="persian-oa-lh-org-subtitle" style="<?php echo $_org_sub !== '' ? '' : 'display:none;'; ?>"><?php echo esc_html( $_org_sub ); ?></div>
    </div>
    <div class="persian-oa-lh-center" style="<?php echo $_show_bas ? '' : 'display:none;'; ?>">
        <div class="persian-oa-lh-basmala"><?php echo esc_html( $_basmala ); ?></div>
    </div>
    <div class="persian-oa-lh-left">
        <div class="persian-oa-lh-meta-row">
            <span>شماره:</span>
            <span><?php echo esc_html( $_letter_number ); ?></span>
        </div>
        <div class="persian-oa-lh-meta-row">
            <span>تاریخ:</span>
            <span><?php echo esc_html( $_letter_date ); ?></span>
        </div>
        <div class="persian-oa-lh-meta-row">
            <span>پیوست:</span>
            <span><?php echo esc_html( $_has_attach ? 'دارد' : 'ندارد' ); ?></span>
        </div>
    </div>
    <!-- Divider line -->
    <div class="persian-oa-lh-divider" style="border-color: <?php echo esc_attr( $_hdr_color ); ?>;"></div>

    <?php if ( count( $_lh_list ) > 1 ) : ?>
    <div class="persian-oa-lh-selector persian-oa-no-print">
        <label style="font-size: 12px; color: #64748b; margin-left: 6px;">انتخاب سربرگ:</label>
        <select onchange="switchLetterhead(this.value, '<?php echo esc_js( $_paper_id_val ); ?>')" style="font-size: 12px; padding: 4px 8px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff;">
            <?php foreach ( $_lh_list as $_l ) : ?>
            <option value="<?php echo esc_attr( (string) $_l->getId() ); ?>" <?php selected( (int) $_l->getId(), $_lh_id ); ?>>
                <?php echo esc_html( $_l->getName() ); ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
</div>

<?php
// Pass letterhead data to JS for dynamic switching
$_lh_data = [];
foreach ( $_lh_list as $_l ) {
    $_lh_data[ $_l->getId() ] = [
        'logo_url'     => $_l->getLogoUrl(),
        'org_name'     => $_l->getOrgName() ?: $_default_org,
        'org_sub'      => $_l->getOrgSubtitle(),
        'basmala'      => $_l->getBasmala(),
        'footer_text'  => $_l->getFooterText(),
        'color'        => $_l->getHeaderColor() ?: '#000000',
        'show_logo'    => $_l->showLogo(),
        'show_basmala' => $_l->showBasmala(),
        'show_footer'  => $_l->showFooter() && trim( (string) $_l->getFooterText() ) !== '',
    ];
}
wp_add_inline_script(
    'persian-oa-admin',
    'window.persianOaLetterheads = ' . wp_json_encode( $_lh_data ) . ';',
    'before'
);
?>
