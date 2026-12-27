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

$rows = [];
$summary = ['green' => 0, 'yellow' => 0, 'red' => 0, 'unchecked' => 0];
$serverOptions = []; // id => name, for the filter dropdown

$checksBySite = latest_checks_for_sites(array_map(fn($s) => (int) $s['id'], $sites));

foreach ($sites as $site) {
    $check = $checksBySite[(int) $site['id']] ?? null;
    $rows[] = ['site' => $site, 'check' => $check];
    if (!$check) {
        $summary['unchecked']++;
    } else {
        $summary[$check['risk_level']]++;
    }
    $serverOptions[$site['server_id']] = $site['server_name'];
}
asort($serverOptions);

$domainTypeLabels = ['main' => 'মূল ডোমেইন', 'addon' => 'অ্যাডঅন', 'sub' => 'সাবডোমেইন', 'parked' => 'পার্কড'];
$cronHealth = cron_health_status();

require __DIR__ . '/includes/layout_top.php';
?>

<div class="mb-6 flex items-start justify-between flex-wrap gap-3">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">ড্যাশবোর্ড</h1>
        <p class="text-sm text-slate-500 mt-1">Hostnin, HexaZN, HostGator — সব সার্ভারের সব সাইট এক জায়গায়</p>
    </div>
    <div class="flex items-center gap-2 flex-wrap">
        <a href="bulk_recheck.php" class="bg-indigo-600 text-white rounded-lg px-4 py-2 text-sm font-medium hover:bg-indigo-700 whitespace-nowrap">🔄 সব সাইট রিচেক করুন</a>
        <a href="export_csv.php" class="bg-white border border-slate-300 text-slate-700 rounded-lg px-4 py-2 text-sm font-medium hover:bg-slate-50 whitespace-nowrap">📊 CSV এক্সপোর্ট</a>
        <a href="export_print.php" target="_blank" class="bg-white border border-slate-300 text-slate-700 rounded-lg px-4 py-2 text-sm font-medium hover:bg-slate-50 whitespace-nowrap">🖨️ PDF/প্রিন্ট রিপোর্ট</a>
    </div>
</div>

<?php if ($cronHealth['stale']): ?>
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl p-3 mb-6 flex items-center gap-2">
        <span>⚠️</span>
        <span>
            সাইট চেক করার cron ঠিকমতো চলছে বলে মনে হচ্ছে না —
            <?= $cronHealth['last_at'] !== null
                    ? 'শেষবার চলেছে ' . $cronHealth['minutes_ago'] . ' মিনিট আগে'
                    : 'এখনো একবারও চলেনি' ?>,
            অথচ প্রতি <?= $cronHealth['interval_minutes'] ?> মিনিটে চলার কথা। Windows Task Scheduler আর <code>cron/logs/cron.log</code> চেক করুন।
        </span>
    </div>
<?php else: ?>
    <p class="text-sm text-slate-400 mb-6">✅ সাইট চেক cron ঠিকমতো চলছে — শেষবার চলেছে <?= $cronHealth['minutes_ago'] ?> মিনিট আগে<?= $cronHealth['sites_checked'] !== null ? " ({$cronHealth['sites_checked']}টা সাইট)" : '' ?>।</p>
