-- Loc de consum (ex. „Acasă”, „Adela Studio”) și eticheta datei de emitere în email
ALTER TABLE providers
    ADD COLUMN location VARCHAR(100) NULL COMMENT 'Loc de consum' AFTER name;

ALTER TABLE email_rules
    ADD COLUMN issue_label VARCHAR(255) NULL COMMENT 'Eticheta datei de emitere' AFTER due_label;
