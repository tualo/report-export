delimiter ;

CREATE TABLE IF NOT EXISTS export_datei (
    id INT NOT NULL AUTO_INCREMENT,
    datensatz VARCHAR(64) NOT NULL,
    erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    erstellt_von VARCHAR(255) COLLATE utf8mb4_bin NOT NULL,
    periode CHAR(7) NULL,
    dateiname VARCHAR(255) NOT NULL,
    zeilen INT UNSIGNED NOT NULL,
    positionen INT UNSIGNED NOT NULL,
    inhalt LONGBLOB NOT NULL,
    PRIMARY KEY (id),
    KEY idx_export_datei_benutzer (erstellt_von, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE blg_pos_rechnung
    ADD COLUMN IF NOT EXISTS export_datei INT NULL,
    ADD CONSTRAINT fk_blg_pos_rechnung_export_datei
        FOREIGN KEY IF NOT EXISTS (export_datei) REFERENCES export_datei (id);
