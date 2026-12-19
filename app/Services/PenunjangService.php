<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Penunjang;
use App\Models\PenunjangBerkas;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service bisnis & transaksi PDO modul Faskes Penunjang (APOTEK, LAB, OPTIK).
 * Bebas auto-seed data nyata, bebas DDL runtime, dan memakai status skema v2 (BELUM / NULL).
 */
final class PenunjangService
{
    public const DEFAULT_PER_PAGE = 25;

    /** @var array<int, string> */
    public const VALID_BERKAS_STATUS = ['BELUM', 'LENGKAP', 'TIDAK_LENGKAP'];

    /** @var array<int, string> */
    public const VALID_ITEM_STATUS = ['ADA', 'TIDAK_ADA'];

    /** @var array<string, array{label: string, badge_class: string}> */
    public const BERKAS_STATUS_META = [
        'LENGKAP' => ['label' => 'Lengkap', 'badge_class' => 'smv-badge-success'],
        'TIDAK_LENGKAP' => ['label' => 'Tidak Lengkap', 'badge_class' => 'smv-badge-danger'],
        'BELUM' => ['label' => 'Belum Dicek', 'badge_class' => 'smv-badge-neutral'],
    ];

    private readonly Penunjang $penunjang;
    private readonly PenunjangBerkas $penunjangBerkas;
    private readonly YanfaskesKelengkapanService $kelengkapan;
    private readonly UploadService $uploadService;

    public function __construct(
        ?Penunjang $penunjang = null,
        ?PenunjangBerkas $penunjangBerkas = null,
        ?YanfaskesKelengkapanService $kelengkapan = null,
        ?UploadService $uploadService = null,
    ) {
        $this->penunjang = $penunjang ?? new Penunjang();
        $this->penunjangBerkas = $penunjangBerkas ?? new PenunjangBerkas();
        $this->kelengkapan = $kelengkapan ?? new YanfaskesKelengkapanService();
        $this->uploadService = $uploadService ?? new UploadService();
    }

    public static function normalizeJenis(?string $raw): string
    {
        $norm = strtoupper(trim((string) $raw));
        return in_array($norm, YanfaskesKelengkapanService::PENUNJANG_JENIS, true) ? $norm : 'APOTEK';
    }

    public static function normalizeBerkasStatus(mixed $raw): string
    {
        $norm = strtoupper(trim((string) $raw));
        return in_array($norm, self::VALID_BERKAS_STATUS, true) ? $norm : 'BELUM';
    }

    public static function normalizeItemStatus(mixed $raw): ?string
    {
        $norm = strtoupper(trim((string) $raw));
        return in_array($norm, self::VALID_ITEM_STATUS, true) ? $norm : null;
    }

