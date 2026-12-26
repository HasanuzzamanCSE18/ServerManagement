<?php
require_once __DIR__ . '/auth.php';
require_login();
$currentPage = basename($_SERVER['SCRIPT_NAME']);
$loggedInUser = current_user();

$navItems = [
    'index.php' => ['label' => 'ড্যাশবোর্ড', 'icon' => '📊'],
];
if (is_admin()) {
    $navItems['sites.php'] = ['label' => 'সার্ভার ও সাইট', 'icon' => '🖥️'];
    $navItems['users.php'] = ['label' => 'ইউজার ম্যানেজমেন্ট', 'icon' => '👥'];
    $navItems['settings.php'] = ['label' => 'সেটিংস', 'icon' => '⚙️'];
    $navItems['activity_log.php'] = ['label' => 'অ্যাক্টিভিটি লগ', 'icon' => '📜'];
}
$navItems['account.php'] = ['label' => 'আমার অ্যাকাউন্ট', 'icon' => '🔑'];
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Server Management Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<style>
    html { font-size: 19px; }
    body { font-family: 'Inter', 'Hind Siliguri', sans-serif; }
    ::-webkit-scrollbar { width: 8px; height: 8px; }
    ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 9999px; }
</style>
</head>
<body class="bg-slate-50 text-slate-800 h-screen overflow-hidden">
<div class="flex h-screen">
    <aside class="w-14 lg:w-60 shrink-0 h-screen bg-slate-900 text-slate-300 flex flex-col transition-all overflow-y-auto">
        <div class="px-2 lg:px-5 py-5 flex items-center justify-center lg:justify-start gap-2 border-b border-slate-800">
            <span class="text-2xl">🛰️</span>
            <div class="hidden lg:block">
                <div class="text-white font-semibold text-base leading-tight">Server Management</div>
                <div class="text-slate-500 text-xs">সব সাইট, এক জায়গায়</div>
            </div>
        </div>
        <nav class="flex-1 px-2 lg:px-3 py-4 space-y-1">
            <?php foreach ($navItems as $href => $item): ?>
                <a href="<?= $href ?>" title="<?= htmlspecialchars($item['label']) ?>"
                   class="flex items-center justify-center lg:justify-start gap-3 px-2 lg:px-3 py-2 rounded-lg text-sm font-medium transition
                          <?= $currentPage === $href
                                ? 'bg-indigo-600 text-white shadow-sm'
                                : 'text-slate-300 hover:bg-slate-800 hover:text-white' ?>">
                    <span><?= $item['icon'] ?></span>
                    <span class="hidden lg:inline"><?= $item['label'] ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="px-2 lg:px-4 py-4 border-t border-slate-800 text-sm">
            <div class="flex items-center justify-center lg:justify-start gap-2 text-slate-400">
                <span class="w-7 h-7 shrink-0 rounded-full bg-indigo-500/20 text-indigo-300 flex items-center justify-center text-xs font-semibold">
                    <?= strtoupper(substr($loggedInUser['username'], 0, 1)) ?>
                </span>
                <span class="truncate hidden lg:inline"><?= htmlspecialchars($loggedInUser['username']) ?></span>
            </div>
            <a href="logout.php" title="লগআউট" class="mt-2 flex justify-center lg:block lg:text-left text-xs text-red-400 hover:text-red-300">
                <span class="lg:hidden">⏻</span><span class="hidden lg:inline">লগআউট</span>
            </a>
        </div>
    </aside>
    <main class="flex-1 min-w-0 h-screen overflow-y-auto px-3 sm:px-5 md:px-6 lg:px-8 py-5 md:py-8 w-full">
