<?php
/**
 * Teste fără dependențe: php tests/run.php
 * Testează parserul MIME și extragerea datelor (nu au nevoie de baza de date).
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
$GLOBALS['app_config'] = ['timezone' => 'Europe/Bucharest'];
require APP_ROOT . '/src/helpers.php';
require APP_ROOT . '/src/mime.php';
require APP_ROOT . '/src/email_import.php';
require __DIR__ . '/fixtures.php';

$failures = 0;
$count = 0;
function check(string $name, mixed $actual, mixed $expected): void
{
    global $failures, $count;
    $count++;
    if ($actual !== $expected) {
        $failures++;
        echo "✗ {$name}\n    așteptat: " . var_export($expected, true) . "\n    obținut:  " . var_export($actual, true) . "\n";
    }
}

// --- Forward automat Hidroelectrica
$m = mime_parse(fixture_auto_forward());
$text = trim($m['text'] . "\n" . html_to_text($m['html']));
check('subiect decodat', mime_header($m['headers'], 'subject'), 'Factura Hidroelectrica FX-26100000001 a fost generata');
check('expeditor', email_address(mime_header($m['headers'], 'from')), 'crm@hidroelectrica.ro');
check('un atașament', count($m['attachments']), 1);
check('nume atașament', $m['attachments'][0]['filename'], 'FX-26100000001.PDF');
check('PDF recunoscut deși e octet-stream', first_pdf_attachment($m['attachments'])['data'] ?? null, fixture_pdf('A'));
check('nu e forward manual', detect_manual_forward($text), null);

$rule = PROVIDER_PRESETS['hidroelectrica'];
$f = extract_invoice_fields($text, $rule);
check('număr factură', $f['invoice_number'], 'FX-26100000001');
check('valoare curentă', $f['amount'], '293.59');
check('total de plată', $f['total_due'], '530.31');
check('cod client', $f['client_code'], '1234567890');
check('fără scadență în email', $f['due_date'], null);

// Fără regulă: etichetele implicite trebuie să dea același rezultat
check('etichete implicite: sumă', extract_invoice_fields($text, null)['amount'], '293.59');

// --- Forward manual
$m = mime_parse(fixture_manual_forward());
$text = trim($m['text'] . "\n" . html_to_text($m['html']));
check('forward manual detectat', detect_manual_forward($text), ['from' => 'crm@hidroelectrica.ro', 'subject' => 'Factura Hidroelectrica FX-26100000002 a fost generata']);
check('RFC 2231 filename', $m['attachments'][0]['filename'] ?? null, 'FX-26100000002.PDF');
$f = extract_invoice_fields($text, $rule);
check('sumă cu separator de mii', $f['amount'], '1205.10');
check('număr din forward manual', $f['invoice_number'], 'FX-26100000002');

// --- Charset non-UTF-8
$m = mime_parse(fixture_unknown_sender());
check('ISO-8859-2 convertit', trim($m['text']), 'Total factură: 99,00 lei');
check('sumă din ISO-8859-2', extract_invoice_fields($m['text'], null)['amount'], '99.00');

// --- Extragere: variante de format
check('etichetă fără diacritice în email', extract_label_value("Valoare factura curenta: 10,50 lei", 'Valoare factură curentă'), '10,50 lei');
check('valoare pe rândul următor', extract_label_value("Total de plată:\n  45,00 lei", 'Total de plată'), '45,00 lei');
check('dată scadentă', extract_date_from('până la 02.12.2026 inclusiv'), '2026-12-02');
check('dată invalidă', extract_date_from('31.02.2026'), null);
check('sumă cu spațiu la mii', extract_amount_from('1 234,56 lei'), '1234.56');
check('sumă cu punct zecimal', extract_amount_from('Total: 87.30 RON'), '87.30');

// --- ENGIE: valori pe rândul de după etichetă, dată de emitere și scadență în email
$m = mime_parse(fixture_engie());
$text = trim($m['text'] . "\n" . html_to_text($m['html']));
$f = extract_invoice_fields($text, PROVIDER_PRESETS['engie']);
check('engie: subiect', mime_header($m['headers'], 'subject'), 'Factura ENGIE a fost emisa');
check('engie: PDF', first_pdf_attachment($m['attachments'])['filename'] ?? null, '10900000001.pdf');
check('engie: număr', $f['invoice_number'], '10900000001');
check('engie: sumă cu punct', $f['amount'], '50.20');
check('engie: cod client', $f['client_code'], '100000000001');
check('engie: scadență', $f['due_date'], '2026-11-26');
check('engie: emisă la', $f['issue_date'], '2026-10-27');

// --- PPC: „[lei]” după etichetă, data emiterii după „din”, restanțe
$m = mime_parse(fixture_ppc());
$text = trim($m['text'] . "\n" . html_to_text($m['html']));
$f = extract_invoice_fields($text, PROVIDER_PRESETS['ppc']);
check('ppc: număr', $f['invoice_number'], '93000000001');
check('ppc: valoare curentă', $f['amount'], '59.39');
check('ppc: total de plată', $f['total_due'], '76.92');
check('ppc: cod plată', $f['client_code'], '100000001');
check('ppc: scadență', $f['due_date'], '2026-11-23');
check('ppc: emisă', $f['issue_date'], '2026-11-06');

// --- Headere
[$type, $params] = mime_header_params('application/pdf; name="a; b.pdf"; charset=utf-8');
check('parametru între ghilimele cu ;', $params['name'], 'a; b.pdf');
check('adresă simplă', email_address('crm@hidroelectrica.ro'), 'crm@hidroelectrica.ro');

echo $failures ? "\n{$failures}/{$count} teste au eșuat.\n" : "✓ Toate cele {$count} teste au trecut.\n";
exit($failures ? 1 : 0);
