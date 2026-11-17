<?php
declare(strict_types=1);

/** Câte rulări consecutive eșuate (ex. nu se poate conecta) până trimitem alertă pe Telegram. */
const MAIL_FAIL_ALERT_AFTER = 3;
const MAIL_MAX_BYTES = 30 * 1024 * 1024;

function mail_configured(): bool
{
    return (bool) config('mail.enabled', false) && (string) config('mail.user', '') !== '';
}

function imap_server_ref(): string
{
    return sprintf('{%s:%d%s}', config('mail.host', 'localhost'), (int) config('mail.port', 993), config('mail.flags', '/imap/ssl/novalidate-cert'));
}

/** @return resource|IMAP\Connection */
function imap_connect_mailbox(string $folder = 'INBOX')
{
    if (!function_exists('imap_open')) {
        throw new RuntimeException('Extensia PHP „imap” nu este activă (cPanel → Select PHP Version → Extensions).');
    }
    $conn = @imap_open(imap_server_ref() . $folder, (string) config('mail.user'), (string) config('mail.password'), 0, 1);
    if ($conn === false) {
        $last = imap_last_error() ?: '';
        $errors = imap_errors() ?: [];
        imap_alerts();
        $reason = $last ?: (end($errors) ?: 'verifică host, port, utilizator și parolă în config.php');
        throw new RuntimeException('Conectare IMAP eșuată: ' . $reason);
    }
    return $conn;
}

/**
 * Găsește sau creează un folder. Pe cPanel (Dovecot) folderele sunt de obicei „INBOX.Nume”,
 * pe alte servere doar „Nume” — încercăm ambele variante.
 */
function imap_ensure_folder($conn, string $name): string
{
    $ref = imap_server_ref();
    $existing = [];
    $delimiter = '.';
    foreach (imap_getmailboxes($conn, $ref, '*') ?: [] as $box) {
        $existing[] = substr(imap_utf7_decode($box->name) ?: $box->name, strlen($ref));
        $delimiter = $box->delimiter ?: $delimiter;
    }
    $candidates = [$name, 'INBOX' . $delimiter . $name];
    foreach ($candidates as $c) {
        if (in_array($c, $existing, true)) {
            return $c;
        }
    }
    foreach (array_reverse($candidates) as $c) {
        if (@imap_createmailbox($conn, imap_utf7_encode($ref . $c))) {
            @imap_subscribe($conn, imap_utf7_encode($ref . $c));
            return $c;
        }
    }
    imap_errors();
    throw new RuntimeException("Nu pot crea folderul IMAP „{$name}”.");
}

/**
 * Citește emailurile din INBOX, le procesează și le mută:
 *  - în „Procesate” după ce au fost salvate local (orice status, inclusiv eroare de conținut —
 *    se poate reîncerca din aplicație, emailul fiind păstrat pe disc)
 *  - rămân în INBOX doar dacă nici salvarea nu a reușit (ex. baza de date căzută) → reîncercare la rularea următoare
 *
 * Returnează un sumar: ['processed' => n, 'statuses' => [...], 'left' => n].
 */
function import_mailbox(): array
{
    $conn = imap_connect_mailbox();
    $summary = ['processed' => 0, 'statuses' => [], 'left' => 0];
    try {
        $processedFolder = imap_ensure_folder($conn, (string) config('mail.processed_folder', 'Procesate'));
        $uids = imap_search($conn, 'ALL', SE_UID) ?: [];

        foreach ($uids as $uid) {
            $overview = imap_fetch_overview($conn, (string) $uid, FT_UID)[0] ?? null;
            if ($overview && ($overview->size ?? 0) > MAIL_MAX_BYTES) {
                $summary['statuses'][] = 'prea mare';
                imap_mail_move($conn, (string) $uid, $processedFolder, CP_UID);
                continue;
            }
            $raw = imap_fetchheader($conn, $uid, FT_UID) . imap_body($conn, $uid, FT_UID | FT_PEEK);
            try {
                $result = process_email($raw, 'imap');
            } catch (Throwable $ex) {
                $summary['left']++;
                $summary['statuses'][] = 'nesalvat: ' . $ex->getMessage();
                continue;
            }
            $summary['processed']++;
            $summary['statuses'][] = $result['status'];
            imap_setflag_full($conn, (string) $uid, '\\Seen', ST_UID);
            imap_mail_move($conn, (string) $uid, $processedFolder, CP_UID);
        }
        imap_expunge($conn);
    } finally {
        imap_close($conn);
        imap_errors();
        imap_alerts();
    }
    return $summary;
}

/** Rulează importul și ține evidența eșecurilor consecutive (pentru alertă Telegram). */
function run_mail_import(): array
{
    try {
        $summary = import_mailbox();
        $failures = (int) get_setting('mail_fail_count', '0');
        set_setting('mail_fail_count', '0');
        set_setting('mail_last_error', null);
        set_setting('mail_last_run', date('Y-m-d H:i:s'));
        if ($failures >= MAIL_FAIL_ALERT_AFTER) {
            telegram_send('✅ Importul din email funcționează din nou.', 'import');
        }
        if ($summary['left'] > 0) {
            set_setting('mail_last_error', $summary['left'] . ' email(uri) nu au putut fi salvate; rămân în INBOX pentru reîncercare.');
        }
        return ['ok' => true] + $summary;
    } catch (Throwable $ex) {
        $failures = (int) get_setting('mail_fail_count', '0') + 1;
        set_setting('mail_fail_count', (string) $failures);
        set_setting('mail_last_error', $ex->getMessage());
        set_setting('mail_last_run', date('Y-m-d H:i:s'));
        if ($failures === MAIL_FAIL_ALERT_AFTER) {
            telegram_send("⚠️ <b>Importul din email nu funcționează</b> ({$failures} încercări la rând).\nEroare: "
                . htmlspecialchars($ex->getMessage(), ENT_QUOTES, 'UTF-8')
                . "\nPână se rezolvă, dă-mi PDF-urile manual în aplicație.", 'import');
        }
        return ['ok' => false, 'error' => $ex->getMessage()];
    }
}
