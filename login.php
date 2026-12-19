<?php

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    $lockedSeconds = login_locked_seconds_left();
    if ($lockedSeconds > 0) {
        $error = "অনেকবার ভুল চেষ্টা হয়েছে। {$lockedSeconds} সেকেন্ড পরে আবার চেষ্টা করুন।";
    } elseif (attempt_login($username, $password)) {
        header('Location: index.php');
        exit;
    } else {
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
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-800 min-h-screen flex items-center justify-center">
    <div class="bg-white rounded-lg shadow-lg p-8 w-full max-w-sm">
        <h1 class="text-xl font-semibold mb-1 text-center">🖥️ Server Management</h1>
        <p class="text-sm text-gray-500 text-center mb-6">লগইন করুন</p>

        <?php if ($error): ?>
            <div class="bg-red-50 text-red-600 text-sm p-2 rounded mb-4"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post" class="space-y-4">
            <div>
                <label class="block text-xs text-gray-500 mb-1">ইউজারনেম</label>
                <input name="username" required autofocus class="w-full border rounded px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">পাসওয়ার্ড</label>
                <input type="password" name="password" required class="w-full border rounded px-3 py-2 text-sm">
            </div>
            <button class="w-full bg-sky-600 text-white rounded py-2 text-sm font-medium hover:bg-sky-700">লগইন</button>
        </form>
    </div>
</body>
</html>
