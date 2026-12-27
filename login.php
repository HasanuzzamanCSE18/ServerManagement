<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    $lockedSeconds = login_locked_seconds_left($username);
    if ($lockedSeconds > 0) {
        $error = "অনেকবার ভুল চেষ্টা হয়েছে। {$lockedSeconds} সেকেন্ড পরে আবার চেষ্টা করুন।";
    } elseif (attempt_login($username, $password)) {
        log_activity('login', 'সফল লগইন।');
        header('Location: index.php');
        exit;
    } else {
        log_activity('login_failed', "ব্যর্থ লগইন চেষ্টা, ইউজারনেম: {$username}");
        $error = 'ইউজারনেম অথবা পাসওয়ার্ড ভুল।';
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>লগইন - Server Management</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<style>
html { font-size: 19px; }
body { font-family: 'Inter', 'Hind Siliguri', sans-serif; }
</style>
</head>
<body class="bg-slate-900 min-h-screen flex items-center justify-center px-4">
    <div class="bg-white rounded-2xl shadow-xl p-8 w-full max-w-sm">
        <div class="text-center mb-6">
            <span class="text-3xl">🛰️</span>
            <h1 class="text-xl font-bold mt-2 text-slate-900">Server Management</h1>
            <p class="text-sm text-slate-500 mt-1">লগইন করুন</p>
        </div>

        <?php if ($error): ?>
            <div class="bg-red-50 text-red-600 text-sm p-3 rounded-lg mb-4 border border-red-100"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post" class="space-y-4">
            <div>
                <label class="block text-sm text-slate-500 mb-1">ইউজারনেম</label>
                <input name="username" required autofocus class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
            </div>
            <div>
                <label class="block text-sm text-slate-500 mb-1">পাসওয়ার্ড</label>
                <input type="password" name="password" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none">
            </div>
            <button class="w-full bg-indigo-600 text-white rounded-lg py-2.5 text-sm font-medium hover:bg-indigo-700 transition">লগইন</button>
        </form>
    </div>
</body>
</html>
