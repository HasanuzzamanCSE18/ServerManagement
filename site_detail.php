<?php

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/functions.php';

$siteId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$stmt = get_db()->prepare(sites_select_sql() . ' WHERE sites.id = ?');
$stmt->execute([$siteId]);
$site = $stmt->fetch();

if (!$site) {
    header('Location: index.php');
    exit;
}

if (!is_admin() && !in_array($siteId, assigned_site_ids((int) current_user()['id']), true)) {
    header('Location: index.php');
    exit;
}

// Payment history is financial data — only admins may log or view it, and
// only admins can trigger these actions regardless of what a POST claims.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_admin()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'log_payment') {
        $amount = trim($_POST['amount'] ?? '');
        $currency = trim($_POST['currency'] ?? '') ?: ($site['hosting_cost_currency'] ?? 'BDT');
        $paidAt = trim($_POST['paid_at'] ?? '') ?: date('Y-m-d');
        $note = trim($_POST['note'] ?? '');

        if ($amount !== '' && is_numeric($amount)) {
            get_db()->prepare('INSERT INTO site_payments (site_id, amount, currency, paid_at, note, created_by) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$siteId, $amount, $currency, $paidAt, $note !== '' ? $note : null, (int) current_user()['id']]);
            log_activity('log_payment', "সাইট #{$siteId}-এর জন্য {$amount} {$currency} পেমেন্ট লগ করা হয়েছে।", 'site', $siteId);
        }
        header('Location: site_detail.php?id=' . $siteId . '#payments');
        exit;
    } elseif ($action === 'delete_payment') {
        $paymentId = (int) ($_POST['payment_id'] ?? 0);
        get_db()->prepare('DELETE FROM site_payments WHERE id = ? AND site_id = ?')->execute([$paymentId, $siteId]);
        log_activity('delete_payment', "সাইট #{$siteId}-এর একটা পেমেন্ট এন্ট্রি মুছে ফেলা হয়েছে।", 'site', $siteId);
        header('Location: site_detail.php?id=' . $siteId . '#payments');
        exit;
    }
}

$payments = [];
if (is_admin()) {
    $paymentsStmt = get_db()->prepare(
        'SELECT sp.*, u.username FROM site_payments sp LEFT JOIN users u ON u.id = sp.created_by
         WHERE sp.site_id = ? ORDER BY sp.paid_at DESC, sp.id DESC'
    );
    $paymentsStmt->execute([$siteId]);
    $payments = $paymentsStmt->fetchAll();
}

$check = latest_check_for_site($siteId);
$details = ($check && $check['wp_details_json']) ? json_decode($check['wp_details_json'], true) : null;
$history = check_history_for_site($siteId, 30);
$uptime7 = uptime_percent_for_site($siteId, 7);
$uptime30 = uptime_percent_for_site($siteId, 30);
$missingHeaders = ($check && $check['security_headers_missing']) ? json_decode($check['security_headers_missing'], true) : [];
$exposedPaths = ($check && $check['exposed_paths_json']) ? json_decode($check['exposed_paths_json'], true) : [];
$openPorts = ($check && $check['open_ports_json']) ? json_decode($check['open_ports_json'], true) : [];
$coreIntegrity = ($check && $check['wp_core_integrity_json']) ? json_decode($check['wp_core_integrity_json'], true) : null;

require __DIR__ . '/includes/layout_top.php';
?>

