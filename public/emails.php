<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();

if (is_post()) {
    csrf_check();
    $importId = (int) input('import_id');
    $report = function (array $r): void {
        $label = IMPORT_STATUSES[$r['status']][0] ?? $r['status'];
        flash(in_array($r['status'], ['imported', 'duplicate', 'ignored'], true) ? 'success' : 'error', $label . ': ' . ($r['message'] ?? ''));
    };

    try {
    switch (input('action')) {
        case 'retry':
            $report(reprocess_import($importId));
            break;

        case 'assign':
            $providerId = (int) input('provider_id');
            $import = find_import($importId);
            if ($import && find_provider($providerId)) {
                if (isset($_POST['remember']) && $import['from_addr'] && !rule_for_provider($providerId)) {
                    save_rule($providerId, ['from_contains' => $import['from_addr']]);
                }
                $report(reprocess_import($importId, $providerId));
            }
            break;

        case 'ignore':
            db()->prepare("UPDATE email_imports SET status = 'ignored', details = CONCAT(COALESCE(details, ''), ' (ignorat manual)') WHERE id = ?")->execute([$importId]);
            flash('success', 'Emailul a fost marcat ca ignorat.');
            break;

        case 'upload':
            $f = $_FILES['eml'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                flash('error', 'Alege un fișier .eml.');
            } elseif ($f['size'] > MAIL_MAX_BYTES) {
                flash('error', 'Fișierul e prea mare.');
            } else {
                $report(process_email((string) file_get_contents($f['tmp_name']), 'upload'));
            }
            break;

        case 'run':
            if (!mail_configured()) {
                flash('error', 'Importul din email nu e configurat în config.php (mail.enabled).');
            } else {
                $r = run_mail_import();
                flash($r['ok'] ? 'success' : 'error', $r['ok']
                    ? 'Verificare terminată: ' . $r['processed'] . ' email(uri) noi' . ($r['statuses'] ? ' (' . implode(', ', $r['statuses']) . ')' : '') . '.'
                    : 'Eroare: ' . $r['error']);
            }
            break;
    }
    } catch (Throwable $ex) {
        error_log('[facturi] ' . $ex);
        flash('error', 'Eroare: ' . $ex->getMessage());
    }
    redirect('emails.php');
}

$status = query('status');
$sql = 'SELECT e.*, ' . PROVIDER_NAME_SQL . ' AS provider_name FROM email_imports e LEFT JOIN providers p ON p.id = e.provider_id';
$params = [];
if (isset(IMPORT_STATUSES[$status])) {
    $sql .= ' WHERE e.status = ?';
    $params[] = $status;
}
$st = db()->prepare($sql . ' ORDER BY e.id DESC LIMIT 200');
$st->execute($params);
$imports = $st->fetchAll();
$providers = all_providers(true);

render_header('Emailuri', 'emails');
?>
<div class="page-head">
    <h1>Emailuri importate</h1>
    <?php if (mail_configured()): ?>
        <form method="post" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="run">
            <button type="submit">Verifică acum căsuța</button>
        </form>
    <?php endif; ?>
</div>

<section class="card">
    <?php if (!mail_configured()): ?>
        <p>⚙️ Importul automat nu e configurat încă: completează secțiunea <code>mail</code> din config.php (vezi README). Între timp poți încărca manual un email salvat ca <code>.eml</code>.</p>
    <?php else: ?>
        <p>Ultima verificare: <strong><?= e(get_setting('mail_last_run') ?? 'niciodată') ?></strong>
            <?php if ($err = get_setting('mail_last_error')): ?>
                <br><span class="badge warn">Eroare</span> <?= e($err) ?>
            <?php endif; ?>
        </p>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="row-inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload">
        <label>Încarcă un email (.eml) — în Gmail: ⋮ → „Descarcă mesajul”
            <input type="file" name="eml" accept=".eml,message/rfc822" required>
        </label>
        <button type="submit" class="secondary">Importă</button>
    </form>
</section>

<div class="filters">
    <a class="button small <?= $status === '' ? '' : 'secondary' ?>" href="emails.php">Toate</a>
    <?php foreach (IMPORT_STATUSES as $key => [$label]): ?>
        <a class="button small <?= $status === $key ? '' : 'secondary' ?>" href="?status=<?= e($key) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<section class="card">
    <?php if (!$imports): ?>
        <p>Niciun email procesat încă.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Primit</th><th>Expeditor / subiect</th><th>Stare</th><th>Detalii</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($imports as $im): [$label, $cls] = IMPORT_STATUSES[$im['status']] ?? [$im['status'], 'muted']; ?>
            <tr>
                <td><small><?= e($im['received_at']) ?></small></td>
                <td><?= e($im['from_addr']) ?><br><small><?= e($im['subject']) ?></small></td>
                <td>
                    <span class="badge <?= e($cls) ?>"><?= e($label) ?></span>
                    <?php if ($im['provider_name']): ?><br><small><?= e($im['provider_name']) ?></small><?php endif; ?>
                </td>
                <td>
                    <small><?= e($im['details']) ?></small>
                    <?php if ($im['invoice_id']): ?><br><a href="invoice_edit.php?id=<?= (int) $im['invoice_id'] ?>">Vezi factura</a><?php endif; ?>
                </td>
                <td class="actions">
                    <?php if (in_array($im['status'], ['error', 'unmatched', 'ignored'], true) && $im['raw_path']): ?>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="retry">
                            <input type="hidden" name="import_id" value="<?= (int) $im['id'] ?>">
                            <button class="small secondary">Reîncearcă</button>
                        </form>
                    <?php endif; ?>
                    <?php if (in_array($im['status'], ['error', 'unmatched'], true) && $im['raw_path'] && $providers): ?>
                        <form method="post" class="assign">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="assign">
                            <input type="hidden" name="import_id" value="<?= (int) $im['id'] ?>">
                            <select name="provider_id">
                                <?php foreach ($providers as $p): ?>
                                    <option value="<?= (int) $p['id'] ?>"><?= e(provider_label($p)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label class="checkbox"><input type="checkbox" name="remember" checked> <small>reține expeditorul</small></label>
                            <button class="small">Importă la acest furnizor</button>
                        </form>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="ignore">
                            <input type="hidden" name="import_id" value="<?= (int) $im['id'] ?>">
                            <button class="small secondary">Ignoră</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</section>
<?php render_footer();
