<?php
declare(strict_types=1);

/**
 * Apelează Bot API. Returnează răspunsul decodat (cheia „ok” spune dacă a reușit).
 */
function telegram_api(string $method, array $params = []): array
{
    $token = (string) config('telegram.bot_token', '');
    if ($token === '') {
        return ['ok' => false, 'description' => 'Lipsește telegram.bot_token din config.php'];
    }

    $ch = curl_init("https://api.telegram.org/bot{$token}/{$method}");
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($params, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $body = curl_exec($ch);
    $error = curl_error($ch);

    if ($body === false) {
        return ['ok' => false, 'description' => 'Eroare de rețea: ' . $error];
    }
    $data = json_decode((string) $body, true);
    return is_array($data) ? $data : ['ok' => false, 'description' => 'Răspuns invalid: ' . $body];
}

function telegram_chat_id(): string
{
    $fromConfig = (string) config('telegram.chat_id', '');
    return $fromConfig !== '' ? $fromConfig : (string) get_setting('telegram_chat_id', '');
}

/** Trimite un mesaj HTML și îl înregistrează în notifications_log. */
function telegram_send(string $text, string $kind = 'message'): array
{
    $chatId = telegram_chat_id();
    if ((string) config('telegram.bot_token', '') === '') {
        $result = ['ok' => false, 'description' => 'Lipsește telegram.bot_token din config.php'];
    } elseif ($chatId === '') {
        $result = ['ok' => false, 'description' => 'Nu este setat chat_id. Mergi la Setări.'];
    } else {
        $result = telegram_api('sendMessage', [
            'chat_id'                  => $chatId,
            'text'                     => $text,
            'parse_mode'               => 'HTML',
            'disable_web_page_preview' => true,
        ]);
    }

    try {
        db()->prepare('INSERT INTO notifications_log (kind, message, success, response) VALUES (?, ?, ?, ?)')
            ->execute([$kind, $text, !empty($result['ok']) ? 1 : 0, json_encode($result, JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable) {
        // Jurnalul e opțional; mesajul a plecat oricum
    }

    return $result;
}

/** Explicație pe înțeles pentru o eroare Telegram. */
function telegram_error_hint(string $description): string
{
    return match (true) {
        str_contains($description, 'bot_token')        => 'Telegram neconfigurat: lipsește tokenul botului în config.php',
        str_contains($description, 'chat_id')          => 'Telegram neconfigurat: alege conversația din Setări → Caută conversații',
        str_contains($description, 'Unauthorized')     => 'Token greșit în config.php',
        str_contains($description, 'chat not found'),
        str_contains($description, 'bot was blocked')  => 'Botul nu poate scrie în conversație: apasă Start în bot',
        $description === ''                            => 'Motiv necunoscut',
        default                                        => $description,
    };
}

/**
 * Caută în ultimele mesaje primite de bot chat-urile care i-au scris.
 * Funcționează doar cât timp botul nu are webhook setat.
 */
function telegram_discover_chats(): array
{
    $res = telegram_api('getUpdates', ['limit' => 50]);
    if (empty($res['ok'])) {
        return ['error' => $res['description'] ?? 'Eroare necunoscută'];
    }
    $chats = [];
    foreach ($res['result'] ?? [] as $update) {
        $chat = $update['message']['chat'] ?? $update['my_chat_member']['chat'] ?? null;
        if ($chat) {
            $name = trim(($chat['first_name'] ?? '') . ' ' . ($chat['last_name'] ?? '')) ?: ($chat['title'] ?? '');
            $chats[(string) $chat['id']] = $name . (isset($chat['username']) ? ' (@' . $chat['username'] . ')' : '');
        }
    }
    return ['chats' => $chats];
}
