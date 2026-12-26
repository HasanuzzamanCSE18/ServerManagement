<?php

require_once __DIR__ . '/db.php';

/**
 * Minimal SMTP client (no external dependencies, matches the rest of this
 * project's plain-PHP style) — supports implicit TLS (port 465) and
 * STARTTLS (port 587), with AUTH LOGIN. Good enough for alert emails sent
 * a few times a day; not a general-purpose mailer.
 */
function smtp_send(
    string $host,
    int $port,
    string $encryption, // 'ssl', 'tls', or 'none'
    string $username,
    string $password,
    string $fromEmail,
    string $fromName,
    string $toEmail, // one address, or several separated by commas
    string $subject,
    string $htmlBody
): array {
    $recipients = array_filter(array_map('trim', explode(',', $toEmail)));
    if (empty($recipients)) {
        return ['ok' => false, 'error' => 'কোনো প্রাপকের ইমেইল দেওয়া হয়নি।'];
    }

    $remote = ($encryption === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
    $socket = @stream_socket_client($remote, $errno, $errstr, 15);
    if (!$socket) {
        return ['ok' => false, 'error' => "সংযোগ ব্যর্থ: {$errstr} ({$errno})"];
    }
    stream_set_timeout($socket, 15);

    $read = function () use ($socket): string {
        $data = '';
        while (($line = fgets($socket, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };

    $write = function (string $cmd) use ($socket): void {
        fwrite($socket, $cmd . "\r\n");
    };

    $expect = function (string $response, string $expectedCode) {
        return strpos($response, $expectedCode) === 0;
    };

    $banner = $read();
    if (!$expect($banner, '220')) {
        fclose($socket);
        return ['ok' => false, 'error' => 'সার্ভার থেকে সাড়া পাওয়া যায়নি: ' . trim($banner)];
    }

    $write('EHLO localhost');
    $ehloResp = $read();

    if ($encryption === 'tls') {
        $write('STARTTLS');
        $resp = $read();
        if (!$expect($resp, '220')) {
            fclose($socket);
            return ['ok' => false, 'error' => 'STARTTLS ব্যর্থ: ' . trim($resp)];
        }
        if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($socket);
            return ['ok' => false, 'error' => 'TLS এনক্রিপশন চালু করা যায়নি।'];
        }
        $write('EHLO localhost');
        $ehloResp = $read();
    }

    if ($username !== '') {
        $write('AUTH LOGIN');
        $resp = $read();
        if (!$expect($resp, '334')) {
            fclose($socket);
            return ['ok' => false, 'error' => 'AUTH LOGIN সমর্থিত না: ' . trim($resp)];
        }
        $write(base64_encode($username));
        $resp = $read();
        if (!$expect($resp, '334')) {
            fclose($socket);
            return ['ok' => false, 'error' => 'ইউজারনেম গ্রহণ করা হয়নি: ' . trim($resp)];
        }
        $write(base64_encode($password));
        $resp = $read();
        if (!$expect($resp, '235')) {
            fclose($socket);
            return ['ok' => false, 'error' => 'লগইন ব্যর্থ, ইউজারনেম/পাসওয়ার্ড চেক করুন: ' . trim($resp)];
        }
    }

    $write("MAIL FROM:<{$fromEmail}>");
    $resp = $read();
    if (!$expect($resp, '250')) {
        fclose($socket);
        return ['ok' => false, 'error' => 'MAIL FROM প্রত্যাখ্যাত: ' . trim($resp)];
    }

    foreach ($recipients as $recipient) {
        $write("RCPT TO:<{$recipient}>");
        $resp = $read();
        if (!$expect($resp, '250') && !$expect($resp, '251')) {
            fclose($socket);
            return ['ok' => false, 'error' => "RCPT TO প্রত্যাখ্যাত ({$recipient}): " . trim($resp)];
        }
    }

    $write('DATA');
    $resp = $read();
    if (!$expect($resp, '354')) {
        fclose($socket);
        return ['ok' => false, 'error' => 'DATA কমান্ড প্রত্যাখ্যাত: ' . trim($resp)];
    }

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = [
        'From: ' . ($fromName !== '' ? "{$fromName} <{$fromEmail}>" : $fromEmail),
        'To: ' . implode(', ', $recipients),
        'Subject: ' . $encodedSubject,
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        'Date: ' . date('r'),
    ];

    // Stuff any line starting with a lone "." per RFC 5321, then terminate with "\r\n.\r\n".
    $bodyChunked = chunk_split(base64_encode($htmlBody));
    $bodyStuffed = preg_replace('/^\./m', '..', $bodyChunked);

    $write(implode("\r\n", $headers) . "\r\n\r\n" . $bodyStuffed . "\r\n.");
    $resp = $read();
    if (!$expect($resp, '250')) {
        fclose($socket);
        return ['ok' => false, 'error' => 'মেইল পাঠানো যায়নি: ' . trim($resp)];
    }

    $write('QUIT');
    fclose($socket);

    return ['ok' => true, 'error' => null];
}

/**
 * Sends an alert email using the SMTP settings configured in settings.php.
 * Returns false silently (never throws) when SMTP isn't configured, so this
 * is safe to call unconditionally from cron.
 */
/**
 * $toOverride lets a caller send to a specific address (e.g. one staff
 * member's own notify_email) instead of the globally configured recipient
 * list, while still using the same SMTP settings.
 */
function send_alert_email(string $subject, string $htmlBody, ?string $toOverride = null): bool
{
    $host = get_setting('smtp_host', '');
    $to = $toOverride !== null && $toOverride !== '' ? $toOverride : get_setting('alert_email_to', '');

    if ($host === '' || $to === '') {
        return false;
    }

    $port = (int) get_setting('smtp_port', '587');
    $encryption = get_setting('smtp_encryption', 'tls');
    $username = get_setting('smtp_username', '');
    $password = get_setting('smtp_password', '');
    $fromEmail = get_setting('smtp_from_email', '') ?: $username;
    $fromName = get_setting('smtp_from_name', 'Server Management');

    $result = smtp_send($host, $port, $encryption, $username, $password, $fromEmail, $fromName, $to, $subject, $htmlBody);

    if (!$result['ok']) {
        error_log('send_alert_email failed: ' . $result['error']);
    }

    return $result['ok'];
}
