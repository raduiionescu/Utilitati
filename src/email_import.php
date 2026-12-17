<?php
declare(strict_types=1);

/** Etichete folosite când regula furnizorului nu are una proprie. Variantele se separă cu „|”. */
const DEFAULT_LABELS = [
    'number' => 'Număr factură|Numar factura|Nr. factură|Factura nr|Seria și numărul',
    'amount' => 'Valoare factură curentă|Valoare factură|Total factură|Total de plată',
    'total'  => 'Total de plată',
    'client' => 'Cod client|Cod de client',
    'due'    => 'Data scadentă|Data scadenței|Scadență|Termen de plată',
    'issue'  => 'Emisă la|Data emiterii|Data emitere|Data facturii',
];

/** Șabloane pentru furnizori cunoscuți (precompletează formularul de furnizor). */
const PROVIDER_PRESETS = [
    'hidroelectrica' => [
        'name'             => 'Hidroelectrica',
        'category'         => 'Electricitate',
        'from_contains'    => 'hidroelectrica.ro',
        'subject_contains' => 'Factura',
        'number_label'     => 'Număr factură',
        'amount_label'     => 'Valoare factură curentă',
        'total_label'      => 'Total de plată',
        'client_label'     => 'Cod client',
        'due_label'        => '',
        'issue_label'      => '',
    ],
    'engie' => [
        'name'             => 'Engie',
        'category'         => 'Gaz',
        'from_contains'    => 'engie.ro',
        'subject_contains' => 'Factura',
        'number_label'     => 'Număr factură',
        'amount_label'     => 'Total de plată',
        'total_label'      => '',
        'client_label'     => 'Cod client',
        'due_label'        => 'Data scadentă',
        'issue_label'      => 'Emisă la',
    ],
    'ppc' => [
        'name'             => 'PPC',
        'category'         => 'Electricitate',
        'from_contains'    => 'ppcgroup.com',
        'subject_contains' => 'Factura',
        'number_label'     => 'ID factură',
        'amount_label'     => 'Valoare factură curentă [lei]',
        'total_label'      => 'Total de plată',
        'client_label'     => 'Codul de plată',
        'due_label'        => 'Termen de plată',
        'issue_label'      => 'din',
    ],
];

const IMPORT_STATUSES = [
    'imported'  => ['Importat', 'ok'],
    'duplicate' => ['Duplicat', 'muted'],
    'unmatched' => ['Nerecunoscut', 'warn'],
    'error'     => ['Eroare', 'warn'],
    'ignored'   => ['Ignorat', 'muted'],
];

function email_storage_root(): string
{
    return rtrim((string) config('email_storage_path', APP_ROOT . '/storage/emails'), '/');
}

/** Elimină diacriticele fără să schimbe majusculele (pentru potriviri tolerante). */
function strip_diacritics(string $s): string
{
    static $map = ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
                   'Ă' => 'A', 'Â' => 'A', 'Î' => 'I', 'Ș' => 'S', 'Ş' => 'S', 'Ț' => 'T', 'Ţ' => 'T',
                   "\u{00A0}" => ' '];
    return strtr($s, $map);
}

function norm(string $s): string
{
    return mb_strtolower(strip_diacritics(trim($s)));
}

/**
 * Caută „Etichetă: valoare” în text. $labels = variante separate prin „|”, încercate în ordine.
 * Returnează valoarea (restul rândului; sau rândul următor dacă rândul e gol).
 */
function extract_label_value(string $text, string $labels, ?callable $parse = null): mixed
{
    $text = strip_diacritics($text);
    foreach (explode('|', $labels) as $label) {
        $label = trim(strip_diacritics($label));
        if ($label === '') {
            continue;
        }
        $pattern = '/(?<![\p{L}\p{N}])' . preg_replace('/\s+/', '\s+', preg_quote($label, '/')) . '\s*[:\-–]?[ \t]*([^\n]*)(?:\n\s*([^\n]+))?/iu';
        if (!preg_match_all($pattern, $text, $all, PREG_SET_ORDER)) {
            continue;
        }
        foreach ($all as $m) {
            // Valoarea e de obicei pe rândul etichetei; dacă acolo nu e ce căutăm, încercăm rândul următor
            foreach ([trim($m[1]), trim($m[2] ?? '')] as $value) {
                if ($value === '') {
                    continue;
                }
                if ($parse === null) {
                    return $value;
                }
                $parsed = $parse($value);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        }
    }
    return null;
}

/** Codurile de client ale unui furnizor („256909745, 251593558” → două coduri). */
function client_codes(?string $value): array
{
    return array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $value) ?: []), fn($c) => $c !== ''));
}

