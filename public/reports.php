<?php
/**
 * Rapoarte: totaluri pe luni × locuri de consum, pe furnizori și pe categorii, pentru un an.
 * Se însumează valoarea facturii curente (amount), nu „total de plată”, ca restanțele să nu fie numărate de două ori.
 */
require __DIR__ . '/../src/bootstrap.php';
require_login();

$years = db()->query('SELECT DISTINCT LEFT(period, 4) FROM invoices ORDER BY 1 DESC')->fetchAll(PDO::FETCH_COLUMN);
$currentYear = today()->format('Y');
if (!in_array($currentYear, $years, true)) {
    array_unshift($years, $currentYear);
}
$year = query('year', $currentYear);
if (!preg_match('/^\d{4}$/', $year)) {
    $year = $currentYear;
}
$location = query('location'); // '' = toate; '-' = fără loc de consum

$where = ['i.period LIKE ?'];
$params = [$year . '-%'];
if ($location === '-') {
    $where[] = "(p.location IS NULL OR p.location = '')";
} elseif ($location !== '') {
    $where[] = 'p.location = ?';
    $params[] = $location;
}
$whereSql = implode(' AND ', $where);

$fetch = function (string $sql) use ($params): array {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
};

// Export CSV (Excel): lista facturilor din an, cu filtrul aplicat
if (query('export') === 'csv') {
    $list = $fetch("SELECT i.*, p.name AS provider, p.location, p.category FROM invoices i JOIN providers p ON p.id = i.provider_id
        WHERE {$whereSql} ORDER BY i.period, p.location, p.name");
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="facturi_' . $year . ($location !== '' ? '_' . slugify($location) : '') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\u{FEFF}"); // BOM, ca Excel să afișeze corect diacriticele
    $num = fn($v) => $v === null ? '' : number_format((float) $v, 2, ',', '');
    fputcsv($out, ['Luna', 'Loc de consum', 'Furnizor', 'Categorie', 'Nr. factură', 'Valoare factură', 'Total de plată', 'Data emiterii', 'Scadență', 'Plătită', 'Data plății'], ';', '"', '');
    foreach ($list as $r) {
        fputcsv($out, [
            $r['period'], location_name($r['location']), $r['provider'], $r['category'], $r['invoice_number'],
            $num($r['amount']), $num($r['total_due']), $r['issue_date'], $r['due_date'], $r['paid'] ? 'da' : 'nu', $r['paid_at'],
        ], ';', '"', '');
    }
    exit;
}

