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

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="sites_' . date('Y-m-d') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel renders Bengali text correctly

fputcsv($out, [
    'সাইট', 'URL', 'সার্ভার', 'প্রোভাইডার', 'প্যানেল', 'ঝুঁকি স্তর', 'ঝুঁকির কারণ',
    'HTTP স্ট্যাটাস', 'আপটাইম (৭ দিন %)', 'SSL মেয়াদ বাকি (দিন)', 'ডোমেইন মেয়াদ বাকি (দিন)',
    'হোস্টিং রিনিউয়াল', 'CMS', 'CMS ভার্সন', 'ব্যাকআপ স্ট্যাটাস', 'শেষ চেক',
]);

$siteIds = array_map(fn($s) => (int) $s['id'], $sites);
$checksBySite = latest_checks_for_sites($siteIds);
$uptimeBySite = uptime_percents_for_sites($siteIds, 7);

foreach ($sites as $site) {
    $check = $checksBySite[(int) $site['id']] ?? null;
    $uptime7 = $uptimeBySite[(int) $site['id']] ?? null;
    $backupInfo = $check ? backup_status_summary($check, $backupWarnDays) : ['label' => '-'];

    fputcsv($out, [
        $site['name'],
        $site['url'],
        $site['server_name'],
        $site['provider'],
        ($site['panel_type'] ?? 'cpanel') === 'plesk' ? 'Plesk' : 'cPanel',
        $check ? ($riskLabels[$check['risk_level']] ?? $check['risk_level']) : 'চেক হয়নি',
        $check['risk_reason'] ?? '-',
        $check['http_status'] ?? '-',
        $uptime7 !== null ? $uptime7 : '-',
        $check['ssl_days_left'] ?? '-',
        $check['domain_days_left'] ?? '-',
        $site['hosting_renewal_date'] ?? '-',
        $check['cms_detected'] ?? '-',
        $check['cms_version'] ?? '-',
        $backupInfo['label'],
        $check['checked_at'] ?? '-',
    ]);
}

fclose($out);

log_activity('export_csv', count($sites) . 'টা সাইট CSV এক্সপোর্ট করা হয়েছে।');
exit;
