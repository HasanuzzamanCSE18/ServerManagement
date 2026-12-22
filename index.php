<?php

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/functions.php';

$sites = get_db()->query(sites_select_sql() . ' ORDER BY sites.name ASC')->fetchAll();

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

<div class="mb-6">
    <h1 class="text-2xl font-bold text-slate-900">ড্যাশবোর্ড</h1>
    <p class="text-sm text-slate-500 mt-1">Hostnin, HexaZN, HostGator — সব সার্ভারের সব সাইট এক জায়গায়</p>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
        <div class="flex items-center gap-2 text-sm text-slate-500"><span class="w-2 h-2 rounded-full bg-emerald-500"></span>নিরাপদ</div>
        <div class="text-3xl font-semibold text-slate-900 mt-1"><?= $summary['green'] ?></div>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
        <div class="flex items-center gap-2 text-sm text-slate-500"><span class="w-2 h-2 rounded-full bg-amber-500"></span>নজরে রাখুন</div>
        <div class="text-3xl font-semibold text-slate-900 mt-1"><?= $summary['yellow'] ?></div>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
        <div class="flex items-center gap-2 text-sm text-slate-500"><span class="w-2 h-2 rounded-full bg-red-500"></span>সমস্যা</div>
        <div class="text-3xl font-semibold text-slate-900 mt-1"><?= $summary['red'] ?></div>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
        <div class="flex items-center gap-2 text-sm text-slate-500"><span class="w-2 h-2 rounded-full bg-slate-300"></span>চেক হয়নি এখনো</div>
        <div class="text-3xl font-semibold text-slate-900 mt-1"><?= $summary['unchecked'] ?></div>
    </div>
</div>

<div class="sm:hidden space-y-3 mb-6">
    <?php foreach ($rows as $row): $site = $row['site']; $check = $row['check']; ?>
        <?php
            $color = 'bg-slate-300';
            if ($check) {
                $color = $check['risk_level'] === 'green' ? 'bg-emerald-500' : ($check['risk_level'] === 'yellow' ? 'bg-amber-500' : 'bg-red-500');
            }
        ?>
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
            <div class="flex items-start justify-between gap-2">
                <div class="flex items-start gap-2">
                    <span class="inline-block w-2.5 h-2.5 rounded-full mt-1.5 shrink-0 <?= $color ?>"></span>
                    <div>
                        <a href="<?= htmlspecialchars($site['url']) ?>" target="_blank" class="font-medium text-slate-800">
                            <?= htmlspecialchars($site['name']) ?>
                        </a>
                        <div class="text-sm text-slate-400"><?= htmlspecialchars($site['server_name']) ?></div>
                    </div>
                </div>
                <div class="text-sm text-slate-500 shrink-0"><?= $check ? htmlspecialchars((string)$check['http_status']) : '-' ?></div>
            </div>
            <div class="mt-2 text-sm text-slate-600">
                <?= htmlspecialchars($check['cms_detected'] ?? '-') ?>
                <?php $latestVersion = $check ? cms_latest_version($check) : null; ?>
                <?php if ($check && $check['cms_version']): ?>
                    <span class="<?= ($latestVersion && $latestVersion !== $check['cms_version']) ? 'text-amber-600 font-medium' : '' ?>">
                        <?= htmlspecialchars($check['cms_version']) ?><?= ($latestVersion && $latestVersion !== $check['cms_version']) ? ' → ' . htmlspecialchars($latestVersion) : '' ?>
                    </span>
                <?php endif; ?>
                <?php
                    $updateBits = [];
                    if ($check && !empty($check['wp_core_latest'])) { $updateBits[] = 'Core'; }
                    if ($check && !empty($check['wp_plugin_updates_count'])) { $updateBits[] = $check['wp_plugin_updates_count'] . ' প্লাগিন'; }
                    if ($check && !empty($check['wp_theme_updates_count'])) { $updateBits[] = $check['wp_theme_updates_count'] . ' থিম'; }
                ?>
                <?php if ($updateBits): ?>
                    <div class="text-amber-600 font-medium mt-1">⚠ <?= htmlspecialchars(implode(', ', $updateBits)) ?></div>
                <?php elseif ($check && $check['cms_detected'] === 'WordPress' && !empty($site['api_key']) && $check['wp_plugin_updates_count'] !== null): ?>
                    <div class="text-emerald-600 mt-1">আপ টু ডেট</div>
                <?php elseif ($check && $check['cms_detected'] === 'WordPress'): ?>
                    <div class="text-amber-500 mt-1">mu-plugin বাকি</div>
                <?php endif; ?>
                <?php if ($check): $sec = security_summary($check); ?>
                    <div class="mt-1 <?= $sec['level'] === 'red' ? 'text-red-600 font-medium' : ($sec['level'] === 'yellow' ? 'text-amber-600' : 'text-emerald-600') ?>">🛡 <?= htmlspecialchars($sec['label']) ?></div>
                <?php endif; ?>
            </div>
            <div class="mt-3 flex items-center gap-4 text-sm">
                <a href="site_detail.php?id=<?= $site['id'] ?>" class="text-indigo-600 hover:underline">বিস্তারিত</a>
                <a href="run_check.php?site_id=<?= $site['id'] ?>" class="text-indigo-600 hover:underline">এখনই চেক করুন</a>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (empty($rows)): ?>
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 text-center text-slate-400">কোনো সাইট যোগ করা হয়নি। <a href="sites.php" class="text-indigo-600">এখানে যোগ করুন</a>.</div>
    <?php endif; ?>