// Luni × locuri de consum
$cells = [];
$locations = [];
foreach ($fetch("SELECT i.period, COALESCE(p.location, '') AS location, SUM(i.amount) AS total, COUNT(*) AS n
    FROM invoices i JOIN providers p ON p.id = i.provider_id WHERE {$whereSql} GROUP BY i.period, COALESCE(p.location, '')") as $r) {
    $loc = location_name($r['location']);
    $cells[(int) substr($r['period'], 5, 2)][$loc] = (float) $r['total'];
    $locations[$loc] = true;
}
$locations = array_keys($locations);
usort($locations, fn($a, $b) => [$a === location_name(null), $a] <=> [$b === location_name(null), $b]);

$colTotals = array_fill_keys($locations, 0.0);
$grandTotal = 0.0;
$monthsWithData = 0;
foreach ($cells as $m => $byLoc) {
    $monthsWithData++;
    foreach ($byLoc as $loc => $v) {
        $colTotals[$loc] += $v;
        $grandTotal += $v;
    }
}

// Pe furnizori
$byProvider = $fetch("SELECT " . PROVIDER_NAME_SQL . " AS provider, p.location, p.category, COUNT(*) AS n, SUM(i.amount) AS total, AVG(i.amount) AS avg_amount
    FROM invoices i JOIN providers p ON p.id = i.provider_id WHERE {$whereSql}
    GROUP BY p.id ORDER BY COALESCE(p.location, '') = '', p.location, total DESC");

// Pe categorii
$byCategory = $fetch("SELECT p.category, COUNT(*) AS n, SUM(i.amount) AS total
    FROM invoices i JOIN providers p ON p.id = i.provider_id WHERE {$whereSql} GROUP BY p.category ORDER BY total DESC");

$allLocations = all_locations();
$hasUnlocated = (bool) db()->query("SELECT 1 FROM providers WHERE location IS NULL OR location = '' LIMIT 1")->fetchColumn();
$qs = fn(array $over) => '?' . http_build_query(array_merge(['year' => $year, 'location' => $location], $over));
$pct = fn(float $v) => $grandTotal > 0 ? number_format($v / $grandTotal * 100, 0) . '%' : '—';

render_header('Rapoarte', 'reports');
?>
<div class="page-head">
    <h1>Rapoarte <?= e($year) ?></h1>
    <a class="button secondary" href="<?= e($qs(['export' => 'csv'])) ?>">⬇ Export CSV (Excel)</a>
</div>

<div class="chips">
    <?php foreach ($years as $y): ?>
        <a class="button small <?= $y === $year ? '' : 'secondary' ?>" href="<?= e($qs(['year' => $y])) ?>"><?= e($y) ?></a>
    <?php endforeach; ?>
</div>
<?php if (count($allLocations) + ($hasUnlocated ? 1 : 0) > 1): ?>
<div class="chips">
    <a class="button small <?= $location === '' ? '' : 'secondary' ?>" href="<?= e($qs(['location' => ''])) ?>">Toate locurile</a>
    <?php foreach ($allLocations as $loc): ?>
        <a class="button small <?= $location === $loc ? '' : 'secondary' ?>" href="<?= e($qs(['location' => $loc])) ?>">📍 <?= e($loc) ?></a>
    <?php endforeach; ?>
    <?php if ($hasUnlocated): ?>
        <a class="button small <?= $location === '-' ? '' : 'secondary' ?>" href="<?= e($qs(['location' => '-'])) ?>">Fără loc de consum</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="stats">
    <div class="stat"><span><?= e(format_amount($grandTotal)) ?></span>total <?= e($year) ?></div>
    <div class="stat"><span><?= e(format_amount($monthsWithData ? $grandTotal / $monthsWithData : 0)) ?></span>medie lunară (<?= $monthsWithData ?> luni cu facturi)</div>
</div>

<?php if (!$cells): ?>
    <section class="card"><p>Nu există facturi în <?= e($year) ?><?= $location !== '' ? ' pentru acest loc de consum' : '' ?>.</p></section>
<?php else: ?>

<section class="card">
    <h2>Pe luni și locuri de consum</h2>
    <div class="table-wrap">
    <table class="report">
        <thead><tr>
            <th>Luna</th>
            <?php foreach ($locations as $loc): ?><th class="num"><?= e($loc) ?></th><?php endforeach; ?>
            <?php if (count($locations) > 1): ?><th class="num">Total</th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php for ($m = 1; $m <= 12; $m++):
            $rowTotal = array_sum($cells[$m] ?? []);
            $period = sprintf('%s-%02d', $year, $m); ?>
            <tr>
                <td><a href="index.php?period=<?= e($period) ?>"><?= e(ucfirst(MONTHS_RO[$m])) ?></a></td>
                <?php foreach ($locations as $loc): $v = $cells[$m][$loc] ?? null; ?>
                    <td class="num <?= $v === null ? 'empty' : '' ?>"><?= $v === null ? '—' : e(format_amount($v)) ?></td>
                <?php endforeach; ?>
                <?php if (count($locations) > 1): ?>
                    <td class="num <?= $rowTotal ? '' : 'empty' ?>"><?= $rowTotal ? '<b>' . e(format_amount($rowTotal)) . '</b>' : '—' ?></td>
                <?php endif; ?>
            </tr>
        <?php endfor; ?>
            <tr class="total">
                <td>Total</td>
                <?php foreach ($locations as $loc): ?><td class="num"><?= e(format_amount($colTotals[$loc])) ?></td><?php endforeach; ?>
                <?php if (count($locations) > 1): ?><td class="num"><?= e(format_amount($grandTotal)) ?></td><?php endif; ?>
            </tr>
        </tbody>
    </table>
    </div>
</section>

<section class="card">
    <h2>Pe furnizori</h2>
    <div class="table-wrap">
    <table class="report">
        <thead><tr><th>Furnizor</th><th>Categorie</th><th class="num">Facturi</th><th class="num">Medie / factură</th><th class="num">Total</th><th class="num">Pondere</th></tr></thead>
        <tbody>
        <?php foreach ($byProvider as $r): ?>
            <tr>
                <td><?= e($r['provider']) ?></td>
                <td><?= e($r['category']) ?></td>
                <td class="num"><?= (int) $r['n'] ?></td>
                <td class="num"><?= e(format_amount($r['avg_amount'])) ?></td>
                <td class="num"><b><?= e(format_amount($r['total'])) ?></b></td>
                <td class="num"><?= e($pct((float) $r['total'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</section>

<section class="card narrow">
    <h2>Pe categorii</h2>
    <table class="report">
        <thead><tr><th>Categorie</th><th class="num">Facturi</th><th class="num">Total</th><th class="num">Pondere</th></tr></thead>
        <tbody>
        <?php foreach ($byCategory as $r): ?>
            <tr>
                <td><?= e($r['category']) ?></td>
                <td class="num"><?= (int) $r['n'] ?></td>
                <td class="num"><b><?= e(format_amount($r['total'])) ?></b></td>
                <td class="num"><?= e($pct((float) $r['total'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>

<p><small>Sumele reprezintă valoarea facturilor curente (fără restanțele incluse în „total de plată”), grupate după luna emiterii.</small></p>
<?php render_footer();
