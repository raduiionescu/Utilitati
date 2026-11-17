-- Import facturi din email

-- O regulă per furnizor: cum recunoaștem emailul și ce etichete folosim la extragerea datelor
ALTER TABLE email_rules
    MODIFY subject_contains VARCHAR(255) NULL,
    ADD COLUMN number_label VARCHAR(255) NULL COMMENT 'Eticheta numărului facturii, variante separate prin |',
    ADD COLUMN amount_label VARCHAR(255) NULL COMMENT 'Eticheta valorii facturii curente',
    ADD COLUMN total_label  VARCHAR(255) NULL COMMENT 'Eticheta totalului de plată (poate include restanțe)',
    ADD COLUMN client_label VARCHAR(255) NULL COMMENT 'Eticheta codului de client',
    ADD COLUMN due_label    VARCHAR(255) NULL COMMENT 'Eticheta datei scadente',
    ADD UNIQUE KEY uq_rules_provider (provider_id);

ALTER TABLE invoices
    ADD COLUMN total_due DECIMAL(10,2) NULL COMMENT 'Total de plată din factură (poate include sold anterior)' AFTER amount,
    ADD COLUMN needs_review TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Importată automat, trebuie verificată' AFTER source;

CREATE TABLE IF NOT EXISTS email_imports (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    message_id   VARCHAR(255) NULL,
    from_addr    VARCHAR(255) NULL COMMENT 'Expeditorul original (după forward)',
    subject      VARCHAR(500) NULL,
    received_at  DATETIME NULL,
    status       VARCHAR(20) NOT NULL COMMENT 'imported / duplicate / unmatched / error / ignored',
    provider_id  INT UNSIGNED NULL,
    invoice_id   INT UNSIGNED NULL,
    details      TEXT NULL COMMENT 'Mesaj de eroare sau ce s-a extras',
    attempts     SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    raw_path     VARCHAR(255) NULL COMMENT 'Emailul original (.eml), relativ la directorul de emailuri',
    source       VARCHAR(20) NOT NULL DEFAULT 'imap' COMMENT 'imap / upload',
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_message_id (message_id),
    INDEX idx_status (status),
    CONSTRAINT fk_imports_provider FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE SET NULL,
    CONSTRAINT fk_imports_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
