<?php

require_once __DIR__ . '/includes/auth.php';
require_login();

$db = get_db();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $url = trim($_POST['url'] ?? '');
        $provider = trim($_POST['provider'] ?? '');
        $cms = trim($_POST['cms'] ?? 'unknown');
        $notes = trim($_POST['notes'] ?? '');

        if ($name === '' || $url === '') {
            $error = 'নাম এবং URL আবশ্যক।';
        } else {
            if (!preg_match('~^https?://~i', $url)) {
                $url = 'https://' . $url;
            }
            $apiKey = $cms === 'WordPress' ? bin2hex(random_bytes(20)) : null;
            $stmt = $db->prepare('INSERT INTO sites (name, url, provider, cms, api_key, notes) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$name, $url, $provider, $cms, $apiKey, $notes]);
            header('Location: sites.php');
            exit;
        }
    } elseif ($action === 'set_renewal') {
        $id = (int) ($_POST['id'] ?? 0);
        $renewalDate = trim($_POST['hosting_renewal_date'] ?? '');
        $db->prepare('UPDATE sites SET hosting_renewal_date = ? WHERE id = ?')->execute([$renewalDate !== '' ? $renewalDate : null, $id]);
        header('Location: sites.php');
        exit;
    } elseif ($action === 'set_cpanel') {
        $id = (int) ($_POST['id'] ?? 0);
        $cpanelHost = trim($_POST['cpanel_host'] ?? '');
        $cpanelUsername = trim($_POST['cpanel_username'] ?? '');
        $cpanelToken = trim($_POST['cpanel_api_token'] ?? '');

        if ($cpanelToken !== '') {
            $db->prepare('UPDATE sites SET cpanel_host = ?, cpanel_username = ?, cpanel_api_token = ? WHERE id = ?')
                ->execute([$cpanelHost ?: null, $cpanelUsername ?: null, $cpanelToken, $id]);
        } else {
            // Token left blank on purpose = keep the one already stored, only update host/username.
            $db->prepare('UPDATE sites SET cpanel_host = ?, cpanel_username = ? WHERE id = ?')
                ->execute([$cpanelHost ?: null, $cpanelUsername ?: null, $id]);
        }
        header('Location: sites.php');
        exit;
    } elseif ($action === 'clear_cpanel') {
        $id = (int) ($_POST['id'] ?? 0);
        $db->prepare('UPDATE sites SET cpanel_host = NULL, cpanel_username = NULL, cpanel_api_token = NULL WHERE id = ?')->execute([$id]);
        header('Location: sites.php');
        exit;
    } elseif ($action === 'regenerate_key') {
        $id = (int) ($_POST['id'] ?? 0);
        $newKey = bin2hex(random_bytes(20));
        $db->prepare('UPDATE sites SET api_key = ? WHERE id = ?')->execute([$newKey, $id]);
        header('Location: sites.php');
        exit;
    } elseif ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        $db->prepare('UPDATE sites SET is_active = NOT is_active WHERE id = ?')->execute([$id]);
        header('Location: sites.php');
        exit;
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $db->prepare('DELETE FROM sites WHERE id = ?')->execute([$id]);
        header('Location: sites.php');
        exit;
    }
}

$sites = $db->query('SELECT * FROM sites ORDER BY name ASC')->fetchAll();

require __DIR__ . '/includes/layout_top.php';
?>

