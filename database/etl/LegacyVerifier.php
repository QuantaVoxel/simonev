<?php

declare(strict_types=1);

namespace Database\Etl;

use App\Core\Config;
use PDO;
use RuntimeException;

/**
 * Verifikator pasca-ETL migrasi data lama -> skema v2.
 * Memeriksa:
 * 1. Audit Row Count Parity seluruh tabel utama (DATABASE-SCHEME.md Bagian 4.4)
 * 2. Paritas agregat moneter SUM(nilai_tagihan) & SUM(selisih_kurang_lebih)
 * 3. Keberadaan berkas fisik rk_berkas.nama_file & rk_penunjang_berkas.nama_simpan di storage/uploads/
 */
final class LegacyVerifier
{
    /** @var array<string, mixed> */
    private readonly array $dbConfig;

    /**
     * @param array<string, mixed>|null $dbConfig
     */
    public function __construct(
        private readonly string $basePath,
        private readonly string $sourceDb,
        private readonly string $targetDb,
        private readonly int $cutoverYear,
        private readonly int $cutoverMonth,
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
     * Menjalankan audit paritas lengkap antara database sumber dan target.
     *
     * @return array{
     *     ok: bool,
     *     source_db: string,
     *     target_db: string,
     *     row_parity: array<int, array{table: string, source_raw: int, expected: int, actual: int, match: bool, note: string}>,
     *     monetary_parity: array<int, array{label: string, source_raw: string, expected: string, actual: string, match: bool, note: string}>,
     *     files: array{
     *         uploads_dir: string,
     *         berkas: array{total: int, found: int, missing_count: int, missing: array<int, array<string, mixed>>},
     *         penunjang_berkas: array{total: int, found: int, missing_count: int, missing: array<int, array<string, mixed>>},
     *         ok: bool
     *     }
     * }
     */
    public function verify(bool $skipFileCheck = false): array
    {
        LegacySchemaHelper::assertCli();

        $srcPdo = $this->sourcePdo ?? LegacySchemaHelper::connectDatabase($this->dbConfig, $this->sourceDb, true);
        if ($this->sourcePdo !== null) {
            LegacySchemaHelper::enforceReadOnlySession($srcPdo);
        }
        $tgtPdo = $this->targetPdo ?? LegacySchemaHelper::connectDatabase($this->dbConfig, $this->targetDb, false);

        $srcTables = LegacySchemaHelper::listTables($srcPdo, $this->sourceDb);
        $tgtTables = LegacySchemaHelper::listTables($tgtPdo, $this->targetDb);

        $missingTarget = [];
        foreach (LegacySchemaHelper::EXPECTED_TARGET_TABLES as $expectedTable) {
            if (!isset($tgtTables[$expectedTable])) {
                $missingTarget[] = $expectedTable;
            }
        }
        if ($missingTarget !== []) {
            throw new RuntimeException(sprintf(
                'Database target "%s" belum memiliki skema v2 lengkap (tabel belum ada: %s).',
                $this->targetDb,
                implode(', ', $missingTarget)
            ));
        }

        $rowParity = $this->checkRowParity($srcPdo, $tgtPdo, $srcTables);
        $monetaryParity = $this->checkMonetaryParity($srcPdo, $tgtPdo, $srcTables);
        $files = $this->checkPhysicalFiles($tgtPdo);

        $allRowsMatch = true;
        foreach ($rowParity as $item) {
            if (!$item['match']) {
                $allRowsMatch = false;
                break;
            }
        }

        $allMoneyMatch = true;
        foreach ($monetaryParity as $item) {
            if (!$item['match']) {
                $allMoneyMatch = false;
                break;
            }
        }

        $ok = $allRowsMatch && $allMoneyMatch && ($skipFileCheck || $files['ok']);

        return [
            'ok' => $ok,
            'source_db' => $this->sourceDb,
            'target_db' => $this->targetDb,
            'row_parity' => $rowParity,
            'monetary_parity' => $monetaryParity,
            'files' => $files,
        ];
    }

    /**
     * Memverifikasi keberadaan file fisik berdasarkan daftar berkas di database tertentu
     * (dipakai oleh mode verifikasi target maupun pratinjau dry-run pada sumber).
     *
     * @param array<string, bool>|null $sourceTablesOverride
     * @param array<int, bool>|null $validFaskesIds
     * @param array<int, bool>|null $validPenunjangIds
     * @return array{
     *     uploads_dir: string,
     *     berkas: array{total: int, found: int, missing_count: int, missing: array<int, array<string, mixed>>},
     *     penunjang_berkas: array{total: int, found: int, missing_count: int, missing: array<int, array<string, mixed>>},
     *     ok: bool
     * }
     */
    public function checkPhysicalFiles(
        PDO $pdo,
        ?array $sourceTablesOverride = null,
        ?array $validFaskesIds = null,
        ?array $validPenunjangIds = null,
    ): array {
        $uploadsDir = $this->resolveUploadsDir();
        $berkasDir = $uploadsDir . '/berkas';
        $penunjangDir = $uploadsDir . '/penunjang';

        $berkasStats = ['total' => 0, 'found' => 0, 'missing_count' => 0, 'missing' => []];
        $penunjangStats = ['total' => 0, 'found' => 0, 'missing_count' => 0, 'missing' => []];

        if ($sourceTablesOverride === null || isset($sourceTablesOverride['rk_berkas'])) {
            $stmt = $pdo->query('SELECT id, faskes_id, jenis, nama_file, nama_asli FROM rk_berkas ORDER BY id ASC');
            foreach ($stmt !== false ? $stmt->fetchAll() : [] as $row) {
                $faskesId = (int) ($row['faskes_id'] ?? 0);
                if ($validFaskesIds !== null && !isset($validFaskesIds[$faskesId])) {
                    continue;
                }
                $berkasStats['total']++;
                $stored = (string) ($row['nama_file'] ?? '');
                $safeName = basename($stored);
                $fullPath = $berkasDir . '/' . $safeName;
                if ($stored !== '' && $safeName === $stored && is_file($fullPath)) {
                    $berkasStats['found']++;
                } else {
                    $berkasStats['missing_count']++;
                    $berkasStats['missing'][] = [
                        'id' => (int) ($row['id'] ?? 0),
                        'ref_id' => $faskesId,
                        'nama_asli' => (string) ($row['nama_asli'] ?? ''),
                        'file' => $stored,
                        'expected_path' => $fullPath,
                    ];
                }
            }
        }

        if ($sourceTablesOverride === null || isset($sourceTablesOverride['rk_penunjang_berkas'])) {
            $stmt = $pdo->query('SELECT id, penunjang_id, jenis, nama_simpan, nama_asli FROM rk_penunjang_berkas ORDER BY id ASC');
            foreach ($stmt !== false ? $stmt->fetchAll() : [] as $row) {
                $penunjangId = (int) ($row['penunjang_id'] ?? 0);
                if ($validPenunjangIds !== null && !isset($validPenunjangIds[$penunjangId])) {
                    continue;
                }
                $penunjangStats['total']++;
                $stored = (string) ($row['nama_simpan'] ?? '');
                $safeName = basename($stored);
                $fullPath = $penunjangDir . '/' . $safeName;
                if ($stored !== '' && $safeName === $stored && is_file($fullPath)) {
                    $penunjangStats['found']++;
                } else {
                    $penunjangStats['missing_count']++;
                    $penunjangStats['missing'][] = [
                        'id' => (int) ($row['id'] ?? 0),
                        'ref_id' => $penunjangId,
                        'nama_asli' => (string) ($row['nama_asli'] ?? ''),
                        'file' => $stored,
                        'expected_path' => $fullPath,
                    ];
                }
            }
        }

        return [
            'uploads_dir' => $uploadsDir,
            'berkas' => $berkasStats,
            'penunjang_berkas' => $penunjangStats,
            'ok' => ($berkasStats['missing_count'] === 0 && $penunjangStats['missing_count'] === 0),
        ];
    }

    public function resolveUploadsDir(): string
    {
        $raw = $this->uploadsDir ?? ($this->basePath . '/storage/uploads');
        return rtrim(str_replace('\\', '/', $raw), '/');
    }

    /**
     * @param array<string, bool> $srcTables
     * @return array<int, array{table: string, source_raw: int, expected: int, actual: int, match: bool, note: string}>
     */
    private function checkRowParity(PDO $srcPdo, PDO $tgtPdo, array $srcTables): array
    {
        $validUsers = $this->fetchIdSet($srcPdo, $srcTables, 'users', 'id');
        $validParticipants = $this->fetchIdSet($srcPdo, $srcTables, 'participants', 'id');
        $validBu = $this->fetchIdSet($srcPdo, $srcTables, 'master_badan_usaha', 'id_bu');
        $validFaskes = $this->fetchIdSet($srcPdo, $srcTables, 'rk_faskes', 'id');
        $validItems = $this->fetchIdSet($srcPdo, $srcTables, 'rk_item', 'id');
        $validFkrtlItems = $this->fetchIdSet($srcPdo, $srcTables, 'rk_fkrtl_item', 'id');
        $validPenunjang = $this->fetchIdSet($srcPdo, $srcTables, 'rk_penunjang', 'id');

        $results = [];

        // 1. users
        $results[] = $this->simpleCountParity('users', $srcPdo, $tgtPdo, $srcTables);

        // 2. pengaturan (eksklusi rk_tahun_migrated_2026 & gabung alias kunci lama)
        $srcPengRaw = isset($srcTables['pengaturan']) ? LegacySchemaHelper::countTableRows($srcPdo, 'pengaturan') : 0;
        $expPeng = 0;
        if (isset($srcTables['pengaturan'])) {
            $pengRows = $srcPdo->query('SELECT * FROM pengaturan')->fetchAll();
            $transformed = LegacySchemaHelper::transformPengaturanRows($pengRows, $validUsers);
            $expPeng = count($transformed['rows']);
        }
        $actPeng = LegacySchemaHelper::countTableRows($tgtPdo, 'pengaturan');
        $results[] = [
            'table' => 'pengaturan',
            'source_raw' => $srcPengRaw,
            'expected' => $expPeng,
            'actual' => $actPeng,
            'match' => $this->matchesOrSeeded($expPeng, $actPeng, true),
            'note' => $srcPengRaw !== $expPeng
                ? sprintf('(%d kunci lama dipetakan/dibuang)', $srcPengRaw - $expPeng)
                : ($expPeng === 0 && $actPeng > 0 ? 'Memakai CoreSeeder target' : ''),
        ];

        // 3. officers & pkp_rekap_bu
        $srcOfficers = isset($srcTables['officers']) ? LegacySchemaHelper::countTableRows($srcPdo, 'officers') : 0;
        $actOfficers = LegacySchemaHelper::countTableRows($tgtPdo, 'officers');
        $actPkpRekap = LegacySchemaHelper::countTableRows($tgtPdo, 'pkp_rekap_bu');
        $results[] = [
            'table' => 'officers',
            'source_raw' => $srcOfficers,
            'expected' => $srcOfficers,
            'actual' => $actOfficers,
            'match' => $srcOfficers === $actOfficers,
            'note' => '',
        ];
        $results[] = [
            'table' => 'pkp_rekap_bu',
            'source_raw' => $srcOfficers,
            'expected' => $srcOfficers,
            'actual' => $actPkpRekap,
            'match' => $srcOfficers === $actPkpRekap,
            'note' => sprintf('Periode cutover %04d-%02d', $this->cutoverYear, $this->cutoverMonth),
        ];

        // 4. rekap_pn
        $results[] = $this->simpleCountParity('rekap_pn', $srcPdo, $tgtPdo, $srcTables);

        // 5. participants
        $results[] = $this->simpleCountParity('participants', $srcPdo, $tgtPdo, $srcTables);

        // 6. message_templates
        $srcTpl = isset($srcTables['message_templates']) ? LegacySchemaHelper::countTableRows($srcPdo, 'message_templates') : 0;
        $actTpl = LegacySchemaHelper::countTableRows($tgtPdo, 'message_templates');
        $results[] = [
            'table' => 'message_templates',
            'source_raw' => $srcTpl,
            'expected' => $srcTpl,
            'actual' => $actTpl,
            'match' => $this->matchesOrSeeded($srcTpl, $actTpl, true),
            'note' => ($srcTpl === 0 && $actTpl > 0) ? 'Memakai CoreSeeder target' : '',
        ];

        // 7. message_log (saring orphan participant_id)
        $results[] = $this->filteredCountParity(
            'message_log',
            $srcPdo,
            $tgtPdo,
            $srcTables,
            'SELECT participant_id FROM message_log',
            static fn (array $r): bool => isset($validParticipants[(int) ($r['participant_id'] ?? 0)]),
            'orphan participant_id disaring'
        );

        // 8. master_badan_usaha
        $results[] = $this->simpleCountParity('master_badan_usaha', $srcPdo, $tgtPdo, $srcTables);

        // 9. master_sub_unit (saring orphan id_bu)
        $results[] = $this->filteredCountParity(
            'master_sub_unit',
            $srcPdo,
            $tgtPdo,
            $srcTables,
            'SELECT id_bu FROM master_sub_unit',
            static fn (array $r): bool => isset($validBu[(int) ($r['id_bu'] ?? 0)]),
            'orphan id_bu disaring'
        );

        // 10. rekap_pdtt_bu (deduplikasi MAX(id_rekap))
        $srcPdttRaw = 0;
        $expPdtt = 0;
        $pdttNote = '';
        if (isset($srcTables['rekap_pdtt_bu'])) {
            $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'rekap_pdtt_bu');
            $rawRows = $srcPdo->query('SELECT id_rekap, nama_badan_usaha, bulan, waktu_simpan, selisih_kurang_lebih'
                . (isset($cols['tahun']) ? ', tahun' : '') . ' FROM rekap_pdtt_bu')->fetchAll();
            $srcPdttRaw = count($rawRows);
            $dedup = LegacySchemaHelper::deduplicateRekapPdtt($rawRows, isset($cols['tahun']), $this->cutoverYear);
            $expPdtt = count($dedup['rows']);
            if ($dedup['dropped_duplicates'] > 0 || $dedup['skipped_invalid_month'] > 0) {
                $pdttNote = sprintf(
                    'dedup=%d, bulan_invalid=%d',
                    $dedup['dropped_duplicates'],
                    $dedup['skipped_invalid_month']
                );
            }
        }
        $actPdtt = LegacySchemaHelper::countTableRows($tgtPdo, 'rekap_pdtt_bu');
        $results[] = [
            'table' => 'rekap_pdtt_bu',
            'source_raw' => $srcPdttRaw,
            'expected' => $expPdtt,
            'actual' => $actPdtt,
            'match' => $expPdtt === $actPdtt,
            'note' => $pdttNote,
        ];

        // 11. rk_faskes
        $results[] = $this->simpleCountParity('rk_faskes', $srcPdo, $tgtPdo, $srcTables);

        // 12. rk_item
        $srcItem = isset($srcTables['rk_item']) ? LegacySchemaHelper::countTableRows($srcPdo, 'rk_item') : 0;
        $actItem = LegacySchemaHelper::countTableRows($tgtPdo, 'rk_item');
        $results[] = [
            'table' => 'rk_item',
            'source_raw' => $srcItem,
            'expected' => $srcItem,
            'actual' => $actItem,
            'match' => $this->matchesOrSeeded($srcItem, $actItem, true),
            'note' => ($srcItem === 0 && $actItem > 0) ? 'Memakai CoreSeeder target' : '',
        ];

        // 13. rk_faskes_item
        $results[] = $this->filteredCountParity(
            'rk_faskes_item',
            $srcPdo,
            $tgtPdo,
            $srcTables,
            'SELECT faskes_id, item_id FROM rk_faskes_item',
            static fn (array $r): bool => isset($validFaskes[(int) ($r['faskes_id'] ?? 0)])
                && isset($validItems[(int) ($r['item_id'] ?? 0)]),
            'orphan faskes/item disaring'
        );

        // 14. rk_fkrtl_item
        $srcFkrtlItem = isset($srcTables['rk_fkrtl_item']) ? LegacySchemaHelper::countTableRows($srcPdo, 'rk_fkrtl_item') : 0;
        $actFkrtlItem = LegacySchemaHelper::countTableRows($tgtPdo, 'rk_fkrtl_item');
        $results[] = [
            'table' => 'rk_fkrtl_item',
            'source_raw' => $srcFkrtlItem,
            'expected' => $srcFkrtlItem,
            'actual' => $actFkrtlItem,
            'match' => $this->matchesOrSeeded($srcFkrtlItem, $actFkrtlItem, true),
            'note' => ($srcFkrtlItem === 0 && $actFkrtlItem > 0) ? 'Memakai CoreSeeder target' : '',
        ];

        // 15. rk_fkrtl_nilai
        $results[] = $this->filteredCountParity(
            'rk_fkrtl_nilai',
            $srcPdo,
            $tgtPdo,
            $srcTables,
            'SELECT faskes_id, item_id FROM rk_fkrtl_nilai',
            static fn (array $r): bool => isset($validFaskes[(int) ($r['faskes_id'] ?? 0)])
                && isset($validFkrtlItems[(int) ($r['item_id'] ?? 0)]),
            'orphan faskes/item disaring'
        );

        // 16. rk_fkrtl_layanan
        $results[] = $this->filteredCountParity(
            'rk_fkrtl_layanan',
            $srcPdo,
            $tgtPdo,
            $srcTables,
            'SELECT faskes_id, bagian FROM rk_fkrtl_layanan',
            static fn (array $r): bool => isset($validFaskes[(int) ($r['faskes_id'] ?? 0)])
                && in_array(strtoupper(trim((string) ($r['bagian'] ?? ''))), ['B', 'C', 'D', 'E'], true),
            'orphan faskes disaring'
        );

        // 17. rk_fkrtl_profil
        $results[] = $this->filteredCountParity(
            'rk_fkrtl_profil',
            $srcPdo,
            $tgtPdo,
            $srcTables,
            'SELECT faskes_id FROM rk_fkrtl_profil',
            static fn (array $r): bool => isset($validFaskes[(int) ($r['faskes_id'] ?? 0)]),
            'orphan faskes disaring'
        );

        // 18. rk_berkas
        $results[] = $this->filteredCountParity(
            'rk_berkas',
            $srcPdo,
            $tgtPdo,
            $srcTables,
            'SELECT faskes_id FROM rk_berkas',
            static fn (array $r): bool => isset($validFaskes[(int) ($r['faskes_id'] ?? 0)]),
            'orphan faskes disaring'
        );

        // 19. rk_penunjang
        $results[] = $this->simpleCountParity('rk_penunjang', $srcPdo, $tgtPdo, $srcTables);

        // 20. rk_penunjang_nilai
        $results[] = $this->filteredCountParity(
            'rk_penunjang_nilai',
            $srcPdo,
            $tgtPdo,
            $srcTables,
            'SELECT penunjang_id FROM rk_penunjang_nilai',
            static fn (array $r): bool => isset($validPenunjang[(int) ($r['penunjang_id'] ?? 0)]),
            'orphan penunjang disaring'
        );

        // 21. rk_penunjang_berkas
        $results[] = $this->filteredCountParity(
            'rk_penunjang_berkas',
            $srcPdo,
            $tgtPdo,
            $srcTables,
            'SELECT penunjang_id FROM rk_penunjang_berkas',
            static fn (array $r): bool => isset($validPenunjang[(int) ($r['penunjang_id'] ?? 0)]),
            'orphan penunjang disaring'
        );

        return $results;
    }

