<?php
declare(strict_types=1);

/**
 * Parser MIME minimal, fără dependențe: suficient pentru emailuri cu facturi
 * (text/HTML + atașamente PDF, multipart imbricat, base64 / quoted-printable).
 *
 * Returnează:
 *   headers     => ['from' => [...], 'subject' => [...], ...] (chei lowercase, valori decodate)
 *   text        => corpul text/plain (UTF-8)
 *   html        => corpul text/html (UTF-8)
 *   attachments => [['filename' => ..., 'content_type' => ..., 'data' => bytes], ...]
 */
function mime_parse(string $raw): array
{
    $result = ['headers' => [], 'text' => '', 'html' => '', 'attachments' => []];
    $raw = str_replace(["\r\n", "\r"], "\n", $raw);
    [$headerBlock, $body] = mime_split_head_body($raw);
    $result['headers'] = mime_parse_headers($headerBlock);
    mime_walk_part($result['headers'], $body, $result, 0);
    return $result;
}

function mime_split_head_body(string $raw): array
{
    $pos = strpos($raw, "\n\n");
    if ($pos === false) {
        return [$raw, ''];
    }
    return [substr($raw, 0, $pos), substr($raw, $pos + 2)];
}

/** Headere desfăcute (unfold) și decodate (RFC 2047). Cheile sunt lowercase. */
function mime_parse_headers(string $block): array
{
    $block = preg_replace("/\n[ \t]+/", ' ', $block) ?? $block;
    $headers = [];
    foreach (explode("\n", $block) as $line) {
        if (!str_contains($line, ':')) {
            continue;
        }
        [$name, $value] = explode(':', $line, 2);
        $headers[strtolower(trim($name))][] = mime_decode_header(trim($value));
    }
    return $headers;
}

function mime_header(array $headers, string $name, string $default = ''): string
{
    return $headers[strtolower($name)][0] ?? $default;
}

function mime_decode_header(string $value): string
{
    if (!str_contains($value, '=?')) {
        return $value;
    }
    $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
    if ($decoded === false || $decoded === '') {
        $decoded = mb_decode_mimeheader($value);
    }
    return $decoded;
}

/**
 * Desface un header de tip „valoare; param=x; param2="y"”.
 * Suportă și RFC 2231 (filename*=utf-8''nume%20fisier.pdf, filename*0=...).
 */
function mime_header_params(string $header): array
{
    $parts = explode(';', $header, 2);
    $value = strtolower(trim($parts[0]));
    $params = [];
    $continuations = [];
    if (isset($parts[1]) && preg_match_all('/([\w\-\*]+)\s*=\s*("(?:[^"\\\\]|\\\\.)*"|[^;]*)/', $parts[1], $m, PREG_SET_ORDER)) {
        foreach ($m as [, $key, $val]) {
            $key = strtolower($key);
            $val = trim($val);
            if (str_starts_with($val, '"')) {
                $val = stripcslashes(substr($val, 1, -1));
            }
            if (preg_match('/^(.+?)\*(\d+)\*?$/', $key, $c)) {
                $continuations[$c[1]][(int) $c[2]] = [$val, str_ends_with($key, '*')];
                continue;
            }
            if (str_ends_with($key, '*')) {
                $params[rtrim($key, '*')] = mime_decode_rfc2231($val, true);
                continue;
            }
            $params[$key] = mime_decode_header($val);
        }
    }
    foreach ($continuations as $key => $pieces) {
        ksort($pieces);
        $joined = '';
        foreach ($pieces as [$piece]) {
            $joined .= $piece;
        }
        $params[$key] = mime_decode_rfc2231($joined, reset($pieces)[1]);
    }
    return [$value, $params];
}

function mime_decode_rfc2231(string $val, bool $encoded): string
{
    if (!$encoded) {
        return $val;
    }
    if (preg_match("/^([\w\-]*)'[\w\-]*'(.*)$/", $val, $m)) {
        $charset = $m[1] ?: 'UTF-8';
        return mime_to_utf8(rawurldecode($m[2]), $charset);
    }
    return rawurldecode($val);
}

function mime_to_utf8(string $s, string $charset): string
{
    $charset = strtoupper(trim($charset)) ?: 'UTF-8';
    if ($charset === 'UTF-8' || $charset === 'US-ASCII') {
        return $s;
    }
    $converted = @mb_convert_encoding($s, 'UTF-8', $charset);
    if ($converted === false) {
        $converted = @iconv($charset, 'UTF-8//TRANSLIT', $s);
    }
    return $converted === false ? $s : $converted;
}

