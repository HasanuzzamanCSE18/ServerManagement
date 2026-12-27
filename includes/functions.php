<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/plesk.php';

/**
 * Base SELECT for a site row joined with the server (hosting account) it
 * belongs to — every query that needs a site's provider name or cPanel/Plesk
 * credentials should start from this, rather than querying `sites` alone.
 */
function sites_select_sql(): string
{
    return 'SELECT sites.*, servers.name AS server_name, servers.provider AS provider,
                    servers.panel_type,
                    servers.cpanel_host, servers.cpanel_username, servers.cpanel_api_token,
                    servers.plesk_host, servers.plesk_username, servers.plesk_password
             FROM sites
             JOIN servers ON servers.id = sites.server_id';
}

/**
 * Fetch a URL and return status code, response time, final headers/body.
 * Uses native PHP streams (no curl extension dependency) so it works
 * regardless of which optional extensions a given PHP build has loaded.
 */
function http_probe(string $url, int $timeoutSeconds = 10): array
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => $timeoutSeconds,
            'follow_location' => 1,
            'max_redirects' => 5,
            'user_agent' => 'ServerManagement-Monitor/1.0',
            'ignore_errors' => true,
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    $start = microtime(true);
    $body = @file_get_contents($url, false, $context);
    $elapsedMs = (int) round((microtime(true) - $start) * 1000);

    $httpStatus = null;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $headerLine) {
            if (preg_match('/^HTTP\/\d(?:\.\d)?\s+(\d{3})/', $headerLine, $m)) {
                $httpStatus = (int) $m[1];
            }
        }
    }

    $error = $body === false ? (error_get_last()['message'] ?? 'Request failed') : '';

    return [
        'ok' => $body !== false && $httpStatus !== null,
        'status' => $httpStatus,
        'body' => $body ?: '',
        'headers' => $http_response_header ?? [],
        'response_time_ms' => $elapsedMs,
        'error' => $error,
    ];
}

/**
 * Check SSL certificate expiry for a host using a raw socket (works even if curl body fetch fails).
 */
function ssl_check(string $host, int $port = 443, int $timeoutSeconds = 8): array
{
    $result = ['valid' => null, 'expires_at' => null, 'days_left' => null, 'error' => null];

    $context = stream_context_create([
        'ssl' => [
            'capture_peer_cert' => true,
            'verify_peer' => false,
            'verify_peer_name' => false,
        ],
    ]);

    $stream = @stream_socket_client(
        "ssl://{$host}:{$port}",
        $errno,
        $errstr,
        $timeoutSeconds,
        STREAM_CLIENT_CONNECT,
        $context
    );

    if (!$stream) {
        $result['valid'] = false;
        $result['error'] = $errstr ?: 'Connection failed';
        return $result;
    }

    $params = stream_context_get_params($stream);
    fclose($stream);

    if (empty($params['options']['ssl']['peer_certificate'])) {
        $result['valid'] = false;
        $result['error'] = 'No certificate found';
        return $result;
    }

    $cert = openssl_x509_parse($params['options']['ssl']['peer_certificate']);
    if (!$cert || empty($cert['validTo_time_t'])) {
        $result['valid'] = false;
        $result['error'] = 'Could not parse certificate';
        return $result;
    }

    $expiresAt = (int) $cert['validTo_time_t'];
    $daysLeft = (int) floor(($expiresAt - time()) / 86400);

    $result['valid'] = $daysLeft > 0;
    $result['expires_at'] = date('Y-m-d', $expiresAt);
    $result['days_left'] = $daysLeft;

    return $result;
}

/**
 * Best-effort CMS/framework + version detection from the homepage HTML and headers.
 */
function detect_cms(string $url, string $body, array $headers = []): array
{
    $cms = 'unknown';
    $version = null;

    $headerBlob = implode("\n", $headers);

    if (stripos($body, 'wp-content') !== false || stripos($body, 'wp-includes') !== false) {
        $cms = 'WordPress';
        $version = detect_wp_version($url, $body);
    } elseif (stripos($headerBlob, 'mage-cache-sessid') !== false || stripos($headerBlob, 'X-Magento') !== false
        || stripos($body, 'Mage.Cookies') !== false || stripos($body, 'Magento_Theme') !== false
        || preg_match('#/static/version\d+/frontend/#i', $body)) {
        $cms = 'Magento';
        $version = magento_version_check($url);
    } elseif (stripos($body, '/sites/default/files') !== false || stripos($body, 'Drupal.settings') !== false) {
        $cms = 'Drupal';
    } elseif (stripos($body, 'Joomla') !== false) {
        $cms = 'Joomla';
    } elseif (stripos($headerBlob, 'cdn.shopify.com') !== false || stripos($body, 'cdn.shopify.com') !== false || stripos($headerBlob, 'Shopify') !== false) {
        $cms = 'Shopify';
    } elseif (preg_match('/\b([a-z0-9_]+)_session=/i', $headerBlob, $m) && stripos($headerBlob, 'XSRF-TOKEN') !== false) {
        $cms = 'Laravel';
    } elseif (preg_match('/<meta\s+name=["\']generator["\']\s+content=["\']([^"\']+)["\']/i', $body, $m)) {
        $cms = trim($m[1]);
    }

    return ['cms' => $cms, 'version' => $version];
}

/**
 * Try to read the installed Magento version from the store's own
 * /magento_version endpoint. Many stores disable this for security, in
 * which case this just returns null — there is no reliable fallback
 * without admin API access.
 */
function magento_version_check(string $baseUrl): ?string
{
    $root = rtrim($baseUrl, '/');
    $probe = http_probe($root . '/magento_version', 6);
    if ($probe['ok'] && $probe['status'] === 200 && preg_match('/Magento\/([\d.]+)/i', $probe['body'], $m)) {
        return $m[1];
    }

    return null;
}

/**
 * Known end-of-life PHP minor versions (no more security patches from
 * php.net). Kept as a small static table since this changes only once or
 * twice a year — update when a new minor version reaches EOL.
 * See https://www.php.net/supported-versions.php
 */
function php_eol_versions(): array
{
    return ['5', '7.0', '7.1', '7.2', '7.3', '7.4', '8.0', '8.1'];
}

/**
 * Call a host's cPanel UAPI to read the PHP version configured for a
 * specific domain's vhost (cPanel's "MultiPHP Manager"). Needs an API
 * token generated in cPanel under Security > Manage API Tokens — scope it
 * to LangPHP / MultiPHP Manager only, not full account access.
 *
 * Results are cached per (host, username, token) for the lifetime of the
 * current PHP process, since the same cPanel account is often reused
 * across several sites in one check run.
 */
function cpanel_get_php_version(string $host, string $username, string $apiToken, string $domain): ?string
{
    static $vhostCache = [];

    $cacheKey = md5($host . '|' . $username . '|' . $apiToken);

    if (!array_key_exists($cacheKey, $vhostCache)) {
        $vhostCache[$cacheKey] = cpanel_fetch_vhost_versions($host, $username, $apiToken);
    }

    $vhosts = $vhostCache[$cacheKey];
    if ($vhosts === null) {
        return null;
    }

    $domain = preg_replace('#^www\.#i', '', strtolower($domain));

    foreach ($vhosts as $vhost) {
        $vhostDomain = preg_replace('#^www\.#i', '', strtolower($vhost['vhost'] ?? ''));
        if ($vhostDomain === $domain) {
            // e.g. "ea-php81" -> "8.1"
            if (preg_match('/php(\d)(\d+)/i', (string) ($vhost['version'] ?? ''), $m)) {
                return $m[1] . '.' . $m[2];
            }
        }
    }

    return null;
}

/**
 * List every domain (main, addon, sub, parked) under a cPanel account via
 * UAPI's DomainInfo module. This is how a "server" (hosting account the
 * owner has real API credentials for) proves which domains actually live
 * on it — sites are only ever added from this list, or as a manually
 * named domain under a server you've connected, never a bare unverified
 * URL.
 */
