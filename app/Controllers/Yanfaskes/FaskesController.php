<?php

declare(strict_types=1);

namespace App\Controllers\Yanfaskes;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Models\Berkas;
use App\Models\FkrtlItem;
use App\Models\FkrtlProfil;
use App\Models\FktpItem;
use App\Models\Faskes;
use App\Services\UploadService;
use App\Services\YanfaskesKelengkapanService;
use App\Services\YanfaskesService;
use Throwable;

/**
 * Controller CRUD Identitas Faskes, Daftar FKTP/FKRTL, Salin Tahun,
 * Detail FKTP (5 kelompok + wajib), dan Checklist FKRTL (Bagian A-E + Profil Tim).
 */
final class FaskesController extends Controller
{
    private readonly Faskes $faskes;
    private readonly FktpItem $fktpItem;
    private readonly FkrtlItem $fkrtlItem;
    private readonly FkrtlProfil $fkrtlProfil;
    private readonly Berkas $berkas;
    private readonly YanfaskesService $yanfaskes;
    private readonly YanfaskesKelengkapanService $kelengkapan;
    private readonly UploadService $uploadService;

    public function __construct(
        View $view,
        Session $session,
        ?Faskes $faskes = null,
        ?FktpItem $fktpItem = null,
        ?FkrtlItem $fkrtlItem = null,
        ?FkrtlProfil $fkrtlProfil = null,
        ?Berkas $berkas = null,
        ?YanfaskesService $yanfaskes = null,
        ?YanfaskesKelengkapanService $kelengkapan = null,
        ?UploadService $uploadService = null,
    ) {
        parent::__construct($view, $session);
        $this->faskes = $faskes ?? new Faskes();
        $this->fktpItem = $fktpItem ?? new FktpItem();
        $this->fkrtlItem = $fkrtlItem ?? new FkrtlItem();
        $this->fkrtlProfil = $fkrtlProfil ?? new FkrtlProfil();
        $this->berkas = $berkas ?? new Berkas();
        $this->kelengkapan = $kelengkapan ?? new YanfaskesKelengkapanService();
        $this->yanfaskes = $yanfaskes ?? new YanfaskesService($this->faskes, null, $this->kelengkapan);
        $this->uploadService = $uploadService ?? new UploadService();
    }

    public function index(Request $request): Response
    {
        $tahun = $this->yanfaskes->resolveTahun($request, $this->session);
        $jenis = $this->yanfaskes->resolveJenis($request, $this->session);

        $klRaw = strtoupper(trim((string) $request->query('kl', '')));
        $klFilter = array_key_exists($klRaw, YanfaskesKelengkapanService::STATUS_META) ? $klRaw : '';

        $statusRaw = strtoupper(trim((string) $request->query('status', '')));
        $statusFilter = in_array($statusRaw, ['LENGKAP', 'TIDAK LENGKAP', 'BELUM'], true) ? $statusRaw : '';

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'kab' => trim((string) $request->query('kab', '')),
            'tipe' => trim((string) $request->query('tipe', '')),
            'kl' => $klFilter,
            'status' => $statusFilter,
        ];

        $rawPage = $request->query('page', 1);
        $page = is_numeric($rawPage) ? max(1, (int) $rawPage) : 1;

        $result = $this->faskes->paginateFiltered(
            $jenis,
            $tahun,
            $filters,
            $page,
            Faskes::DEFAULT_PER_PAGE,
            $this->kelengkapan
        );

        $kabs = $this->faskes->distinctKabKota($jenis, $tahun);
        $tipes = $this->faskes->distinctTipe($jenis, $tahun);
        $sourceYears = array_values(array_filter(
            $this->yanfaskes->availableYears($tahun),
            static fn (int $y): bool => $y !== $tahun
        ));

        $totBagian = [];
        $skorMap = [];
        $fkrtlStats = ['ada' => [], 'tidak' => [], 'layanan' => []];
        $topFkrtl = [];

        if ($jenis === 'FKRTL') {
            $totBagian = $this->fkrtlItem->countInputByBagian();
            $rowIds = array_map(static fn (array $r): int => (int) $r['id'], $result['items']);
            $skorMap = $this->fkrtlProfil->mapScoresByFaskesIds($rowIds);
            $fkrtlStats = $this->fkrtlItem->statsForFaskesIds($rowIds);
            $topFkrtl = $this->fkrtlItem->topMissingForList($tahun, $filters, 10);
        }

        $preservedQuery = array_filter([
            'jenis' => $jenis,
            'q' => $filters['q'],
            'kab' => $filters['kab'],
            'tipe' => $filters['tipe'],
            'kl' => $filters['kl'],
            'status' => $filters['status'],
        ], static fn (string $v): bool => $v !== '');

        $pagination = [
            'page' => $result['page'],
            'perPage' => $result['perPage'],
            'total' => $result['total'],
            'baseUrl' => '/yanfaskes/daftar',
            'query' => array_merge($preservedQuery, ['tahun' => $tahun]),
        ];

