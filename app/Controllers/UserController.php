<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Enums\Divisi;
use App\Models\User;
use Throwable;

final class UserController extends Controller
{
    private readonly User $users;

    public function __construct(
        View $view,
        Session $session,
        ?User $users = null,
    ) {
        parent::__construct($view, $session);
        $this->users = $users ?? new User();
    }

    public function index(Request $request): Response
    {
        return $this->renderUsersPage($request);
    }

    public function store(Request $request): Response
    {
        $username = trim((string) $request->input('username', ''));
        $nama = trim((string) $request->input('nama', ''));
        $password = (string) $request->input('password', '');
        $divisiInput = (string) $request->input('divisi', '');
        $idPetugas = trim((string) $request->input('id_petugas', ''));
        $unitKerja = trim((string) $request->input('unit_kerja', ''));

        $divisi = Divisi::tryFromInput($divisiInput);
        if ($divisi !== Divisi::Kepesertaan) {
            $idPetugas = '';
            $unitKerja = '';
        }

        $oldForm = [
            'username' => $username,
            'nama' => $nama,
            'divisi' => $divisiInput !== '' ? strtolower(trim($divisiInput)) : 'kepesertaan',
            'id_petugas' => $idPetugas,
            'unit_kerja' => $unitKerja,
        ];

        $error = $this->validateNewUser($username, $nama, $password, $divisi, $idPetugas, $unitKerja);
        if ($error !== null) {
            return $this->renderUsersPage($request, $error, $oldForm, 422);
        }

        if ($this->users->usernameExists($username)) {
            return $this->renderUsersPage(
                $request,
                'Username "' . $username . '" sudah digunakan oleh akun lain.',
                $oldForm,
                422
            );
        }

        try {
            $this->users->create([
                'username' => $username,
                'nama' => mb_substr($nama, 0, 100),
                'id_petugas' => $idPetugas !== '' ? $idPetugas : null,
                'unit_kerja' => $unitKerja !== '' ? $unitKerja : null,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'divisi' => $divisi->value,
                'aktif' => 1,
            ]);
        } catch (Throwable) {
            return $this->renderUsersPage(
                $request,
                'Gagal menambahkan pengguna. Pastikan username unik dan koneksi database aktif.',
                $oldForm,
                422
            );
        }

        return $this->redirect('/pengguna', 'flash_ok', 'Pengguna "' . $username . '" berhasil ditambahkan.');
    }

    public function update(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? 0);
        $target = $id > 0 ? $this->users->findById($id) : null;
        if ($target === null) {
            return $this->redirect('/pengguna', 'flash_err', 'Pengguna tidak ditemukan.');
        }

        $nama = trim((string) $request->input('nama', ''));
        $divisiInput = (string) $request->input('divisi', (string) ($target['divisi'] ?? ''));
        $divisi = Divisi::tryFromInput($divisiInput);
        $idPetugas = trim((string) $request->input('id_petugas', ''));
        $unitKerja = trim((string) $request->input('unit_kerja', ''));

        if ($nama === '') {
            return $this->redirect('/pengguna', 'flash_err', 'Nama lengkap wajib diisi.');
        }

        if ($divisi === null) {
            return $this->redirect('/pengguna', 'flash_err', 'Divisi yang dipilih tidak valid.');
        }

        $currentUserId = (int) ($this->session->get('user_id') ?? 0);
        if ($id === $currentUserId && $divisi !== Divisi::Admin) {
            return $this->redirect(
                '/pengguna',
                'flash_err',
                'Divisi akun yang sedang Anda gunakan tidak dapat diubah dari Admin.'
            );
        }

        if ($divisi !== Divisi::Kepesertaan) {
            $idPetugas = '';
            $unitKerja = '';
        } else {
            $empError = $this->validateEmploymentFields($idPetugas, $unitKerja);
            if ($empError !== null) {
                return $this->redirect('/pengguna', 'flash_err', $empError);
            }
        }

        $this->users->updateProfile($id, [
            'nama' => mb_substr($nama, 0, 100),
            'divisi' => $divisi->value,
            'id_petugas' => $idPetugas !== '' ? $idPetugas : null,
            'unit_kerja' => $unitKerja !== '' ? $unitKerja : null,
        ]);

        if ($id === $currentUserId) {
            $this->session->set('nama', mb_substr($nama, 0, 100));
            $sessionUser = $this->session->get('user');
            if (is_array($sessionUser)) {
                $sessionUser['nama'] = mb_substr($nama, 0, 100);
                $this->session->set('user', $sessionUser);
            }
        }

