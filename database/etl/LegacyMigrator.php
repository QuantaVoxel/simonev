<?php

declare(strict_types=1);

namespace Database\Etl;

use App\Core\Config;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Mesin ETL migrasi data side-by-side dari database lama (simonev_bpjs)
 * ke database target skema v2 (simonev_bpjs_v2).
 *
 * Prinsip keamanan & integritas:
 * - Hanya boleh dieksekusi lewat CLI (PHP_SAPI === 'cli').
 * - Koneksi sumber menggunakan mode READ ONLY dan hanya menjalankan query SELECT.
 * - Penulisan ke target memakai transaksi PDO + validasi FK ketat (FOREIGN_KEY_CHECKS=1).
 * - Mendukung mode --dry-run untuk pratinjau tanpa menulis 1 baris pun ke DB target.
 */
final class LegacyMigrator
{
    /** @var array<string, mixed> */
    private readonly array $dbConfig;

    /** @var array<int, bool> */
    private array $validUserIds = [];

    /** @var array<int, bool> */
    private array $validOfficerIds = [];

    /** @var array<int, bool> */
    private array $validParticipantIds = [];

    /** @var array<int, bool> */
    private array $validBuIds = [];

    /** @var array<string, array<int, int>> */
    private array $buNameToIds = [];

    /** @var array<int, bool> */
    private array $validFaskesIds = [];

    /** @var array<int, bool> */
    private array $validRkItemIds = [];

    /** @var array<int, bool> */
    private array $validFkrtlItemIds = [];

    /** @var array<int, bool> */
    private array $validPenunjangIds = [];

    /** @var array<string, array<string, mixed>> */
    private array $tableStats = [];

    /** @var array<int, string> */
    private array $warnings = [];

    /**
     * @param array<string, mixed>|null $dbConfig
     */
    public function __construct(
        private readonly string $basePath,
        private readonly string $sourceDb,
        private readonly string $targetDb,
        private readonly int $cutoverYear,
        private readonly int $cutoverMonth,
        private readonly bool $dryRun = false,
        private readonly bool $truncateTarget = false,
        private readonly ?string $uploadsDir = null,
        ?array $dbConfig = null,
        private readonly ?PDO $sourcePdo = null,
        private readonly ?PDO $targetPdo = null,
    ) {
        LegacySchemaHelper::assertCli();

        if ($this->sourceDb === '' || $this->targetDb === '') {
            throw new RuntimeException('Nama database sumber (--source) dan target (--target) wajib diisi.');
        }

        if ($this->sourceDb === $this->targetDb) {
            throw new RuntimeException('Database sumber dan target tidak boleh sama.');
        }

        if ($this->cutoverYear < 2000 || $this->cutoverYear > 2100) {
            throw new RuntimeException('Parameter --year harus berada di antara 2000 dan 2100.');
        }

        if ($this->cutoverMonth < 1 || $this->cutoverMonth > 12) {
            throw new RuntimeException('Parameter --month harus berada di antara 1 dan 12.');
        }

        $this->dbConfig = $dbConfig ?? [
            'host' => (string) Config::get('database.host', '127.0.0.1'),
            'port' => (int) Config::get('database.port', 3306),
            'username' => (string) Config::get('database.username', 'root'),
            'password' => (string) Config::get('database.password', ''),
            'charset' => (string) Config::get('database.charset', 'utf8mb4'),
        ];
    }

    /**
     * Menjalankan seluruh pipeline ETL (atau pratinjau --dry-run).
     *
     * @return array<string, mixed>
     */
    public function migrate(): array
    {
        LegacySchemaHelper::assertCli();
        $this->resetState();

        $startNs = hrtime(true);

        $srcPdo = $this->sourcePdo ?? LegacySchemaHelper::connectDatabase($this->dbConfig, $this->sourceDb, true);
        if ($this->sourcePdo !== null) {
            LegacySchemaHelper::enforceReadOnlySession($srcPdo);
        }
        $tgtPdo = $this->targetPdo ?? LegacySchemaHelper::connectDatabase($this->dbConfig, $this->targetDb, false);

        $srcTables = LegacySchemaHelper::listTables($srcPdo, $this->sourceDb);
        $tgtTables = LegacySchemaHelper::listTables($tgtPdo, $this->targetDb);

        $this->assertTargetSchemaReady($tgtTables);
        $this->assertSourceHasLegacyTables($srcTables);
        $this->assertTargetCleanOrTruncate($tgtPdo, $srcPdo, $srcTables);

        $writePdo = $this->dryRun ? null : $tgtPdo;

        if ($writePdo !== null) {
            $writePdo->beginTransaction();
        }

        try {
            $this->migrateUsers($srcPdo, $writePdo, $srcTables);
            $this->migratePengaturan($srcPdo, $writePdo, $srcTables);
            $this->migrateOfficersAndPkpRekapBu($srcPdo, $writePdo, $srcTables);
            $this->migrateRekapPn($srcPdo, $writePdo, $srcTables);
            $this->migrateParticipants($srcPdo, $writePdo, $srcTables);
            $this->migrateMessageTemplates($srcPdo, $writePdo, $srcTables);
            $this->migrateMessageLog($srcPdo, $writePdo, $srcTables);

            $this->migrateMasterBadanUsaha($srcPdo, $writePdo, $srcTables);
            $this->migrateMasterSubUnit($srcPdo, $writePdo, $srcTables);
            $this->migrateRekapPdttBu($srcPdo, $writePdo, $srcTables);

            $this->migrateRkFaskes($srcPdo, $writePdo, $srcTables);
            $this->migrateRkItem($srcPdo, $writePdo, $srcTables);
            $this->migrateRkFaskesItem($srcPdo, $writePdo, $srcTables);
            $this->migrateRkFkrtlItem($srcPdo, $writePdo, $srcTables);
            $this->migrateRkFkrtlNilai($srcPdo, $writePdo, $srcTables);
            $this->migrateRkFkrtlLayanan($srcPdo, $writePdo, $srcTables);
            $this->migrateRkFkrtlProfil($srcPdo, $writePdo, $srcTables);
            $this->migrateRkBerkas($srcPdo, $writePdo, $srcTables);

            $this->migrateRkPenunjang($srcPdo, $writePdo, $srcTables);
            $this->migrateRkPenunjangNilai($srcPdo, $writePdo, $srcTables);
            $this->migrateRkPenunjangBerkas($srcPdo, $writePdo, $srcTables);

            if (isset($srcTables['rk_penunjang_seed'])) {
                $seedCount = LegacySchemaHelper::countTableRows($srcPdo, 'rk_penunjang_seed');
                $this->recordStat(
                    'rk_penunjang_seed',
                    $seedCount,
                    0,
                    skippedOrphans: 0,
                    note: 'Dilewati (digantikan CoreSeeder/DemoSeeder v2)'
                );
            }

            if ($writePdo !== null && $writePdo->inTransaction()) {
                $writePdo->commit();
            }
        } catch (Throwable $e) {
            if ($writePdo !== null && $writePdo->inTransaction()) {
                $writePdo->rollBack();
            }
            throw $e;
        }

        $verifier = new LegacyVerifier(
            basePath: $this->basePath,
            sourceDb: $this->sourceDb,
            targetDb: $this->targetDb,
            cutoverYear: $this->cutoverYear,
            cutoverMonth: $this->cutoverMonth,
            uploadsDir: $this->uploadsDir,
            dbConfig: $this->dbConfig,
            sourcePdo: $srcPdo,
            targetPdo: $tgtPdo,
        );

        $dryRunFiles = $this->dryRun
            ? $verifier->checkPhysicalFiles($srcPdo, $srcTables, $this->validFaskesIds, $this->validPenunjangIds)
            : null;
        $durationMs = max(0, (int) round((hrtime(true) - $startNs) / 1_000_000));

        return [
            'dry_run' => $this->dryRun,
            'source_db' => $this->sourceDb,
            'target_db' => $this->targetDb,
            'cutover_year' => $this->cutoverYear,
            'cutover_month' => $this->cutoverMonth,
            'duration_ms' => $durationMs,
            'tables' => array_values($this->tableStats),
            'warnings' => $this->warnings,
            'dry_run_files' => $dryRunFiles,
        ];
    }

