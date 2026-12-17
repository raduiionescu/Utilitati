<?php
declare(strict_types=1);

/**
 * Emailuri de test construite după modelul real Hidroelectrica (date fictive).
 */

function fixture_pdf(string $marker = 'A'): string
{
    return "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n% test {$marker}\ntrailer<<>>\n%%EOF\n";
}

const FIXTURE_HTML_BODY = <<<'HTML'
<html><body>
<p>Stimate Client,</p>
<p>Vă informăm că s-a emis factura pentru serviciile de furnizare energie electrică de către S.P.E.E.H Hidroelectrica S.A. Factura cuprinde următoarele informații:</p>
<p>Cod client: 1234567890<br>
Număr factură: FX-26100000001<br>
Valoare factură curentă: 293,59 lei<br>
Total de plată: 530,31 lei</p>
<p>iHidro, aplicația mobilă Hidroelectrica, disponibilă 24/7&nbsp;...</p>
<p>Cu stimă,<br>Echipa Hidroelectrica</p>
</body></html>
HTML;

/** Forward automat Gmail (filtru): From original păstrat + X-Forwarded-For. */
function fixture_auto_forward(string $forwarder = 'eu@gmail.com', string $pdfMarker = 'A', string $number = 'FX-26100000001'): string
{
    $html = str_replace('FX-26100000001', $number, FIXTURE_HTML_BODY);
    $qp = quoted_printable_encode($html);
    $pdf = chunk_split(base64_encode(fixture_pdf($pdfMarker)), 76, "\r\n");
    $subject = '=?UTF-8?B?' . base64_encode("Factura Hidroelectrica {$number} a fost generata") . '?=';
    return <<<EML
Return-Path: <{$forwarder}>
X-Forwarded-For: {$forwarder} facturi@exemplu.ro
X-Forwarded-To: facturi@exemplu.ro
From: Hidroelectrica <crm@hidroelectrica.ro>
To: {$forwarder}
Subject: {$subject}
Date: Mon, 16 Nov 2026 05:45:00 +0200
Message-ID: <{$number}@hidroelectrica.ro>
MIME-Version: 1.0
Content-Type: multipart/mixed; boundary="MIXED"

--MIXED
Content-Type: multipart/alternative; boundary="ALT"

--ALT
Content-Type: text/html; charset=UTF-8
Content-Transfer-Encoding: quoted-printable

{$qp}
--ALT--

--MIXED
Content-Type: application/octet-stream; name="{$number}.PDF"
Content-Disposition: attachment; filename="{$number}.PDF"
Content-Transfer-Encoding: base64

{$pdf}
--MIXED--

EML;
}

/** Forward manual din Gmail: From = utilizatorul, blocul „Forwarded message” în corp. */
function fixture_manual_forward(string $forwarder = 'eu@gmail.com', string $pdfMarker = 'B', string $number = 'FX-26100000002', string $messageId = 'manual-1@mail.gmail.com'): string
{
    $text = "---------- Forwarded message ---------\nFrom: Hidroelectrica <crm@hidroelectrica.ro>\n"
        . "Date: Mon, Nov 16, 2026 at 5:45 AM\nSubject: Factura Hidroelectrica {$number} a fost generata\nTo: <{$forwarder}>\n\n"
        . "Stimate Client,\n\nCod client: 1234567890\nNumăr factură: {$number}\nValoare factură curentă: 1.205,10 lei\nTotal de plată: 1.205,10 lei\n";
    $b64 = chunk_split(base64_encode($text), 76, "\r\n");
    $pdf = chunk_split(base64_encode(fixture_pdf($pdfMarker)), 76, "\r\n");
    return <<<EML
From: Eu <{$forwarder}>
To: facturi@exemplu.ro
Subject: Fwd: Factura Hidroelectrica {$number} a fost generata
Date: Tue, 17 Nov 2026 09:00:00 +0200
Message-ID: <{$messageId}>
MIME-Version: 1.0
Content-Type: multipart/mixed; boundary=b1

--b1
Content-Type: text/plain; charset="UTF-8"
Content-Transfer-Encoding: base64

{$b64}
--b1
Content-Type: application/pdf; name*=UTF-8''FX%2D26100000002.PDF
Content-Disposition: attachment; filename*=UTF-8''FX%2D26100000002.PDF
Content-Transfer-Encoding: base64

{$pdf}
--b1--
EML;
}

