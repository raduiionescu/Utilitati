<?php
/** Servește PDF-ul unei facturi doar utilizatorului autentificat. */
require __DIR__ . '/../src/bootstrap.php';
require_login();

$invoice = find_invoice((int) query('id'));
$path = $invoice && $invoice['pdf_path'] ? pdf_abs_path($invoice['pdf_path']) : null;
if (!$path) {
    http_response_code(404);
    exit('PDF inexistent');
}

$downloadName = slugify($invoice['provider_name']) . '_' . $invoice['period'] . '.pdf';
header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . (query('download') ? 'attachment' : 'inline') . '; filename="' . $downloadName . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
