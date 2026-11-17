<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();

$discovered = null;

if (is_post()) {
    csrf_check();
    switch (input('action')) {
        case 'discover':
            $discovered = telegram_discover_chats();
            break;

        case 'save_chat':
            $chatId = input('chat_id');
            if ($chatId !== '' && !preg_match('/^-?\d{1,20}$/', $chatId)) {
                flash('error', 'chat_id trebuie să fie numeric.');
            } else {
                set_setting('telegram_chat_id', null_if_empty($chatId));
                flash('success', 'chat_id salvat.');
            }
            redirect('settings.php');

        case 'test':
            $res = telegram_send('✅ Test reușit! Botul de facturi îți poate trimite mesaje.', 'test');
            flash(!empty($res['ok']) ? 'success' : 'error', !empty($res['ok']) ? 'Mesaj de test trimis.' : 'Eroare Telegram: ' . ($res['description'] ?? '?'));
            redirect('settings.php');

        case 'preview':
            $text = build_digest(today());
            if ($text === null) {
                flash('info', 'Azi nu e nimic de amintit — cron-ul nu ar trimite niciun mesaj.');
            } else {
                $res = telegram_send($text, 'preview');
                flash(!empty($res['ok']) ? 'success' : 'error', !empty($res['ok']) ? 'Reminderul de azi a fost trimis pe Telegram.' : 'Eroare Telegram: ' . ($res['description'] ?? '?'));
            }
            redirect('settings.php');

        case 'password':
            $current = (string) ($_POST['current'] ?? '');
            $new = (string) ($_POST['new'] ?? '');
            $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
            $st->execute([current_user()['id']]);
            if (!password_verify($current, (string) $st->fetchColumn())) {
                flash('error', 'Parola curentă este greșită.');
            } elseif (strlen($new) < 10) {
                flash('error', 'Parola nouă trebuie să aibă minim 10 caractere.');
            } else {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), current_user()['id']]);
                flash('success', 'Parola a fost schimbată.');
            }
            redirect('settings.php');
    }
}

$tokenSet = (string) config('telegram.bot_token', '') !== '';
$chatFromConfig = (string) config('telegram.chat_id', '') !== '';
$chatId = telegram_chat_id();
$lastDigest = get_setting('last_digest_date');
$log = db()->query('SELECT kind, success, sent_at, response, LEFT(message, 120) AS preview FROM notifications_log ORDER BY id DESC LIMIT 10')->fetchAll();

render_header('Setări', 'settings');
?>
<h1>Setări</h1>

<section class="card">
    <h2>Telegram</h2>
    <ul class="checklist">
        <li><?= $tokenSet ? '✅' : '❌' ?> Token bot în config.php <?= $tokenSet ? '' : '— creează un bot cu @BotFather și pune tokenul în <code>telegram.bot_token</code>' ?></li>
        <li><?= $chatId ? '✅' : '❌' ?> chat_id: <code><?= e($chatId ?: 'nesetat') ?></code><?= $chatFromConfig ? ' (din config.php)' : '' ?></li>
        <li>Ultimul reminder automat: <?= e($lastDigest ? format_date($lastDigest) : 'niciodată') ?></li>
    </ul>

    <?php if ($tokenSet && !$chatFromConfig): ?>
        <h3>Detectează chat_id</h3>
        <p>Deschide botul în Telegram, apasă <b>Start</b> (sau scrie-i orice), apoi apasă butonul de mai jos.</p>
        <form method="post" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="discover">
            <button type="submit" class="secondary">Caută conversații</button>
        </form>

        <?php if ($discovered !== null): ?>
            <?php if (isset($discovered['error'])): ?>
                <div class="flash flash-error">Eroare: <?= e($discovered['error']) ?></div>
            <?php elseif (!$discovered['chats']): ?>
                <div class="flash flash-info">Nicio conversație găsită. Scrie-i botului un mesaj și încearcă din nou.</div>
            <?php else: ?>
                <?php foreach ($discovered['chats'] as $cid => $name): ?>
                    <form method="post" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_chat">
                        <input type="hidden" name="chat_id" value="<?= e($cid) ?>">
                        <button type="submit">Folosește <?= e($name) ?> (<?= e($cid) ?>)</button>
                    </form>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endif; ?>

        <form method="post" class="row-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_chat">
            <label>sau introdu manual <input name="chat_id" value="<?= e(get_setting('telegram_chat_id', '')) ?>" placeholder="123456789"></label>
            <button type="submit" class="secondary">Salvează</button>
        </form>
    <?php endif; ?>

    <?php if ($tokenSet && $chatId): ?>
        <h3>Teste</h3>
        <form method="post" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="test">
            <button type="submit" class="secondary">Trimite mesaj de test</button>
        </form>
        <form method="post" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="preview">
            <button type="submit" class="secondary">Trimite reminderul de azi acum</button>
        </form>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Cron (cPanel → Cron Jobs)</h2>
    <p>Rulează zilnic, de exemplu la 08:00:</p>
    <pre>0 8 * * * /usr/local/bin/php <?= e(APP_ROOT) ?>/cron/daily.php &gt;/dev/null 2&gt;&amp;1</pre>
    <p>Importul din email (la 15 minute):</p>
    <pre>*/15 * * * * /usr/local/bin/php <?= e(APP_ROOT) ?>/cron/mail_import.php &gt;/dev/null 2&gt;&amp;1</pre>
    <small>Calea către PHP poate diferi; în cPanel o găsești la „Select PHP Version” sau întreabă hostingul.</small>
    <p>Import email: <?= mail_configured() ? '✅ configurat (' . e(config('mail.user')) . ')' : '❌ neconfigurat — secțiunea <code>mail</code> din config.php' ?> · <a href="emails.php">Emailuri</a></p>
</section>

<?php if ($log): ?>
<section class="card">
    <h2>Ultimele notificări</h2>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Când</th><th>Tip</th><th>Stare</th><th>Mesaj</th></tr></thead>
        <tbody>
        <?php foreach ($log as $l): ?>
            <tr>
                <td><?= e($l['sent_at']) ?></td>
                <td><?= e($l['kind']) ?></td>
                <td>
                    <?php if ($l['success']): ?>
                        <span class="badge ok">trimis</span>
                    <?php else: $reason = json_decode((string) $l['response'], true)['description'] ?? ''; ?>
                        <span class="badge warn">netrimis</span><br><small><?= e(telegram_error_hint($reason)) ?></small>
                    <?php endif; ?>
                </td>
                <td><small><?= e(strip_tags($l['preview'])) ?>…</small></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</section>
<?php endif; ?>

<section class="card narrow">
    <h2>Schimbă parola</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <label>Parola curentă <input type="password" name="current" required autocomplete="current-password"></label>
        <label>Parola nouă (minim 10 caractere) <input type="password" name="new" required minlength="10" autocomplete="new-password"></label>
        <button type="submit">Schimbă</button>
    </form>
</section>
<?php render_footer();