/** Codul (oricare dintre ele) apare în text? */
function client_code_in_text(?string $value, string $textN, int $minLength = 1): bool
{
    foreach (client_codes($value) as $code) {
        if (mb_strlen($code) >= $minLength && str_contains($textN, norm($code))) {
            return true;
        }
    }
    return false;
}

/** „Perioada de facturare 01.08.2026 07.10.2026” → ['2026-08-01', '2026-10-07'] */
function extract_billing_period(string $text): ?array
{
    $text = strip_diacritics($text);
    if (!preg_match('/perioad\w*\s+(?:de\s+)?factur\w*\s*:?\s*(.{0,80})/isu', $text, $m)) {
        return null;
    }
    if (preg_match_all('/\b(\d{1,2})[.\/](\d{1,2})[.\/](\d{2,4})\b/', $m[1], $d, PREG_SET_ORDER) < 2) {
        return null;
    }
    $dates = [];
    foreach (array_slice($d, 0, 2) as $x) {
        $year = strlen($x[3]) === 2 ? '20' . $x[3] : $x[3];
        $date = sprintf('%04d-%02d-%02d', $year, $x[2], $x[1]);
        if (!valid_date($date)) {
            return null;
        }
        $dates[] = $date;
    }
    return $dates[0] <= $dates[1] ? $dates : null;
}

function extract_amount_from(?string $value): ?string
{
    if ($value === null) {
        return null;
    }
    if (preg_match('/-?\d{1,3}(?:[.\s]\d{3})+(?:,\d{1,2})?|-?\d+(?:[.,]\d{1,2})?/', $value, $m)) {
        return parse_amount($m[0]);
    }
    return null;
}

function extract_token_from(?string $value): ?string
{
    if ($value !== null && preg_match('/[A-Za-z0-9][A-Za-z0-9\-\/.]*[A-Za-z0-9]|[A-Za-z0-9]/', $value, $m)) {
        return mb_substr($m[0], 0, 100);
    }
    return null;
}

function extract_date_from(?string $value): ?string
{
    if ($value === null) {
        return null;
    }
    if (preg_match('/\b(\d{1,2})[.\/\-](\d{1,2})[.\/\-](\d{4})\b/', $value, $m)) {
        $d = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    } elseif (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $value, $m)) {
        $d = $m[0];
    } else {
        return null;
    }
    return valid_date($d) ? $d : null;
}

/** Extrage datele facturii din textul emailului folosind etichetele regulii (sau cele implicite). */
function extract_invoice_fields(string $text, ?array $rule): array
{
    $label = fn(string $k) => trim((string) ($rule[$k . '_label'] ?? '')) ?: DEFAULT_LABELS[$k];
    return [
        'invoice_number' => extract_token_from(extract_label_value($text, $label('number'))),
        'amount'         => extract_label_value($text, $label('amount'), 'extract_amount_from'),
        'total_due'      => extract_label_value($text, $label('total'), 'extract_amount_from'),
        'client_code'    => extract_token_from(extract_label_value($text, $label('client'))),
        'due_date'       => extract_label_value($text, $label('due'), 'extract_date_from'),
        'issue_date'     => extract_label_value($text, $label('issue'), 'extract_date_from'),
        'billing_period' => extract_billing_period($text),
    ];
}

/**
 * Dacă emailul e un forward manual din Gmail, găsește expeditorul și subiectul originale
 * din blocul „---------- Forwarded message ---------”.
 */
function detect_manual_forward(string $text): ?array
{
    $t = strip_diacritics($text);
    if (!preg_match('/-{3,}\s*(Forwarded message|Mesaj redirectionat|Mesaj redirectionat)\s*-*/i', $t, $m, PREG_OFFSET_CAPTURE)) {
        return null;
    }
    $block = substr($t, $m[0][1], 2000);
    $from = preg_match('/^\s*(?:From|De la)\s*:\s*(.+)$/mi', $block, $f) ? trim($f[1]) : '';
    $subject = preg_match('/^\s*(?:Subject|Subiect)\s*:\s*(.+)$/mi', $block, $s) ? trim($s[1]) : '';
    if ($from === '') {
        return null;
    }
    return ['from' => email_address($from), 'subject' => $subject];
}

