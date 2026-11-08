<?php
/** Acțiuni rapide (POST) din dashboard: sari luna / anulează / marchează plătită. */
require __DIR__ . '/../src/bootstrap.php';
require_login();

if (!is_post()) {
    redirect('index.php');
}
csrf_check();

$back = 'index.php';
$providerId = (int) input('provider_id');
$period = input('period');

switch (input('action')) {
    case 'skip':
        if (find_provider($providerId) && valid_period($period)) {
            db()->prepare('INSERT IGNORE INTO period_skips (provider_id, period) VALUES (?, ?)')->execute([$providerId, $period]);
            flash('success', 'Marcat „fără factură” pentru ' . period_label($period) . '.');
        }
        $back = 'index.php?period=' . urlencode($period);
        break;

    case 'unskip':
        if (valid_period($period)) {
            db()->prepare('DELETE FROM period_skips WHERE provider_id = ? AND period = ?')->execute([$providerId, $period]);
            flash('success', 'Reminderul a fost reactivat.');
        }
        $back = 'index.php?period=' . urlencode($period);
        break;

    case 'mark_paid':
        $st = db()->prepare('UPDATE invoices SET paid = 1, paid_at = COALESCE(paid_at, CURDATE()) WHERE id = ?');
        $st->execute([(int) input('invoice_id')]);
        if ($st->rowCount()) {
            flash('success', 'Factura a fost marcată ca plătită.');
        }
        break;
}

redirect($back);
