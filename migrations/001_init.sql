CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(64)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip           VARCHAR(45) NOT NULL,
    attempted_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip_time (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS providers (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    category    VARCHAR(50)  NOT NULL DEFAULT 'Altele',
    issue_day   TINYINT UNSIGNED NOT NULL COMMENT 'Ziua din lună în care se emite factura (1-31)',
    due_days    SMALLINT UNSIGNED NULL COMMENT 'Câte zile după emitere e scadența (implicit)',
    client_code VARCHAR(100) NULL,
    notes       TEXT NULL,
    active      TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoices (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id    INT UNSIGNED NOT NULL,
    period         CHAR(7) NOT NULL COMMENT 'Luna emiterii, format YYYY-MM',
    invoice_number VARCHAR(100) NULL,
    amount         DECIMAL(10,2) NULL,
    issue_date     DATE NULL,
    due_date       DATE NULL,
    meter_reading  VARCHAR(100) NULL COMMENT 'Index contor',
    paid           TINYINT(1) NOT NULL DEFAULT 0,
    paid_at        DATE NULL,
    pdf_path       VARCHAR(255) NULL COMMENT 'Cale relativă la storage_path',
    pdf_sha256     CHAR(64) NULL,
    source         VARCHAR(20) NOT NULL DEFAULT 'manual' COMMENT 'manual / email / telegram',
    notes          TEXT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_provider_period (provider_id, period),
    INDEX idx_unpaid_due (paid, due_date),
    UNIQUE KEY uq_pdf_sha (pdf_sha256),
    CONSTRAINT fk_invoices_provider FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Luni marcate „nu am factură luna asta” (opresc reminder-ul)
CREATE TABLE IF NOT EXISTS period_skips (
    provider_id INT UNSIGNED NOT NULL,
    period      CHAR(7) NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (provider_id, period),
    CONSTRAINT fk_skips_provider FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications_log (
    id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind     VARCHAR(30) NOT NULL,
    message  TEXT NOT NULL,
    success  TINYINT(1) NOT NULL,
    response TEXT NULL,
    sent_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    name  VARCHAR(64) PRIMARY KEY,
    value TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pregătit pentru etapa de import din email (reguli expeditor/subiect → furnizor)
CREATE TABLE IF NOT EXISTS email_rules (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id      INT UNSIGNED NOT NULL,
    from_contains    VARCHAR(255) NOT NULL,
    subject_contains VARCHAR(255) NULL,
    CONSTRAINT fk_rules_provider FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
