<?php
/**
 * Copiază acest fișier în config.php și completează valorile.
 * config.php NU se pune în git (e în .gitignore).
 */
return [
    // URL-ul public al aplicației, fără slash la final (folosit în mesajele Telegram)
    'app_url' => 'https://facturi.domeniul-tau.ro',

    'timezone' => 'Europe/Bucharest',

    // Baza de date MySQL (cPanel → MySQL Databases)
    'db' => [
        'host'     => 'localhost',
        'name'     => 'cpaneluser_facturi',
        'user'     => 'cpaneluser_facturi',
        'password' => 'schimba-ma',
        'charset'  => 'utf8mb4',
    ],

    // Telegram: tokenul primit de la @BotFather
    'telegram' => [
        'bot_token' => '',
        // Opțional: poți pune chat_id aici sau îl detectezi din pagina Setări
        'chat_id'   => '',
    ],

    // Unde se salvează PDF-urile. Trebuie să fie ÎN AFARA public_html.
    'storage_path' => __DIR__ . '/storage/pdfs',

    // Mărimea maximă a unui PDF încărcat (în MB)
    'max_upload_mb' => 10,

    // Import facturi din email (IMAP). Vezi README → „Import din email”.
    'mail' => [
        'enabled'  => false,
        'host'     => 'localhost',          // pe același server cPanel: localhost (sau mail.domeniul-tau.ro)
        'port'     => 993,
        'flags'    => '/imap/ssl/novalidate-cert',
        'user'     => 'facturi@domeniul-tau.ro',
        'password' => '',
        'processed_folder' => 'Procesate',
        // Se acceptă doar emailuri redirecționate de aceste adrese (Gmail-ul tău).
        // Lasă gol [] ca să accepți orice email (nerecomandat).
        'allowed_forwarders' => ['adresa-ta@gmail.com'],
    ],

    // Unde se păstrează emailurile originale (.eml), pentru reprocesare. În afara public_html.
    'email_storage_path' => __DIR__ . '/storage/emails',

    // Cheie pentru pagina /install.php. Pune un șir lung aleatoriu, iar după instalare
    // golește-l ('') ca să dezactivezi pagina.
    'install_key' => '',
];
