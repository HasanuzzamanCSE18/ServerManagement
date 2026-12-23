<?php

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/telegram.php';
require_once __DIR__ . '/../includes/mailer.php';

$sites = get_db()->query(sites_select_sql() . ' WHERE sites.is_active = 1')->fetchAll();

$alerts = [];

foreach ($sites as $site) {
    try {
        $check = run_site_check($site);
    } catch (Throwable $e) {
        error_log('Check failed for site ' . $site['id'] . ': ' . $e->getMessage());
        continue;
    }

    if ($check['risk_level'] !== 'green') {
        $emoji = $check['risk_level'] === 'red' ? '🔴' : '🟡';
        $alerts[] = "{$emoji} <b>{$site['name']}</b> ({$site['url']})\n{$check['risk_reason']}";
    }

    echo "[{$site['name']}] status={$check['http_status']} risk={$check['risk_level']} reason={$check['risk_reason']}\n";

    sleep(2); // spread requests out between sites, same reason as the delay inside check_exposed_paths()
}

$hostingWarnDays = (int) get_setting('hosting_renewal_warn_days', '14');
foreach ($sites as $site) {
    if (empty($site['hosting_renewal_date'])) {
        continue;
    }
    $daysLeft = (int) floor((strtotime($site['hosting_renewal_date']) - time()) / 86400);
    if ($daysLeft <= $hostingWarnDays) {
        $alerts[] = "🏷 <b>{$site['name']}</b> ({$site['url']})\nহোস্টিং রিনিউয়াল {$daysLeft} দিনের মধ্যে ({$site['hosting_renewal_date']})";
    }
}

if (!empty($alerts)) {
    $message = "⚠️ Site Monitor Alert\n\n" . implode("\n\n", $alerts);
    telegram_send($message);
    send_alert_email('⚠️ Site Monitor Alert', nl2br($message));
}
