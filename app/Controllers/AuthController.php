<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Enums\Divisi;
use App\Models\User;
use App\Services\AuthService;

final class AuthController extends Controller
{
    private readonly User $users;

    private readonly AuthService $authService;

    public function __construct(
        View $view,
        Session $session,
        ?User $users = null,
        ?AuthService $authService = null,
    ) {
        parent::__construct($view, $session);
        $this->users = $users ?? new User();
        $this->authService = $authService ?? new AuthService($this->users, $session);
    }

    /**
     * Pengalih cerdas pada rute root (/).
     */
    public function home(Request $request): Response
    {
        $userId = (int) ($this->session->get('user_id') ?? 0);
        if ($userId > 0) {
            $activeUser = $this->users->findForSession($userId);
            if (!is_array($activeUser) || (int) ($activeUser['aktif'] ?? 0) !== 1) {
                $this->session->destroy();
                return Response::redirect('/login?reason=inactive');
            }

            $divisi = Divisi::tryFromInput((string) ($activeUser['divisi'] ?? ''));
            return Response::redirect($divisi?->homeUrl() ?? '/admin/portal');
        }

        $setupKey = trim((string) Config::get('app.setup_key', ''));
        if (strlen($setupKey) >= 8 && !$this->users->hasActiveAdmin()) {
            return Response::redirect('/setup');
        }

        return Response::redirect('/login');
    }

    public function showLogin(Request $request): Response
    {
        $rawDivisi = $request->query('divisi');
        $hasExplicitDivision = is_string($rawDivisi) && Divisi::tryFromInput($rawDivisi) !== null;
        $selectedDivisi = $hasExplicitDivision
            ? Divisi::tryFromInput((string) $rawDivisi)->value
            : Divisi::Pkp->value;

        $error = '';
        $reason = (string) $request->query('reason', '');
        if ($reason === 'inactive') {
            $error = 'Sesi Anda berakhir karena akun dinonaktifkan atau berubah. Hubungi administrator.';
        }

        return $this->renderLoginPage($selectedDivisi, $hasExplicitDivision, '', $error);
    }

    public function login(Request $request): Response
    {
        $username = (string) $request->input('username', '');
        $password = (string) $request->input('password', '');
        $rawDivisi = (string) $request->input('divisi', '');

        $parsedDivisi = Divisi::tryFromInput($rawDivisi);
        $selectedDivisi = $parsedDivisi?->value ?? Divisi::Pkp->value;

        $result = $this->authService->attemptLogin(
            $username,
            $password,
            $rawDivisi,
            $request->ip(),
            $request->userAgent()
        );

        if (!$result['ok']) {
            $status = ($result['code'] ?? '') === 'locked' ? 429 : 422;
            return $this->renderLoginPage(
                selectedDivisi: $selectedDivisi,
                hasExplicitDivision: $parsedDivisi !== null,
                oldUsername: trim($username),
                error: (string) ($result['error'] ?? 'Login gagal.'),
                status: $status
            );
        }

        return Response::redirect((string) ($result['redirect'] ?? '/admin/portal'));
    }

    public function logout(Request $request): Response
    {
        $this->authService->logout($request->ip());
        $this->session->start();

        return $this->redirect('/login', 'flash_ok', 'Anda telah keluar dari aplikasi.');
    }

    private function renderLoginPage(
        string $selectedDivisi,
        bool $hasExplicitDivision,
        string $oldUsername,
        string $error,
        int $status = 200,
    ): Response {
        $tablesReady = $this->users->usersTableExists();
        $needsSetup = false;
        $setupAvailable = false;

        if ($tablesReady) {
            $hasAdmin = $this->users->hasActiveAdmin();
            $needsSetup = !$hasAdmin;
            $setupKey = trim((string) Config::get('app.setup_key', ''));
            $setupAvailable = $needsSetup && strlen($setupKey) >= 8;
        }

        $divisions = [
            Divisi::Pkp->value => [
                'label' => Divisi::Pkp->shortLabel(),
                'desc' => Divisi::Pkp->description(),
            ],
            Divisi::Kepesertaan->value => [
                'label' => Divisi::Kepesertaan->shortLabel(),
                'desc' => Divisi::Kepesertaan->description(),
            ],
            Divisi::Yanfaskes->value => [
                'label' => Divisi::Yanfaskes->shortLabel(),
                'desc' => Divisi::Yanfaskes->description(),
            ],
            Divisi::Admin->value => [
                'label' => Divisi::Admin->shortLabel(),
                'desc' => Divisi::Admin->description(),
            ],
        ];

        return $this->view('auth/login', [
            'pageTitle' => 'Masuk',
            'authDivision' => $selectedDivisi,
            'authCaptionTitle' => 'SIMONEV BPJS Kesehatan',
            'authCaptionText' => 'Sistem Informasi Monitoring & Evaluasi Terpadu — Cabang Makassar (PKP · Kepesertaan · Yanfaskes).',
            'divisions' => $divisions,
            'selectedDivisi' => $selectedDivisi,
            'hasExplicitDivision' => $hasExplicitDivision,
            'oldUsername' => $oldUsername,
            'error' => $error,
            'tablesReady' => $tablesReady,
            'needsSetup' => $needsSetup,
            'setupAvailable' => $setupAvailable,
        ], 'layouts/auth', $status);
    }
}
