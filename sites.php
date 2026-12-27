<?php

require_once __DIR__ . '/includes/auth.php';
require_admin();
require_once __DIR__ . '/includes/functions.php';

$db = get_db();
$error = null;
$discoverResult = null; // ['server_id' => int, 'domains' => [...], 'error' => ?string]

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_server') {
        $name = trim($_POST['name'] ?? '');
        $provider = trim($_POST['provider'] ?? '');
        $panelType = ($_POST['panel_type'] ?? 'cpanel') === 'plesk' ? 'plesk' : 'cpanel';
        $cpanelHost = trim($_POST['cpanel_host'] ?? '');
        $cpanelUsername = trim($_POST['cpanel_username'] ?? '');
        $cpanelToken = trim($_POST['cpanel_api_token'] ?? '');
        $pleskHost = trim($_POST['plesk_host'] ?? '');
        $pleskUsername = trim($_POST['plesk_username'] ?? '');
        $pleskPassword = trim($_POST['plesk_password'] ?? '');

        if ($name === '') {
            $error = 'সার্ভারের নাম আবশ্যক।';
        } else {
            $db->prepare('INSERT INTO servers (name, provider, panel_type, cpanel_host, cpanel_username, cpanel_api_token, plesk_host, plesk_username, plesk_password) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$name, $provider, $panelType, $cpanelHost ?: null, $cpanelUsername ?: null, $cpanelToken ?: null, $pleskHost ?: null, $pleskUsername ?: null, $pleskPassword ?: null]);
            log_activity('add_server', "সার্ভার \"{$name}\" ({$provider}) যোগ করা হয়েছে।", 'server', (int) $db->lastInsertId());
            header('Location: sites.php');
            exit;
        }
    } elseif ($action === 'edit_server') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $provider = trim($_POST['provider'] ?? '');
        $panelType = ($_POST['panel_type'] ?? 'cpanel') === 'plesk' ? 'plesk' : 'cpanel';
        $cpanelHost = trim($_POST['cpanel_host'] ?? '');
        $cpanelUsername = trim($_POST['cpanel_username'] ?? '');
        $cpanelToken = trim($_POST['cpanel_api_token'] ?? '');
        $pleskHost = trim($_POST['plesk_host'] ?? '');
        $pleskUsername = trim($_POST['plesk_username'] ?? '');
        $pleskPassword = trim($_POST['plesk_password'] ?? '');

        if ($cpanelToken !== '' || $pleskPassword !== '') {
            $db->prepare('UPDATE servers SET name = ?, provider = ?, panel_type = ?, cpanel_host = ?, cpanel_username = ?, cpanel_api_token = COALESCE(NULLIF(?, \'\'), cpanel_api_token), plesk_host = ?, plesk_username = ?, plesk_password = COALESCE(NULLIF(?, \'\'), plesk_password) WHERE id = ?')
                ->execute([$name, $provider, $panelType, $cpanelHost ?: null, $cpanelUsername ?: null, $cpanelToken, $pleskHost ?: null, $pleskUsername ?: null, $pleskPassword, $id]);
        } else {
            $db->prepare('UPDATE servers SET name = ?, provider = ?, panel_type = ?, cpanel_host = ?, cpanel_username = ?, plesk_host = ?, plesk_username = ? WHERE id = ?')
                ->execute([$name, $provider, $panelType, $cpanelHost ?: null, $cpanelUsername ?: null, $pleskHost ?: null, $pleskUsername ?: null, $id]);
        }
        log_activity('edit_server', "সার্ভার \"{$name}\" এডিট করা হয়েছে।", 'server', $id);
        header('Location: sites.php');
        exit;
    } elseif ($action === 'delete_server') {
        $id = (int) ($_POST['id'] ?? 0);
        $nameStmt = $db->prepare('SELECT name FROM servers WHERE id = ?');
        $nameStmt->execute([$id]);
        $serverName = $nameStmt->fetchColumn() ?: "#{$id}";
        $db->prepare('DELETE FROM servers WHERE id = ?')->execute([$id]);
        log_activity('delete_server', "সার্ভার \"{$serverName}\" (ও এর অধীনের সব সাইট) ডিলিট করা হয়েছে।", 'server', $id);
        header('Location: sites.php');
        exit;
    } elseif ($action === 'discover_domains') {
        $serverId = (int) ($_POST['server_id'] ?? 0);
        $stmt = $db->prepare('SELECT * FROM servers WHERE id = ?');
        $stmt->execute([$serverId]);
        $server = $stmt->fetch();

        $result = $server ? server_list_domains($server) : ['ok' => false, 'error' => 'সার্ভার পাওয়া যায়নি।', 'domains' => []];
        $discoverResult = ['server_id' => $serverId, 'domains' => $result['domains'], 'error' => $result['error']];
        // No redirect: render the page now so the discovered list shows under this server.
    } elseif ($action === 'add_all_domains') {
        $serverId = (int) ($_POST['server_id'] ?? 0);
        $stmt = $db->prepare('SELECT * FROM servers WHERE id = ?');
        $stmt->execute([$serverId]);
        $server = $stmt->fetch();

        if ($server) {
            $result = server_list_domains($server);
            $existingStmt = $db->prepare('SELECT url FROM sites WHERE server_id = ?');
            $existingStmt->execute([$serverId]);
            $existingHosts = array_map(
                fn($row) => strtolower(parse_url($row['url'], PHP_URL_HOST) ?: ''),
                $existingStmt->fetchAll()
            );

            $insertStmt = $db->prepare('INSERT INTO sites (server_id, name, url, cms, domain_type) VALUES (?, ?, ?, \'unknown\', ?)');
            $addedCount = 0;
            foreach ($result['domains'] as $d) {
                if (in_array(strtolower($d['domain']), $existingHosts, true)) {
                    continue;
                }
                $url = 'https://' . $d['domain'];
                $insertStmt->execute([$serverId, $d['domain'], $url, $d['type'] ?? null]);
                $addedCount++;
            }
            if ($addedCount > 0) {
                log_activity('add_all_domains', "\"{$server['name']}\" সার্ভার থেকে {$addedCount}টা ডোমেইন একসাথে সাইট হিসেবে যোগ করা হয়েছে।", 'server', $serverId);
            }
        }
        header('Location: sites.php');
        exit;
    } elseif ($action === 'add_site') {
        $serverId = (int) ($_POST['server_id'] ?? 0);
        $domain = trim($_POST['domain'] ?? '');
        $name = trim($_POST['name'] ?? '') ?: $domain;
        $cms = trim($_POST['cms'] ?? 'unknown');
        $domainType = trim($_POST['domain_type'] ?? '') ?: null;

        $checkStmt = $db->prepare('SELECT 1 FROM servers WHERE id = ?');
        $checkStmt->execute([$serverId]);

        if ($domain === '' || !$checkStmt->fetch()) {
            $error = 'ডোমেইন ও বৈধ সার্ভার আবশ্যক — সাইট শুধু কোনো একটা সার্ভারের অধীনেই যোগ করা যাবে।';
        } else {
            $url = preg_match('~^https?://~i', $domain) ? $domain : 'https://' . $domain;
            $apiKey = $cms === 'WordPress' ? bin2hex(random_bytes(20)) : null;
            $db->prepare('INSERT INTO sites (server_id, name, url, cms, domain_type, api_key) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$serverId, $name, $url, $cms, $domainType, $apiKey]);
            log_activity('add_site', "সাইট \"{$name}\" ({$url}) যোগ করা হয়েছে।", 'site', (int) $db->lastInsertId());
            header('Location: sites.php');
            exit;
        }
    } elseif ($action === 'set_cms') {
        $id = (int) ($_POST['id'] ?? 0);
        $cms = trim($_POST['cms'] ?? 'unknown');
        $stmt = $db->prepare('SELECT api_key FROM sites WHERE id = ?');
        $stmt->execute([$id]);
        $existing = $stmt->fetch();
        $apiKey = $existing['api_key'] ?? null;
        if ($cms === 'WordPress' && !$apiKey) {
            $apiKey = bin2hex(random_bytes(20));
        }
        $db->prepare('UPDATE sites SET cms = ?, api_key = ? WHERE id = ?')->execute([$cms, $apiKey, $id]);
        log_activity('set_cms', "সাইট #{$id}-এর CMS \"{$cms}\" সেট করা হয়েছে।", 'site', $id);
        header('Location: sites.php');
        exit;
    } elseif ($action === 'set_renewal') {
        $id = (int) ($_POST['id'] ?? 0);
        $renewalDate = trim($_POST['hosting_renewal_date'] ?? '');
        $cost = trim($_POST['hosting_cost'] ?? '');
        $currency = trim($_POST['hosting_cost_currency'] ?? '') ?: 'BDT';
        $cycle = in_array($_POST['billing_cycle'] ?? '', ['monthly', 'yearly', 'one_time'], true) ? $_POST['billing_cycle'] : null;

        $db->prepare('UPDATE sites SET hosting_renewal_date = ?, hosting_cost = ?, hosting_cost_currency = ?, billing_cycle = ? WHERE id = ?')
            ->execute([$renewalDate !== '' ? $renewalDate : null, $cost !== '' ? $cost : null, $currency, $cycle, $id]);
        log_activity('set_renewal', "সাইট #{$id}-এর হোস্টিং রিনিউয়াল/খরচ সেট হয়েছে: " . ($renewalDate !== '' ? $renewalDate : 'খালি') . ($cost !== '' ? ", {$cost} {$currency}" : ''), 'site', $id);
        header('Location: sites.php');
        exit;
    } elseif ($action === 'regenerate_key') {
        $id = (int) ($_POST['id'] ?? 0);
        $newKey = bin2hex(random_bytes(20));
        $db->prepare('UPDATE sites SET api_key = ? WHERE id = ?')->execute([$newKey, $id]);
        log_activity('regenerate_key', "সাইট #{$id}-এর mu-plugin API key রিজেনারেট করা হয়েছে।", 'site', $id);
        header('Location: sites.php');
        exit;
    } elseif ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        $db->prepare('UPDATE sites SET is_active = NOT is_active WHERE id = ?')->execute([$id]);
        log_activity('toggle_site', "সাইট #{$id}-এর মনিটরিং চালু/বন্ধ টগল করা হয়েছে।", 'site', $id);
        header('Location: sites.php');
        exit;
    } elseif ($action === 'delete_site') {
        $id = (int) ($_POST['id'] ?? 0);
        $nameStmt = $db->prepare('SELECT name FROM sites WHERE id = ?');
        $nameStmt->execute([$id]);
        $siteName = $nameStmt->fetchColumn() ?: "#{$id}";
        $db->prepare('DELETE FROM sites WHERE id = ?')->execute([$id]);
        log_activity('delete_site', "সাইট \"{$siteName}\" ডিলিট করা হয়েছে।", 'site', $id);
        header('Location: sites.php');
        exit;
    } elseif ($action === 'create_share_link') {
        $id = (int) ($_POST['id'] ?? 0);
        generate_site_share_token($id);
        log_activity('create_share_link', "সাইট #{$id}-এর জন্য ক্লায়েন্ট শেয়ার লিংক তৈরি/রিজেনারেট করা হয়েছে।", 'site', $id);
        header('Location: sites.php');
        exit;
    } elseif ($action === 'revoke_share_link') {
        $id = (int) ($_POST['id'] ?? 0);
        revoke_site_share_token($id);
        log_activity('revoke_share_link', "সাইট #{$id}-এর ক্লায়েন্ট শেয়ার লিংক বন্ধ করা হয়েছে।", 'site', $id);
        header('Location: sites.php');
        exit;
    }
}

