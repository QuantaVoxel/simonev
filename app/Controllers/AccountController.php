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
use App\Services\AuthService;

final class AccountController extends Controller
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

    public function index(Request $request): Response
    {
        return $this->renderAccountPage();
    }

    public function updatePassword(Request $request): Response
    {
        $userId = (int) ($this->session->get('user_id') ?? 0);
        if ($userId <= 0) {
            return Response::redirect('/login');
        }

        $currentPassword = (string) ($request->input('current_password') ?? $request->input('lama') ?? '');
        $newPassword = (string) ($request->input('new_password') ?? $request->input('baru') ?? '');
        $confirmPassword = (string) ($request->input('new_password_confirmation') ?? $request->input('baru2') ?? '');

        $result = $this->authService->changePassword(
            $userId,
            $currentPassword,
            $newPassword,
            $confirmPassword
        );

        if (!$result['ok']) {
            return $this->renderAccountPage(
                error: (string) ($result['error'] ?? 'Gagal memperbarui password.'),
                status: 422
            );
        }

        return $this->redirect(
            '/akun',
            'flash_ok',
            (string) ($result['message'] ?? 'Password Anda berhasil diperbarui.')
        );
    }

    private function renderAccountPage(string $error = '', int $status = 200): Response
    {
        $userId = (int) ($this->session->get('user_id') ?? 0);
        $user = $userId > 0 ? $this->users->findById($userId) : null;

        if (!is_array($user)) {
            $this->session->destroy();
            return Response::redirect('/login?reason=inactive');
        }

        $divisi = Divisi::tryFromInput((string) ($user['divisi'] ?? ''));
        $homeUrl = $divisi?->homeUrl() ?? '/admin/portal';

        return $this->view('account/index', [
            'pageTitle' => 'Ganti Password',
            'pageSubtitle' => 'Gunakan password yang kuat dan jangan dibagikan kepada siapa pun.',
            'breadcrumbs' => ['Akun Saya' => null, 'Ganti Password' => null],
            'user' => $user,
            'divisiLabel' => $divisi?->label() ?? strtoupper((string) ($user['divisi'] ?? '')),
            'homeUrl' => $homeUrl,
            'error' => $error,
        ], 'layouts/app', $status);
    }
}
