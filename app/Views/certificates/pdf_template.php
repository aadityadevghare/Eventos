<?php
$primary    = $template['primary_color'] ?? '#0f172a';
$accent     = $template['accent_color'] ?? '#2563eb';
$issuedDate = date('d M Y', strtotime($cert['issued_at'] ?? 'now'));
$hasBg      = ! empty($bgDataUri);
$layout     = \App\Models\CertificateModel::resolveLayoutConfig($template ?? []);

$bodyBox   = $layout['body_box'];
$holderBox = $layout['holder_box'];
$qrBox     = $layout['qr_box'];

$fontFamily    = (string) ($bodyBox['font_family'] ?? 'DejaVu Sans');
$fontWeight    = (string) ($bodyBox['font_weight'] ?? 'normal');
$fontStyle     = (string) ($bodyBox['font_style'] ?? 'normal');
$highlightVars = array_key_exists('highlight_vars', $bodyBox) ? (bool) $bodyBox['highlight_vars'] : true;
$varTagOpen    = $highlightVars ? '<strong style="color:' . esc($accent) . ';font-weight:bold;">' : '<strong style="font-weight:bold;">';

$customFields = [];
if (! empty($cert['custom_fields_json'])) {
    $decoded = json_decode((string) $cert['custom_fields_json'], true);
    if (is_array($decoded)) {
        $customFields = $decoded;
    }
}

$normKey = static fn (string $k): string => trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($k))), '_');

$tokenValues = [
    'holder_name'       => $varTagOpen . esc($cert['holder_name']) . '</strong>',
    'participant_name'  => $varTagOpen . esc($cert['holder_name']) . '</strong>',
    'full_name'         => $varTagOpen . esc($cert['holder_name']) . '</strong>',
    'email'             => esc($cert['recipient_email'] ?? ''),
    'college_name'      => $varTagOpen . esc($cert['college_name'] ?? 'Institution') . '</strong>',
    'college'           => $varTagOpen . esc($cert['college_name'] ?? 'Institution') . '</strong>',
    'team_name'         => $varTagOpen . esc($cert['team_name'] ?? 'Individual') . '</strong>',
    'team'              => $varTagOpen . esc($cert['team_name'] ?? 'Individual') . '</strong>',
    'event_name'        => $varTagOpen . esc($cert['event_name']) . '</strong>',
    'achievement_title' => $varTagOpen . esc($cert['achievement_title']) . '</strong>',
    'achievement'       => $varTagOpen . esc($cert['achievement_title']) . '</strong>',
    'category'          => esc(ucwords(str_replace('_', ' ', (string) ($cert['category'] ?? 'participation')))),
    'certificate_uid'   => '<strong>' . esc($cert['certificate_uid']) . '</strong>',
    'issued_date'       => esc($issuedDate),
];
foreach ($customFields as $ck => $cv) {
    $nk = $normKey((string) $ck);
    if ($nk !== '' && ! isset($tokenValues[$nk])) {
        $tokenValues[$nk] = $varTagOpen . esc((string) $cv) . '</strong>';
    }
}

$replaceTokens = static function (string $tpl) use ($tokenValues, $normKey): string {
    $escaped = esc($tpl);
    $replaced = (string) preg_replace_callback('/\{\{\s*([a-zA-Z0-9_ -]+)\s*\}\}/', static function (array $m) use ($tokenValues, $normKey): string {
        $k = $normKey($m[1]);
        return array_key_exists($k, $tokenValues) ? $tokenValues[$k] : $m[0];
    }, $escaped);
    return nl2br($replaced);
};