$servers = $db->query('SELECT * FROM servers ORDER BY name ASC')->fetchAll();
$allSites = $db->query('SELECT * FROM sites ORDER BY name ASC')->fetchAll();
$sitesByServer = [];
foreach ($allSites as $s) {
    $sitesByServer[$s['server_id']][] = $s;
}

$shareBaseUrl = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
    . '://' . $_SERVER['HTTP_HOST'] . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/share.php?token=';

require __DIR__ . '/includes/layout_top.php';
?>

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">সার্ভার ও সাইট</h1>
        <p class="text-sm text-slate-500 mt-0.5">প্রতিটা সাইট একটা সার্ভারের (cPanel হোস্টিং অ্যাকাউন্ট) অধীনে থাকে — ডোমেইন অটো-ডিসকভার বা ম্যানুয়ালি যোগ করুন।</p>
    </div>
</div>

<?php if ($error): ?>
    <div class="bg-red-50 text-red-600 text-sm p-3 rounded-lg mb-5 border border-red-100"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<details class="mb-6 bg-white rounded-xl shadow-sm border border-slate-200">
    <summary class="px-5 py-4 font-medium text-slate-800 cursor-pointer select-none">+ নতুন সার্ভার (হোস্টিং অ্যাকাউন্ট) যোগ করুন</summary>
    <form method="post" class="px-5 pb-5 grid md:grid-cols-5 gap-3" onchange="if(event.target.name==='panel_type'){this.querySelectorAll('.panel-cpanel').forEach(e=>e.classList.toggle('hidden', event.target.value!=='cpanel'));this.querySelectorAll('.panel-plesk').forEach(e=>e.classList.toggle('hidden', event.target.value!=='plesk'));}">
        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_server">
        <div>
            <label class="block text-sm text-slate-500 mb-1">সার্ভারের নাম</label>
            <input name="name" required placeholder="যেমনঃ My HostGator Account" class="w-full border rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-sm text-slate-500 mb-1">প্রোভাইডার</label>
            <select name="provider" class="w-full border rounded-lg px-3 py-2 text-sm">
                <option value="Hostnin">Hostnin</option>
                <option value="HexaZN">HexaZN</option>
                <option value="HostGator">HostGator</option>
                <option value="Other">Other</option>
            </select>
        </div>
        <div>
            <label class="block text-sm text-slate-500 mb-1">প্যানেল টাইপ</label>
            <select name="panel_type" class="w-full border rounded-lg px-3 py-2 text-sm">
                <option value="cpanel">cPanel</option>
                <option value="plesk">Plesk</option>
            </select>
        </div>
        <div class="panel-cpanel">
            <label class="block text-sm text-slate-500 mb-1">cPanel হোস্ট</label>
            <input name="cpanel_host" placeholder="gatorNNN.hostgator.com" class="w-full border rounded-lg px-3 py-2 text-sm">
        </div>
        <div class="panel-cpanel">
            <label class="block text-sm text-slate-500 mb-1">cPanel ইউজারনেম</label>
            <input name="cpanel_username" class="w-full border rounded-lg px-3 py-2 text-sm">
        </div>
        <div class="panel-cpanel">
            <label class="block text-sm text-slate-500 mb-1">API token</label>
            <input type="password" name="cpanel_api_token" autocomplete="new-password" class="w-full border rounded-lg px-3 py-2 text-sm">
        </div>
        <div class="panel-plesk hidden">
            <label class="block text-sm text-slate-500 mb-1">Plesk হোস্ট</label>
            <input name="plesk_host" placeholder="example.com" class="w-full border rounded-lg px-3 py-2 text-sm">
        </div>
        <div class="panel-plesk hidden">
            <label class="block text-sm text-slate-500 mb-1">Plesk ইউজারনেম</label>
            <input name="plesk_username" placeholder="sm-dashboard-api" class="w-full border rounded-lg px-3 py-2 text-sm">
        </div>
        <div class="panel-plesk hidden">
            <label class="block text-sm text-slate-500 mb-1">Plesk পাসওয়ার্ড</label>
            <input type="password" name="plesk_password" autocomplete="new-password" class="w-full border rounded-lg px-3 py-2 text-sm">
        </div>
        <div class="md:col-span-5">
            <p class="text-sm text-slate-400 mb-2">cPanel → Security → Manage API Tokens থেকে একটা token বানান, এবং শুধু DomainInfo + LangPHP স্কোপে সীমাবদ্ধ রাখুন (ব্যাকআপ স্ট্যাটাস মনিটরিং করতে চাইলে Backup স্কোপও যোগ করুন)। Plesk-এ একটা আলাদা Restricted-Mode অ্যাডমিন অ্যাকাউন্ট (শুধু remote API + PHP settings পারমিশন) বানিয়ে তার username/password ব্যবহার করুন — আসল admin অ্যাকাউন্ট কখনো এখানে দেবেন না। হোস্ট/ইউজারনেম/token-পাসওয়ার্ড খালি রেখেও সার্ভার বানানো যায় — পরে ডোমেইন ম্যানুয়ালি যোগ করতে পারবেন, শুধু অটো-ডিসকভারি আর PHP ভার্সন চেক কাজ করবে না।</p>
            <button class="bg-indigo-600 text-white rounded-lg px-4 py-2 text-sm font-medium hover:bg-indigo-700">সার্ভার যোগ করুন</button>
        </div>
    </form>
