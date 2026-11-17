<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$configFile = APP_ROOT . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit("Lipsește config.php. Copiază config.example.php în config.php și completează-l.\n");
}
$GLOBALS['app_config'] = require $configFile;

require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/telegram.php';
require __DIR__ . '/storage.php';
require __DIR__ . '/invoices.php';
require __DIR__ . '/mime.php';
require __DIR__ . '/email_import.php';
require __DIR__ . '/imap.php';
require __DIR__ . '/reminders.php';
require __DIR__ . '/layout.php';

date_default_timezone_set((string) config('timezone', 'Europe/Bucharest'));

// Pe web: în loc de pagină albă, un mesaj clar (detaliile merg doar în error_log)
if (PHP_SAPI !== 'cli') {
    set_exception_handler(function (Throwable $ex): void {
        error_log('[facturi] ' . $ex);
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
        }
        $isDb = $ex instanceof PDOException && in_array((int) $ex->getCode(), [1044, 1045, 1049, 2002, 2005], true);
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<div style="font-family:system-ui;max-width:560px;margin:40px auto;padding:0 16px">'
            . ($isDb
                ? '<h1>Nu mă pot conecta la baza de date</h1><p>Verifică secțiunea <code>db</code> din <code>config.php</code>: numele bazei, utilizatorul și parola (în cPanel au prefixul contului, ex. <code>cont_facturi</code>), și că utilizatorul e adăugat la bază cu ALL PRIVILEGES.</p>'
                : '<h1>A apărut o eroare</h1><p>Detaliile sunt în jurnalul de erori al serverului (cPanel → Errors sau fișierul error_log).</p>')
            . '</div>';
    });
}
