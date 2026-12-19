<?php

declare(strict_types=1);

namespace App\Controllers\Kepesertaan;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Models\BadanUsaha;
use App\Models\SubUnit;
use Throwable;

/**
 * Controller CRUD Master Data Badan Usaha & Sub Unit (Divisi Kepesertaan).
 */
final class BadanUsahaController extends Controller
{
    private readonly BadanUsaha $badanUsaha;

    public function __construct(
        View $view,
        Session $session,
        ?BadanUsaha $badanUsaha = null,
    ) {
        parent::__construct($view, $session);
        $this->badanUsaha = $badanUsaha ?? new BadanUsaha();
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $rawPage = $request->query('page', 1);
        $page = is_numeric($rawPage) ? max(1, (int) $rawPage) : 1;

        $result = $this->badanUsaha->paginateFiltered($search, $page, BadanUsaha::DEFAULT_PER_PAGE);
        $totalAll = $this->badanUsaha->countAll();

        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'items' => $result['items'],
                'pagination' => [
                    'page' => $result['page'],
                    'perPage' => $result['perPage'],
                    'total' => $result['total'],
                    'totalPages' => $result['totalPages'],
                ],
                'totalAll' => $totalAll,
                'search' => $search,
            ]);
        }

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $pageActions = '<a href="' . $esc(Url::to('/kepesertaan/rekonsiliasi')) . '" class="smv-btn smv-btn-outline">'
            . '<i class="fa-solid fa-scale-balanced" aria-hidden="true"></i>'
            . '<span>Buka Form Rekonsiliasi</span>'
            . '</a>'
            . '<a href="' . $esc(Url::to('/kepesertaan/badan-usaha/tambah')) . '" class="smv-btn smv-btn-primary">'
            . '<i class="fa-solid fa-plus" aria-hidden="true"></i>'
            . '<span>Tambah Perusahaan</span>'
            . '</a>';

        $pagination = [
            'page' => $result['page'],
            'perPage' => $result['perPage'],
            'total' => $result['total'],
            'baseUrl' => '/kepesertaan/badan-usaha',
            'query' => $search !== '' ? ['q' => $search] : [],
        ];

        return $this->view('kepesertaan/master_bu', [
            'pageTitle' => 'Master Data Badan Usaha',
            'pageSubtitle' => 'Daftar perusahaan peserta dan objek rekonsiliasi PDTT beserta sub unit usahanya.',
            'pageActions' => $pageActions,
            'extraScripts' => $this->buScriptTag(),
            'breadcrumbs' => [
                'Kepesertaan — PDTT' => '/kepesertaan',
                'Data Perusahaan' => null,
            ],
            'activeDivisi' => 'kepesertaan',
            'currentPath' => '/kepesertaan/badan-usaha',
            'items' => $result['items'],
            'totalAll' => $totalAll,
            'search' => $search,
            'pagination' => $pagination,
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->renderForm(
            mode: 'create',
            idBu: 0,
            form: $this->defaultForm(),
            subRows: [],
        );
    }

    public function store(Request $request): Response
    {
        $parsed = $this->parseAndValidate($request);
        if ($parsed['error'] !== null) {
            return $this->renderForm(
                mode: 'create',
                idBu: 0,
                form: $parsed['form'],
                subRows: $parsed['subRows'],
                formError: $parsed['error'],
                fieldErrors: $parsed['fieldErrors'],
                status: 422,
            );
        }

        try {
            $this->badanUsaha->createWithSubUnits($parsed['buData'], $parsed['subUnitsForDb']);
        } catch (Throwable) {
            return $this->renderForm(
                mode: 'create',
                idBu: 0,
                form: $parsed['form'],
                subRows: $parsed['subRows'],
                formError: 'Gagal menyimpan data perusahaan ke database. Periksa kembali isian dan coba lagi.',
                status: 500,
            );
        }

        return $this->redirect(
            '/kepesertaan/badan-usaha',
            'flash_ok',
            'Data perusahaan "' . $parsed['buData']['nama_badan_usaha'] . '" berhasil ditambahkan.'
        );
    }

    public function edit(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? 0);
        $bu = $id > 0 ? $this->badanUsaha->findWithSubUnits($id) : null;
        if ($bu === null) {
            return $this->redirect('/kepesertaan/badan-usaha', 'flash_err', 'Data perusahaan tidak ditemukan.');
        }

        $subRows = [];
        foreach (($bu['sub_units'] ?? []) as $sub) {
            $subRows[] = [
                'nama' => (string) ($sub['nama_sub_unit'] ?? ''),
                'kab' => (string) ($sub['kabupaten_kota'] ?? ''),
                'alamat' => (string) ($sub['alamat'] ?? ''),
            ];
        }

        return $this->renderForm(
            mode: 'edit',
            idBu: $id,
            form: [
                'nama_badan_usaha' => (string) ($bu['nama_badan_usaha'] ?? ''),
                'nama_pimpinan' => (string) ($bu['nama_pimpinan'] ?? ''),
                'nib' => (string) ($bu['nib'] ?? ''),
                'npwp' => (string) ($bu['npwp'] ?? ''),
                'no_hp' => (string) ($bu['no_hp'] ?? ''),
                'email' => (string) ($bu['email'] ?? ''),
                'alamat' => (string) ($bu['alamat'] ?? ''),
            ],
            subRows: $subRows,
        );
    }

    public function update(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? 0);
        $existing = $id > 0 ? $this->badanUsaha->findById($id) : null;
        if ($existing === null) {
            return $this->redirect('/kepesertaan/badan-usaha', 'flash_err', 'Data perusahaan tidak ditemukan.');
        }

        $parsed = $this->parseAndValidate($request);
        if ($parsed['error'] !== null) {
            return $this->renderForm(
                mode: 'edit',
                idBu: $id,
                form: $parsed['form'],
                subRows: $parsed['subRows'],
                formError: $parsed['error'],
                fieldErrors: $parsed['fieldErrors'],
                status: 422,
            );
        }

        try {
            $this->badanUsaha->updateWithSubUnits($id, $parsed['buData'], $parsed['subUnitsForDb']);
        } catch (Throwable) {
            return $this->renderForm(
                mode: 'edit',
                idBu: $id,
                form: $parsed['form'],
                subRows: $parsed['subRows'],
                formError: 'Gagal memperbarui data perusahaan. Periksa kembali isian dan coba lagi.',
                status: 500,
            );
        }

        return $this->redirect(
            '/kepesertaan/badan-usaha',
            'flash_ok',
            'Data perusahaan "' . $parsed['buData']['nama_badan_usaha'] . '" berhasil diperbarui.'
        );
    }

    public function destroy(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? 0);
        $existing = $id > 0 ? $this->badanUsaha->findById($id) : null;
        if ($existing === null) {
            if ($request->expectsJson()) {
                return $this->json(['ok' => false, 'error' => 'Data perusahaan tidak ditemukan.'], 404);
            }
            return $this->redirect('/kepesertaan/badan-usaha', 'flash_err', 'Data perusahaan tidak ditemukan.');
        }

        $this->badanUsaha->deleteById($id);

        if ($request->expectsJson()) {
            return $this->json([
                'ok' => true,
                'message' => 'Data perusahaan "' . $existing['nama_badan_usaha'] . '" berhasil dihapus.',
            ]);
        }

        return $this->redirect(
            '/kepesertaan/badan-usaha',
            'flash_ok',
            'Data perusahaan "' . $existing['nama_badan_usaha'] . '" beserta sub unitnya berhasil dihapus.'
        );
    }

    /**
     * @param array<string, string> $form
     * @param array<int, array{nama: string, kab: string, alamat: string}> $subRows
     * @param array<string, string> $fieldErrors
     */
    private function renderForm(
        string $mode,
        int $idBu,
        array $form,
        array $subRows,
        string $formError = '',
        array $fieldErrors = [],
        int $status = 200,
    ): Response {
        $isEdit = $mode === 'edit';
        $labelMode = $isEdit ? 'Edit' : 'Tambah';
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $pageActions = '<a href="' . $esc(Url::to('/kepesertaan/badan-usaha')) . '" class="smv-btn smv-btn-ghost">'
            . '<i class="fa-solid fa-arrow-left" aria-hidden="true"></i>'
            . '<span>Kembali ke Daftar</span>'
            . '</a>';

        return $this->view('kepesertaan/form_bu', [
            'pageTitle' => $labelMode . ' Master Badan Usaha',
            'pageSubtitle' => 'Lengkapi identitas Badan Usaha dan daftar Sub Unit (maksimal ' . SubUnit::MAX_PER_BU . ' baris).',
            'pageActions' => $pageActions,
            'extraScripts' => $this->buScriptTag(),
            'breadcrumbs' => [
                'Kepesertaan — PDTT' => '/kepesertaan',
                'Data Perusahaan' => '/kepesertaan/badan-usaha',
                $labelMode => null,
            ],
            'activeDivisi' => 'kepesertaan',
            'currentPath' => '/kepesertaan/badan-usaha',
            'mode' => $mode,
            'isEdit' => $isEdit,
            'idBu' => $idBu,
            'form' => $form,
            'subRows' => $subRows,
            'buChoices' => $this->badanUsaha->listChoices($idBu),
            'maxSubUnits' => SubUnit::MAX_PER_BU,
            'formError' => $formError,
            'fieldErrors' => $fieldErrors,
        ], 'layouts/app', $status);
    }

    /** @return array<string, string> */
    private function defaultForm(): array
    {
        return [
            'nama_badan_usaha' => '',
            'nama_pimpinan' => '',
            'nib' => '',
            'npwp' => '',
            'no_hp' => '',
            'email' => '',
            'alamat' => '',
        ];
    }

    /**
     * Memparsing dan memvalidasi input Master Badan Usaha beserta daftar Sub Unit.
     *
     * @return array{
     *     error: ?string,
     *     fieldErrors: array<string, string>,
     *     form: array<string, string>,
     *     buData: array{
     *         nama_badan_usaha: string,
     *         nib: string,
     *         npwp: string,
     *         nama_pimpinan: string,
     *         no_hp: string,
     *         email: string,
     *         alamat: string
     *     },
     *     subRows: array<int, array{nama: string, kab: string, alamat: string}>,
     *     subUnitsForDb: array<int, array{nama_sub_unit: string, kabupaten_kota: string, alamat: string}>
     * }
     */
    private function parseAndValidate(Request $request): array
    {
        $namaBu = trim((string) $request->input('nama_badan_usaha', ''));
        $namaPimpinan = trim((string) $request->input('nama_pimpinan', ''));
        $nibRaw = trim((string) $request->input('nib', ''));
        $npwpRaw = trim((string) $request->input('npwp', ''));
        $noHp = trim((string) $request->input('no_hp', ''));
        $email = trim((string) $request->input('email', ''));
        $alamat = trim((string) $request->input('alamat', ''));

        $fieldErrors = [];

        if ($namaBu === '') {
            $fieldErrors['nama_badan_usaha'] = 'Nama Badan Usaha wajib diisi.';
        } elseif (mb_strlen($namaBu) > 150) {
            $fieldErrors['nama_badan_usaha'] = 'Nama Badan Usaha maksimal 150 karakter.';
        }

        if ($namaPimpinan === '') {
            $fieldErrors['nama_pimpinan'] = 'Nama Pimpinan / Direktur wajib diisi.';
        } elseif (mb_strlen($namaPimpinan) > 100) {
            $fieldErrors['nama_pimpinan'] = 'Nama Pimpinan maksimal 100 karakter.';
        }

        $nibDigits = '';
        if ($nibRaw !== '') {
            if (preg_match('/[^\d\s-]/', $nibRaw) === 1) {
                $fieldErrors['nib'] = 'NIB harus berupa 13 digit angka tanpa huruf atau simbol lain.';
            } else {
                $nibDigits = preg_replace('/\D+/', '', $nibRaw) ?? '';
                if (strlen($nibDigits) !== 13) {
                    $fieldErrors['nib'] = 'NIB harus 13 digit angka (saat ini ' . strlen($nibDigits) . ' digit).';
                }
            }
        }

        $npwpDigits = '';
        if ($npwpRaw !== '') {
            if (preg_match('/[^\d.\-\s]/', $npwpRaw) === 1) {
                $fieldErrors['npwp'] = 'NPWP hanya boleh berisi angka, titik, atau tanda hubung.';
            } else {
                $npwpDigits = preg_replace('/\D+/', '', $npwpRaw) ?? '';
                if (!in_array(strlen($npwpDigits), [15, 16], true)) {
                    $fieldErrors['npwp'] = 'NPWP harus 15 atau 16 digit angka (saat ini ' . strlen($npwpDigits) . ' digit).';
                }
            }
        }

        if ($noHp === '') {
            $fieldErrors['no_hp'] = 'Nomor Handphone / Telepon wajib diisi.';
        } elseif (mb_strlen($noHp) > 20) {
            $fieldErrors['no_hp'] = 'Nomor Handphone / Telepon maksimal 20 karakter.';
        }

        if ($email === '') {
            $fieldErrors['email'] = 'Alamat email perusahaan wajib diisi.';
        } elseif (mb_strlen($email) > 100) {
            $fieldErrors['email'] = 'Alamat email maksimal 100 karakter.';
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $fieldErrors['email'] = 'Format alamat email tidak valid.';
        }

        if ($alamat === '') {
            $fieldErrors['alamat'] = 'Alamat lengkap perusahaan wajib diisi.';
        } elseif (mb_strlen($alamat) > 1000) {
            $fieldErrors['alamat'] = 'Alamat perusahaan maksimal 1000 karakter.';
        }

        $rawSubNama = $request->input('sub_nama', []);
        $rawSubKab = $request->input('sub_kab', []);
        $rawSubAlamat = $request->input('sub_alamat', []);

        $pn = is_array($rawSubNama) ? $rawSubNama : [];
        $pk = is_array($rawSubKab) ? $rawSubKab : [];
        $pa = is_array($rawSubAlamat) ? $rawSubAlamat : [];

        $subRows = [];
        $subUnitsForDb = [];
        foreach ($pn as $i => $val) {
            $n = trim((string) $val);
            $k = trim((string) ($pk[$i] ?? ''));
            $a = trim((string) ($pa[$i] ?? ''));
            if ($n === '' && $k === '' && $a === '') {
                continue;
            }
            $subRows[] = ['nama' => $n, 'kab' => $k, 'alamat' => $a];
            $subUnitsForDb[] = ['nama_sub_unit' => $n, 'kabupaten_kota' => $k, 'alamat' => $a];
        }

        $subError = null;
        if (count($subRows) > SubUnit::MAX_PER_BU) {
            $subError = 'Sub unit maksimal ' . SubUnit::MAX_PER_BU . ' baris per Badan Usaha (saat ini ' . count($subRows) . ' baris).';
        } else {
            foreach ($subRows as $idx => $row) {
                $rowNum = $idx + 1;
                if ($row['nama'] === '') {
                    $subError = 'Sub unit baris ' . $rowNum . ': nama perusahaan/sub unit wajib diisi.';
                    break;
                }
                if (mb_strlen($row['nama']) > 150) {
                    $subError = 'Sub unit baris ' . $rowNum . ': nama sub unit maksimal 150 karakter.';
                    break;
                }
                if (mb_strlen($row['kab']) > 100) {
                    $subError = 'Sub unit baris ' . $rowNum . ': kabupaten/kota maksimal 100 karakter.';
                    break;
                }
                if (mb_strlen($row['alamat']) > 500) {
                    $subError = 'Sub unit baris ' . $rowNum . ': alamat maksimal 500 karakter.';
                    break;
                }
            }
        }

        if ($subError !== null) {
            $fieldErrors['sub_units'] = $subError;
        }

        $firstError = null;
        if ($fieldErrors !== []) {
            $firstError = reset($fieldErrors);
            if ($firstError === false) {
                $firstError = 'Mohon periksa kembali isian formulir Anda.';
            }
        }

        return [
            'error' => $firstError,
            'fieldErrors' => $fieldErrors,
            'form' => [
                'nama_badan_usaha' => $namaBu,
                'nama_pimpinan' => $namaPimpinan,
                'nib' => isset($fieldErrors['nib']) ? $nibRaw : $nibDigits,
                'npwp' => isset($fieldErrors['npwp']) ? $npwpRaw : $npwpDigits,
                'no_hp' => $noHp,
                'email' => $email,
                'alamat' => $alamat,
            ],
            'buData' => [
                'nama_badan_usaha' => $namaBu,
                'nib' => $nibDigits,
                'npwp' => $npwpDigits,
                'nama_pimpinan' => $namaPimpinan,
                'no_hp' => $noHp,
                'email' => $email,
                'alamat' => $alamat,
            ],
            'subRows' => $subRows,
            'subUnitsForDb' => $subUnitsForDb,
        ];
    }

    private function buScriptTag(): string
    {
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<script src="' . $esc(Url::to('/assets/js/kepesertaan-bu.js')) . '"></script>';
    }
}