</div>

<div class="hidden sm:block bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
    <div class="w-full overflow-x-auto">
    <table class="w-full text-base text-left">
        <thead class="bg-slate-50 text-slate-500 uppercase text-xs tracking-wide">
            <tr>
                <th class="px-2 py-3">স্ট্যাটাস</th>
                <th class="px-2 py-3">সাইট</th>
                <th class="px-2 py-3 hidden xl:table-cell">সার্ভার</th>
                <th class="px-2 py-3">CMS</th>
                <th class="px-2 py-3">আপডেট</th>
                <th class="px-2 py-3 hidden sm:table-cell">HTTP</th>
                <th class="px-2 py-3 hidden xl:table-cell">মেয়াদ (SSL/ডোমেইন)</th>
                <th class="px-2 py-3 hidden 2xl:table-cell">শেষ চেক</th>
                <th class="px-2 py-3 hidden 2xl:table-cell">কারণ</th>
                <th class="px-2 py-3">অ্যাকশন</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($rows as $row): $site = $row['site']; $check = $row['check']; ?>
            <?php
                $color = 'bg-slate-300';
                if ($check) {
                    $color = $check['risk_level'] === 'green' ? 'bg-emerald-500' : ($check['risk_level'] === 'yellow' ? 'bg-amber-500' : 'bg-red-500');
                }
            ?>
            <tr class="hover:bg-slate-50">
                <td class="px-2 py-3"><span class="inline-block w-2.5 h-2.5 rounded-full <?= $color ?>" title="<?= htmlspecialchars($check['risk_reason'] ?? '') ?>"></span></td>
                <td class="px-2 py-3 font-medium">
                    <a href="<?= htmlspecialchars($site['url']) ?>" target="_blank" class="text-slate-800 hover:text-indigo-600">
                        <?= htmlspecialchars($site['name']) ?>
                    </a>
                    <div class="text-sm text-slate-400 xl:hidden"><?= htmlspecialchars($site['server_name']) ?></div>
                    <div class="text-sm text-slate-400 hidden xl:block max-w-[200px] truncate"><?= htmlspecialchars($site['url']) ?></div>
                </td>
                <td class="px-2 py-3 hidden xl:table-cell">
                    <div class="text-slate-700"><?= htmlspecialchars($site['server_name']) ?></div>
                    <div class="text-sm text-slate-400"><?= htmlspecialchars($site['provider']) ?></div>
                </td>
                <td class="px-2 py-3 text-sm">
                    <?= htmlspecialchars($check['cms_detected'] ?? '-') ?>
                    <?php $latestVersion = $check ? cms_latest_version($check) : null; ?>
                    <?php if ($check && $check['cms_version']): ?>
                        <div class="<?= ($latestVersion && $latestVersion !== $check['cms_version']) ? 'text-amber-600 font-medium' : 'text-emerald-600' ?>">
                            <?= htmlspecialchars($check['cms_version']) ?><?= ($latestVersion && $latestVersion !== $check['cms_version']) ? ' → ' . htmlspecialchars($latestVersion) : '' ?>
                        </div>
                    <?php endif; ?>
                </td>
                <td class="px-2 py-3">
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
                        <a href="site_detail.php?id=<?= $site['id'] ?>" class="text-amber-600 text-sm font-medium hover:underline">⚠ <?= htmlspecialchars(implode(', ', $updateBits)) ?></a>
                    <?php elseif ($check && $check['cms_detected'] === 'WordPress' && !empty($site['api_key']) && $check['wp_plugin_updates_count'] !== null): ?>
                        <span class="text-emerald-600 text-sm">আপ টু ডেট</span>
                    <?php elseif ($check && $check['cms_detected'] === 'WordPress' && !empty($site['api_key'])): ?>
                        <span class="text-slate-400 text-sm" title="mu-plugin বসানো হয়েছে কিন্তু এখনো রেসপন্স মেলেনি">যাচাই হচ্ছে...</span>
                    <?php elseif ($check && $check['cms_detected'] === 'WordPress'): ?>
                        <span class="text-amber-500 text-sm" title="mu-plugin এখনো বসানো হয়নি">mu-plugin বাকি</span>
                    <?php else: ?>
                        <span class="text-slate-300 text-sm">-</span>
                    <?php endif; ?>
                    <?php if ($check): $sec = security_summary($check); ?>
                        <div class="text-sm mt-0.5 <?= $sec['level'] === 'red' ? 'text-red-600 font-medium' : ($sec['level'] === 'yellow' ? 'text-amber-600' : 'text-emerald-600') ?>">🛡 <?= htmlspecialchars($sec['label']) ?></div>
                    <?php endif; ?>
                </td>
                <td class="px-2 py-3 hidden sm:table-cell"><?= $check ? htmlspecialchars((string)$check['http_status']) : '-' ?></td>
                <td class="px-2 py-3 hidden xl:table-cell text-sm whitespace-nowrap">
                    <div>SSL: <?= $check && $check['ssl_days_left'] !== null ? (int)$check['ssl_days_left'] . ' দিন' : '-' ?></div>
                    <div>ডোমেইন: <span class="<?= $check && $check['domain_days_left'] !== null && $check['domain_days_left'] <= 30 ? 'text-red-600 font-medium' : '' ?>"><?= $check && $check['domain_days_left'] !== null ? (int)$check['domain_days_left'] . ' দিন' : '-' ?></span></div>
                </td>
                <td class="px-2 py-3 text-slate-500 hidden 2xl:table-cell" title="<?= htmlspecialchars($check['checked_at'] ?? '') ?>"><?= $check ? htmlspecialchars(explode(' ', $check['checked_at'])[0]) : 'কখনো না' ?></td>
                <td class="px-2 py-3 text-slate-600 max-w-xs truncate hidden 2xl:table-cell" title="<?= htmlspecialchars($check['risk_reason'] ?? '') ?>">
                    <?= htmlspecialchars($check['risk_reason'] ?? '-') ?>
                </td>
                <td class="px-2 py-3 space-x-2 whitespace-nowrap">
                    <a href="site_detail.php?id=<?= $site['id'] ?>" class="text-indigo-600 hover:underline">বিস্তারিত</a>
                    <a href="run_check.php?site_id=<?= $site['id'] ?>" class="text-indigo-600 hover:underline" title="এখনই চেক করুন"><span class="2xl:hidden">চেক</span><span class="hidden 2xl:inline">এখনই চেক করুন</span></a>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($rows)): ?>
            <tr><td colspan="10" class="px-4 py-8 text-center text-slate-400">কোনো সাইট যোগ করা হয়নি। <a href="sites.php" class="text-indigo-600">এখানে যোগ করুন</a>.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
