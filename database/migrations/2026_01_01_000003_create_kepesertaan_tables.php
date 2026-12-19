<?php

declare(strict_types=1);

use Database\AbstractMigration;

return new class extends AbstractMigration {
    public function up(PDO $pdo): void
    {
        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS master_badan_usaha (
                id_bu INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                nama_badan_usaha VARCHAR(150) NOT NULL,
                nib VARCHAR(13) NULL DEFAULT NULL,
                npwp VARCHAR(16) NULL DEFAULT NULL,
                alamat TEXT NOT NULL,
                nama_pimpinan VARCHAR(100) NOT NULL,
                email VARCHAR(100) NOT NULL,
                no_hp VARCHAR(20) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_bu_nama (nama_badan_usaha),
                KEY idx_bu_nib (nib),
                KEY idx_bu_npwp (npwp)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS master_sub_unit (
                id_sub INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                id_bu INT UNSIGNED NOT NULL,
                nama_sub_unit VARCHAR(150) NOT NULL,
                kabupaten_kota VARCHAR(100) NULL DEFAULT NULL,
                alamat TEXT NULL DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_sub_bu (id_bu),
                CONSTRAINT fk_sub_unit_bu
                    FOREIGN KEY (id_bu) REFERENCES master_badan_usaha(id_bu)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rekap_pdtt_bu (
                id_rekap INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                id_bu INT UNSIGNED NULL DEFAULT NULL,
                nama_badan_usaha VARCHAR(150) NOT NULL,
                bulan ENUM(
                    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
                ) NOT NULL,
                tahun SMALLINT UNSIGNED NOT NULL,
                jml_pekerja_bpjs INT UNSIGNED NOT NULL DEFAULT 0,
                tagihan_iuran_bpjs DECIMAL(16,2) NOT NULL DEFAULT 0.00,
                iuran_dibayar_bpjs DECIMAL(16,2) NOT NULL DEFAULT 0.00,
                jml_pekerja_bu INT UNSIGNED NOT NULL DEFAULT 0,
                tagihan_iuran_bu DECIMAL(16,2) NOT NULL DEFAULT 0.00,
                iuran_dibayar_bu DECIMAL(16,2) NOT NULL DEFAULT 0.00,
                jml_pekerja_rekonsiliasi INT UNSIGNED NOT NULL DEFAULT 0,
                tagihan_iuran_rekonsiliasi DECIMAL(16,2) NOT NULL DEFAULT 0.00,
                koreksi_tagihan DECIMAL(16,2) NOT NULL DEFAULT 0.00,
                selisih_kurang_lebih DECIMAL(16,2) NOT NULL DEFAULT 0.00,
                disimpan_oleh INT UNSIGNED NULL DEFAULT NULL,
                waktu_simpan TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_rekap_pdtt_periode (nama_badan_usaha, bulan, tahun),
                KEY idx_rekap_pdtt_tahun_bu (tahun, nama_badan_usaha),
                KEY idx_rekap_pdtt_id_bu (id_bu),
                CONSTRAINT fk_pdtt_bu
                    FOREIGN KEY (id_bu) REFERENCES master_badan_usaha(id_bu)
                    ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT fk_pdtt_user
                    FOREIGN KEY (disimpan_oleh) REFERENCES users(id)
                    ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    public function down(PDO $pdo): void
    {
        $this->dropTableIfExists($pdo, 'rekap_pdtt_bu');
        $this->dropTableIfExists($pdo, 'master_sub_unit');
        $this->dropTableIfExists($pdo, 'master_badan_usaha');
    }
};
