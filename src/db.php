<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            config('db.host', 'localhost'),
            config('db.name'),
            config('db.charset', 'utf8mb4')
        );
        $pdo = new PDO($dsn, (string) config('db.user'), (string) config('db.password'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $offset = (new DateTimeImmutable())->format('P');
        $pdo->exec("SET time_zone = '{$offset}'");

        // După o actualizare a codului, aplică automat migrările noi (fără install.php).
        // Doar dacă tabelele de bază există deja, adică aplicația a fost instalată.
        if (!defined('NO_AUTO_MIGRATE') && $pdo->query("SHOW TABLES LIKE 'schema_migrations'")->fetchColumn()) {
            run_migrations();
        }
    }
    return $pdo;
}

/**
 * Rulează fișierele din /migrations care nu au fost aplicate încă.
 * Returnează lista fișierelor aplicate acum.
 */
function run_migrations(): array
{
    $pdo = db();
    $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
        name VARCHAR(255) PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $done = $pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    $files = glob(APP_ROOT . '/migrations/*.sql') ?: [];
    sort($files);

    $applied = [];
    foreach ($files as $file) {
        $name = basename($file);
        if (in_array($name, $done, true)) {
            continue;
        }
        $sql = (string) file_get_contents($file);
        // Elimină comentariile pe linie și împarte după „;” de la final de linie
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach (preg_split('/;\s*$/m', $sql) ?: [] as $statement) {
            if (trim($statement) !== '') {
                $pdo->exec($statement);
            }
        }
        $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
        $applied[] = $name;
    }
    return $applied;
}
