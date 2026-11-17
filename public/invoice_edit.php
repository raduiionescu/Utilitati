<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();

$id = (int) query('id', input('id'));
$invoice = $id ? find_invoice($id) : null;
if ($id && !$invoice) {
    http_response_code(404);
    exit('Factură inexistentă');
}

$providers = all_providers();
if (!$providers) {
    flash('error', 'Adaugă mai întâi un furnizor.');
    redirect('provider_edit.php');
}

if ($invoice) {
    $data = $invoice;
    $data['amount'] = $invoice['amount'] === null ? '' : str_replace('.', ',', (string) $invoice['amount']);
    $data['total_due'] = $invoice['total_due'] === null ? '' : str_replace('.', ',', (string) $invoice['total_due']);
} else {
    $providerId = (int) query('provider_id', (string) $providers[0]['id']);
    $period = query('period', period_of(today()));
    $p = find_provider($providerId) ?? $providers[0];
    $period = valid_period($period) ? $period : period_of(today());
    $issue = issue_date_for($period, (int) $p['issue_day'])->format('Y-m-d');
    $data = [
        'provider_id' => $p['id'], 'period' => $period, 'invoice_number' => '', 'amount' => '', 'total_due' => '',
        'issue_date' => $issue, 'due_date' => default_due_date($p, $issue) ?? '',
        'meter_reading' => '', 'paid' => 0, 'paid_at' => '', 'notes' => '', 'pdf_path' => null,
    ];
}
$errors = [];

