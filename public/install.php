<?php
/**
 * Instalare: creează tabelele și primul utilizator.
 * Acces: install.php?key=<install_key din config.php>. Golește install_key după instalare.
 */
require __DIR__ . '/../src/bootstrap.php';
start_session();

$key = (string) config('install_key', '');
$given = query('key', input('key'));
if ($key === '' || !hash_equals($key, $given)) {
    http_response_code(404);
    exit('Not found');
}

$messages = [];
$errors = [];

try {
    $applied = run_migrations();
    $messages[] = $applied ? 'Migrări aplicate: ' . implode(', ', $applied) : 'Baza de date este la zi.';
} catch (Throwable $ex) {
    $errors[] = 'Eroare la baza de date: ' . $ex->getMessage();
}

$canCreateUser = !$errors && !users_exist();

if ($canCreateUser && is_post()) {
    csrf_check();
    $username = input('username');
    $password = (string) ($_POST['password'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_.-]{3,64}$/', $username)) {
        $errors[] = 'Utilizatorul trebuie să aibă 3–64 caractere (litere, cifre, _ . -).';
    } elseif (strlen($password) < 10) {
        $errors[] = 'Parola trebuie să aibă minim 10 caractere.';
    } else {
        create_user($username, $password);
        $messages[] = "Utilizatorul „{$username}” a fost creat.";
        $canCreateUser = false;
    }
}

render_header('Instalare');
?>
<section class="card narrow">
    <h1>Instalare</h1>
    <?php foreach ($errors as $m): ?><div class="flash flash-error"><?= e($m) ?></div><?php endforeach; ?>
    <?php foreach ($messages as $m): ?><div class="flash flash-success"><?= e($m) ?></div><?php endforeach; ?>

    <?php if ($canCreateUser): ?>
        <h2>Creează contul</h2>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="key" value="<?= e($given) ?>">
            <label>Utilizator <input name="username" required></label>
            <label>Parolă (minim 10 caractere) <input type="password" name="password" required minlength="10"></label>
            <button type="submit">Creează</button>
        </form>
    <?php elseif (!$errors): ?>
        <p>Gata! Acum <strong>golește <code>install_key</code> din config.php</strong> și <a href="login.php">autentifică-te</a>.</p>
    <?php endif; ?>
</section>
<?php render_footer();