/** Acceptăm doar emailuri redirecționate de adresele din config (mail.allowed_forwarders). */
function email_sender_allowed(array $headers): bool
{
    $allowed = array_filter(array_map('strtolower', (array) config('mail.allowed_forwarders', [])));
    if (!$allowed) {
        return true;
    }
    $haystack = strtolower(implode(' ', [
        implode(' ', $headers['x-forwarded-for'] ?? []),
        email_address(mime_header($headers, 'from')),
        email_address(mime_header($headers, 'sender')),
    ]));
    foreach ($allowed as $addr) {
        if (str_contains($haystack, $addr)) {
            return true;
        }
    }
    return false;
}

function rule_for_provider(int $providerId): ?array
{
    $st = db()->prepare('SELECT * FROM email_rules WHERE provider_id = ?');
    $st->execute([$providerId]);
    return $st->fetch() ?: null;
}

function save_rule(int $providerId, array $rule): void
{
    $fields = ['from_contains', 'subject_contains', 'number_label', 'amount_label', 'total_label', 'client_label', 'due_label', 'issue_label'];
    $values = array_map(fn($f) => null_if_empty(trim((string) ($rule[$f] ?? ''))), $fields);
    if ($values[0] === null) {
        db()->prepare('DELETE FROM email_rules WHERE provider_id = ?')->execute([$providerId]);
        return;
    }
    $cols = implode(', ', $fields);
    $updates = implode(', ', array_map(fn($f) => "{$f} = VALUES({$f})", $fields));
    db()->prepare("INSERT INTO email_rules (provider_id, {$cols}) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE {$updates}")
        ->execute([$providerId, ...$values]);
}

/**
 * Găsește furnizorul pentru un email.
 * Returnează ['provider' => ..., 'rule' => ...] sau ['error' => motiv].
 */
function match_provider(string $sender, string $subject, string $text): array
{
    $sender = norm($sender);
    $subjectN = norm($subject);
    $textN = norm($text);

    $rules = db()->query('SELECT r.*, p.client_code AS p_client_code FROM email_rules r
        JOIN providers p ON p.id = r.provider_id WHERE p.active = 1')->fetchAll();

    $candidates = [];
    foreach ($rules as $r) {
        $froms = array_filter(array_map('norm', explode(',', (string) $r['from_contains'])));
        $fromOk = false;
        foreach ($froms as $f) {
            $fromOk = $fromOk || str_contains($sender, $f);
        }
        $subjOk = trim((string) $r['subject_contains']) === '' || str_contains($subjectN, norm((string) $r['subject_contains']));
        if ($fromOk && $subjOk) {
            $candidates[] = $r;
        }
    }

    // Mai mulți furnizori cu același expeditor (ex. două locuri de consum): departajăm după codul de client
    if (count($candidates) > 1) {
        $byCode = array_values(array_filter($candidates, fn($r) => client_code_in_text($r['p_client_code'], $textN)));
        if (count($byCode) === 1) {
            $candidates = $byCode;
        } else {
            return ['error' => 'Se potrivesc mai mulți furnizori; completează „Cod client” la fiecare ca să-i pot deosebi.'];
        }
    }

    if (!$candidates) {
        // Fără regulă: poate codul de client al unui furnizor apare în email
        $byCode = array_values(array_filter(all_providers(true), fn($p) => client_code_in_text($p['client_code'], $textN, 5)));
        if (count($byCode) === 1) {
            return ['provider' => $byCode[0], 'rule' => rule_for_provider((int) $byCode[0]['id'])];
        }
        return ['error' => 'Niciun furnizor nu are o regulă pentru expeditorul ' . $sender . '.'];
    }

    return ['provider' => find_provider((int) $candidates[0]['provider_id']), 'rule' => $candidates[0]];
}

function save_raw_email(string $raw): string
{
    $dir = email_storage_root() . '/' . date('Y/m');
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Nu pot crea directorul pentru emailuri: ' . $dir);
    }
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.eml';
    if (file_put_contents("{$dir}/{$name}", $raw) === false) {
        throw new RuntimeException('Nu pot salva emailul pe disc.');
    }
    chmod("{$dir}/{$name}", 0640);
    return date('Y/m') . '/' . $name;
}

