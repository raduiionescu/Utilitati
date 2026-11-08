<?php
declare(strict_types=1);

function storage_root(): string
{
    return rtrim((string) config('storage_path', APP_ROOT . '/storage/pdfs'), '/');
}

/** Cale absolută pentru o cale relativă salvată în DB; null dacă iese din storage. */
function pdf_abs_path(string $relative): ?string
{
    $root = realpath(storage_root());
    $full = realpath(storage_root() . '/' . $relative);
    if ($root === false || $full === false || !str_starts_with($full, $root . DIRECTORY_SEPARATOR)) {
        return null;
    }
    return $full;
}

/**
 * Validează și salvează un PDF încărcat prin formular.
 * Returnează ['path' => relativ, 'sha256' => ...] sau aruncă RuntimeException cu mesaj pentru utilizator.
 */
function store_uploaded_pdf(array $file, string $providerName, string $period): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE  => 'Fișierul depășește limita serverului (upload_max_filesize).',
            UPLOAD_ERR_FORM_SIZE => 'Fișierul e prea mare.',
            UPLOAD_ERR_PARTIAL   => 'Fișierul s-a încărcat doar parțial.',
            UPLOAD_ERR_NO_FILE   => 'Nu ai selectat niciun fișier.',
        ];
        throw new RuntimeException($messages[$file['error'] ?? 0] ?? 'Eroare la încărcarea fișierului.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Fișier invalid.');
    }
    return store_pdf_file($file['tmp_name'], $providerName, $period, true);
}

/**
 * Salvează un PDF existent pe disc (folosit de upload; pe viitor și de importul din email/Telegram).
 */
function store_pdf_file(string $tmpPath, string $providerName, string $period, bool $isUpload = false): array
{
    $maxBytes = (int) config('max_upload_mb', 10) * 1024 * 1024;
    $size = filesize($tmpPath);
    if ($size === false || $size === 0) {
        throw new RuntimeException('Fișierul este gol.');
    }
    if ($size > $maxBytes) {
        throw new RuntimeException('Fișierul depășește ' . config('max_upload_mb', 10) . ' MB.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
    $head = (string) file_get_contents($tmpPath, false, null, 0, 5);
    if ($mime !== 'application/pdf' || $head !== '%PDF-') {
        throw new RuntimeException('Fișierul nu este un PDF valid.');
    }

    $sha = hash_file('sha256', $tmpPath);
    $st = db()->prepare('SELECT id, period FROM invoices WHERE pdf_sha256 = ?');
    $st->execute([$sha]);
    if ($dup = $st->fetch()) {
        throw new RuntimeException('Acest PDF a fost deja încărcat (factura #' . $dup['id'] . ', ' . period_label($dup['period']) . ').');
    }

    [$y, $m] = explode('-', $period);
    $dir = storage_root() . "/{$y}/{$m}";
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Nu pot crea directorul de stocare. Verifică storage_path.');
    }

    $name = slugify($providerName) . "_{$period}_" . bin2hex(random_bytes(4)) . '.pdf';
    $dest = "{$dir}/{$name}";
    $ok = $isUpload ? move_uploaded_file($tmpPath, $dest) : copy($tmpPath, $dest);
    if (!$ok) {
        throw new RuntimeException('Nu am putut salva fișierul.');
    }
    chmod($dest, 0640);

    return ['path' => "{$y}/{$m}/{$name}", 'sha256' => $sha];
}

function delete_pdf(?string $relative): void
{
    if ($relative && ($full = pdf_abs_path($relative))) {
        @unlink($full);
    }
}
