<?php
/** Creează sau resetează un utilizator: php bin/create_user.php <utilizator> */
if (PHP_SAPI !== 'cli') {
    exit('Doar din linia de comandă.');
}
require __DIR__ . '/../src/bootstrap.php';

$username = $argv[1] ?? '';
if (!preg_match('/^[A-Za-z0-9_.-]{3,64}$/', $username)) {
    fwrite(STDERR, "Utilizare: php bin/create_user.php <utilizator>\n");
    exit(1);
}

echo 'Parolă (minim 10 caractere): ';
system('stty -echo 2>/dev/null');
$password = trim((string) fgets(STDIN));
system('stty echo 2>/dev/null');
echo "\n";

if (strlen($password) < 10) {
    fwrite(STDERR, "Parola e prea scurtă.\n");
    exit(1);
}

$st = db()->prepare('SELECT id FROM users WHERE username = ?');
$st->execute([$username]);
if ($id = $st->fetchColumn()) {
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    echo "Parola pentru „{$username}” a fost resetată.\n";
} else {
    create_user($username, $password);
    echo "Utilizatorul „{$username}” a fost creat.\n";
}
