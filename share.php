<?php

/**
 * Public, read-only site status page for clients — no login. Reachable
 * only with the long random token sites.php generates per site, and
 * shows nothing beyond health/uptime: never credentials, cost/payment
 * data, or the security-scan details (open ports, exposed paths) that
 * the admin dashboard shows, since those would be handing a stranger a
 * map of the site's weaknesses.
 */

require_once __DIR__ . '/includes/functions.php';

$token = trim($_GET['token'] ?? '');
$site = $token !== '' ? site_by_share_token($token) : null;

if ($site) {
    $check = latest_check_for_site((int) $site['id']);
    $uptime7 = uptime_percent_for_site((int) $site['id'], 7);
    $uptime30 = uptime_percent_for_site((int) $site['id'], 30);

    $riskLabels = ['green' => ['নিরাপদ', '✅', 'text-emerald-600', 'bg-emerald-50 border-emerald-200'],
                   'yellow' => ['নজরে আছে', '⚠️', 'text-amber-600', 'bg-amber-50 border-amber-200'],
                   'red' => ['সমস্যা হয়েছে', '🔴', 'text-red-600', 'bg-red-50 border-red-200']];
    $riskKey = $check ? $check['risk_level'] : null;
    $riskInfo = $riskKey ? $riskLabels[$riskKey] : ['এখনো চেক হয়নি', 'ℹ️', 'text-slate-500', 'bg-slate-50 border-slate-200'];
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $site ? htmlspecialchars($site['name']) . ' — সাইট স্ট্যাটাস' : 'লিংক পাওয়া যায়নি' ?></title>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<style>body { font-family: 'Hind Siliguri', sans-serif; }</style>
</head>
<body class="bg-slate-100 min-h-screen flex items-center justify-center p-4">

<?php if (!$site): ?>
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-8 max-w-md w-full text-center">
        <div class="text-4xl mb-3">🔒</div>
        <h1 class="text-lg font-semibold text-slate-800 mb-2">লিংকটি সঠিক নয় অথবা বন্ধ করা হয়েছে</h1>
        <p class="text-slate-500 text-sm">এই শেয়ার লিংকটি হয়তো ভুল, অথবা সাইটের মালিক এটি বন্ধ করে দিয়েছেন। সঠিক লিংকের জন্য সাইট পরিচালকের সাথে যোগাযোগ করুন।</p>
    </div>
<?php else: ?>
    <div class="max-w-lg w-full">
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="p-6 border-b border-slate-100">
                <div class="text-sm text-slate-400">সাইট স্ট্যাটাস</div>
                <h1 class="text-xl font-semibold text-slate-800"><?= htmlspecialchars($site['name']) ?></h1>
                <a href="<?= htmlspecialchars($site['url']) ?>" target="_blank" rel="noopener" class="text-sm text-indigo-600 hover:underline break-all"><?= htmlspecialchars($site['url']) ?></a>
            </div>

            <div class="p-6 border-b border-slate-100 <?= $riskInfo[3] ?> border-y">
                <div class="flex items-center gap-2 text-lg font-medium <?= $riskInfo[2] ?>">
                    <span><?= $riskInfo[1] ?></span>
                    <span><?= $riskInfo[0] ?></span>
                </div>
                <?php if ($check): ?>
                    <div class="text-sm text-slate-500 mt-1">শেষ চেক করা হয়েছে: <?= htmlspecialchars($check['checked_at']) ?></div>
                <?php endif; ?>
            </div>

            <div class="p-6 grid grid-cols-2 gap-4 text-center">
                <div>
                    <div class="text-2xl font-semibold text-slate-800"><?= $uptime7 !== null ? $uptime7 . '%' : '-' ?></div>
                    <div class="text-sm text-slate-400">আপটাইম (৭ দিন)</div>
                </div>
                <div>
                    <div class="text-2xl font-semibold text-slate-800"><?= $uptime30 !== null ? $uptime30 . '%' : '-' ?></div>
                    <div class="text-sm text-slate-400">আপটাইম (৩০ দিন)</div>
                </div>
                <?php if ($check && $check['ssl_days_left'] !== null): ?>
                    <div>
                        <div class="text-2xl font-semibold text-slate-800"><?= (int) $check['ssl_days_left'] ?></div>
                        <div class="text-sm text-slate-400">SSL মেয়াদ বাকি (দিন)</div>
                    </div>
                <?php endif; ?>
                <?php if ($check && $check['domain_days_left'] !== null): ?>
                    <div>
                        <div class="text-2xl font-semibold text-slate-800"><?= (int) $check['domain_days_left'] ?></div>
                        <div class="text-sm text-slate-400">ডোমেইন মেয়াদ বাকি (দিন)</div>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($site['hosting_renewal_date']): ?>
                <div class="px-6 pb-6 text-sm text-slate-500">
                    পরবর্তী হোস্টিং রিনিউয়াল: <span class="text-slate-700 font-medium"><?= htmlspecialchars($site['hosting_renewal_date']) ?></span>
                </div>
            <?php endif; ?>
        </div>
        <p class="text-center text-sm text-slate-400 mt-4">এই পেজটি স্বয়ংক্রিয়ভাবে সাইটের সার্বিক অবস্থা দেখায়। বিস্তারিত তথ্যের জন্য সাইট পরিচালকের সাথে যোগাযোগ করুন।</p>
    </div>
<?php endif; ?>

</body>
</html>
