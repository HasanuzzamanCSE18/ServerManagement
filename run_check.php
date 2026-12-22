<?php

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';

$siteId = isset($_GET['site_id']) ? (int) $_GET['site_id'] : 0;

if ($siteId > 0) {
    $stmt = get_db()->prepare(sites_select_sql() . ' WHERE sites.id = ?');
    $stmt->execute([$siteId]);
    $site = $stmt->fetch();
    if ($site) {
        $check = run_site_check($site);
        if ($check['risk_level'] !== 'green') {
            $emoji = $check['risk_level'] === 'red' ? '🔴' : '🟡';
            telegram_send("{$emoji} <b>{$site['name']}</b> ({$site['url']})\n{$check['risk_reason']}");
        }
    }
}

header('Location: index.php');
exit;
