<?php
declare(strict_types=1);

const CATEGORIES = [
    'Electricitate', 'Gaz', 'Apă', 'Internet / TV', 'Telefon',
    'Întreținere', 'Salubrizare', 'Chirie', 'Asigurări', 'Abonamente', 'Altele',
];

const MONTHS_RO = [
    1 => 'ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie',
    'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie',
];

/** Citește o valoare din config.php, cu notație cu punct: config('db.host'). */
function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['app_config'] ?? [];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Token CSRF invalid. Reîncarcă pagina și încearcă din nou.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function query(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function null_if_empty(string $v): ?string
{
    return $v === '' ? null : $v;
}

/** Acceptă „187,45”, „187.45”, „1.234,56”, „1 234,56”. Returnează null dacă e gol/invalid. */
function parse_amount(string $raw): ?string
{
    $s = str_replace([' ', "\u{00A0}", 'lei', 'RON'], '', trim($raw));
    if ($s === '') {
        return null;
    }
    if (str_contains($s, ',') && str_contains($s, '.')) {
        // Separatorul zecimal e cel care apare ultimul
        if (strrpos($s, ',') > strrpos($s, '.')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(',', '', $s);
        }
    } else {
        $s = str_replace(',', '.', $s);
    }
    if (!preg_match('/^-?\d+(\.\d{1,2})?$/', $s)) {
        return null;
    }
    return number_format((float) $s, 2, '.', '');
}

function format_amount(mixed $amount): string
{
    if ($amount === null || $amount === '') {
        return '—';
    }
    return number_format((float) $amount, 2, ',', '.') . ' lei';
}

function format_date(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
    return $d ? $d->format('d.m.Y') : e($date);
}

function valid_date(string $s): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    return $d !== false && $d->format('Y-m-d') === $s;
}

function valid_period(string $s): bool
{
    return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $s);
}

function today(): DateTimeImmutable
{
    return new DateTimeImmutable('today');
}

function period_of(DateTimeImmutable $d): string
{
    return $d->format('Y-m');
}

function previous_period(string $period): string
{
    return (new DateTimeImmutable($period . '-01'))->modify('-1 month')->format('Y-m');
}

/** „2026-11” → „noiembrie 2026” */
function period_label(string $period): string
{
    [$y, $m] = array_map('intval', explode('-', $period));
    return (MONTHS_RO[$m] ?? $period) . ' ' . $y;
}

/** „2026-11” → „nov 2026” */
function period_short(string $period): string
{
    [$y, $m] = array_map('intval', explode('-', $period));
    $short = [1 => 'ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'nov', 'dec'];
    return ($short[$m] ?? $period) . ' ' . $y;
}

function date_long_ro(DateTimeImmutable $d): string
{
    return (int) $d->format('j') . ' ' . MONTHS_RO[(int) $d->format('n')] . ' ' . $d->format('Y');
}

/**
 * Data de emitere a facturii pentru o lună. Dacă ziua nu există în lună
 * (ex. 31 în februarie), se folosește ultima zi a lunii.
 */
function issue_date_for(string $period, int $issueDay): DateTimeImmutable
{
    $first = new DateTimeImmutable($period . '-01');
    $day = min(max(1, $issueDay), (int) $first->format('t'));
    return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day);
}

function days_between(DateTimeImmutable $from, DateTimeImmutable $to): int
{
    return (int) $from->diff($to)->format('%r%a');
}

function slugify(string $s): string
{
    $map = ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
            'Ă' => 'a', 'Â' => 'a', 'Î' => 'i', 'Ș' => 's', 'Ş' => 's', 'Ț' => 't', 'Ţ' => 't'];
    $s = strtolower(strtr($s, $map));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim($s, '-') ?: 'furnizor';
}

function get_setting(string $name, ?string $default = null): ?string
{
    $st = db()->prepare('SELECT value FROM settings WHERE name = ?');
    $st->execute([$name]);
    $v = $st->fetchColumn();
    return $v === false ? $default : $v;
}

function set_setting(string $name, ?string $value): void
{
    $st = db()->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
    $st->execute([$name, $value]);
}

function app_url(string $path = ''): string
{
    return rtrim((string) config('app_url', ''), '/') . '/' . ltrim($path, '/');
}
