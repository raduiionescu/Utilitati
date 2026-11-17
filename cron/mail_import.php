<?php
/**
 * Import facturi din căsuța de email (IMAP). Rulează din cron la 15 minute:
 *   *\/15 * * * * /usr/local/bin/php /home/USER/utilitati/cron/mail_import.php
 *
 * Opțiuni:
 *   --file=cale.eml   procesează un fișier .eml local în loc de IMAP (pentru teste)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Doar din linia de comandă.');
}

require __DIR__ . '/../src/bootstrap.php';

$opts = getopt('', ['file:']);

if (isset($opts['file'])) {
    $raw = @file_get_contents($opts['file']);
    if ($raw === false) {
        fwrite(STDERR, "Nu pot citi {$opts['file']}\n");
        exit(1);
    }
    $r = process_email($raw, 'upload');
    echo $r['status'], ': ', $r['message'] ?? '', "\n";
    exit(0);
}

if (!mail_configured()) {
    echo "Importul din email nu este configurat (mail.enabled în config.php).\n";
    exit(0);
}

// Evită două rulări simultane (dacă o rulare durează mai mult de 15 minute)
$lock = fopen(sys_get_temp_dir() . '/facturi_mail_import_' . md5(APP_ROOT) . '.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo "O altă rulare este în curs.\n";
    exit(0);
}

$r = run_mail_import();
if (!$r['ok']) {
    fwrite(STDERR, 'Eroare: ' . $r['error'] . "\n");
    exit(1);
}
echo "Procesate: {$r['processed']}" . ($r['statuses'] ? ' (' . implode(', ', $r['statuses']) . ')' : '') . "\n";