<div class="mb-4">
    <a href="index.php" class="text-sm text-indigo-600 hover:underline">← ড্যাশবোর্ডে ফিরে যান</a>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="font-semibold text-lg text-slate-900"><?= htmlspecialchars($site['name']) ?></h2>
            <p class="text-sm text-slate-500"><?= htmlspecialchars($site['url']) ?></p>
            <p class="text-sm text-slate-400 mt-0.5"><?= htmlspecialchars($site['server_name']) ?> · <?= htmlspecialchars($site['provider']) ?></p>
        </div>
        <?php if ($check): ?>
            <span class="text-sm px-3 py-1 rounded-full <?= $check['risk_level'] === 'green' ? 'bg-emerald-100 text-emerald-700' : ($check['risk_level'] === 'yellow' ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700') ?>">
                <?= htmlspecialchars($check['risk_reason']) ?>
            </span>
        <?php endif; ?>
    </div>

    <?php if (!$check): ?>
        <p class="text-slate-400 mt-4">এখনো কোনো চেক হয়নি।</p>
    <?php else: ?>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-5 text-sm">
            <div>
                <div class="text-sm text-slate-400">আপটাইম (৭ দিন)</div>
                <div class="text-base font-semibold text-slate-800"><?= $uptime7 !== null ? $uptime7 . '%' : '-' ?></div>
            </div>
            <div>
                <div class="text-sm text-slate-400">আপটাইম (৩০ দিন)</div>
                <div class="text-base font-semibold text-slate-800"><?= $uptime30 !== null ? $uptime30 . '%' : '-' ?></div>
            </div>
            <div>
                <div class="text-sm text-slate-400">SSL এক্সপায়ার</div>
                <div class="text-base font-semibold text-slate-800"><?= htmlspecialchars($check['ssl_expires_at'] ?? '-') ?> <?= $check['ssl_days_left'] !== null ? '(' . (int)$check['ssl_days_left'] . ' দিন)' : '' ?></div>
            </div>
            <div>
                <div class="text-sm text-slate-400">ডোমেইন এক্সপায়ার</div>
                <?php $domainNote = domain_expiry_unavailable_reason($site['url']); ?>
                <?php if ($check['domain_expiry_date']): ?>
                    <div class="text-base font-semibold text-slate-800 <?= ($check['domain_days_left'] !== null && $check['domain_days_left'] <= 30) ? 'text-red-600' : '' ?>">
                        <?= htmlspecialchars($check['domain_expiry_date']) ?> (<?= (int)$check['domain_days_left'] ?> দিন)
                    </div>
                <?php elseif ($domainNote): ?>
                    <div class="text-sm text-slate-400"><?= htmlspecialchars($domainNote) ?></div>
                <?php else: ?>
                    <div class="text-base font-semibold text-slate-800">-</div>
                <?php endif; ?>
            </div>
            <div>
                <div class="text-sm text-slate-400">হোস্টিং রিনিউয়াল</div>
                <div class="text-base font-semibold text-slate-800"><?= htmlspecialchars($site['hosting_renewal_date'] ?? 'সেট করা নেই') ?></div>
            </div>
            <div>
                <div class="text-sm text-slate-400">গড় রেসপন্স টাইম</div>
                <div class="text-base font-semibold text-slate-800"><?= $check['response_time_ms'] !== null ? (int)$check['response_time_ms'] . ' ms' : '-' ?></div>
            </div>
            <?php if ($check['php_version'] || ($site['cpanel_api_token'] ?? null) || ($site['plesk_password'] ?? null)): ?>
            <div>
                <div class="text-sm text-slate-400">PHP ভার্সন (<?= ($site['panel_type'] ?? 'cpanel') === 'plesk' ? 'Plesk' : 'cPanel' ?>)</div>
                <?php $phpMajorMinor = $check['php_version'] ? implode('.', array_slice(explode('.', $check['php_version']), 0, 2)) : null; ?>
                <div class="text-base font-semibold text-slate-800 <?= ($phpMajorMinor && in_array($phpMajorMinor, php_eol_versions(), true)) ? 'text-red-600' : '' ?>">
                    <?= $check['php_version'] ? 'PHP ' . htmlspecialchars($check['php_version']) : 'যাচাই করা যায়নি' ?>
                    <?php if ($phpMajorMinor && in_array($phpMajorMinor, php_eol_versions(), true)): ?>
                        <span class="text-sm">(সাপোর্ট শেষ)</span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($check['magento_version']): ?>
            <?php $magentoLatest = cms_latest_version($check); ?>
            <div>
                <div class="text-sm text-slate-400">Magento ভার্সন (বর্তমান → সর্বশেষ)</div>
                <div class="text-base font-semibold <?= ($magentoLatest && $magentoLatest !== $check['magento_version']) ? 'text-amber-600' : 'text-slate-800' ?>">
                    <?= htmlspecialchars($check['magento_version']) ?><?= ($magentoLatest && $magentoLatest !== $check['magento_version']) ? ' → ' . htmlspecialchars($magentoLatest) : '' ?>
                </div>
            </div>
            <?php endif; ?>
            <div>
                <div class="text-sm text-slate-400">সিকিউরিটি</div>
                <?php $sec = security_summary($check); ?>
                <div class="text-base font-semibold <?= $sec['level'] === 'red' ? 'text-red-600' : ($sec['level'] === 'yellow' ? 'text-amber-600' : 'text-emerald-600') ?>">🛡 <?= htmlspecialchars($sec['label']) ?></div>
            </div>
            <div>
                <div class="text-sm text-slate-400">ব্যাকআপ</div>
                <?php $backupWarnDays = (int) get_setting('backup_warn_days', '7'); $backupInfo = backup_status_summary($check, $backupWarnDays); ?>
                <div class="text-base font-semibold <?= $backupInfo['level'] === 'yellow' ? 'text-amber-600' : ($backupInfo['level'] === 'green' ? 'text-emerald-600' : 'text-slate-400') ?>">💾 <?= htmlspecialchars($backupInfo['label']) ?></div>
            </div>
        </div>

        <div class="mt-5">
            <div class="text-sm text-slate-400 mb-2">সাম্প্রতিক চেক হিস্ট্রি (নতুন → পুরনো)</div>
            <div class="flex gap-1 flex-wrap">
                <?php foreach (array_reverse($history) as $h): ?>
                    <span class="w-3 h-5 rounded-sm <?= $h['is_up'] ? 'bg-emerald-400' : 'bg-red-500' ?>" title="<?= htmlspecialchars($h['checked_at']) ?> — HTTP <?= htmlspecialchars((string)$h['http_status']) ?>"></span>
                <?php endforeach; ?>
                <?php if (empty($history)): ?>
                    <span class="text-sm text-slate-400">কোনো হিস্ট্রি নেই।</span>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($missingHeaders) || !empty($exposedPaths) || !empty($openPorts) || !empty($check['blacklisted'])): ?>
        <div class="mt-5 grid md:grid-cols-2 gap-4">
            <?php if (!empty($check['blacklisted'])): ?>
            <div class="bg-red-50 border border-red-200 rounded p-3 text-sm">
                <div class="font-medium text-red-700 mb-1">🚨 Google Safe Browsing ব্ল্যাকলিস্ট</div>
                <p class="text-sm text-red-700">এই সাইট malware/phishing হিসেবে ব্ল্যাকলিস্টেড<?= $check['blacklist_reason'] ? ': ' . htmlspecialchars($check['blacklist_reason']) : '' ?>।</p>
            </div>
            <?php endif; ?>
            <?php if (!empty($missingHeaders)): ?>
            <div class="bg-amber-50 border border-amber-200 rounded p-3 text-sm">
                <div class="font-medium text-amber-700 mb-1">⚠ মিসিং সিকিউরিটি হেডার</div>
                <ul class="text-sm text-amber-700 list-disc list-inside">
                    <?php foreach ($missingHeaders as $h): ?>
                        <li><?= htmlspecialchars($h) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <?php if (!empty($exposedPaths)): ?>
            <div class="bg-red-50 border border-red-200 rounded p-3 text-sm">
                <div class="font-medium text-red-700 mb-1">🚨 উন্মুক্ত সংবেদনশীল পাথ</div>
                <ul class="text-sm text-red-700 list-disc list-inside">
                    <?php foreach ($exposedPaths as $p): ?>
                        <li><?= htmlspecialchars($p) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <?php if (!empty($openPorts)): ?>
            <div class="bg-amber-50 border border-amber-200 rounded p-3 text-sm">
                <div class="font-medium text-amber-700 mb-1">⚠ পাবলিকলি খোলা পোর্ট</div>
                <ul class="text-sm text-amber-700 list-disc list-inside">
                    <?php foreach ($openPorts as $p): ?>
                        <li><?= htmlspecialchars($p) ?></li>
                    <?php endforeach; ?>
                </ul>
                <p class="text-sm text-amber-600 mt-1">এই সার্ভিসগুলো সাধারণত পাবলিকলি খোলা রাখা উচিত না — হোস্টিং ফায়ারওয়াল/cPanel থেকে বন্ধ করা বা শুধু নির্দিষ্ট IP থেকে অ্যাক্সেসযোগ্য করা বিবেচনা করুন।</p>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($check && !$details): ?>
        <p class="text-slate-500 mt-5 text-sm border-t pt-4">
            এই সাইটের জন্য WordPress-নির্দিষ্ট ডেটা নেই। সাইটটা WordPress হলে, "সার্ভার ও সাইট" পেজ থেকে API key নিয়ে
            <code>sm-monitor.php</code> mu-plugin বসিয়ে দিন, তারপর আবার চেক চালান।
        </p>
    <?php elseif ($details): ?>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4 mt-4 text-sm">
            <div>
                <div class="text-sm text-slate-400">WordPress Core</div>
                <div class="font-medium"><?= htmlspecialchars($details['core_version'] ?? '-') ?></div>
            </div>
            <?php if (!empty($details['core_update_available'])): ?>
                <div>
                    <div class="text-sm text-slate-400">নতুন ভার্সন পাওয়া যাচ্ছে</div>
                    <div class="font-medium text-amber-600"><?= htmlspecialchars($details['core_update_available']) ?></div>
                </div>
            <?php endif; ?>
            <div>
                <div class="text-sm text-slate-400">PHP ভার্সন</div>
                <div class="font-medium"><?= htmlspecialchars($details['php_version'] ?? '-') ?></div>
            </div>
            <div>
                <div class="text-sm text-slate-400">শেষ রিপোর্ট</div>
                <div class="font-medium"><?= htmlspecialchars($details['generated_at'] ?? '-') ?></div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($details): ?>