function cpanel_list_domains(string $host, string $username, string $apiToken): array
{
    $url = 'https://' . rtrim($host, '/') . ':2083/execute/DomainInfo/list_domains';

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 15,
            'ignore_errors' => true,
            'header' => "Authorization: cpanel {$username}:{$apiToken}\r\n",
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);

    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        return ['ok' => false, 'error' => 'cPanel-এর সাথে সংযোগ করা যায়নি। হোস্টনেম ঠিক আছে কিনা দেখুন।', 'domains' => []];
    }

    $data = json_decode($body, true);
    if (!is_array($data) || empty($data['data'])) {
        $errMsg = $data['errors'][0] ?? 'ইউজারনেম বা API token ভুল হতে পারে।';
        return ['ok' => false, 'error' => is_string($errMsg) ? $errMsg : 'ডোমেইন তালিকা পাওয়া যায়নি।', 'domains' => []];
    }

    $domains = [];
    $d = $data['data'];

    if (!empty($d['main_domain'])) {
        $domains[] = ['domain' => $d['main_domain'], 'type' => 'main'];
    }
    foreach (($d['addon_domains'] ?? []) as $domain) {
        $domains[] = ['domain' => $domain, 'type' => 'addon'];
    }
    foreach (($d['sub_domains'] ?? []) as $domain) {
        $domains[] = ['domain' => $domain, 'type' => 'sub'];
    }
    foreach (($d['parked_domains'] ?? []) as $domain) {
        $domains[] = ['domain' => $domain, 'type' => 'parked'];
    }

    return ['ok' => true, 'error' => null, 'domains' => $domains];
}

/**
 * Domain discovery, branched on panel_type — the one place both the
 * "discover domains" and "add all domains" actions in sites.php should call,
 * so cPanel vs Plesk handling never drifts apart between the two.
 */
function server_list_domains(array $server): array
{
    if (($server['panel_type'] ?? 'cpanel') === 'plesk') {
        if (!empty($server['plesk_host']) && !empty($server['plesk_username']) && !empty($server['plesk_password'])) {
            return plesk_list_domains($server['plesk_host'], $server['plesk_username'], $server['plesk_password']);
        }
        return ['ok' => false, 'error' => 'এই সার্ভারে Plesk হোস্ট/ইউজারনেম/পাসওয়ার্ড সেট করা নেই।', 'domains' => []];
    }

    if (!empty($server['cpanel_host']) && !empty($server['cpanel_username']) && !empty($server['cpanel_api_token'])) {
        return cpanel_list_domains($server['cpanel_host'], $server['cpanel_username'], $server['cpanel_api_token']);
    }
    return ['ok' => false, 'error' => 'এই সার্ভারে cPanel হোস্ট/ইউজারনেম/API token সেট করা নেই।', 'domains' => []];
}

/**
 * Site ids a staff user has been assigned responsibility for.
 */
function assigned_site_ids(int $userId): array
{
    $stmt = get_db()->prepare('SELECT site_id FROM user_sites WHERE user_id = ?');
    $stmt->execute([$userId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Staff assigned to this site who have at least one of their own alert
 * contacts (Telegram chat id / email) configured — admins already get
 * every alert via the global settings, so they're excluded here.
 */
function staff_contacts_for_site(int $siteId): array
{
    $stmt = get_db()->prepare(
        "SELECT username, telegram_chat_id, notify_email
         FROM users
         JOIN user_sites ON user_sites.user_id = users.id
         WHERE user_sites.site_id = ? AND users.role = 'staff'
               AND (users.telegram_chat_id IS NOT NULL AND users.telegram_chat_id != ''
                    OR users.notify_email IS NOT NULL AND users.notify_email != '')"
    );
    $stmt->execute([$siteId]);
    return $stmt->fetchAll();
}

/**
 * Send a site-specific alert to each staff member assigned to that site
 * who has their own Telegram chat id / email configured — on top of (not
 * instead of) the global admin Telegram/email alert for the same event.
 */
function notify_staff_for_site(int $siteId, string $telegramMessage, string $emailSubject, string $emailHtmlBody): void
{
    foreach (staff_contacts_for_site($siteId) as $contact) {
        if (!empty($contact['telegram_chat_id'])) {
            telegram_send($telegramMessage, $contact['telegram_chat_id']);
        }
        if (!empty($contact['notify_email'])) {
            send_alert_email($emailSubject, $emailHtmlBody, $contact['notify_email']);
        }
    }
}

function cpanel_fetch_vhost_versions(string $host, string $username, string $apiToken): ?array
{
    $url = 'https://' . rtrim($host, '/') . ':2083/execute/LangPHP/php_get_vhost_versions';

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 10,
            'ignore_errors' => true,
            'header' => "Authorization: cpanel {$username}:{$apiToken}\r\n",
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);

    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        return null;
    }

    $data = json_decode($body, true);
    if (!is_array($data) || empty($data['data'])) {
        return null;
    }

    return $data['data'];
}

function detect_wp_version(string $baseUrl, string $homepageBody): ?string
{
    if (preg_match('/<meta\s+name=["\']generator["\']\s+content=["\']WordPress\s+([\d.]+)["\']/i', $homepageBody, $m)) {
        return $m[1];
    }

    $root = rtrim($baseUrl, '/');

    $readme = http_probe($root . '/readme.html', 6);
    if ($readme['ok'] && preg_match('/Version\s+([\d.]+)/i', $readme['body'], $m)) {
        return $m[1];
    }

    return null;
}

/**
 * Call a WordPress site's sm-monitor mu-plugin endpoint for authoritative
 * core/plugin/theme version + update data. Returns null if the site has no
 * api_key configured, or the endpoint is unreachable/unauthorized.
 */
function wp_fetch_status(string $baseUrl, string $apiKey): ?array
{
    $root = rtrim($baseUrl, '/');
    $endpoint = $root . '/wp-json/sm-monitor/v1/status';

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 10,
            'ignore_errors' => true,
            'header' => "X-SM-Key: {$apiKey}\r\n",
        ],
    ]);

    $body = @file_get_contents($endpoint, false, $context);
    if ($body === false) {
        return null;
    }

    $data = json_decode($body, true);
    return is_array($data) ? $data : null;
}

/**
 * Read cPanel's own last-backup date via UAPI Backup::list_backups.
 *
 * Important caveat: this only sees cPanel's *native* "Backup" feature
 * (whole-account pkgacct archives, scheduled from WHM's Backup
 * Configuration). Many shared hosts — HostGator/Hostnin/HexaZN included —
 * run JetBackup or another third-party backup system instead, which this
 * endpoint has no visibility into at all. An empty result here means
 * "no native cPanel backup found", not "this site has no backups" — the
 * caller must say so, never show it as a hard failure.
 *
 * Needs the API token to also carry the "Backup" scope (same cPanel
 * Security > Manage API Tokens screen used for DomainInfo/LangPHP) —
 * without it this returns a clear 'error' status rather than guessing.
 */
function cpanel_backup_status(string $host, string $username, string $apiToken): array
{
    $url = 'https://' . rtrim($host, '/') . ':2083/execute/Backup/list_backups';

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 12,
            'ignore_errors' => true,
            'header' => "Authorization: cpanel {$username}:{$apiToken}\r\n",
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);

    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        return ['status' => 'error', 'last_date' => null, 'days_old' => null, 'error' => 'cPanel-এর সাথে সংযোগ করা যায়নি।'];
    }

    $data = json_decode($body, true);
    if (!is_array($data)) {
        return ['status' => 'error', 'last_date' => null, 'days_old' => null, 'error' => 'অপ্রত্যাশিত রেসপন্স পাওয়া গেছে।'];
    }

    if ((int) ($data['status'] ?? 0) === 0) {
        $errMsg = !empty($data['errors']) && is_array($data['errors'])
            ? implode(' ', $data['errors'])
            : 'API token-এ হয়তো "Backup" স্কোপ যোগ করা নেই।';
        return ['status' => 'error', 'last_date' => null, 'days_old' => null, 'error' => $errMsg];
    }

    $rawDates = is_array($data['data'] ?? null) ? $data['data'] : [];
    $timestamps = array_filter(array_map(
        fn($d) => is_string($d) ? strtotime($d) : false,
        $rawDates
    ));

    if (empty($timestamps)) {
        return ['status' => 'not_found', 'last_date' => null, 'days_old' => null, 'error' => null];
    }

    $latest = max($timestamps);
    return [
        'status' => 'ok',
        'last_date' => date('Y-m-d', $latest),
        'days_old' => (int) floor((time() - $latest) / 86400),
        'error' => null,
    ];
}

/**
 * Backup-status check branched on panel/credentials. 'unsupported' covers
 * Plesk (Plesk dropped its backup-listing API in version 17.8, and never
 * had a reliable per-site "last backup" endpoint before that either) and
 * any cPanel server with no API credentials configured — in both cases
 * there's nothing to query, so the UI should say "not checkable", not
 * "no backup found".
 */
function backup_status_for_site(array $site): array
{
    if (($site['panel_type'] ?? 'cpanel') === 'plesk') {
        return ['status' => 'unsupported', 'last_date' => null, 'days_old' => null, 'error' => null];
    }

    if (empty($site['cpanel_host']) || empty($site['cpanel_username']) || empty($site['cpanel_api_token'])) {
        return ['status' => 'unsupported', 'last_date' => null, 'days_old' => null, 'error' => null];
    }

    return cpanel_backup_status($site['cpanel_host'], $site['cpanel_username'], $site['cpanel_api_token']);
}

