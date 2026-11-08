<?php
require __DIR__ . '/../src/bootstrap.php';
start_session();

if (current_user()) {
    redirect('index.php');
}

$error = '';
if (is_post()) {
    csrf_check();
    if (login_locked()) {
        $error = 'Prea multe încercări. Așteaptă ' . LOGIN_WINDOW_MINUTES . ' minute.';
    } elseif (attempt_login(input('username'), (string) ($_POST['password'] ?? ''))) {
        redirect('index.php');
    } else {
        $error = 'Utilizator sau parolă greșită.';
    }
}

render_header('Autentificare');
?>
<section class="card narrow">
    <h1>Autentificare</h1>
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <label>Utilizator <input name="username" required autofocus autocomplete="username"></label>
        <label>Parolă <input type="password" name="password" required autocomplete="current-password"></label>
        <button type="submit">Intră</button>
    </form>
</section>
<?php render_footer();
