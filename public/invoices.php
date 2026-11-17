<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();

$providers = all_providers();
$providerId = (int) query('provider_id');
$year = query('year', today()->format('Y'));
$paid = query('paid'); // '', '0', '1'

$where = [];
$params = [];
if ($providerId) {
    $where[] = 'i.provider_id = ?';
    $params[] = $providerId;
}
if (preg_match('/^\d{4}$/', $year)) {
    $where[] = 'i.period LIKE ?';
    $params[] = $year . '-%';
}
if ($paid === '0' || $paid === '1') {
    $where[] = 'i.paid = ?';
    $params[] = (int) $paid;
}
$sql = 'SELECT i.*, ' . PROVIDER_NAME_SQL . ' AS provider_name FROM invoices i JOIN providers p ON p.id = i.provider_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY i.period DESC, p.name';
$st = db()->prepare($sql);
$st->execute($params);
$invoices = $st->fetchAll();
$total = array_sum(array_map(fn($i) => (float) $i['amount'], $invoices));

$years = db()->query('SELECT DISTINCT LEFT(period, 4) FROM invoices ORDER BY 1 DESC')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array(today()->format('Y'), $years, true)) {
    array_unshift($years, today()->format('Y'));
}

render_header('Facturi', 'invoices');
?>
<div class="page-head">
    <h1>Facturi</h1>
    <a class="button" href="invoice_edit.php">+ Factură nouă</a>
</div>

<form class="filters card" method="get">
    <select name="provider_id">
        <option value="">Toți furnizorii</option>
        <?php foreach ($providers as $p): ?>
            <option value="<?= (int) $p['id'] ?>" <?= $providerId === (int) $p['id'] ? 'selected' : '' ?>><?= e(provider_label($p)) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="year">
        <option value="all" <?= $year === 'all' ? 'selected' : '' ?>>Toți anii</option>
        <?php foreach ($years as $y): ?>
            <option <?= $y === $year ? 'selected' : '' ?>><?= e($y) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="paid">
        <option value="">Toate</option>
        <option value="0" <?= $paid === '0' ? 'selected' : '' ?>>Neplătite</option>
        <option value="1" <?= $paid === '1' ? 'selected' : '' ?>>Plătite</option>
    </select>
    <button type="submit" class="secondary">Filtrează</button>
</form>

<section class="card">
    <p><strong><?= count($invoices) ?></strong> facturi · total <strong><?= e(format_amount($total)) ?></strong></p>
    <?php if ($invoices): ?>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Luna</th><th>Furnizor</th><th>Nr.</th><th>Sumă</th><th>Scadență</th><th>Plată</th><th>PDF</th></tr></thead>
        <tbody>
        <?php foreach ($invoices as $inv): ?>
            <tr>
                <td><?= e(period_short($inv['period'])) ?></td>
                <td><a href="invoice_edit.php?id=<?= (int) $inv['id'] ?>"><?= e($inv['provider_name']) ?></a></td>
                <td><?= e($inv['invoice_number'] ?: '—') ?></td>
                <td><?= e(format_amount($inv['amount'])) ?></td>
                <td><?= e(format_date($inv['due_date'])) ?></td>
                <td><?= $inv['paid'] ? '<span class="badge ok">' . e(format_date($inv['paid_at'])) . '</span>' : '<span class="badge warn">neplătită</span>' ?></td>
                <td><?= $inv['pdf_path'] ? '<a href="pdf.php?id=' . (int) $inv['id'] . '" target="_blank">📄</a>' : '—' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</section>
<?php render_footer();
