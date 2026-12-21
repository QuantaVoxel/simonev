<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Logger;
use App\Core\Session;
use App\Enums\Divisi;
use App\Models\User;

final class AuthService
{
    /** Hash dummy bcrypt untuk menjaga waktu respons konstan saat username tidak ditemukan. */
    private const DUMMY_HASH = '$2y$10$y2aJsWjHhRzAUCg0X0RNL.b3pbbZywyb7mi71A2fDjcrTwxoBF5Yy';

    private readonly User $users;

    private readonly Session $session;

    public function __construct(?User $users = null, ?Session $session = null)
    {
        $this->users = $users ?? new User();
        $this->session = $session ?? new Session();
    }

    /**
     * Memproses autentikasi login beserta proteksi brute-force lockout dan pencatatan log.
     *
     * @return array{
     *     ok: bool,
     *     code?: string,
     *     error?: string,
     *     remaining_seconds?: int,
     *     redirect?: string,
     *     user?: array<string, mixed>
     * }
     */
    public function attemptLogin(
        string $username,
        string $password,
        string $selectedDivisi,
        string $ip = '',
        string $userAgent = '',
    ): array {
        $cleanUsername = trim($username);
        $selected = Divisi::tryFromInput($selectedDivisi);

        if ($selected === null) {
            return [
                'ok' => false,
                'code' => 'invalid_division',
                'error' => 'Silakan pilih level akses divisi terlebih dahulu.',
            ];
        }

        if ($cleanUsername === '' || $password === '') {
            return [
                'ok' => false,
                'code' => 'empty_credentials',
                'error' => 'Username dan password wajib diisi.',
            ];
        }

        $user = $this->users->findByUsername($cleanUsername);
        $hashToVerify = is_array($user) ? (string) ($user['password_hash'] ?? self::DUMMY_HASH) : self::DUMMY_HASH;
        $passwordOk = password_verify($password, $hashToVerify);

        $maxAttempts = max(1, (int) Config::get('security.max_login_attempts', 5));
        $lockoutSeconds = max(60, (int) Config::get('security.lockout_seconds', 600));

        if (is_array($user)) {
            $remainingLock = max(0, (int) ($user['sisa_kunci_detik'] ?? 0));
            if ($remainingLock > 0) {
                $this->safeLogWarning('Login ditolak: akun masih terkunci', [
                    'username' => $cleanUsername,
                    'remaining_seconds' => $remainingLock,
                    'ip' => $ip,
                ]);

                return [
                    'ok' => false,
                    'code' => 'locked',
                    'remaining_seconds' => $remainingLock,
                    'error' => sprintf(
                        'Terlalu banyak percobaan gagal. Akun terkunci sementara, coba lagi dalam %s.',
                        $this->formatRemainingDuration($remainingLock)
                    ),
                ];
            }
        }

        if (!is_array($user) || !$passwordOk) {
            if (is_array($user) && (int) ($user['aktif'] ?? 0) === 1) {
                $failState = $this->users->recordFailedAttempt(
                    (int) $user['id'],
                    $maxAttempts,
                    $lockoutSeconds
                );

                $this->safeLogWarning('Login gagal: password salah', [
                    'username' => $cleanUsername,
                    'attempts' => $failState['attempts'],
                    'locked' => $failState['locked'],
                    'ip' => $ip,
                    'user_agent' => $userAgent,
                ]);

                if ($failState['locked']) {
                    return [
                        'ok' => false,
                        'code' => 'locked',
                        'remaining_seconds' => $lockoutSeconds,
                        'error' => sprintf(
                            'Terlalu banyak percobaan gagal (%d kali). Akun terkunci selama %s.',
                            $maxAttempts,
                            $this->formatRemainingDuration($lockoutSeconds)
                        ),
                    ];
                }
            } else {
                $this->safeLogWarning('Login gagal: username tidak ditemukan atau nonaktif', [
                    'username' => $cleanUsername,
                    'ip' => $ip,
                    'user_agent' => $userAgent,
                ]);
            }

            return [
                'ok' => false,
                'code' => 'invalid_credentials',
                'error' => 'Username atau password salah.',
            ];
        }

        if ((int) ($user['aktif'] ?? 0) !== 1) {
            $this->safeLogWarning('Login ditolak: akun nonaktif', [
                'username' => $cleanUsername,
                'user_id' => (int) $user['id'],
                'ip' => $ip,
            ]);

            return [
                'ok' => false,
                'code' => 'inactive',
                'error' => 'Akun Anda sedang dinonaktifkan. Hubungi administrator.',
            ];
        }

        $userDivisi = Divisi::tryFromInput((string) ($user['divisi'] ?? ''));
        if ($userDivisi === null) {
            $this->safeLogWarning('Login ditolak: divisi akun tidak dikenali', [
                'username' => $cleanUsername,
                'user_id' => (int) $user['id'],
                'user_divisi' => (string) ($user['divisi'] ?? ''),
                'ip' => $ip,
            ]);

            return [
                'ok' => false,
                'code' => 'invalid_user_division',
                'error' => 'Konfigurasi divisi akun tidak valid. Hubungi administrator.',
            ];
        }

        if ($userDivisi !== $selected) {
            $this->safeLogWarning('Login ditolak: level akses divisi tidak cocok', [
                'username' => $cleanUsername,
                'user_divisi' => $userDivisi->value,
                'selected_divisi' => $selected->value,
                'ip' => $ip,
            ]);

            return [
                'ok' => false,
                'code' => 'division_mismatch',
                'error' => 'Akun ini tidak terdaftar pada divisi ' . $selected->shortLabel() . '.',
            ];
        }

        $userId = (int) $user['id'];
        $this->users->recordLoginSuccess($userId);

        $this->session->regenerate();
        Csrf::regenerate();

        $sessionUser = [
            'id' => $userId,
            'username' => (string) $user['username'],
            'nama' => (string) $user['nama'],
            'divisi' => $userDivisi->value,
            'id_petugas' => $user['id_petugas'] ?? null,
            'unit_kerja' => $user['unit_kerja'] ?? null,
        ];

        $this->session->set('user_id', $userId);
        $this->session->set('username', $sessionUser['username']);
        $this->session->set('nama', $sessionUser['nama']);
        $this->session->set('divisi', $sessionUser['divisi']);
        $this->session->set('divisi_key', $sessionUser['divisi']);
        $this->session->set('id_petugas', $sessionUser['id_petugas']);
        $this->session->set('unit_kerja', $sessionUser['unit_kerja']);
        $this->session->set('user', $sessionUser);

        $redirectTarget = $selected->homeUrl();

        $this->safeLogInfo('Login berhasil', [
            'user_id' => $userId,
            'username' => $sessionUser['username'],
            'divisi' => $sessionUser['divisi'],
            'target_divisi' => $selected->value,
            'ip' => $ip,
        ]);

        return [
            'ok' => true,
            'redirect' => $redirectTarget,
            'user' => $sessionUser,
        ];
    }

