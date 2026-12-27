<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        @page { size: A4 <?= esc(($format['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait') ?>; margin: 15mm 13mm 18mm 13mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #0f172a; line-height: 1.5; }
        h2 { font-size: 15px; margin: 14px 0 6px; border-bottom: 1.5px solid #0f172a; padding-bottom: 3px; page-break-after: avoid; }
        h3 { font-size: 12.5px; margin: 14px 0 6px; color: #0f172a; border-left: 3.5px solid #D9222A; padding: 3px 8px; background: #f8fafc; page-break-after: avoid; }
        h4 { font-size: 11.5px; margin: 10px 0 4px; color: #1e293b; page-break-after: avoid; }
        p { margin: 4px 0 8px; }
        .muted { color: #64748b; font-style: italic; }
        table.rpt-table { width: 100%; border-collapse: collapse; margin: 6px 0 12px; page-break-inside: auto; }
        table.rpt-table thead { display: table-header-group; }
        table.rpt-table tr { page-break-inside: avoid; }
        table.rpt-table th, table.rpt-table td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; font-size: 10px; vertical-align: top; }
        table.rpt-table th { background: #f1f5f9; font-weight: bold; color: #0f172a; }
        table.rpt-photo-grid { width: 100%; border-collapse: separate; border-spacing: 8px; margin: 6px 0 12px; }
        table.rpt-photo-grid td { width: 50%; vertical-align: top; page-break-inside: avoid; }
        .rpt-photo-card { border: 1px solid #cbd5e1; border-radius: 4px; padding: 5px; background: #ffffff; text-align: center; }
        .rpt-photo-card img { width: 100%; max-height: 185px; object-fit: cover; border-radius: 3px; }
        .rpt-photo-cap { font-size: 9.5px; color: #334155; margin-top: 4px; }
        .rpt-doc-wrap { margin: 8px 0 14px; }
        .rpt-doc-box { border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px 10px; background: #f8fafc; font-size: 9.5px; line-height: 1.45; color: #0f172a; }
        .rpt-doc-page { border: 1px solid #cbd5e1; border-radius: 4px; padding: 4px; background: #ffffff; margin: 6px 0 12px; text-align: center; page-break-inside: avoid; }
        .rpt-doc-page img { max-width: 100%; max-height: 215mm; width: auto; height: auto; display: block; margin: 0 auto; border: 1px solid #e2e8f0; }
        .rpt-doc-page-lbl { font-size: 8.5px; color: #475569; margin-top: 4px; }
        .rpt-footer-block { margin-top: 20px; page-break-inside: avoid; }
        .page-num-footer { position: fixed; bottom: -10mm; left: 0; right: 0; text-align: right; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    <script type="text/php">
        if (isset($pdf)) {
            $pdf->page_text(500, 818, "Page {PAGE_NUM} of {PAGE_COUNT}", null, 8.5, [0.39, 0.45, 0.55]);
        }
    </script>
    <?= $compiled['header_html'] ?>
    <?= $compiled['body_html'] ?>
    <div class="rpt-footer-block"><?= $compiled['footer_html'] ?></div>
</body>
</html>