$rawHeader = trim((string) ($template['header_text'] ?? ''));
$headerTxt = $rawHeader !== '' ? $replaceTokens($rawHeader) : '';
$bodyTpl   = (string) ($template['body_template'] ?? 'This is to proudly certify that {{holder_name}} representing {{college_name}} participated in {{event_name}} and achieved {{achievement_title}}.');
$bodyTxt   = $replaceTokens($bodyTpl);
$sigName   = trim((string) ($template['signatory_name'] ?? ''));
$sigTitle  = trim((string) ($template['signatory_title'] ?? ''));
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        @page { size: A4 landscape; margin: 0; }
        * { box-sizing: border-box; }
        html, body {
            width: 100%;
            height: 100%;
            margin: 0;
            padding: 0;
            font-family: '<?= esc($fontFamily) ?>', 'DejaVu Sans', sans-serif;
            color: <?= esc($primary) ?>;
        }
        .canvas {
            position: relative;
            width: 100%;
            height: 100%;
            background: #ffffff;
            overflow: hidden;
        }
        .bg-layer {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
        }
        .classic-frame {
            position: absolute;
            top: 16px;
            left: 16px;
            right: 16px;
            bottom: 16px;
            border: 8px solid <?= esc($primary) ?>;
            padding: 8px;
            z-index: 1;
        }
        .classic-inner {
            width: 100%;
            height: 100%;
            border: 2px solid <?= esc($accent) ?>;
            background: rgba(255, 255, 255, 0.96);
        }
        .overlay {
            position: relative;
            width: 100%;
            height: 100%;
            z-index: 2;
        }
        .el-brand {
            position: absolute;
            top: 8%;
            left: 10%;
            width: 80%;
            text-align: center;
            font-size: 12px;
            letter-spacing: 3px;
            text-transform: uppercase;
            color: <?= esc($accent) ?>;
            font-weight: bold;
        }
        .el-header {
            position: absolute;
            top: 13%;
            left: 10%;
            width: 80%;
            text-align: center;
            font-size: 30px;
            font-weight: bold;
            letter-spacing: 2px;
            color: <?= esc($primary) ?>;
        }
        .el-subtitle {
            position: absolute;
            top: 21%;
            left: 10%;
            width: 80%;
            text-align: center;
            font-size: 13px;
            color: #475569;
        }
        .el-holder {
            position: absolute;
            left: <?= (float) $holderBox['x'] ?>%;
            top: <?= (float) $holderBox['y'] ?>%;
            width: <?= (float) $holderBox['w'] ?>%;
            text-align: <?= esc($holderBox['align']) ?>;
            font-size: <?= (int) $holderBox['font_size'] ?>px;
            font-weight: bold;
            color: <?= esc($accent) ?>;
        }
        .el-body {
            position: absolute;
            left: <?= (float) $bodyBox['x'] ?>%;
            top: <?= (float) $bodyBox['y'] ?>%;
            width: <?= (float) $bodyBox['w'] ?>%;
            text-align: <?= esc($bodyBox['align']) ?>;
            font-family: '<?= esc($fontFamily) ?>', 'DejaVu Sans', sans-serif;
            font-size: <?= (int) $bodyBox['font_size'] ?>px;
            line-height: <?= (float) $bodyBox['line_height'] ?>;
            font-weight: <?= esc($fontWeight) ?>;
            font-style: <?= esc($fontStyle) ?>;
            color: <?= esc($primary) ?>;
        }
        .el-signatory {
            position: absolute;
            left: 8%;
            bottom: 9%;
            width: 220px;
            border-top: 1px solid #64748b;
            padding-top: 6px;
            font-size: 12px;
            color: <?= esc($primary) ?>;
        }
        .el-qr {
            position: absolute;
            left: <?= (float) $qrBox['x'] ?>%;
            top: <?= (float) $qrBox['y'] ?>%;
            background: rgba(255, 255, 255, 0.94);
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 5px;
            text-align: center;
        }
        .qr-meta {
            font-size: 8px;
            color: #334155;
            line-height: 1.25;
            margin-top: 3px;
        }
    </style>
</head>
<body>
<div class="canvas">
    <?php if ($hasBg): ?>
        <img src="<?= $bgDataUri ?>" alt="" class="bg-layer">
    <?php else: ?>
        <div class="classic-frame"><div class="classic-inner"></div></div>
    <?php endif; ?>

    <div class="overlay">
        <?php if (! empty($layout['show_brand'])): ?>
            <div class="el-brand">OUTPLAY &middot; Official Credential</div>
        <?php endif; ?>

        <?php if (! empty($layout['show_header']) && $headerTxt !== ''): ?>
            <div class="el-header"><?= $headerTxt ?></div>
        <?php endif; ?>

        <?php if (! empty($layout['show_subtitle'])): ?>
            <div class="el-subtitle"><?= esc(ucwords(str_replace('_', ' ', $cert['category']))) ?> &mdash; <?= esc($cert['event_name']) ?></div>
        <?php endif; ?>

        <?php if (! empty($layout['show_holder_heading'])): ?>
            <div class="el-holder"><?= esc($cert['holder_name']) ?></div>
        <?php endif; ?>

        <?php if (! empty($layout['show_body'])): ?>
            <div class="el-body"><?= $bodyTxt ?></div>
        <?php endif; ?>

        <?php if (! empty($layout['show_signatory']) && ($sigName !== '' || $sigTitle !== '')): ?>
            <div class="el-signatory">
                <?php if ($sigName !== ''): ?><strong><?= esc($sigName) ?></strong><br><?php endif; ?>
                <?php if ($sigTitle !== ''): ?><span style="font-size:11px;color:#475569;"><?= esc($sigTitle) ?></span><?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (! empty($layout['show_qr'])): ?>
            <div class="el-qr" style="width: <?= (int) $qrBox['size'] + 12 ?>px;">
                <img src="<?= $qrDataUri ?>" alt="QR Verify" style="width:<?= (int) $qrBox['size'] ?>px;height:<?= (int) $qrBox['size'] ?>px;display:block;margin:0 auto;">
                <div class="qr-meta">
                    <strong><?= esc($cert['certificate_uid']) ?></strong><br>
                    <?= esc($issuedDate) ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