</details>

<div class="space-y-6">
<?php foreach ($servers as $server): ?>
    <?php $serverSites = $sitesByServer[$server['id']] ?? []; ?>
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-slate-50/60">
            <div>
                <div class="flex items-center flex-wrap gap-2">
                    <span class="font-semibold text-slate-900"><?= htmlspecialchars($server['name']) ?></span>
                    <span class="text-sm bg-indigo-50 text-indigo-700 px-2 py-0.5 rounded-full"><?= htmlspecialchars($server['provider']) ?></span>
                    <span class="text-sm bg-slate-100 text-slate-600 px-2 py-0.5 rounded-full"><?= $server['panel_type'] === 'plesk' ? 'Plesk' : 'cPanel' ?></span>
                    <?php $panelConnected = $server['panel_type'] === 'plesk' ? (bool) $server['plesk_password'] : (bool) $server['cpanel_api_token']; ?>
                    <?php if ($panelConnected): ?>
                        <span class="text-sm bg-emerald-50 text-emerald-700 px-2 py-0.5 rounded-full">কানেক্টেড</span>
                    <?php else: ?>
                        <span class="text-sm bg-amber-50 text-amber-700 px-2 py-0.5 rounded-full">কনফিগার করা নেই</span>
                    <?php endif; ?>
                </div>
                <div class="text-sm text-slate-400 mt-0.5"><?= htmlspecialchars(($server['panel_type'] === 'plesk' ? $server['plesk_host'] : $server['cpanel_host']) ?: 'হোস্ট সেট করা নেই') ?> · <?= count($serverSites) ?>টা সাইট</div>
            </div>
            <div class="flex items-center gap-2">
                <form method="post">
                    <?= csrf_field() ?>
                        <input type="hidden" name="action" value="discover_domains">
                    <input type="hidden" name="server_id" value="<?= $server['id'] ?>">
                    <button class="text-sm bg-indigo-600 text-white px-3 py-1.5 rounded-lg hover:bg-indigo-700">ডোমেইন খুঁজুন</button>
                </form>
                <details class="relative">
                    <summary class="list-none text-sm text-slate-500 hover:text-slate-800 cursor-pointer px-2 py-1.5 border rounded-lg select-none">এডিট</summary>
                    <form method="post" class="absolute right-0 mt-1 z-10 w-72 bg-white border border-slate-200 rounded-lg shadow-lg p-4 space-y-2" onchange="if(event.target.name==='panel_type'){this.querySelectorAll('.panel-cpanel').forEach(e=>e.classList.toggle('hidden', event.target.value!=='cpanel'));this.querySelectorAll('.panel-plesk').forEach(e=>e.classList.toggle('hidden', event.target.value!=='plesk'));}">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="edit_server">
                        <input type="hidden" name="id" value="<?= $server['id'] ?>">
                        <input name="name" value="<?= htmlspecialchars($server['name']) ?>" class="w-full border rounded px-2 py-1.5 text-sm">
                        <select name="provider" class="w-full border rounded px-2 py-1.5 text-sm">
                            <?php foreach (['Hostnin', 'HexaZN', 'HostGator', 'Other'] as $p): ?>
                                <option value="<?= $p ?>" <?= $server['provider'] === $p ? 'selected' : '' ?>><?= $p ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="panel_type" class="w-full border rounded px-2 py-1.5 text-sm">
                            <option value="cpanel" <?= $server['panel_type'] !== 'plesk' ? 'selected' : '' ?>>cPanel</option>
                            <option value="plesk" <?= $server['panel_type'] === 'plesk' ? 'selected' : '' ?>>Plesk</option>
                        </select>
                        <input name="cpanel_host" value="<?= htmlspecialchars($server['cpanel_host'] ?? '') ?>" placeholder="cPanel হোস্ট" class="w-full border rounded px-2 py-1.5 text-sm panel-cpanel <?= $server['panel_type'] === 'plesk' ? 'hidden' : '' ?>">
                        <input name="cpanel_username" value="<?= htmlspecialchars($server['cpanel_username'] ?? '') ?>" placeholder="cPanel ইউজারনেম" class="w-full border rounded px-2 py-1.5 text-sm panel-cpanel <?= $server['panel_type'] === 'plesk' ? 'hidden' : '' ?>">
                        <input type="password" name="cpanel_api_token" placeholder="<?= $server['cpanel_api_token'] ? 'নতুন token (খালি রাখলে আগেরটাই থাকবে)' : 'API token' ?>" autocomplete="new-password" class="w-full border rounded px-2 py-1.5 text-sm panel-cpanel <?= $server['panel_type'] === 'plesk' ? 'hidden' : '' ?>">
                        <input name="plesk_host" value="<?= htmlspecialchars($server['plesk_host'] ?? '') ?>" placeholder="Plesk হোস্ট" class="w-full border rounded px-2 py-1.5 text-sm panel-plesk <?= $server['panel_type'] !== 'plesk' ? 'hidden' : '' ?>">
                        <input name="plesk_username" value="<?= htmlspecialchars($server['plesk_username'] ?? '') ?>" placeholder="Plesk ইউজারনেম" class="w-full border rounded px-2 py-1.5 text-sm panel-plesk <?= $server['panel_type'] !== 'plesk' ? 'hidden' : '' ?>">
                        <input type="password" name="plesk_password" placeholder="<?= $server['plesk_password'] ? 'নতুন পাসওয়ার্ড (খালি রাখলে আগেরটাই থাকবে)' : 'Plesk পাসওয়ার্ড' ?>" autocomplete="new-password" class="w-full border rounded px-2 py-1.5 text-sm panel-plesk <?= $server['panel_type'] !== 'plesk' ? 'hidden' : '' ?>">
                        <button class="w-full bg-indigo-600 text-white rounded px-2 py-1.5 text-sm hover:bg-indigo-700">সেভ করুন</button>
                    </form>
                </details>
                <form method="post" onsubmit="return confirm('এই সার্ভার মুছে ফেললে এর অধীনের <?= count($serverSites) ?>টা সাইট ও তাদের সব চেক-হিস্ট্রিও মুছে যাবে। নিশ্চিত?');">
                    <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_server">
                    <input type="hidden" name="id" value="<?= $server['id'] ?>">
                    <button class="text-sm text-red-500 hover:underline px-2 py-1.5">মুছুন</button>
                </form>
            </div>
        </div>

        <?php if ($discoverResult && $discoverResult['server_id'] === (int) $server['id']): ?>
            <div class="px-5 py-4 bg-indigo-50/50 border-b border-indigo-100">
                <?php if ($discoverResult['error']): ?>
                    <div class="text-sm text-red-600"><?= htmlspecialchars($discoverResult['error']) ?></div>
                <?php elseif (empty($discoverResult['domains'])): ?>
                    <div class="text-sm text-slate-500">এই অ্যাকাউন্টে কোনো ডোমেইন পাওয়া যায়নি।</div>
                <?php else: ?>
                    <?php
                        $notAddedCount = count(array_filter($discoverResult['domains'], fn($d) => !in_array(strtolower($d['domain']), array_map(fn($s) => strtolower(parse_url($s['url'], PHP_URL_HOST) ?: ''), $serverSites), true)));
                    ?>
                    <div class="flex items-center justify-between mb-2">
                        <div class="text-sm text-slate-500">ডোমেইন থেকে পাওয়া তালিকা — যেগুলো মনিটর করতে চান, "যোগ করুন" চাপুন:</div>
                        <?php if ($notAddedCount > 0): ?>
                            <form method="post" onsubmit="return confirm('<?= $notAddedCount ?>টা ডোমেইনই একসাথে সাইট হিসেবে যোগ করতে চান? পরে অপ্রয়োজনীয়গুলো মুছে/বন্ধ করে দিতে পারবেন।');">
                                <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_all_domains">
                                <input type="hidden" name="server_id" value="<?= $server['id'] ?>">
                                <button class="text-sm bg-emerald-600 text-white px-3 py-1 rounded-lg hover:bg-emerald-700">সব <?= $notAddedCount ?>টা একসাথে যোগ করুন</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <div class="space-y-1">
                        <?php foreach ($discoverResult['domains'] as $d): ?>
                            <?php $already = in_array(strtolower($d['domain']), array_map(fn($s) => strtolower(parse_url($s['url'], PHP_URL_HOST) ?: ''), $serverSites), true); ?>
                            <div class="flex items-center justify-between bg-white rounded-lg px-3 py-2 border border-slate-100 text-sm">
                                <span><?= htmlspecialchars($d['domain']) ?> <span class="text-sm text-slate-400">(<?= htmlspecialchars($d['type']) ?>)</span></span>
                                <?php if ($already): ?>
                                    <span class="text-sm text-emerald-600">যোগ করা আছে</span>
                                <?php else: ?>
                                    <form method="post">
                                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_site">
                                        <input type="hidden" name="server_id" value="<?= $server['id'] ?>">
                                        <input type="hidden" name="domain" value="<?= htmlspecialchars($d['domain']) ?>">
                                        <input type="hidden" name="name" value="<?= htmlspecialchars($d['domain']) ?>">
                                        <input type="hidden" name="domain_type" value="<?= htmlspecialchars($d['type']) ?>">
                                        <button class="text-sm text-indigo-600 hover:underline">যোগ করুন</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <details class="border-b border-slate-100">
            <summary class="px-5 py-2.5 text-sm text-slate-500 hover:text-slate-800 cursor-pointer select-none">+ ম্যানুয়ালি ডোমেইন যোগ করুন (API ছাড়াই)</summary>
            <form method="post" class="px-5 pb-4 flex flex-wrap items-end gap-2">
                <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_site">
                <input type="hidden" name="server_id" value="<?= $server['id'] ?>">
                <div>
                    <label class="block text-sm text-slate-500 mb-1">ডোমেইন</label>
                    <input name="domain" required placeholder="example.com" class="border rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm text-slate-500 mb-1">নাম (ঐচ্ছিক)</label>
                    <input name="name" placeholder="সাইটের নাম" class="border rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm text-slate-500 mb-1">CMS</label>
                    <select name="cms" class="border rounded-lg px-3 py-2 text-sm">
                        <option value="unknown">অটো-ডিটেক্ট</option>
                        <option value="WordPress">WordPress</option>
                        <option value="Magento">Magento</option>
                    </select>
                </div>
                <button class="bg-slate-800 text-white rounded-lg px-4 py-2 text-sm hover:bg-slate-900">যোগ করুন</button>
            </form>
        </details>

        <div class="sm:hidden space-y-3">
            <?php foreach ($serverSites as $site): ?>
                <div class="border border-slate-200 rounded-lg p-3">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-medium text-slate-800"><?= htmlspecialchars($site['name']) ?></div>
                            <div class="text-sm text-slate-400"><?= htmlspecialchars($site['url']) ?></div>
                        </div>
                        <div class="text-sm shrink-0"><?= $site['is_active'] ? '<span class="text-emerald-600">সক্রিয়</span>' : '<span class="text-slate-400">বন্ধ</span>' ?></div>
                    </div>
                    <form method="post" class="flex items-center gap-1 mt-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_cms">
                        <input type="hidden" name="id" value="<?= $site['id'] ?>">
                        <select name="cms" onchange="this.form.submit()" class="text-sm border rounded px-1.5 py-1">
                            <?php foreach (['unknown' => 'অটো-ডিটেক্ট', 'WordPress' => 'WordPress', 'Magento' => 'Magento'] as $val => $label): ?>
                                <option value="<?= $val ?>" <?= $site['cms'] === $val ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <?php if ($site['cms'] === 'WordPress' && $site['api_key']): ?>
                        <div class="flex items-center gap-1 flex-wrap mt-1">
                            <input type="text" readonly value="<?= htmlspecialchars($site['api_key']) ?>" class="text-sm font-mono border rounded px-2 py-1 w-full" onclick="this.select()">
                            <button type="button" onclick="navigator.clipboard.writeText('<?= htmlspecialchars($site['api_key']) ?>')" class="text-sm text-indigo-600 hover:underline">কপি</button>
                        </div>
                        <form method="post" class="inline" onsubmit="return confirm('নতুন key তৈরি হলে পুরোনো mu-plugin কাজ করবে না। নিশ্চিত?');">
                            <?= csrf_field() ?>
                        <input type="hidden" name="action" value="regenerate_key">
                            <input type="hidden" name="id" value="<?= $site['id'] ?>">
                            <button class="text-sm text-amber-600 hover:underline mt-1">নতুন key বানান</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" class="flex items-center gap-1 mt-2 flex-wrap">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_renewal">
                        <input type="hidden" name="id" value="<?= $site['id'] ?>">
                        <input type="date" name="hosting_renewal_date" value="<?= htmlspecialchars($site['hosting_renewal_date'] ?? '') ?>" class="text-sm border rounded px-2 py-1" title="হোস্টিং রিনিউয়াল ডেট">
                        <input type="number" step="0.01" name="hosting_cost" value="<?= htmlspecialchars($site['hosting_cost'] ?? '') ?>" placeholder="খরচ" class="text-sm border rounded px-2 py-1 w-20" title="খরচ">
                        <input type="text" name="hosting_cost_currency" value="<?= htmlspecialchars($site['hosting_cost_currency'] ?? 'BDT') ?>" placeholder="মুদ্রা" class="text-sm border rounded px-2 py-1 w-14" title="মুদ্রা (যেমন BDT, USD)">
                        <select name="billing_cycle" class="text-sm border rounded px-1 py-1" title="বিলিং চক্র">
                            <option value="">চক্র?</option>
                            <option value="monthly" <?= $site['billing_cycle'] === 'monthly' ? 'selected' : '' ?>>মাসিক</option>
                            <option value="yearly" <?= $site['billing_cycle'] === 'yearly' ? 'selected' : '' ?>>বাৎসরিক</option>
                            <option value="one_time" <?= $site['billing_cycle'] === 'one_time' ? 'selected' : '' ?>>একবার</option>
                        </select>
                        <button class="text-sm text-indigo-600 hover:underline">সেভ</button>
                    </form>
                    <div class="mt-2">
                        <?php if ($site['share_token']): ?>
                            <div class="flex items-center gap-1 flex-wrap">
                                <input type="text" readonly value="<?= htmlspecialchars($shareBaseUrl . $site['share_token']) ?>" class="text-sm font-mono border rounded px-2 py-1 w-full" onclick="this.select()">
                                <button type="button" onclick="navigator.clipboard.writeText('<?= htmlspecialchars($shareBaseUrl . $site['share_token']) ?>')" class="text-sm text-indigo-600 hover:underline">কপি</button>
                            </div>
                            <div class="flex items-center gap-3 mt-1">
                                <form method="post" class="inline" onsubmit="return confirm('লিংক রিজেনারেট করলে পুরোনো লিংক আর কাজ করবে না। নিশ্চিত?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="create_share_link">
                                    <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                    <button class="text-sm text-amber-600 hover:underline">রিজেনারেট</button>
                                </form>
                                <form method="post" class="inline" onsubmit="return confirm('শেয়ার লিংক বন্ধ করতে চান?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="revoke_share_link">
                                    <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                    <button class="text-sm text-red-500 hover:underline">বন্ধ করুন</button>
                                </form>
                            </div>
                        <?php else: ?>
                            <form method="post" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="create_share_link">
                                <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                <button class="text-sm text-indigo-600 hover:underline">🔗 ক্লায়েন্ট শেয়ার লিংক তৈরি করুন</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <div class="flex items-center gap-4 text-sm mt-2">
                        <a href="site_detail.php?id=<?= $site['id'] ?>" class="text-indigo-600 hover:underline">বিস্তারিত</a>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?= $site['id'] ?>">
                            <button class="text-slate-500 hover:underline"><?= $site['is_active'] ? 'বন্ধ করুন' : 'চালু করুন' ?></button>
                        </form>
                        <form method="post" class="inline" onsubmit="return confirm('সাইটটি মুছে ফেলতে চান?');">
                            <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_site">
                            <input type="hidden" name="id" value="<?= $site['id'] ?>">
                            <button class="text-red-500 hover:underline">মুছুন</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (empty($serverSites)): ?>
                <div class="text-center text-slate-400 text-sm p-5">এই সার্ভারে এখনো কোনো সাইট যোগ করা হয়নি — উপর থেকে "ডোমেইন খুঁজুন" চাপুন বা ম্যানুয়ালি যোগ করুন।</div>
            <?php endif; ?>
        </div>

        <div class="hidden sm:block overflow-x-auto">
            <table class="w-full text-base text-left">
                <thead class="bg-slate-50 text-slate-500 text-sm uppercase">
                    <tr>
                        <th class="px-3 py-2.5">নাম</th>
                        <th class="px-3 py-2.5">CMS / API Key</th>
                        <th class="px-3 py-2.5 hidden xl:table-cell">হোস্টিং রিনিউয়াল/খরচ</th>
                        <th class="px-3 py-2.5 hidden xl:table-cell">স্ট্যাটাস</th>
                        <th class="px-3 py-2.5">অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                <?php foreach ($serverSites as $site): ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-3 font-medium text-slate-800 max-w-[220px]">
                            <?= htmlspecialchars($site['name']) ?>
                            <div class="text-sm text-slate-400 truncate"><?= htmlspecialchars($site['url']) ?></div>
                            <div class="text-sm xl:hidden mt-1"><?= $site['is_active'] ? '<span class="text-emerald-600">সক্রিয়</span>' : '<span class="text-slate-400">বন্ধ</span>' ?></div>
                        </td>
                        <td class="px-3 py-3">
                            <form method="post" class="flex items-center gap-1 mb-1">
                                <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_cms">
                                <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                <select name="cms" onchange="this.form.submit()" class="text-sm border rounded px-1.5 py-1">
                                    <?php foreach (['unknown' => 'অটো-ডিটেক্ট', 'WordPress' => 'WordPress', 'Magento' => 'Magento'] as $val => $label): ?>
                                        <option value="<?= $val ?>" <?= $site['cms'] === $val ? 'selected' : '' ?>><?= $label ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                            <?php if ($site['cms'] === 'WordPress' && $site['api_key']): ?>
                                <div class="flex items-center gap-1 flex-wrap">
                                    <input type="text" readonly value="<?= htmlspecialchars($site['api_key']) ?>" class="text-sm font-mono border rounded px-2 py-1 w-full sm:w-36" onclick="this.select()">
                                    <button type="button" onclick="navigator.clipboard.writeText('<?= htmlspecialchars($site['api_key']) ?>')" class="text-sm text-indigo-600 hover:underline">কপি</button>
                                </div>
                                <form method="post" class="inline" onsubmit="return confirm('নতুন key তৈরি হলে পুরোনো mu-plugin কাজ করবে না। নিশ্চিত?');">
                                    <?= csrf_field() ?>
                        <input type="hidden" name="action" value="regenerate_key">
                                    <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                    <button class="text-sm text-amber-600 hover:underline mt-1">নতুন key বানান</button>
                                </form>
                                <div class="text-sm text-slate-400 mt-1">
                                    <a href="wp-agent/sm-monitor.txt" download="sm-monitor.php" class="text-sky-600 underline">mu-plugin</a> ডাউনলোড করে key বসিয়ে দিন
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="px-3 py-3 hidden xl:table-cell">
                            <form method="post" class="flex flex-col items-start gap-1">
                                <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_renewal">
                                <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                <input type="date" name="hosting_renewal_date" value="<?= htmlspecialchars($site['hosting_renewal_date'] ?? '') ?>" class="text-sm border rounded px-2 py-1 w-full" title="হোস্টিং রিনিউয়াল ডেট">
                                <div class="flex items-center gap-1">
                                    <input type="number" step="0.01" name="hosting_cost" value="<?= htmlspecialchars($site['hosting_cost'] ?? '') ?>" placeholder="খরচ" class="text-sm border rounded px-2 py-1 w-16" title="খরচ">
                                    <input type="text" name="hosting_cost_currency" value="<?= htmlspecialchars($site['hosting_cost_currency'] ?? 'BDT') ?>" placeholder="মুদ্রা" class="text-sm border rounded px-2 py-1 w-12" title="মুদ্রা">
                                </div>
                                <select name="billing_cycle" class="text-sm border rounded px-1 py-1 w-full" title="বিলিং চক্র">
                                    <option value="">চক্র?</option>
                                    <option value="monthly" <?= $site['billing_cycle'] === 'monthly' ? 'selected' : '' ?>>মাসিক</option>
                                    <option value="yearly" <?= $site['billing_cycle'] === 'yearly' ? 'selected' : '' ?>>বাৎসরিক</option>
                                    <option value="one_time" <?= $site['billing_cycle'] === 'one_time' ? 'selected' : '' ?>>একবার</option>
                                </select>
                                <button class="text-sm text-indigo-600 hover:underline">সেভ</button>
                            </form>
                        </td>
                        <td class="px-3 py-3 hidden xl:table-cell">
                            <?= $site['is_active'] ? '<span class="text-emerald-600">সক্রিয়</span>' : '<span class="text-slate-400">বন্ধ</span>' ?>
                        </td>
                        <td class="px-3 py-3 whitespace-nowrap">
                            <div class="space-x-2">
                                <a href="site_detail.php?id=<?= $site['id'] ?>" class="text-indigo-600 hover:underline">বিস্তারিত</a>
                                <form method="post" class="inline">
                                    <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                    <button class="text-slate-500 hover:underline"><?= $site['is_active'] ? 'বন্ধ করুন' : 'চালু করুন' ?></button>
                                </form>
                                <form method="post" class="inline" onsubmit="return confirm('সাইটটি মুছে ফেলতে চান?');">
                                    <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_site">
                                    <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                    <button class="text-red-500 hover:underline">মুছুন</button>
                                </form>
                            </div>
                            <div class="mt-1.5">
                                <?php if ($site['share_token']): ?>
                                    <div class="flex items-center gap-1 flex-wrap">
                                        <input type="text" readonly value="<?= htmlspecialchars($shareBaseUrl . $site['share_token']) ?>" class="text-sm font-mono border rounded px-2 py-1 w-40" onclick="this.select()">
                                        <button type="button" onclick="navigator.clipboard.writeText('<?= htmlspecialchars($shareBaseUrl . $site['share_token']) ?>')" class="text-sm text-indigo-600 hover:underline">কপি</button>
                                    </div>
                                    <div class="flex items-center gap-2 mt-1">
                                        <form method="post" class="inline" onsubmit="return confirm('লিংক রিজেনারেট করলে পুরোনো লিংক আর কাজ করবে না। নিশ্চিত?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="create_share_link">
                                            <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                            <button class="text-sm text-amber-600 hover:underline">রিজেনারেট</button>
                                        </form>
                                        <form method="post" class="inline" onsubmit="return confirm('শেয়ার লিংক বন্ধ করতে চান?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="revoke_share_link">
                                            <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                            <button class="text-sm text-red-500 hover:underline">বন্ধ করুন</button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <form method="post" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="create_share_link">
                                        <input type="hidden" name="id" value="<?= $site['id'] ?>">
                                        <button class="text-sm text-indigo-600 hover:underline">🔗 শেয়ার লিংক তৈরি করুন</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($serverSites)): ?>
                    <tr><td colspan="5" class="px-3 py-5 text-center text-slate-400 text-sm">এই সার্ভারে এখনো কোনো সাইট যোগ করা হয়নি — উপর থেকে "ডোমেইন খুঁজুন" চাপুন বা ম্যানুয়ালি যোগ করুন।</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endforeach; ?>
<?php if (empty($servers)): ?>
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-10 text-center text-slate-400 text-sm">
        এখনো কোনো সার্ভার যোগ করা হয়নি। উপরের ফর্ম থেকে প্রথম সার্ভারটা যোগ করুন।
    </div>
<?php endif; ?>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