        return $this->redirect('/pengguna', 'flash_ok', 'Data pengguna "' . $target['username'] . '" diperbarui.');
    }

    public function toggle(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? 0);
        $currentUserId = (int) ($this->session->get('user_id') ?? 0);

        if ($id <= 0) {
            return $this->redirect('/pengguna', 'flash_err', 'Pengguna tidak ditemukan.');
        }

        if ($id === $currentUserId) {
            return $this->redirect(
                '/pengguna',
                'flash_err',
                'Akun yang sedang Anda gunakan tidak dapat dinonaktifkan.'
            );
        }

        $nextStatus = $this->users->toggleActive($id);
        if ($nextStatus === null) {
            return $this->redirect('/pengguna', 'flash_err', 'Pengguna tidak ditemukan.');
        }

        $message = $nextStatus === 1
            ? 'Akun pengguna diaktifkan kembali.'
            : 'Akun pengguna dinonaktifkan. Sesi aktif akun tersebut langsung diputus.';

        return $this->redirect('/pengguna', 'flash_ok', $message);
    }

    public function resetPassword(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? 0);
        $target = $id > 0 ? $this->users->findById($id) : null;
        if ($target === null) {
            return $this->redirect('/pengguna', 'flash_err', 'Pengguna tidak ditemukan.');
        }

        $newPassword = (string) $request->input('password', '');
        if (strlen($newPassword) < 8) {
            return $this->redirect('/pengguna', 'flash_err', 'Password baru minimal 8 karakter.');
        }

        $this->users->resetPasswordAndUnlock($id, password_hash($newPassword, PASSWORD_DEFAULT));

        return $this->redirect(
            '/pengguna',
            'flash_ok',
            'Password untuk "' . $target['username'] . '" telah direset dan kunci akun dibuka.'
        );
    }

    public function delete(Request $request): Response
    {
        $id = (int) ($request->param('id') ?? 0);
        $currentUserId = (int) ($this->session->get('user_id') ?? 0);

        if ($id <= 0) {
            return $this->redirect('/pengguna', 'flash_err', 'Pengguna tidak ditemukan.');
        }

        if ($id === $currentUserId) {
            return $this->redirect(
                '/pengguna',
                'flash_err',
                'Akun yang sedang Anda gunakan tidak dapat dihapus.'
            );
        }

        $target = $this->users->findById($id);
        if ($target === null) {
            return $this->redirect('/pengguna', 'flash_err', 'Pengguna tidak ditemukan.');
        }

        $this->users->deleteById($id);

        return $this->redirect(
            '/pengguna',
            'flash_ok',
            'Akun "' . $target['username'] . '" berhasil dihapus permanen.'
        );
    }

    /**
     * @param array<string, string> $oldForm
     */
    private function renderUsersPage(
        Request $request,
        string $formError = '',
        array $oldForm = [],
        int $status = 200
    ): Response {
        $search = trim((string) $request->query('q', ''));
        $filterDivisi = strtolower(trim((string) $request->query('divisi', '')));
        $filterStatus = trim((string) $request->query('status', ''));

        $usersList = $this->users->listFiltered($search, $filterDivisi, $filterStatus);
        $summary = $this->users->summaryByDivision();

        $divisions = [];
        foreach (Divisi::cases() as $case) {
            $divisions[$case->value] = $case->label();
        }

        return $this->view('users/index', [
            'pageTitle' => 'Kelola Pengguna',
            'pageSubtitle' => 'Tambah akun pegawai per divisi, perbarui profil, nonaktifkan akses, atau reset password.',
            'breadcrumbs' => ['Administrasi' => '/portal', 'Kelola Pengguna' => null],
            'activeDivisi' => 'admin',
            'usersList' => $usersList,
            'summary' => $summary,
            'divisions' => $divisions,
            'currentUserId' => (int) ($this->session->get('user_id') ?? 0),
            'filters' => [
                'q' => $search,
                'divisi' => $filterDivisi,
                'status' => $filterStatus,
            ],
            'formError' => $formError,
            'oldForm' => array_merge([
                'username' => '',
                'nama' => '',
                'divisi' => 'kepesertaan',
                'id_petugas' => '',
                'unit_kerja' => '',
            ], $oldForm),
        ], 'layouts/app', $status);
    }

    private function validateNewUser(
        string $username,
        string $nama,
        string $password,
        ?Divisi $divisi,
        string $idPetugas,
        string $unitKerja
    ): ?string {
        if (preg_match('/^[a-z0-9._!@#$%&*+=?~^-]{3,30}$/i', $username) !== 1) {
            return 'Username harus 3–30 karakter (huruf, angka, atau simbol . _ - ! @ # $ % & * + = ? ~ ^ tanpa spasi).';
        }

        if ($nama === '') {
            return 'Nama lengkap wajib diisi.';
        }

        if ($divisi === null) {
            return 'Divisi yang dipilih tidak valid.';
        }

        if (strlen($password) < 8) {
            return 'Password minimal 8 karakter.';
        }

        return $this->validateEmploymentFields($idPetugas, $unitKerja);
    }

    private function validateEmploymentFields(string $idPetugas, string $unitKerja): ?string
    {
        if ($idPetugas !== '' && preg_match('/^[A-Za-z0-9._\/ -]{1,30}$/', $idPetugas) !== 1) {
            return 'ID Petugas maksimal 30 karakter (huruf, angka, spasi, titik, garis bawah, strip, atau garis miring).';
        }

        if (mb_strlen($unitKerja) > 100) {
            return 'Unit Kerja maksimal 100 karakter.';
        }

        return null;
    }
}
