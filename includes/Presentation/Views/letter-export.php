<?php
/**
 * Official Printable / Save-as-PDF Letter Export Template
 *
 * Expects $export_data array from LetterActionController::handleExport().
 * phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 *
 * @package PersianOfficeAutomation\Presentation\Views
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$letter                = $export_data['letter'];
$letter_type           = $export_data['letter_type'];
$type_label            = $export_data['type_label'];
$letter_number         = $export_data['letter_number'];
$letter_date           = $export_data['letter_date'];
$reference_number      = $export_data['reference_number'];
$confidentiality_label = $export_data['confidentiality_label'];
$priority_label        = $export_data['priority_label'];
$sender_display        = $export_data['sender_display'];
$recipient_display     = $export_data['recipient_display'];
$signer_name           = $export_data['signer_name'];
$signer_signature      = $export_data['signer_signature'];
$delivery_label        = $export_data['delivery_label'];
$cc_names              = $export_data['cc_names'];
$attachments           = $export_data['attachments'];
$body_raw              = $export_data['body_raw'];
$org_fallback          = $export_data['org_fallback'];
$letterheads           = $export_data['letterheads'];
$selected_lh           = $export_data['selected_lh'];
$vazirmatn_css_url     = $export_data['vazirmatn_css_url'];

$has_attach = ! empty( $attachments );

$lh_active   = $selected_lh !== null;
$lh_id       = $selected_lh ? (int) $selected_lh->getId() : 0;
$lh_logo     = $selected_lh ? $selected_lh->getLogoUrl() : '';
$lh_org      = $selected_lh ? ( $selected_lh->getOrgName() ?: $org_fallback ) : $org_fallback;
$lh_sub      = $selected_lh ? $selected_lh->getOrgSubtitle() : '';
$lh_basmala  = $selected_lh ? $selected_lh->getBasmala() : 'بسمه تعالی';
$lh_footer   = $selected_lh ? $selected_lh->getFooterText() : '';
$lh_color    = $selected_lh ? ( $selected_lh->getHeaderColor() ?: '#000000' ) : '#000000';
$lh_show_log = $selected_lh ? $selected_lh->showLogo() : false;
$lh_show_bas = $selected_lh ? $selected_lh->showBasmala() : false;
$lh_show_ft  = $selected_lh ? ( $selected_lh->showFooter() && trim( (string) $lh_footer ) !== '' ) : false;

$lh_js_map = [];
foreach ( $letterheads as $item ) {
	$ft = $item->getFooterText();
	$lh_js_map[ $item->getId() ] = [
		'logo_url'     => $item->getLogoUrl(),
		'org_name'     => $item->getOrgName() ?: $org_fallback,
		'org_sub'      => $item->getOrgSubtitle(),
		'basmala'      => $item->getBasmala(),
		'footer_text'  => $ft,
		'color'        => $item->getHeaderColor() ?: '#000000',
		'show_logo'    => $item->showLogo(),
		'show_basmala' => $item->showBasmala(),
		'show_footer'  => $item->showFooter() && trim( (string) $ft ) !== '',
	];
}

$page_title = trim( $letter_number . ' — ' . (string) $letter->getSubject() );
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( $page_title ); ?></title>
	<?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Standalone printable document rendered outside wp_head(). ?>
	<link rel="stylesheet" href="<?php echo esc_url( $vazirmatn_css_url ); ?>">
	<style>
		@page {
			size: A4;
			margin: 14mm 16mm;
		}
		* {
			box-sizing: border-box;
		}
		html, body {
			margin: 0;
			padding: 0;
			background: #eef2f6;
			color: #111827;
			font-family: "Vazirmatn", "Tahoma", "Arial", sans-serif;
			font-size: 14px;
			line-height: 1.9;
			-webkit-print-color-adjust: exact;
			print-color-adjust: exact;
		}
		.oa-toolbar {
			position: sticky;
			top: 0;
			z-index: 20;
			background: #1e293b;
			color: #f8fafc;
			padding: 12px 24px;
			display: flex;
			align-items: center;
			justify-content: space-between;
			gap: 16px;
			flex-wrap: wrap;
			box-shadow: 0 2px 10px rgba(0, 0, 0, 0.18);
		}
		.oa-toolbar-group {
			display: flex;
			align-items: center;
			gap: 10px;
			flex-wrap: wrap;
		}
		.oa-toolbar label {
			font-size: 13px;
			color: #cbd5e1;
		}
		.oa-toolbar select {
			font-family: inherit;
			font-size: 13px;
			padding: 6px 10px;
			border-radius: 6px;
			border: 1px solid #475569;
			background: #0f172a;
			color: #f8fafc;
			min-width: 180px;
		}
		.oa-btn {
			font-family: inherit;
			font-size: 13px;
			font-weight: 600;
			padding: 8px 16px;
			border-radius: 8px;
			border: 1px solid transparent;
			cursor: pointer;
			display: inline-flex;
			align-items: center;
			gap: 6px;
			transition: background 0.15s ease;
		}
		.oa-btn-primary {
			background: #2563eb;
			color: #fff;
		}
		.oa-btn-primary:hover {
			background: #1d4ed8;
		}
		.oa-btn-ghost {
			background: transparent;
			color: #e2e8f0;
			border-color: #475569;
		}
		.oa-btn-ghost:hover {
			background: #334155;
		}
		.oa-toolbar-hint {
			font-size: 12px;
			color: #94a3b8;
		}
		.oa-sheet-wrap {
			padding: 28px 16px 48px;
			display: flex;
			justify-content: center;
		}
		.oa-sheet {
			position: relative;
			overflow: hidden;
			width: 210mm;
			min-height: 297mm;
			background: #fff;
			padding: 16mm 18mm;
			box-shadow: 0 10px 30px rgba(15, 23, 42, 0.14);
			border-radius: 4px;
			display: flex;
			flex-direction: column;
		}
		.oa-watermark {
			position: absolute;
			top: 50%;
			left: 50%;
			transform: translate(-50%, -50%) rotate(-32deg);
			font-size: 84px;
			font-weight: 800;
			letter-spacing: 4px;
			pointer-events: none;
			user-select: none;
			z-index: 5;
			opacity: 0.16;
			white-space: nowrap;
			border: 6px solid currentColor;
			padding: 10px 36px;
			border-radius: 12px;
		}
		.oa-watermark-cancelled {
			color: #dc2626;
		}
		.oa-watermark-draft {
			color: #475569;
		}
		/* Letterhead Header */
		.oa-lh-header {
			display: flex;
			justify-content: space-between;
			align-items: flex-start;
			gap: 16px;
			padding-bottom: 14px;
			margin-bottom: 22px;
			border-bottom: 2px solid #000;
		}
		.oa-lh-right {
			width: 185px;
			display: flex;
			flex-direction: column;
			align-items: center;
			gap: 4px;
			text-align: center;
		}
		.oa-lh-logo {
			max-width: 72px;
			max-height: 72px;
			object-fit: contain;
			margin-bottom: 4px;
		}
		.oa-lh-org {
			font-weight: 700;
			font-size: 15px;
			color: #0f172a;
			line-height: 1.4;
		}
		.oa-lh-sub {
			font-size: 12px;
			color: #475569;
			line-height: 1.4;
		}
		.oa-lh-center {
			flex: 1;
			display: flex;
			align-items: center;
			justify-content: center;
			padding-top: 8px;
		}
		.oa-lh-basmala {
			font-family: "IranNastaliq", "Nastaliq", "Vazirmatn", serif;
			font-size: 26px;
			color: #0f172a;
			text-align: center;
		}
		.oa-lh-left {
			width: 185px;
			font-size: 13px;
			color: #1f2937;
		}
		.oa-lh-meta-row {
			display: flex;
			justify-content: space-between;
			gap: 8px;
			margin-bottom: 5px;
		}
		.oa-lh-meta-row strong {
			font-weight: 600;
			color: #374151;
		}
		/* Simple Header (when no letterhead selected) */
		.oa-simple-header {
			border-bottom: 2px solid #111827;
			padding-bottom: 14px;
			margin-bottom: 22px;
		}
		.oa-simple-header h1 {
			margin: 0 0 10px;
			font-size: 18px;
			font-weight: 700;
		}
		.oa-simple-meta {
			display: flex;
			justify-content: space-between;
			flex-wrap: wrap;
			gap: 12px;
			font-size: 13px;
			color: #374151;
		}
		/* Letter Meta & Subject */
		.oa-letter-meta {
			display: grid;
			grid-template-columns: repeat(2, minmax(0, 1fr));
			gap: 8px 20px;
			padding: 12px 14px;
			background: #f8fafc;
			border: 1px solid #e2e8f0;
			border-radius: 6px;
			margin-bottom: 18px;
			font-size: 13px;
		}
		.oa-letter-meta-item strong {
			color: #475569;
			margin-left: 6px;
		}
		.oa-subject-box {
			font-size: 15px;
			margin-bottom: 20px;
			padding-bottom: 10px;
			border-bottom: 1px solid #e2e8f0;
		}
		.oa-subject-box strong {
			color: #0f172a;
		}
		/* Body */
		.oa-letter-body {
			flex: 1;
			font-size: 15px;
			line-height: 2.1;
			text-align: justify;
			color: #111827;
			word-wrap: break-word;
		}
		.oa-letter-body p {
			margin: 0 0 12px;
		}
		/* Signature */
		.oa-signature {
			margin-top: 36px;
			margin-bottom: 20px;
			display: flex;
			justify-content: flex-end;
		}
		.oa-signature-inner {
			min-width: 220px;
			text-align: center;
			font-size: 14px;
		}
		.oa-signature-name {
			font-weight: 700;
			color: #0f172a;
			margin-bottom: 4px;
		}
		.oa-signature-text {
			white-space: pre-wrap;
			color: #334155;
			font-size: 13px;
		}
		/* CC & Attachments */
		.oa-extra-list {
			margin-top: 16px;
			padding-top: 12px;
			border-top: 1px dashed #cbd5e1;
			font-size: 12.5px;
			color: #334155;
		}
		.oa-extra-list div {
			margin-bottom: 4px;
		}
		/* Letterhead Footer */
		.oa-lh-footer {
			margin-top: auto;
			padding-top: 12px;
			border-top: 2px solid #000;
			text-align: center;
			font-size: 12px;
			color: #374151;
			white-space: pre-line;
		}
		@media print {
			html, body {
				background: #fff !important;
			}
			.oa-toolbar, .no-print {
				display: none !important;
			}
			.oa-sheet-wrap {
				padding: 0 !important;
				display: block !important;
			}
			.oa-sheet {
				width: 100% !important;
				min-height: 266mm !important;
				padding: 0 !important;
				box-shadow: none !important;
				border-radius: 0 !important;
			}
		}
	</style>
