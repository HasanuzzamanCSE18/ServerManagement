<?php

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/telegram.php';
require_once __DIR__ . '/../includes/mailer.php';

if (!should_send_weekly_summary()) {
    echo "স্কিপ করা হলো — আজ রিপোর্টের দিন না, ফিচারটা বন্ধ আছে, অথবা আজ ইতিমধ্যে পাঠানো হয়ে গেছে।\n";
    exit;
}

$result = send_weekly_summary_now();
mark_weekly_summary_sent();

echo 'সাপ্তাহিক সামারি রিপোর্ট পাঠানো হয়েছে — ইমেইল: '
    . ($result['email_ok'] ? 'সফল' : 'স্কিপ/ব্যর্থ') . ', Telegram: '
    . ($result['telegram_ok'] ? 'সফল' : 'স্কিপ/ব্যর্থ') . "\n";
