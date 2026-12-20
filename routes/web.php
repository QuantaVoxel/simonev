<?php

declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\Admin\BackupController;
use App\Controllers\AuthController;
use App\Controllers\Kepesertaan\BadanUsahaController;
use App\Controllers\Kepesertaan\DashboardController as KepesertaanDashboardController;
use App\Controllers\Kepesertaan\ExportBarController;
use App\Controllers\Kepesertaan\PanduanController as KepesertaanPanduanController;
use App\Controllers\Kepesertaan\RekapPdttController;
use App\Controllers\Pkp\PkpApiController;
use App\Controllers\Pkp\PkpController;
use App\Controllers\PortalController;
use App\Controllers\SettingController;
use App\Controllers\SetupController;
use App\Controllers\UserController;
use App\Controllers\Yanfaskes\BerkasController as YanfaskesBerkasController;
use App\Controllers\Yanfaskes\DashboardController as YanfaskesDashboardController;
use App\Controllers\Yanfaskes\ExportController as YanfaskesExportController;
use App\Controllers\Yanfaskes\FaskesController as YanfaskesFaskesController;
use App\Controllers\Yanfaskes\ImportController as YanfaskesImportController;
use App\Controllers\Yanfaskes\MasterItemController as YanfaskesMasterItemController;
use App\Controllers\Yanfaskes\PenunjangBerkasController as YanfaskesPenunjangBerkasController;
use App\Controllers\Yanfaskes\PenunjangController as YanfaskesPenunjangController;
use App\Controllers\Yanfaskes\RekapController as YanfaskesRekapController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

/** @var Router $router */

// Pengalih cerdas & Health Check
$router->get('/', [AuthController::class, 'home']);
$router->get('/health', static function (Request $request): Response {
    return Response::json([
        'ok' => true,
        'app' => 'SIMONEV BPJS',
        'php' => PHP_VERSION,
    ]);
});

// Setup Administrator Pertama (dilindungi SetupGuardMiddleware)
$router->get('/setup', [SetupController::class, 'index'], ['setup_guard']);
$router->post('/setup', [SetupController::class, 'store'], ['setup_guard', 'csrf']);

// Autentikasi (Login & Logout)
$router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
$router->post('/login', [AuthController::class, 'login'], ['guest', 'csrf']);
$router->post('/logout', [AuthController::class, 'logout'], ['csrf']);

// Akun Pribadi (Semua divisi terautentikasi)
$router->get('/akun', [AccountController::class, 'index'], ['auth', 'session_validator']);
$router->post('/akun', [AccountController::class, 'updatePassword'], ['csrf', 'auth', 'session_validator']);

// Portal Admin (/portal dan alias /admin/portal)
$router->get('/portal', [PortalController::class, 'index'], ['auth', 'session_validator', 'role:admin']);
$router->get('/admin/portal', [PortalController::class, 'index'], ['auth', 'session_validator', 'role:admin']);

// Kelola Pengguna (khusus role admin; mendukung /pengguna dan alias /admin/pengguna)
$router->group('/pengguna', ['auth', 'session_validator', 'role:admin'], function (Router $r): void {
    $r->get('/', [UserController::class, 'index']);
    $r->post('/', [UserController::class, 'store'], ['csrf']);
    $r->post('/{id}/update', [UserController::class, 'update'], ['csrf']);
    $r->post('/{id}/toggle', [UserController::class, 'toggle'], ['csrf']);
    $r->post('/{id}/reset-password', [UserController::class, 'resetPassword'], ['csrf']);
    $r->post('/{id}/delete', [UserController::class, 'delete'], ['csrf']);
});

$router->group('/admin/pengguna', ['auth', 'session_validator', 'role:admin'], function (Router $r): void {
    $r->get('/', [UserController::class, 'index']);
    $r->post('/', [UserController::class, 'store'], ['csrf']);
    $r->post('/{id}/update', [UserController::class, 'update'], ['csrf']);
    $r->post('/{id}/toggle', [UserController::class, 'toggle'], ['csrf']);
    $r->post('/{id}/reset-password', [UserController::class, 'resetPassword'], ['csrf']);
    $r->post('/{id}/delete', [UserController::class, 'delete'], ['csrf']);
});

// Pengaturan Aplikasi (khusus role admin; mendukung /pengaturan dan alias /admin/pengaturan)
$router->get('/pengaturan', [SettingController::class, 'index'], ['auth', 'session_validator', 'role:admin']);
$router->post('/pengaturan', [SettingController::class, 'update'], ['csrf', 'auth', 'session_validator', 'role:admin']);
$router->get('/admin/pengaturan', [SettingController::class, 'index'], ['auth', 'session_validator', 'role:admin']);
$router->post('/admin/pengaturan', [SettingController::class, 'update'], ['csrf', 'auth', 'session_validator', 'role:admin']);

