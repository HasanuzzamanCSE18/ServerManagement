<?php

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/functions.php';

$passwordError = null;
$passwordSaved = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    verify_csrf();
    $currentPassword = (string) ($_POST['current_password'] ?? '');
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    $user = current_user();
    $stmt = get_db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$user['id']]);
    $userRow = $stmt->fetch();

    if (!$userRow || !password_verify($currentPassword, $userRow['password_hash'])) {
        $passwordError = 'বর্তমান পাসওয়ার্ড ভুল।';
    } elseif (strlen($newPassword) < 8) {
        $passwordError = 'নতুন পাসওয়ার্ড কমপক্ষে ৮ অক্ষরের হতে হবে।';
    } elseif ($newPassword !== $confirmPassword) {
        $passwordError = 'নতুন পাসওয়ার্ড ও কনফার্ম পাসওয়ার্ড মিলছে না।';
    } else {
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        get_db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, $user['id']]);
        $passwordSaved = true;
        log_activity('change_own_password', 'নিজের পাসওয়ার্ড পরিবর্তন করেছে।', 'user', (int) $user['id']);
    }
}

require __DIR__ . '/includes/layout_top.php';
?>

<div class="max-w-xl">
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
        <h2 class="font-semibold text-lg mb-4">পাসওয়ার্ড পরিবর্তন</h2>

        <?php if ($passwordSaved): ?>
            <div class="bg-emerald-50 text-emerald-700 text-sm p-2 rounded mb-4">পাসওয়ার্ড সফলভাবে পরিবর্তন হয়েছে।</div>
        <?php endif; ?>
        <?php if ($passwordError): ?>
            <div class="bg-red-50 text-red-600 text-sm p-2 rounded mb-4"><?= htmlspecialchars($passwordError) ?></div>
        <?php endif; ?>

        <form method="post" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">
            <div>
                <label class="block text-sm text-slate-500 mb-1">বর্তমান পাসওয়ার্ড</label>
                <input type="password" name="current_password" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">নতুন পাসওয়ার্ড (কমপক্ষে ৮ অক্ষর)</label>
                <input type="password" name="new_password" required minlength="8" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">নতুন পাসওয়ার্ড আবার লিখুন</label>
                <input type="password" name="confirm_password" required minlength="8" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <button class="bg-indigo-600 text-white rounded px-4 py-2 text-sm font-medium hover:bg-indigo-700">পাসওয়ার্ড পরিবর্তন করুন</button>
        </form>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