</head>
<body>
	<div class="oa-toolbar no-print">
		<div class="oa-toolbar-group">
			<button type="button" class="oa-btn oa-btn-primary" onclick="window.print()">🖨️ چاپ / ذخیره PDF</button>
			<label for="oa-export-lh-select">سربرگ:</label>
			<select id="oa-export-lh-select" onchange="applyExportLetterhead(this.value)">
				<?php foreach ( $letterheads as $lh_opt ) : ?>
					<option value="<?php echo esc_attr( (string) $lh_opt->getId() ); ?>" <?php selected( (int) $lh_opt->getId(), $lh_id ); ?>>
						<?php echo esc_html( $lh_opt->getName() ); ?>
					</option>
				<?php endforeach; ?>
				<option value="none" <?php selected( $lh_active, false ); ?>>بدون سربرگ (ساده)</option>
			</select>
		</div>
		<div class="oa-toolbar-group">
			<span class="oa-toolbar-hint">برای ذخیره PDF، در پنجره چاپ گزینه Save as PDF را انتخاب کنید.</span>
			<button type="button" class="oa-btn oa-btn-ghost" onclick="window.close()">بستن</button>
		</div>
	</div>

	<div class="oa-sheet-wrap">
		<article class="oa-sheet">
			<?php
			$export_status = (string) $letter->getStatus();
			if ( $export_status === 'cancelled' ) :
			?>
				<div class="oa-watermark oa-watermark-cancelled">باطل شده</div>
			<?php elseif ( $export_status === 'draft' ) : ?>
				<div class="oa-watermark oa-watermark-draft">پیش‌نویس</div>
			<?php endif; ?>
			<!-- Letterhead Header -->
			<header id="oa-lh-header" class="oa-lh-header" style="<?php echo $lh_active ? '' : 'display:none;'; ?> border-bottom-color: <?php echo esc_attr( $lh_color ); ?>;">
				<div class="oa-lh-right">
					<img id="oa-lh-logo" class="oa-lh-logo" src="<?php echo esc_url( $lh_logo ); ?>" alt="لوگو" style="<?php echo ( $lh_show_log && $lh_logo ) ? '' : 'display:none;'; ?>">
					<div id="oa-lh-org" class="oa-lh-org"><?php echo esc_html( $lh_org ); ?></div>
					<div id="oa-lh-sub" class="oa-lh-sub" style="<?php echo $lh_sub !== '' ? '' : 'display:none;'; ?>"><?php echo esc_html( $lh_sub ); ?></div>
				</div>
				<div id="oa-lh-center" class="oa-lh-center" style="<?php echo $lh_show_bas ? '' : 'display:none;'; ?>">
					<div id="oa-lh-basmala" class="oa-lh-basmala"><?php echo esc_html( $lh_basmala ); ?></div>
				</div>
				<div class="oa-lh-left">
					<div class="oa-lh-meta-row">
						<strong>شماره:</strong>
						<span><?php echo esc_html( $letter_number ); ?></span>
					</div>
					<div class="oa-lh-meta-row">
						<strong>تاریخ:</strong>
						<span><?php echo esc_html( $letter_date ); ?></span>
					</div>
					<div class="oa-lh-meta-row">
						<strong>پیوست:</strong>
						<span><?php echo esc_html( $has_attach ? 'دارد' : 'ندارد' ); ?></span>
					</div>
				</div>
			</header>

			<!-- Simple Header (when letterhead is off) -->
			<header id="oa-simple-header" class="oa-simple-header" style="<?php echo $lh_active ? 'display:none;' : ''; ?>">
				<h1><?php echo esc_html( $org_fallback ); ?></h1>
				<div class="oa-simple-meta">
					<span><strong>نوع:</strong> <?php echo esc_html( $type_label ); ?></span>
					<span><strong>شماره:</strong> <?php echo esc_html( $letter_number ); ?></span>
					<span><strong>تاریخ:</strong> <?php echo esc_html( $letter_date ); ?></span>
					<span><strong>پیوست:</strong> <?php echo esc_html( $has_attach ? 'دارد' : 'ندارد' ); ?></span>
				</div>
			</header>

			<!-- Letter Metadata -->
			<section class="oa-letter-meta">
				<?php if ( $sender_display !== '' ) : ?>
					<div class="oa-letter-meta-item"><strong>فرستنده:</strong><?php echo esc_html( $sender_display ); ?></div>
				<?php endif; ?>
				<?php if ( $recipient_display !== '' ) : ?>
					<div class="oa-letter-meta-item"><strong>گیرنده:</strong><?php echo esc_html( $recipient_display ); ?></div>
				<?php endif; ?>
				<?php if ( $reference_number !== '' ) : ?>
					<div class="oa-letter-meta-item"><strong>عطف به:</strong><?php echo esc_html( $reference_number ); ?></div>
				<?php endif; ?>
				<?php if ( $delivery_label !== '' ) : ?>
					<div class="oa-letter-meta-item"><strong>روش ارسال:</strong><?php echo esc_html( $delivery_label ); ?></div>
				<?php endif; ?>
				<div class="oa-letter-meta-item"><strong>اولویت:</strong><?php echo esc_html( $priority_label ); ?></div>
				<div class="oa-letter-meta-item"><strong>محرمانگی:</strong><?php echo esc_html( $confidentiality_label ); ?></div>
			</section>

			<!-- Subject -->
			<div class="oa-subject-box">
				<span>موضوع: </span>
				<strong><?php echo esc_html( (string) $letter->getSubject() ); ?></strong>
			</div>

			<!-- Letter Body -->
			<main class="oa-letter-body">
				<?php echo wp_kses_post( wpautop( $body_raw ) ); ?>
			</main>

			<!-- Signer / Signature -->
			<?php
			$show_signature = $letter->getType() !== 'outgoing' || in_array( (string) $letter->getStatus(), [ 'approved', 'archived' ], true );
			?>
			<?php if ( $signer_name !== '' || ( $show_signature && $signer_signature !== '' ) ) : ?>
			<section class="oa-signature">
				<div class="oa-signature-inner">
					<?php if ( $signer_name !== '' ) : ?>
						<div class="oa-signature-name"><?php echo esc_html( $signer_name ); ?></div>
					<?php endif; ?>
					<?php if ( $show_signature && $signer_signature !== '' ) : ?>
						<div class="oa-signature-text"><?php echo esc_html( $signer_signature ); ?></div>
					<?php endif; ?>
				</div>
			</section>
			<?php endif; ?>

			<!-- CC & Attachments Summary -->
			<?php if ( ! empty( $cc_names ) || ! empty( $attachments ) ) : ?>
			<section class="oa-extra-list">
				<?php if ( ! empty( $cc_names ) ) : ?>
					<div><strong>رونوشت:</strong> <?php echo esc_html( implode( '، ', $cc_names ) ); ?></div>
				<?php endif; ?>
				<?php if ( ! empty( $attachments ) ) : ?>
					<div>
						<strong>پیوست‌ها:</strong>
						<?php
						$att_names = [];
						foreach ( $attachments as $att ) {
							$att_names[] = ! empty( $att->file_name ) ? (string) $att->file_name : basename( (string) ( $att->file_path ?? '' ) );
						}
						echo esc_html( implode( '، ', array_filter( $att_names ) ) );
						?>
					</div>
				<?php endif; ?>
			</section>
			<?php endif; ?>

			<!-- Letterhead Footer -->
			<footer id="oa-lh-footer" class="oa-lh-footer" style="<?php echo ( $lh_active && $lh_show_ft ) ? '' : 'display:none;'; ?> border-top-color: <?php echo esc_attr( $lh_color ); ?>;">
				<div id="oa-lh-footer-text"><?php echo esc_html( (string) $lh_footer ); ?></div>
			</footer>
		</article>
	</div>

	<script>
	var persianOaExportLetterheads = <?php echo wp_json_encode( $lh_js_map ); ?>;
	function applyExportLetterhead(value) {
		var lhHeader = document.getElementById('oa-lh-header');
		var simpleHeader = document.getElementById('oa-simple-header');
		var lhFooter = document.getElementById('oa-lh-footer');

		if (value === 'none' || !persianOaExportLetterheads || !persianOaExportLetterheads[value]) {
			if (lhHeader) { lhHeader.style.display = 'none'; }
			if (lhFooter) { lhFooter.style.display = 'none'; }
			if (simpleHeader) { simpleHeader.style.display = ''; }
			return;
		}

		var lh = persianOaExportLetterheads[value];
		if (simpleHeader) { simpleHeader.style.display = 'none'; }
		if (lhHeader) {
			lhHeader.style.display = 'flex';
			lhHeader.style.borderBottomColor = lh.color || '#000000';
		}

		var logo = document.getElementById('oa-lh-logo');
		if (logo) {
			if (lh.show_logo && lh.logo_url) {
				logo.setAttribute('src', lh.logo_url);
				logo.style.display = '';
			} else {
				logo.removeAttribute('src');
				logo.style.display = 'none';
			}
		}

		var org = document.getElementById('oa-lh-org');
		if (org) { org.textContent = lh.org_name || ''; }

		var sub = document.getElementById('oa-lh-sub');
		if (sub) {
			sub.textContent = lh.org_sub || '';
			sub.style.display = lh.org_sub ? '' : 'none';
		}

		var center = document.getElementById('oa-lh-center');
		var basmala = document.getElementById('oa-lh-basmala');
		if (basmala) { basmala.textContent = lh.basmala || ''; }
		if (center) { center.style.display = lh.show_basmala ? '' : 'none'; }

		if (lhFooter) {
			lhFooter.style.borderTopColor = lh.color || '#000000';
			var ft = document.getElementById('oa-lh-footer-text');
			if (ft) { ft.textContent = lh.footer_text || ''; }
			lhFooter.style.display = lh.show_footer ? '' : 'none';
		}
	}
	</script>
</body>
</html>
