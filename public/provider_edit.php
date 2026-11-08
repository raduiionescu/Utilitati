<?php
require __DIR__ . '/../src/bootstrap.php';
require_login();

$id = (int) query('id', input('id'));
$provider = $id ? find_provider($id) : null;
if ($id && !$provider) {
    http_response_code(404);
    exit('Furnizor inexistent');
}

$data = $provider ?? ['name' => '', 'category' => 'Electricitate', 'issue_day' => '', 'due_days' => '', 'client_code' => '', 'notes' => '', 'active' => 1];
$errors = [];

if (is_post()) {
    csrf_check();

    if (input('action') === 'delete' && $provider) {
        // Șterge și PDF-urile de pe disc; facturile se șterg prin ON DELETE CASCADE
        $st = db()->prepare('SELECT pdf_path FROM invoices WHERE provider_id = ? AND pdf_path IS NOT NULL');
        $st->execute([$id]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $path) {
            delete_pdf($path);
        }
        db()->prepare('DELETE FROM providers WHERE id = ?')->execute([$id]);
        flash('success', 'Furnizorul „' . $provider['name'] . '” a fost șters.');
        redirect('providers.php');
    }

    $data = [
        'name'        => input('name'),
        'category'    => input('category'),
        'issue_day'   => input('issue_day'),
        'due_days'    => input('due_days'),
        'client_code' => input('client_code'),
        'notes'       => input('notes'),
        'active'      => isset($_POST['active']) ? 1 : 0,
    ];

    if ($data['name'] === '' || mb_strlen($data['name']) > 100) {
        $errors[] = 'Numele este obligatoriu (maxim 100 caractere).';
    }
    if (!in_array($data['category'], CATEGORIES, true)) {
        $errors[] = 'Categorie invalidă.';
    }
    if (!ctype_digit($data['issue_day']) || (int) $data['issue_day'] < 1 || (int) $data['issue_day'] > 31) {
        $errors[] = 'Ziua de emitere trebuie să fie între 1 și 31.';
    }
    if ($data['due_days'] !== '' && (!ctype_digit($data['due_days']) || (int) $data['due_days'] > 365)) {
        $errors[] = 'Zilele până la scadență trebuie să fie un număr între 0 și 365.';
    }

    if (!$errors) {
        $params = [
            $data['name'], $data['category'], (int) $data['issue_day'],
            $data['due_days'] === '' ? null : (int) $data['due_days'],
            null_if_empty($data['client_code']), null_if_empty($data['notes']), $data['active'],
        ];
        if ($provider) {
            db()->prepare('UPDATE providers SET name=?, category=?, issue_day=?, due_days=?, client_code=?, notes=?, active=? WHERE id=?')
                ->execute([...$params, $id]);
        } else {
            db()->prepare('INSERT INTO providers (name, category, issue_day, due_days, client_code, notes, active) VALUES (?,?,?,?,?,?,?)')
                ->execute($params);
        }
        flash('success', 'Furnizorul a fost salvat.');
        redirect('providers.php');
    }
}

render_header($provider ? 'Editează furnizor' : 'Furnizor nou', 'providers');
?>
<section class="card narrow">
    <h1><?= $provider ? 'Editează ' . e($provider['name']) : 'Furnizor nou' ?></h1>
    <?php foreach ($errors as $m): ?><div class="flash flash-error"><?= e($m) ?></div><?php endforeach; ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">
        <label>Nume <input name="name" value="<?= e($data['name']) ?>" required maxlength="100" placeholder="ex. Enel, Engie, Apa Nova"></label>
        <label>Categorie
            <select name="category">
                <?php foreach (CATEGORIES as $c): ?>
                    <option <?= $c === $data['category'] ? 'selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="row">
            <label>Ziua emiterii (1–31)
                <input type="number" name="issue_day" min="1" max="31" value="<?= e($data['issue_day']) ?>" required>
                <small>Din ziua asta primești reminder dimineața până introduci factura.</small>
            </label>
            <label>Scadență după emitere (zile)
                <input type="number" name="due_days" min="0" max="365" value="<?= e($data['due_days']) ?>" placeholder="opțional">
                <small>Completează automat data scadenței.</small>
            </label>
        </div>
        <label>Cod client / loc de consum <input name="client_code" value="<?= e($data['client_code']) ?>" maxlength="100"></label>
        <label>Note <textarea name="notes" rows="3"><?= e($data['notes']) ?></textarea></label>
        <label class="checkbox"><input type="checkbox" name="active" <?= $data['active'] ? 'checked' : '' ?>> Activ (primesc remindere)</label>
        <button type="submit">Salvează</button>
        <a href="providers.php" class="button secondary">Renunță</a>
    </form>

    <?php if ($provider): ?>
        <form method="post" class="danger-zone" onsubmit="return confirm('Ștergi furnizorul și TOATE facturile lui (inclusiv PDF-urile)?');">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $id ?>">
            <input type="hidden" name="action" value="delete">
            <button type="submit" class="danger">Șterge furnizorul</button>
            <small>Dacă doar nu mai vrei remindere, debifează „Activ”.</small>
        </form>
    <?php endif; ?>
</section>
<?php render_footer();
