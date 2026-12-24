<?php

require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/telegram.php';
require_once __DIR__ . '/includes/mailer.php';

$generalSaved = false;
$emailSaved = false;
$testResult = null;
$testEmailResult = null;
$passwordError = null;
$passwordSaved = false;
$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'save_general') {
        set_setting('telegram_bot_token', trim($_POST['telegram_bot_token'] ?? ''));
        set_setting('telegram_chat_id', trim($_POST['telegram_chat_id'] ?? ''));
        set_setting('ssl_warn_days', (string)(int)($_POST['ssl_warn_days'] ?? 14));
        set_setting('update_warn_days', (string)(int)($_POST['update_warn_days'] ?? 60));
        set_setting('domain_warn_days', (string)(int)($_POST['domain_warn_days'] ?? 30));
        set_setting('hosting_renewal_warn_days', (string)(int)($_POST['hosting_renewal_warn_days'] ?? 14));
        set_setting('magento_latest_version', trim($_POST['magento_latest_version'] ?? ''));
        set_setting('google_safe_browsing_api_key', trim($_POST['google_safe_browsing_api_key'] ?? ''));
        $generalSaved = true;
    } elseif ($action === 'save_email') {
        set_setting('smtp_host', trim($_POST['smtp_host'] ?? ''));
        set_setting('smtp_port', (string)(int)($_POST['smtp_port'] ?? 587));
        set_setting('smtp_encryption', in_array($_POST['smtp_encryption'] ?? 'tls', ['tls', 'ssl', 'none'], true) ? $_POST['smtp_encryption'] : 'tls');
        set_setting('smtp_username', trim($_POST['smtp_username'] ?? ''));
        if (trim($_POST['smtp_password'] ?? '') !== '') {
            set_setting('smtp_password', trim($_POST['smtp_password']));
        }
        set_setting('smtp_from_email', trim($_POST['smtp_from_email'] ?? ''));
        set_setting('smtp_from_name', trim($_POST['smtp_from_name'] ?? 'Server Management'));
        set_setting('alert_email_to', trim($_POST['alert_email_to'] ?? ''));
        $emailSaved = true;
    } elseif ($action === 'test_telegram') {
        $testResult = telegram_send('✅ ServerManagement থেকে টেস্ট মেসেজ। Telegram নোটিফিকেশন ঠিকভাবে কাজ করছে।');
    } elseif ($action === 'test_email') {
        $testEmailResult = send_alert_email('✅ ServerManagement টেস্ট ইমেইল', 'ServerManagement থেকে টেস্ট ইমেইল। SMTP ঠিকভাবে কাজ করছে।');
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
$smtpHostVal = get_setting('smtp_host', '');
$smtpPortVal = get_setting('smtp_port', '587');
$smtpEncryptionVal = get_setting('smtp_encryption', 'tls');
$smtpUsernameVal = get_setting('smtp_username', '');
$smtpPasswordVal = get_setting('smtp_password', '');
$smtpFromEmailVal = get_setting('smtp_from_email', '');
$smtpFromNameVal = get_setting('smtp_from_name', 'Server Management');
$alertEmailToVal = get_setting('alert_email_to', '');

$activeTab = 'general';
if (in_array($action, ['save_email', 'test_email'], true)) {
    $activeTab = 'email';
} elseif ($action === 'change_password') {
    $activeTab = 'password';
}

require __DIR__ . '/includes/layout_top.php';
?>

<div class="max-w-xl">
    <div class="flex gap-2 mb-6 border-b border-slate-200">
        <button type="button" class="settings-tab-btn px-4 py-2 text-sm font-medium border-b-2 -mb-px" data-tab="general">সাধারণ ও Telegram</button>
        <button type="button" class="settings-tab-btn px-4 py-2 text-sm font-medium border-b-2 -mb-px" data-tab="email">ইমেইল অ্যালার্ট (SMTP)</button>
        <button type="button" class="settings-tab-btn px-4 py-2 text-sm font-medium border-b-2 -mb-px" data-tab="password">পাসওয়ার্ড পরিবর্তন</button>
    </div>

    <div class="settings-tab-panel" data-tab="general">
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
        <h2 class="font-semibold text-lg mb-4">সাধারণ ও Telegram</h2>

        <?php if ($generalSaved): ?>
            <div class="bg-emerald-50 text-emerald-700 text-sm p-2 rounded mb-4">সেটিংস সেভ হয়েছে।</div>
        <?php endif; ?>
        <?php if ($testResult !== null): ?>
            <div class="<?= $testResult ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' ?> text-sm p-2 rounded mb-4">
                <?= $testResult ? 'টেস্ট মেসেজ পাঠানো হয়েছে, Telegram চেক করুন।' : 'টেস্ট মেসেজ পাঠানো যায়নি। টোকেন/চ্যাট আইডি চেক করুন।' ?>
            </div>
        <?php endif; ?>

        <form method="post" class="space-y-4">
            <input type="hidden" name="action" value="save_general">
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
    </div>

    <div class="settings-tab-panel" data-tab="email">
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
        <h2 class="font-semibold text-lg mb-4">ইমেইল অ্যালার্ট (SMTP)</h2>

        <?php if ($emailSaved): ?>
            <div class="bg-emerald-50 text-emerald-700 text-sm p-2 rounded mb-4">সেটিংস সেভ হয়েছে।</div>
        <?php endif; ?>
        <?php if ($testEmailResult !== null): ?>
            <div class="<?= $testEmailResult ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' ?> text-sm p-2 rounded mb-4">
                <?= $testEmailResult ? 'টেস্ট ইমেইল পাঠানো হয়েছে, ইনবক্স চেক করুন।' : 'টেস্ট ইমেইল পাঠানো যায়নি। SMTP তথ্য চেক করুন (সার্ভারের error_log-এও বিস্তারিত কারণ পাবেন)।' ?>
            </div>
        <?php endif; ?>

        <form method="post" class="space-y-4">
            <input type="hidden" name="action" value="save_email">
            <div class="grid sm:grid-cols-2 gap-3">
                <div class="sm:col-span-2">
                    <label class="block text-sm text-slate-500 mb-1">SMTP হোস্ট</label>
                    <input name="smtp_host" value="<?= htmlspecialchars($smtpHostVal) ?>" placeholder="smtp.gmail.com" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono">
                </div>
                <div>
                    <label class="block text-sm text-slate-500 mb-1">পোর্ট</label>
                    <input type="number" name="smtp_port" value="<?= htmlspecialchars($smtpPortVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm text-slate-500 mb-1">এনক্রিপশন</label>
                    <select name="smtp_encryption" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                        <?php foreach (['tls' => 'TLS/STARTTLS (587)', 'ssl' => 'SSL (465)', 'none' => 'কোনোটাই না'] as $val => $label): ?>
                            <option value="<?= $val ?>" <?= $smtpEncryptionVal === $val ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm text-slate-500 mb-1">SMTP ইউজারনেম</label>
                    <input name="smtp_username" value="<?= htmlspecialchars($smtpUsernameVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm text-slate-500 mb-1">SMTP পাসওয়ার্ড</label>
                    <input type="password" name="smtp_password" placeholder="<?= $smtpPasswordVal ? 'নতুন পাসওয়ার্ড (খালি রাখলে আগেরটাই থাকবে)' : 'পাসওয়ার্ড / app password' ?>" autocomplete="new-password" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm text-slate-500 mb-1">From ইমেইল</label>
                    <input name="smtp_from_email" value="<?= htmlspecialchars($smtpFromEmailVal) ?>" placeholder="alerts@example.com" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm text-slate-500 mb-1">From নাম</label>
                    <input name="smtp_from_name" value="<?= htmlspecialchars($smtpFromNameVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-sm text-slate-500 mb-1">অ্যালার্ট পাঠানোর ইমেইল ঠিকানা (একাধিক হলে কমা দিয়ে আলাদা করুন)</label>
                    <input type="text" name="alert_email_to" value="<?= htmlspecialchars($alertEmailToVal) ?>" placeholder="you@example.com, teammate@example.com" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                </div>
            </div>
            <button class="bg-indigo-600 text-white rounded px-4 py-2 text-sm font-medium hover:bg-indigo-700">সেভ করুন</button>
        </form>

        <form method="post" class="mt-3">
            <input type="hidden" name="action" value="test_email">
            <button class="border border-indigo-600 text-indigo-600 rounded-lg px-4 py-2 text-sm font-medium hover:bg-indigo-50">টেস্ট ইমেইল পাঠান</button>
        </form>

        <div class="mt-6 text-sm text-slate-500 leading-relaxed">
            <p>Gmail ব্যবহার করলে সাধারণ পাসওয়ার্ড কাজ করবে না — Google অ্যাকাউন্টে 2-Step Verification চালু করে একটা <a href="https://myaccount.google.com/apppasswords" target="_blank" class="text-indigo-600 underline">App Password</a> বানিয়ে সেটা এখানে বসান। হোস্ট: <code>smtp.gmail.com</code>, পোর্ট: <code>587</code>, এনক্রিপশন: TLS।</p>
        </div>
    </div>
    </div>

    <div class="settings-tab-panel" data-tab="password">
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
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
</div>

<script>
(function () {
    var tabs = document.querySelectorAll('.settings-tab-btn');
    var panels = document.querySelectorAll('.settings-tab-panel');

    function showTab(name) {
        tabs.forEach(function (btn) {
            var active = btn.dataset.tab === name;
            btn.classList.toggle('border-indigo-600', active);
            btn.classList.toggle('text-indigo-600', active);
            btn.classList.toggle('border-transparent', !active);
            btn.classList.toggle('text-slate-500', !active);
        });
        panels.forEach(function (panel) {
            panel.style.display = panel.dataset.tab === name ? '' : 'none';
        });
        if (history.replaceState) {
            history.replaceState(null, '', '#' + name);
        }
    }

    tabs.forEach(function (btn) {
        btn.addEventListener('click', function () {
            showTab(btn.dataset.tab);
        });
    });

    var initialTab = window.location.hash ? window.location.hash.slice(1) : <?= json_encode($activeTab) ?>;
    if (!document.querySelector('.settings-tab-panel[data-tab="' + initialTab + '"]')) {
        initialTab = 'general';
    }
    showTab(initialTab);
})();
</script>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