<div class="grid md:grid-cols-2 gap-6">
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-4 py-3 bg-slate-100 font-semibold text-sm">প্লাগিন (<?= count($details['plugins'] ?? []) ?>টা)</div>
        <table class="w-full text-sm text-left">
            <tbody class="divide-y">
            <?php foreach (($details['plugins'] ?? []) as $plugin): ?>
                <tr class="<?= !empty($plugin['update_available']) ? 'bg-amber-50' : '' ?>">
                    <td class="px-4 py-2">
                        <?= htmlspecialchars($plugin['name']) ?>
                        <?php if (!$plugin['active']): ?>
                            <span class="text-sm text-slate-400">(নিষ্ক্রিয়)</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-2 text-slate-500">v<?= htmlspecialchars($plugin['version']) ?></td>
                    <td class="px-4 py-2">
                        <?php if (!empty($plugin['update_available'])): ?>
                            <span class="text-amber-600 font-medium">→ v<?= htmlspecialchars($plugin['update_available']) ?></span>
                        <?php else: ?>
                            <span class="text-emerald-600 text-sm">আপ টু ডেট</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($details['plugins'])): ?>
                <tr><td class="px-4 py-3 text-slate-400">কোনো প্লাগিন নেই।</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-4 py-3 bg-slate-100 font-semibold text-sm">থিম (<?= count($details['themes'] ?? []) ?>টা)</div>
        <table class="w-full text-sm text-left">
            <tbody class="divide-y">
            <?php foreach (($details['themes'] ?? []) as $theme): ?>
                <tr class="<?= !empty($theme['update_available']) ? 'bg-amber-50' : '' ?>">
                    <td class="px-4 py-2"><?= htmlspecialchars($theme['name']) ?></td>
                    <td class="px-4 py-2 text-slate-500">v<?= htmlspecialchars($theme['version']) ?></td>
                    <td class="px-4 py-2">
                        <?php if (!empty($theme['update_available'])): ?>
                            <span class="text-amber-600 font-medium">→ v<?= htmlspecialchars($theme['update_available']) ?></span>
                        <?php else: ?>
                            <span class="text-emerald-600 text-sm">আপ টু ডেট</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($details['themes'])): ?>
                <tr><td class="px-4 py-3 text-slate-400">কোনো থিম নেই।</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($coreIntegrity): ?>