/**
 * Human-readable (Bengali) summary of a check's backup_status fields, for
 * the site-detail page and the weekly report — one place so the wording
 * stays consistent.
 */
function backup_status_summary(array $check, int $warnDays): array
{
    $status = $check['backup_status'] ?? null;

    if ($status === 'ok') {
        $daysOld = (int) $check['backup_days_old'];
        $level = $daysOld > $warnDays ? 'yellow' : 'green';
        return [
            'level' => $level,
            'label' => "শেষ cPanel ব্যাকআপ: {$check['backup_last_date']} ({$daysOld} দিন আগে)",
        ];
    }

    if ($status === 'not_found') {
        return ['level' => 'grey', 'label' => 'cPanel native ব্যাকআপ পাওয়া যায়নি (JetBackup বা অন্য সিস্টেম ব্যবহার হলে এটা স্বাভাবিক)'];
    }

    if ($status === 'error') {
        return ['level' => 'grey', 'label' => 'ব্যাকআপ চেক করা যায়নি (API token-এ "Backup" স্কোপ যোগ করা আছে কিনা দেখুন)'];
    }

    return ['level' => 'grey', 'label' => 'এই সার্ভারে ব্যাকআপ স্ট্যাটাস চেক করা যায় না (Plesk বা API কনফিগার করা নেই)'];
}

/**
 * Known-good RDAP base URLs per TLD, queried directly (the rdap.org bootstrap
 * proxy sits behind Cloudflare bot-protection and reliably blocks server-side
 * PHP requests, so it is not used).
 */
function rdap_base_for_tld(string $tld): ?string
{
    $map = [
        'com' => 'https://rdap.verisign.com/com/v1/domain/',
        'net' => 'https://rdap.verisign.com/net/v1/domain/',
        'de' => 'https://rdap.denic.de/domain/',
        'shop' => 'https://rdap.gmoregistry.net/rdap/domain/',
    ];

    return $map[$tld] ?? null;
}

/**
 * Look up a domain's expiry date over RDAP (the modern JSON successor to
 * WHOIS). Note: some registries (DENIC for .de notably) do not publish an
 * expiration date over RDAP at all for privacy reasons — in that case this
 * returns 'unsupported' so the UI can say so instead of showing a blank.
 */
function domain_expiry_check(string $url): array
{
    $host = parse_url($url, PHP_URL_HOST) ?: $url;
    $parts = explode('.', $host);
    $domain = count($parts) >= 2 ? implode('.', array_slice($parts, -2)) : $host;
    $tld = end($parts);

    $base = rdap_base_for_tld($tld);
    if ($base === null) {
        return ['expires_at' => null, 'days_left' => null, 'supported' => false];
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 8,
            'follow_location' => 1,
            'max_redirects' => 5,
            'ignore_errors' => true,
            'header' => "Accept: application/rdap+json\r\n",
        ],
    ]);

    $body = @file_get_contents($base . $domain, false, $context);
    if ($body === false) {
        return ['expires_at' => null, 'days_left' => null, 'supported' => true];
    }

    $data = json_decode($body, true);
    if (!is_array($data) || empty($data['events'])) {
        return ['expires_at' => null, 'days_left' => null, 'supported' => true];
    }

    foreach ($data['events'] as $event) {
        if (($event['eventAction'] ?? '') === 'expiration' && !empty($event['eventDate'])) {
            $timestamp = strtotime($event['eventDate']);
            if ($timestamp === false) {
                continue;
            }
            return [
                'expires_at' => date('Y-m-d', $timestamp),
                'days_left' => (int) floor(($timestamp - time()) / 86400),
                'supported' => true,
            ];
        }
    }

    // Registry responded but publishes no expiration event (e.g. DENIC/.de).
    return ['expires_at' => null, 'days_left' => null, 'supported' => false];
}

/**
 * TLDs whose registry does not publish an expiration date over RDAP at all
 * (DENIC/.de withholds it for privacy reasons). Used only to show a useful
 * message instead of a blank "-" in the UI.
 */
function domain_expiry_unavailable_reason(string $url): ?string
{
    $host = parse_url($url, PHP_URL_HOST) ?: $url;
    $tld = strtolower(substr(strrchr($host, '.'), 1));

    if ($tld === 'de') {
        return 'DENIC (.de) প্রাইভেসি নীতির কারণে RDAP-এ এক্সপায়ারি দেখায় না';
    }

    return null;
}

/**
 * Flag missing common security response headers.
 */
function check_security_headers(array $headers): array
{
    $headerBlob = implode("\n", $headers);
    $required = [
        'Strict-Transport-Security' => 'HSTS',
        'X-Content-Type-Options' => 'X-Content-Type-Options',
        'X-Frame-Options' => 'X-Frame-Options (অথবা CSP frame-ancestors)',
        'Content-Security-Policy' => 'Content-Security-Policy',
    ];

    $missing = [];
    foreach ($required as $header => $label) {
        if (stripos($headerBlob, $header . ':') === false) {
            // frame-ancestors in CSP covers the same job as X-Frame-Options
            if ($header === 'X-Frame-Options' && stripos($headerBlob, 'frame-ancestors') !== false) {
                continue;
            }
            $missing[] = $label;
        }
    }

    return $missing;
}

/**
 * Probe a short list of commonly-sensitive paths to see if any are
 * publicly exposed. Conservative on purpose: only exact, well-known
 * filenames, and a plain Apache/Nginx directory-listing signature.
 */
function check_exposed_paths(string $baseUrl): array
{
    $root = rtrim($baseUrl, '/');
    $sensitivePaths = ['.env', 'wp-config.php.bak', 'wp-config.bak', '.git/config', 'backup.sql', '.DS_Store'];
    $exposed = [];

    // Canary: a path that cannot legitimately exist. If the host returns
    // HTTP 200 for this too, it's a soft-404 page, a maintenance/CDN
    // interstitial, or a WAF block page — in any of those cases every real
    // path below would also look "exposed", so skip the whole check rather
    // than report a false positive.
    $canary = 'sm-monitor-canary-' . bin2hex(random_bytes(6)) . '.txt';
    $canaryProbe = http_probe("{$root}/{$canary}", 5);
    if ($canaryProbe['ok'] && $canaryProbe['status'] === 200) {
        return [];
    }

    foreach ($sensitivePaths as $path) {
        $probe = http_probe("{$root}/{$path}", 5);
        if ($probe['ok'] && $probe['status'] === 200 && strlen($probe['body']) > 0) {
            $exposed[] = $path;
        }
        usleep(400000); // small gap so rapid-fire probing doesn't trip a host's WAF/rate-limit
    }

    $listingProbe = http_probe("{$root}/wp-content/uploads/", 5);
    if ($listingProbe['ok'] && $listingProbe['status'] === 200 && preg_match('/Index of \//i', $listingProbe['body'])) {
        $exposed[] = 'ডিরেক্টরি লিস্টিং চালু (wp-content/uploads/)';
    }

    return $exposed;
}

/**
 * The latest known version for a site's CMS, so the dashboard can show
 * "current → latest" side by side. Returns null when there's nothing to
 * compare against (CMS not detected, or no update-check data yet).
 */
function cms_latest_version(array $check): ?string
{
    if (!empty($check['wp_core_latest'])) {
        return $check['wp_core_latest'];
    }
    if ($check['cms_detected'] === 'WordPress' && !empty($check['cms_version'])) {
        return $check['cms_version']; // no update reported => already latest
    }
    if (!empty($check['magento_version'])) {
        $latest = get_setting('magento_latest_version', '');
        return $latest !== '' ? $latest : null;
    }
    return null;
}

/**
 * Compact summary of this check's security findings, for a single badge:
 * missing headers + publicly exposed sensitive paths.
 */
function security_summary(array $check): array
{
    $missing = !empty($check['security_headers_missing']) ? (json_decode($check['security_headers_missing'], true) ?: []) : [];
    $exposed = !empty($check['exposed_paths_json']) ? (json_decode($check['exposed_paths_json'], true) ?: []) : [];
    $openPorts = !empty($check['open_ports_json']) ? (json_decode($check['open_ports_json'], true) ?: []) : [];
    $integrity = !empty($check['wp_core_integrity_json']) ? (json_decode($check['wp_core_integrity_json'], true) ?: []) : [];
    $integrityIssues = count($integrity['modified'] ?? []) + count($integrity['unexpected'] ?? []);

    if (!empty($check['blacklisted'])) {
        return ['level' => 'red', 'label' => 'ব্ল্যাকলিস্টেড'];
    }
    if ($integrityIssues > 0) {
        return ['level' => 'red', 'label' => "কোর ফাইল পরিবর্তিত ({$integrityIssues})"];
    }
    if ($exposed) {
        return ['level' => 'red', 'label' => 'পাথ উন্মুক্ত (' . count($exposed) . ')'];
    }
    if ($openPorts) {
        return ['level' => 'yellow', 'label' => 'পোর্ট খোলা (' . count($openPorts) . ')'];
    }
    if ($missing) {
        return ['level' => 'yellow', 'label' => count($missing) . 'টা হেডার মিসিং'];
    }
    return ['level' => 'green', 'label' => 'নিরাপদ'];
}