    public function logout(string $ip = ''): void
    {
        $userId = $this->session->get('user_id');
        $username = $this->session->get('username');

        if ($userId !== null) {
            $this->safeLogInfo('Logout pengguna', [
                'user_id' => (int) $userId,
                'username' => (string) $username,
                'ip' => $ip,
            ]);
        }

        $this->session->destroy();
    }

    /**
     * Memperbarui password pribadi pengguna yang sedang masuk.
     *
     * @return array{ok: bool, error?: string, message?: string}
     */
    public function changePassword(
        int $userId,
        string $currentPassword,
        string $newPassword,
        string $confirmPassword,
    ): array {
        $user = $this->users->findById($userId);
        if (!is_array($user) || (int) ($user['aktif'] ?? 0) !== 1) {
            return [
                'ok' => false,
                'error' => 'Akun tidak ditemukan atau sudah tidak aktif.',
            ];
        }

        $currentHash = (string) ($user['password_hash'] ?? '');
        if ($currentPassword === '' || $currentHash === '' || !password_verify($currentPassword, $currentHash)) {
            return [
                'ok' => false,
                'error' => 'Password lama tidak sesuai.',
            ];
        }

        if (strlen($newPassword) < 8) {
            return [
                'ok' => false,
                'error' => 'Password baru minimal 8 karakter.',
            ];
        }

        if ($newPassword !== $confirmPassword) {
            return [
                'ok' => false,
                'error' => 'Konfirmasi password baru tidak sama.',
            ];
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $this->users->updatePasswordHash($userId, $newHash);

        $this->session->regenerate();
        Csrf::regenerate();

        $this->safeLogInfo('Pengguna mengganti password sendiri', [
            'user_id' => $userId,
            'username' => (string) $user['username'],
        ]);

        return [
            'ok' => true,
            'message' => 'Password Anda berhasil diperbarui.',
        ];
    }

    /**
     * Mendaftarkan akun administrator pertama melalui halaman /setup.
     *
     * @return array{ok: bool, user_id?: int, error?: string, message?: string}
     */
    public function registerFirstAdmin(
        string $setupKeyInput,
        string $username,
        string $nama,
        string $password,
        string $confirmPassword,
    ): array {
        $expectedKey = trim((string) Config::get('app.setup_key', ''));
        if (strlen($expectedKey) < 8) {
            return [
                'ok' => false,
                'error' => 'SETUP_KEY di berkas .env belum diisi minimal 8 karakter.',
            ];
        }

        if (!hash_equals($expectedKey, trim($setupKeyInput))) {
            $this->safeLogWarning('Percobaan setup admin gagal: SETUP_KEY salah', [
                'username' => trim($username),
            ]);

            return [
                'ok' => false,
                'error' => 'Kode setup (SETUP_KEY) tidak sesuai.',
            ];
        }

        if (!$this->users->usersTableExists()) {
            return [
                'ok' => false,
                'error' => 'Tabel "users" belum tersedia. Jalankan migrasi database terlebih dahulu.',
            ];
        }

        if ($this->users->hasActiveAdmin()) {
            return [
                'ok' => false,
                'error' => 'Akun administrator aktif sudah tersedia. Halaman setup telah terkunci.',
            ];
        }

        $cleanUsername = trim($username);
        $cleanNama = trim($nama);

        if (preg_match('/^[a-zA-Z0-9._!@#$%&*+=?~^-]{3,40}$/', $cleanUsername) !== 1) {
            return [
                'ok' => false,
                'error' => 'Username harus 3–40 karakter (huruf, angka, dan simbol . _ - ! @ # $ % & * + = ? ~ ^ tanpa spasi).',
            ];
        }

        if ($this->users->usernameExists($cleanUsername)) {
            return [
                'ok' => false,
                'error' => sprintf('Username "%s" sudah digunakan. Gunakan username lain.', $cleanUsername),
            ];
        }

        $namaLen = mb_strlen($cleanNama, 'UTF-8');
        if ($namaLen < 2 || $namaLen > 100) {
            return [
                'ok' => false,
                'error' => 'Nama lengkap harus antara 2 hingga 100 karakter.',
            ];
        }

        if (strlen($password) < 8) {
            return [
                'ok' => false,
                'error' => 'Password minimal 8 karakter.',
            ];
        }

        if ($password !== $confirmPassword) {
            return [
                'ok' => false,
                'error' => 'Konfirmasi password tidak sama.',
            ];
        }

        $userId = $this->users->create([
            'username' => $cleanUsername,
            'nama' => mb_substr($cleanNama, 0, 100, 'UTF-8'),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'divisi' => Divisi::Admin->value,
            'aktif' => 1,
        ]);

        $this->safeLogInfo('Akun administrator pertama berhasil dibuat melalui /setup', [
            'user_id' => $userId,
            'username' => $cleanUsername,
        ]);

        return [
            'ok' => true,
            'user_id' => $userId,
            'message' => 'Admin pertama berhasil dibuat. Kosongkan SETUP_KEY di berkas .env, lalu masuk menggunakan akun tersebut.',
        ];
    }

    public function formatRemainingDuration(int $seconds): string
    {
        $seconds = max(1, $seconds);
        $minutes = intdiv($seconds, 60);
        $remSeconds = $seconds % 60;

        if ($minutes > 0 && $remSeconds > 0) {
            return sprintf('%d menit %d detik', $minutes, $remSeconds);
        }

        if ($minutes > 0) {
            return sprintf('%d menit', $minutes);
        }

        return sprintf('%d detik', $remSeconds);
    }

    /** @param array<string, mixed> $context */
    private function safeLogInfo(string $message, array $context = []): void
    {
        try {
            Logger::info($message, $context);
        } catch (\Throwable) {
            // Jangan gagalkan autentikasi bila direktori log tidak writable pada pengujian terisolasi
        }
    }

    /** @param array<string, mixed> $context */
    private function safeLogWarning(string $message, array $context = []): void
    {
        try {
            Logger::warning($message, $context);
        } catch (\Throwable) {
            // Jangan gagalkan autentikasi bila direktori log tidak writable pada pengujian terisolasi
        }
    }
}