<?php $integrityIssues = count($coreIntegrity['modified'] ?? []) + count($coreIntegrity['unexpected'] ?? []) + count($coreIntegrity['missing'] ?? []); ?>
<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 mt-6">
    <div class="font-semibold text-sm mb-2">🛡 WordPress কোর ফাইল ইন্টিগ্রিটি</div>
    <?php if ($integrityIssues === 0): ?>
        <p class="text-sm text-emerald-600">সব কোর ফাইল WordPress.org-এর অফিসিয়াল ভার্সনের সাথে মিলেছে — কোনো অস্বাভাবিক পরিবর্তন পাওয়া যায়নি।</p>
    <?php else: ?>
        <p class="text-sm text-red-600 mb-2">কোর ফাইলে অস্বাভাবিক পরিবর্তন পাওয়া গেছে — এটা হ্যাক/ম্যালওয়্যারের লক্ষণ হতে পারে। প্রতিটা ফাইল ম্যানুয়ালি যাচাই করুন।</p>
        <div class="grid md:grid-cols-3 gap-4 text-sm">
            <?php if (!empty($coreIntegrity['modified'])): ?>
            <div>
                <div class="font-medium text-red-700 mb-1">পরিবর্তিত ফাইল (<?= count($coreIntegrity['modified']) ?>)</div>
                <ul class="text-sm text-red-700 list-disc list-inside break-all">
                    <?php foreach ($coreIntegrity['modified'] as $f): ?><li><?= htmlspecialchars($f) ?></li><?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <?php if (!empty($coreIntegrity['unexpected'])): ?>
            <div>
                <div class="font-medium text-red-700 mb-1">অপ্রত্যাশিত/বাড়তি ফাইল (<?= count($coreIntegrity['unexpected']) ?>)</div>
                <ul class="text-sm text-red-700 list-disc list-inside break-all">
                    <?php foreach ($coreIntegrity['unexpected'] as $f): ?><li><?= htmlspecialchars($f) ?></li><?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <?php if (!empty($coreIntegrity['missing'])): ?>
            <div>
                <div class="font-medium text-amber-700 mb-1">মিসিং কোর ফাইল (<?= count($coreIntegrity['missing']) ?>)</div>
                <ul class="text-sm text-amber-700 list-disc list-inside break-all">
                    <?php foreach ($coreIntegrity['missing'] as $f): ?><li><?= htmlspecialchars($f) ?></li><?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <p class="text-sm text-slate-400 mt-2">শেষ চেক: <?= htmlspecialchars($coreIntegrity['checked_at'] ?? '-') ?></p>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if (is_admin()): ?>
