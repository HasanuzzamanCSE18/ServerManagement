<?php

require_once __DIR__ . '/includes/auth.php';
require_admin();
require_once __DIR__ . '/includes/functions.php';

$actionLabels = [
    'login' => 'লগইন',
    'login_failed' => 'ব্যর্থ লগইন চেষ্টা',
    'logout' => 'লগআউট',
    'create_user' => 'ইউজার তৈরি',
    'update_assignment' => 'সাইট দায়িত্ব আপডেট',
    'reset_password' => 'পাসওয়ার্ড রিসেট (অন্যের)',
    'update_contact' => 'অ্যালার্ট কন্ট্যাক্ট আপডেট',
    'bulk_recheck' => 'বাল্ক রিচেক',
    'export_csv' => 'CSV এক্সপোর্ট',
    'export_print' => 'PDF/প্রিন্ট রিপোর্ট',
    'log_payment' => 'পেমেন্ট লগ',
    'delete_payment' => 'পেমেন্ট এন্ট্রি ডিলিট',
    'db_backup' => 'ডেটাবেজ ব্যাকআপ সফল',
    'db_backup_failed' => 'ডেটাবেজ ব্যাকআপ ব্যর্থ',
    'delete_user' => 'ইউজার ডিলিট',
    'change_own_password' => 'নিজের পাসওয়ার্ড পরিবর্তন',
    'add_server' => 'সার্ভার যোগ',
    'edit_server' => 'সার্ভার এডিট',
    'delete_server' => 'সার্ভার ডিলিট',
    'add_site' => 'সাইট যোগ',
    'add_all_domains' => 'সব ডোমেইন একসাথে যোগ',
    'set_cms' => 'CMS পরিবর্তন',
    'set_renewal' => 'হোস্টিং রিনিউয়াল/খরচ সেট',
    'regenerate_key' => 'API key রিজেনারেট',
    'toggle_site' => 'সাইট চালু/বন্ধ',
    'delete_site' => 'সাইট ডিলিট',
    'save_settings' => 'সেটিংস পরিবর্তন',
    'test_weekly_summary' => 'সাপ্তাহিক রিপোর্ট টেস্ট পাঠানো',
];

$db = get_db();
$usernames = $db->query('SELECT DISTINCT username FROM activity_log ORDER BY username ASC')->fetchAll(PDO::FETCH_COLUMN);

$filters = [];
if (!empty($_GET['username'])) {
    $filters['username'] = trim($_GET['username']);
}
if (!empty($_GET['action'])) {
    $filters['action'] = trim($_GET['action']);
}

$perPage = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$total = count_activity($filters);
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($page, $totalPages);

$entries = recent_activity($perPage, ($page - 1) * $perPage, $filters);

require __DIR__ . '/includes/layout_top.php';
?>

<div class="mb-6">
    <h1 class="text-2xl font-bold text-slate-900">অ্যাক্টিভিটি লগ</h1>
    <p class="text-sm text-slate-500 mt-1">কে কখন কী পরিবর্তন করল — তার রেকর্ড (মোট <?= $total ?>টা এন্ট্রি)</p>
</div>

<form method="get" class="bg-white rounded-xl shadow-sm border border-slate-200 p-3 mb-6 flex flex-wrap items-center gap-2">
    <span class="text-sm text-slate-500">ফিল্টার:</span>
    <select name="username" class="border rounded-lg px-2 py-1.5 text-sm" onchange="this.form.submit()">
        <option value="">সব ইউজার</option>
        <?php foreach ($usernames as $u): ?>
            <option value="<?= htmlspecialchars($u) ?>" <?= ($filters['username'] ?? '') === $u ? 'selected' : '' ?>><?= htmlspecialchars($u) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="action" class="border rounded-lg px-2 py-1.5 text-sm" onchange="this.form.submit()">
        <option value="">সব অ্যাকশন</option>
        <?php foreach ($actionLabels as $val => $label): ?>
            <option value="<?= $val ?>" <?= ($filters['action'] ?? '') === $val ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
        <?php endforeach; ?>
    </select>
    <?php if ($filters): ?>
        <a href="activity_log.php" class="text-sm text-slate-500 hover:underline">রিসেট</a>
    <?php endif; ?>
</form>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
    <table class="w-full text-base text-left">
        <thead class="bg-slate-50 text-slate-500 uppercase text-sm">
            <tr>
                <th class="px-3 py-2.5">সময়</th>
                <th class="px-3 py-2.5">ইউজার</th>
                <th class="px-3 py-2.5">অ্যাকশন</th>
                <th class="px-3 py-2.5">বিস্তারিত</th>
                <th class="px-3 py-2.5 hidden sm:table-cell">IP</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($entries as $entry): ?>
            <tr class="hover:bg-slate-50 align-top">
                <td class="px-3 py-2.5 text-sm text-slate-500 whitespace-nowrap"><?= htmlspecialchars($entry['created_at']) ?></td>
                <td class="px-3 py-2.5 font-medium text-slate-800 whitespace-nowrap"><?= htmlspecialchars($entry['username']) ?></td>
                <td class="px-3 py-2.5 text-sm whitespace-nowrap">
                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 <?= $entry['action'] === 'login_failed' ? '!bg-red-50 !text-red-600' : '' ?>">
                        <?= htmlspecialchars($actionLabels[$entry['action']] ?? $entry['action']) ?>
                    </span>
                </td>
                <td class="px-3 py-2.5 text-sm text-slate-600"><?= htmlspecialchars($entry['details'] ?? '-') ?></td>
                <td class="px-3 py-2.5 text-sm text-slate-400 hidden sm:table-cell"><?= htmlspecialchars($entry['ip_address'] ?? '-') ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($entries)): ?>
            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">কোনো এন্ট্রি পাওয়া যায়নি।</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
    <div class="flex items-center justify-center gap-4 mt-4 text-sm">
        <?php $qs = $filters; ?>
        <?php if ($page > 1): $qs['page'] = $page - 1; ?>
            <a href="?<?= http_build_query($qs) ?>" class="text-indigo-600 hover:underline">← আগের পেজ</a>
        <?php else: ?>
            <span class="text-slate-300">← আগের পেজ</span>
        <?php endif; ?>
        <span class="text-slate-500">পেজ <?= $page ?> / <?= $totalPages ?></span>
        <?php if ($page < $totalPages): $qs['page'] = $page + 1; ?>
            <a href="?<?= http_build_query($qs) ?>" class="text-indigo-600 hover:underline">পরের পেজ →</a>
        <?php else: ?>
            <span class="text-slate-300">পরের পেজ →</span>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