    /**
     * @param array<string, bool> $srcTables
     * @return array<int, array{label: string, source_raw: string, expected: string, actual: string, match: bool, note: string}>
     */
    private function checkMonetaryParity(PDO $srcPdo, PDO $tgtPdo, array $srcTables): array
    {
        $out = [];

        // 1. SUM(nilai_tagihan) pada participants
        $srcPartCents = 0;
        if (isset($srcTables['participants'])) {
            $rows = $srcPdo->query('SELECT nilai_tagihan FROM participants')->fetchAll();
            foreach ($rows as $r) {
                $srcPartCents += LegacySchemaHelper::decimalToCents($r['nilai_tagihan'] ?? 0);
            }
        }
        $tgtPartSum = $tgtPdo->query('SELECT COALESCE(SUM(nilai_tagihan), 0.00) FROM participants')->fetchColumn();
        $tgtPartCents = LegacySchemaHelper::decimalToCents($tgtPartSum);

        $out[] = [
            'label' => 'participants.SUM(nilai_tagihan)',
            'source_raw' => LegacySchemaHelper::formatCents($srcPartCents),
            'expected' => LegacySchemaHelper::formatCents($srcPartCents),
            'actual' => LegacySchemaHelper::formatCents($tgtPartCents),
            'match' => $srcPartCents === $tgtPartCents,
            'note' => '',
        ];

        // 2. SUM(selisih_kurang_lebih) pada rekap_pdtt_bu
        $rawPdttCents = 0;
        $dedupPdttCents = 0;
        $droppedDup = 0;
        if (isset($srcTables['rekap_pdtt_bu'])) {
            $cols = LegacySchemaHelper::listColumns($srcPdo, $this->sourceDb, 'rekap_pdtt_bu');
            $rawRows = $srcPdo->query('SELECT id_rekap, nama_badan_usaha, bulan, waktu_simpan, selisih_kurang_lebih'
                . (isset($cols['tahun']) ? ', tahun' : '') . ' FROM rekap_pdtt_bu')->fetchAll();
            $dedup = LegacySchemaHelper::deduplicateRekapPdtt($rawRows, isset($cols['tahun']), $this->cutoverYear);
            $rawPdttCents = $dedup['raw_selisih_cents'];
            $dedupPdttCents = $dedup['dedup_selisih_cents'];
            $droppedDup = $dedup['dropped_duplicates'];
        }
        $tgtPdttSum = $tgtPdo->query('SELECT COALESCE(SUM(selisih_kurang_lebih), 0.00) FROM rekap_pdtt_bu')->fetchColumn();
        $tgtPdttCents = LegacySchemaHelper::decimalToCents($tgtPdttSum);

        $out[] = [
            'label' => 'rekap_pdtt_bu.SUM(selisih_kurang_lebih)',
            'source_raw' => LegacySchemaHelper::formatCents($rawPdttCents),
            'expected' => LegacySchemaHelper::formatCents($dedupPdttCents),
            'actual' => LegacySchemaHelper::formatCents($tgtPdttCents),
            'match' => $dedupPdttCents === $tgtPdttCents,
            'note' => $droppedDup > 0
                ? sprintf('Pasca-deduplikasi MAX(id_rekap), %d baris duplikat diabaikan', $droppedDup)
                : '',
        ];

        return $out;
    }