<?php endif; ?>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <button type="button" class="summary-card text-left bg-white rounded-xl shadow-sm border border-slate-200 p-4 hover:border-emerald-300" data-risk="green">
        <div class="flex items-center gap-2 text-sm text-slate-500"><span class="w-2 h-2 rounded-full bg-emerald-500"></span>নিরাপদ</div>
        <div class="text-3xl font-semibold text-slate-900 mt-1"><?= $summary['green'] ?></div>
    </button>
    <button type="button" class="summary-card text-left bg-white rounded-xl shadow-sm border border-slate-200 p-4 hover:border-amber-300" data-risk="yellow">
        <div class="flex items-center gap-2 text-sm text-slate-500"><span class="w-2 h-2 rounded-full bg-amber-500"></span>নজরে রাখুন</div>
        <div class="text-3xl font-semibold text-slate-900 mt-1"><?= $summary['yellow'] ?></div>
    </button>
    <button type="button" class="summary-card text-left bg-white rounded-xl shadow-sm border border-slate-200 p-4 hover:border-red-300" data-risk="red">
        <div class="flex items-center gap-2 text-sm text-slate-500"><span class="w-2 h-2 rounded-full bg-red-500"></span>সমস্যা</div>
        <div class="text-3xl font-semibold text-slate-900 mt-1"><?= $summary['red'] ?></div>
    </button>
    <button type="button" class="summary-card text-left bg-white rounded-xl shadow-sm border border-slate-200 p-4 hover:border-slate-400" data-risk="unchecked">
        <div class="flex items-center gap-2 text-sm text-slate-500"><span class="w-2 h-2 rounded-full bg-slate-300"></span>চেক হয়নি এখনো</div>
        <div class="text-3xl font-semibold text-slate-900 mt-1"><?= $summary['unchecked'] ?></div>
    </button>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-3 mb-6 flex flex-wrap items-center gap-2" id="filter-bar">
    <input type="search" id="filter-search" placeholder="🔍 সাইটের নাম বা ডোমেইন খুঁজুন..." class="border rounded-lg px-3 py-1.5 text-sm w-full sm:w-64">
    <span class="text-sm text-slate-500">ফিল্টার:</span>
    <select id="filter-server" class="border rounded-lg px-2 py-1.5 text-sm">
        <option value="">সব সার্ভার</option>
        <?php foreach ($serverOptions as $sid => $sname): ?>
            <option value="<?= $sid ?>"><?= htmlspecialchars($sname) ?></option>
        <?php endforeach; ?>
    </select>
    <select id="filter-panel" class="border rounded-lg px-2 py-1.5 text-sm">
        <option value="">সব প্যানেল</option>
        <option value="cpanel">cPanel</option>
        <option value="plesk">Plesk</option>
    </select>
    <select id="filter-domain-type" class="border rounded-lg px-2 py-1.5 text-sm">
        <option value="">সব ডোমেইন টাইপ</option>
        <?php foreach ($domainTypeLabels as $val => $label): ?>
            <option value="<?= $val ?>"><?= $label ?></option>
        <?php endforeach; ?>
    </select>
    <select id="filter-risk" class="border rounded-lg px-2 py-1.5 text-sm">
        <option value="">সব ঝুঁকি স্তর</option>
        <option value="red">শুধু সমস্যা (লাল)</option>
        <option value="yellow">শুধু নজরে রাখুন (হলুদ)</option>
        <option value="green">শুধু নিরাপদ</option>
        <option value="unchecked">চেক হয়নি</option>
    </select>
    <select id="page-size" class="border rounded-lg px-2 py-1.5 text-sm">
        <option value="10">১০টা/পেজ</option>
        <option value="20" selected>২০টা/পেজ</option>
        <option value="50">৫০টা/পেজ</option>
        <option value="100">১০০টা/পেজ</option>
        <option value="all">সবগুলো</option>
    </select>
    <button type="button" id="filter-reset" class="text-sm text-slate-500 hover:underline">রিসেট</button>
    <span id="filter-count" class="text-sm text-slate-400 ml-auto"></span>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 px-3 py-2 mb-6 flex items-center justify-center gap-4" id="pagination-bar">
    <button type="button" id="page-prev" class="text-sm text-indigo-600 hover:underline disabled:text-slate-300 disabled:no-underline" disabled>← আগের পেজ</button>
    <span id="page-info" class="text-sm text-slate-500"></span>
    <button type="button" id="page-next" class="text-sm text-indigo-600 hover:underline disabled:text-slate-300 disabled:no-underline">পরের পেজ →</button>
</div>

<div class="sm:hidden space-y-3 mb-6" id="mobile-list">
    <?php foreach ($rows as $row): $site = $row['site']; $check = $row['check']; ?>
        <?php
            $color = 'bg-slate-300';
            $riskKey = 'unchecked';
            if ($check) {
                $color = $check['risk_level'] === 'green' ? 'bg-emerald-500' : ($check['risk_level'] === 'yellow' ? 'bg-amber-500' : 'bg-red-500');
                $riskKey = $check['risk_level'];
            }
        ?>
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 filter-row" data-server="<?= $site['server_id'] ?>" data-panel="<?= htmlspecialchars($site['panel_type'] ?? 'cpanel') ?>" data-domain-type="<?= htmlspecialchars($site['domain_type'] ?? '') ?>" data-risk="<?= $riskKey ?>" data-search="<?= htmlspecialchars(mb_strtolower($site['name'] . ' ' . $site['url'] . ' ' . $site['server_name'])) ?>">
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
        <tbody class="divide-y divide-slate-100" id="desktop-rows">
        <?php foreach ($rows as $row): $site = $row['site']; $check = $row['check']; ?>
            <?php
                $color = 'bg-slate-300';
                $riskKey = 'unchecked';
                if ($check) {
                    $color = $check['risk_level'] === 'green' ? 'bg-emerald-500' : ($check['risk_level'] === 'yellow' ? 'bg-amber-500' : 'bg-red-500');
                    $riskKey = $check['risk_level'];
                }
            ?>
            <tr class="hover:bg-slate-50 filter-row" data-server="<?= $site['server_id'] ?>" data-panel="<?= htmlspecialchars($site['panel_type'] ?? 'cpanel') ?>" data-domain-type="<?= htmlspecialchars($site['domain_type'] ?? '') ?>" data-risk="<?= $riskKey ?>" data-search="<?= htmlspecialchars(mb_strtolower($site['name'] . ' ' . $site['url'] . ' ' . $site['server_name'])) ?>">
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