/**
 * Check this site's own domain against Google's Safe Browsing blacklist
 * (malware / phishing / unwanted software). Needs a free API key from
 * Google Cloud Console, set in সেটিংস. Returns null (not false) for
 * 'blacklisted' when the key is missing or the API call itself failed,
 * so compute_risk() can tell "clean" apart from "couldn't check".
 */
function google_safe_browsing_check(string $url, string $apiKey): array
{
    if ($apiKey === '') {
        return ['blacklisted' => null, 'reason' => null];
    }

    $payload = json_encode([
        'client' => ['clientId' => 'servermanagement-dashboard', 'clientVersion' => '1.0'],
        'threatInfo' => [
            'threatTypes' => ['MALWARE', 'SOCIAL_ENGINEERING', 'UNWANTED_SOFTWARE', 'POTENTIALLY_HARMFUL_APPLICATION'],
            'platformTypes' => ['ANY_PLATFORM'],
            'threatEntryTypes' => ['URL'],
            'threatEntries' => [['url' => $url]],
        ],
    ]);

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => $payload,
            'timeout' => 8,
            'ignore_errors' => true,
        ],
    ]);

    $endpoint = 'https://safebrowsing.googleapis.com/v4/threatMatches:find?key=' . urlencode($apiKey);
    $response = @file_get_contents($endpoint, false, $context);
    if ($response === false) {
        return ['blacklisted' => null, 'reason' => null];
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        return ['blacklisted' => null, 'reason' => null];
    }

    if (!empty($data['matches'])) {
        $types = array_unique(array_column($data['matches'], 'threatType'));
        return ['blacklisted' => true, 'reason' => implode(', ', $types)];
    }

    // An empty {} body (no "matches" key, no "error" key) means "clean".
    if (!isset($data['error'])) {
        return ['blacklisted' => false, 'reason' => null];
    }

    return ['blacklisted' => null, 'reason' => null];
}

/**
 * A short, conservative TCP check against this site's own hostname only
 * (never a port range, never the wider server IP) — deliberately limited to
 * a handful of commonly-targeted database/remote-access ports. Shared
 * hosting puts many customers on one IP, so anything wider risks looking
 * like an attack on neighbours and can violate a host's acceptable-use
 * policy even when run against your own domain.
 */
function check_common_ports(string $host): array
{
    $ports = [21 => 'FTP', 22 => 'SSH', 3306 => 'MySQL', 5432 => 'PostgreSQL', 6379 => 'Redis', 27017 => 'MongoDB'];
    $open = [];

    foreach ($ports as $port => $label) {
        $conn = @fsockopen($host, $port, $errno, $errstr, 1.5);
        if ($conn) {
            $open[] = $label . ' (' . $port . ')';
            fclose($conn);
        }
    }

    return $open;
}

/**
 * Decide risk level + reason from a single check's data.
 */
function compute_risk(array $check, int $sslWarnDays, int $updateWarnDays, int $domainWarnDays = 30, int $backupWarnDays = 7): array
{
    $reasons = [];
    $level = 'green';

    if (!$check['is_up']) {
        return ['level' => 'red', 'reason' => 'সাইট ডাউন বা রেসপন্স দিচ্ছে না'];
    }

    if ($check['http_status'] >= 400) {
        $level = 'red';
        $reasons[] = 'HTTP ' . $check['http_status'] . ' এরর';
    }

    if ($check['ssl_valid'] === false) {
        $level = 'red';
        $reasons[] = 'SSL সার্টিফিকেট ইনভ্যালিড বা মেয়াদোত্তীর্ণ';
    } elseif ($check['ssl_days_left'] !== null && $check['ssl_days_left'] <= $sslWarnDays) {
        $level = $level === 'red' ? 'red' : 'yellow';
        $reasons[] = 'SSL ' . $check['ssl_days_left'] . ' দিনের মধ্যে এক্সপায়ার হবে';
    }

    if ($check['domain_days_left'] !== null) {
        if ($check['domain_days_left'] <= 7) {
            $level = 'red';
            $reasons[] = 'ডোমেইন ' . $check['domain_days_left'] . ' দিনের মধ্যে এক্সপায়ার হবে!';
        } elseif ($check['domain_days_left'] <= $domainWarnDays) {
            $level = $level === 'red' ? 'red' : 'yellow';
            $reasons[] = 'ডোমেইন ' . $check['domain_days_left'] . ' দিনের মধ্যে এক্সপায়ার হবে';
        }
    }

    if (!empty($check['exposed_paths_json'])) {
        $exposed = json_decode($check['exposed_paths_json'], true);
        if (!empty($exposed)) {
            $level = 'red';
            $reasons[] = 'সংবেদনশীল পাথ উন্মুক্ত: ' . implode(', ', $exposed);
        }
    }

    if (!empty($check['security_headers_missing'])) {
        $missing = json_decode($check['security_headers_missing'], true);
        if (!empty($missing)) {
            $level = $level === 'red' ? 'red' : 'yellow';
            $reasons[] = count($missing) . 'টা সিকিউরিটি হেডার মিসিং';
        }
    }

    if (!empty($check['blacklisted'])) {
        $level = 'red';
        $reasons[] = 'Google Safe Browsing ব্ল্যাকলিস্টে আছে' . ($check['blacklist_reason'] ? " ({$check['blacklist_reason']})" : '');
    }

    if (!empty($check['open_ports_json'])) {
        $openPorts = json_decode($check['open_ports_json'], true);
        if (!empty($openPorts)) {
            $level = $level === 'red' ? 'red' : 'yellow';
            $reasons[] = 'পাবলিকলি খোলা পোর্ট: ' . implode(', ', $openPorts);
        }
    }

    if (!empty($check['wp_core_integrity_json'])) {
        $integrity = json_decode($check['wp_core_integrity_json'], true);
        $issues = (count($integrity['modified'] ?? []) + count($integrity['unexpected'] ?? []));
        if ($issues > 0) {
            $level = 'red';
            $reasons[] = "WordPress কোর ফাইলে সন্দেহজনক পরিবর্তন ({$issues}টা ফাইল)";
        }
    }

    if (!empty($check['wp_core_latest'])) {
        $level = $level === 'red' ? 'red' : 'yellow';
        $reasons[] = "WordPress core আপডেট আছে ({$check['cms_version']} → {$check['wp_core_latest']})";
    }

    if (!empty($check['wp_plugin_updates_count'])) {
        $level = $level === 'red' ? 'red' : 'yellow';
        $reasons[] = "{$check['wp_plugin_updates_count']}টা প্লাগিনের আপডেট বাকি";
    }

    if (!empty($check['wp_theme_updates_count'])) {
        $level = $level === 'red' ? 'red' : 'yellow';
        $reasons[] = "{$check['wp_theme_updates_count']}টা থিমের আপডেট বাকি";
    }

    if (!empty($check['php_version'])) {
        $majorMinor = implode('.', array_slice(explode('.', $check['php_version']), 0, 2));
        if (in_array($majorMinor, php_eol_versions(), true)) {
            $level = 'red';
            $reasons[] = "PHP {$check['php_version']}-এর সাপোর্ট শেষ হয়ে গেছে, আপডেট জরুরি";
        }
    }

    // Only ever raises risk when a native cPanel backup was actually found
    // and is stale — never for 'not_found'/'unsupported'/'error', since
    // those commonly mean "uses JetBackup" or "Plesk", not "no backup".
    if ($check['backup_status'] === 'ok' && $check['backup_days_old'] !== null && (int) $check['backup_days_old'] > $backupWarnDays) {
        $level = $level === 'red' ? 'red' : 'yellow';
        $reasons[] = "cPanel ব্যাকআপ {$check['backup_days_old']} দিন পুরনো (শেষ: {$check['backup_last_date']})";
    }

    $magentoLatest = get_setting('magento_latest_version', '');
    if (!empty($check['magento_version']) && !empty($magentoLatest)
        && version_compare($check['magento_version'], $magentoLatest, '<')) {
        $level = $level === 'red' ? 'red' : 'yellow';
        $reasons[] = "Magento আপডেট আছে ({$check['magento_version']} → {$magentoLatest})";
    }

    return ['level' => $level, 'reason' => $reasons ? implode('; ', $reasons) : 'সব ঠিক আছে'];
}