function load_raw_email(string $relative): ?string
{
    $root = realpath(email_storage_root());
    $full = realpath(email_storage_root() . '/' . $relative);
    if ($root === false || $full === false || !str_starts_with($full, $root . DIRECTORY_SEPARATOR)) {
        return null;
    }
    $raw = file_get_contents($full);
    return $raw === false ? null : $raw;
}

function find_import(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM email_imports WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Primul atașament care e cu adevărat PDF (unii furnizori trimit application/octet-stream sau .PDF). */
function first_pdf_attachment(array $attachments): ?array
{
    foreach ($attachments as $a) {
        $looksPdf = $a['content_type'] === 'application/pdf' || preg_match('/\.pdf$/i', $a['filename']);
        if ($looksPdf && str_starts_with($a['data'], '%PDF-')) {
            return $a;
        }
    }
    return null;
}

/**
 * Procesează un email brut. Nu aruncă excepții pentru probleme de conținut: le înregistrează
 * în email_imports (status error/unmatched/…) și trimite notificare pe Telegram.
 * Aruncă doar dacă nici înregistrarea nu se poate face (ex. baza de date e căzută).
 *
 * @param int|null $importId       la reprocesare: înregistrarea existentă
 * @param int|null $forceProvider  furnizor ales manual din aplicație
 */
function process_email(string $raw, string $source = 'imap', ?int $importId = null, ?int $forceProvider = null): array
{
    $mail = mime_parse($raw);
    $h = $mail['headers'];
    $text = trim($mail['text'] . "\n" . html_to_text($mail['html']));

    $messageId = mb_substr(trim(mime_header($h, 'message-id'), " <>"), 0, 255) ?: null;
    $sender = email_address(mime_header($h, 'from'));
    $subject = mime_header($h, 'subject');
    $forward = detect_manual_forward($text);
    if ($forward) {
        $sender = $forward['from'];
        $subject = $forward['subject'] ?: preg_replace('/^\s*(fwd?|redirectionat)\s*:\s*/i', '', $subject);
    }
    $dateTs = strtotime(mime_header($h, 'date')) ?: time();
    $receivedAt = date('Y-m-d H:i:s', $forward ? time() : $dateTs);

    // Același email deja importat (ex. ai dat și forward manual, dar Gmail îl trimisese deja)
    if (!$importId && $messageId) {
        // Dacă factura creată atunci a fost ștearsă (invoice_id devine NULL), emailul se poate reimporta
        $st = db()->prepare("SELECT id FROM email_imports WHERE message_id = ?
            AND ((status IN ('imported','duplicate') AND invoice_id IS NOT NULL) OR status = 'ignored') LIMIT 1");
        $st->execute([$messageId]);
        if ($st->fetchColumn()) {
            return ['status' => 'duplicate', 'message' => 'Email deja procesat (Message-ID identic).'];
        }
    }

    $record = [
        'message_id' => $messageId,
        'from_addr'  => mb_substr($sender, 0, 255),
        'subject'    => mb_substr($subject, 0, 500),
        'received_at' => $receivedAt,
        'source'     => $source,
    ];
    if (!$importId) {
        $record['raw_path'] = save_raw_email($raw);
    }

    $finish = function (string $status, string $details, ?array $provider = null, ?int $invoiceId = null) use (&$importId, $record): array {
        $fields = $record + [
            'status'      => $status,
            'details'     => mb_substr($details, 0, 5000),
            'provider_id' => $provider['id'] ?? null,
            'invoice_id'  => $invoiceId,
        ];
        if ($importId) {
            $set = implode(', ', array_map(fn($k) => "{$k} = ?", array_keys($fields)));
            db()->prepare("UPDATE email_imports SET {$set}, attempts = attempts + 1 WHERE id = ?")->execute([...array_values($fields), $importId]);
        } else {
            $cols = implode(', ', array_keys($fields));
            $marks = implode(', ', array_fill(0, count($fields), '?'));
            db()->prepare("INSERT INTO email_imports ({$cols}) VALUES ({$marks})")->execute(array_values($fields));
            $importId = (int) db()->lastInsertId();
        }
        return ['status' => $status, 'import_id' => $importId, 'invoice_id' => $invoiceId, 'message' => $details];
    };

    try {
        // Încărcările manuale (.eml) vin de la un utilizator autentificat: nu verificăm expeditorul
        if ($source !== 'upload' && !email_sender_allowed($h)) {
            return $finish('ignored', 'Emailul nu vine de la o adresă din mail.allowed_forwarders.');
        }

        if ($forceProvider) {
            $provider = find_provider($forceProvider);
            if (!$provider) {
                return $finish('error', 'Furnizorul ales nu mai există.');
            }
            $rule = rule_for_provider($forceProvider);
        } else {
            $match = match_provider($sender, $subject, $text);
            if (isset($match['error'])) {
                $result = $finish('unmatched', $match['error']);
                notify_import($result, $record);
                return $result;
            }
            ['provider' => $provider, 'rule' => $rule] = $match;
        }

        $fields = extract_invoice_fields($text, $rule);
        $pdf = first_pdf_attachment($mail['attachments']);

        if (!$pdf && !$fields['invoice_number'] && !$fields['amount']) {
            return $finish('ignored', 'Nu conține PDF și nici date de factură (probabil newsletter/notificare).', $provider);
        }

        // Duplicat după numărul facturii
        if ($fields['invoice_number']) {
            $st = db()->prepare('SELECT id FROM invoices WHERE provider_id = ? AND invoice_number = ?');
            $st->execute([$provider['id'], $fields['invoice_number']]);
            if ($dupId = $st->fetchColumn()) {
                $result = $finish('duplicate', 'Factura ' . $fields['invoice_number'] . ' există deja.', $provider, (int) $dupId);
                notify_import($result, $record, $provider);
                return $result;
            }
        }
        // Duplicat după PDF
        if ($pdf) {
            $st = db()->prepare('SELECT id FROM invoices WHERE pdf_sha256 = ?');
            $st->execute([hash('sha256', $pdf['data'])]);
            if ($dupId = $st->fetchColumn()) {
                $result = $finish('duplicate', 'Același PDF există deja.', $provider, (int) $dupId);
                notify_import($result, $record, $provider);
                return $result;
            }
        }

        // Data emiterii din email (ex. „Emisă la: 27.10.2026”), altfel data primirii emailului
        $issueDate = $fields['issue_date'] ?? date('Y-m-d', strtotime($receivedAt));
        $period = substr($issueDate, 0, 7);
        $warnings = [];
        if (!$fields['amount']) {
            $warnings[] = 'nu am găsit suma';
        }
        if (!$pdf) {
            $warnings[] = 'emailul nu are PDF atașat';
        }
        if ($provider['client_code'] && $fields['client_code']
            && !in_array(norm($fields['client_code']), array_map('norm', client_codes($provider['client_code'])), true)) {
            $warnings[] = 'codul de client din email (' . $fields['client_code'] . ') diferă de cel al furnizorului';
        }

        $stored = null;
        if ($pdf) {
            $tmp = tempnam(sys_get_temp_dir(), 'pdf');
            file_put_contents($tmp, $pdf['data']);
            try {
                $stored = store_pdf_file($tmp, $provider['name'], $period);
            } finally {
                @unlink($tmp);
            }
        }

        $invoice = [
            'provider_id'    => (int) $provider['id'],
            'period'         => $period,
            'invoice_number' => $fields['invoice_number'],
            'amount'         => $fields['amount'],
            'total_due'      => $fields['total_due'],
            'issue_date'     => $issueDate,
            'due_date'       => $fields['due_date'] ?? default_due_date($provider, $issueDate),
            'pdf_path'       => $stored['path'] ?? null,
            'pdf_sha256'     => $stored['sha256'] ?? null,
            'source'         => 'email',
            'needs_review'   => $warnings ? 1 : 0,
            'notes'          => 'Importată din email: ' . mb_substr($subject, 0, 200)
                . ($fields['billing_period'] ? "\nPerioadă facturată: " . format_date($fields['billing_period'][0]) . ' – ' . format_date($fields['billing_period'][1]) : ''),
        ];
        $cols = implode(', ', array_keys($invoice));
        $marks = implode(', ', array_fill(0, count($invoice), '?'));
        db()->prepare("INSERT INTO invoices ({$cols}) VALUES ({$marks})")->execute(array_values($invoice));
        $invoiceId = (int) db()->lastInsertId();
        db()->prepare('DELETE FROM period_skips WHERE provider_id = ? AND period = ?')->execute([$provider['id'], $period]);

        $details = ($fields['invoice_number'] ? 'Factura ' . $fields['invoice_number'] : 'Factură fără număr') . ', ' . format_amount($fields['amount'])
            . ($warnings ? ' — de verificat: ' . implode('; ', $warnings) : '');
        $result = $finish('imported', $details, $provider, $invoiceId);
        $result['invoice'] = $invoice + ['warnings' => $warnings];
        notify_import($result, $record, $provider);
        return $result;
    } catch (Throwable $ex) {
        $result = $finish('error', $ex->getMessage());
        notify_import($result, $record);
        return $result;
    }
}

/** Reprocesează un email salvat (din pagina „Emailuri”), opțional cu furnizor ales manual. */
function reprocess_import(int $importId, ?int $providerId = null): array
{
    $import = find_import($importId);
    $raw = $import && $import['raw_path'] ? load_raw_email($import['raw_path']) : null;
    if ($raw === null) {
        return ['status' => 'error', 'message' => 'Emailul original nu mai există pe disc.'];
    }
    return process_email($raw, $import['source'], $importId, $providerId);
}

/** Mesaj Telegram după fiecare import (cu excepția celor ignorate). */
function notify_import(array $result, array $record, ?array $provider = null): void
{
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $emailsUrl = app_url('emails.php');

    switch ($result['status']) {
        case 'imported':
            $inv = $result['invoice'];
            $lines = [
                '📥 <b>' . $h(provider_label($provider)) . ' – ' . $h(period_short($inv['period'])) . '</b> importată din email',
                'Sumă: <b>' . $h(format_amount($inv['amount'])) . '</b>' . ($inv['invoice_number'] ? ' · Nr. ' . $h($inv['invoice_number']) : ''),
                'Scadență: ' . $h(format_date($inv['due_date'])) . ($inv['pdf_path'] ? ' · 📄 PDF salvat' : ''),
            ];
            if ($inv['total_due'] !== null && $inv['amount'] !== null && (float) $inv['total_due'] - (float) $inv['amount'] > 0.009) {
                $diff = (float) $inv['total_due'] - (float) $inv['amount'];
                $lines[] = '⚠️ Total de plată: <b>' . $h(format_amount($inv['total_due'])) . '</b> — cu ' . $h(format_amount($diff))
                    . ' mai mult decât factura curentă (sold anterior / restanță?)';
            }
            if ($inv['warnings']) {
                $lines[] = '🔎 De verificat: ' . $h(implode('; ', $inv['warnings']));
            }
            $lines[] = '🔗 <a href="' . $h(app_url('invoice_edit.php?id=' . $result['invoice_id'])) . '">Deschide factura</a>';
            break;

        case 'duplicate':
            $lines = ['ℹ️ <b>' . $h($provider ? provider_label($provider) : $record['from_addr']) . '</b>: ' . $h($result['message']) . ' Nu am creat altă factură.'];
            break;

        case 'unmatched':
            $lines = [
                '❓ <b>Email nerecunoscut</b> de la ' . $h($record['from_addr']),
                'Subiect: ' . $h($record['subject']),
                $h($result['message']),
                '🔗 <a href="' . $h($emailsUrl) . '">Alege furnizorul</a>',
            ];
            break;

        case 'error':
            $lines = [
                '⚠️ <b>Eroare la importul unui email</b> de la ' . $h($record['from_addr']),
                'Subiect: ' . $h($record['subject']),
                'Eroare: ' . $h($result['message']),
                '🔗 <a href="' . $h($emailsUrl) . '">Reîncearcă din aplicație</a>',
            ];
            break;

        default:
            return;
    }

    try {
        telegram_send(implode("\n", $lines), 'import');
    } catch (Throwable) {
        // Notificarea nu trebuie să strice importul
    }
}

/** Emailuri care așteaptă o acțiune (pentru digestul zilnic și dashboard). */
function pending_imports(): array
{
    return db()->query("SELECT * FROM email_imports WHERE status IN ('unmatched','error') ORDER BY id DESC")->fetchAll();
}
