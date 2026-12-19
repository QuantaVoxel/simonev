<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\User;
use App\Services\AuthService;
use App\Services\PreflightService;
use Database\MigrationRunner;
use Database\SeederRunner;
use Throwable;

final class SetupController extends Controller
{
    private readonly User $users;

    private readonly AuthService $authService;

    private readonly string $basePath;

    public function __construct(
        View $view,
        Session $session,
        ?User $users = null,
        ?AuthService $authService = null,
        ?string $basePath = null,
    ) {
        parent::__construct($view, $session);
        $this->users = $users ?? new User();
        $this->authService = $authService ?? new AuthService($this->users, $session);
        $this->basePath = $basePath ?? dirname(__DIR__, 2);
    }

    public function index(Request $request): Response
    {
        return $this->renderSetupPage();
    }

    public function store(Request $request): Response
    {
        $action = trim((string) $request->input('action', 'create_admin'));

        if ($action === 'migrate') {
            return $this->handleInitialMigration();
        }

        $setupKeyInput = (string) ($request->input('setup_key') ?? $request->input('kunci') ?? '');
        $username = (string) $request->input('username', '');
        $nama = (string) $request->input('nama', '');
        $password = (string) $request->input('password', '');
        $confirmPassword = (string) ($request->input('password_confirmation') ?? $request->input('password2') ?? '');

        $result = $this->authService->registerFirstAdmin(
            $setupKeyInput,
            $username,
            $nama,
            $password,
            $confirmPassword
        );

        if (!$result['ok']) {
            return $this->renderSetupPage(
                error: (string) ($result['error'] ?? 'Gagal membuat akun administrator.'),
                old: [
                    'username' => trim($username),
                    'nama' => trim($nama),
                ],
                status: 422
            );
        }

        return $this->redirect(
            '/login',
            'flash_ok',
            (string) ($result['message'] ?? 'Admin pertama berhasil dibuat. Kosongkan SETUP_KEY di berkas .env, lalu masuk.')
        );
    }

    private function handleInitialMigration(): Response
    {
        $env = strtolower((string) Config::get('app.env', 'production'));
        if ($env !== 'local') {
            return $this->renderSetupPage(
                error: 'Migrasi otomatis melalui web hanya diizinkan saat APP_ENV=local. Jalankan "php bin/console migrate" melalui terminal.',
                status: 403
            );
        }

        try {
            $runner = MigrationRunner::fromBasePath($this->basePath);
            $runner->migrate();

            $seederRunner = SeederRunner::fromBasePath($this->basePath);
            if ($seederRunner->hasSeeder('CoreSeeder')) {
                $seederRunner->run('CoreSeeder');
            }

            return $this->redirect(
                '/setup',
                'flash_ok',
                'Migrasi database dan data referensi awal (CoreSeeder) berhasil dijalankan. Silakan buat akun administrator pertama.'
            );
        } catch (Throwable $e) {
            return $this->renderSetupPage(
                error: 'Gagal menjalankan migrasi database: ' . $e->getMessage(),
                status: 500
            );
        }
    }

    /** @param array<string, string> $old */
    private function renderSetupPage(string $error = '', array $old = [], int $status = 200): Response
    {
        $preflight = (new PreflightService($this->basePath))->run();
        $tablesReady = $this->users->usersTableExists();
        $isLocalEnv = strtolower((string) Config::get('app.env', 'production')) === 'local';

        return $this->view('setup/index', [
            'pageTitle' => 'Setup Awal Administrator',
            'authDivision' => 'admin',
            'authCaptionTitle' => 'Setup Awal SIMONEV BPJS',
            'authCaptionText' => 'Pemeriksaan prasyarat sistem dan pembuatan akun Administrator pertama yang aman.',
            'preflight' => $preflight,
            'tablesReady' => $tablesReady,
            'isLocalEnv' => $isLocalEnv,
            'error' => $error,
            'old' => $old,
        ], 'layouts/auth', $status);
    }
}