/** Email de la un expeditor necunoscut, cu PDF. */
function fixture_unknown_sender(): string
{
    $pdf = chunk_split(base64_encode(fixture_pdf('C')), 76, "\r\n");
    return <<<EML
X-Forwarded-For: eu@gmail.com facturi@exemplu.ro
From: Furnizor Nou <facturi@furnizor-nou.ro>
Subject: Factura dvs. din noiembrie
Date: Mon, 16 Nov 2026 10:00:00 +0200
Message-ID: <nou-1@furnizor-nou.ro>
MIME-Version: 1.0
Content-Type: multipart/mixed; boundary="X"

--X
Content-Type: text/plain; charset=ISO-8859-2
Content-Transfer-Encoding: quoted-printable

Total factur=E3: 99,00 lei
--X
Content-Type: application/pdf
Content-Disposition: attachment; filename="factura.pdf"
Content-Transfer-Encoding: base64

{$pdf}
--X--
EML;
}

/** Newsletter fără PDF de la același expeditor. */
function fixture_newsletter(): string
{
    return <<<EML
X-Forwarded-For: eu@gmail.com facturi@exemplu.ro
From: Hidroelectrica <crm@hidroelectrica.ro>
Subject: Factura electronica - noutati
Date: Mon, 16 Nov 2026 10:00:00 +0200
Message-ID: <news-1@hidroelectrica.ro>
Content-Type: text/plain; charset=UTF-8

Descarcă aplicația iHidro!
EML;
}

/** Email trimis direct pe adresa de facturi de un străin (nu e forward de la tine). */
function fixture_stranger(): string
{
    return str_replace(["X-Forwarded-For: eu@gmail.com facturi@exemplu.ro\n", 'Return-Path: <eu@gmail.com>'], ['', 'Return-Path: <spam@rau.ro>'], fixture_auto_forward('eu@gmail.com', 'S', 'FX-999'));
}

/** Model ENGIE (date fictive): etichetă și valoare pe rânduri separate, HTML „binary”, sumă cu punct zecimal. */
function fixture_engie(): string
{
    $pdf = chunk_split(base64_encode(fixture_pdf('E')), 76, "\r\n");
    $subject = '=?utf-8?B?' . base64_encode('Factura ENGIE a fost emisa') . '?=';
    return <<<EML
X-Forwarded-For: eu@gmail.com facturi@exemplu.ro
From: ENGIE Romania<info@engie.ro>
To:  <eu@gmail.com>
Subject: {$subject}
Date: Wed, 28 Oct 2026 19:51:58 +0200
Message-ID: <engie-1@engie.ro>
MIME-Version: 1.0
Content-Type:multipart/mixed;
	boundary="----=_Part_1"

------=_Part_1
Content-Type: text/html; charset=UTF-8
Content-Transfer-Encoding: binary

<table><tr><td><p>Factura ta de energie a fost emisă şi o găseşti ataşat.</p></td></tr>
<tr><td><span>Cod client</span></td></tr><tr><td><b>100000000001</b></td></tr>
<tr><td><span>Număr factură</span></td></tr><tr><td><b>10900000001</b></td></tr>
<tr><td><span>Emisă la</span></td></tr><tr><td><b>27.10.2026</b></td></tr>
<tr><td><span>Total de plată</span></td></tr><tr><td><b>50.20 lei</b></td></tr>
<tr><td><span>Data scadentă</span></td></tr><tr><td><b>26.11.2026</b></td></tr></table>
------=_Part_1
Content-Type: application/pdf; charset=binary;
	name="10900000001.pdf"
Content-Disposition: attachment;
	filename="10900000001.pdf"
Content-Transfer-Encoding: base64

{$pdf}
------=_Part_1--
EML;
}

