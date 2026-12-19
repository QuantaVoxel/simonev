<?php

declare(strict_types=1);

use Database\AbstractMigration;

return new class extends AbstractMigration {
    public function up(PDO $pdo): void
    {
        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS users (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(40) NOT NULL,
                nama VARCHAR(100) NOT NULL,
                id_petugas VARCHAR(30) NULL DEFAULT NULL,
                unit_kerja VARCHAR(100) NULL DEFAULT NULL,
                password_hash VARCHAR(255) NOT NULL,
                divisi ENUM('admin', 'pkp', 'kepesertaan', 'yanfaskes') NOT NULL,
                aktif TINYINT(1) NOT NULL DEFAULT 1,
                gagal INT UNSIGNED NOT NULL DEFAULT 0,
                terkunci_sampai DATETIME NULL DEFAULT NULL,
                login_terakhir DATETIME NULL DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_users_username (username),
                KEY idx_users_divisi_aktif (divisi, aktif),
                KEY idx_users_login_terakhir (login_terakhir)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->exec($pdo, <<<'SQL'
            CREATE TABLE IF NOT EXISTS pengaturan (
                kunci VARCHAR(60) NOT NULL PRIMARY KEY,
                nilai TEXT NOT NULL,
                diubah_oleh_id INT UNSIGNED NULL DEFAULT NULL,
                diubah_oleh VARCHAR(100) NULL DEFAULT NULL,
                diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_pengaturan_diubah_pada (diubah_pada),
                CONSTRAINT fk_pengaturan_user
                    FOREIGN KEY (diubah_oleh_id) REFERENCES users(id)
                    ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    public function down(PDO $pdo): void
    {
        $this->dropTableIfExists($pdo, 'pengaturan');
        $this->dropTableIfExists($pdo, 'users');
    }
};