// Backup Database & Lampiran (khusus role admin — Fase 2 Opsional)
$router->group('/admin/backup', ['auth', 'session_validator', 'role:admin'], function (Router $r): void {
    $r->get('/', [BackupController::class, 'index']);
    $r->post('/', [BackupController::class, 'download'], ['csrf']);
    $r->post('/download', [BackupController::class, 'download'], ['csrf']);
});
$router->get('/backup', [BackupController::class, 'index'], ['auth', 'session_validator', 'role:admin']);
$router->post('/backup', [BackupController::class, 'download'], ['csrf', 'auth', 'session_validator', 'role:admin']);

// Modul PKP (SiBlast) & API JSON PKP (dilindungi Auth + SessionValidator + RoleMiddleware)
$router->group('/pkp', ['auth', 'session_validator', 'role:pkp'], function (Router $r): void {
    $r->get('/', [PkpController::class, 'index']);
    $r->get('/rekap-bu', [PkpController::class, 'rekapBu']);
    $r->get('/rekap-pn', [PkpController::class, 'rekapPn']);
    $r->get('/lunas', [PkpController::class, 'lunas']);
    $r->get('/api', [PkpApiController::class, 'handle']);
    $r->post('/api', [PkpApiController::class, 'handle'], ['csrf']);
    $r->get('/api/{action}', [PkpApiController::class, 'handle']);
    $r->post('/api/{action}', [PkpApiController::class, 'handle'], ['csrf']);
});

$router->group('/kepesertaan', ['auth', 'session_validator', 'role:kepesertaan'], function (Router $r): void {
    $r->get('/', [KepesertaanDashboardController::class, 'index']);
    $r->get('/badan-usaha', [BadanUsahaController::class, 'index']);
    $r->get('/badan-usaha/tambah', [BadanUsahaController::class, 'create']);
    $r->post('/badan-usaha', [BadanUsahaController::class, 'store'], ['csrf']);
    $r->get('/badan-usaha/{id}/edit', [BadanUsahaController::class, 'edit']);
    $r->post('/badan-usaha/{id}', [BadanUsahaController::class, 'update'], ['csrf']);
    $r->put('/badan-usaha/{id}', [BadanUsahaController::class, 'update'], ['csrf']);
    $r->delete('/badan-usaha/{id}', [BadanUsahaController::class, 'destroy'], ['csrf']);
    $r->post('/badan-usaha/{id}/hapus', [BadanUsahaController::class, 'destroy'], ['csrf']);
    $r->get('/panduan', [KepesertaanPanduanController::class, 'index']);
    $r->get('/panduan/template/{jenis}', [KepesertaanPanduanController::class, 'downloadTemplate']);
    $r->get('/rekonsiliasi', [RekapPdttController::class, 'index']);
    $r->get('/rekonsiliasi/cetak-excel', [ExportBarController::class, 'export']);
    $r->post('/rekonsiliasi', [RekapPdttController::class, 'storeMany'], ['csrf']);
    $r->post('/rekonsiliasi/simpan', [RekapPdttController::class, 'storeMany'], ['csrf']);
    $r->delete('/rekonsiliasi/{id}', [RekapPdttController::class, 'destroy'], ['csrf']);
    $r->post('/rekonsiliasi/{id}/hapus', [RekapPdttController::class, 'destroy'], ['csrf']);
});

