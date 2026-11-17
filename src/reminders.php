<?php
declare(strict_types=1);

/** Cu câte zile înainte de scadență începe să apară în digest. */
const DUE_SOON_DAYS = 3;

/**
 * Calculează ce trebuie amintit azi.
 * Returnează ['missing' => [...], 'due' => [...]].
 */
function collect_reminders(DateTimeImmutable $today): array
{
    $current = period_of($today);
    $previous = previous_period($current);
    $missing = [];

    foreach (all_providers(true) as $p) {
        $createdOn = new DateTimeImmutable(substr((string) $p['created_at'], 0, 10));
        // Luna trecută contează doar dacă furnizorul exista deja când trebuia emisă factura,
        // ca să nu primești reminder pentru o lună de dinainte să-l fi adăugat.
        foreach ([$previous, $current] as $period) {
            $status = provider_period_status($p, $period, $today);
            if ($status['state'] !== 'missing') {
                continue;
            }
            if ($period === $previous && $createdOn > $status['issue_date']) {
                continue;
            }
            $missing[] = [
                'provider'   => $p,
                'period'     => $period,
                'issue_date' => $status['issue_date'],
                'days_late'  => $status['days_late'],
            ];
        }
    }

    $due = [];
    $limit = $today->modify('+' . DUE_SOON_DAYS . ' days');
    foreach (unpaid_invoices() as $inv) {
        if ($inv['due_date'] && new DateTimeImmutable($inv['due_date']) <= $limit) {
            $due[] = $inv;
        }
    }

    $review = db()->query('SELECT i.*, ' . PROVIDER_NAME_SQL . ' AS provider_name FROM invoices i JOIN providers p ON p.id = i.provider_id
        WHERE i.needs_review = 1 ORDER BY i.id')->fetchAll();

    return ['missing' => $missing, 'due' => $due, 'review' => $review, 'emails' => pending_imports()];
}

/** Textul mesajului Telegram (HTML). Null dacă nu e nimic de amintit. */
function build_digest(DateTimeImmutable $today): ?string
{
    $r = collect_reminders($today);
    if (!$r['missing'] && !$r['due'] && !$r['review'] && !$r['emails']) {
        return null;
    }

    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $lines = ['☀️ <b>Facturi – ' . $h(date_long_ro($today)) . '</b>', ''];

    if ($r['missing']) {
        $lines[] = '📥 <b>De introdus</b>';
        foreach ($r['missing'] as $m) {
            $when = $m['days_late'] === 0
                ? 'se emite azi'
                : 'emisă pe ' . $m['issue_date']->format('d.m') . ', întârziere ' . $m['days_late'] . ($m['days_late'] === 1 ? ' zi' : ' zile');
            $url = app_url('invoice_edit.php?provider_id=' . $m['provider']['id'] . '&period=' . $m['period']);
            $lines[] = '• <a href="' . $h($url) . '">' . $h(provider_label($m['provider'])) . '</a> (' . $h(period_short($m['period'])) . ') — ' . $h($when);
        }
        $lines[] = '';
    }

    if ($r['due']) {
        $lines[] = '💳 <b>De plătit</b>';
        foreach ($r['due'] as $inv) {
            $url = app_url('invoice_edit.php?id=' . $inv['id']);
            $lines[] = '• <a href="' . $h($url) . '">' . $h($inv['provider_name']) . '</a> — '
                . $h(format_amount($inv['amount'])) . ', ' . $h(due_label($inv['due_date'], $today))
                . ' (' . $h(format_date($inv['due_date'])) . ')';
        }
        $lines[] = '';
    }

    if ($r['review']) {
        $lines[] = '🔎 <b>De verificat</b> (importate automat)';
        foreach ($r['review'] as $inv) {
            $url = app_url('invoice_edit.php?id=' . $inv['id']);
            $lines[] = '• <a href="' . $h($url) . '">' . $h($inv['provider_name']) . '</a> (' . $h(period_short($inv['period'])) . ') — ' . $h(format_amount($inv['amount']));
        }
        $lines[] = '';
    }

    if ($r['emails']) {
        $lines[] = '📨 <b>Emailuri cu probleme:</b> ' . count($r['emails']) . ' — <a href="' . $h(app_url('emails.php')) . '">rezolvă</a>';
        $lines[] = '';
    }

    $lines[] = '🔗 <a href="' . $h(app_url()) . '">Deschide aplicația</a>';
    return implode("\n", $lines);
}
