<?php

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/telegram.php';
require_once __DIR__ . '/../includes/mailer.php';

$result = run_database_backup();

if (!empty($result['skipped'])) {
    echo "⏭️ স্কিপ করা হয়েছে: {$result['error']}\n";
    exit;
}

if ($result['success']) {
    $sizeKb = round($result['size'] / 1024, 1);
    $detail = "ডেটাবেজ ব্যাকআপ সফল হয়েছে: {$result['file']} ({$sizeKb} KB)";
    if ($result['deleted'] > 0) {
        $detail .= ", {$result['deleted']}টা পুরনো ব্যাকআপ মুছে ফেলা হয়েছে।";
    } else {
        $detail .= '।';
    }
    echo "✅ {$detail}\n";
    log_activity('db_backup', $detail);
} else {
    $reason = $result['error'] ?: 'অজানা এরর — mysqldump পাথ ঠিক আছে কিনা চেক করুন।';
    echo "❌ ব্যাকআপ ব্যর্থ হয়েছে: {$reason}\n";
    log_activity('db_backup_failed', 'ডেটাবেজ ব্যাকআপ ব্যর্থ হয়েছে: ' . $reason);

    $message = "🔴 ডেটাবেজ ব্যাকআপ ব্যর্থ হয়েছে!\n\n{$reason}";
    telegram_send($message);
    send_alert_email('🔴 ডেটাবেজ ব্যাকআপ ব্যর্থ হয়েছে', nl2br($message));
}
