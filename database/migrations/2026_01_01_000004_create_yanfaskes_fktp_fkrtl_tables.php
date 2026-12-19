<?php

declare(strict_types=1);

use Database\AbstractMigration;

return new class extends AbstractMigration {
    public function up(PDO $pdo): void
    {
        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rk_faskes (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                kode VARCHAR(20) NOT NULL,
                nama VARCHAR(150) NOT NULL,
                kab_kota VARCHAR(60) NULL DEFAULT NULL,
                kecamatan VARCHAR(60) NULL DEFAULT NULL,
                kelurahan VARCHAR(60) NULL DEFAULT NULL,
                alamat VARCHAR(255) NULL DEFAULT NULL,
                tipe VARCHAR(40) NULL DEFAULT NULL,
                jumlah_peserta INT UNSIGNED NULL DEFAULT NULL,
                status_berkas ENUM('LENGKAP', 'TIDAK LENGKAP', 'BELUM') NOT NULL DEFAULT 'BELUM',
                pengiriman VARCHAR(60) NULL DEFAULT NULL,
                jadwal VARCHAR(60) NULL DEFAULT NULL,
                pic VARCHAR(100) NULL DEFAULT NULL,
                jenis ENUM('FKTP', 'FKRTL') NOT NULL DEFAULT 'FKTP',
                tahun SMALLINT UNSIGNED NOT NULL,
                catatan_rekred TEXT NULL DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_rk_faskes_kode_tahun (kode, tahun),
                KEY idx_rk_faskes_tahun_jenis_status (tahun, jenis, status_berkas),
                KEY idx_rk_faskes_tahun_jenis_kab (tahun, jenis, kab_kota),
                KEY idx_rk_faskes_tipe (tipe)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rk_item (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                kolom_no SMALLINT UNSIGNED NOT NULL,
                kelompok ENUM('DOKUMEN', 'USG', 'ALAT', 'OBAT', 'KOMITMEN') NOT NULL,
                nama VARCHAR(255) NOT NULL,
                header_asli TEXT NULL DEFAULT NULL,
                wajib TINYINT(1) NOT NULL DEFAULT 1,
                UNIQUE KEY uq_rk_item_kolom (kolom_no),
                KEY idx_rk_item_kel_wajib (kelompok, wajib)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rk_faskes_item (
                faskes_id INT UNSIGNED NOT NULL,
                item_id INT UNSIGNED NOT NULL,
                nilai VARCHAR(255) NOT NULL,
                PRIMARY KEY (faskes_id, item_id),
                KEY idx_rk_fi_item_nilai (item_id, nilai(20)),
                CONSTRAINT fk_rk_fi_f
                    FOREIGN KEY (faskes_id) REFERENCES rk_faskes(id)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT fk_rk_fi_i
                    FOREIGN KEY (item_id) REFERENCES rk_item(id)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rk_fkrtl_item (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                urut SMALLINT UNSIGNED NOT NULL,
                bagian CHAR(1) NOT NULL,
                sub VARCHAR(4) NOT NULL DEFAULT '',
                grup VARCHAR(80) NOT NULL DEFAULT '',
                nomor VARCHAR(10) NOT NULL DEFAULT '',
                level TINYINT UNSIGNED NOT NULL DEFAULT 1,
                tipe ENUM('INPUT', 'JUDUL', 'CATATAN') NOT NULL,
                teks TEXT NOT NULL,
                UNIQUE KEY uq_rk_fkrtl_item_urut (urut),
                KEY idx_rk_fkrtl_bagian_tipe (bagian, tipe)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rk_fkrtl_nilai (
                faskes_id INT UNSIGNED NOT NULL,
                item_id INT UNSIGNED NOT NULL,
                nilai ENUM('ADA', 'TIDAK') NOT NULL,
                PRIMARY KEY (faskes_id, item_id),
                KEY idx_rk_fn_item_nilai (item_id, nilai),
                CONSTRAINT fk_rk_fn_f
                    FOREIGN KEY (faskes_id) REFERENCES rk_faskes(id)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT fk_rk_fn_i
                    FOREIGN KEY (item_id) REFERENCES rk_fkrtl_item(id)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rk_fkrtl_layanan (
                faskes_id INT UNSIGNED NOT NULL,
                bagian ENUM('B', 'C', 'D', 'E') NOT NULL,
                PRIMARY KEY (faskes_id, bagian),
                CONSTRAINT fk_rk_fl_f
                    FOREIGN KEY (faskes_id) REFERENCES rk_faskes(id)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rk_fkrtl_profil (
                faskes_id INT UNSIGNED NOT NULL PRIMARY KEY,
                skor_kepatuhan DECIMAL(4,1) NULL DEFAULT NULL,
                tgl_jadwal DATE NULL DEFAULT NULL,
                waktu_jadwal VARCHAR(40) NULL DEFAULT NULL,
                tim_ketua VARCHAR(60) NULL DEFAULT NULL,
                tim_telp VARCHAR(30) NULL DEFAULT NULL,
                tim_anggota VARCHAR(200) NULL DEFAULT NULL,
                diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_rk_fp_f
                    FOREIGN KEY (faskes_id) REFERENCES rk_faskes(id)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS rk_berkas (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                faskes_id INT UNSIGNED NOT NULL,
                jenis ENUM('FKTP', 'FKRTL') NOT NULL,
                item_id INT UNSIGNED NOT NULL,
                nama_asli VARCHAR(255) NOT NULL,
                nama_file VARCHAR(255) NOT NULL,
                mime_type VARCHAR(100) NOT NULL DEFAULT 'application/octet-stream',
                ukuran INT UNSIGNED NOT NULL DEFAULT 0,
                diunggah_oleh INT UNSIGNED NULL DEFAULT NULL,
                diunggah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_rk_berkas_file (nama_file),
                KEY idx_rk_berkas_item (faskes_id, jenis, item_id),
                KEY idx_rk_berkas_user (diunggah_oleh),
                CONSTRAINT fk_rk_berkas_f
                    FOREIGN KEY (faskes_id) REFERENCES rk_faskes(id)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT fk_rk_berkas_user
                    FOREIGN KEY (diunggah_oleh) REFERENCES users(id)
                    ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    public function down(PDO $pdo): void
    {
        $this->dropTableIfExists($pdo, 'rk_berkas');
        $this->dropTableIfExists($pdo, 'rk_fkrtl_profil');
        $this->dropTableIfExists($pdo, 'rk_fkrtl_layanan');
        $this->dropTableIfExists($pdo, 'rk_fkrtl_nilai');
        $this->dropTableIfExists($pdo, 'rk_faskes_item');
        $this->dropTableIfExists($pdo, 'rk_fkrtl_item');
        $this->dropTableIfExists($pdo, 'rk_item');
        $this->dropTableIfExists($pdo, 'rk_faskes');
    }
};
