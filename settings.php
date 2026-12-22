<?php

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/telegram.php';

$saved = false;
$testResult = null;
$passwordError = null;
$passwordSaved = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        set_setting('telegram_bot_token', trim($_POST['telegram_bot_token'] ?? ''));
        set_setting('telegram_chat_id', trim($_POST['telegram_chat_id'] ?? ''));
        set_setting('ssl_warn_days', (string)(int)($_POST['ssl_warn_days'] ?? 14));
        set_setting('update_warn_days', (string)(int)($_POST['update_warn_days'] ?? 60));
        set_setting('domain_warn_days', (string)(int)($_POST['domain_warn_days'] ?? 30));
        set_setting('hosting_renewal_warn_days', (string)(int)($_POST['hosting_renewal_warn_days'] ?? 14));
        set_setting('magento_latest_version', trim($_POST['magento_latest_version'] ?? ''));
        set_setting('google_safe_browsing_api_key', trim($_POST['google_safe_browsing_api_key'] ?? ''));
        $saved = true;
    } elseif ($action === 'test_telegram') {
        $testResult = telegram_send('✅ ServerManagement থেকে টেস্ট মেসেজ। Telegram নোটিফিকেশন ঠিকভাবে কাজ করছে।');
    } elseif ($action === 'change_password') {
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
        }
    }
}

$tokenVal = get_setting('telegram_bot_token');
$chatIdVal = get_setting('telegram_chat_id');
$sslWarnVal = get_setting('ssl_warn_days', '14');
$updateWarnVal = get_setting('update_warn_days', '60');
$domainWarnVal = get_setting('domain_warn_days', '30');
$hostingWarnVal = get_setting('hosting_renewal_warn_days', '14');
$magentoLatestVal = get_setting('magento_latest_version', '');
$safeBrowsingKeyVal = get_setting('google_safe_browsing_api_key', '');

require __DIR__ . '/includes/layout_top.php';
?>

<div class="max-w-xl">
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
        <h2 class="font-semibold text-lg mb-4">সেটিংস</h2>

        <?php if ($saved): ?>
            <div class="bg-emerald-50 text-emerald-700 text-sm p-2 rounded mb-4">সেটিংস সেভ হয়েছে।</div>
        <?php endif; ?>
        <?php if ($testResult !== null): ?>
            <div class="<?= $testResult ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' ?> text-sm p-2 rounded mb-4">
                <?= $testResult ? 'টেস্ট মেসেজ পাঠানো হয়েছে, Telegram চেক করুন।' : 'টেস্ট মেসেজ পাঠানো যায়নি। টোকেন/চ্যাট আইডি চেক করুন।' ?>
            </div>
        <?php endif; ?>

        <form method="post" class="space-y-4">
            <input type="hidden" name="action" value="save">
            <div>
                <label class="block text-sm text-slate-500 mb-1">Telegram Bot Token</label>
                <input name="telegram_bot_token" value="<?= htmlspecialchars($tokenVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="123456:ABC-DEF...">
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">Telegram Chat ID</label>
                <input name="telegram_chat_id" value="<?= htmlspecialchars($chatIdVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono" placeholder="123456789">
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">SSL এক্সপায়ারির কত দিন আগে Warning (দিন)</label>
                <input type="number" name="ssl_warn_days" value="<?= htmlspecialchars($sslWarnVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">আপডেট কত দিন পুরোনো হলে Warning (দিন)</label>
                <input type="number" name="update_warn_days" value="<?= htmlspecialchars($updateWarnVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">ডোমেইন এক্সপায়ারির কত দিন আগে Warning (দিন)</label>
                <input type="number" name="domain_warn_days" value="<?= htmlspecialchars($domainWarnVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">হোস্টিং রিনিউয়ালের কত দিন আগে Warning (দিন)</label>
                <input type="number" name="hosting_renewal_warn_days" value="<?= htmlspecialchars($hostingWarnVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">Magento সর্বশেষ স্টেবল ভার্সন (ঐচ্ছিক, ম্যানুয়ালি আপডেট করতে হবে)</label>
                <input type="text" name="magento_latest_version" value="<?= htmlspecialchars($magentoLatestVal) ?>" placeholder="যেমনঃ 2.4.7" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                <p class="text-sm text-slate-400 mt-1">Magento-এর কোনো automatic update-check API নেই, তাই এখানে সর্বশেষ ভার্সনটা মাঝে মাঝে ম্যানুয়ালি বসিয়ে দিলে ড্যাশবোর্ড তুলনা করে দেখাবে। সর্বশেষ ভার্সন <a href="https://experienceleague.adobe.com/en/docs/commerce-operations/release/notes/overview" target="_blank" class="text-indigo-600 underline">এখানে</a> দেখুন।</p>
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">Google Safe Browsing API Key (ঐচ্ছিক — ব্ল্যাকলিস্ট চেকের জন্য)</label>
                <input type="password" name="google_safe_browsing_api_key" value="<?= htmlspecialchars($safeBrowsingKeyVal) ?>" placeholder="AIza..." class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono">
                <p class="text-sm text-slate-400 mt-1">সাইট malware/phishing হিসেবে Google-এ ব্ল্যাকলিস্টেড কিনা চেক করতে একটা ফ্রি API key লাগবে। <a href="https://developers.google.com/safe-browsing/v4/get-started" target="_blank" class="text-indigo-600 underline">Google Cloud Console</a> থেকে "Safe Browsing API" এনাবল করে একটা API key বানিয়ে এখানে বসান। খালি রাখলে এই চেকটা স্কিপ হয়ে যাবে।</p>
            </div>
            <button class="bg-indigo-600 text-white rounded px-4 py-2 text-sm font-medium hover:bg-indigo-700">সেভ করুন</button>
        </form>

        <form method="post" class="mt-3">
            <input type="hidden" name="action" value="test_telegram">
            <button class="border border-indigo-600 text-indigo-600 rounded-lg px-4 py-2 text-sm font-medium hover:bg-indigo-50">Telegram টেস্ট মেসেজ পাঠান</button>
        </form>

        <div class="mt-6 text-sm text-slate-500 leading-relaxed">
            <p class="font-semibold mb-1">Telegram Bot Token কীভাবে পাবেন:</p>
            <p>Telegram-এ <b>@BotFather</b> কে মেসেজ দিয়ে <code>/newbot</code> কমান্ড চালান, bot token পেয়ে যাবেন। Chat ID পেতে <b>@userinfobot</b> কে মেসেজ দিন।</p>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mt-6">
        <h2 class="font-semibold text-lg mb-4">পাসওয়ার্ড পরিবর্তন</h2>

        <?php if ($passwordSaved): ?>
            <div class="bg-emerald-50 text-emerald-700 text-sm p-2 rounded mb-4">পাসওয়ার্ড সফলভাবে পরিবর্তন হয়েছে।</div>
        <?php endif; ?>
        <?php if ($passwordError): ?>
            <div class="bg-red-50 text-red-600 text-sm p-2 rounded mb-4"><?= htmlspecialchars($passwordError) ?></div>
        <?php endif; ?>

        <form method="post" class="space-y-4">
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
