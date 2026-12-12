<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; color: #0f172a; margin: 0; padding: 14px; }
        .pass-card { border: 2px solid #0f172a; border-radius: 12px; overflow: hidden; }
        .pass-header { background: #0f172a; color: #ffffff; padding: 16px 20px; }
        .pass-body { padding: 20px; text-align: center; }
        .meta { width: 100%; border-collapse: collapse; margin-top: 14px; text-align: left; font-size: 12px; }
        .meta td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; }
        .meta th { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; color: #64748b; width: 35%; }
    </style>
</head>
<body>
<div class="pass-card">
    <div class="pass-header">
        <div style="font-size:10px;letter-spacing:2px;color:#93c5fd;">DRISHYA EVENTOS &middot; OFFICIAL ENTRY PASS</div>
        <div style="font-size:18px;font-weight:bold;margin-top:4px;"><?= esc($pass['event_title']) ?></div>
    </div>
    <div class="pass-body">
        <img src="<?= $qrDataUri ?>" alt="QR" style="width:150px;height:150px;border:1px solid #cbd5e1;padding:6px;">
        <div style="font-size:18px;font-weight:bold;margin-top:10px;"><?= esc($pass['holder_name']) ?></div>
        <div style="font-size:12px;color:#475569;"><?= esc($pass['college_name']) ?></div>

        <table class="meta">
            <tr><th>Pass ID</th><td><strong><?= esc($pass['pass_uid']) ?></strong></td></tr>
            <tr><th>Team Name</th><td><?= esc($pass['team_name'] ?? 'Individual') ?></td></tr>
            <tr><th>Event Dates</th><td><?= esc($pass['event_date_label']) ?></td></tr>
            <tr><th>Venue</th><td><?= esc($pass['venue']) ?></td></tr>
            <tr><th>Status</th><td><?= strtoupper(esc($pass['status'])) ?></td></tr>
        </table>
    </div>
</div>
</body>
</html>
