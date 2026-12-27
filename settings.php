<?php

require_once __DIR__ . '/includes/auth.php';
require_admin();
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/telegram.php';
require_once __DIR__ . '/includes/mailer.php';

$generalSaved = false;
$emailSaved = false;
$weeklySummarySaved = false;
$backupSaved = false;
$testResult = null;
$testEmailResult = null;
$weeklySummaryTestResult = null;
$backupRunResult = null;
$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if ($action === 'save_general') {
        set_setting('telegram_bot_token', trim($_POST['telegram_bot_token'] ?? ''));
        set_setting('telegram_chat_id', trim($_POST['telegram_chat_id'] ?? ''));
        set_setting('ssl_warn_days', (string)(int)($_POST['ssl_warn_days'] ?? 14));
        set_setting('update_warn_days', (string)(int)($_POST['update_warn_days'] ?? 60));
        set_setting('domain_warn_days', (string)(int)($_POST['domain_warn_days'] ?? 30));
        set_setting('hosting_renewal_warn_days', (string)(int)($_POST['hosting_renewal_warn_days'] ?? 14));
        set_setting('alert_repeat_hours', (string)max(1, (int)($_POST['alert_repeat_hours'] ?? 24)));
        set_setting('backup_warn_days', (string)(int)($_POST['backup_warn_days'] ?? 7));
        set_setting('check_interval_minutes', (string) max(1, (int) ($_POST['check_interval_minutes'] ?? 60)));
        set_setting('magento_latest_version', trim($_POST['magento_latest_version'] ?? ''));
        set_setting('google_safe_browsing_api_key', trim($_POST['google_safe_browsing_api_key'] ?? ''));
        $generalSaved = true;
        log_activity('save_settings', 'সাধারণ ও Telegram সেটিংস আপডেট করা হয়েছে।', 'settings');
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
        log_activity('save_settings', 'ইমেইল অ্যালার্ট (SMTP) সেটিংস আপডেট করা হয়েছে।', 'settings');
    } elseif ($action === 'test_telegram') {
        $testResult = telegram_send('✅ ServerManagement থেকে টেস্ট মেসেজ। Telegram নোটিফিকেশন ঠিকভাবে কাজ করছে।');
    } elseif ($action === 'test_email') {
        $testEmailResult = send_alert_email('✅ ServerManagement টেস্ট ইমেইল', 'ServerManagement থেকে টেস্ট ইমেইল। SMTP ঠিকভাবে কাজ করছে।');
    } elseif ($action === 'save_weekly_summary') {
        set_setting('weekly_summary_enabled', isset($_POST['weekly_summary_enabled']) ? '1' : '0');
        set_setting('weekly_summary_day', (string) max(0, min(6, (int) ($_POST['weekly_summary_day'] ?? 1))));
        $weeklySummarySaved = true;
        log_activity('save_settings', 'সাপ্তাহিক সামারি রিপোর্টের সেটিংস আপডেট করা হয়েছে।', 'settings');
    } elseif ($action === 'test_weekly_summary') {
        $weeklySummaryTestResult = send_weekly_summary_now();
        log_activity('test_weekly_summary', 'সাপ্তাহিক সামারি রিপোর্টের টেস্ট পাঠানো হয়েছে।', 'settings');
    } elseif ($action === 'save_backup') {
        set_setting('backup_enabled', isset($_POST['backup_enabled']) ? '1' : '0');
        set_setting('backup_retention_days', (string) max(1, (int) ($_POST['backup_retention_days'] ?? 14)));
        set_setting('backup_dir', trim($_POST['backup_dir'] ?? ''));
        $backupSaved = true;
        log_activity('save_settings', 'ডেটাবেজ ব্যাকআপ সেটিংস আপডেট করা হয়েছে।', 'settings');
    } elseif ($action === 'run_backup_now') {
        $backupRunResult = run_database_backup();
        if (!empty($backupRunResult['skipped'])) {
            // Feature is turned off; nothing to log.
        } elseif ($backupRunResult['success']) {
            log_activity('db_backup', 'ম্যানুয়ালি ডেটাবেজ ব্যাকআপ নেওয়া হয়েছে: ' . $backupRunResult['file']);
        } else {
            log_activity('db_backup_failed', 'ম্যানুয়াল ডেটাবেজ ব্যাকআপ ব্যর্থ হয়েছে: ' . $backupRunResult['error']);
        }
    }
}

