<?php

declare(strict_types=1);

use Database\AbstractMigration;

return new class extends AbstractMigration {
    public function up(PDO $pdo): void
    {
        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS officers (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                nama VARCHAR(120) NOT NULL,
                jabatan VARCHAR(120) NOT NULL DEFAULT '',
                target VARCHAR(60) NOT NULL DEFAULT '',
                sort_order INT NOT NULL DEFAULT 0,
                aktif TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_officers_nama (nama),
                KEY idx_officers_aktif_sort (aktif, sort_order, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS pkp_rekap_bu (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                officer_id INT UNSIGNED NOT NULL,
                tahun SMALLINT UNSIGNED NOT NULL,
                bulan TINYINT UNSIGNED NOT NULL,
                iuran_bu DECIMAL(16,2) NOT NULL DEFAULT 0.00,
                m1 INT UNSIGNED NOT NULL DEFAULT 0,
                m2 INT UNSIGNED NOT NULL DEFAULT 0,
                m3 INT UNSIGNED NOT NULL DEFAULT 0,
                m4 INT UNSIGNED NOT NULL DEFAULT 0,
                m5 INT UNSIGNED NOT NULL DEFAULT 0,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_pkp_rekap_bu_periode (officer_id, tahun, bulan),
                KEY idx_pkp_rekap_bu_ym (tahun, bulan),
                CONSTRAINT fk_pkp_rekap_bu_officer
                    FOREIGN KEY (officer_id) REFERENCES officers(id)
                    ON DELETE RESTRICT ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rekap_pn (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                tahun SMALLINT UNSIGNED NOT NULL,
                bulan TINYINT UNSIGNED NOT NULL,
                penerimaan_lalu DECIMAL(16,2) NOT NULL DEFAULT 0.00,
                data_peserta INT UNSIGNED NOT NULL DEFAULT 0,
                m1 INT UNSIGNED NOT NULL DEFAULT 0,
                m2 INT UNSIGNED NOT NULL DEFAULT 0,
                m3 INT UNSIGNED NOT NULL DEFAULT 0,
                m4 INT UNSIGNED NOT NULL DEFAULT 0,
                m5 INT UNSIGNED NOT NULL DEFAULT 0,
                penerimaan_ini DECIMAL(16,2) NOT NULL DEFAULT 0.00,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_rekap_pn_periode (tahun, bulan)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS participants (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                module_key ENUM('siblast', 'autodebit', 'rehab') NOT NULL,
                import_key CHAR(64) NOT NULL,
                nama_bu VARCHAR(190) NOT NULL DEFAULT '',
                noka VARCHAR(50) NOT NULL DEFAULT '',
                nama_peserta VARCHAR(190) NOT NULL DEFAULT '',
                kode_va VARCHAR(80) NOT NULL DEFAULT '',
                nohp VARCHAR(40) NOT NULL DEFAULT '',
                email VARCHAR(190) NOT NULL DEFAULT '',
                nilai_tagihan DECIMAL(16,2) NOT NULL DEFAULT 0.00,
                status_pesan ENUM('Belum Dikirim', 'Terkirim') NOT NULL DEFAULT 'Belum Dikirim',
                status_pembayaran ENUM('Belum Lunas', 'Lunas') NOT NULL DEFAULT 'Belum Lunas',
                created_by INT UNSIGNED NULL DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_module_import (module_key, import_key),
                KEY idx_module_status (module_key, status_pesan, status_pembayaran),
                KEY idx_lunas_module (status_pembayaran, module_key, updated_at),
                KEY idx_nama (nama_peserta),
                KEY idx_noka (noka),
                CONSTRAINT fk_participants_user
                    FOREIGN KEY (created_by) REFERENCES users(id)
                    ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS message_templates (
                module_key ENUM('siblast', 'autodebit', 'rehab') NOT NULL PRIMARY KEY,
                body MEDIUMTEXT NOT NULL,
                updated_by INT UNSIGNED NULL DEFAULT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_msg_tpl_user
                    FOREIGN KEY (updated_by) REFERENCES users(id)
                    ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS message_log (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                participant_id BIGINT UNSIGNED NOT NULL,
                module_key ENUM('siblast', 'autodebit', 'rehab') NOT NULL,
                channel ENUM('whatsapp', 'email') NOT NULL,
                officer_id INT UNSIGNED NULL DEFAULT NULL,
                sent_by INT UNSIGNED NULL DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_log_module_date (module_key, created_at),
                KEY idx_log_participant (participant_id),
                KEY idx_log_officer (officer_id),
                CONSTRAINT fk_log_participant
                    FOREIGN KEY (participant_id) REFERENCES participants(id)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT fk_log_officer
                    FOREIGN KEY (officer_id) REFERENCES officers(id)
                    ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT fk_log_sent_by
                    FOREIGN KEY (sent_by) REFERENCES users(id)
                    ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    public function down(PDO $pdo): void
    {
        $this->dropTableIfExists($pdo, 'message_log');
        $this->dropTableIfExists($pdo, 'message_templates');
        $this->dropTableIfExists($pdo, 'participants');
        $this->dropTableIfExists($pdo, 'rekap_pn');
        $this->dropTableIfExists($pdo, 'pkp_rekap_bu');
        $this->dropTableIfExists($pdo, 'officers');
    }
};