    private function resetState(): void
    {
        $this->validUserIds = [];
        $this->validOfficerIds = [];
        $this->validParticipantIds = [];
        $this->validBuIds = [];
        $this->buNameToIds = [];
        $this->validFaskesIds = [];
        $this->validRkItemIds = [];
        $this->validFkrtlItemIds = [];
        $this->validPenunjangIds = [];
        $this->tableStats = [];
        $this->warnings = [];
    }

    /** @param array<string, bool> $tgtTables */
    private function assertTargetSchemaReady(array $tgtTables): void
    {
        $missing = [];
        foreach (LegacySchemaHelper::EXPECTED_TARGET_TABLES as $table) {
            if (!isset($tgtTables[$table])) {
                $missing[] = $table;
            }
        }

        if ($missing !== []) {
            throw new RuntimeException(sprintf(
                'Database target "%s" belum termigrasi bersih ke skema v2 (kurang %d tabel: %s). '
                . 'Jalankan "php bin/console migrate" pada database target terlebih dahulu.',
                $this->targetDb,
                count($missing),
                implode(', ', $missing)
            ));
        }
    }

    /** @param array<string, bool> $srcTables */
    private function assertSourceHasLegacyTables(array $srcTables): void
    {
        $coreExpected = ['users', 'participants', 'officers', 'master_badan_usaha', 'rk_faskes'];
        $found = 0;
        foreach ($coreExpected as $table) {
            if (isset($srcTables[$table])) {
                $found++;
            }
        }

        if ($found === 0) {
            throw new RuntimeException(sprintf(
                'Database sumber "%s" tidak tampak memiliki tabel aplikasi SIMONEV lama.',
                $this->sourceDb
            ));
        }
    }

    /**
     * Memastikan tabel operasional target kosong sebelum ETL dimulai.
     * Jika --truncate-target aktif (mode non-dry-run), seluruh 22 tabel domain dikosongkan
     * tanpa menyentuh tabel schema_migrations.
     *
     * @param array<string, bool> $srcTables
     */
    private function assertTargetCleanOrTruncate(PDO $tgtPdo, PDO $srcPdo, array $srcTables): void
    {
        $nonEmptyOperational = [];
        foreach (LegacySchemaHelper::OPERATIONAL_TARGET_TABLES as $table) {
            $count = LegacySchemaHelper::countTableRows($tgtPdo, $table);
            if ($count > 0) {
                $nonEmptyOperational[] = "{$table} ({$count})";
            }
        }

        if ($nonEmptyOperational !== [] && !$this->truncateTarget) {
            $msg = sprintf(
                'Database target "%s" sudah berisi data pada tabel operasional: %s.',
                $this->targetDb,
                implode(', ', $nonEmptyOperational)
            );

            if ($this->dryRun) {
                $this->warnings[] = $msg . ' (Mode --dry-run tetap berjalan untuk pratinjau; gunakan --truncate-target saat eksekusi penuh.)';
                return;
            }

            throw new RuntimeException($msg . ' Gunakan database target kosong atau tambahkan opsi --truncate-target.');
        }

        if ($this->dryRun) {
            return;
        }

        $tablesToClear = [];
        if ($this->truncateTarget) {
            $tablesToClear = array_merge(
                LegacySchemaHelper::OPERATIONAL_TARGET_TABLES,
                LegacySchemaHelper::SEEDABLE_TARGET_TABLES
            );
        } else {
            // Jika CoreSeeder sempat dijalankan di target kosong, bersihkan tabel seed yang memiliki sumber di DB lama
            foreach (LegacySchemaHelper::SEEDABLE_TARGET_TABLES as $seedTable) {
                if (isset($srcTables[$seedTable]) && LegacySchemaHelper::countTableRows($srcPdo, $seedTable) > 0) {
                    $tablesToClear[] = $seedTable;
                }
            }
        }

        if ($tablesToClear !== []) {
            $tgtPdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            try {
                foreach ($tablesToClear as $table) {
                    $quoted = LegacySchemaHelper::quoteIdentifier($table, 'tabel');
                    $tgtPdo->exec("TRUNCATE TABLE {$quoted}");
                }
            } finally {
                $tgtPdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            }
        }
    }

