<?php

declare(strict_types=1);

use Database\AbstractMigration;

return new class extends AbstractMigration {
    public function up(PDO $pdo): void
    {
        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rk_penunjang (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                jenis ENUM('APOTEK', 'LAB', 'OPTIK') NOT NULL,
                tahun SMALLINT UNSIGNED NOT NULL,
                kode_faskes VARCHAR(40) NOT NULL,
                nama_faskes VARCHAR(200) NOT NULL,
                kab_kota VARCHAR(120) NOT NULL DEFAULT '',
                alamat VARCHAR(255) NULL DEFAULT NULL,
                kecamatan VARCHAR(120) NULL DEFAULT NULL,
                kelurahan VARCHAR(120) NULL DEFAULT NULL,
                berkas_status ENUM('BELUM', 'LENGKAP', 'TIDAK_LENGKAP') NOT NULL DEFAULT 'BELUM',
                self_assessment VARCHAR(60) NOT NULL DEFAULT '',
                tgl_rekredensialing DATE NULL DEFAULT NULL,
                rekred_berkas_status ENUM('BELUM', 'LENGKAP', 'TIDAK_LENGKAP') NOT NULL DEFAULT 'BELUM',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_rk_penunjang_jkt (jenis, kode_faskes, tahun),
                KEY idx_rk_penunjang_tahun_jenis (tahun, jenis, kab_kota),
                KEY idx_rk_penunjang_status (tahun, jenis, berkas_status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rk_penunjang_nilai (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                penunjang_id INT UNSIGNED NOT NULL,
                item_key VARCHAR(40) NOT NULL,
                status ENUM('ADA', 'TIDAK_ADA') NULL DEFAULT NULL,
                tanggal DATE NULL DEFAULT NULL,
                catatan VARCHAR(255) NULL DEFAULT NULL,
                UNIQUE KEY uq_rpn_pi (penunjang_id, item_key),
                CONSTRAINT fk_rpn_p
                    FOREIGN KEY (penunjang_id) REFERENCES rk_penunjang(id)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rk_penunjang_berkas (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                penunjang_id INT UNSIGNED NOT NULL,
                jenis ENUM('APOTEK', 'LAB', 'OPTIK') NOT NULL,
                item_key VARCHAR(40) NOT NULL,
                nama_asli VARCHAR(255) NOT NULL,
                nama_simpan VARCHAR(255) NOT NULL,
                mime_type VARCHAR(120) NOT NULL,
                ukuran BIGINT UNSIGNED NOT NULL DEFAULT 0,
                uploaded_by INT UNSIGNED NULL DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_rpb_simpan (nama_simpan),
                KEY idx_rpb_p (penunjang_id, item_key),
                KEY idx_rpb_user (uploaded_by),
                CONSTRAINT fk_rpb_p
                    FOREIGN KEY (penunjang_id) REFERENCES rk_penunjang(id)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT fk_rpb_user
                    FOREIGN KEY (uploaded_by) REFERENCES users(id)
                    ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    public function down(PDO $pdo): void
    {
        $this->dropTableIfExists($pdo, 'rk_penunjang_berkas');
        $this->dropTableIfExists($pdo, 'rk_penunjang_nilai');
        $this->dropTableIfExists($pdo, 'rk_penunjang');
    }
};