        $topbarContext = $this->yanfaskes->buildTopbarContext('/yanfaskes/daftar', $jenis, '', $tahun, $preservedQuery);
        $title = $jenis === 'FKRTL'
            ? 'Daftar FKRTL & Checklist Dokumen (' . $tahun . ')'
            : 'Daftar FKTP (' . $tahun . ')';
        $subtitle = $jenis === 'FKRTL'
            ? 'Kelengkapan dokumen persyaratan tiap rumah sakit (Bagian A s.d. E), skor kepatuhan, dan tindak lanjut.'
            : 'Cari faskes, lihat status kelengkapan datanya, lalu buka halaman detail untuk memeriksa atau mengubah isiannya.';

        return $this->view('yanfaskes/daftar', [
            'pageTitle' => $title,
            'pageSubtitle' => $subtitle,
            'breadcrumbs' => [
                'Yanfaskes' => '/yanfaskes',
                'Daftar ' . $jenis => null,
            ],
            'activeDivisi' => 'yanfaskes',
            'currentPath' => '/yanfaskes/daftar',
            'currentQuery' => ['jenis' => $jenis],
            'yanfaskesTopbar' => $topbarContext,
            'extraScripts' => $this->yanfaskesScriptTag(),
            'jenis' => $jenis,
            'tahun' => $tahun,
            'filters' => $filters,
            'items' => $result['items'],
            'klMap' => $result['klMap'],
            'total' => $result['total'],
            'kabs' => $kabs,
            'tipes' => $tipes,
            'sourceYears' => $sourceYears,
            'pagination' => $pagination,
            'statusMeta' => YanfaskesKelengkapanService::STATUS_META,
            'berkasStatusMeta' => YanfaskesService::BERKAS_STATUS_META,
            'fkrtlBagian' => YanfaskesService::FKRTL_BAGIAN,
            'totBagian' => $totBagian,
            'skorMap' => $skorMap,
            'fkrtlStats' => $fkrtlStats,
            'topFkrtl' => $topFkrtl,
        ]);
    }

    public function redirectFkrtlRekap(Request $request): Response
    {
        $this->session->set('rk_jenis', 'FKRTL');
        $kab = trim((string) $request->query('kab', ''));
        $target = '/yanfaskes/daftar?jenis=FKRTL';
        if ($kab !== '') {
            $target .= '&kab=' . rawurlencode($kab);
        }

        return $this->redirect($target);
    }

    public function create(Request $request): Response
    {
        $tahun = $this->yanfaskes->resolveTahun($request, $this->session);
        $jenis = $this->yanfaskes->resolveJenis($request, $this->session);

        return $this->renderForm(
            mode: 'create',
            faskesId: 0,
            jenis: $jenis,
            tahun: $tahun,
            form: $this->defaultForm(),
            profil: $this->defaultProfil(),
        );
    }

    public function store(Request $request): Response
    {
        $jenisInput = strtoupper(trim((string) $request->input('jenis', '')));
        $jenis = in_array($jenisInput, YanfaskesService::JENIS_FASKES, true)
            ? $jenisInput
            : $this->yanfaskes->resolveJenis($request, $this->session);
        $this->session->set('rk_jenis', $jenis);

        $tahunRaw = filter_var($request->input('tahun'), FILTER_VALIDATE_INT);
        $tahun = ($tahunRaw !== false && $tahunRaw >= YanfaskesService::MIN_YEAR && $tahunRaw <= YanfaskesService::MAX_YEAR)
            ? $tahunRaw
            : $this->yanfaskes->resolveTahun($request, $this->session);
        $this->session->set('rk_tahun', $tahun);

        $parsed = $this->parseAndValidateForm($request, $jenis, $tahun, 0);
        if ($parsed['error'] !== null) {
            return $this->renderForm(
                mode: 'create',
                faskesId: 0,
                jenis: $jenis,
                tahun: $tahun,
                form: $parsed['form'],
                profil: $parsed['profilForm'],
                formError: $parsed['error'],
                fieldErrors: $parsed['fieldErrors'],
                status: 422,
            );
        }

        try {
            $newId = Database::transaction(function () use ($parsed, $jenis, $tahun): int {
                $data = $parsed['dbFaskes'];
                $data['jenis'] = $jenis;
                $data['tahun'] = $tahun;
                $createdId = $this->faskes->create($data);

                if ($jenis === 'FKRTL') {
                    $this->fkrtlProfil->upsert($createdId, $parsed['dbProfil']);
                }

                return $createdId;
            });
        } catch (Throwable) {
            return $this->renderForm(
                mode: 'create',
                faskesId: 0,
                jenis: $jenis,
                tahun: $tahun,
                form: $parsed['form'],
                profil: $parsed['profilForm'],
                formError: 'Gagal menyimpan data faskes ke database. Periksa kembali isian Anda.',
                status: 500,
            );
        }

        $targetPath = $jenis === 'FKRTL'
            ? '/yanfaskes/faskes/' . $newId . '/checklist'
            : '/yanfaskes/faskes/' . $newId . '/detail';

        return $this->redirect(
            $targetPath,
            'flash_ok',
            'Data ' . $jenis . ' "' . $parsed['dbFaskes']['nama'] . '" berhasil ditambahkan.'
        );
    }

    public function edit(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? 0);
        $row = $id > 0 ? $this->faskes->findById($id) : null;
        if ($row === null) {
            return $this->redirect('/yanfaskes/daftar', 'flash_err', 'Faskes tidak ditemukan.');
        }

        $jenis = in_array($row['jenis'] ?? '', YanfaskesService::JENIS_FASKES, true)
            ? (string) $row['jenis']
            : 'FKTP';
        $tahun = (int) ($row['tahun'] ?? YanfaskesService::DEFAULT_YEAR);
        $this->session->set('rk_jenis', $jenis);
        $this->session->set('rk_tahun', $tahun);

        $profilRow = $jenis === 'FKRTL' ? ($this->fkrtlProfil->findByFaskesId($id) ?? []) : [];

        return $this->renderForm(
            mode: 'edit',
            faskesId: $id,
            jenis: $jenis,
            tahun: $tahun,
            form: [
                'kode' => (string) ($row['kode'] ?? ''),
                'nama' => (string) ($row['nama'] ?? ''),
                'kab_kota' => (string) ($row['kab_kota'] ?? ''),
                'kecamatan' => (string) ($row['kecamatan'] ?? ''),
                'kelurahan' => (string) ($row['kelurahan'] ?? ''),
                'alamat' => (string) ($row['alamat'] ?? ''),
                'tipe' => (string) ($row['tipe'] ?? ''),
                'jumlah_peserta' => $row['jumlah_peserta'] !== null ? (string) $row['jumlah_peserta'] : '',
                'status_berkas' => (string) ($row['status_berkas'] ?? 'BELUM'),
                'pengiriman' => (string) ($row['pengiriman'] ?? ''),
                'jadwal' => (string) ($row['jadwal'] ?? ''),
                'pic' => (string) ($row['pic'] ?? ''),
                'catatan_rekred' => (string) ($row['catatan_rekred'] ?? ''),
            ],
            profil: [
                'skor_kepatuhan' => isset($profilRow['skor_kepatuhan']) && $profilRow['skor_kepatuhan'] !== null
                    ? (string) $profilRow['skor_kepatuhan']
                    : '',
                'tgl_jadwal' => (string) ($profilRow['tgl_jadwal'] ?? ''),
                'waktu_jadwal' => (string) ($profilRow['waktu_jadwal'] ?? ''),
                'tim_ketua' => (string) ($profilRow['tim_ketua'] ?? ''),
                'tim_telp' => (string) ($profilRow['tim_telp'] ?? ''),
                'tim_anggota' => (string) ($profilRow['tim_anggota'] ?? ''),
            ],
        );
    }

    public function update(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? 0);
        $row = $id > 0 ? $this->faskes->findById($id) : null;
        if ($row === null) {
            return $this->redirect('/yanfaskes/daftar', 'flash_err', 'Faskes tidak ditemukan.');
        }

        $jenis = in_array($row['jenis'] ?? '', YanfaskesService::JENIS_FASKES, true)
            ? (string) $row['jenis']
            : 'FKTP';
        $tahun = (int) ($row['tahun'] ?? YanfaskesService::DEFAULT_YEAR);
        $this->session->set('rk_jenis', $jenis);
        $this->session->set('rk_tahun', $tahun);

        $parsed = $this->parseAndValidateForm($request, $jenis, $tahun, $id);
        if ($parsed['error'] !== null) {
            return $this->renderForm(
                mode: 'edit',
                faskesId: $id,
                jenis: $jenis,
                tahun: $tahun,
                form: $parsed['form'],
                profil: $parsed['profilForm'],
                formError: $parsed['error'],
                fieldErrors: $parsed['fieldErrors'],
                status: 422,
            );
        }

        try {
            Database::transaction(function () use ($id, $parsed, $jenis): void {
                $this->faskes->updateById($id, $parsed['dbFaskes']);
                if ($jenis === 'FKRTL') {
                    $this->fkrtlProfil->upsert($id, $parsed['dbProfil']);
                }
            });
        } catch (Throwable) {
            return $this->renderForm(
                mode: 'edit',
                faskesId: $id,
                jenis: $jenis,
                tahun: $tahun,
                form: $parsed['form'],
                profil: $parsed['profilForm'],
                formError: 'Gagal memperbarui identitas faskes di database.',
                status: 500,
            );
        }

        $targetPath = $jenis === 'FKRTL'
            ? '/yanfaskes/faskes/' . $id . '/checklist'
            : '/yanfaskes/faskes/' . $id . '/detail';

        return $this->redirect(
            $targetPath,
            'flash_ok',
            'Identitas ' . $jenis . ' "' . $parsed['dbFaskes']['nama'] . '" berhasil diperbarui.'
        );
    }

    public function detailFktp(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? 0);
        $row = $id > 0 ? $this->faskes->findById($id) : null;
        if ($row === null) {
            return $this->redirect('/yanfaskes/daftar?jenis=FKTP', 'flash_err', 'Faskes tidak ditemukan.');
        }

        $jenis = (string) ($row['jenis'] ?? 'FKTP');
        if ($jenis === 'FKRTL') {
            return $this->redirect('/yanfaskes/faskes/' . $id . '/checklist');
        }

        $tahun = (int) ($row['tahun'] ?? YanfaskesService::DEFAULT_YEAR);
        $this->session->set('rk_jenis', 'FKTP');
        $this->session->set('rk_tahun', $tahun);

        if ($request->isMethod('POST')) {
            $status = strtoupper(trim((string) $request->input('status_berkas', 'BELUM')));
            if (!in_array($status, ['LENGKAP', 'TIDAK LENGKAP', 'BELUM'], true)) {
                $status = 'BELUM';
            }
            $pesRaw = preg_replace('/\D/', '', (string) $request->input('jumlah_peserta', ''));
            $peserta = ($pesRaw === null || $pesRaw === '') ? null : (int) $pesRaw;

            $detailData = [
                'status_berkas' => $status,
                'pengiriman' => $this->cleanText($request->input('pengiriman'), 60),
                'jadwal' => $this->cleanText($request->input('jadwal'), 60),
                'pic' => $this->cleanText($request->input('pic'), 100),
                'jumlah_peserta' => $peserta,
                'alamat' => $this->cleanText($request->input('alamat'), 255),
                'catatan_rekred' => $this->cleanText($request->input('catatan_rekred'), 2000),
            ];

            $submittedItems = $request->input('item', []);
            $submittedLain = $request->input('item_lain', []);

            try {
                Database::transaction(function () use ($id, $detailData, $submittedItems, $submittedLain): void {
                    $this->faskes->updateDetailFields($id, $detailData);
                    $this->fktpItem->syncForFaskes(
                        $id,
                        is_array($submittedItems) ? $submittedItems : [],
                        is_array($submittedLain) ? $submittedLain : []
                    );
                });
            } catch (Throwable) {
                return $this->redirect(
                    '/yanfaskes/faskes/' . $id . '/detail',
                    'flash_err',
                    'Gagal menyimpan perubahan detail FKTP.'
                );
            }

            return $this->redirect(
                '/yanfaskes/faskes/' . $id . '/detail',
                'flash_ok',
                'Perubahan detail FKTP "' . (string) $row['nama'] . '" berhasil disimpan.'
            );
        }

        $klStatus = $this->kelengkapan->calculateFktp([$id])[$id] ?? $this->kelengkapan->computeStatus(0, 0, 0);
        $groupedItems = $this->fktpItem->listGroupedForFaskes($id);
        $berkasMap = $this->berkas->listGroupedByItem($id, 'FKTP');
        $topbarContext = $this->yanfaskes->buildTopbarContext('/yanfaskes/daftar', 'FKTP', '', $tahun, ['jenis' => 'FKTP']);

        return $this->view('yanfaskes/detail_fktp', [
            'pageTitle' => 'Detail FKTP: ' . (string) $row['nama'],
            'pageSubtitle' => 'Pemeriksaan identitas, berkas lampiran, dan 5 kelompok butir persyaratan FKTP.',
            'breadcrumbs' => [
                'Yanfaskes' => '/yanfaskes',
                'Daftar FKTP' => '/yanfaskes/daftar?jenis=FKTP&tahun=' . $tahun,
                (string) $row['nama'] => null,
            ],
            'activeDivisi' => 'yanfaskes',
            'currentPath' => '/yanfaskes/daftar',
            'currentQuery' => ['jenis' => 'FKTP'],
            'yanfaskesTopbar' => $topbarContext,
            'extraScripts' => $this->yanfaskesScriptTag(),
            'faskes' => $row,
            'tahun' => $tahun,
            'klStatus' => $klStatus,
            'groupedItems' => $groupedItems,
            'kelompokLabels' => YanfaskesService::KELOMPOK_LABEL,
            'berkasMap' => $berkasMap,
            'berkasStatusMeta' => YanfaskesService::BERKAS_STATUS_META,
            'uploadMaxBytes' => $this->uploadService->maxBytes(),
            'inlineExtensions' => $this->uploadService->inlineExtensions(),
        ]);
    }

    public function checklistFkrtl(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? 0);
        $row = $id > 0 ? $this->faskes->findById($id) : null;
        if ($row === null) {
            return $this->redirect('/yanfaskes/daftar?jenis=FKRTL', 'flash_err', 'Faskes tidak ditemukan.');
        }

        $jenis = (string) ($row['jenis'] ?? 'FKTP');
        if ($jenis !== 'FKRTL') {
            return $this->redirect('/yanfaskes/faskes/' . $id . '/detail');
        }

        $tahun = (int) ($row['tahun'] ?? YanfaskesService::DEFAULT_YEAR);
        $this->session->set('rk_jenis', 'FKRTL');
        $this->session->set('rk_tahun', $tahun);

        if ($request->isMethod('POST')) {
            $layananInput = $request->input('layanan', []);
            $nilaiInput = $request->input('item', []);
            $catatan = $this->cleanText($request->input('catatan_rekred'), 2000);

            $hasProfilFields = $request->input('skor_kepatuhan') !== null
                || $request->input('tim_ketua') !== null
                || $request->input('tim_telp') !== null
                || $request->input('tim_anggota') !== null
                || $request->input('tgl_jadwal') !== null
                || $request->input('waktu_jadwal') !== null;

            $profilData = [];
            if ($hasProfilFields) {
                $profilParsed = $this->parseProfilFields($request);
                if ($profilParsed['error'] !== null) {
                    return $this->redirect(
                        '/yanfaskes/faskes/' . $id . '/checklist',
                        'flash_err',
                        $profilParsed['error']
                    );
                }
                $profilData = $profilParsed['dbProfil'];
            }

            try {
                Database::transaction(function () use ($id, $layananInput, $nilaiInput, $catatan, $hasProfilFields, $profilData): void {
                    $this->fkrtlItem->syncChecklist(
                        $id,
                        is_array($layananInput) ? $layananInput : [],
                        is_array($nilaiInput) ? $nilaiInput : []
                    );
                    $this->faskes->updateCatatanRekred($id, $catatan);
                    if ($hasProfilFields) {
                        $this->fkrtlProfil->upsert($id, $profilData);
                    }
                });
            } catch (Throwable) {
                return $this->redirect(
                    '/yanfaskes/faskes/' . $id . '/checklist',
                    'flash_err',
                    'Gagal menyimpan perubahan checklist FKRTL.'
                );
            }

            return $this->redirect(
                '/yanfaskes/faskes/' . $id . '/checklist',
                'flash_ok',
                'Perubahan checklist FKRTL "' . (string) $row['nama'] . '" berhasil disimpan.'
            );
        }

        $groupedItems = $this->fkrtlItem->listGroupedForFaskes($id);
        $activeServices = $this->fkrtlItem->activeServicesMap($id);

        $summaryByBagian = [];
        foreach (YanfaskesService::FKRTL_BAGIAN as $bagian => $_) {
            $s = ['ada' => 0, 'tidak' => 0, 'kosong' => 0, 'total' => 0];
            foreach ($groupedItems[$bagian] ?? [] as $it) {
                if (($it['tipe'] ?? '') !== 'INPUT') {
                    continue;
                }
                if ($it['nilai'] === 'ADA') {
                    $s['ada']++;
                } elseif ($it['nilai'] === 'TIDAK') {
                    $s['tidak']++;
                } else {
                    $s['kosong']++;
                }
            }
            $s['total'] = $s['ada'] + $s['tidak'] + $s['kosong'];
            $summaryByBagian[$bagian] = $s;
        }

        $tot = ['ada' => 0, 'tidak' => 0, 'kosong' => 0, 'total' => 0];
        foreach ($summaryByBagian as $bagian => $s) {
            if (!empty($activeServices[$bagian])) {
                $tot['ada'] += $s['ada'];
                $tot['tidak'] += $s['tidak'];
                $tot['kosong'] += $s['kosong'];
                $tot['total'] += $s['total'];
            }
        }

        $klStatus = $this->kelengkapan->computeStatus($tot['total'], $tot['ada'] + $tot['tidak'], $tot['ada']);
        $profil = $this->fkrtlProfil->findByFaskesId($id) ?? $this->defaultProfil();
        $berkasMap = $this->berkas->listGroupedByItem($id, 'FKRTL');
        $topbarContext = $this->yanfaskes->buildTopbarContext('/yanfaskes/daftar', 'FKRTL', '', $tahun, ['jenis' => 'FKRTL']);

        return $this->view('yanfaskes/checklist_fkrtl', [
            'pageTitle' => 'Checklist FKRTL: ' . (string) $row['nama'],
            'pageSubtitle' => 'Dokumen persyaratan kredensialing-rekredensialing rumah sakit (Bagian A s.d. E) & profil tim.',
            'breadcrumbs' => [
                'Yanfaskes' => '/yanfaskes',
                'Daftar FKRTL' => '/yanfaskes/daftar?jenis=FKRTL&tahun=' . $tahun,
                (string) $row['nama'] => null,
            ],
            'activeDivisi' => 'yanfaskes',
            'currentPath' => '/yanfaskes/daftar',
            'currentQuery' => ['jenis' => 'FKRTL'],
            'yanfaskesTopbar' => $topbarContext,
            'extraScripts' => $this->yanfaskesScriptTag(),
            'faskes' => $row,
            'tahun' => $tahun,
            'profil' => $profil,
            'groupedItems' => $groupedItems,
            'activeServices' => $activeServices,
            'summaryByBagian' => $summaryByBagian,
            'totals' => $tot,
            'klStatus' => $klStatus,
            'fkrtlBagian' => YanfaskesService::FKRTL_BAGIAN,
            'berkasMap' => $berkasMap,
            'berkasStatusMeta' => YanfaskesService::BERKAS_STATUS_META,
            'uploadMaxBytes' => $this->uploadService->maxBytes(),
            'inlineExtensions' => $this->uploadService->inlineExtensions(),
        ]);
    }

    public function copyYear(Request $request): Response
    {
        $jenisInput = strtoupper(trim((string) $request->input('jenis', '')));
        $jenis = in_array($jenisInput, YanfaskesService::JENIS_FASKES, true)
            ? $jenisInput
            : $this->yanfaskes->resolveJenis($request, $this->session);
        $this->session->set('rk_jenis', $jenis);

        $targetRaw = filter_var($request->input('target_tahun'), FILTER_VALIDATE_INT);
        $targetYear = ($targetRaw !== false && $targetRaw >= YanfaskesService::MIN_YEAR && $targetRaw <= YanfaskesService::MAX_YEAR)
            ? $targetRaw
            : $this->yanfaskes->resolveTahun($request, $this->session);
        $this->session->set('rk_tahun', $targetYear);

        $sourceYear = (int) $request->input('sumber_tahun', 0);
        $redirectTarget = '/yanfaskes/daftar?jenis=' . rawurlencode($jenis) . '&tahun=' . $targetYear;

        if ($sourceYear < YanfaskesService::MIN_YEAR || $sourceYear > YanfaskesService::MAX_YEAR || $sourceYear === $targetYear) {
            return $this->redirect($redirectTarget, 'flash_err', 'Tahun sumber tidak valid.');
        }

        try {
            $res = $this->faskes->copyFromYear($jenis, $sourceYear, $targetYear);
        } catch (Throwable) {
            return $this->redirect($redirectTarget, 'flash_err', 'Gagal menyalin data master faskes.');
        }

        if ($res['found'] === 0) {
            return $this->redirect(
                $redirectTarget,
                'flash_err',
                'Tidak ada data ' . $jenis . ' pada tahun ' . $sourceYear . '.'
            );
        }

        $msg = $res['copied'] . ' data master ' . $jenis . ' berhasil disalin dari tahun '
            . $sourceYear . ' ke tahun ' . $targetYear . '.';
        if ($res['skipped'] > 0) {
            $msg .= ' (' . $res['skipped'] . ' kode sudah ada dan tidak ditimpa).';
        }

        return $this->redirect($redirectTarget, 'flash_ok', $msg);
    }

    public function destroy(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? $request->input('faskes_id', 0));
        $row = $id > 0 ? $this->faskes->findById($id) : null;

        if ($row === null) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => 'Data faskes tidak ditemukan.'], 404);
            }
            return $this->redirect('/yanfaskes/daftar', 'flash_err', 'Data faskes tidak ditemukan.');
        }

        $jenis = in_array($row['jenis'] ?? '', YanfaskesService::JENIS_FASKES, true)
            ? (string) $row['jenis']
            : 'FKTP';
        $tahun = (int) ($row['tahun'] ?? YanfaskesService::DEFAULT_YEAR);
        $nama = (string) ($row['nama'] ?? '');
        $redirectTarget = '/yanfaskes/daftar?jenis=' . rawurlencode($jenis) . '&tahun=' . $tahun;

        $berkasList = $this->berkas->listByFaskesId($id);

        try {
            $deleted = $this->faskes->deleteById($id);
        } catch (Throwable) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => 'Gagal menghapus data faskes.'], 500);
            }
            return $this->redirect($redirectTarget, 'flash_err', 'Gagal menghapus data ' . $jenis . '.');
        }

        if ($deleted > 0) {
            foreach ($berkasList as $berkasRow) {
                $namaFile = (string) ($berkasRow['nama_file'] ?? '');
                if ($namaFile !== '') {
                    $this->uploadService->delete(UploadService::CATEGORY_BERKAS, $namaFile);
                }
            }
        }

        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'message' => 'Data ' . $jenis . ' "' . $nama . '" berhasil dihapus.',
            ]);
        }

        return $this->redirect(
            $redirectTarget,
            'flash_ok',
            'Data ' . $jenis . ' "' . $nama . '" berhasil dihapus.'
        );
    }

    /**
     * @param array<string, string> $form
     * @param array<string, string> $profil
     * @param array<string, string> $fieldErrors
     */
    private function renderForm(
        string $mode,
        int $faskesId,
        string $jenis,
        int $tahun,
        array $form,
        array $profil,
        ?string $formError = null,
        array $fieldErrors = [],
        int $status = 200,
    ): Response {
        $kabs = $this->faskes->distinctKabKota($jenis, $tahun);
        $tipes = $this->faskes->distinctTipe($jenis, $tahun);
        $topbarContext = $this->yanfaskes->buildTopbarContext('/yanfaskes/daftar', $jenis, '', $tahun, ['jenis' => $jenis]);

        $title = $mode === 'edit' ? 'Ubah Identitas ' . $jenis : 'Tambah ' . $jenis;
        $cancelUrl = $faskesId > 0
            ? ($jenis === 'FKRTL' ? '/yanfaskes/faskes/' . $faskesId . '/checklist' : '/yanfaskes/faskes/' . $faskesId . '/detail')
            : '/yanfaskes/daftar?jenis=' . rawurlencode($jenis) . '&tahun=' . $tahun;

        return $this->view('yanfaskes/form_faskes', [
            'pageTitle' => $title . ' (' . $tahun . ')',
            'pageSubtitle' => $jenis === 'FKRTL'
                ? 'Lengkapi identitas rumah sakit, status berkas, profil tim rekredensialing, dan skor kepatuhan.'
                : 'Lengkapi identitas FKTP, wilayah kerja, jadwal rekredensialing, dan catatan hasil.',
            'breadcrumbs' => [
                'Yanfaskes' => '/yanfaskes',
                'Daftar ' . $jenis => '/yanfaskes/daftar?jenis=' . $jenis . '&tahun=' . $tahun,
                $title => null,
            ],
            'activeDivisi' => 'yanfaskes',
            'currentPath' => '/yanfaskes/daftar',
            'currentQuery' => ['jenis' => $jenis],
            'yanfaskesTopbar' => $topbarContext,
            'extraScripts' => $this->yanfaskesScriptTag(),
            'mode' => $mode,
            'faskesId' => $faskesId,
            'jenis' => $jenis,
            'tahun' => $tahun,
            'form' => $form,
            'profil' => $profil,
            'kabs' => $kabs,
            'tipes' => $tipes,
            'cancelUrl' => $cancelUrl,
            'formError' => $formError,
            'fieldErrors' => $fieldErrors,
        ], 'layouts/app', $status);
    }

    /**
     * @return array{
     *     error: ?string,
     *     fieldErrors: array<string, string>,
     *     form: array<string, string>,
     *     profilForm: array<string, string>,
     *     dbFaskes: array<string, mixed>,
     *     dbProfil: array<string, mixed>
     * }
     */
    private function parseAndValidateForm(Request $request, string $jenis, int $tahun, int $excludeId): array
    {
        $kode = $this->cleanText($request->input('kode'), 20);
        $nama = $this->cleanText($request->input('nama'), 150);
        $kabKota = $this->cleanText($request->input('kab_kota'), 60);
        $kecamatan = $this->cleanText($request->input('kecamatan'), 60);
        $kelurahan = $this->cleanText($request->input('kelurahan'), 60);
        $alamat = $this->cleanText($request->input('alamat'), 255);
        $tipe = $this->cleanText($request->input('tipe'), 40);
        $pengiriman = $this->cleanText($request->input('pengiriman'), 60);
        $jadwal = $this->cleanText($request->input('jadwal'), 60);
        $pic = $this->cleanText($request->input('pic'), 100);
        $catatan = $this->cleanText($request->input('catatan_rekred'), 2000);

        $statusBerkas = strtoupper(trim((string) $request->input('status_berkas', 'BELUM')));
        if (!in_array($statusBerkas, ['LENGKAP', 'TIDAK LENGKAP', 'BELUM'], true)) {
            $statusBerkas = 'BELUM';
        }

        $pesRaw = preg_replace('/\D/', '', (string) $request->input('jumlah_peserta', ''));
        $jumlahPeserta = ($pesRaw === null || $pesRaw === '') ? null : (int) $pesRaw;

        $form = [
            'kode' => (string) ($kode ?? ''),
            'nama' => (string) ($nama ?? ''),
            'kab_kota' => (string) ($kabKota ?? ''),
            'kecamatan' => (string) ($kecamatan ?? ''),
            'kelurahan' => (string) ($kelurahan ?? ''),
            'alamat' => (string) ($alamat ?? ''),
            'tipe' => (string) ($tipe ?? ''),
            'jumlah_peserta' => $jumlahPeserta !== null ? (string) $jumlahPeserta : '',
            'status_berkas' => $statusBerkas,
            'pengiriman' => (string) ($pengiriman ?? ''),
            'jadwal' => (string) ($jadwal ?? ''),
            'pic' => (string) ($pic ?? ''),
            'catatan_rekred' => (string) ($catatan ?? ''),
        ];

        $profilParsed = $jenis === 'FKRTL'
            ? $this->parseProfilFields($request)
            : ['error' => null, 'fieldErrors' => [], 'profilForm' => $this->defaultProfil(), 'dbProfil' => []];

        $fieldErrors = $profilParsed['fieldErrors'];
        $error = null;

        if ($kode === null) {
            $fieldErrors['kode'] = 'Kode faskes wajib diisi.';
        }
        if ($nama === null) {
            $fieldErrors['nama'] = 'Nama faskes wajib diisi.';
        }

        if ($fieldErrors !== []) {
            $error = $profilParsed['error'] ?? 'Kode dan nama faskes wajib diisi.';
        } elseif ($kode !== null && $this->faskes->kodeExistsInYear($kode, $tahun, $excludeId)) {
            $fieldErrors['kode'] = 'Kode ' . $kode . ' sudah dipakai faskes lain pada tahun ' . $tahun . '.';
            $error = $fieldErrors['kode'];
        }

        return [
            'error' => $error,
            'fieldErrors' => $fieldErrors,
            'form' => $form,
            'profilForm' => $profilParsed['profilForm'],
            'dbFaskes' => [
                'kode' => $kode ?? '',
                'nama' => $nama ?? '',
                'kab_kota' => $kabKota,
                'kecamatan' => $kecamatan,
                'kelurahan' => $kelurahan,
                'alamat' => $alamat,
                'tipe' => $tipe,
                'jumlah_peserta' => $jumlahPeserta,
                'status_berkas' => $statusBerkas,
                'pengiriman' => $pengiriman,
                'jadwal' => $jadwal,
                'pic' => $pic,
                'catatan_rekred' => $catatan,
            ],
            'dbProfil' => $profilParsed['dbProfil'],
        ];
    }

    /**
     * @return array{
     *     error: ?string,
     *     fieldErrors: array<string, string>,
     *     profilForm: array<string, string>,
     *     dbProfil: array<string, mixed>
     * }
     */
    private function parseProfilFields(Request $request): array
    {
        $skorRaw = trim((string) $request->input('skor_kepatuhan', ''));
        $skorNorm = str_replace(',', '.', $skorRaw);
        $skorVal = null;
        $fieldErrors = [];
        $error = null;

        if ($skorRaw !== '') {
            if (!is_numeric($skorNorm) || (float) $skorNorm < 0.0 || (float) $skorNorm > 100.0) {
                $fieldErrors['skor_kepatuhan'] = 'Skor kepatuhan harus angka 0 sampai 100.';
                $error = $fieldErrors['skor_kepatuhan'];
            } else {
                $skorVal = round((float) $skorNorm, 1);
            }
        }

        $tglRaw = trim((string) $request->input('tgl_jadwal', ''));
        $tglJadwal = null;
        if ($tglRaw !== '') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglRaw) !== 1) {
                $fieldErrors['tgl_jadwal'] = 'Format tanggal jadwal harus YYYY-MM-DD.';
                $error ??= $fieldErrors['tgl_jadwal'];
            } else {
                $tglJadwal = $tglRaw;
            }
        }

        $waktuJadwal = $this->cleanText($request->input('waktu_jadwal'), 40);
        $ketua = $this->cleanText($request->input('tim_ketua'), 60);
        $telp = $this->cleanText($request->input('tim_telp'), 30);
        $anggota = $this->cleanText($request->input('tim_anggota'), 200);

        return [
            'error' => $error,
            'fieldErrors' => $fieldErrors,
            'profilForm' => [
                'skor_kepatuhan' => $skorRaw,
                'tgl_jadwal' => $tglRaw,
                'waktu_jadwal' => (string) ($waktuJadwal ?? ''),
                'tim_ketua' => (string) ($ketua ?? ''),
                'tim_telp' => (string) ($telp ?? ''),
                'tim_anggota' => (string) ($anggota ?? ''),
            ],
            'dbProfil' => [
                'skor_kepatuhan' => $skorVal,
                'tgl_jadwal' => $tglJadwal,
                'waktu_jadwal' => $waktuJadwal,
                'tim_ketua' => $ketua,
                'tim_telp' => $telp,
                'tim_anggota' => $anggota,
            ],
        ];
    }

    /** @return array<string, string> */
    private function defaultForm(): array
    {
        return [
            'kode' => '',
            'nama' => '',
            'kab_kota' => '',
            'kecamatan' => '',
            'kelurahan' => '',
            'alamat' => '',
            'tipe' => '',
            'jumlah_peserta' => '',
            'status_berkas' => 'BELUM',
            'pengiriman' => '',
            'jadwal' => '',
            'pic' => '',
            'catatan_rekred' => '',
        ];
    }

    /** @return array<string, string> */
    private function defaultProfil(): array
    {
        return [
            'skor_kepatuhan' => '',
            'tgl_jadwal' => '',
            'waktu_jadwal' => '',
            'tim_ketua' => '',
            'tim_telp' => '',
            'tim_anggota' => '',
        ];
    }

    private function cleanText(mixed $raw, int $maxLength): ?string
    {
        $val = trim(mb_substr((string) ($raw ?? ''), 0, $maxLength));
        return $val === '' ? null : $val;
    }

    private function yanfaskesScriptTag(): string
    {
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<script src="' . $esc(Url::to('/assets/js/yanfaskes.js')) . '"></script>';
    }
}
