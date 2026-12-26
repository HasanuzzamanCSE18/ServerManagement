<?php

require_once __DIR__ . '/includes/auth.php';
require_admin();
require_once __DIR__ . '/includes/functions.php';

$db = get_db();
$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $username = trim($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $role = in_array($_POST['role'] ?? 'staff', ['admin', 'staff'], true) ? $_POST['role'] : 'staff';
        $siteIds = array_map('intval', $_POST['site_ids'] ?? []);
        $telegramChatId = trim($_POST['telegram_chat_id'] ?? '') ?: null;
        $notifyEmail = trim($_POST['notify_email'] ?? '') ?: null;

        if ($username === '') {
            $error = 'ইউজারনেম দিতে হবে।';
        } elseif (strlen($password) < 8) {
            $error = 'পাসওয়ার্ড কমপক্ষে ৮ অক্ষরের হতে হবে।';
        } else {
            $existing = $db->prepare('SELECT id FROM users WHERE username = ?');
            $existing->execute([$username]);
            if ($existing->fetch()) {
                $error = 'এই ইউজারনেম ইতিমধ্যে আছে।';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $db->prepare('INSERT INTO users (username, password_hash, role, telegram_chat_id, notify_email) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$username, $hash, $role, $telegramChatId, $notifyEmail]);
                $newUserId = (int) $db->lastInsertId();

                if ($role === 'staff' && !empty($siteIds)) {
                    $insertAssign = $db->prepare('INSERT IGNORE INTO user_sites (user_id, site_id) VALUES (?, ?)');
                    foreach ($siteIds as $siteId) {
                        $insertAssign->execute([$newUserId, $siteId]);
                    }
                }
                $success = "ইউজার \"{$username}\" তৈরি হয়েছে।";
                log_activity('create_user', "ইউজার \"{$username}\" ({$role}) তৈরি করা হয়েছে।", 'user', $newUserId);
            }
        }
    } elseif ($action === 'update_assignment') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $siteIds = array_map('intval', $_POST['site_ids'] ?? []);

        $targetUsername = $db->prepare('SELECT username FROM users WHERE id = ?');
        $targetUsername->execute([$userId]);
        $targetUsernameVal = $targetUsername->fetchColumn() ?: "#{$userId}";

        $db->prepare('DELETE FROM user_sites WHERE user_id = ?')->execute([$userId]);
        if (!empty($siteIds)) {
            $insertAssign = $db->prepare('INSERT IGNORE INTO user_sites (user_id, site_id) VALUES (?, ?)');
            foreach ($siteIds as $siteId) {
                $insertAssign->execute([$userId, $siteId]);
            }
        }
        $success = 'দায়িত্ব আপডেট হয়েছে।';
        log_activity('update_assignment', "\"{$targetUsernameVal}\"-এর সাইট দায়িত্ব আপডেট হয়েছে (" . count($siteIds) . "টা সাইট)।", 'user', $userId);
    } elseif ($action === 'reset_password') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $newPassword = (string) ($_POST['new_password'] ?? '');

        if (strlen($newPassword) < 8) {
            $error = 'পাসওয়ার্ড কমপক্ষে ৮ অক্ষরের হতে হবে।';
        } else {
            $targetUsername = $db->prepare('SELECT username FROM users WHERE id = ?');
            $targetUsername->execute([$userId]);
            $targetUsernameVal = $targetUsername->fetchColumn() ?: "#{$userId}";

            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $userId]);
            $success = 'পাসওয়ার্ড রিসেট হয়েছে।';
            log_activity('reset_password', "\"{$targetUsernameVal}\"-এর পাসওয়ার্ড রিসেট করা হয়েছে।", 'user', $userId);
        }
    } elseif ($action === 'update_contact') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $telegramChatId = trim($_POST['telegram_chat_id'] ?? '') ?: null;
        $notifyEmail = trim($_POST['notify_email'] ?? '') ?: null;

        $targetUsername = $db->prepare('SELECT username FROM users WHERE id = ?');
        $targetUsername->execute([$userId]);
        $targetUsernameVal = $targetUsername->fetchColumn() ?: "#{$userId}";

        $db->prepare('UPDATE users SET telegram_chat_id = ?, notify_email = ? WHERE id = ?')
            ->execute([$telegramChatId, $notifyEmail, $userId]);
        $success = 'অ্যালার্ট কন্ট্যাক্ট আপডেট হয়েছে।';
        log_activity('update_contact', "\"{$targetUsernameVal}\"-এর অ্যালার্ট কন্ট্যাক্ট আপডেট করা হয়েছে।", 'user', $userId);
    } elseif ($action === 'delete_user') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $currentUserId = (int) current_user()['id'];

        if ($userId === $currentUserId) {
            $error = 'নিজের অ্যাকাউন্ট নিজে ডিলিট করা যাবে না।';
        } else {
            $adminCount = (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
            $targetRole = $db->prepare('SELECT role, username FROM users WHERE id = ?');
            $targetRole->execute([$userId]);
            $targetRow = $targetRole->fetch();
            $targetRoleVal = $targetRow['role'] ?? null;

            if ($targetRoleVal === 'admin' && $adminCount <= 1) {
                $error = 'শেষ অ্যাডমিন অ্যাকাউন্ট ডিলিট করা যাবে না।';
            } else {
                $db->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
                $success = 'ইউজার ডিলিট হয়েছে।';
                log_activity('delete_user', "ইউজার \"{$targetRow['username']}\" ডিলিট করা হয়েছে।", 'user', $userId);
            }
        }
    }
}

