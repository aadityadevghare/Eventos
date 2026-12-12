<?php
$primary = $template['primary_color'] ?? '#0f172a';
$accent  = $template['accent_color'] ?? '#2563eb';
$bodyTpl = $template['body_template'] ?? 'This is to proudly certify that {{holder_name}} representing {{college_name}} participated in {{event_name}} and achieved {{achievement_title}}.';
$bodyTxt = strtr($bodyTpl, [
    '{{holder_name}}'       => '<strong>' . esc($cert['holder_name']) . '</strong>',
    '{{college_name}}'      => '<strong>' . esc($cert['college_name'] ?? 'Institution') . '</strong>',
    '{{team_name}}'         => esc($cert['team_name'] ?? 'Individual'),
    '{{event_name}}'        => '<strong>' . esc($cert['event_name']) . '</strong>',
    '{{achievement_title}}' => '<strong>' . esc($cert['achievement_title']) . '</strong>',
]);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 18px; }
        body { font-family: 'DejaVu Sans', sans-serif; color: <?= esc($primary) ?>; margin: 0; padding: 0; }
        .frame {
            border: 8px solid <?= esc($primary) ?>;
            padding: 26px 40px;
            background: #ffffff;
            position: relative;
            min-height: 610px;
        }
        .inner-border {
            border: 2px solid <?= esc($accent) ?>;
            padding: 28px 36px;
        }
        .brand { font-size: 13px; letter-spacing: 3px; text-transform: uppercase; color: <?= esc($accent) ?>; font-weight: bold; }
        .header { font-size: 32px; font-weight: bold; margin: 12px 0 6px; letter-spacing: 2px; color: <?= esc($primary) ?>; }
        .sub { font-size: 14px; color: #475569; margin-bottom: 22px; }
        .holder { font-size: 30px; font-weight: bold; color: <?= esc($accent) ?>; margin: 16px 0; border-bottom: 2px solid #cbd5e1; display: inline-block; padding: 0 24px 6px; }
        .body-text { font-size: 15px; line-height: 1.7; color: #334155; max-width: 780px; margin: 14px auto 26px; }
        .footer-table { width: 100%; margin-top: 28px; border-collapse: collapse; }
        .footer-table td { vertical-align: bottom; }
        .sig-line { border-top: 1px solid #64748b; width: 200px; padding-top: 6px; font-size: 12px; }
        .meta { font-size: 11px; color: #64748b; }
    </style>
</head>
<body>
<div class="frame">
    <div class="inner-border" style="text-align:center;">
        <div class="brand">Drishya Solutions &middot; EventOS Official Credential</div>
        <div class="header"><?= esc($template['header_text'] ?? 'CERTIFICATE OF ACHIEVEMENT') ?></div>
        <div class="sub"><?= esc(ucwords(str_replace('_', ' ', $cert['category']))) ?> &mdash; <?= esc($cert['event_name']) ?></div>

        <div class="holder"><?= esc($cert['holder_name']) ?></div>

        <div class="body-text"><?= $bodyTxt ?></div>

        <table class="footer-table">
            <tr>
                <td style="text-align:left;width:35%;">
                    <div class="sig-line">
                        <strong><?= esc($template['signatory_name'] ?? 'Dr. Rajeshwari Kulkarni') ?></strong><br>
                        <span class="meta"><?= esc($template['signatory_title'] ?? 'College President') ?></span>
                    </div>
                </td>
                <td style="text-align:center;width:30%;">
                    <div class="meta">
                        <strong>Certificate ID:</strong><br>
                        <?= esc($cert['certificate_uid']) ?><br>
                        Issued: <?= date('d M Y', strtotime($cert['issued_at'] ?? 'now')) ?><br>
                        Status: <?= strtoupper(esc($cert['status'])) ?>
                    </div>
                </td>
                <td style="text-align:right;width:35%;">
                    <img src="<?= $qrDataUri ?>" alt="QR Verify" style="width:92px;height:92px;"><br>
                    <span class="meta">Scan to verify authenticity</span>
                </td>
            </tr>
        </table>
    </div>
</div>
</body>
</html>
