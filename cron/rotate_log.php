<?php

/**
 * Keeps cron/logs/cron.log from growing forever. Run as a separate PHP
 * process from each .bat wrapper, BEFORE that wrapper's own `>>`
 * redirection opens the log for append — doing the rename here, outside
 * that open handle, avoids fighting Windows' more aggressive file locking
 * (a rename while another process holds the file open for append can
 * simply fail there).
 */

$logFile = __DIR__ . '/logs/cron.log';
$maxBytes = 5 * 1024 * 1024; // 5 MB
$keepRotated = 5;

if (!file_exists($logFile) || filesize($logFile) < $maxBytes) {
    exit;
}

$rotated = __DIR__ . '/logs/cron_' . date('Y-m-d_His') . '.log';
rename($logFile, $rotated);

$oldLogs = glob(__DIR__ . '/logs/cron_*.log') ?: [];
usort($oldLogs, fn($a, $b) => filemtime($b) <=> filemtime($a));
foreach (array_slice($oldLogs, $keepRotated) as $oldLog) {
    unlink($oldLog);
}