$users = $db->query('SELECT * FROM users ORDER BY role ASC, username ASC')->fetchAll();

$sites = $db->query(sites_select_sql() . ' ORDER BY servers.name ASC, sites.name ASC')->fetchAll();
$sitesByServer = [];
foreach ($sites as $site) {
    $sitesByServer[$site['server_name']][] = $site;
}

$assignmentsByUser = [];
foreach ($db->query('SELECT user_id, site_id FROM user_sites') as $row) {
    $assignmentsByUser[$row['user_id']][] = (int) $row['site_id'];
}

$editUserId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;

require __DIR__ . '/includes/layout_top.php';
?>

<div class="max-w-3xl">
    <h1 class="text-2xl font-bold text-slate-900 mb-6">ইউজার ম্যানেজমেন্ট</h1>

    <?php if ($success): ?>
        <div class="bg-emerald-50 text-emerald-700 text-sm p-3 rounded-lg mb-4"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="bg-red-50 text-red-600 text-sm p-3 rounded-lg mb-4"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
        <h2 class="font-semibold text-lg mb-4">নতুন ইউজার তৈরি করুন</h2>
        <form method="post" class="space-y-4">
            <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_user">
            <div class="grid sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm text-slate-500 mb-1">ইউজারনেম</label>
                    <input name="username" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm text-slate-500 mb-1">পাসওয়ার্ড (কমপক্ষে ৮ অক্ষর)</label>
                    <input type="password" name="password" required minlength="8" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-sm text-slate-500 mb-1">ভূমিকা (Role)</label>
                    <select name="role" id="create-role" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm"
                        onchange="document.getElementById('create-site-picker').classList.toggle('hidden', this.value !== 'staff')">
                        <option value="staff">স্টাফ — শুধু নির্দিষ্ট কিছু সাইটের দায়িত্বে থাকবে</option>
                        <option value="admin">অ্যাডমিন — সবকিছু দেখতে ও পরিবর্তন করতে পারবে</option>
                    </select>
                </div>
            </div>

            <div class="grid sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm text-slate-500 mb-1">Telegram Chat ID (ঐচ্ছিক — নিজের অ্যালার্টের জন্য)</label>
                    <input name="telegram_chat_id" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" placeholder="123456789">
                </div>
                <div>
                    <label class="block text-sm text-slate-500 mb-1">নোটিফিকেশন ইমেইল (ঐচ্ছিক)</label>
                    <input type="email" name="notify_email" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" placeholder="staff@example.com">
                </div>
            </div>

            <div id="create-site-picker">
                <label class="block text-sm text-slate-500 mb-2">কোন সাইটগুলোর দায়িত্ব দিতে চান</label>
                <div class="border border-slate-200 rounded-lg p-3 max-h-80 overflow-y-auto space-y-3">
                    <?php foreach ($sitesByServer as $serverName => $serverSites): ?>
                        <div>
                            <p class="text-xs font-semibold text-slate-400 uppercase mb-1"><?= htmlspecialchars($serverName) ?></p>
                            <?php foreach ($serverSites as $site): ?>
                                <label class="flex items-center gap-2 text-sm py-0.5">
                                    <input type="checkbox" name="site_ids[]" value="<?= $site['id'] ?>">
                                    <?= htmlspecialchars($site['name']) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <button class="bg-indigo-600 text-white rounded px-4 py-2 text-sm font-medium hover:bg-indigo-700">ইউজার তৈরি করুন</button>
        </form>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <h2 class="font-semibold text-lg p-6 pb-0">সব ইউজার</h2>
        <div class="divide-y divide-slate-100">
            <?php foreach ($users as $user): ?>
                <?php
                    $assignedIds = $assignmentsByUser[$user['id']] ?? [];
                    $isEditing = $editUserId === (int) $user['id'];
                ?>
                <div class="p-6">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <div class="flex items-center gap-2">
                            <span class="font-medium text-slate-900"><?= htmlspecialchars($user['username']) ?></span>
                            <span class="text-xs px-2 py-0.5 rounded-full <?= $user['role'] === 'admin' ? 'bg-indigo-50 text-indigo-600' : 'bg-slate-100 text-slate-600' ?>">
                                <?= $user['role'] === 'admin' ? 'অ্যাডমিন' : 'স্টাফ' ?>
                            </span>
                            <?php if ($user['role'] === 'staff'): ?>
                                <span class="text-xs text-slate-400"><?= count($assignedIds) ?>টা সাইটের দায়িত্বে</span>
                            <?php endif; ?>
                            <?php if (!empty($user['telegram_chat_id']) || !empty($user['notify_email'])): ?>
                                <span class="text-xs text-emerald-600">🔔 নিজস্ব অ্যালার্ট সেট করা আছে</span>
                            <?php endif; ?>
                        </div>
                        <div class="flex items-center gap-3 text-sm">
                            <?php if ($user['role'] === 'staff'): ?>
                                <a href="users.php?edit=<?= $user['id'] ?>#edit-<?= $user['id'] ?>" class="text-indigo-600 hover:underline">দায়িত্ব সম্পাদনা</a>
                            <?php endif; ?>
                            <button type="button" class="text-indigo-600 hover:underline" onclick="document.getElementById('contact-<?= $user['id'] ?>').classList.toggle('hidden')">অ্যালার্ট কন্ট্যাক্ট</button>
                            <button type="button" class="text-indigo-600 hover:underline" onclick="document.getElementById('reset-pw-<?= $user['id'] ?>').classList.toggle('hidden')">পাসওয়ার্ড রিসেট</button>
                            <?php if ((int) $user['id'] !== (int) current_user()['id']): ?>
                                <form method="post" onsubmit="return confirm('এই ইউজার ডিলিট করতে চান?');">
                                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_user">
                                    <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                    <button class="text-red-600 hover:underline">ডিলিট</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <form method="post" id="contact-<?= $user['id'] ?>" class="hidden mt-3 flex items-center gap-2 flex-wrap">
                        <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_contact">
                        <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                        <input name="telegram_chat_id" value="<?= htmlspecialchars($user['telegram_chat_id'] ?? '') ?>" placeholder="Telegram Chat ID" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm">
                        <input type="email" name="notify_email" value="<?= htmlspecialchars($user['notify_email'] ?? '') ?>" placeholder="নোটিফিকেশন ইমেইল" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm">
                        <button class="bg-indigo-600 text-white rounded px-3 py-1.5 text-sm font-medium hover:bg-indigo-700">সেভ</button>
                    </form>

                    <form method="post" id="reset-pw-<?= $user['id'] ?>" class="hidden mt-3 flex items-center gap-2">
                        <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reset_password">
                        <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                        <input type="password" name="new_password" placeholder="নতুন পাসওয়ার্ড (কমপক্ষে ৮ অক্ষর)" minlength="8" required class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm">
                        <button class="bg-indigo-600 text-white rounded px-3 py-1.5 text-sm font-medium hover:bg-indigo-700">সেভ</button>
                    </form>

                    <?php if ($isEditing): ?>
                        <form method="post" id="edit-<?= $user['id'] ?>" class="mt-4 border-t border-slate-100 pt-4">
                            <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_assignment">
                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                            <p class="text-sm text-slate-500 mb-2"><?= htmlspecialchars($user['username']) ?> — কোন সাইটের দায়িত্বে থাকবে</p>
                            <div class="border border-slate-200 rounded-lg p-3 max-h-80 overflow-y-auto space-y-3">
                                <?php foreach ($sitesByServer as $serverName => $serverSites): ?>
                                    <div>
                                        <p class="text-xs font-semibold text-slate-400 uppercase mb-1"><?= htmlspecialchars($serverName) ?></p>
                                        <?php foreach ($serverSites as $site): ?>
                                            <label class="flex items-center gap-2 text-sm py-0.5">
                                                <input type="checkbox" name="site_ids[]" value="<?= $site['id'] ?>" <?= in_array((int) $site['id'], $assignedIds, true) ? 'checked' : '' ?>>
                                                <?= htmlspecialchars($site['name']) ?>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <button class="mt-3 bg-indigo-600 text-white rounded px-4 py-2 text-sm font-medium hover:bg-indigo-700">সেভ করুন</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