    public static function normalizeDate(mixed $raw): ?string
    {
        $val = trim((string) $raw);
        if ($val === '' || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $val, $m) !== 1) {
            return null;
        }

        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $val;
    }

    /**
     * @return array{label: string, badge_class: string}
     */
    public static function berkasStatusBadge(mixed $status): array
    {
        $norm = self::normalizeBerkasStatus($status);
        return self::BERKAS_STATUS_META[$norm];
    }

    public static function formatTanggal(?string $date): string
    {
        $norm = self::normalizeDate($date);
        if ($norm === null) {
            return '';
        }

        [$y, $m, $d] = explode('-', $norm);
        return $d . '/' . $m . '/' . $y;
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }

        return round($bytes / (1024 * 1024), 2) . ' MB';
    }

    /**
     * Mengambil daftar penunjang terfilter, status kelengkapan otomatis, jumlah lampiran,
     * serta metadata paginasi 25 baris/halaman.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getListData(
        string $jenis,
        int $tahun,
        array $filters = [],
        int $page = 1,
        int $perPage = self::DEFAULT_PER_PAGE,
    ): array {
        $normJenis = self::normalizeJenis($jenis);
        $meta = YanfaskesKelengkapanService::penunjangMeta($normJenis);

        $fKab = trim((string) ($filters['kab'] ?? ''));
        $rawStatus = strtoupper(trim((string) ($filters['status'] ?? '')));
        $fStatus = in_array($rawStatus, self::VALID_BERKAS_STATUS, true) ? $rawStatus : '';
        $rawKl = strtoupper(trim((string) ($filters['kl'] ?? '')));
        $fKl = array_key_exists($rawKl, YanfaskesKelengkapanService::STATUS_META) ? $rawKl : '';
        $fSearch = trim((string) ($filters['q'] ?? ''));

        $allRows = $this->penunjang->listFiltered($normJenis, $tahun, $fKab, $fStatus, $fSearch);
        $klMapAll = $this->kelengkapan->calculatePenunjang($allRows);

        $filteredRows = [];
        foreach ($allRows as $row) {
            $pid = (int) $row['id'];
            $kl = $klMapAll[$pid] ?? $this->kelengkapan->computeStatus(count($meta['items'] ?? []), 0, 0);
            if ($fKl !== '' && ($kl['status'] ?? '') !== $fKl) {
                continue;
            }
            $filteredRows[] = $row;
        }

        $safePerPage = max(1, $perPage);
        $total = count($filteredRows);
        $totalPages = max(1, (int) ceil($total / $safePerPage));
        $safePage = min($totalPages, max(1, $page));
        $offset = ($safePage - 1) * $safePerPage;
        $pagedRows = array_slice($filteredRows, $offset, $safePerPage);

        $pagedIds = array_map(static fn (array $r): int => (int) $r['id'], $pagedRows);
        $berkasCounts = $this->penunjang->countAttachmentsByPenunjang($pagedIds);

        return [
            'jenis' => $normJenis,
            'tahun' => $tahun,
            'meta' => $meta,
            'filters' => [
                'q' => $fSearch,
                'kab' => $fKab,
                'kl' => $fKl,
                'status' => $fStatus,
            ],
            'kabList' => $this->penunjang->distinctKabKotaByJenis($normJenis, $tahun),
            'rows' => $pagedRows,
            'klMap' => $klMapAll,
            'berkasCounts' => $berkasCounts,
            'pagination' => [
                'page' => $safePage,
                'perPage' => $safePerPage,
                'total' => $total,
                'totalPages' => $totalPages,
            ],
        ];
    }

    /**
     * Mengambil data lengkap detail & checklist 1 faskes penunjang.
     *
     * @return array<string, mixed>|null
     */
    public function getDetailData(int $id, ?string $expectedJenis = null): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $row = $expectedJenis !== null
            ? $this->penunjang->findByIdAndJenis($id, self::normalizeJenis($expectedJenis))
            : $this->penunjang->findById($id);

        if ($row === null) {
            return null;
        }

        $jenis = self::normalizeJenis((string) $row['jenis']);
        $meta = YanfaskesKelengkapanService::penunjangMeta($jenis);
        $nilai = $this->penunjang->fetchNilaiDetail($id);
        $berkasMap = $this->penunjangBerkas->listGroupedByItem([$id])[$id] ?? [];
        $kl = $this->kelengkapan->calculatePenunjangRow($jenis, $nilai);

        return [
            'jenis' => $jenis,
            'tahun' => (int) $row['tahun'],
            'meta' => $meta,
            'row' => $row,
            'nilai' => $nilai,
            'berkasMap' => $berkasMap,
            'kl' => $kl,
            'kabList' => $this->penunjang->distinctKabKotaByJenis($jenis, (int) $row['tahun']),
        ];
    }

    /**
     * Menambahkan 1 data Faskes Penunjang baru.
     *
     * @param array<string, mixed> $input
     * @return array{id: int, jenis: string, tahun: int, kode_faskes: string, nama_faskes: string}
     */
    public function create(string $jenis, int $tahun, array $input): array
    {
        $normJenis = self::normalizeJenis($jenis);
        $meta = YanfaskesKelengkapanService::penunjangMeta($normJenis);
        $payload = $this->validateIdentityInput($normJenis, $meta, $input);

        if ($this->penunjang->existsKodeInYear($normJenis, $tahun, $payload['kode_faskes'])) {
            throw new InvalidArgumentException(
                sprintf('Kode Faskes "%s" sudah terdaftar pada %s tahun %d.', $payload['kode_faskes'], $meta['label'], $tahun)
            );
        }

        $newId = Database::transaction(fn (): int => $this->penunjang->create([
            'jenis' => $normJenis,
            'tahun' => $tahun,
            'kode_faskes' => $payload['kode_faskes'],
            'nama_faskes' => $payload['nama_faskes'],
            'kab_kota' => $payload['kab_kota'],
            'alamat' => $payload['alamat'],
            'kecamatan' => $payload['kecamatan'],
            'kelurahan' => $payload['kelurahan'],
            'berkas_status' => $payload['berkas_status'],
            'self_assessment' => $payload['self_assessment'],
            'tgl_rekredensialing' => $payload['tgl_rekredensialing'],
            'rekred_berkas_status' => $payload['rekred_berkas_status'],
        ]));

        return [
            'id' => $newId,
            'jenis' => $normJenis,
            'tahun' => $tahun,
            'kode_faskes' => $payload['kode_faskes'],
            'nama_faskes' => $payload['nama_faskes'],
        ];
    }

    /**
     * Memperbarui identitas & seluruh butir checklist kelengkapan berkas dalam 1 transaksi PDO.
     *
     * @param array<string, mixed> $input
     * @return array{id: int, jenis: string, tahun: int, kode_faskes: string, nama_faskes: string}
     */
    public function updateDetail(int $id, string $jenis, array $input): array
    {
        if ($id <= 0) {
            throw new RuntimeException('Data faskes penunjang tidak ditemukan.');
        }

        $normJenis = self::normalizeJenis($jenis);
        $current = $this->penunjang->findByIdAndJenis($id, $normJenis);
        if ($current === null) {
            throw new RuntimeException('Data faskes penunjang tidak ditemukan.');
        }

        $tahun = (int) $current['tahun'];
        $meta = YanfaskesKelengkapanService::penunjangMeta($normJenis);
        $payload = $this->validateIdentityInput($normJenis, $meta, $input);

        if ($this->penunjang->existsKodeInYear($normJenis, $tahun, $payload['kode_faskes'], $id)) {
            throw new InvalidArgumentException(
                sprintf('Kode Faskes "%s" sudah digunakan oleh faskes lain pada %s tahun %d.', $payload['kode_faskes'], $meta['label'], $tahun)
            );
        }

        $itemsMeta = is_array($meta['items'] ?? null) ? $meta['items'] : [];
        $statusInput = is_array($input['item_status'] ?? null) ? $input['item_status'] : [];
        $tanggalInput = is_array($input['item_tanggal'] ?? null) ? $input['item_tanggal'] : [];
        $catatanInput = is_array($input['item_catatan'] ?? null) ? $input['item_catatan'] : [];

        Database::transaction(function () use ($id, $normJenis, $payload, $itemsMeta, $statusInput, $tanggalInput, $catatanInput): void {
            $this->penunjang->updateByIdAndJenis($id, $normJenis, $payload);

            foreach (array_keys($itemsMeta) as $itemKey) {
                $status = self::normalizeItemStatus($statusInput[$itemKey] ?? null);
                $tanggal = self::normalizeDate($tanggalInput[$itemKey] ?? null);
                if ($tanggal !== null && $status === null) {
                    $status = 'ADA';
                }

                $rawCatatan = trim((string) ($catatanInput[$itemKey] ?? ''));
                $catatan = $rawCatatan !== '' ? mb_substr($rawCatatan, 0, 255, 'UTF-8') : null;

                $this->penunjang->upsertNilai($id, (string) $itemKey, $status, $tanggal, $catatan);
            }
        });

        return [
            'id' => $id,
            'jenis' => $normJenis,
            'tahun' => $tahun,
            'kode_faskes' => $payload['kode_faskes'],
            'nama_faskes' => $payload['nama_faskes'],
        ];
    }

    /**
     * Menyalin data identitas master Penunjang dari tahun sumber ke tahun target
     * dengan status baku 'BELUM' tanpa menimpa kode_faskes yang sudah ada.
     */
    public function copyYear(string $jenis, int $sourceYear, int $targetYear): int
    {
        $normJenis = self::normalizeJenis($jenis);
        $meta = YanfaskesKelengkapanService::penunjangMeta($normJenis);

        if (
            $sourceYear < YanfaskesService::MIN_YEAR
            || $sourceYear > YanfaskesService::MAX_YEAR
            || $targetYear < YanfaskesService::MIN_YEAR
            || $targetYear > YanfaskesService::MAX_YEAR
            || $sourceYear === $targetYear
        ) {
            throw new InvalidArgumentException('Tahun sumber tidak valid untuk penyalinan data.');
        }

        $sourceRows = $this->penunjang->listMasterForYearCopy($normJenis, $sourceYear);
        if ($sourceRows === []) {
            throw new InvalidArgumentException(
                sprintf('Tidak ada data %s pada tahun %d untuk disalin.', $meta['label'], $sourceYear)
            );
        }

        return Database::transaction(
            fn (): int => $this->penunjang->copyMasterRowsToYear($normJenis, $targetYear, $sourceRows)
        );
    }

    /**
     * Menghapus data Faskes Penunjang beserta seluruh lampiran fisik di storage/uploads/penunjang/.
     *
     * @return array{id: int, jenis: string, tahun: int, nama_faskes: string, deleted_files: int}|null
     */
    public function delete(int $id, string $jenis): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $normJenis = self::normalizeJenis($jenis);
        $row = $this->penunjang->findByIdAndJenis($id, $normJenis);
        if ($row === null) {
            return null;
        }

        $attachments = $this->penunjangBerkas->listByPenunjangId($id);

        $affected = Database::transaction(
            fn (): int => $this->penunjang->deleteByIdAndJenis($id, $normJenis)
        );

        if ($affected <= 0) {
            return null;
        }

        $deletedFiles = 0;
        foreach ($attachments as $att) {
            $storedName = (string) ($att['nama_simpan'] ?? '');
            if ($storedName !== '' && $this->uploadService->delete(UploadService::CATEGORY_PENUNJANG, $storedName)) {
                $deletedFiles++;
            }
        }

        return [
            'id' => $id,
            'jenis' => $normJenis,
            'tahun' => (int) $row['tahun'],
            'nama_faskes' => (string) $row['nama_faskes'],
            'deleted_files' => $deletedFiles,
        ];
    }

    /**
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $input
     * @return array{
     *     kode_faskes: string,
     *     nama_faskes: string,
     *     kab_kota: string,
     *     alamat: string|null,
     *     kecamatan: string|null,
     *     kelurahan: string|null,
     *     berkas_status: string,
     *     self_assessment: string,
     *     tgl_rekredensialing: string|null,
     *     rekred_berkas_status: string
     * }
     */
    private function validateIdentityInput(string $jenis, array $meta, array $input): array
    {
        $kode = mb_substr(trim((string) ($input['kode_faskes'] ?? '')), 0, 40, 'UTF-8');
        $nama = mb_substr(trim((string) ($input['nama_faskes'] ?? '')), 0, 200, 'UTF-8');

        if ($kode === '' || $nama === '') {
            throw new InvalidArgumentException('Kode Faskes dan Nama Faskes wajib diisi.');
        }

        $kab = mb_substr(trim((string) ($input['kab_kota'] ?? '')), 0, 120, 'UTF-8');
        $berkasStatus = self::normalizeBerkasStatus($input['berkas_status'] ?? 'BELUM');

        $hasAlamat = !empty($meta['has_alamat']);
        $alamat = $hasAlamat ? mb_substr(trim((string) ($input['alamat'] ?? '')), 0, 255, 'UTF-8') : null;
        $kecamatan = $hasAlamat ? mb_substr(trim((string) ($input['kecamatan'] ?? '')), 0, 120, 'UTF-8') : null;
        $kelurahan = $hasAlamat ? mb_substr(trim((string) ($input['kelurahan'] ?? '')), 0, 120, 'UTF-8') : null;

        $hasRekred = !empty($meta['has_rekred']);
        $selfAssessment = $hasRekred ? mb_substr(trim((string) ($input['self_assessment'] ?? '')), 0, 60, 'UTF-8') : '';
        $tglRekred = $hasRekred ? self::normalizeDate($input['tgl_rekredensialing'] ?? null) : null;
        $rekredStatus = $hasRekred ? self::normalizeBerkasStatus($input['rekred_berkas_status'] ?? 'BELUM') : 'BELUM';

        return [
            'kode_faskes' => $kode,
            'nama_faskes' => $nama,
            'kab_kota' => $kab,
            'alamat' => $alamat,
            'kecamatan' => $kecamatan,
            'kelurahan' => $kelurahan,
            'berkas_status' => $berkasStatus,
            'self_assessment' => $selfAssessment,
            'tgl_rekredensialing' => $tglRekred,
            'rekred_berkas_status' => $rekredStatus,
        ];
    }
}