if (is_post()) {
    csrf_check();
    $action = input('action', 'save');

    if ($action === 'delete' && $invoice) {
        delete_pdf($invoice['pdf_path']);
        db()->prepare('DELETE FROM invoices WHERE id = ?')->execute([$id]);
        flash('success', 'Factura a fost ștearsă.');
        redirect('index.php?period=' . urlencode($invoice['period']));
    }

    if ($action === 'remove_pdf' && $invoice) {
        delete_pdf($invoice['pdf_path']);
        db()->prepare('UPDATE invoices SET pdf_path = NULL, pdf_sha256 = NULL WHERE id = ?')->execute([$id]);
        flash('success', 'PDF-ul a fost șters.');
        redirect('invoice_edit.php?id=' . $id);
    }

    $data = array_merge($data, [
        'provider_id'    => (int) input('provider_id'),
        'period'         => input('period'),
        'invoice_number' => input('invoice_number'),
        'amount'         => input('amount'),
        'total_due'      => input('total_due'),
        'issue_date'     => input('issue_date'),
        'due_date'       => input('due_date'),
        'meter_reading'  => input('meter_reading'),
        'paid'           => isset($_POST['paid']) ? 1 : 0,
        'paid_at'        => input('paid_at'),
        'notes'          => input('notes'),
    ]);

    $provider = find_provider($data['provider_id']);
    if (!$provider) {
        $errors[] = 'Alege un furnizor.';
    }
    if (!valid_period($data['period'])) {
        $errors[] = 'Luna trebuie să fie în formatul AAAA-LL.';
    }
    $amount = parse_amount($data['amount']);
    if ($data['amount'] !== '' && $amount === null) {
        $errors[] = 'Suma nu este validă (ex. 187,45).';
    }
    $totalDue = parse_amount($data['total_due']);
    if ($data['total_due'] !== '' && $totalDue === null) {
        $errors[] = 'Totalul de plată nu este valid.';
    }
    foreach (['issue_date' => 'Data emiterii', 'due_date' => 'Scadența', 'paid_at' => 'Data plății'] as $field => $label) {
        if ($data[$field] !== '' && !valid_date($data[$field])) {
            $errors[] = "{$label} nu este o dată validă.";
        }
    }
    if (!$errors && $data['due_date'] === '' && $data['issue_date'] !== '') {
        $data['due_date'] = default_due_date($provider, $data['issue_date']) ?? '';
    }
    if ($data['paid'] && $data['paid_at'] === '') {
        $data['paid_at'] = today()->format('Y-m-d');
    }
    if (!$data['paid']) {
        $data['paid_at'] = '';
    }

    $newPdf = null;
    $hasUpload = isset($_FILES['pdf']) && ($_FILES['pdf']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if (!$errors && $hasUpload) {
        try {
            $newPdf = store_uploaded_pdf($_FILES['pdf'], $provider['name'], $data['period']);
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
    }

    if (!$errors) {
        $fields = [
            'provider_id'    => $data['provider_id'],
            'period'         => $data['period'],
            'invoice_number' => null_if_empty($data['invoice_number']),
            'amount'         => $amount,
            'total_due'      => $totalDue,
            'needs_review'   => 0, // salvarea din formular = verificată
            'issue_date'     => null_if_empty($data['issue_date']),
            'due_date'       => null_if_empty($data['due_date']),
            'meter_reading'  => null_if_empty($data['meter_reading']),
            'paid'           => $data['paid'],
            'paid_at'        => null_if_empty($data['paid_at']),
            'notes'          => null_if_empty($data['notes']),
        ];
        if ($newPdf) {
            $fields['pdf_path'] = $newPdf['path'];
            $fields['pdf_sha256'] = $newPdf['sha256'];
        }

        if ($invoice) {
            $set = implode(', ', array_map(fn($k) => "{$k} = ?", array_keys($fields)));
            db()->prepare("UPDATE invoices SET {$set} WHERE id = ?")->execute([...array_values($fields), $id]);
            if ($newPdf) {
                delete_pdf($invoice['pdf_path']);
            }
        } else {
            $cols = implode(', ', array_keys($fields));
            $marks = implode(', ', array_fill(0, count($fields), '?'));
            db()->prepare("INSERT INTO invoices ({$cols}) VALUES ({$marks})")->execute(array_values($fields));
            $id = (int) db()->lastInsertId();
        }
        // O factură introdusă anulează un eventual „fără factură” pe aceeași lună
        db()->prepare('DELETE FROM period_skips WHERE provider_id = ? AND period = ?')->execute([$data['provider_id'], $data['period']]);

        flash('success', 'Factura a fost salvată.');
        redirect('index.php?period=' . urlencode($data['period']));
    }
    // La eroare, PDF-ul nou (dacă s-a salvat deja) nu se păstrează
    if ($newPdf) {
        delete_pdf($newPdf['path']);
    }
}

render_header($invoice ? 'Editează factura' : 'Factură nouă', 'invoices');
$maxMb = (int) config('max_upload_mb', 10);
?>
<section class="card narrow">
    <h1><?= $invoice ? 'Factura ' . e($invoice['provider_name']) . ' – ' . e(period_label($invoice['period'])) : 'Factură nouă' ?></h1>
    <?php foreach ($errors as $m): ?><div class="flash flash-error"><?= e($m) ?></div><?php endforeach; ?>
    <?php if ($invoice && $invoice['needs_review']): ?>
        <div class="flash flash-info">🔎 Factură importată automat care trebuie verificată. Corectează ce e nevoie și apasă Salvează.</div>
    <?php endif; ?>
    <?php if ($invoice && $invoice['source'] !== 'manual'): ?>
        <p><small>Sursa: <?= e($invoice['source']) ?><?= $invoice['source'] === 'email' ? ' · <a href="emails.php">vezi emailurile</a>' : '' ?></small></p>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= $maxMb * 1024 * 1024 ?>">
        <div class="row">
            <label>Furnizor
                <select name="provider_id">
                    <?php foreach ($providers as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) $data['provider_id'] ? 'selected' : '' ?>><?= e(provider_label($p)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Luna <input type="month" name="period" value="<?= e($data['period']) ?>" required></label>
        </div>
        <div class="row">
            <label>Sumă (lei) <input name="amount" inputmode="decimal" value="<?= e($data['amount']) ?>" placeholder="187,45"></label>
            <label>Total de plată (lei) <input name="total_due" inputmode="decimal" value="<?= e($data['total_due']) ?>" placeholder="opțional"><small>Dacă include restanțe.</small></label>
        </div>
        <div class="row">
            <label>Nr. factură <input name="invoice_number" value="<?= e($data['invoice_number']) ?>" maxlength="100"></label>
        </div>
        <div class="row">
            <label>Data emiterii <input type="date" name="issue_date" value="<?= e($data['issue_date']) ?>"></label>
            <label>Scadența <input type="date" name="due_date" value="<?= e($data['due_date']) ?>"><small>Goală = calculată din setarea furnizorului.</small></label>
        </div>
        <label>Index contor <input name="meter_reading" value="<?= e($data['meter_reading']) ?>" maxlength="100"></label>

        <fieldset>
            <legend>PDF factură</legend>
            <?php if (!empty($data['pdf_path'])): ?>
                <p>📄 <a href="pdf.php?id=<?= (int) $id ?>" target="_blank">Deschide PDF-ul</a> — încarcă altul ca să-l înlocuiești.</p>
            <?php endif; ?>
            <input type="file" name="pdf" accept="application/pdf,.pdf">
            <small>Maxim <?= $maxMb ?> MB.</small>
        </fieldset>

        <div class="row">
            <label class="checkbox"><input type="checkbox" name="paid" <?= $data['paid'] ? 'checked' : '' ?>> Plătită</label>
            <label>Data plății <input type="date" name="paid_at" value="<?= e($data['paid_at']) ?>"></label>
        </div>
        <label>Note <textarea name="notes" rows="2"><?= e($data['notes']) ?></textarea></label>

        <button type="submit">Salvează</button>
        <a href="index.php?period=<?= e($data['period']) ?>" class="button secondary">Renunță</a>
    </form>

    <?php if ($invoice): ?>
        <div class="danger-zone">
            <?php if ($invoice['pdf_path']): ?>
                <form method="post" class="inline" onsubmit="return confirm('Ștergi PDF-ul?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $id ?>">
                    <input type="hidden" name="action" value="remove_pdf">
                    <button type="submit" class="secondary">Șterge PDF-ul</button>
                </form>
            <?php endif; ?>
            <form method="post" class="inline" onsubmit="return confirm('Ștergi definitiv factura?');">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $id ?>">
                <input type="hidden" name="action" value="delete">
                <button type="submit" class="danger">Șterge factura</button>
            </form>
        </div>
    <?php endif; ?>
</section>
<?php render_footer();
