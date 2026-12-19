<?php
require_once __DIR__ . '/auth.php';
require_login();
$currentPage = basename($_SERVER['SCRIPT_NAME']);
$loggedInUser = current_user();
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Server Management Dashboard</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen">
<nav class="bg-slate-800 text-white px-6 py-3 flex items-center justify-between">
    <div class="font-semibold text-lg">🖥️ Server Management</div>
    <div class="flex gap-4 text-sm">
        <a href="index.php" class="<?= $currentPage === 'index.php' ? 'text-sky-400' : 'text-slate-200' ?> hover:text-sky-400">Dashboard</a>
        <a href="sites.php" class="<?= $currentPage === 'sites.php' ? 'text-sky-400' : 'text-slate-200' ?> hover:text-sky-400">সাইট ম্যানেজমেন্ট</a>
        <a href="settings.php" class="<?= $currentPage === 'settings.php' ? 'text-sky-400' : 'text-slate-200' ?> hover:text-sky-400">সেটিংস</a>
        <span class="text-slate-400">|</span>
        <span class="text-slate-300"><?= htmlspecialchars($loggedInUser['username']) ?></span>
        <a href="logout.php" class="text-red-400 hover:text-red-300">লগআউট</a>
    </div>
</nav>
<main class="max-w-7xl mx-auto px-4 py-6">
