<?php

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_once __DIR__ . '/includes/mailer.php';

// Admins recheck every active site; staff only the ones they're assigned to
// — same scoping rule as the dashboard and site_detail.php.
$sql = sites_select_sql() . ' WHERE sites.is_active = 1';
if (!is_admin()) {
    $allowedSiteIds = assigned_site_ids((int) current_user()['id']);
    if (empty($allowedSiteIds)) {
        $sites = [];
    } else {
        $placeholders = implode(',', array_fill(0, count($allowedSiteIds), '?'));
        $stmt = get_db()->prepare($sql . " AND sites.id IN ({$placeholders})");
        $stmt->execute($allowedSiteIds);
        $sites = $stmt->fetchAll();
    }
} else {
    $sites = get_db()->query($sql)->fetchAll();
}

$isRunning = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isRunning) {
    verify_csrf();
}

require __DIR__ . '/includes/layout_top.php';
?>

<div class="max-w-3xl">
    <h1 class="text-2xl font-bold text-slate-900 mb-2">সব সাইট রিচেক</h1>

    <?php if (!$isRunning): ?>
        <?php if (empty($sites)): ?>
            <p class="text-slate-500">রিচেক করার মতো কোনো সাইট নেই।</p>
        <?php else: ?>
            <p class="text-slate-600 mb-4">
                এই মুহূর্তে <b><?= count($sites) ?>টা</b> সাইট রিচেক হবে। প্রতিটা সাইটের জন্য আলাদা করে HTTP/SSL/CMS/সিকিউরিটি/ব্যাকআপ চেক চালানো হবে,
                তাই <b><?= count($sites) ?>টা সাইটে প্রায় <?= max(1, (int) round(count($sites) * 3 / 60)) ?> মিনিটের মতো সময় লাগতে পারে</b> — এই পেজ বন্ধ করবেন না, শেষ না হওয়া পর্যন্ত অপেক্ষা করুন।
                শুধু ঝুঁকিপূর্ণ (নতুন/পুনরাবৃত্ত) অবস্থার জন্যই অ্যালার্ট পাঠানো হবে, আগের মতোই।
            </p>
            <form method="post">
                <?= csrf_field() ?>
                <button class="bg-indigo-600 text-white rounded-lg px-5 py-2.5 text-sm font-medium hover:bg-indigo-700">এখনই সব রিচেক শুরু করুন</button>
                <a href="index.php" class="ml-3 text-sm text-slate-500 hover:underline">বাতিল করে ড্যাশবোর্ডে ফিরে যান</a>
            </form>
        <?php endif; ?>
    <?php else: ?>
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 font-mono text-sm leading-relaxed" style="white-space: pre-wrap;">
<?php
// Stream progress to the browser as each site finishes, instead of leaving
// a blank page for several minutes — and lift the default execution-time
// limit, since checking 50+ sites one by one can take well past it (we've
// hit "Maximum execution time of 120 seconds exceeded" here before).
set_time_limit(0);
while (ob_get_level() > 0) {
    ob_end_flush();
}
ob_implicit_flush(true);

$repeatHours = (int) get_setting('alert_repeat_hours', '24');
$counts = ['green' => 0, 'yellow' => 0, 'red' => 0, 'failed' => 0];
$globalAlerts = [];

foreach ($sites as $site) {
    try {
        $check = run_site_check($site);
    } catch (Throwable $e) {
        $counts['failed']++;
        echo htmlspecialchars("✗ {$site['name']}: চেক ব্যর্থ হয়েছে ({$e->getMessage()})") . "\n";
        continue;
    }

    $counts[$check['risk_level']]++;
    $icon = ['green' => '🟢', 'yellow' => '🟡', 'red' => '🔴'][$check['risk_level']];
    echo htmlspecialchars("{$icon} {$site['name']}: {$check['risk_reason']}") . "\n";

    if ($check['risk_level'] !== 'green') {
        if (should_send_risk_alert($site, $check['risk_level'], $repeatHours)) {
            $emoji = $check['risk_level'] === 'red' ? '🔴' : '🟡';
            $siteAlert = "{$emoji} <b>{$site['name']}</b> ({$site['url']})\n{$check['risk_reason']}";
            $globalAlerts[] = $siteAlert;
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

    sleep(2); // spread requests out between sites, same reason as cron/check_sites.php
}

if (!empty($globalAlerts)) {
    $message = "⚠️ Site Monitor Alert (বাল্ক রিচেক)\n\n" . implode("\n\n", $globalAlerts);
    telegram_send($message);
    send_alert_email('⚠️ Site Monitor Alert (বাল্ক রিচেক)', nl2br($message));
}

log_activity('bulk_recheck', count($sites) . "টা সাইট বাল্ক রিচেক করা হয়েছে (🟢{$counts['green']} 🟡{$counts['yellow']} 🔴{$counts['red']}" . ($counts['failed'] ? " ✗{$counts['failed']}" : '') . ')।');
?>
        </div>
        <div class="mt-4 bg-emerald-50 text-emerald-700 text-sm p-3 rounded-lg">
            শেষ হয়েছে — 🟢 <?= $counts['green'] ?>টা নিরাপদ, 🟡 <?= $counts['yellow'] ?>টা নজরে রাখার মতো, 🔴 <?= $counts['red'] ?>টা সমস্যাযুক্ত<?= $counts['failed'] ? ", ✗ {$counts['failed']}টা চেক ব্যর্থ" : '' ?>।
        </div>
        <a href="index.php" class="inline-block mt-4 text-sm text-indigo-600 hover:underline">ড্যাশবোর্ডে ফিরে যান →</a>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