$router->group('/yanfaskes', ['auth', 'session_validator', 'role:yanfaskes'], function (Router $r): void {
    $r->get('/', [YanfaskesDashboardController::class, 'index']);
    $r->get('/dashboard', [YanfaskesDashboardController::class, 'index']);
    $r->get('/rekap', [YanfaskesRekapController::class, 'index']);
    $r->get('/fkrtl-rekap', [YanfaskesFaskesController::class, 'redirectFkrtlRekap']);
    $r->get('/fkrtl_rekap', [YanfaskesFaskesController::class, 'redirectFkrtlRekap']);

    // Daftar, Identitas, Salin Tahun, Detail FKTP & Checklist FKRTL
    $r->get('/daftar', [YanfaskesFaskesController::class, 'index']);
    $r->get('/faskes/tambah', [YanfaskesFaskesController::class, 'create']);
    $r->post('/faskes', [YanfaskesFaskesController::class, 'store'], ['csrf']);
    $r->post('/faskes/salin-tahun', [YanfaskesFaskesController::class, 'copyYear'], ['csrf']);
    $r->get('/faskes/{id}/edit', [YanfaskesFaskesController::class, 'edit']);
    $r->post('/faskes/{id}', [YanfaskesFaskesController::class, 'update'], ['csrf']);
    $r->put('/faskes/{id}', [YanfaskesFaskesController::class, 'update'], ['csrf']);
    $r->delete('/faskes/{id}', [YanfaskesFaskesController::class, 'destroy'], ['csrf']);
    $r->post('/faskes/{id}/hapus', [YanfaskesFaskesController::class, 'destroy'], ['csrf']);
    $r->get('/faskes/{id}/detail', [YanfaskesFaskesController::class, 'detailFktp']);
    $r->post('/faskes/{id}/detail', [YanfaskesFaskesController::class, 'detailFktp'], ['csrf']);
    $r->get('/faskes/{id}/checklist', [YanfaskesFaskesController::class, 'checklistFkrtl']);
    $r->post('/faskes/{id}/checklist', [YanfaskesFaskesController::class, 'checklistFkrtl'], ['csrf']);

    // Berkas Lampiran FKTP & FKRTL (SEC-04)
    $r->get('/berkas/{id}', [YanfaskesBerkasController::class, 'show']);
    $r->post('/berkas/upload', [YanfaskesBerkasController::class, 'upload'], ['csrf']);
    $r->post('/berkas', [YanfaskesBerkasController::class, 'upload'], ['csrf']);
    $r->post('/berkas/hapus', [YanfaskesBerkasController::class, 'destroy'], ['csrf']);
    $r->post('/berkas/{id}/hapus', [YanfaskesBerkasController::class, 'destroy'], ['csrf']);
    $r->delete('/berkas/{id}', [YanfaskesBerkasController::class, 'destroy'], ['csrf']);

    // Berkas Lampiran Faskes Penunjang (SEC-04)
    $r->get('/penunjang/berkas/{id}', [YanfaskesPenunjangBerkasController::class, 'show']);
    $r->post('/penunjang/berkas/upload', [YanfaskesPenunjangBerkasController::class, 'upload'], ['csrf']);
    $r->post('/penunjang/berkas', [YanfaskesPenunjangBerkasController::class, 'upload'], ['csrf']);
    $r->post('/penunjang/berkas/hapus', [YanfaskesPenunjangBerkasController::class, 'destroy'], ['csrf']);
    $r->post('/penunjang/berkas/{id}/hapus', [YanfaskesPenunjangBerkasController::class, 'destroy'], ['csrf']);
    $r->delete('/penunjang/berkas/{id}', [YanfaskesPenunjangBerkasController::class, 'destroy'], ['csrf']);

    // Faskes Penunjang: Apotek, Lab & Optik
    $r->get('/penunjang', [YanfaskesPenunjangController::class, 'index']);
    $r->post('/penunjang', [YanfaskesPenunjangController::class, 'store'], ['csrf']);
    $r->post('/penunjang/salin-tahun', [YanfaskesPenunjangController::class, 'copyYear'], ['csrf']);
    $r->get('/penunjang/{id}', [YanfaskesPenunjangController::class, 'show']);
    $r->post('/penunjang/{id}', [YanfaskesPenunjangController::class, 'update'], ['csrf']);
    $r->put('/penunjang/{id}', [YanfaskesPenunjangController::class, 'update'], ['csrf']);
    $r->delete('/penunjang/{id}', [YanfaskesPenunjangController::class, 'destroy'], ['csrf']);
    $r->post('/penunjang/{id}/hapus', [YanfaskesPenunjangController::class, 'destroy'], ['csrf']);

    // Import CSV & Pusat Export CSV/ZIP (SEC-03)
    $r->get('/import', [YanfaskesImportController::class, 'index']);
    $r->post('/import', [YanfaskesImportController::class, 'store'], ['csrf']);
    $r->get('/export', [YanfaskesExportController::class, 'index']);

    // Pengelola Master Butir FKTP & Toggle Wajib (Fase 2 Opsional)
    $r->get('/master-item', [YanfaskesMasterItemController::class, 'index']);
    $r->post('/master-item/{id}/toggle-wajib', [YanfaskesMasterItemController::class, 'toggleWajib'], ['csrf']);
    $r->post('/master-item/{id}/label', [YanfaskesMasterItemController::class, 'updateLabel'], ['csrf']);
});
