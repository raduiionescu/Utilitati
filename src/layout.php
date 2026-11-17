<?php
declare(strict_types=1);

function render_header(string $title, string $active = ''): void
{
    $user = current_user();
    $nav = [
        'index'     => ['index.php', 'Acasă'],
        'invoices'  => ['invoices.php', 'Facturi'],
        'reports'   => ['reports.php', 'Rapoarte'],
        'emails'    => ['emails.php', 'Emailuri'],
        'providers' => ['providers.php', 'Furnizori'],
        'settings'  => ['settings.php', 'Setări'],
    ];
    ?>
<!doctype html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · Facturi</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="index.php">🧾 Facturi</a>
    <?php if ($user): ?>
        <nav>
            <?php foreach ($nav as $key => [$href, $label]): ?>
                <a href="<?= e($href) ?>" class="<?= $key === $active ? 'active' : '' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
            <form method="post" action="logout.php" class="inline">
                <?= csrf_field() ?>
                <button type="submit" class="link">Ieșire</button>
            </form>
        </nav>
    <?php endif; ?>
</header>
<main>
    <?php foreach (take_flashes() as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
    <?php
}

function render_footer(): void
{
    ?>
</main>
</body>
</html>
    <?php
}

function status_badge(string $state, int $daysLate = 0): string
{
    return match ($state) {
        'entered' => '<span class="badge ok">Introdusă</span>',
        'skipped' => '<span class="badge muted">Fără factură</span>',
        'waiting' => '<span class="badge info">Se așteaptă</span>',
        'missing' => '<span class="badge warn">Lipsă' . ($daysLate > 0 ? ' · ' . $daysLate . ' z' : '') . '</span>',
        default   => '',
    };
}
