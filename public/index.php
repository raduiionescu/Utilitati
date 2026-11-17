<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();

$today = today();
$period = query('period', period_of($today));
if (!valid_period($period)) {
    $period = period_of($today);
}
$prevPeriod = previous_period($period);
$nextPeriod = (new DateTimeImmutable($period . '-01'))->modify('+1 month')->format('Y-m');

$providers = all_providers(true);
$rows = [];
$total = 0.0;
$byLocation = [];
foreach ($providers as $p) {
    $status = provider_period_status($p, $period, $today);
    foreach ($status['invoices'] as $inv) {
        $total += (float) $inv['amount'];
        $loc = location_name($p['location']);
        $byLocation[$loc] = ($byLocation[$loc] ?? 0) + (float) $inv['amount'];
    }
    $rows[] = ['provider' => $p, 'status' => $status];
}
$counts = array_count_values(array_map(fn($r) => $r['status']['state'], $rows));
$unpaid = unpaid_invoices();
$unpaidTotal = array_sum(array_map(fn($i) => (float) $i['amount'], $unpaid));

$pendingEmails = count(pending_imports());

render_header('Acasă', 'index');
?>
<?php if ($pendingEmails): ?>
    <div class="flash flash-error">📨 <?= $pendingEmails ?> email(uri) nu au putut fi importate automat. <a href="emails.php">Rezolvă</a></div>
<?php endif; ?>
<div class="period-nav">
    <a href="?period=<?= e($prevPeriod) ?>">‹</a>
    <h1><?= e(ucfirst(period_label($period))) ?></h1>
    <a href="?period=<?= e($nextPeriod) ?>">›</a>
</div>

<div class="stats">
    <div class="stat"><span><?= (int) ($counts['entered'] ?? 0) ?>/<?= count($rows) ?></span>introduse</div>
    <div class="stat warn"><span><?= (int) ($counts['missing'] ?? 0) ?></span>lipsă</div>
    <a class="stat link-card" href="reports.php?year=<?= e(substr($period, 0, 4)) ?>" title="Vezi rapoartele pe luni și locuri">
        <span><?= e(format_amount($total)) ?></span>total lună
        <?php if (count($byLocation) > 1 || ($byLocation && array_key_first($byLocation) !== location_name(null))): ?>
            <ul class="breakdown">
                <?php foreach ($byLocation as $loc => $sum): ?>
                    <li><span><?= e($loc) ?></span><b><?= e(format_amount($sum)) ?></b></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </a>
    <div class="stat <?= $unpaid ? 'warn' : '' ?>"><span><?= e(format_amount($unpaidTotal)) ?></span>neplătit (<?= count($unpaid) ?>)</div>
</div>

<section class="card">
    <h2>Furnizori</h2>
    <?php if (!$rows): ?>
        <p>Nu ai niciun furnizor. <a href="provider_edit.php">Adaugă primul furnizor</a>.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Furnizor</th><th>Emitere</th><th>Stare</th><th>Sumă</th><th>Scadență</th><th></th></tr></thead>
        <tbody>
        <?php
        $showLocations = count(array_unique(array_map(fn($r) => (string) $r['provider']['location'], $rows))) > 1;
        $lastLocation = false;
        foreach ($rows as ['provider' => $p, 'status' => $s]):
            if ($showLocations && $p['location'] !== $lastLocation): $lastLocation = $p['location']; ?>
            <tr class="group"><td colspan="6">📍 <?= e($p['location'] ?: 'Fără loc de consum') ?></td></tr>
            <?php endif; ?>
            <tr>
                <td><strong><?= e($p['name']) ?></strong><br><small><?= e($p['category']) ?></small></td>
                <td><?= e($s['issue_date']->format('d.m')) ?></td>
                <td><?= status_badge($s['state'], $s['days_late']) ?></td>
                <?php if ($s['invoices']): ?>
                    <td>
                        <?php foreach ($s['invoices'] as $inv): ?>
                            <a href="invoice_edit.php?id=<?= (int) $inv['id'] ?>"><?= e(format_amount($inv['amount'])) ?></a>
                            <?= $inv['paid'] ? '<span class="badge ok">plătită</span>' : '' ?>
                            <?= $inv['needs_review'] ? '<span class="badge info" title="Importată automat — verifică datele">de verificat</span>' : '' ?>
                            <?= !$inv['paid'] && $inv['total_due'] !== null && (float) $inv['total_due'] - (float) $inv['amount'] > 0.009 ? '<span class="badge warn" title="Total de plată ' . e(format_amount($inv['total_due'])) . '">sold anterior</span>' : '' ?>
                            <?= $inv['pdf_path'] ? '<a href="pdf.php?id=' . (int) $inv['id'] . '" target="_blank" title="PDF">📄</a>' : '' ?><br>
                        <?php endforeach; ?>
                    </td>
                    <td><?php foreach ($s['invoices'] as $inv): ?><?= e(format_date($inv['due_date'])) ?><br><?php endforeach; ?></td>
                <?php else: ?>
                    <td>—</td><td>—</td>
                <?php endif; ?>
                <td class="actions">
                    <?php if ($s['state'] === 'skipped'): ?>
                        <form method="post" action="actions.php" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="unskip">
                            <input type="hidden" name="provider_id" value="<?= (int) $p['id'] ?>">
                            <input type="hidden" name="period" value="<?= e($period) ?>">
                            <button class="small secondary">Anulează</button>
                        </form>
                    <?php else: ?>
                        <a class="button small" href="invoice_edit.php?provider_id=<?= (int) $p['id'] ?>&period=<?= e($period) ?>">+ Factură</a>
                        <?php if (!$s['invoices']): ?>
                            <form method="post" action="actions.php" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="skip">
                                <input type="hidden" name="provider_id" value="<?= (int) $p['id'] ?>">
                                <input type="hidden" name="period" value="<?= e($period) ?>">
                                <button class="small secondary" title="Nu am factură luna asta — oprește reminderul">Fără factură</button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</section>

<?php if ($unpaid): ?>
<section class="card">
    <h2>De plătit</h2>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Furnizor</th><th>Luna</th><th>Sumă</th><th>Scadență</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($unpaid as $inv):
            $overdue = $inv['due_date'] && $inv['due_date'] < $today->format('Y-m-d'); ?>
            <tr class="<?= $overdue ? 'overdue' : '' ?>">
                <td><a href="invoice_edit.php?id=<?= (int) $inv['id'] ?>"><?= e($inv['provider_name']) ?></a></td>
                <td><?= e(period_short($inv['period'])) ?></td>
                <td><?= e(format_amount($inv['amount'])) ?></td>
                <td><?= e(format_date($inv['due_date'])) ?><br><small><?= e(due_label($inv['due_date'], $today)) ?></small></td>
                <td>
                    <form method="post" action="actions.php" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="mark_paid">
                        <input type="hidden" name="invoice_id" value="<?= (int) $inv['id'] ?>">
                        <button class="small">✓ Plătită</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</section>
<?php endif; ?>
<?php render_footer();
