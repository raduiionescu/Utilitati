<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();

$providers = all_providers();
render_header('Furnizori', 'providers');
?>
<div class="page-head">
    <h1>Furnizori</h1>
    <a class="button" href="provider_edit.php">+ Adaugă furnizor</a>
</div>
<section class="card">
    <?php if (!$providers): ?>
        <p>Nu ai încă furnizori. Adaugă-i pe cei de la care primești facturi lunar (curent, gaz, apă, internet, întreținere…).</p>
    <?php else: ?>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Nume</th><th>Loc de consum</th><th>Categorie</th><th>Zi emitere</th><th>Scadență</th><th>Cod client</th><th>Stare</th></tr></thead>
        <tbody>
        <?php foreach ($providers as $p): ?>
            <tr class="<?= $p['active'] ? '' : 'inactive' ?>">
                <td><a href="provider_edit.php?id=<?= (int) $p['id'] ?>"><strong><?= e($p['name']) ?></strong></a></td>
                <td><?= e($p['location'] ?: '—') ?></td>
                <td><?= e($p['category']) ?></td>
                <td><?= (int) $p['issue_day'] ?></td>
                <td><?= $p['due_days'] ? '+' . (int) $p['due_days'] . ' zile' : '—' ?></td>
                <td><?= e($p['client_code'] ?: '—') ?></td>
                <td><?= $p['active'] ? '<span class="badge ok">activ</span>' : '<span class="badge muted">inactiv</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</section>
<?php render_footer();
