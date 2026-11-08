<?php
/**
 * Reminder zilnic pe Telegram. Se rulează din cron (cPanel → Cron Jobs):
 *   0 8 * * * /usr/local/bin/php /home/USER/utilitati/cron/daily.php
 *
 * Opțiuni:
 *   --dry-run   afișează mesajul fără să-l trimită
 *   --force     trimite chiar dacă azi s-a trimis deja
 *   --date=YYYY-MM-DD  simulează altă zi (pentru teste)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Doar din linia de comandă.');
}

require __DIR__ . '/../src/bootstrap.php';

$opts = getopt('', ['dry-run', 'force', 'date:']);
$dryRun = isset($opts['dry-run']);
$force = isset($opts['force']);
$today = isset($opts['date']) && valid_date($opts['date']) ? new DateTimeImmutable($opts['date']) : today();

if (!$dryRun && !$force && get_setting('last_digest_date') === $today->format('Y-m-d')) {
    echo "Reminderul pentru {$today->format('Y-m-d')} a fost deja trimis.\n";
    exit(0);
}

$text = build_digest($today);
if ($text === null) {
    echo "Nimic de amintit azi.\n";
    exit(0);
}

if ($dryRun) {
    echo $text, "\n";
    exit(0);
}

$res = telegram_send($text, 'daily');
if (empty($res['ok'])) {
    fwrite(STDERR, 'Eroare Telegram: ' . ($res['description'] ?? '?') . "\n");
    exit(1);
}
set_setting('last_digest_date', $today->format('Y-m-d'));
echo "Trimis.\n";
