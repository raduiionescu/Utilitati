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
