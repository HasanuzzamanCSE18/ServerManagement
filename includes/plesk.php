<?php

/**
 * Plesk REST API (v2) integration — read-only. Unlike cPanel, this Plesk
 * version has no separate revocable API-token mechanism: the API uses plain
 * HTTP Basic Auth, so the account used here MUST be a dedicated,
 * Restricted-Mode administrator account scoped to "Ability to use remote
 * API" + PHP settings only (not the real admin password).
 */

function plesk_api_request(string $host, string $username, string $password, string $path): ?array
{
    $url = 'https://' . rtrim($host, '/') . ':8443' . $path;

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 15,
            'ignore_errors' => true,
            'header' => "Authorization: Basic " . base64_encode($username . ':' . $password) . "\r\n"
                . "Content-Type: application/json\r\n",
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);

    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        return null;
    }

    $data = json_decode($body, true);
    return is_array($data) ? $data : null;
}

/**
 * Raw per-domain list (id, name, base_domain_id, ...) from GET /api/v2/domains.
 * Cached per (host, username, password) for the lifetime of the current PHP
 * process, since the same Plesk account is often reused across several sites
 * in one check run — mirrors cpanel_fetch_vhost_versions().
 */
function plesk_fetch_domains_raw(string $host, string $username, string $password): ?array
{
    static $cache = [];

    $cacheKey = md5($host . '|' . $username . '|' . $password);

    if (!array_key_exists($cacheKey, $cache)) {
        $data = plesk_api_request($host, $username, $password, '/api/v2/domains');
        $cache[$cacheKey] = is_array($data) ? $data : null;
    }

    return $cache[$cacheKey];
}

/**
 * List every domain under a Plesk account — this is how a Plesk "server"
 * proves which domains actually live on it, same role as
 * cpanel_list_domains() plays for cPanel servers.
 */
function plesk_list_domains(string $host, string $username, string $password): array
{
    $data = plesk_fetch_domains_raw($host, $username, $password);

    if ($data === null) {
        return ['ok' => false, 'error' => 'Plesk-এর সাথে সংযোগ করা যায়নি। হোস্টনেম, ইউজারনেম বা পাসওয়ার্ড ঠিক আছে কিনা দেখুন।', 'domains' => []];
    }

    $domains = [];
    foreach ($data as $d) {
        if (empty($d['name'])) {
            continue;
        }
        $domains[] = [
            'domain' => $d['name'],
            'type' => ((int) ($d['base_domain_id'] ?? 0) === 0) ? 'main' : 'addon',
        ];
    }

    return ['ok' => true, 'error' => null, 'domains' => $domains];
}

/**
 * PHP version for one domain, via GET /api/v2/domains/{id}/php. Returns
 * major.minor (e.g. "7.4"), same format as cpanel_get_php_version(), so
 * run_site_check() can treat both the same way.
 */
function plesk_get_php_version(string $host, string $username, string $password, string $domain): ?string
{
    $domains = plesk_fetch_domains_raw($host, $username, $password);
    if ($domains === null) {
        return null;
    }

    $domain = preg_replace('#^www\.#i', '', strtolower($domain));
    $domainId = null;
    foreach ($domains as $d) {
        $n = preg_replace('#^www\.#i', '', strtolower($d['name'] ?? ''));
        if ($n === $domain) {
            $domainId = $d['id'] ?? null;
            break;
        }
    }

    if ($domainId === null) {
        return null;
    }

    $phpData = plesk_api_request($host, $username, $password, "/api/v2/domains/{$domainId}/php");
    if (!is_array($phpData) || empty($phpData['handler']['version'])) {
        return null;
    }

    return $phpData['handler']['version'];
}
