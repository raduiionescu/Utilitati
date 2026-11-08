<?php
/** Aplică migrările SQL noi: php bin/migrate.php */
if (PHP_SAPI !== 'cli') {
    exit('Doar din linia de comandă.');
}
require __DIR__ . '/../src/bootstrap.php';

$applied = run_migrations();
echo $applied ? 'Aplicate: ' . implode(', ', $applied) . "\n" : "Baza de date este la zi.\n";