<script>
(function () {
    const searchInput = document.getElementById('filter-search');
    const serverSel = document.getElementById('filter-server');
    const panelSel = document.getElementById('filter-panel');
    const domainTypeSel = document.getElementById('filter-domain-type');
    const riskSel = document.getElementById('filter-risk');
    const pageSizeSel = document.getElementById('page-size');
    const resetBtn = document.getElementById('filter-reset');
    const countEl = document.getElementById('filter-count');
    const prevBtn = document.getElementById('page-prev');
    const nextBtn = document.getElementById('page-next');
    const pageInfoEl = document.getElementById('page-info');
    // Mobile cards and desktop table rows render the same $rows in the same
    // order, so the same match/page-window logic applies to both in lockstep.
    const mobileRows = document.querySelectorAll('#mobile-list .filter-row');
    const desktopRows = document.querySelectorAll('#desktop-rows .filter-row');
    const summaryCards = document.querySelectorAll('.summary-card');

    let currentPage = 1;

    function matchesFilters(row, search, server, panel, domainType, risk) {
        return (!search || row.dataset.search.includes(search))
            && (!server || row.dataset.server === server)
            && (!panel || row.dataset.panel === panel)
            && (!domainType || row.dataset.domainType === domainType)
            && (!risk || row.dataset.risk === risk);
    }

    function renderGroup(nodeList, search, server, panel, domainType, risk, pageSize, pageStart, pageEnd) {
        let matchedIndex = 0;
        nodeList.forEach(function (row) {
            if (!matchesFilters(row, search, server, panel, domainType, risk)) {
                row.style.display = 'none';
                return;
            }
            const withinPage = pageSize === Infinity || (matchedIndex >= pageStart && matchedIndex < pageEnd);
            row.style.display = withinPage ? '' : 'none';
            matchedIndex++;
        });
        return matchedIndex;
    }

    function render() {
        const search = searchInput.value.trim().toLowerCase();
        const server = serverSel.value;
        const panel = panelSel.value;
        const domainType = domainTypeSel.value;
        const risk = riskSel.value;
        const pageSize = pageSizeSel.value === 'all' ? Infinity : parseInt(pageSizeSel.value, 10);

        // Count matches first (mobile/desktop are identical in count) so the
        // current page can be clamped before either group is rendered.
        let totalMatched = 0;
        mobileRows.forEach(function (row) {
            if (matchesFilters(row, search, server, panel, domainType, risk)) totalMatched++;
        });

        const totalPages = pageSize === Infinity ? 1 : Math.max(1, Math.ceil(totalMatched / pageSize));
        if (currentPage > totalPages) currentPage = totalPages;
        if (currentPage < 1) currentPage = 1;

        const pageStart = (currentPage - 1) * pageSize;
        const pageEnd = currentPage * pageSize;

        renderGroup(mobileRows, search, server, panel, domainType, risk, pageSize, pageStart, pageEnd);
        renderGroup(desktopRows, search, server, panel, domainType, risk, pageSize, pageStart, pageEnd);

        countEl.textContent = totalMatched + ' / ' + mobileRows.length + 'টা সাইট পাওয়া গেছে';
        pageInfoEl.textContent = pageSize === Infinity ? '' : ('পেজ ' + currentPage + ' / ' + totalPages);
        prevBtn.disabled = currentPage <= 1;
        nextBtn.disabled = currentPage >= totalPages;
    }

    searchInput.addEventListener('input', function () {
        currentPage = 1;
        render();
    });

    [serverSel, panelSel, domainTypeSel, riskSel, pageSizeSel].forEach(function (el) {
        el.addEventListener('change', function () {
            currentPage = 1;
            render();
        });
    });

    resetBtn.addEventListener('click', function () {
        searchInput.value = '';
        serverSel.value = '';
        panelSel.value = '';
        domainTypeSel.value = '';
        riskSel.value = '';
        currentPage = 1;
        render();
    });

    summaryCards.forEach(function (card) {
        card.addEventListener('click', function () {
            riskSel.value = riskSel.value === card.dataset.risk ? '' : card.dataset.risk;
            currentPage = 1;
            render();
        });
    });

    prevBtn.addEventListener('click', function () {
        currentPage--;
        render();
    });
    nextBtn.addEventListener('click', function () {
        currentPage++;
        render();
    });

    render();
})();
</script>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