function mime_decode_body(string $body, string $encoding): string
{
    return match (strtolower(trim($encoding))) {
        'base64'           => (string) base64_decode(preg_replace('/[^A-Za-z0-9+\/=]/', '', $body) ?? '', false),
        'quoted-printable' => quoted_printable_decode($body),
        default            => $body,
    };
}

function mime_walk_part(array $headers, string $body, array &$result, int $depth): void
{
    if ($depth > 10) {
        return;
    }
    [$type, $ctParams] = mime_header_params(mime_header($headers, 'content-type', 'text/plain'));
    [$disposition, $dispParams] = mime_header_params(mime_header($headers, 'content-disposition'));

    if (str_starts_with($type, 'multipart/') && !empty($ctParams['boundary'])) {
        foreach (mime_split_multipart($body, $ctParams['boundary']) as $part) {
            [$ph, $pb] = mime_split_head_body($part);
            mime_walk_part(mime_parse_headers($ph), $pb, $result, $depth + 1);
        }
        return;
    }

    $data = mime_decode_body($body, mime_header($headers, 'content-transfer-encoding', '7bit'));

    if ($type === 'message/rfc822') {
        [$ph, $pb] = mime_split_head_body(str_replace(["\r\n", "\r"], "\n", $data));
        mime_walk_part(mime_parse_headers($ph), $pb, $result, $depth + 1);
        return;
    }

    $filename = $dispParams['filename'] ?? $ctParams['name'] ?? '';
    $isAttachment = $disposition === 'attachment' || $filename !== '' || !str_starts_with($type, 'text/');

    if ($isAttachment) {
        $result['attachments'][] = [
            'filename'     => $filename,
            'content_type' => $type,
            'data'         => $data,
        ];
        return;
    }

    $text = mime_to_utf8($data, $ctParams['charset'] ?? 'UTF-8');
    if ($type === 'text/html') {
        $result['html'] .= $text;
    } else {
        $result['text'] .= ($result['text'] === '' ? '' : "\n") . $text;
    }
}

function mime_split_multipart(string $body, string $boundary): array
{
    $parts = [];
    $delimiter = '--' . $boundary;
    $chunks = explode("\n" . $delimiter, "\n" . $body);
    array_shift($chunks); // preambulul
    foreach ($chunks as $chunk) {
        if (str_starts_with($chunk, '--')) {
            break; // delimitatorul de final
        }
        // restul liniei delimitatorului (spații) + newline
        $nl = strpos($chunk, "\n");
        $parts[] = $nl === false ? '' : substr($chunk, $nl + 1);
    }
    return $parts;
}

/** HTML → text simplu, păstrând rândurile (pentru extragerea „Etichetă: valoare”). */
function html_to_text(string $html): string
{
    $html = preg_replace('#<(script|style|head)\b.*?</\1>#is', '', $html) ?? $html;
    // Text ascuns (font-size:0, display:none) – unele emailuri repetă etichetele fără diacritice,
    // invizibil, iar copia ar ajunge lipită de eticheta reală. Eliminăm doar elementele fără
    // alte etichete în interior, ca să nu ștergem conținut vizibil dintr-un container.
    $html = preg_replace(
        '#<([a-z][a-z0-9]*)\b[^>]*\bstyle\s*=\s*["\'][^"\']*(?:font-size\s*:\s*0(?:\.0+)?(?:px|pt|em|rem|%)?\s*(?:;|["\'])|display\s*:\s*none|visibility\s*:\s*hidden)[^>]*>[^<]*</\1\s*>#i',
        '',
        $html
    ) ?? $html;
    $html = preg_replace('#<br\s*/?>|</(p|div|tr|li|h\d|table)>#i', "\n", $html) ?? $html;
    $html = preg_replace('#</t[dh]>#i', ' ', $html) ?? $html;
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = str_replace("\u{00A0}", ' ', $text);
    $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
    $text = preg_replace("/\n\s*\n+/", "\n", $text) ?? $text;
    return trim($text);
}

/** „Hidroelectrica <crm@hidroelectrica.ro>” → „crm@hidroelectrica.ro” */
function email_address(string $header): string
{
    if (preg_match('/<([^>]+)>/', $header, $m)) {
        return strtolower(trim($m[1]));
    }
    if (preg_match('/[\w.+\-]+@[\w\-]+(\.[\w\-]+)+/', $header, $m)) {
        return strtolower($m[0]);
    }
    return strtolower(trim($header));
}