    /**
     * @param array<string, bool> $srcTables
     * @return array{table: string, source_raw: int, expected: int, actual: int, match: bool, note: string}
     */
    private function simpleCountParity(string $table, PDO $srcPdo, PDO $tgtPdo, array $srcTables): array
    {
        $srcCount = isset($srcTables[$table]) ? LegacySchemaHelper::countTableRows($srcPdo, $table) : 0;
        $tgtCount = LegacySchemaHelper::countTableRows($tgtPdo, $table);

        return [
            'table' => $table,
            'source_raw' => $srcCount,
            'expected' => $srcCount,
            'actual' => $tgtCount,
            'match' => $srcCount === $tgtCount,
            'note' => !isset($srcTables[$table]) ? 'Tabel tidak ada di DB sumber' : '',
        ];
    }

    /**
     * @param array<string, bool> $srcTables
     * @param callable(array<string, mixed>): bool $predicate
     * @return array{table: string, source_raw: int, expected: int, actual: int, match: bool, note: string}
     */
    private function filteredCountParity(
        string $table,
        PDO $srcPdo,
        PDO $tgtPdo,
        array $srcTables,
        string $selectSql,
        callable $predicate,
        string $filterLabel,
    ): array {
        $rawCount = 0;
        $expectedCount = 0;
        if (isset($srcTables[$table])) {
            $rows = $srcPdo->query($selectSql)->fetchAll();
            $rawCount = count($rows);
            foreach ($rows as $row) {
                if ($predicate($row)) {
                    $expectedCount++;
                }
            }
        }
        $actualCount = LegacySchemaHelper::countTableRows($tgtPdo, $table);
        $skipped = $rawCount - $expectedCount;

        return [
            'table' => $table,
            'source_raw' => $rawCount,
            'expected' => $expectedCount,
            'actual' => $actualCount,
            'match' => $expectedCount === $actualCount,
            'note' => !isset($srcTables[$table])
                ? 'Tabel tidak ada di DB sumber'
                : ($skipped > 0 ? sprintf('%d %s', $skipped, $filterLabel) : ''),
        ];
    }

    private function matchesOrSeeded(int $expected, int $actual, bool $allowCoreSeedWhenSourceEmpty): bool
    {
        if ($expected === $actual) {
            return true;
        }

        return $allowCoreSeedWhenSourceEmpty && $expected === 0 && $actual > 0;
    }

    /**
     * @param array<string, bool> $tables
     * @return array<int, bool>
     */
    private function fetchIdSet(PDO $pdo, array $tables, string $table, string $col): array
    {
        if (!isset($tables[$table])) {
            return [];
        }

        $qTable = LegacySchemaHelper::quoteIdentifier($table, 'tabel');
        $qCol = LegacySchemaHelper::quoteIdentifier($col, 'kolom');
        $stmt = $pdo->query("SELECT {$qCol} FROM {$qTable}");

        $set = [];
        foreach ($stmt !== false ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [] as $val) {
            $id = (int) $val;
            if ($id > 0) {
                $set[$id] = true;
            }
        }

        return $set;
    }
}
