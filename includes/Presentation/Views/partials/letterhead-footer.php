<?php
/**
 * Letterhead Footer Partial
 *
 * Rendered at the bottom of the letter paper container so the letterhead footer
 * appears below the letter body in both screen preview and print output.
 *
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 *
 * @package OfficeAutomation
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$_lh_foot = isset( $lh_resolved_footer ) && is_array( $lh_resolved_footer )
    ? $lh_resolved_footer
    : [
        'paper_id'    => isset( $lh_paper_id ) ? (string) $lh_paper_id : 'persian-oa-paper-content',
        'color'       => '#000000',
        'footer_text' => get_bloginfo( 'description' ),
        'show_footer' => trim( (string) get_bloginfo( 'description' ) ) !== '',
    ];
?>
<!-- ===== Letterhead Footer (shown at bottom of paper in letterhead mode) ===== -->
<div class="persian-oa-letterhead-footer"
     id="<?php echo esc_attr( $_lh_foot['paper_id'] . '-lh-footer' ); ?>"
     data-show-footer="<?php echo ! empty( $_lh_foot['show_footer'] ) ? '1' : '0'; ?>"
     style="display: none; border-top-color: <?php echo esc_attr( $_lh_foot['color'] ); ?>;">
    <div class="persian-oa-lh-footer-content">
        <?php echo esc_html( (string) $_lh_foot['footer_text'] ); ?>
    </div>
</div>
