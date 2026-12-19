<?php

require_once __DIR__ . '/db.php';

function telegram_send(string $message): bool
{
    $token = get_setting('telegram_bot_token');
    $chatId = get_setting('telegram_chat_id');

    if ($token === '' || $chatId === '') {
        return false;
    }

    $url = "https://api.telegram.org/bot{$token}/sendMessage";
    $postData = http_build_query([
        'chat_id' => $chatId,
        'text' => $message,
        'parse_mode' => 'HTML',
    ]);

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $postData,
            'timeout' => 10,
            'ignore_errors' => true,
        ],
    ]);

    $response = @file_get_contents($url, false, $context);

    return $response !== false;
}