$tokenVal = get_setting('telegram_bot_token');
$chatIdVal = get_setting('telegram_chat_id');
$sslWarnVal = get_setting('ssl_warn_days', '14');
$updateWarnVal = get_setting('update_warn_days', '60');
$domainWarnVal = get_setting('domain_warn_days', '30');
$hostingWarnVal = get_setting('hosting_renewal_warn_days', '14');
$alertRepeatHoursVal = get_setting('alert_repeat_hours', '24');
$backupWarnDaysVal = get_setting('backup_warn_days', '7');
$checkIntervalVal = get_setting('check_interval_minutes', '60');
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
$weeklySummaryEnabledVal = get_setting('weekly_summary_enabled', '1') === '1';
$weeklySummaryDayVal = (int) get_setting('weekly_summary_day', '1');
$lastWeeklySummarySentVal = get_setting('last_weekly_summary_sent', '');
$weekDayLabels = ['রবিবার', 'সোমবার', 'মঙ্গলবার', 'বুধবার', 'বৃহস্পতিবার', 'শুক্রবার', 'শনিবার'];
$backupEnabledVal = get_setting('backup_enabled', '1') === '1';
$backupRetentionVal = (int) get_setting('backup_retention_days', '14');
$backupDirVal = get_setting('backup_dir', '');
$backupDirDefault = realpath(__DIR__ . '/database/backups') ?: (__DIR__ . '/database/backups');
$lastBackupAtVal = get_setting('last_db_backup_at', '');
$lastBackupFileVal = get_setting('last_db_backup_file', '');
$lastBackupSizeVal = (int) get_setting('last_db_backup_size', '0');

$activeTab = 'general';
if (in_array($action, ['save_email', 'test_email'], true)) {
    $activeTab = 'email';
} elseif (in_array($action, ['save_weekly_summary', 'test_weekly_summary'], true)) {
    $activeTab = 'weekly';
} elseif (in_array($action, ['save_backup', 'run_backup_now'], true)) {
    $activeTab = 'backup';
}

require __DIR__ . '/includes/layout_top.php';
?>