/** Model PPC (date fictive): „[lei]” după etichetă, sumă pe rândul următor, restanțe. */
function fixture_ppc(): string
{
    $html = <<<'HTML'
<table><tr><td>Codul de plată</td></tr><tr><td><b>100000001</b></td></tr>
<tr><td>ID factură 93000000001</td></tr><tr><td>din 06.11.2026</td></tr></table>
<p>Aceasta este cea mai nouă factură digitală pentru locul de consum din Strada Exemplu, nr. 1.</p>
<table><tr><td>Energie activă facturată [kWh]</td></tr><tr><td>60</td></tr>
<tr><td>Total de plată:</td></tr><tr><td>76,92 lei</td></tr>
<tr><td>Termen de plată: </td></tr><tr><td>23.11.2026</td></tr>
<tr><td>Valoare factură curentă [lei]</td></tr><tr><td>59,39</td></tr>
<tr><td>Perioada de facturare</td></tr><tr><td>01.10.2026</td></tr><tr><td>27.10.2026</td></tr></table>
<p>Facturi restante în valoare de 17.53 lei</p>
HTML;
    $qp = quoted_printable_encode($html);
    $pdf = chunk_split(base64_encode(fixture_pdf('P')), 76, "\r\n");
    return <<<EML
X-Forwarded-For: eu@gmail.com facturi@exemplu.ro
From: PPC <notificari-noreply@ppcgroup.com>
Subject: Factura ta PPC e aici
Date: Sun, 8 Nov 2026 06:11:30 +0000
Message-ID: <ppc-1@amazonses.com>
MIME-Version: 1.0
Content-Type: multipart/mixed; boundary="P1"

--P1
Content-Type: text/html; charset=UTF-8
Content-Transfer-Encoding: quoted-printable

{$qp}
--P1
Content-Type: application/pdf; name="93000000001.pdf"
Content-Disposition: attachment; filename="93000000001.pdf"
Content-Transfer-Encoding: base64

{$pdf}
--P1--
EML;
}

/** Model PPC gaz (date fictive): copie ascunsă a etichetei (font-size:0) lipită de eticheta reală. */
function fixture_ppc_gas(): string
{
    $html = <<<'HTML'
<table><tr><td>Codul de plată</td></tr><tr><td><b>200000002</b></td></tr>
<tr><td>ID factură 92500000002</td></tr><tr><td>din 02.12.2026</td></tr></table>
<p>Aceasta este cea mai recentă factură digitală a ta pentru locul de consum din Strada Exemplu, nr. 2.</p>
<div><span style="font-size:13px;">Total de plată:</span></div><div><span style="font-size:36px;font-weight:bold;">132,69 lei</span></div>
<div><span style="font-size:13px;">Termen de plată: </span></div><div>17.12.2026</div>
<div style="font-size:0"><span style="font-size:13px;">Valoare factură curentă [lei] </span><span style="font-family:Arial;font-size:0px;line-height:3px;">Valoare factura curenta [lei]</span></div>
<div><span style="font-size:36px;font-weight:bold;">132,69</span></div>
<div>Perioada de facturare </div><div>01.08.2026</div><div>07.10.2026</div>
HTML;
    $qp = quoted_printable_encode($html);
    return <<<EML
From: PPC <notificari-noreply@ppcgroup.com>
Subject: Factura ta PPC e aici
Date: Wed, 2 Dec 2026 06:11:30 +0000
Message-ID: <ppc-gas-1@amazonses.com>
MIME-Version: 1.0
Content-Type: text/html; charset=UTF-8
Content-Transfer-Encoding: quoted-printable

{$qp}
EML;
}