/**
 * Run a full check for one site row and store the result.
 */
function run_site_check(array $site): array
{
    $sslWarnDays = (int) get_setting('ssl_warn_days', '14');

    $probe = http_probe($site['url']);
    $host = parse_url($site['url'], PHP_URL_HOST) ?: $site['url'];
    $ssl = (parse_url($site['url'], PHP_URL_SCHEME) === 'https') ? ssl_check($host) : ['valid' => null, 'expires_at' => null, 'days_left' => null];

    $cmsInfo = $probe['ok'] ? detect_cms($site['url'], $probe['body'], $probe['headers'] ?? []) : ['cms' => null, 'version' => null];

    $checkData = [
        'site_id' => $site['id'],
        'http_status' => $probe['status'],
        'is_up' => $probe['ok'] && $probe['status'] && $probe['status'] < 500 ? 1 : 0,
        'response_time_ms' => $probe['response_time_ms'],
        'ssl_valid' => $ssl['valid'] === null ? null : ($ssl['valid'] ? 1 : 0),
        'ssl_expires_at' => $ssl['expires_at'],
        'ssl_days_left' => $ssl['days_left'],
        'cms_detected' => $cmsInfo['cms'],
        'cms_version' => $cmsInfo['version'],
        'wp_core_latest' => null,
        'wp_plugin_updates_count' => null,
        'wp_theme_updates_count' => null,
        'wp_details_json' => null,
        'domain_expiry_date' => null,
        'domain_days_left' => null,
        'security_headers_missing' => null,
        'exposed_paths_json' => null,
        'php_version' => null,
        'magento_version' => null,
        'blacklisted' => null,
        'blacklist_reason' => null,
        'open_ports_json' => null,
        'wp_core_integrity_json' => null,
        'backup_status' => null,
        'backup_last_date' => null,
        'backup_days_old' => null,
    ];

    $domain = domain_expiry_check($site['url']);
    $checkData['domain_expiry_date'] = $domain['expires_at'];
    $checkData['domain_days_left'] = $domain['days_left'];

    if ($probe['ok']) {
        $missingHeaders = check_security_headers($probe['headers'] ?? []);
        $checkData['security_headers_missing'] = $missingHeaders ? json_encode($missingHeaders) : null;

        $exposed = check_exposed_paths($site['url']);
        $checkData['exposed_paths_json'] = $exposed ? json_encode($exposed) : null;
    }

    $safeBrowsingKey = get_setting('google_safe_browsing_api_key', '');
    if ($safeBrowsingKey !== '') {
        $blacklist = google_safe_browsing_check($site['url'], $safeBrowsingKey);
        $checkData['blacklisted'] = $blacklist['blacklisted'] === null ? null : ($blacklist['blacklisted'] ? 1 : 0);
        $checkData['blacklist_reason'] = $blacklist['reason'];
    }

    $openPorts = check_common_ports($host);
    $checkData['open_ports_json'] = $openPorts ? json_encode($openPorts) : null;

    if ($cmsInfo['cms'] === 'Magento' || $site['cms'] === 'Magento') {
        $checkData['cms_detected'] = 'Magento';
        $checkData['magento_version'] = $cmsInfo['version'] ?? magento_version_check($site['url']);
    }

    $domainForLookup = parse_url($site['url'], PHP_URL_HOST) ?: $site['url'];

    if (($site['panel_type'] ?? 'cpanel') === 'plesk') {
        if (!empty($site['plesk_host']) && !empty($site['plesk_username']) && !empty($site['plesk_password'])) {
            $checkData['php_version'] = plesk_get_php_version(
                $site['plesk_host'],
                $site['plesk_username'],
                $site['plesk_password'],
                $domainForLookup
            );
        }
    } elseif (!empty($site['cpanel_host']) && !empty($site['cpanel_username']) && !empty($site['cpanel_api_token'])) {
        $checkData['php_version'] = cpanel_get_php_version(
            $site['cpanel_host'],
            $site['cpanel_username'],
            $site['cpanel_api_token'],
            $domainForLookup
        );
    }

    if (($cmsInfo['cms'] === 'WordPress' || $site['cms'] === 'WordPress') && !empty($site['api_key'])) {
        $wpStatus = wp_fetch_status($site['url'], $site['api_key']);
        if ($wpStatus) {
            $checkData['cms_detected'] = 'WordPress';
            $checkData['cms_version'] = $wpStatus['core_version'] ?? $checkData['cms_version'];
            $checkData['wp_core_latest'] = $wpStatus['core_update_available'] ?? null;

            $pluginUpdates = array_filter($wpStatus['plugins'] ?? [], fn($p) => !empty($p['update_available']));
            $themeUpdates = array_filter($wpStatus['themes'] ?? [], fn($t) => !empty($t['update_available']));

            $checkData['wp_plugin_updates_count'] = count($pluginUpdates);
            $checkData['wp_theme_updates_count'] = count($themeUpdates);
            $checkData['wp_details_json'] = json_encode($wpStatus);

            if (!empty($wpStatus['core_integrity'])) {
                $checkData['wp_core_integrity_json'] = json_encode($wpStatus['core_integrity']);
            }
        }
    }

    $backup = backup_status_for_site($site);
    $checkData['backup_status'] = $backup['status'];
    $checkData['backup_last_date'] = $backup['last_date'];
    $checkData['backup_days_old'] = $backup['days_old'];

    $backupWarnDays = (int) get_setting('backup_warn_days', '7');
    $risk = compute_risk($checkData, $sslWarnDays, (int) get_setting('update_warn_days', '60'), (int) get_setting('domain_warn_days', '30'), $backupWarnDays);
    $checkData['risk_level'] = $risk['level'];
    $checkData['risk_reason'] = $risk['reason'];

    $stmt = get_db()->prepare(
        'INSERT INTO site_checks
            (site_id, http_status, is_up, response_time_ms, ssl_valid, ssl_expires_at, ssl_days_left, cms_detected, cms_version, wp_core_latest, wp_plugin_updates_count, wp_theme_updates_count, wp_details_json, domain_expiry_date, domain_days_left, security_headers_missing, exposed_paths_json, php_version, magento_version, blacklisted, blacklist_reason, open_ports_json, wp_core_integrity_json, backup_status, backup_last_date, backup_days_old, risk_level, risk_reason)
         VALUES
            (:site_id, :http_status, :is_up, :response_time_ms, :ssl_valid, :ssl_expires_at, :ssl_days_left, :cms_detected, :cms_version, :wp_core_latest, :wp_plugin_updates_count, :wp_theme_updates_count, :wp_details_json, :domain_expiry_date, :domain_days_left, :security_headers_missing, :exposed_paths_json, :php_version, :magento_version, :blacklisted, :blacklist_reason, :open_ports_json, :wp_core_integrity_json, :backup_status, :backup_last_date, :backup_days_old, :risk_level, :risk_reason)'
    );
    $stmt->execute($checkData);

    return $checkData;
}

/**
 * Record one audit-trail entry: who (current logged-in user, or 'system'
 * for cron) did what, to which record. Call this right after a
 * state-changing action succeeds — never for plain reads.
 */
