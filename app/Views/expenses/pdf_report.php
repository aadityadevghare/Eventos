<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 12px; color: #0f172a; }
        h2 { margin-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 8px; text-align: left; }
        th { background: #f1f5f9; font-size: 11px; }
        .total-row td { font-weight: bold; background: #f8fafc; }
    </style>
</head>
<body>
    <h2>Drishya EventOS — Event Expense Report</h2>
    <p><strong>Event:</strong> <?= esc($event['title']) ?> &middot; <strong>Generated:</strong> <?= date('d M Y H:i') ?></p>
    <table>
        <thead><tr><th>Date</th><th>Title</th><th>Category</th><th>Vendor</th><th>Mode</th><th>Amount (INR)</th></tr></thead>
        <tbody>
            <?php foreach ($expenses as $e): ?>
                <tr>
                    <td><?= esc($e['expense_date']) ?></td>
                    <td><?= esc($e['title']) ?></td>
                    <td><?= esc($e['category_name']) ?></td>
                    <td><?= esc($e['vendor_name'] ?? '—') ?></td>
                    <td><?= strtoupper(esc($e['payment_mode'])) ?></td>
                    <td><?= number_format((float) $e['amount'], 2) ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="total-row">
                <td colspan="5" style="text-align:right;">Total Event Expenditure:</td>
                <td><?= number_format((float) $total, 2) ?></td>
            </tr>
        </tbody>
    </table>
</body>
</html>