<div id="payments" class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mt-6">
    <h3 class="font-semibold text-lg mb-4">💰 খরচ ও পেমেন্ট ইতিহাস</h3>

    <div class="grid sm:grid-cols-3 gap-4 text-sm mb-5">
        <div>
            <div class="text-sm text-slate-400">আনুমানিক খরচ</div>
            <div class="text-base font-semibold text-slate-800">
                <?= $site['hosting_cost'] !== null ? htmlspecialchars($site['hosting_cost'] . ' ' . $site['hosting_cost_currency']) : '-' ?>
            </div>
        </div>
        <div>
            <div class="text-sm text-slate-400">বিলিং চক্র</div>
            <div class="text-base font-semibold text-slate-800">
                <?= ['monthly' => 'মাসিক', 'yearly' => 'বাৎসরিক', 'one_time' => 'একবার'][$site['billing_cycle']] ?? '-' ?>
            </div>
        </div>
        <div>
            <div class="text-sm text-slate-400">পরবর্তী রিনিউয়াল</div>
            <div class="text-base font-semibold text-slate-800"><?= htmlspecialchars($site['hosting_renewal_date'] ?? 'সেট করা নেই') ?></div>
        </div>
    </div>
    <p class="text-sm text-slate-400 -mt-3 mb-4">আনুমানিক খরচ, চক্র ও রিনিউয়াল ডেট <a href="sites.php" class="text-indigo-600 hover:underline">সার্ভার ও সাইট</a> পেজ থেকে পরিবর্তন করুন।</p>

    <form method="post" class="flex items-end gap-2 flex-wrap mb-5 border-t border-slate-100 pt-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="log_payment">
        <div>
            <label class="block text-sm text-slate-500 mb-1">পরিমাণ</label>
            <input type="number" step="0.01" name="amount" required class="border border-slate-300 rounded-lg px-3 py-2 text-sm w-28">
        </div>
        <div>
            <label class="block text-sm text-slate-500 mb-1">মুদ্রা</label>
            <input type="text" name="currency" value="<?= htmlspecialchars($site['hosting_cost_currency'] ?? 'BDT') ?>" class="border border-slate-300 rounded-lg px-3 py-2 text-sm w-20">
        </div>
        <div>
            <label class="block text-sm text-slate-500 mb-1">তারিখ</label>
            <input type="date" name="paid_at" value="<?= date('Y-m-d') ?>" class="border border-slate-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div class="flex-1 min-w-[160px]">
            <label class="block text-sm text-slate-500 mb-1">নোট (ঐচ্ছিক)</label>
            <input type="text" name="note" placeholder="যেমনঃ ১ বছরের রিনিউয়াল" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <button class="bg-indigo-600 text-white rounded-lg px-4 py-2 text-sm font-medium hover:bg-indigo-700">পেমেন্ট লগ করুন</button>
    </form>

    <?php if ($payments): ?>
        <table class="w-full text-sm text-left">
            <thead class="text-slate-400 uppercase text-sm">
                <tr>
                    <th class="py-2">তারিখ</th>
                    <th class="py-2">পরিমাণ</th>
                    <th class="py-2">নোট</th>
                    <th class="py-2">লগ করেছে</th>
                    <th class="py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($payments as $p): ?>
                    <tr>
                        <td class="py-2"><?= htmlspecialchars($p['paid_at']) ?></td>
                        <td class="py-2 font-medium"><?= htmlspecialchars($p['amount'] . ' ' . $p['currency']) ?></td>
                        <td class="py-2 text-slate-500"><?= htmlspecialchars($p['note'] ?? '-') ?></td>
                        <td class="py-2 text-slate-400"><?= htmlspecialchars($p['username'] ?? 'সিস্টেম') ?></td>
                        <td class="py-2">
                            <form method="post" onsubmit="return confirm('এই পেমেন্ট এন্ট্রি মুছে ফেলতে চান?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_payment">
                                <input type="hidden" name="payment_id" value="<?= $p['id'] ?>">
                                <button class="text-red-500 hover:underline text-sm">মুছুন</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="text-sm text-slate-500 mt-3">মোট লগ করা পেমেন্ট: <b><?= count($payments) ?></b>টা</p>
    <?php else: ?>
        <p class="text-slate-400 text-sm">এখনো কোনো পেমেন্ট লগ করা হয়নি।</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
