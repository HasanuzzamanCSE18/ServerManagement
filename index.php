<?php

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/functions.php';

$sites = get_db()->query('SELECT * FROM sites ORDER BY name ASC')->fetchAll();

$rows = [];
$summary = ['green' => 0, 'yellow' => 0, 'red' => 0, 'unchecked' => 0];

foreach ($sites as $site) {
    $check = latest_check_for_site((int) $site['id']);
    $rows[] = ['site' => $site, 'check' => $check];
    if (!$check) {
        $summary['unchecked']++;
    } else {
        $summary[$check['risk_level']]++;
    }
}

require __DIR__ . '/includes/layout_top.php';
?>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-lg shadow p-4 border-l-4 border-emerald-500">
        <div class="text-sm text-gray-500">নিরাপদ (Green)</div>
        <div class="text-2xl font-bold text-emerald-600"><?= $summary['green'] ?></div>
    </div>
    <div class="bg-white rounded-lg shadow p-4 border-l-4 border-amber-500">
        <div class="text-sm text-gray-500">নজরে রাখুন (Yellow)</div>
        <div class="text-2xl font-bold text-amber-600"><?= $summary['yellow'] ?></div>
    </div>
    <div class="bg-white rounded-lg shadow p-4 border-l-4 border-red-500">
        <div class="text-sm text-gray-500">সমস্যা (Red)</div>
        <div class="text-2xl font-bold text-red-600"><?= $summary['red'] ?></div>
    </div>
    <div class="bg-white rounded-lg shadow p-4 border-l-4 border-gray-400">
        <div class="text-sm text-gray-500">চেক হয়নি এখনো</div>
        <div class="text-2xl font-bold text-gray-600"><?= $summary['unchecked'] ?></div>
    </div>
</div>

<div class="bg-white rounded-lg shadow overflow-hidden">
    <table class="w-full text-sm text-left">
        <thead class="bg-slate-100 text-slate-600 uppercase text-xs">
            <tr>
                <th class="px-4 py-3">স্ট্যাটাস</th>
                <th class="px-4 py-3">সাইট</th>
                <th class="px-4 py-3">প্রোভাইডার</th>
                <th class="px-4 py-3">CMS</th>
                <th class="px-4 py-3">আপডেট</th>
                <th class="px-4 py-3">HTTP</th>
                <th class="px-4 py-3">SSL বাকি দিন</th>
                <th class="px-4 py-3">ডোমেইন বাকি দিন</th>
                <th class="px-4 py-3">শেষ চেক</th>
                <th class="px-4 py-3">কারণ</th>
                <th class="px-4 py-3">অ্যাকশন</th>
            </tr>
        </thead>
        <tbody class="divide-y">
        <?php foreach ($rows as $row): $site = $row['site']; $check = $row['check']; ?>
            <?php
                $color = 'bg-gray-300';
                if ($check) {
                    $color = $check['risk_level'] === 'green' ? 'bg-emerald-500' : ($check['risk_level'] === 'yellow' ? 'bg-amber-500' : 'bg-red-500');
                }
            ?>
            <tr class="hover:bg-slate-50">
                <td class="px-4 py-3"><span class="inline-block w-3 h-3 rounded-full <?= $color ?>"></span></td>
                <td class="px-4 py-3 font-medium">
                    <a href="<?= htmlspecialchars($site['url']) ?>" target="_blank" class="text-slate-800 hover:text-sky-600">
                        <?= htmlspecialchars($site['name']) ?>
                    </a>
                    <div class="text-xs text-gray-400"><?= htmlspecialchars($site['url']) ?></div>
                </td>
                <td class="px-4 py-3"><?= htmlspecialchars($site['provider']) ?></td>
                <td class="px-4 py-3">
                    <?= htmlspecialchars($check['cms_detected'] ?? '-') ?>
                    <?= $check && $check['cms_version'] ? ' v' . htmlspecialchars($check['cms_version']) : '' ?>
                </td>
                <td class="px-4 py-3">
                    <?php
                        $updateBits = [];
                        if ($check && !empty($check['wp_core_latest'])) {
                            $updateBits[] = 'Core';
                        }
                        if ($check && !empty($check['wp_plugin_updates_count'])) {
                            $updateBits[] = $check['wp_plugin_updates_count'] . ' প্লাগিন';
                        }
                        if ($check && !empty($check['wp_theme_updates_count'])) {
                            $updateBits[] = $check['wp_theme_updates_count'] . ' থিম';
                        }
                    ?>
                    <?php if ($updateBits): ?>
                        <a href="site_detail.php?id=<?= $site['id'] ?>" class="text-amber-600 text-xs font-medium hover:underline">⚠ <?= htmlspecialchars(implode(', ', $updateBits)) ?></a>
                    <?php elseif ($check && $check['cms_detected'] === 'WordPress' && !empty($site['api_key']) && $check['wp_plugin_updates_count'] !== null): ?>
                        <span class="text-emerald-600 text-xs">আপ টু ডেট</span>
                    <?php elseif ($check && $check['cms_detected'] === 'WordPress' && !empty($site['api_key'])): ?>
                        <span class="text-gray-400 text-xs" title="mu-plugin বসানো হয়েছে কিন্তু এখনো রেসপন্স মেলেনি">যাচাই হচ্ছে...</span>
                    <?php elseif ($check && $check['cms_detected'] === 'WordPress'): ?>
                        <span class="text-amber-500 text-xs" title="mu-plugin এখনো বসানো হয়নি">mu-plugin বাকি</span>
                    <?php else: ?>
                        <span class="text-gray-300 text-xs">-</span>
                    <?php endif; ?>
                </td>
                <td class="px-4 py-3"><?= $check ? htmlspecialchars((string)$check['http_status']) : '-' ?></td>
                <td class="px-4 py-3">
                    <?php if ($check && $check['ssl_days_left'] !== null): ?>
                        <?= (int)$check['ssl_days_left'] ?> দিন
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </td>
                <td class="px-4 py-3">
                    <?php if ($check && $check['domain_days_left'] !== null): ?>
                        <span class="<?= $check['domain_days_left'] <= 30 ? 'text-red-600 font-medium' : '' ?>"><?= (int)$check['domain_days_left'] ?> দিন</span>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </td>
                <td class="px-4 py-3 text-gray-500"><?= $check ? htmlspecialchars($check['checked_at']) : 'কখনো না' ?></td>
                <td class="px-4 py-3 text-gray-600 max-w-xs truncate" title="<?= htmlspecialchars($check['risk_reason'] ?? '') ?>">
                    <?= htmlspecialchars($check['risk_reason'] ?? '-') ?>
                </td>
                <td class="px-4 py-3 space-x-2">
                    <a href="site_detail.php?id=<?= $site['id'] ?>" class="text-sky-600 hover:underline">বিস্তারিত</a>
                    <a href="run_check.php?site_id=<?= $site['id'] ?>" class="text-sky-600 hover:underline">এখনই চেক করুন</a>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
            <tr><td colspan="11" class="px-4 py-6 text-center text-gray-400">কোনো সাইট যোগ করা হয়নি। <a href="sites.php" class="text-sky-600">এখানে যোগ করুন</a>.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
