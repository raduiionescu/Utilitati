<?php
declare(strict_types=1);

/** Expresie SQL pentru numele afișat: „Engie · Adela Studio” (tabela providers cu alias p). */
const PROVIDER_NAME_SQL = "CONCAT(p.name, IF(p.location IS NULL OR p.location = '', '', CONCAT(' · ', p.location)))";

/** Numele afișat al unui furnizor, cu locul de consum dacă există. */
function provider_label(array $p): string
{
    return $p['name'] . (trim((string) ($p['location'] ?? '')) !== '' ? ' · ' . $p['location'] : '');
}

/** Numele afișat pentru un loc de consum (gol → „Fără loc de consum”). */
function location_name(?string $location): string
{
    $location = trim((string) $location);
    return $location === '' ? 'Fără loc de consum' : $location;
}

/** Locurile de consum folosite deja (pentru sugestii în formular). */
function all_locations(): array
{
    return db()->query("SELECT DISTINCT location FROM providers WHERE location IS NOT NULL AND location <> '' ORDER BY location")->fetchAll(PDO::FETCH_COLUMN);
}

function find_provider(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM providers WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function all_providers(bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM providers' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY active DESC, COALESCE(location, \'\'), name';
    return db()->query($sql)->fetchAll();
}

function find_invoice(int $id): ?array
{
    $st = db()->prepare('SELECT i.*, ' . PROVIDER_NAME_SQL . ' AS provider_name FROM invoices i JOIN providers p ON p.id = i.provider_id WHERE i.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function invoices_for_period(int $providerId, string $period): array
{
    $st = db()->prepare('SELECT * FROM invoices WHERE provider_id = ? AND period = ? ORDER BY id');
    $st->execute([$providerId, $period]);
    return $st->fetchAll();
}

function period_skipped(int $providerId, string $period): bool
{
    $st = db()->prepare('SELECT 1 FROM period_skips WHERE provider_id = ? AND period = ?');
    $st->execute([$providerId, $period]);
    return (bool) $st->fetchColumn();
}

/**
 * Starea unui furnizor pentru o lună:
 *  - entered  : există cel puțin o factură
 *  - skipped  : marcat „nu am factură luna asta”
 *  - waiting  : data de emitere nu a sosit încă
 *  - missing  : data de emitere a trecut și nu există factură → trebuie reminder
 */
function provider_period_status(array $provider, string $period, DateTimeImmutable $today): array
{
    $issue = issue_date_for($period, (int) $provider['issue_day']);
    $invoices = invoices_for_period((int) $provider['id'], $period);

    if ($invoices) {
        $state = 'entered';
    } elseif (period_skipped((int) $provider['id'], $period)) {
        $state = 'skipped';
    } elseif ($today < $issue) {
        $state = 'waiting';
    } else {
        $state = 'missing';
    }

    return [
        'state'      => $state,
        'issue_date' => $issue,
        'days_late'  => $state === 'missing' ? days_between($issue, $today) : 0,
        'invoices'   => $invoices,
    ];
}

/** Scadența implicită: data emiterii + due_days, dacă furnizorul are setat. */
function default_due_date(array $provider, string $issueDate): ?string
{
    if (empty($provider['due_days']) || !valid_date($issueDate)) {
        return null;
    }
    return (new DateTimeImmutable($issueDate))->modify('+' . (int) $provider['due_days'] . ' days')->format('Y-m-d');
}

function unpaid_invoices(): array
{
    return db()->query('SELECT i.*, ' . PROVIDER_NAME_SQL . ' AS provider_name FROM invoices i
        JOIN providers p ON p.id = i.provider_id
        WHERE i.paid = 0
        ORDER BY i.due_date IS NULL, i.due_date, p.name')->fetchAll();
}

function due_label(?string $dueDate, DateTimeImmutable $today): string
{
    if (!$dueDate) {
        return 'fără scadență';
    }
    $days = days_between($today, new DateTimeImmutable($dueDate));
    return match (true) {
        $days < -1  => 'scadență depășită cu ' . abs($days) . ' zile',
        $days === -1 => 'scadență depășită ieri',
        $days === 0 => 'scadentă AZI',
        $days === 1 => 'scadentă mâine',
        default     => 'scadentă în ' . $days . ' zile',
    };
}
