<?php

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/telegram.php';
require_once __DIR__ . '/../includes/mailer.php';

$sites = get_db()->query(sites_select_sql() . ' WHERE sites.is_active = 1')->fetchAll();

$alerts = [];
$repeatHours = (int) get_setting('alert_repeat_hours', '24');

foreach ($sites as $site) {
    try {
        $check = run_site_check($site);
    } catch (Throwable $e) {
        error_log('Check failed for site ' . $site['id'] . ': ' . $e->getMessage());
        continue;
    }

    if ($check['risk_level'] !== 'green') {
        // Only alert when the state just changed (e.g. green -> yellow) or
        // it's been $repeatHours since the last alert for this exact state
        // — otherwise every cron run would re-send the same alert.
        if (should_send_risk_alert($site, $check['risk_level'], $repeatHours)) {
            $emoji = $check['risk_level'] === 'red' ? '🔴' : '🟡';
            $siteAlert = "{$emoji} <b>{$site['name']}</b> ({$site['url']})\n{$check['risk_reason']}";
            $alerts[] = $siteAlert;
            mark_risk_alert_sent((int) $site['id'], $check['risk_level']);
            notify_staff_for_site(
                (int) $site['id'],
                "⚠️ Site Monitor Alert\n\n{$siteAlert}",
                "⚠️ {$site['name']} — Site Monitor Alert",
                nl2br($siteAlert)
            );
        }
    } else {
        clear_risk_alert_state((int) $site['id']);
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
    if ($daysLeft <= $hostingWarnDays && should_send_renewal_alert($site, $repeatHours)) {
        $renewalAlert = "🏷 <b>{$site['name']}</b> ({$site['url']})\nহোস্টিং রিনিউয়াল {$daysLeft} দিনের মধ্যে ({$site['hosting_renewal_date']})";
        $alerts[] = $renewalAlert;
        mark_renewal_alert_sent((int) $site['id']);
        notify_staff_for_site(
            (int) $site['id'],
            "⚠️ Site Monitor Alert\n\n{$renewalAlert}",
            "🏷 {$site['name']} — হোস্টিং রিনিউয়াল",
            nl2br($renewalAlert)
        );
    }
}

if (!empty($alerts)) {
    $message = "⚠️ Site Monitor Alert\n\n" . implode("\n\n", $alerts);
    telegram_send($message);
    send_alert_email('⚠️ Site Monitor Alert', nl2br($message));
}

// Marks this run as having completed — the dashboard's cron health badge
// reads this to warn if the scheduled check ever silently stops running.
set_setting('last_check_run_at', date('Y-m-d H:i:s'));
set_setting('last_check_sites_count', (string) count($sites));