function log_activity(string $action, string $details = '', ?string $targetType = null, ?int $targetId = null): void
{
    $user = function_exists('current_user') ? current_user() : null;

    $stmt = get_db()->prepare(
        'INSERT INTO activity_log (user_id, username, action, target_type, target_id, details, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );

    // The logged-in user's id may belong to an already-deleted account (e.g.
    // an admin deleted this user while their session was still active) — the
    // FK would then reject the insert. Never let an audit-log failure take
    // down the actual page/action, so retry once with user_id = null,
    // keeping the username snapshot either way.
    try {
        $stmt->execute([
            $user['id'] ?? null,
            $user['username'] ?? 'system',
            $action,
            $targetType,
            $targetId,
            $details !== '' ? $details : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (PDOException $e) {
        try {
            $stmt->execute([
                null,
                $user['username'] ?? 'system',
                $action,
                $targetType,
                $targetId,
                $details !== '' ? $details : null,
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
        } catch (PDOException $e2) {
            // Audit logging is best-effort; swallow rather than break the caller.
        }
    }
}

/**
 * Recent audit-trail entries, newest first, for the activity-log page.
 * $filters supports 'username' and 'action' (both exact match) to narrow
 * the list down.
 */
function recent_activity(int $limit = 50, int $offset = 0, array $filters = []): array
{
    $where = [];
    $params = [];

    if (!empty($filters['username'])) {
        $where[] = 'username = ?';
        $params[] = $filters['username'];
    }
    if (!empty($filters['action'])) {
        $where[] = 'action = ?';
        $params[] = $filters['action'];
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stmt = get_db()->prepare(
        "SELECT * FROM activity_log {$whereSql} ORDER BY created_at DESC LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function count_activity(array $filters = []): int
{
    $where = [];
    $params = [];

    if (!empty($filters['username'])) {
        $where[] = 'username = ?';
        $params[] = $filters['username'];
    }
    if (!empty($filters['action'])) {
        $where[] = 'action = ?';
        $params[] = $filters['action'];
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stmt = get_db()->prepare("SELECT COUNT(*) FROM activity_log {$whereSql}");
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/**
 * Gather everything the weekly summary report needs: risk breakdown,
 * average uptime, the list of sites currently not green, upcoming
 * SSL/domain/hosting renewals, and pending CMS updates — all computed fresh
 * from the latest check + the last 7 days of history, independent of the
 * per-site alert-dedupe state used for the on-problem Telegram/email alerts.
 */
function weekly_summary_data(): array
{
    $sites = get_db()->query(sites_select_sql() . ' WHERE sites.is_active = 1 ORDER BY sites.name ASC')->fetchAll();

    $backupWarnDays = (int) get_setting('backup_warn_days', '7');

    $riskCounts = ['green' => 0, 'yellow' => 0, 'red' => 0, 'unchecked' => 0];
    $problemSites = [];
    $renewals = [];
    $uptimeValues = [];
    $pluginUpdatesTotal = 0;
    $themeUpdatesTotal = 0;
    $coreUpdatesCount = 0;
    $securityIssuesCount = 0;
    $oldBackups = [];

    foreach ($sites as $site) {
        $check = latest_check_for_site((int) $site['id']);

        if (!$check) {
            $riskCounts['unchecked']++;
            continue;
        }

        $riskCounts[$check['risk_level']]++;

        if ($check['risk_level'] !== 'green') {
            $problemSites[] = [
                'name' => $site['name'],
                'url' => $site['url'],
                'risk_level' => $check['risk_level'],
                'risk_reason' => $check['risk_reason'],
            ];
        }

        $uptime = uptime_percent_for_site((int) $site['id'], 7);
        if ($uptime !== null) {
            $uptimeValues[] = $uptime;
        }

        if (!empty($check['wp_core_latest'])) {
            $coreUpdatesCount++;
        }
        $pluginUpdatesTotal += (int) ($check['wp_plugin_updates_count'] ?? 0);
        $themeUpdatesTotal += (int) ($check['wp_theme_updates_count'] ?? 0);

        if (security_summary($check)['level'] !== 'green') {
            $securityIssuesCount++;
        }

        // Only counted when a native cPanel backup was actually found and is
        // stale — same conservative rule as compute_risk(), since
        // 'not_found'/'unsupported'/'error' commonly just mean JetBackup/Plesk.
        if ($check['backup_status'] === 'ok' && $check['backup_days_old'] !== null && (int) $check['backup_days_old'] > $backupWarnDays) {
            $oldBackups[] = ['name' => $site['name'], 'days_old' => (int) $check['backup_days_old'], 'last_date' => $check['backup_last_date']];
        }

        if ($check['ssl_days_left'] !== null && (int) $check['ssl_days_left'] <= 30) {
            $renewals[] = ['name' => $site['name'], 'type' => 'SSL', 'days_left' => (int) $check['ssl_days_left']];
        }
        if ($check['domain_days_left'] !== null && (int) $check['domain_days_left'] <= 30) {
            $renewals[] = ['name' => $site['name'], 'type' => 'ডোমেইন', 'days_left' => (int) $check['domain_days_left']];
        }
        if (!empty($site['hosting_renewal_date'])) {
            $daysLeft = (int) floor((strtotime($site['hosting_renewal_date']) - time()) / 86400);
            if ($daysLeft <= 30) {
                $renewals[] = ['name' => $site['name'], 'type' => 'হোস্টিং', 'days_left' => $daysLeft];
            }
        }
    }

    usort($renewals, fn($a, $b) => $a['days_left'] <=> $b['days_left']);
    usort($problemSites, fn($a, $b) => ($a['risk_level'] === 'red' ? 0 : 1) <=> ($b['risk_level'] === 'red' ? 0 : 1));
    usort($oldBackups, fn($a, $b) => $b['days_old'] <=> $a['days_old']);

    return [
        'generated_at' => date('Y-m-d H:i'),
        'total_sites' => count($sites),
        'risk_counts' => $riskCounts,
        'avg_uptime_7d' => $uptimeValues ? round(array_sum($uptimeValues) / count($uptimeValues), 1) : null,
        'problem_sites' => $problemSites,
        'renewals' => $renewals,
        'plugin_updates_total' => $pluginUpdatesTotal,
        'theme_updates_total' => $themeUpdatesTotal,
        'core_updates_count' => $coreUpdatesCount,
        'security_issues_count' => $securityIssuesCount,
        'old_backups' => $oldBackups,
    ];
}

/**
 * HTML version of the weekly summary, for the alert email.
 */
function weekly_summary_email_html(array $d): string
{
    $riskRow = function (string $label, string $color, int $count) {
        return "<td style=\"padding:10px 14px;text-align:center;\"><div style=\"font-size:22px;font-weight:700;color:{$color}\">{$count}</div><div style=\"font-size:12px;color:#64748b\">{$label}</div></td>";
    };

    $html = '<div style="font-family:Arial,sans-serif;color:#1e293b;max-width:640px;">';
    $html .= "<h2 style=\"margin-bottom:4px;\">📊 সাপ্তাহিক সামারি রিপোর্ট</h2>";
    $html .= "<p style=\"color:#64748b;font-size:13px;margin-top:0;\">তৈরি হয়েছে: {$d['generated_at']}</p>";

    $html .= '<table style="border-collapse:collapse;width:100%;background:#f8fafc;border-radius:8px;margin-bottom:16px;"><tr>';
    $html .= $riskRow('নিরাপদ', '#059669', $d['risk_counts']['green']);
    $html .= $riskRow('নজরে রাখুন', '#d97706', $d['risk_counts']['yellow']);
    $html .= $riskRow('সমস্যা', '#dc2626', $d['risk_counts']['red']);
    $html .= $riskRow('চেক হয়নি', '#64748b', $d['risk_counts']['unchecked']);
    $html .= '</tr></table>';

    $html .= '<p>মোট সক্রিয় সাইট: <b>' . $d['total_sites'] . "</b> · গড় আপটাইম (৭ দিন): <b>" . ($d['avg_uptime_7d'] !== null ? $d['avg_uptime_7d'] . '%' : '-') . '</b></p>';
    $html .= '<p>পেন্ডিং আপডেট: WordPress Core <b>' . $d['core_updates_count'] . "</b>টা সাইটে, প্লাগিন <b>" . $d['plugin_updates_total'] . '</b>টা, থিম <b>' . $d['theme_updates_total'] . '</b>টা · সিকিউরিটি ইস্যু থাকা সাইট: <b>' . $d['security_issues_count'] . '</b>টা</p>';

    if ($d['problem_sites']) {
        $html .= '<h3 style="margin-bottom:6px;">⚠ সমস্যাযুক্ত সাইট (' . count($d['problem_sites']) . "টা)</h3>";
        $html .= '<table style="border-collapse:collapse;width:100%;font-size:13px;">';
        foreach (array_slice($d['problem_sites'], 0, 30) as $p) {
            $color = $p['risk_level'] === 'red' ? '#dc2626' : '#d97706';
            $html .= '<tr style="border-bottom:1px solid #e2e8f0;">'
                . '<td style="padding:6px 8px;color:' . $color . ';font-weight:600;white-space:nowrap;">' . ($p['risk_level'] === 'red' ? '🔴' : '🟡') . ' ' . htmlspecialchars($p['name']) . '</td>'
                . '<td style="padding:6px 8px;color:#475569;">' . htmlspecialchars($p['risk_reason']) . '</td>'
                . '</tr>';
        }
        $html .= '</table>';
        if (count($d['problem_sites']) > 30) {
            $html .= '<p style="color:#64748b;font-size:12px;">... আরও ' . (count($d['problem_sites']) - 30) . "টা, ড্যাশবোর্ডে দেখুন।</p>";
        }
    }

    if ($d['renewals']) {
        $html .= '<h3 style="margin-bottom:6px;">🏷 আগামী ৩০ দিনে মেয়াদ শেষ হবে (' . count($d['renewals']) . "টা)</h3>";
        $html .= '<table style="border-collapse:collapse;width:100%;font-size:13px;">';
        foreach (array_slice($d['renewals'], 0, 30) as $r) {
            $color = $r['days_left'] <= 7 ? '#dc2626' : '#d97706';
            $html .= '<tr style="border-bottom:1px solid #e2e8f0;">'
                . '<td style="padding:6px 8px;white-space:nowrap;">' . htmlspecialchars($r['name']) . '</td>'
                . '<td style="padding:6px 8px;color:#475569;">' . htmlspecialchars($r['type']) . '</td>'
                . '<td style="padding:6px 8px;color:' . $color . ';font-weight:600;">' . $r['days_left'] . ' দিন</td>'
                . '</tr>';
        }
        $html .= '</table>';
    }

    if ($d['old_backups']) {
        $html .= '<h3 style="margin-bottom:6px;">💾 পুরনো cPanel ব্যাকআপ (' . count($d['old_backups']) . "টা)</h3>";
        $html .= '<p style="color:#64748b;font-size:12px;margin-top:0;">শুধু যেসব সাইটে cPanel-এর নিজস্ব native ব্যাকআপ পাওয়া গেছে কিন্তু পুরনো, তাদেরই দেখানো হচ্ছে — JetBackup/Plesk ব্যবহার করা সাইট এখানে আসবে না।</p>';
        $html .= '<table style="border-collapse:collapse;width:100%;font-size:13px;">';
        foreach (array_slice($d['old_backups'], 0, 30) as $b) {
            $html .= '<tr style="border-bottom:1px solid #e2e8f0;">'
                . '<td style="padding:6px 8px;white-space:nowrap;">' . htmlspecialchars($b['name']) . '</td>'
                . '<td style="padding:6px 8px;color:#d97706;font-weight:600;">' . $b['days_old'] . ' দিন আগে (' . htmlspecialchars($b['last_date']) . ')</td>'
                . '</tr>';
        }
        $html .= '</table>';
    }

    if (!$d['problem_sites'] && !$d['renewals'] && !$d['old_backups']) {
        $html .= '<p style="color:#059669;">✅ এই সপ্তাহে কোনো সমস্যা বা আসন্ন মেয়াদ-শেষ নেই — সবকিছু ঠিক আছে।</p>';
    }

    $html .= '</div>';
    return $html;
}

/**
 * Plain-text version for Telegram (HTML parse_mode, but only a small subset
 * of tags — bold/italic — so this stays much simpler than the email HTML).
 */
function weekly_summary_telegram_text(array $d): string
{
    $lines = [];
    $lines[] = '📊 <b>সাপ্তাহিক সামারি রিপোর্ট</b>';
    $lines[] = "মোট সক্রিয় সাইট: {$d['total_sites']} · গড় আপটাইম (৭ দিন): " . ($d['avg_uptime_7d'] !== null ? $d['avg_uptime_7d'] . '%' : '-');
    $lines[] = "🟢 নিরাপদ {$d['risk_counts']['green']} · 🟡 নজরে রাখুন {$d['risk_counts']['yellow']} · 🔴 সমস্যা {$d['risk_counts']['red']} · ⚪ চেক হয়নি {$d['risk_counts']['unchecked']}";
    $lines[] = "আপডেট বাকি: Core {$d['core_updates_count']}, প্লাগিন {$d['plugin_updates_total']}, থিম {$d['theme_updates_total']} · সিকিউরিটি ইস্যু: {$d['security_issues_count']}টা সাইট";

    if ($d['problem_sites']) {
        $lines[] = '';
        $lines[] = '<b>⚠ সমস্যাযুক্ত সাইট:</b>';
        foreach (array_slice($d['problem_sites'], 0, 15) as $p) {
            $emoji = $p['risk_level'] === 'red' ? '🔴' : '🟡';
            $lines[] = "{$emoji} {$p['name']}: {$p['risk_reason']}";
        }
        if (count($d['problem_sites']) > 15) {
            $lines[] = '... আরও ' . (count($d['problem_sites']) - 15) . 'টা, ড্যাশবোর্ডে দেখুন।';
        }
    }

    if ($d['renewals']) {
        $lines[] = '';
        $lines[] = '<b>🏷 আগামী ৩০ দিনে মেয়াদ শেষ হবে:</b>';
        foreach (array_slice($d['renewals'], 0, 15) as $r) {
            $lines[] = "{$r['name']} — {$r['type']} {$r['days_left']} দিনে";
        }
        if (count($d['renewals']) > 15) {
            $lines[] = '... আরও ' . (count($d['renewals']) - 15) . 'টা।';
        }
    }

    if ($d['old_backups']) {
        $lines[] = '';
        $lines[] = '<b>💾 পুরনো cPanel ব্যাকআপ:</b>';
        foreach (array_slice($d['old_backups'], 0, 15) as $b) {
            $lines[] = "{$b['name']} — {$b['days_old']} দিন আগে ({$b['last_date']})";
        }
        if (count($d['old_backups']) > 15) {
            $lines[] = '... আরও ' . (count($d['old_backups']) - 15) . 'টা।';
        }
    }

    if (!$d['problem_sites'] && !$d['renewals'] && !$d['old_backups']) {
        $lines[] = '';
        $lines[] = '✅ এই সপ্তাহে কোনো সমস্যা বা আসন্ন মেয়াদ-শেষ নেই।';
    }

    return implode("\n", $lines);
}

/**
 * Build + send the weekly summary over whichever channels (email/Telegram)
 * are configured. Safe to call any time — used both by the scheduled cron
 * run and the "এখনই টেস্ট রিপোর্ট পাঠান" button in settings.php.
 */
function send_weekly_summary_now(): array
{
    $data = weekly_summary_data();
    $emailOk = send_alert_email('📊 সাপ্তাহিক সামারি রিপোর্ট', weekly_summary_email_html($data));
    $telegramOk = telegram_send(weekly_summary_telegram_text($data));

    return ['email_ok' => $emailOk, 'telegram_ok' => $telegramOk, 'data' => $data];
}

/**
 * Whether the scheduled (cron) weekly summary should fire right now: the
 * feature must be enabled, today must be the configured day of week, and it
 * must not have already been sent today — so running this script daily (or
 * more than once on the right day) never double-sends.
 */
function should_send_weekly_summary(): bool
{
    if (get_setting('weekly_summary_enabled', '1') !== '1') {
        return false;
    }

    $configuredDay = (int) get_setting('weekly_summary_day', '1');
    if ((int) date('w') !== $configuredDay) {
        return false;
    }

    return get_setting('last_weekly_summary_sent', '') !== date('Y-m-d');
}

function mark_weekly_summary_sent(): void
{
    set_setting('last_weekly_summary_sent', date('Y-m-d'));
}

/**
 * Decide whether the cron alert (Telegram/email) should fire for this site's
 * latest risk level, so that an unchanged red/yellow state doesn't re-alert
 * on every single cron run. Fires on a state change (e.g. green -> yellow,
 * yellow -> red) immediately, and otherwise re-fires only every
 * $repeatHours as a reminder that the issue is still unresolved.
 */
function should_send_risk_alert(array $site, string $riskLevel, int $repeatHours): bool
{
    if ($riskLevel === 'green') {
        return false;
    }

    $lastLevel = $site['last_alert_level'] ?? null;
    if ($lastLevel !== $riskLevel) {
        return true;
    }

    $lastAt = $site['last_alert_at'] ?? null;
    if ($lastAt === null) {
        return true;
    }

    return (time() - strtotime($lastAt)) >= $repeatHours * 3600;
}

/**
 * Record that a risk alert was just sent for this site, so the next cron
 * run can tell whether the state changed or it's time for a repeat reminder.
 */
function mark_risk_alert_sent(int $siteId, string $riskLevel): void
{
    get_db()->prepare('UPDATE sites SET last_alert_level = ?, last_alert_at = NOW() WHERE id = ?')
        ->execute([$riskLevel, $siteId]);
}

/**
 * Clear a site's alert-dedupe state once it's back to green, so the next
 * time it turns red/yellow is treated as a fresh state change (alerts
 * immediately) rather than silently waiting out the repeat interval.
 */
function clear_risk_alert_state(int $siteId): void
{
    get_db()->prepare('UPDATE sites SET last_alert_level = NULL, last_alert_at = NULL WHERE id = ?')
        ->execute([$siteId]);
}

/**
 * Same dedupe idea as should_send_risk_alert(), but for the hosting-renewal
 * reminder, which has no "level" to compare — just re-fire every
 * $repeatHours while the renewal date is within the warning window.
 */
function should_send_renewal_alert(array $site, int $repeatHours): bool
{
    $lastAt = $site['last_renewal_alert_at'] ?? null;
    if ($lastAt === null) {
        return true;
    }

    return (time() - strtotime($lastAt)) >= $repeatHours * 3600;
}

function mark_renewal_alert_sent(int $siteId): void
{
    get_db()->prepare('UPDATE sites SET last_renewal_alert_at = NOW() WHERE id = ?')
        ->execute([$siteId]);
}

function latest_check_for_site(int $siteId): ?array
{
    $stmt = get_db()->prepare(
        'SELECT * FROM site_checks WHERE site_id = ? ORDER BY checked_at DESC LIMIT 1'
    );
    $stmt->execute([$siteId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Latest check for every given site in one query (site_id => check row),
 * instead of one query per site — used by the dashboard and exports,
 * which would otherwise run a separate latest_check_for_site() per row.
 */
function latest_checks_for_sites(array $siteIds): array
{
    $siteIds = array_values(array_unique(array_map('intval', $siteIds)));
    if (!$siteIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($siteIds), '?'));
    $stmt = get_db()->prepare(
        "SELECT * FROM (
             SELECT sc.*, ROW_NUMBER() OVER (PARTITION BY sc.site_id ORDER BY sc.checked_at DESC) AS rn
             FROM site_checks sc
             WHERE sc.site_id IN ($placeholders)
         ) ranked WHERE ranked.rn = 1"
    );
    $stmt->execute($siteIds);

    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        unset($row['rn']);
        $result[(int) $row['site_id']] = $row;
    }
    return $result;
}

/**
 * Recent checks for a site, newest first — used for the uptime timeline.
 */
function check_history_for_site(int $siteId, int $limit = 30): array
{
    $stmt = get_db()->prepare(
        'SELECT is_up, http_status, checked_at FROM site_checks WHERE site_id = ? ORDER BY checked_at DESC LIMIT ' . (int) $limit
    );
    $stmt->execute([$siteId]);
    return $stmt->fetchAll();
}

/**
 * Uptime percentage over the last N days for a site.
 */
function uptime_percent_for_site(int $siteId, int $days = 7): ?float
{
    $stmt = get_db()->prepare(
        'SELECT COUNT(*) as total, SUM(is_up) as up_count FROM site_checks
         WHERE site_id = ? AND checked_at >= DATE_SUB(NOW(), INTERVAL ? DAY)'
    );
    $stmt->execute([$siteId, $days]);
    $row = $stmt->fetch();

    if (!$row || (int) $row['total'] === 0) {
        return null;
    }

    return round(((int) $row['up_count'] / (int) $row['total']) * 100, 1);
}

/**
 * Uptime percentage over the last N days for every given site in one
 * query (site_id => percent|null) — the batch counterpart of
 * uptime_percent_for_site(), used where a page loops over many sites.
 */
function uptime_percents_for_sites(array $siteIds, int $days = 7): array
{
    $siteIds = array_values(array_unique(array_map('intval', $siteIds)));
    if (!$siteIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($siteIds), '?'));
    $stmt = get_db()->prepare(
        "SELECT site_id, COUNT(*) AS total, SUM(is_up) AS up_count
         FROM site_checks
         WHERE site_id IN ($placeholders) AND checked_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
         GROUP BY site_id"
    );
    $stmt->execute([...$siteIds, $days]);

    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        $total = (int) $row['total'];
        $result[(int) $row['site_id']] = $total > 0 ? round(((int) $row['up_count'] / $total) * 100, 1) : null;
    }
    return $result;
}

/**
 * Dumps the whole application database to a timestamped .sql file via
 * mysqldump, then deletes dumps older than the configured retention.
 * The DB password is passed via a short-lived --defaults-extra-file
 * rather than on the command line, so it never shows up in the process list.
 */
function run_database_backup(): array
{
    if (get_setting('backup_enabled', '1') !== '1') {
        return ['success' => false, 'skipped' => true, 'error' => 'ডেটাবেজ ব্যাকআপ ফিচার বন্ধ আছে (সেটিংস থেকে চালু করুন)।'];
    }

    $backupDir = rtrim(get_setting('backup_dir', '') ?: (__DIR__ . '/../database/backups'), '/\\');
    $retentionDays = max(1, (int) get_setting('backup_retention_days', '14'));
    $mysqldumpPath = get_setting('mysqldump_path', '') ?: 'C:\\xampp\\mysql\\bin\\mysqldump.exe';

    if (!is_dir($backupDir) && !@mkdir($backupDir, 0755, true) && !is_dir($backupDir)) {
        return ['success' => false, 'error' => "ব্যাকআপ ফোল্ডার তৈরি করা যায়নি: {$backupDir}"];
    }

    $filename = 'server_management_' . date('Y-m-d_His') . '.sql';
    $filepath = $backupDir . DIRECTORY_SEPARATOR . $filename;
    $errFile = $filepath . '.err';

    $defaultsFile = tempnam(sys_get_temp_dir(), 'sm_backup_');
    file_put_contents($defaultsFile, "[client]\nuser=" . DB_USER . "\npassword=" . DB_PASS . "\nhost=" . DB_HOST . "\n");
    @chmod($defaultsFile, 0600);

    $cmd = escapeshellarg($mysqldumpPath)
        . ' --defaults-extra-file=' . escapeshellarg($defaultsFile)
        . ' --single-transaction --routines --triggers '
        . escapeshellarg(DB_NAME)
        . ' > ' . escapeshellarg($filepath)
        . ' 2> ' . escapeshellarg($errFile);

    exec($cmd, $output, $exitCode);
    @unlink($defaultsFile);

    $errOutput = file_exists($errFile) ? trim((string) file_get_contents($errFile)) : '';
    if (file_exists($errFile)) {
        @unlink($errFile);
    }

    $success = $exitCode === 0 && file_exists($filepath) && filesize($filepath) > 0;
    $size = $success ? filesize($filepath) : 0;

    if (!$success && file_exists($filepath)) {
        @unlink($filepath);
    }

    $deleted = 0;
    foreach (glob($backupDir . DIRECTORY_SEPARATOR . 'server_management_*.sql') ?: [] as $oldFile) {
        if (filemtime($oldFile) < time() - $retentionDays * 86400) {
            @unlink($oldFile);
            $deleted++;
        }
    }

    if ($success) {
        set_setting('last_db_backup_at', date('Y-m-d H:i:s'));
        set_setting('last_db_backup_file', $filename);
        set_setting('last_db_backup_size', (string) $size);
    }

    return [
        'success' => $success,
        'file' => $filename,
        'path' => $filepath,
        'size' => $size,
        'error' => $errOutput,
        'deleted' => $deleted,
    ];
}

/**
 * Whether the hourly site-check cron (cron/check_sites.php) is actually
 * still running. The cron itself is what the dashboard's alerts depend
 * on, so a silent failure here (Task Scheduler disabled, PHP error, a
 * rebooted server) would otherwise go unnoticed until a site broke and
 * nobody got warned.
 */
function cron_health_status(): array
{
    $lastAt = get_setting('last_check_run_at', '');
    $intervalMinutes = max(1, (int) get_setting('check_interval_minutes', '60'));
    $sitesChecked = get_setting('last_check_sites_count', '');

    if ($lastAt === '') {
        return [
            'last_at' => null,
            'minutes_ago' => null,
            'stale' => true,
            'interval_minutes' => $intervalMinutes,
            'sites_checked' => null,
        ];
    }

    $minutesAgo = (int) floor((time() - strtotime($lastAt)) / 60);

    return [
        'last_at' => $lastAt,
        'minutes_ago' => $minutesAgo,
        'stale' => $minutesAgo > $intervalMinutes * 2,
        'interval_minutes' => $intervalMinutes,
        'sites_checked' => $sitesChecked !== '' ? (int) $sitesChecked : null,
    ];
}

/**
 * Turns on (or regenerates) a site's read-only client share link and
 * returns the new token. Long and random enough that it isn't
 * practically guessable — this token is the only thing standing between
 * a stranger and the share page, since that page itself needs no login.
 */
function generate_site_share_token(int $siteId): string
{
    $token = bin2hex(random_bytes(24));
    get_db()->prepare('UPDATE sites SET share_token = ? WHERE id = ?')->execute([$token, $siteId]);
    return $token;
}

function revoke_site_share_token(int $siteId): void
{
    get_db()->prepare('UPDATE sites SET share_token = NULL WHERE id = ?')->execute([$siteId]);
}

/**
 * Looks up a site by its share token for the public share page. Selects
 * only fields safe to hand to someone with no login — never the
 * sites_select_sql() join, which carries cPanel/Plesk credentials.
 */
function site_by_share_token(string $token): ?array
{
    $stmt = get_db()->prepare(
        'SELECT id, name, url, hosting_renewal_date FROM sites WHERE share_token = ? AND is_active = 1'
    );
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    return $row ?: null;
}