<div class="max-w-xl">
    <div class="flex gap-2 mb-6 border-b border-slate-200">
        <button type="button" class="settings-tab-btn px-4 py-2 text-sm font-medium border-b-2 -mb-px" data-tab="general">সাধারণ ও Telegram</button>
        <button type="button" class="settings-tab-btn px-4 py-2 text-sm font-medium border-b-2 -mb-px" data-tab="email">ইমেইল অ্যালার্ট (SMTP)</button>
        <button type="button" class="settings-tab-btn px-4 py-2 text-sm font-medium border-b-2 -mb-px" data-tab="weekly">সাপ্তাহিক রিপোর্ট</button>
        <button type="button" class="settings-tab-btn px-4 py-2 text-sm font-medium border-b-2 -mb-px" data-tab="backup">ডেটাবেজ ব্যাকআপ</button>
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
            <?= csrf_field() ?>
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
                <label class="block text-sm text-slate-500 mb-1">একই সমস্যার জন্য কত ঘণ্টা পরপর আবার Alert পাঠাবে (repeat reminder)</label>
                <input type="number" name="alert_repeat_hours" min="1" value="<?= htmlspecialchars($alertRepeatHoursVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                <p class="text-sm text-slate-400 mt-1">সমস্যার অবস্থা (যেমন green → yellow → red) বদলালে সাথে সাথেই Alert যাবে। অবস্থা একই থাকলে (যেমন একটানা red) বারবার cron চললেও এই সময়ের আগে আবার Alert যাবে না — ইনবক্স/Telegram স্প্যাম হওয়া বন্ধ করতে।</p>
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">cPanel native ব্যাকআপ কত দিন পুরনো হলে Warning (দিন)</label>
                <input type="number" name="backup_warn_days" min="1" value="<?= htmlspecialchars($backupWarnDaysVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                <p class="text-sm text-slate-400 mt-1">এটা শুধু cPanel-এর নিজস্ব "Backup" ফিচার (WHM-এর pkgacct ব্যাকআপ) দেখতে পায় — JetBackup বা অন্য থার্ড-পার্টি ব্যাকআপ সিস্টেম ব্যবহার করলে এই চেক "পাওয়া যায়নি" দেখাবে, যার মানে এই না যে ব্যাকআপ আসলেই নেই। cPanel API token-এ "Backup" স্কোপ যোগ করা থাকলেই এটা কাজ করবে — সাইট পেজে প্রতিটা সাইটের বিস্তারিততে দেখা যাবে।</p>
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">Site check cron কত মিনিট পরপর চলার কথা (Windows Task Scheduler-এর সাথে মিলিয়ে)</label>
                <input type="number" name="check_interval_minutes" min="1" value="<?= htmlspecialchars($checkIntervalVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                <p class="text-sm text-slate-400 mt-1">ড্যাশবোর্ডে একটা ছোট ইন্ডিকেটর দেখাবে cron শেষ কবে চলেছে। এই সময়ের দ্বিগুণের বেশি সময় পার হয়ে গেলে ওটা Warning দেখাবে — মানে cron (Task Scheduler) হয়তো বন্ধ হয়ে গেছে বা এরর দিচ্ছে।</p>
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
            <?= csrf_field() ?>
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
            <?= csrf_field() ?>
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
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="test_email">
            <button class="border border-indigo-600 text-indigo-600 rounded-lg px-4 py-2 text-sm font-medium hover:bg-indigo-50">টেস্ট ইমেইল পাঠান</button>
        </form>

        <div class="mt-6 text-sm text-slate-500 leading-relaxed">
            <p>Gmail ব্যবহার করলে সাধারণ পাসওয়ার্ড কাজ করবে না — Google অ্যাকাউন্টে 2-Step Verification চালু করে একটা <a href="https://myaccount.google.com/apppasswords" target="_blank" class="text-indigo-600 underline">App Password</a> বানিয়ে সেটা এখানে বসান। হোস্ট: <code>smtp.gmail.com</code>, পোর্ট: <code>587</code>, এনক্রিপশন: TLS।</p>
        </div>
    </div>
    </div>

    <div class="settings-tab-panel" data-tab="weekly">
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
        <h2 class="font-semibold text-lg mb-4">সাপ্তাহিক সামারি রিপোর্ট</h2>
        <p class="text-sm text-slate-500 mb-4">শুধু সমস্যা হলে অ্যালার্টের পাশাপাশি, সপ্তাহে একবার সব সাইটের সার্বিক অবস্থা (আপটাইম, আপডেট, মেয়াদ-শেষ ইত্যাদি) সামারি করে Telegram ও ইমেইলে পাঠানো হবে। ইমেইল/Telegram ঠিকানা উপরের ট্যাব থেকেই নেওয়া হবে।</p>

        <?php if ($weeklySummarySaved): ?>
            <div class="bg-emerald-50 text-emerald-700 text-sm p-2 rounded mb-4">সেটিংস সেভ হয়েছে।</div>
        <?php endif; ?>
        <?php if ($weeklySummaryTestResult !== null): ?>
            <div class="<?= ($weeklySummaryTestResult['email_ok'] || $weeklySummaryTestResult['telegram_ok']) ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' ?> text-sm p-2 rounded mb-4">
                টেস্ট রিপোর্ট পাঠানো হয়েছে — ইমেইল: <?= $weeklySummaryTestResult['email_ok'] ? 'সফল ✅' : 'স্কিপ/ব্যর্থ (SMTP সেটআপ চেক করুন)' ?>,
                Telegram: <?= $weeklySummaryTestResult['telegram_ok'] ? 'সফল ✅' : 'স্কিপ/ব্যর্থ (Telegram সেটআপ চেক করুন)' ?>
            </div>
        <?php endif; ?>

        <form method="post" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_weekly_summary">
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="weekly_summary_enabled" <?= $weeklySummaryEnabledVal ? 'checked' : '' ?> class="rounded border-slate-300">
                সাপ্তাহিক সামারি রিপোর্ট সক্রিয় রাখুন
            </label>
            <div>
                <label class="block text-sm text-slate-500 mb-1">সপ্তাহের কোন দিন পাঠাবে</label>
                <select name="weekly_summary_day" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
                    <?php foreach ($weekDayLabels as $dayNum => $dayLabel): ?>
                        <option value="<?= $dayNum ?>" <?= $weeklySummaryDayVal === $dayNum ? 'selected' : '' ?>><?= $dayLabel ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="text-sm text-slate-400 mt-1">cron/weekly_summary.php প্রতিদিন চালানো থাকলেও এই দিনেই শুধু একবার রিপোর্ট পাঠাবে। cron/run_weekly_summary.bat ফাইলটা Windows Task Scheduler-এ প্রতিদিন একবার চালানোর জন্য সেট করুন।</p>
            </div>
            <button class="bg-indigo-600 text-white rounded px-4 py-2 text-sm font-medium hover:bg-indigo-700">সেভ করুন</button>
        </form>

        <form method="post" class="mt-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="test_weekly_summary">
            <button class="border border-indigo-600 text-indigo-600 rounded-lg px-4 py-2 text-sm font-medium hover:bg-indigo-50">এখনই টেস্ট রিপোর্ট পাঠান</button>
        </form>

        <p class="text-sm text-slate-400 mt-4">শেষ স্বয়ংক্রিয় সামারি পাঠানো হয়েছে: <?= $lastWeeklySummarySentVal !== '' ? htmlspecialchars($lastWeeklySummarySentVal) : 'এখনো পাঠানো হয়নি' ?></p>
    </div>
    </div>

    <div class="settings-tab-panel" data-tab="backup">
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
        <h2 class="font-semibold text-lg mb-4">ডেটাবেজ ব্যাকআপ</h2>
        <p class="text-sm text-slate-500 mb-4">এই সিস্টেমের নিজের ডেটাবেজের (সাইট, সার্ভার, ইউজার, অ্যাক্টিভিটি লগ, খরচ/পেমেন্ট — সব তথ্য) একটা কপি নির্দিষ্ট সময় পরপর স্বয়ংক্রিয়ভাবে সেভ হবে। পুরনো কপি নির্দিষ্ট দিন পর নিজে থেকে মুছে যাবে।</p>

        <?php if ($backupSaved): ?>
            <div class="bg-emerald-50 text-emerald-700 text-sm p-2 rounded mb-4">সেটিংস সেভ হয়েছে।</div>
        <?php endif; ?>
        <?php if ($backupRunResult !== null): ?>
            <?php if (!empty($backupRunResult['skipped'])): ?>
                <div class="bg-amber-50 text-amber-700 text-sm p-2 rounded mb-4"><?= htmlspecialchars($backupRunResult['error']) ?></div>
            <?php elseif ($backupRunResult['success']): ?>
                <div class="bg-emerald-50 text-emerald-700 text-sm p-2 rounded mb-4">
                    ব্যাকআপ সফল হয়েছে: <?= htmlspecialchars($backupRunResult['file']) ?> (<?= round($backupRunResult['size'] / 1024, 1) ?> KB)
                    <?= $backupRunResult['deleted'] > 0 ? ", {$backupRunResult['deleted']}টা পুরনো ব্যাকআপ মুছে ফেলা হয়েছে।" : '' ?>
                </div>
            <?php else: ?>
                <div class="bg-red-50 text-red-700 text-sm p-2 rounded mb-4">ব্যাকআপ ব্যর্থ হয়েছে: <?= htmlspecialchars($backupRunResult['error'] ?: 'অজানা এরর') ?></div>
            <?php endif; ?>
        <?php endif; ?>

        <form method="post" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_backup">
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="backup_enabled" <?= $backupEnabledVal ? 'checked' : '' ?> class="rounded border-slate-300">
                স্বয়ংক্রিয় ডেটাবেজ ব্যাকআপ সক্রিয় রাখুন
            </label>
            <div>
                <label class="block text-sm text-slate-500 mb-1">কত দিন পরপর পুরনো ব্যাকআপ মুছে যাবে (retention, দিন)</label>
                <input type="number" name="backup_retention_days" min="1" value="<?= htmlspecialchars((string) $backupRetentionVal) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">ব্যাকআপ সেভ হওয়ার ফোল্ডার (ঐচ্ছিক)</label>
                <input type="text" name="backup_dir" value="<?= htmlspecialchars($backupDirVal) ?>" placeholder="<?= htmlspecialchars($backupDirDefault) ?>" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono">
                <p class="text-sm text-slate-400 mt-1">খালি রাখলে ডিফল্ট ফোল্ডারে (<code><?= htmlspecialchars($backupDirDefault) ?></code>) সেভ হবে, যেটা ওয়েব থেকে অ্যাক্সেসযোগ্য না। <b>কম্পিউটার নষ্ট হলে এই ফোল্ডারও হারিয়ে যাবে</b> — আসল সুরক্ষার জন্য এখানে Google Drive/OneDrive-এর লোকাল সিঙ্ক ফোল্ডারের একটা পাথ (যেমনঃ <code>C:\Users\আপনারইউজারনেম\Google Drive\sm-backups</code>) বসিয়ে দিন, তাহলে ব্যাকআপ কম্পিউটারের পাশাপাশি ক্লাউডেও অটো-সিঙ্ক হয়ে যাবে।</p>
            </div>
            <button class="bg-indigo-600 text-white rounded px-4 py-2 text-sm font-medium hover:bg-indigo-700">সেভ করুন</button>
        </form>

        <form method="post" class="mt-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="run_backup_now">
            <button class="border border-indigo-600 text-indigo-600 rounded-lg px-4 py-2 text-sm font-medium hover:bg-indigo-50">এখনই ব্যাকআপ নিন</button>
        </form>

        <div class="mt-6 text-sm text-slate-500 leading-relaxed">
            <p class="font-semibold mb-1">Windows Task Scheduler-এ শিডিউল করুন:</p>
            <p>প্রতিদিন রাতে স্বয়ংক্রিয়ভাবে চালানোর জন্য <code>cron/run_backup.bat</code> ফাইলটা Task Scheduler-এ যোগ করুন (ঠিক <code>run_weekly_summary.bat</code>-এর মতোই) — একবার সেট করলে প্রতিদিন নিজে থেকেই ব্যাকআপ নেবে।</p>
        </div>

        <p class="text-sm text-slate-400 mt-4">
            শেষ ব্যাকআপ: <?= $lastBackupAtVal !== '' ? htmlspecialchars($lastBackupAtVal) . ' — ' . htmlspecialchars($lastBackupFileVal) . ' (' . round($lastBackupSizeVal / 1024, 1) . ' KB)' : 'এখনো নেওয়া হয়নি' ?>
        </p>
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