    /** @param array<string, bool> $srcTables */
    private function migrateUsers(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['users'])) {
            $this->recordStat('users', 0, 0, note: 'Tabel tidak ada di DB sumber');
            return;
        }

        $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'users');
        $rows = $srcPdo->query('SELECT * FROM users ORDER BY id ASC')->fetchAll();

        $stmt = $tgtPdo?->prepare(
            'INSERT INTO users (id, username, nama, id_petugas, unit_kerja, password_hash, divisi, aktif, gagal, terkunci_sampai, login_terakhir, created_at, updated_at) '
            . 'VALUES (:id, :username, :nama, :id_petugas, :unit_kerja, :password_hash, :divisi, :aktif, :gagal, :terkunci_sampai, :login_terakhir, :created_at, :updated_at)'
        );

        $migrated = 0;
        $clampedGagal = 0;
        foreach ($rows as $row) {
            $id = LegacySchemaHelper::clampInt($row['id'] ?? 0, 1);
            $rawGagal = (int) ($row['gagal'] ?? 0);
            $gagal = max(0, $rawGagal);
            if ($rawGagal < 0) {
                $clampedGagal++;
            }

            $idPetugas = isset($cols['id_petugas']) && trim((string) ($row['id_petugas'] ?? '')) !== ''
                ? LegacySchemaHelper::truncateUtf8(trim((string) $row['id_petugas']), 30)
                : null;
            $unitKerja = isset($cols['unit_kerja']) && trim((string) ($row['unit_kerja'] ?? '')) !== ''
                ? LegacySchemaHelper::truncateUtf8(trim((string) $row['unit_kerja']), 100)
                : null;

            $divisi = strtolower(trim((string) ($row['divisi'] ?? 'pkp')));
            if (!in_array($divisi, ['admin', 'pkp', 'kepesertaan', 'yanfaskes'], true)) {
                $divisi = 'pkp';
            }

            $createdAt = LegacySchemaHelper::normalizeTimestamp($row['created_at'] ?? null);
            $updatedAt = isset($cols['updated_at'])
                ? LegacySchemaHelper::normalizeTimestamp($row['updated_at'] ?? null, $createdAt)
                : $createdAt;

            $stmt?->execute([
                'id' => $id,
                'username' => LegacySchemaHelper::truncateUtf8(trim((string) $row['username']), 40),
                'nama' => LegacySchemaHelper::truncateUtf8(trim((string) $row['nama']), 100),
                'id_petugas' => $idPetugas,
                'unit_kerja' => $unitKerja,
                'password_hash' => (string) $row['password_hash'],
                'divisi' => $divisi,
                'aktif' => ((int) ($row['aktif'] ?? 1)) === 1 ? 1 : 0,
                'gagal' => $gagal,
                'terkunci_sampai' => LegacySchemaHelper::normalizeDatetime($row['terkunci_sampai'] ?? null),
                'login_terakhir' => LegacySchemaHelper::normalizeDatetime($row['login_terakhir'] ?? null),
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);

            $this->validUserIds[$id] = true;
            $migrated++;
        }

        $note = $clampedGagal > 0 ? sprintf('%d nilai gagal negatif di-clamp ke 0', $clampedGagal) : '';
        $this->recordStat('users', count($rows), $migrated, note: $note);
    }

    /** @param array<string, bool> $srcTables */
    private function migratePengaturan(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['pengaturan'])) {
            $this->recordStat('pengaturan', 0, 0, note: 'Tabel tidak ada di DB sumber');
            return;
        }

        $rows = $srcPdo->query('SELECT * FROM pengaturan')->fetchAll();
        $transformed = LegacySchemaHelper::transformPengaturanRows($rows, $this->validUserIds);

        $stmt = $tgtPdo?->prepare(
            'INSERT INTO pengaturan (kunci, nilai, diubah_oleh_id, diubah_oleh, diubah_pada) '
            . 'VALUES (:kunci, :nilai, :diubah_oleh_id, :diubah_oleh, :diubah_pada)'
        );

        $migrated = 0;
        foreach ($transformed['rows'] as $entry) {
            $stmt?->execute([
                'kunci' => $entry['kunci'],
                'nilai' => $entry['nilai'],
                'diubah_oleh_id' => $entry['diubah_oleh_id'],
                'diubah_oleh' => $entry['diubah_oleh'],
                'diubah_pada' => $entry['diubah_pada'],
            ]);
            $migrated++;
        }

        $notes = [];
        if ($transformed['dropped_keys'] !== []) {
            $notes[] = 'dibuang: ' . implode(', ', $transformed['dropped_keys']);
        }
        if ($transformed['mapped_keys'] !== []) {
            $notes[] = sprintf('%d kunci lama dipetakan', count($transformed['mapped_keys']));
        }

        $this->recordStat('pengaturan', count($rows), $migrated, note: implode('; ', $notes));
    }

    /** @param array<string, bool> $srcTables */
    private function migrateOfficersAndPkpRekapBu(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['officers'])) {
            $this->recordStat('officers', 0, 0, note: 'Tabel tidak ada di DB sumber');
            $this->recordStat('pkp_rekap_bu', 0, 0, note: 'Tabel officers sumber tidak ada');
            return;
        }

        $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'officers');
        $rows = $srcPdo->query('SELECT * FROM officers ORDER BY id ASC')->fetchAll();

        $insOfficer = $tgtPdo?->prepare(
            'INSERT INTO officers (id, nama, jabatan, target, sort_order, aktif, created_at, updated_at) '
            . 'VALUES (:id, :nama, :jabatan, :target, :sort_order, :aktif, :created_at, :updated_at)'
        );
        $insRekap = $tgtPdo?->prepare(
            'INSERT INTO pkp_rekap_bu (officer_id, tahun, bulan, iuran_bu, m1, m2, m3, m4, m5, updated_at) '
            . 'VALUES (:officer_id, :tahun, :bulan, :iuran_bu, :m1, :m2, :m3, :m4, :m5, :updated_at)'
        );

        $now = date('Y-m-d H:i:s');
        $migrated = 0;

        foreach ($rows as $row) {
            $id = LegacySchemaHelper::clampInt($row['id'] ?? 0, 1);
            $createdAt = isset($cols['created_at'])
                ? LegacySchemaHelper::normalizeTimestamp($row['created_at'] ?? null, $now)
                : $now;
            $updatedAt = isset($cols['updated_at'])
                ? LegacySchemaHelper::normalizeTimestamp($row['updated_at'] ?? null, $createdAt)
                : $createdAt;

            $insOfficer?->execute([
                'id' => $id,
                'nama' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['nama'] ?? '')), 120),
                'jabatan' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['jabatan'] ?? '')), 120),
                'target' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['target'] ?? '')), 60),
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'aktif' => isset($cols['aktif']) ? (((int) ($row['aktif'] ?? 1)) === 1 ? 1 : 0) : 1,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);

            $insRekap?->execute([
                'officer_id' => $id,
                'tahun' => $this->cutoverYear,
                'bulan' => $this->cutoverMonth,
                'iuran_bu' => LegacySchemaHelper::roundDecimal($row['iuran_bu'] ?? 0),
                'm1' => LegacySchemaHelper::clampInt($row['m1'] ?? 0, 0),
                'm2' => LegacySchemaHelper::clampInt($row['m2'] ?? 0, 0),
                'm3' => LegacySchemaHelper::clampInt($row['m3'] ?? 0, 0),
                'm4' => LegacySchemaHelper::clampInt($row['m4'] ?? 0, 0),
                'm5' => LegacySchemaHelper::clampInt($row['m5'] ?? 0, 0),
                'updated_at' => $updatedAt,
            ]);

            $this->validOfficerIds[$id] = true;
            $migrated++;
        }

        $this->recordStat('officers', count($rows), $migrated);
        $this->recordStat(
            'pkp_rekap_bu',
            count($rows),
            $migrated,
            note: sprintf('Periode cutover %04d-%02d', $this->cutoverYear, $this->cutoverMonth)
        );
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRekapPn(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rekap_pn'])) {
            $this->recordStat('rekap_pn', 0, 0, note: 'Tabel tidak ada di DB sumber');
            return;
        }

        $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'rekap_pn');
        $rows = $srcPdo->query('SELECT * FROM rekap_pn ORDER BY id ASC')->fetchAll();

        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rekap_pn (id, tahun, bulan, penerimaan_lalu, data_peserta, m1, m2, m3, m4, m5, penerimaan_ini, updated_at) '
            . 'VALUES (:id, :tahun, :bulan, :penerimaan_lalu, :data_peserta, :m1, :m2, :m3, :m4, :m5, :penerimaan_ini, :updated_at)'
        );

        $seenPeriod = [];
        $migrated = 0;
        $now = date('Y-m-d H:i:s');

        foreach ($rows as $row) {
            $tahun = isset($cols['tahun'])
                ? LegacySchemaHelper::normalizeYear($row['tahun'] ?? 0, $this->cutoverYear)
                : $this->cutoverYear;
            $rawBulan = isset($cols['bulan']) ? (int) ($row['bulan'] ?? 0) : 0;
            $bulan = ($rawBulan >= 1 && $rawBulan <= 12) ? $rawBulan : $this->cutoverMonth;

            $periodKey = $tahun . '-' . $bulan;
            if (isset($seenPeriod[$periodKey])) {
                continue;
            }
            $seenPeriod[$periodKey] = true;

            $updatedAt = isset($cols['updated_at'])
                ? LegacySchemaHelper::normalizeTimestamp($row['updated_at'] ?? null, $now)
                : $now;

            $stmt?->execute([
                'id' => LegacySchemaHelper::clampInt($row['id'] ?? 1, 1),
                'tahun' => $tahun,
                'bulan' => $bulan,
                'penerimaan_lalu' => LegacySchemaHelper::roundDecimal($row['penerimaan_lalu'] ?? 0),
                'data_peserta' => LegacySchemaHelper::clampInt($row['data_peserta'] ?? 0, 0),
                'm1' => LegacySchemaHelper::clampInt($row['m1'] ?? 0, 0),
                'm2' => LegacySchemaHelper::clampInt($row['m2'] ?? 0, 0),
                'm3' => LegacySchemaHelper::clampInt($row['m3'] ?? 0, 0),
                'm4' => LegacySchemaHelper::clampInt($row['m4'] ?? 0, 0),
                'm5' => LegacySchemaHelper::clampInt($row['m5'] ?? 0, 0),
                'penerimaan_ini' => LegacySchemaHelper::roundDecimal($row['penerimaan_ini'] ?? 0),
                'updated_at' => $updatedAt,
            ]);
            $migrated++;
        }

        $this->recordStat(
            'rekap_pn',
            count($rows),
            $migrated,
            note: sprintf('Periode cutover %04d-%02d', $this->cutoverYear, $this->cutoverMonth)
        );
    }

    /** @param array<string, bool> $srcTables */
    private function migrateParticipants(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['participants'])) {
            $this->recordStat('participants', 0, 0, note: 'Tabel tidak ada di DB sumber');
            return;
        }

        $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'participants');
        $rows = $srcPdo->query('SELECT * FROM participants ORDER BY id ASC')->fetchAll();

        $stmt = $tgtPdo?->prepare(
            'INSERT INTO participants (id, module_key, import_key, nama_bu, noka, nama_peserta, kode_va, nohp, email, nilai_tagihan, status_pesan, status_pembayaran, created_by, created_at, updated_at) '
            . 'VALUES (:id, :module_key, :import_key, :nama_bu, :noka, :nama_peserta, :kode_va, :nohp, :email, :nilai_tagihan, :status_pesan, :status_pembayaran, :created_by, :created_at, :updated_at)'
        );

        $migrated = 0;
        foreach ($rows as $row) {
            $id = LegacySchemaHelper::clampInt($row['id'] ?? 0, 1);
            $moduleKey = strtolower(trim((string) ($row['module_key'] ?? 'siblast')));
            if (!in_array($moduleKey, ['siblast', 'autodebit', 'rehab'], true)) {
                $moduleKey = 'siblast';
            }

            $statusPesan = trim((string) ($row['status_pesan'] ?? 'Belum Dikirim'));
            if (!in_array($statusPesan, ['Belum Dikirim', 'Terkirim'], true)) {
                $statusPesan = 'Belum Dikirim';
            }

            $statusBayar = trim((string) ($row['status_pembayaran'] ?? 'Belum Lunas'));
            if (!in_array($statusBayar, ['Belum Lunas', 'Lunas'], true)) {
                $statusBayar = 'Belum Lunas';
            }

            $createdBy = isset($cols['created_by']) ? $this->resolveValidUserId($row['created_by'] ?? null) : null;
            $createdAt = LegacySchemaHelper::normalizeTimestamp($row['created_at'] ?? null);
            $updatedAt = LegacySchemaHelper::normalizeTimestamp($row['updated_at'] ?? null, $createdAt);

            $stmt?->execute([
                'id' => $id,
                'module_key' => $moduleKey,
                'import_key' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['import_key'] ?? '')), 64),
                'nama_bu' => LegacySchemaHelper::truncateUtf8((string) ($row['nama_bu'] ?? ''), 190),
                'noka' => LegacySchemaHelper::truncateUtf8((string) ($row['noka'] ?? ''), 50),
                'nama_peserta' => LegacySchemaHelper::truncateUtf8((string) ($row['nama_peserta'] ?? ''), 190),
                'kode_va' => LegacySchemaHelper::truncateUtf8((string) ($row['kode_va'] ?? ''), 80),
                'nohp' => LegacySchemaHelper::truncateUtf8((string) ($row['nohp'] ?? ''), 40),
                'email' => LegacySchemaHelper::truncateUtf8((string) ($row['email'] ?? ''), 190),
                'nilai_tagihan' => LegacySchemaHelper::roundDecimal($row['nilai_tagihan'] ?? 0),
                'status_pesan' => $statusPesan,
                'status_pembayaran' => $statusBayar,
                'created_by' => $createdBy,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);

            $this->validParticipantIds[$id] = true;
            $migrated++;
        }

        $this->recordStat('participants', count($rows), $migrated);
    }

    /** @param array<string, bool> $srcTables */
    private function migrateMessageTemplates(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['message_templates'])) {
            $this->recordStat('message_templates', 0, 0, note: 'Tabel tidak ada di DB sumber');
            return;
        }

        $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'message_templates');
        $rows = $srcPdo->query('SELECT * FROM message_templates ORDER BY module_key ASC')->fetchAll();

        $stmt = $tgtPdo?->prepare(
            'INSERT INTO message_templates (module_key, body, updated_by, updated_at) '
            . 'VALUES (:module_key, :body, :updated_by, :updated_at)'
        );

        $migrated = 0;
        foreach ($rows as $row) {
            $moduleKey = strtolower(trim((string) ($row['module_key'] ?? '')));
            if (!in_array($moduleKey, ['siblast', 'autodebit', 'rehab'], true)) {
                continue;
            }

            $stmt?->execute([
                'module_key' => $moduleKey,
                'body' => (string) ($row['body'] ?? ''),
                'updated_by' => isset($cols['updated_by']) ? $this->resolveValidUserId($row['updated_by'] ?? null) : null,
                'updated_at' => LegacySchemaHelper::normalizeTimestamp($row['updated_at'] ?? null),
            ]);
            $migrated++;
        }

        $this->recordStat('message_templates', count($rows), $migrated);
    }

    /** @param array<string, bool> $srcTables */
    private function migrateMessageLog(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['message_log'])) {
            $this->recordStat('message_log', 0, 0, note: 'Tabel tidak ada di DB sumber');
            return;
        }

        $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'message_log');
        $rows = $srcPdo->query('SELECT * FROM message_log ORDER BY id ASC')->fetchAll();

        $stmt = $tgtPdo?->prepare(
            'INSERT INTO message_log (id, participant_id, module_key, channel, officer_id, sent_by, created_at) '
            . 'VALUES (:id, :participant_id, :module_key, :channel, :officer_id, :sent_by, :created_at)'
        );

        $migrated = 0;
        $skippedOrphans = 0;
        $nulledOfficers = 0;

        foreach ($rows as $row) {
            $participantId = (int) ($row['participant_id'] ?? 0);
            if (!isset($this->validParticipantIds[$participantId])) {
                $skippedOrphans++;
                continue;
            }

            $rawOfficerId = $row['officer_id'] ?? null;
            $officerId = null;
            if (is_numeric($rawOfficerId) && (int) $rawOfficerId > 0) {
                $cand = (int) $rawOfficerId;
                if (isset($this->validOfficerIds[$cand])) {
                    $officerId = $cand;
                } else {
                    $nulledOfficers++;
                }
            }

            $moduleKey = strtolower(trim((string) ($row['module_key'] ?? 'siblast')));
            if (!in_array($moduleKey, ['siblast', 'autodebit', 'rehab'], true)) {
                $moduleKey = 'siblast';
            }

            $channel = strtolower(trim((string) ($row['channel'] ?? 'whatsapp')));
            if (!in_array($channel, ['whatsapp', 'email'], true)) {
                $channel = 'whatsapp';
            }

            $stmt?->execute([
                'id' => LegacySchemaHelper::clampInt($row['id'] ?? 0, 1),
                'participant_id' => $participantId,
                'module_key' => $moduleKey,
                'channel' => $channel,
                'officer_id' => $officerId,
                'sent_by' => isset($cols['sent_by']) ? $this->resolveValidUserId($row['sent_by'] ?? null) : null,
                'created_at' => LegacySchemaHelper::normalizeTimestamp($row['created_at'] ?? null),
            ]);
            $migrated++;
        }

        $notes = [];
        if ($skippedOrphans > 0) {
            $notes[] = sprintf('%d orphan participant_id disaring', $skippedOrphans);
        }
        if ($nulledOfficers > 0) {
            $notes[] = sprintf('%d officer_id tidak valid di-NULL-kan', $nulledOfficers);
        }

        $this->recordStat(
            'message_log',
            count($rows),
            $migrated,
            skippedOrphans: $skippedOrphans,
            nulledRefs: $nulledOfficers,
            note: implode('; ', $notes)
        );
    }

    /** @param array<string, bool> $srcTables */
    private function migrateMasterBadanUsaha(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['master_badan_usaha'])) {
            $this->recordStat('master_badan_usaha', 0, 0, note: 'Tabel tidak ada di DB sumber');
            return;
        }

        $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'master_badan_usaha');
        $rows = $srcPdo->query('SELECT * FROM master_badan_usaha ORDER BY id_bu ASC')->fetchAll();

        $stmt = $tgtPdo?->prepare(
            'INSERT INTO master_badan_usaha (id_bu, nama_badan_usaha, nib, npwp, alamat, nama_pimpinan, email, no_hp, created_at, updated_at) '
            . 'VALUES (:id_bu, :nama_badan_usaha, :nib, :npwp, :alamat, :nama_pimpinan, :email, :no_hp, :created_at, :updated_at)'
        );

        $now = date('Y-m-d H:i:s');
        $migrated = 0;

        foreach ($rows as $row) {
            $idBu = LegacySchemaHelper::clampInt($row['id_bu'] ?? 0, 1);
            $nama = trim((string) ($row['nama_badan_usaha'] ?? ''));
            $nib = isset($cols['nib']) ? LegacySchemaHelper::normalizeDigitsOrNull($row['nib'] ?? null, 13) : null;
            $npwp = isset($cols['npwp']) ? LegacySchemaHelper::normalizeDigitsOrNull($row['npwp'] ?? null, 16) : null;

            $createdAt = isset($cols['created_at'])
                ? LegacySchemaHelper::normalizeTimestamp($row['created_at'] ?? null, $now)
                : $now;
            $updatedAt = isset($cols['updated_at'])
                ? LegacySchemaHelper::normalizeTimestamp($row['updated_at'] ?? null, $createdAt)
                : $createdAt;

            $stmt?->execute([
                'id_bu' => $idBu,
                'nama_badan_usaha' => LegacySchemaHelper::truncateUtf8($nama, 150),
                'nib' => $nib,
                'npwp' => $npwp,
                'alamat' => (string) ($row['alamat'] ?? ''),
                'nama_pimpinan' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['nama_pimpinan'] ?? '')), 100),
                'email' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['email'] ?? '')), 100),
                'no_hp' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['no_hp'] ?? '')), 20),
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);

            $this->validBuIds[$idBu] = true;
            if ($nama !== '') {
                $nameKey = mb_strtolower($nama, 'UTF-8');
                $this->buNameToIds[$nameKey][] = $idBu;
            }
            $migrated++;
        }

        $this->recordStat('master_badan_usaha', count($rows), $migrated);
    }

    /** @param array<string, bool> $srcTables */
    private function migrateMasterSubUnit(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['master_sub_unit'])) {
            $this->recordStat('master_sub_unit', 0, 0, note: 'Tabel tidak ada di DB sumber (aman dilewati)');
            return;
        }

        $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'master_sub_unit');
        $rows = $srcPdo->query('SELECT * FROM master_sub_unit ORDER BY id_sub ASC')->fetchAll();

        $stmt = $tgtPdo?->prepare(
            'INSERT INTO master_sub_unit (id_sub, id_bu, nama_sub_unit, kabupaten_kota, alamat, created_at, updated_at) '
            . 'VALUES (:id_sub, :id_bu, :nama_sub_unit, :kabupaten_kota, :alamat, :created_at, :updated_at)'
        );

        $now = date('Y-m-d H:i:s');
        $migrated = 0;
        $skippedOrphans = 0;

        foreach ($rows as $row) {
            $idBu = (int) ($row['id_bu'] ?? 0);
            if (!isset($this->validBuIds[$idBu])) {
                $skippedOrphans++;
                continue;
            }

            $createdAt = isset($cols['created_at'])
                ? LegacySchemaHelper::normalizeTimestamp($row['created_at'] ?? null, $now)
                : $now;
            $updatedAt = isset($cols['updated_at'])
                ? LegacySchemaHelper::normalizeTimestamp($row['updated_at'] ?? null, $createdAt)
                : $createdAt;

            $kab = isset($row['kabupaten_kota']) && trim((string) $row['kabupaten_kota']) !== ''
                ? LegacySchemaHelper::truncateUtf8(trim((string) $row['kabupaten_kota']), 100)
                : null;
            $alamat = isset($row['alamat']) && trim((string) $row['alamat']) !== ''
                ? (string) $row['alamat']
                : null;

            $stmt?->execute([
                'id_sub' => LegacySchemaHelper::clampInt($row['id_sub'] ?? 0, 1),
                'id_bu' => $idBu,
                'nama_sub_unit' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['nama_sub_unit'] ?? '')), 150),
                'kabupaten_kota' => $kab,
                'alamat' => $alamat,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);
            $migrated++;
        }

        $this->recordStat(
            'master_sub_unit',
            count($rows),
            $migrated,
            skippedOrphans: $skippedOrphans,
            note: $skippedOrphans > 0 ? sprintf('%d orphan id_bu dibuang', $skippedOrphans) : ''
        );
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRekapPdttBu(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rekap_pdtt_bu'])) {
            $this->recordStat('rekap_pdtt_bu', 0, 0, note: 'Tabel tidak ada di DB sumber');
            return;
        }

        $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'rekap_pdtt_bu');
        $rawRows = $srcPdo->query('SELECT * FROM rekap_pdtt_bu ORDER BY id_rekap ASC')->fetchAll();

        $dedup = LegacySchemaHelper::deduplicateRekapPdtt(
            $rawRows,
            isset($cols['tahun']),
            $this->cutoverYear
        );

        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rekap_pdtt_bu ('
            . 'id_rekap, id_bu, nama_badan_usaha, bulan, tahun, '
            . 'jml_pekerja_bpjs, tagihan_iuran_bpjs, iuran_dibayar_bpjs, '
            . 'jml_pekerja_bu, tagihan_iuran_bu, iuran_dibayar_bu, '
            . 'jml_pekerja_rekonsiliasi, tagihan_iuran_rekonsiliasi, '
            . 'koreksi_tagihan, selisih_kurang_lebih, disimpan_oleh, waktu_simpan'
            . ') VALUES ('
            . ':id_rekap, :id_bu, :nama_badan_usaha, :bulan, :tahun, '
            . ':jml_pekerja_bpjs, :tagihan_iuran_bpjs, :iuran_dibayar_bpjs, '
            . ':jml_pekerja_bu, :tagihan_iuran_bu, :iuran_dibayar_bu, '
            . ':jml_pekerja_rekonsiliasi, :tagihan_iuran_rekonsiliasi, '
            . ':koreksi_tagihan, :selisih_kurang_lebih, :disimpan_oleh, :waktu_simpan'
            . ')'
        );

        $migrated = 0;
        $linkedBu = 0;

        foreach ($dedup['rows'] as $row) {
            $nameKey = mb_strtolower((string) $row['nama_badan_usaha'], 'UTF-8');
            $matchedIds = $this->buNameToIds[$nameKey] ?? [];
            $idBu = count($matchedIds) === 1 ? $matchedIds[0] : null;
            if ($idBu !== null) {
                $linkedBu++;
            }

            $disimpanOleh = isset($cols['disimpan_oleh'])
                ? $this->resolveValidUserId($row['disimpan_oleh'] ?? null)
                : null;

            $stmt?->execute([
                'id_rekap' => $row['id_rekap'],
                'id_bu' => $idBu,
                'nama_badan_usaha' => $row['nama_badan_usaha'],
                'bulan' => $row['bulan'],
                'tahun' => $row['tahun'],
                'jml_pekerja_bpjs' => LegacySchemaHelper::clampInt($row['jml_pekerja_bpjs'] ?? 0, 0),
                'tagihan_iuran_bpjs' => LegacySchemaHelper::roundDecimal($row['tagihan_iuran_bpjs'] ?? 0),
                'iuran_dibayar_bpjs' => LegacySchemaHelper::roundDecimal($row['iuran_dibayar_bpjs'] ?? 0),
                'jml_pekerja_bu' => LegacySchemaHelper::clampInt($row['jml_pekerja_bu'] ?? 0, 0),
                'tagihan_iuran_bu' => LegacySchemaHelper::roundDecimal($row['tagihan_iuran_bu'] ?? 0),
                'iuran_dibayar_bu' => LegacySchemaHelper::roundDecimal($row['iuran_dibayar_bu'] ?? 0),
                'jml_pekerja_rekonsiliasi' => LegacySchemaHelper::clampInt($row['jml_pekerja_rekonsiliasi'] ?? 0, 0),
                'tagihan_iuran_rekonsiliasi' => LegacySchemaHelper::roundDecimal($row['tagihan_iuran_rekonsiliasi'] ?? 0),
                'koreksi_tagihan' => LegacySchemaHelper::roundDecimal($row['koreksi_tagihan'] ?? 0),
                'selisih_kurang_lebih' => LegacySchemaHelper::roundDecimal($row['selisih_kurang_lebih'] ?? 0),
                'disimpan_oleh' => $disimpanOleh,
                'waktu_simpan' => $row['waktu_simpan'],
            ]);
            $migrated++;
        }

        $notes = [];
        if ($dedup['dropped_duplicates'] > 0) {
            $notes[] = sprintf('%d duplikat BAR dideduplikasi (MAX id_rekap)', $dedup['dropped_duplicates']);
        }
        if ($dedup['skipped_invalid_month'] > 0) {
            $notes[] = sprintf('%d baris bulan tidak valid dilewati', $dedup['skipped_invalid_month']);
        }
        $notes[] = sprintf('%d baris ditautkan ke master_badan_usaha', $linkedBu);

        $this->recordStat(
            'rekap_pdtt_bu',
            count($rawRows),
            $migrated,
            dedupDropped: $dedup['dropped_duplicates'],
            note: implode('; ', $notes)
        );
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRkFaskes(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rk_faskes'])) {
            $this->recordStat('rk_faskes', 0, 0, note: 'Tabel tidak ada di DB sumber');
            return;
        }

        $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'rk_faskes');
        $rows = $srcPdo->query('SELECT * FROM rk_faskes ORDER BY id ASC')->fetchAll();

        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rk_faskes ('
            . 'id, kode, nama, kab_kota, kecamatan, kelurahan, alamat, tipe, jumlah_peserta, '
            . 'status_berkas, pengiriman, jadwal, pic, jenis, tahun, catatan_rekred, created_at, diubah_pada'
            . ') VALUES ('
            . ':id, :kode, :nama, :kab_kota, :kecamatan, :kelurahan, :alamat, :tipe, :jumlah_peserta, '
            . ':status_berkas, :pengiriman, :jadwal, :pic, :jenis, :tahun, :catatan_rekred, :created_at, :diubah_pada'
            . ')'
        );

        $migrated = 0;
        $fixedTahunZero = 0;

        foreach ($rows as $row) {
            $id = LegacySchemaHelper::clampInt($row['id'] ?? 0, 1);
            $rawTahun = isset($cols['tahun']) ? (int) ($row['tahun'] ?? 0) : 0;
            if ($rawTahun <= 0) {
                $tahun = 2026;
                $fixedTahunZero++;
            } else {
                $tahun = LegacySchemaHelper::normalizeYear($rawTahun, 2026);
            }

            $jenis = strtoupper(trim((string) ($row['jenis'] ?? 'FKTP')));
            if (!in_array($jenis, ['FKTP', 'FKRTL'], true)) {
                $jenis = 'FKTP';
            }

            $jumlahPeserta = null;
            if ($row['jumlah_peserta'] !== null && $row['jumlah_peserta'] !== '') {
                $jumlahPeserta = LegacySchemaHelper::clampInt($row['jumlah_peserta'], 0);
            }

            $diubahPada = LegacySchemaHelper::normalizeTimestamp($row['diubah_pada'] ?? null);
            $createdAt = isset($cols['created_at'])
                ? LegacySchemaHelper::normalizeTimestamp($row['created_at'] ?? null, $diubahPada)
                : $diubahPada;

            $stmt?->execute([
                'id' => $id,
                'kode' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['kode'] ?? '')), 20),
                'nama' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['nama'] ?? '')), 150),
                'kab_kota' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['kab_kota'] ?? null), 60),
                'kecamatan' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['kecamatan'] ?? null), 60),
                'kelurahan' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['kelurahan'] ?? null), 60),
                'alamat' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['alamat'] ?? null), 255),
                'tipe' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['tipe'] ?? null), 40),
                'jumlah_peserta' => $jumlahPeserta,
                'status_berkas' => LegacySchemaHelper::normalizeFaskesStatus($row['status_berkas'] ?? 'BELUM'),
                'pengiriman' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['pengiriman'] ?? null), 60),
                'jadwal' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['jadwal'] ?? null), 60),
                'pic' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['pic'] ?? null), 100),
                'jenis' => $jenis,
                'tahun' => $tahun,
                'catatan_rekred' => $this->nullableString($row['catatan_rekred'] ?? null),
                'created_at' => $createdAt,
                'diubah_pada' => $diubahPada,
            ]);

            $this->validFaskesIds[$id] = true;
            $migrated++;
        }

        $note = $fixedTahunZero > 0 ? sprintf('%d baris tahun=0 dinormalisasi ke 2026', $fixedTahunZero) : '';
        $this->recordStat('rk_faskes', count($rows), $migrated, note: $note);
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRkItem(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rk_item'])) {
            $this->recordStat('rk_item', 0, 0, note: 'Tabel tidak ada di DB sumber');
            return;
        }

        $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'rk_item');
        $rows = $srcPdo->query('SELECT * FROM rk_item ORDER BY id ASC')->fetchAll();

        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rk_item (id, kolom_no, kelompok, nama, header_asli, wajib) '
            . 'VALUES (:id, :kolom_no, :kelompok, :nama, :header_asli, :wajib)'
        );

        $migrated = 0;
        $cleanedCount = 0;

        foreach ($rows as $row) {
            $id = LegacySchemaHelper::clampInt($row['id'] ?? 0, 1);
            $rawNama = (string) ($row['nama'] ?? '');
            $cleanNama = LegacySchemaHelper::cleanItemLabel($rawNama);
            if ($cleanNama !== trim($rawNama)) {
                $cleanedCount++;
            }

            $kelompok = strtoupper(trim((string) ($row['kelompok'] ?? 'DOKUMEN')));
            if (!in_array($kelompok, ['DOKUMEN', 'USG', 'ALAT', 'OBAT', 'KOMITMEN'], true)) {
                $kelompok = 'DOKUMEN';
            }

            $wajib = isset($cols['wajib']) ? (((int) ($row['wajib'] ?? 1)) === 0 ? 0 : 1) : 1;

            $stmt?->execute([
                'id' => $id,
                'kolom_no' => LegacySchemaHelper::clampInt($row['kolom_no'] ?? 0, 0),
                'kelompok' => $kelompok,
                'nama' => LegacySchemaHelper::truncateUtf8($cleanNama, 255),
                'header_asli' => $this->nullableString($row['header_asli'] ?? null),
                'wajib' => $wajib,
            ]);

            $this->validRkItemIds[$id] = true;
            $migrated++;
        }

        $notes = [];
        if ($cleanedCount > 0) {
            $notes[] = sprintf('%d label dibersihkan dari awalan [kode]', $cleanedCount);
        }
        if (!isset($cols['wajib'])) {
            $notes[] = 'kolom wajib tidak ada di sumber -> default 1';
        }

        $this->recordStat('rk_item', count($rows), $migrated, note: implode('; ', $notes));
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRkFaskesItem(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rk_faskes_item'])) {
            $this->recordStat('rk_faskes_item', 0, 0, note: 'Tabel tidak ada di DB sumber');
            return;
        }

        $rows = $srcPdo->query('SELECT * FROM rk_faskes_item')->fetchAll();
        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rk_faskes_item (faskes_id, item_id, nilai) VALUES (:faskes_id, :item_id, :nilai)'
        );

        $migrated = 0;
        $skippedOrphans = 0;

        foreach ($rows as $row) {
            $faskesId = (int) ($row['faskes_id'] ?? 0);
            $itemId = (int) ($row['item_id'] ?? 0);
            if (!isset($this->validFaskesIds[$faskesId], $this->validRkItemIds[$itemId])) {
                $skippedOrphans++;
                continue;
            }

            $stmt?->execute([
                'faskes_id' => $faskesId,
                'item_id' => $itemId,
                'nilai' => LegacySchemaHelper::truncateUtf8((string) ($row['nilai'] ?? ''), 255),
            ]);
            $migrated++;
        }

        $this->recordStat(
            'rk_faskes_item',
            count($rows),
            $migrated,
            skippedOrphans: $skippedOrphans,
            note: $skippedOrphans > 0 ? sprintf('%d orphan faskes_id/item_id disaring', $skippedOrphans) : ''
        );
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRkFkrtlItem(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rk_fkrtl_item'])) {
            $this->recordStat('rk_fkrtl_item', 0, 0, note: 'Tabel tidak ada di DB sumber (aman dilewati)');
            return;
        }

        $rows = $srcPdo->query('SELECT * FROM rk_fkrtl_item ORDER BY id ASC')->fetchAll();
        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rk_fkrtl_item (id, urut, bagian, sub, grup, nomor, level, tipe, teks) '
            . 'VALUES (:id, :urut, :bagian, :sub, :grup, :nomor, :level, :tipe, :teks)'
        );

        $migrated = 0;
        foreach ($rows as $row) {
            $id = LegacySchemaHelper::clampInt($row['id'] ?? 0, 1);
            $tipe = strtoupper(trim((string) ($row['tipe'] ?? 'INPUT')));
            if (!in_array($tipe, ['INPUT', 'JUDUL', 'CATATAN'], true)) {
                $tipe = 'INPUT';
            }

            $stmt?->execute([
                'id' => $id,
                'urut' => LegacySchemaHelper::clampInt($row['urut'] ?? 0, 0),
                'bagian' => LegacySchemaHelper::truncateUtf8(strtoupper(trim((string) ($row['bagian'] ?? 'A'))), 1),
                'sub' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['sub'] ?? '')), 4),
                'grup' => LegacySchemaHelper::truncateUtf8((string) ($row['grup'] ?? ''), 80),
                'nomor' => LegacySchemaHelper::truncateUtf8((string) ($row['nomor'] ?? ''), 10),
                'level' => LegacySchemaHelper::clampInt($row['level'] ?? 1, 1),
                'tipe' => $tipe,
                'teks' => (string) ($row['teks'] ?? ''),
            ]);

            $this->validFkrtlItemIds[$id] = true;
            $migrated++;
        }

        $this->recordStat('rk_fkrtl_item', count($rows), $migrated);
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRkFkrtlNilai(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rk_fkrtl_nilai'])) {
            $this->recordStat('rk_fkrtl_nilai', 0, 0, note: 'Tabel tidak ada di DB sumber (aman dilewati)');
            return;
        }

        $rows = $srcPdo->query('SELECT * FROM rk_fkrtl_nilai')->fetchAll();
        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rk_fkrtl_nilai (faskes_id, item_id, nilai) VALUES (:faskes_id, :item_id, :nilai)'
        );

        $migrated = 0;
        $skippedOrphans = 0;

        foreach ($rows as $row) {
            $faskesId = (int) ($row['faskes_id'] ?? 0);
            $itemId = (int) ($row['item_id'] ?? 0);
            if (!isset($this->validFaskesIds[$faskesId], $this->validFkrtlItemIds[$itemId])) {
                $skippedOrphans++;
                continue;
            }

            $nilai = strtoupper(trim((string) ($row['nilai'] ?? 'TIDAK')));
            if (!in_array($nilai, ['ADA', 'TIDAK'], true)) {
                $nilai = 'TIDAK';
            }

            $stmt?->execute([
                'faskes_id' => $faskesId,
                'item_id' => $itemId,
                'nilai' => $nilai,
            ]);
            $migrated++;
        }

        $this->recordStat(
            'rk_fkrtl_nilai',
            count($rows),
            $migrated,
            skippedOrphans: $skippedOrphans,
            note: $skippedOrphans > 0 ? sprintf('%d orphan faskes_id/item_id disaring', $skippedOrphans) : ''
        );
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRkFkrtlLayanan(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rk_fkrtl_layanan'])) {
            $this->recordStat('rk_fkrtl_layanan', 0, 0, note: 'Tabel tidak ada di DB sumber (aman dilewati)');
            return;
        }

        $rows = $srcPdo->query('SELECT * FROM rk_fkrtl_layanan')->fetchAll();
        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rk_fkrtl_layanan (faskes_id, bagian) VALUES (:faskes_id, :bagian)'
        );

        $migrated = 0;
        $skippedOrphans = 0;

        foreach ($rows as $row) {
            $faskesId = (int) ($row['faskes_id'] ?? 0);
            $bagian = strtoupper(trim((string) ($row['bagian'] ?? '')));
            if (!isset($this->validFaskesIds[$faskesId]) || !in_array($bagian, ['B', 'C', 'D', 'E'], true)) {
                $skippedOrphans++;
                continue;
            }

            $stmt?->execute([
                'faskes_id' => $faskesId,
                'bagian' => $bagian,
            ]);
            $migrated++;
        }

        $this->recordStat(
            'rk_fkrtl_layanan',
            count($rows),
            $migrated,
            skippedOrphans: $skippedOrphans,
            note: $skippedOrphans > 0 ? sprintf('%d orphan faskes_id/bagian disaring', $skippedOrphans) : ''
        );
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRkFkrtlProfil(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rk_fkrtl_profil'])) {
            $this->recordStat('rk_fkrtl_profil', 0, 0, note: 'Tabel tidak ada di DB sumber (aman dilewati)');
            return;
        }

        $rows = $srcPdo->query('SELECT * FROM rk_fkrtl_profil')->fetchAll();
        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rk_fkrtl_profil (faskes_id, skor_kepatuhan, tgl_jadwal, waktu_jadwal, tim_ketua, tim_telp, tim_anggota, diubah_pada) '
            . 'VALUES (:faskes_id, :skor_kepatuhan, :tgl_jadwal, :waktu_jadwal, :tim_ketua, :tim_telp, :tim_anggota, :diubah_pada)'
        );

        $migrated = 0;
        $skippedOrphans = 0;

        foreach ($rows as $row) {
            $faskesId = (int) ($row['faskes_id'] ?? 0);
            if (!isset($this->validFaskesIds[$faskesId])) {
                $skippedOrphans++;
                continue;
            }

            $skor = null;
            if ($row['skor_kepatuhan'] !== null && $row['skor_kepatuhan'] !== '') {
                $val = round((float) $row['skor_kepatuhan'], 1);
                $val = max(0.0, min(100.0, $val));
                $skor = number_format($val, 1, '.', '');
            }

            $stmt?->execute([
                'faskes_id' => $faskesId,
                'skor_kepatuhan' => $skor,
                'tgl_jadwal' => LegacySchemaHelper::normalizeDate($row['tgl_jadwal'] ?? null),
                'waktu_jadwal' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['waktu_jadwal'] ?? null), 40),
                'tim_ketua' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['tim_ketua'] ?? null), 60),
                'tim_telp' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['tim_telp'] ?? null), 30),
                'tim_anggota' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['tim_anggota'] ?? null), 200),
                'diubah_pada' => LegacySchemaHelper::normalizeTimestamp($row['diubah_pada'] ?? null),
            ]);
            $migrated++;
        }

        $this->recordStat(
            'rk_fkrtl_profil',
            count($rows),
            $migrated,
            skippedOrphans: $skippedOrphans,
            note: $skippedOrphans > 0 ? sprintf('%d orphan faskes_id disaring', $skippedOrphans) : ''
        );
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRkBerkas(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rk_berkas'])) {
            $this->recordStat('rk_berkas', 0, 0, note: 'Tabel tidak ada di DB sumber (aman dilewati)');
            return;
        }

        $rows = $srcPdo->query('SELECT * FROM rk_berkas ORDER BY id ASC')->fetchAll();
        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rk_berkas (id, faskes_id, jenis, item_id, nama_asli, nama_file, mime_type, ukuran, diunggah_oleh, diunggah_pada) '
            . 'VALUES (:id, :faskes_id, :jenis, :item_id, :nama_asli, :nama_file, :mime_type, :ukuran, :diunggah_oleh, :diunggah_pada)'
        );

        $migrated = 0;
        $skippedOrphans = 0;
        $nulledUsers = 0;

        foreach ($rows as $row) {
            $faskesId = (int) ($row['faskes_id'] ?? 0);
            if (!isset($this->validFaskesIds[$faskesId])) {
                $skippedOrphans++;
                continue;
            }

            $rawUid = $row['diunggah_oleh'] ?? null;
            $uid = $this->resolveValidUserId($rawUid);
            if ($rawUid !== null && $rawUid !== '' && $uid === null) {
                $nulledUsers++;
            }

            $jenis = strtoupper(trim((string) ($row['jenis'] ?? 'FKTP')));
            if (!in_array($jenis, ['FKTP', 'FKRTL'], true)) {
                $jenis = 'FKTP';
            }

            $stmt?->execute([
                'id' => LegacySchemaHelper::clampInt($row['id'] ?? 0, 1),
                'faskes_id' => $faskesId,
                'jenis' => $jenis,
                'item_id' => LegacySchemaHelper::clampInt($row['item_id'] ?? 0, 0),
                'nama_asli' => LegacySchemaHelper::truncateUtf8((string) ($row['nama_asli'] ?? ''), 255),
                'nama_file' => LegacySchemaHelper::truncateUtf8((string) ($row['nama_file'] ?? ''), 255),
                'mime_type' => LegacySchemaHelper::truncateUtf8((string) ($row['mime_type'] ?? 'application/octet-stream'), 100),
                'ukuran' => LegacySchemaHelper::clampInt($row['ukuran'] ?? 0, 0),
                'diunggah_oleh' => $uid,
                'diunggah_pada' => LegacySchemaHelper::normalizeTimestamp($row['diunggah_pada'] ?? null),
            ]);
            $migrated++;
        }

        $notes = [];
        if ($skippedOrphans > 0) {
            $notes[] = sprintf('%d orphan faskes_id disaring', $skippedOrphans);
        }
        if ($nulledUsers > 0) {
            $notes[] = sprintf('%d diunggah_oleh tidak valid di-NULL-kan', $nulledUsers);
        }

        $this->recordStat(
            'rk_berkas',
            count($rows),
            $migrated,
            skippedOrphans: $skippedOrphans,
            nulledRefs: $nulledUsers,
            note: implode('; ', $notes)
        );
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRkPenunjang(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rk_penunjang'])) {
            $this->recordStat('rk_penunjang', 0, 0, note: 'Tabel tidak ada di DB sumber (aman dilewati)');
            return;
        }

        $rows = $srcPdo->query('SELECT * FROM rk_penunjang ORDER BY id ASC')->fetchAll();
        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rk_penunjang ('
            . 'id, jenis, tahun, kode_faskes, nama_faskes, kab_kota, alamat, kecamatan, kelurahan, '
            . 'berkas_status, self_assessment, tgl_rekredensialing, rekred_berkas_status, created_at, updated_at'
            . ') VALUES ('
            . ':id, :jenis, :tahun, :kode_faskes, :nama_faskes, :kab_kota, :alamat, :kecamatan, :kelurahan, '
            . ':berkas_status, :self_assessment, :tgl_rekredensialing, :rekred_berkas_status, :created_at, :updated_at'
            . ')'
        );

        $migrated = 0;
        $normalizedStatusCount = 0;

        foreach ($rows as $row) {
            $id = LegacySchemaHelper::clampInt($row['id'] ?? 0, 1);
            $jenis = strtoupper(trim((string) ($row['jenis'] ?? 'APOTEK')));
            if (!in_array($jenis, ['APOTEK', 'LAB', 'OPTIK'], true)) {
                $jenis = 'APOTEK';
            }

            $rawBs = trim((string) ($row['berkas_status'] ?? ''));
            $rawRbs = trim((string) ($row['rekred_berkas_status'] ?? ''));
            if ($rawBs === '' || $rawRbs === '') {
                $normalizedStatusCount++;
            }

            $createdAt = LegacySchemaHelper::normalizeTimestamp($row['created_at'] ?? null);
            $updatedAt = LegacySchemaHelper::normalizeTimestamp($row['updated_at'] ?? null, $createdAt);

            $stmt?->execute([
                'id' => $id,
                'jenis' => $jenis,
                'tahun' => LegacySchemaHelper::normalizeYear($row['tahun'] ?? 0, 2026),
                'kode_faskes' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['kode_faskes'] ?? '')), 40),
                'nama_faskes' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['nama_faskes'] ?? '')), 200),
                'kab_kota' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['kab_kota'] ?? '')), 120),
                'alamat' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['alamat'] ?? null), 255),
                'kecamatan' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['kecamatan'] ?? null), 120),
                'kelurahan' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['kelurahan'] ?? null), 120),
                'berkas_status' => LegacySchemaHelper::normalizePenunjangStatus($row['berkas_status'] ?? ''),
                'self_assessment' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['self_assessment'] ?? '')), 60),
                'tgl_rekredensialing' => LegacySchemaHelper::normalizeDate($row['tgl_rekredensialing'] ?? null),
                'rekred_berkas_status' => LegacySchemaHelper::normalizePenunjangStatus($row['rekred_berkas_status'] ?? ''),
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);

            $this->validPenunjangIds[$id] = true;
            $migrated++;
        }

        $note = $normalizedStatusCount > 0
            ? sprintf("%d baris status kosong '' diubah menjadi 'BELUM'", $normalizedStatusCount)
            : '';
        $this->recordStat('rk_penunjang', count($rows), $migrated, note: $note);
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRkPenunjangNilai(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rk_penunjang_nilai'])) {
            $this->recordStat('rk_penunjang_nilai', 0, 0, note: 'Tabel tidak ada di DB sumber (aman dilewati)');
            return;
        }

        $rows = $srcPdo->query('SELECT * FROM rk_penunjang_nilai ORDER BY id ASC')->fetchAll();
        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rk_penunjang_nilai (id, penunjang_id, item_key, status, tanggal, catatan) '
            . 'VALUES (:id, :penunjang_id, :item_key, :status, :tanggal, :catatan)'
        );

        $migrated = 0;
        $skippedOrphans = 0;
        $nulledStatus = 0;

        foreach ($rows as $row) {
            $penunjangId = (int) ($row['penunjang_id'] ?? 0);
            if (!isset($this->validPenunjangIds[$penunjangId])) {
                $skippedOrphans++;
                continue;
            }

            $status = LegacySchemaHelper::normalizePenunjangNilaiStatus($row['status'] ?? '');
            if ($status === null) {
                $nulledStatus++;
            }

            $stmt?->execute([
                'id' => LegacySchemaHelper::clampInt($row['id'] ?? 0, 1),
                'penunjang_id' => $penunjangId,
                'item_key' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['item_key'] ?? '')), 40),
                'status' => $status,
                'tanggal' => LegacySchemaHelper::normalizeDate($row['tanggal'] ?? null),
                'catatan' => LegacySchemaHelper::truncateUtf8($this->nullableString($row['catatan'] ?? null), 255),
            ]);
            $migrated++;
        }

        $notes = [];
        if ($skippedOrphans > 0) {
            $notes[] = sprintf('%d orphan penunjang_id disaring', $skippedOrphans);
        }
        if ($nulledStatus > 0) {
            $notes[] = sprintf("%d status '' diubah ke NULL", $nulledStatus);
        }

        $this->recordStat(
            'rk_penunjang_nilai',
            count($rows),
            $migrated,
            skippedOrphans: $skippedOrphans,
            note: implode('; ', $notes)
        );
    }

    /** @param array<string, bool> $srcTables */
    private function migrateRkPenunjangBerkas(PDO $srcPdo, ?PDO $tgtPdo, array $srcTables): void
    {
        if (!isset($srcTables['rk_penunjang_berkas'])) {
            $this->recordStat('rk_penunjang_berkas', 0, 0, note: 'Tabel tidak ada di DB sumber (aman dilewati)');
            return;
        }

        $rows = $srcPdo->query('SELECT * FROM rk_penunjang_berkas ORDER BY id ASC')->fetchAll();
        $stmt = $tgtPdo?->prepare(
            'INSERT INTO rk_penunjang_berkas ('
            . 'id, penunjang_id, jenis, item_key, nama_asli, nama_simpan, mime_type, ukuran, uploaded_by, created_at'
            . ') VALUES ('
            . ':id, :penunjang_id, :jenis, :item_key, :nama_asli, :nama_simpan, :mime_type, :ukuran, :uploaded_by, :created_at'
            . ')'
        );

        $migrated = 0;
        $skippedOrphans = 0;
        $nulledUsers = 0;

        foreach ($rows as $row) {
            $penunjangId = (int) ($row['penunjang_id'] ?? 0);
            if (!isset($this->validPenunjangIds[$penunjangId])) {
                $skippedOrphans++;
                continue;
            }

            $rawUid = $row['uploaded_by'] ?? null;
            $uid = $this->resolveValidUserId($rawUid);
            if ($rawUid !== null && $rawUid !== '' && $uid === null) {
                $nulledUsers++;
            }

            $jenis = strtoupper(trim((string) ($row['jenis'] ?? 'APOTEK')));
            if (!in_array($jenis, ['APOTEK', 'LAB', 'OPTIK'], true)) {
                $jenis = 'APOTEK';
            }

            $stmt?->execute([
                'id' => LegacySchemaHelper::clampInt($row['id'] ?? 0, 1),
                'penunjang_id' => $penunjangId,
                'jenis' => $jenis,
                'item_key' => LegacySchemaHelper::truncateUtf8(trim((string) ($row['item_key'] ?? '')), 40),
                'nama_asli' => LegacySchemaHelper::truncateUtf8((string) ($row['nama_asli'] ?? ''), 255),
                'nama_simpan' => LegacySchemaHelper::truncateUtf8((string) ($row['nama_simpan'] ?? ''), 255),
                'mime_type' => LegacySchemaHelper::truncateUtf8((string) ($row['mime_type'] ?? 'application/octet-stream'), 120),
                'ukuran' => LegacySchemaHelper::clampInt($row['ukuran'] ?? 0, 0),
                'uploaded_by' => $uid,
                'created_at' => LegacySchemaHelper::normalizeTimestamp($row['created_at'] ?? null),
            ]);
            $migrated++;
        }

        $notes = [];
        if ($skippedOrphans > 0) {
            $notes[] = sprintf('%d orphan penunjang_id disaring', $skippedOrphans);
        }
        if ($nulledUsers > 0) {
            $notes[] = sprintf('%d uploaded_by tidak valid/negatif di-NULL-kan', $nulledUsers);
        }

        $this->recordStat(
            'rk_penunjang_berkas',
            count($rows),
            $migrated,
            skippedOrphans: $skippedOrphans,
            nulledRefs: $nulledUsers,
            note: implode('; ', $notes)
        );
    }

    private function resolveValidUserId(mixed $rawUserId): ?int
    {
        if (!is_numeric($rawUserId)) {
            return null;
        }

        $id = (int) $rawUserId;
        if ($id <= 0 || !isset($this->validUserIds[$id])) {
            return null;
        }

        return $id;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $str = trim((string) $value);

        return $str === '' ? null : $str;
    }

    private function recordStat(
        string $table,
        int $sourceRows,
        int $migratedRows,
        int $skippedOrphans = 0,
        int $dedupDropped = 0,
        int $nulledRefs = 0,
        string $note = '',
    ): void {
        $this->tableStats[$table] = [
            'table' => $table,
            'source_rows' => $sourceRows,
            'migrated_rows' => $migratedRows,
            'skipped_orphans' => $skippedOrphans,
            'dedup_dropped' => $dedupDropped,
            'nulled_refs' => $nulledRefs,
            'note' => $note,
        ];
    }
}
