<?php

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_once __DIR__ . '/includes/mailer.php';

$siteId = isset($_GET['site_id']) ? (int) $_GET['site_id'] : 0;

if ($siteId > 0) {
    $stmt = get_db()->prepare(sites_select_sql() . ' WHERE sites.id = ?');
    $stmt->execute([$siteId]);
    $site = $stmt->fetch();
    if ($site && (is_admin() || in_array($siteId, assigned_site_ids((int) current_user()['id']), true))) {
        $check = run_site_check($site);
        if ($check['risk_level'] !== 'green') {
            $emoji = $check['risk_level'] === 'red' ? '🔴' : '🟡';
            $message = "{$emoji} <b>{$site['name']}</b> ({$site['url']})\n{$check['risk_reason']}";
            telegram_send($message);
            send_alert_email("⚠️ {$site['name']} — Site Monitor Alert", nl2br($message));
            notify_staff_for_site((int) $siteId, $message, "⚠️ {$site['name']} — Site Monitor Alert", nl2br($message));
        }
    }
}

header('Location: index.php');
exit;
