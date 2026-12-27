<?php

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/functions.php';

$sites = get_db()->query(sites_select_sql() . ' ORDER BY sites.name ASC')->fetchAll();

if (!is_admin()) {
    $allowedSiteIds = assigned_site_ids((int) current_user()['id']);
    $sites = array_values(array_filter(
        $sites,
        fn($site) => in_array((int) $site['id'], $allowedSiteIds, true)
    ));
}

$riskLabels = ['green' => 'নিরাপদ', 'yellow' => 'নজরে রাখুন', 'red' => 'সমস্যা'];
$backupWarnDays = (int) get_setting('backup_warn_days', '7');
$summary = ['green' => 0, 'yellow' => 0, 'red' => 0, 'unchecked' => 0];

$rows = [];
$checksBySite = latest_checks_for_sites(array_map(fn($s) => (int) $s['id'], $sites));
foreach ($sites as $site) {
    $check = $checksBySite[(int) $site['id']] ?? null;
    $rows[] = ['site' => $site, 'check' => $check];
    $summary[$check ? $check['risk_level'] : 'unchecked']++;
}

log_activity('export_print', count($sites) . 'টা সাইটের প্রিন্ট/PDF রিপোর্ট খোলা হয়েছে।');
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<title>সাইট রিপোর্ট — <?= date('Y-m-d') ?></title>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    body { font-family: 'Hind Siliguri', sans-serif; color: #1e293b; margin: 0; padding: 24px; font-size: 13px; }
    h1 { font-size: 20px; margin: 0 0 4px; }
    .meta { color: #64748b; font-size: 12px; margin-bottom: 16px; }
    .summary { display: flex; gap: 16px; margin-bottom: 20px; }
    .summary div { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 16px; text-align: center; }
    .summary .num { font-size: 20px; font-weight: 700; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #e2e8f0; padding: 6px 8px; text-align: left; vertical-align: top; }
    th { background: #f1f5f9; font-size: 12px; }
    tr.red td:first-child { border-left: 3px solid #dc2626; }
    tr.yellow td:first-child { border-left: 3px solid #d97706; }
    tr.green td:first-child { border-left: 3px solid #059669; }
    .toolbar { margin-bottom: 16px; }
    .toolbar button { background: #4f46e5; color: #fff; border: none; border-radius: 8px; padding: 8px 16px; font-size: 13px; cursor: pointer; }
    @media print {
        .toolbar { display: none; }
        body { padding: 0; }
    }
</style>
</head>
<body>
    <div class="toolbar">
        <button onclick="window.print()">🖨️ প্রিন্ট করুন / PDF হিসেবে সেভ করুন</button>
    </div>

    <h1>সাইট মনিটরিং রিপোর্ট</h1>
    <p class="meta">তৈরি হয়েছে: <?= date('Y-m-d H:i') ?> · মোট <?= count($sites) ?>টা সাইট</p>

    <div class="summary">
        <div><div class="num" style="color:#059669"><?= $summary['green'] ?></div>নিরাপদ</div>
        <div><div class="num" style="color:#d97706"><?= $summary['yellow'] ?></div>নজরে রাখুন</div>
        <div><div class="num" style="color:#dc2626"><?= $summary['red'] ?></div>সমস্যা</div>
        <div><div class="num" style="color:#64748b"><?= $summary['unchecked'] ?></div>চেক হয়নি</div>
    </div>

    <table>
        <thead>
            <tr>
                <th>সাইট</th>
                <th>সার্ভার</th>
                <th>ঝুঁকি</th>
                <th>কারণ</th>
                <th>SSL (দিন)</th>
                <th>ডোমেইন (দিন)</th>
                <th>হোস্টিং রিনিউয়াল</th>
                <th>CMS</th>
                <th>ব্যাকআপ</th>
                <th>শেষ চেক</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row): $site = $row['site']; $check = $row['check']; ?>
                <?php $riskKey = $check ? $check['risk_level'] : 'unchecked'; ?>
                <?php $backupInfo = $check ? backup_status_summary($check, $backupWarnDays) : ['label' => '-']; ?>
                <tr class="<?= $riskKey ?>">
                    <td><?= htmlspecialchars($site['name']) ?><br><span style="color:#94a3b8;font-size:11px;"><?= htmlspecialchars($site['url']) ?></span></td>
                    <td><?= htmlspecialchars($site['server_name']) ?></td>
                    <td><?= $check ? htmlspecialchars($riskLabels[$check['risk_level']] ?? $check['risk_level']) : 'চেক হয়নি' ?></td>
                    <td><?= htmlspecialchars($check['risk_reason'] ?? '-') ?></td>
                    <td><?= $check && $check['ssl_days_left'] !== null ? (int) $check['ssl_days_left'] : '-' ?></td>
                    <td><?= $check && $check['domain_days_left'] !== null ? (int) $check['domain_days_left'] : '-' ?></td>
                    <td><?= htmlspecialchars($site['hosting_renewal_date'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($check['cms_detected'] ?? '-') ?> <?= htmlspecialchars($check['cms_version'] ?? '') ?></td>
                    <td><?= htmlspecialchars($backupInfo['label']) ?></td>
                    <td><?= htmlspecialchars($check['checked_at'] ?? '-') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($rows)): ?>
                <tr><td colspan="10">কোনো সাইট নেই।</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>