<div class="grid md:grid-cols-3 gap-6">
    <div class="md:col-span-1">
        <div class="bg-white rounded-lg shadow p-5">
            <h2 class="font-semibold text-lg mb-4">নতুন সাইট যোগ করুন</h2>
            <?php if ($error): ?>
                <div class="bg-red-50 text-red-600 text-sm p-2 rounded mb-3"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <form method="post" class="space-y-3">
                <input type="hidden" name="action" value="add">
                <div>
                    <label class="block text-xs text-gray-500 mb-1">সাইটের নাম</label>
                    <input name="name" required class="w-full border rounded px-3 py-2 text-sm" placeholder="যেমনঃ My Blog">
                </div>
                <div>
                    <label class="block text-xs text-gray-500 mb-1">URL</label>
                    <input name="url" required class="w-full border rounded px-3 py-2 text-sm" placeholder="https://example.com">
                </div>
                <div>
                    <label class="block text-xs text-gray-500 mb-1">হোস্টিং প্রোভাইডার</label>
                    <select name="provider" class="w-full border rounded px-3 py-2 text-sm">
                        <option value="Hostnin">Hostnin</option>
                        <option value="HexaZN">HexaZN</option>
                        <option value="HostGator">HostGator</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-gray-500 mb-1">এই সাইট কী দিয়ে বানানো</label>
                    <select name="cms" class="w-full border rounded px-3 py-2 text-sm">
                        <option value="WordPress">WordPress</option>
                        <option value="Magento">Magento</option>
                        <option value="unknown">অন্য কিছু / জানা নেই (অটো-ডিটেক্ট হবে)</option>
                    </select>
                    <p class="text-xs text-gray-400 mt-1">WordPress বাছলে একটা API key তৈরি হবে — নিচে সেটা দিয়ে mu-plugin বসাতে হবে।</p>
                </div>
                <div class="bg-slate-50 border rounded p-3 text-xs text-gray-600 leading-relaxed">
                    <p class="font-semibold mb-1">WordPress সাইটের জন্য একবার করণীয়:</p>
                    <ol class="list-decimal list-inside space-y-1">
                        <li><a href="wp-agent/sm-monitor.txt" download="sm-monitor.php" class="text-sky-600 underline">sm-monitor.php ডাউনলোড করুন</a></li>
                        <li>ফাইলের ভেতরে <code>SM_MONITOR_SECRET</code>-এর জায়গায় এই সাইটের API key বসান</li>
                        <li>ফাইলটি <code>wp-content/mu-plugins/</code> ফোল্ডারে আপলোড করুন (ফোল্ডার না থাকলে বানিয়ে নিন)</li>
                    </ol>
                </div>
                <div class="bg-slate-50 border rounded p-3 text-xs text-gray-600 leading-relaxed">
                    <p class="font-semibold mb-1">PHP ভার্সন চেক করতে চাইলে (ঐচ্ছিক):</p>
                    <p>সাইট যোগ করার পর টেবিলে "cPanel (PHP চেক)" কলামে hostname, cPanel ইউজারনেম আর একটা API token দিন। টোকেন cPanel-এর <strong>Security → Manage API Tokens</strong> থেকে বানান, এবং শুধু <strong>LangPHP / MultiPHP Manager</strong> স্কোপে সীমাবদ্ধ রাখুন — পুরো একাউন্ট access দেওয়ার দরকার নেই।</p>
                </div>
                <div>
                    <label class="block text-xs text-gray-500 mb-1">নোট (ঐচ্ছিক)</label>
                    <textarea name="notes" class="w-full border rounded px-3 py-2 text-sm" rows="2"></textarea>
                </div>
                <button class="w-full bg-sky-600 text-white rounded py-2 text-sm font-medium hover:bg-sky-700">যোগ করুন</button>
            </form>
        </div>
    </div>

    <div class="md:col-span-2">
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-100 text-slate-600 uppercase text-xs">
                    <tr>
                        <th class="px-4 py-3">নাম</th>
                        <th class="px-4 py-3">প্রোভাইডার</th>
                        <th class="px-4 py-3">CMS / API Key</th>
                        <th class="px-4 py-3">হোস্টিং রিনিউয়াল</th>
                        <th class="px-4 py-3">cPanel (PHP চেক)</th>
                        <th class="px-4 py-3">স্ট্যাটাস</th>
                        <th class="px-4 py-3">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                <?php foreach ($sites as $site): ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 font-medium">
                            <?= htmlspecialchars($site['name']) ?>
                            <div class="text-xs text-gray-400"><?= htmlspecialchars($site['url']) ?></div>
                        </td>
                        <td class="px-4 py-3"><?= htmlspecialchars($site['provider']) ?></td>
                        <td class="px-4 py-3">
                            <?= htmlspecialchars($site['cms']) ?>
                            <?php if ($site['cms'] === 'WordPress'): ?>
                                <?php if ($site['api_key']): ?>
                                    <div class="mt-1 flex items-center gap-1">
                                        <input type="text" readonly value="<?= htmlspecialchars($site['api_key']) ?>" class="text-xs font-mono border rounded px-2 py-1 w-40" onclick="this.select()">
                                        <button type="button" onclick="navigator.clipboard.writeText('<?= htmlspecialchars($site['api_key']) ?>')" class="text-xs text-sky-600 hover:underline">কপি</button>
                                    </div>
                                    <form method="post" class="inline" onsubmit="return confirm('নতুন key তৈরি হলে পুরোনো mu-plugin কাজ করবে না, সেটাও আপডেট করতে হবে। নিশ্চিত?');">
                                        <input type="hidden" name="action" value="regenerate_key">
                                        <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                        <button class="text-xs text-amber-600 hover:underline mt-1">নতুন key বানান</button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3">
                            <form method="post" class="flex items-center gap-1">
                                <input type="hidden" name="action" value="set_renewal">
                                <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                <input type="date" name="hosting_renewal_date" value="<?= htmlspecialchars($site['hosting_renewal_date'] ?? '') ?>" class="text-xs border rounded px-2 py-1">
                                <button class="text-xs text-sky-600 hover:underline">সেভ</button>
                            </form>
                        </td>
                        <td class="px-4 py-3">
                            <details>
                                <summary class="text-xs text-sky-600 cursor-pointer select-none">
                                    <?= $site['cpanel_api_token'] ? 'কনফিগার করা আছে' : 'সেটআপ করুন' ?>
                                </summary>
                                <form method="post" class="mt-2 space-y-1 w-48">
                                    <input type="hidden" name="action" value="set_cpanel">
                                    <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                    <input type="text" name="cpanel_host" value="<?= htmlspecialchars($site['cpanel_host'] ?? '') ?>" placeholder="cpanel হোস্ট (যেমনঃ gatorNNN.hostgator.com)" class="w-full text-xs border rounded px-2 py-1">
                                    <input type="text" name="cpanel_username" value="<?= htmlspecialchars($site['cpanel_username'] ?? '') ?>" placeholder="cPanel ইউজারনেম" class="w-full text-xs border rounded px-2 py-1">
                                    <input type="password" name="cpanel_api_token" placeholder="<?= $site['cpanel_api_token'] ? 'নতুন API token (খালি রাখলে আগেরটাই থাকবে)' : 'API token' ?>" class="w-full text-xs border rounded px-2 py-1" autocomplete="new-password">
                                    <button class="text-xs text-sky-600 hover:underline">সেভ</button>
                                </form>
                                <?php if ($site['cpanel_api_token']): ?>
                                <form method="post" class="mt-1" onsubmit="return confirm('cPanel কানেকশন মুছে ফেলতে চান?');">
                                    <input type="hidden" name="action" value="clear_cpanel">
                                    <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                    <button class="text-xs text-red-500 hover:underline">কানেকশন মুছুন</button>
                                </form>
                                <?php endif; ?>
                            </details>
                        </td>
                        <td class="px-4 py-3">
                            <?= $site['is_active'] ? '<span class="text-emerald-600">সক্রিয়</span>' : '<span class="text-gray-400">বন্ধ</span>' ?>
                        </td>
                        <td class="px-4 py-3 space-x-2">
                            <form method="post" class="inline">
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                <button class="text-sky-600 hover:underline"><?= $site['is_active'] ? 'বন্ধ করুন' : 'চালু করুন' ?></button>
                            </form>
                            <form method="post" class="inline" onsubmit="return confirm('সাইটটি মুছে ফেলতে চান?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                <button class="text-red-600 hover:underline">মুছুন</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($sites)): ?>
                    <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">কোনো সাইট নেই।</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
