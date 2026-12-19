<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\ExceptionHandler;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Middleware\SecurityHeadersMiddleware;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Pengujian otomatis audit kepatuhan keamanan (SEC-01 s.d. SEC-07),
 * integritas arsitektur MVC, aset offline DESIGN.md, dan arsip legacy.
 */
final class SecurityAndComplianceAuditTest extends TestCase
{
    private string $basePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->basePath = dirname(__DIR__);
    }

    public function testSecurityHeadersAndCspAreConfiguredAndAppliedOnDebugOff500(): void
    {
        Config::reload($this->basePath . '/config');
        Config::set('app.env', 'production');
        Config::set('app.debug', false);

        $app = new Application($this->basePath);
        $notFound = $app->handle(new Request('GET', '/rute-tidak-ditemukan-audit', '', [], [], [], []));
        $headers = $notFound->headers();

        self::assertSame(404, $notFound->status());
        self::assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
        self::assertSame('SAMEORIGIN', $headers['X-Frame-Options'] ?? null);
        self::assertSame('strict-origin-when-cross-origin', $headers['Referrer-Policy'] ?? null);
        self::assertArrayHasKey('Content-Security-Policy', $headers);
        self::assertStringContainsString("default-src 'self'", $headers['Content-Security-Policy']);
        self::assertStringContainsString("script-src 'self'", $headers['Content-Security-Policy']);
        self::assertStringNotContainsString("'unsafe-inline'", explode(';', $headers['Content-Security-Policy'])[1] ?? '');

        $req = new Request('GET', '/health', '', [], [], [], []);
        $errResp = (new SecurityHeadersMiddleware())->apply(
            ExceptionHandler::handle(new \RuntimeException('DB secret password=rahasia'), $req)
        );
        self::assertSame(500, $errResp->status());
        self::assertStringNotContainsString('rahasia', $errResp->content());
        self::assertStringNotContainsString('Stack trace', $errResp->content());
        self::assertArrayHasKey('Content-Security-Policy', $errResp->headers());
    }

    public function testAllMutatingRoutesUseCsrfAndProtectedRoutesUseSessionValidator(): void
    {
        $view = new View($this->basePath . '/app/Views');
        $session = new Session();
        $router = new Router($view, $session);
        require $this->basePath . '/routes/web.php';

        $prop = new ReflectionProperty(Router::class, 'routes');
        $routes = $prop->getValue($router);
        self::assertIsArray($routes);
        self::assertNotEmpty($routes);

        $mutatingMethods = ['POST', 'PUT', 'PATCH', 'DELETE'];
        $protectedPrefixes = ['/akun', '/portal', '/admin', '/pengguna', '/pengaturan', '/pkp', '/kepesertaan', '/yanfaskes'];

        foreach ($routes as $route) {
            $method = (string) $route['method'];
            $pattern = (string) $route['pattern'];
            /** @var array<int, string> $mw */
            $mw = $route['middleware'];

            if (in_array($method, $mutatingMethods, true)) {
                self::assertContains(
                    'csrf',
                    $mw,
                    sprintf('Rute mutasi %s %s wajib menggunakan middleware csrf (SEC-07).', $method, $pattern)
                );
            }

            foreach ($protectedPrefixes as $prefix) {
                if ($pattern === $prefix || str_starts_with($pattern, $prefix . '/')) {
                    self::assertContains(
                        'auth',
                        $mw,
                        sprintf('Rute terproteksi %s %s wajib memakai auth.', $method, $pattern)
                    );
                    self::assertContains(
                        'session_validator',
                        $mw,
                        sprintf('Rute terproteksi %s %s wajib memakai session_validator (SEC-02).', $method, $pattern)
                    );
                }
            }
        }
    }

    public function testNoMysqliNoNativeDialogsNoInlineExecutableScriptsAndNoExternalCdns(): void
    {
        $phpDirs = ['app', 'config', 'database', 'public', 'routes'];
        foreach ($phpDirs as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->basePath . '/' . $dir));
            foreach ($it as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $content = (string) file_get_contents($file->getPathname());
                self::assertDoesNotMatchRegularExpression(
                    '/\bmysqli(_[a-z_]+)?\b/i',
                    $content,
                    'Ditemukan pemakaian mysqli pada ' . $file->getPathname()
                );
            }
        }

        // Audit Views: tidak ada script executable inline, tidak ada on*= handler, tidak ada CDN eksternal, tidak ada backup.php
        $viewIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->basePath . '/app/Views'));
        foreach ($viewIt as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $path = $file->getPathname();
            $content = (string) file_get_contents($path);

            self::assertDoesNotMatchRegularExpression(
                '/<script(?![^>]*\bsrc=)(?![^>]*type=["\']application\/json["\'])/i',
                $content,
                'Inline executable <script> ditemukan di ' . $path
            );
            self::assertDoesNotMatchRegularExpression(
                '/\bon(click|change|submit|load|input|keyup|keydown)\s*=/i',
                $content,
                'Inline event handler ditemukan di ' . $path
            );
            self::assertStringNotContainsString('backup.php', $content, 'Tautan yatim backup.php ditemukan di ' . $path);
            self::assertDoesNotMatchRegularExpression(
                '#https?://(?!wa\.me|www\.w3\.org)#i',
                $content,
                'URL/CDN eksternal ditemukan di ' . $path
            );
        }

        // Audit JS: tidak ada alert()/confirm()/prompt(), tidak ada CDN eksternal, tidak ada innerHTML sembarangan
        $jsFiles = glob($this->basePath . '/public/assets/js/*.js') ?: [];
        self::assertNotEmpty($jsFiles);
        foreach ($jsFiles as $jsFile) {
            $content = (string) file_get_contents($jsFile);
            self::assertDoesNotMatchRegularExpression(
                '/(?<![.\w])(window\.)?(alert|confirm|prompt)\s*\(/',
                $content,
                'Dialog native alert/confirm/prompt ditemukan di ' . $jsFile
            );
            self::assertDoesNotMatchRegularExpression(
                '/\b(outerHTML|insertAdjacentHTML)\b|document\.write\s*\(/',
                $content,
                'DOM sink berbahaya ditemukan di ' . $jsFile
            );
            if (basename($jsFile) !== 'app.js') {
                self::assertStringNotContainsString(
                    'innerHTML',
                    $content,
                    'innerHTML ditemukan di ' . $jsFile
                );
            }
        }
    }

    public function testCssHasNoUndefinedVariablesAndLegacyArchiveIsOutsidePublic(): void
    {
        $css = (string) file_get_contents($this->basePath . '/public/assets/css/app.css');
        preg_match_all('/--([a-z0-9-]+)\s*:/i', $css, $defs);
        preg_match_all('/var\(--([a-z0-9-]+)\)/i', $css, $uses);
        $missingVars = array_values(array_diff(array_unique($uses[1]), array_unique($defs[1])));
        self::assertSame([], $missingVars, 'Variabel CSS tidak terdefinisi ditemukan: ' . implode(', ', $missingVars));
        self::assertStringContainsString('@media print', $css);
        self::assertStringContainsString(':focus-visible', $css);

        // Pastikan .htaccess berlapis tersedia
        self::assertFileExists($this->basePath . '/.htaccess');
        self::assertFileExists($this->basePath . '/public/.htaccess');
        self::assertFileExists($this->basePath . '/storage/.htaccess');

        // Pastikan arsip SQL lama berada di database/legacy/ dan tidak ada .sql/.csv di public/
        self::assertFileExists($this->basePath . '/database/legacy/database.sql');
        self::assertFileExists($this->basePath . '/database/legacy/migrasi_wajib.sql');
        self::assertFileExists($this->basePath . '/database/legacy/data_contoh_fkrtl.sql');

        $publicIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->basePath . '/public'));
        foreach ($publicIt as $file) {
            if ($file->isFile()) {
                self::assertNotContains(
                    strtolower($file->getExtension()),
                    ['sql', 'csv', 'env', 'bak'],
                    'Berkas sensitif tidak boleh berada di public/: ' . $file->getPathname()
                );
            }
        }
    }
}
