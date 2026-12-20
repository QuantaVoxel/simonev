<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\Url;
use App\Core\View;
use App\Middleware\MiddlewareInterface;
use Dotenv\Dotenv;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CoreFrameworkTest extends TestCase
{
    private string $basePath;
    private string $tmpViewsDir;

    /** @var array<string, mixed> */
    private array $originalServer;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
        $this->originalServer = $_SERVER;

        $this->basePath = dirname(__DIR__);
        if (is_file($this->basePath . '/.env')) {
            Dotenv::createImmutable($this->basePath)->safeLoad();
        }
        Config::reload($this->basePath . '/config');

        $this->tmpViewsDir = sys_get_temp_dir() . '/simonev_views_' . bin2hex(random_bytes(4));
        mkdir($this->tmpViewsDir . '/layouts', 0775, true);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        $_SERVER = $this->originalServer;
        $this->removeDirectory($this->tmpViewsDir);
        parent::tearDown();
    }

    public function testRouterDispatchesMethodsGroupsParamsAndNotFound(): void
    {
        $view = new View($this->basePath . '/app/Views');
        $session = new Session();
        $router = new Router($view, $session);
        $router->registerMiddleware('trace', DummyTraceMiddleware::class);

        $router->group('/api/v1', ['trace:grp'], function (Router $r): void {
            $r->get('/items/{id}', static function (Request $req): Response {
                return Response::json([
                    'id' => $req->param('id'),
                    'trace' => $req->query('__trace'),
                ]);
            }, ['trace:route']);

            $r->post('/items', static fn (Request $req): Response => Response::json([
                'created' => $req->input('name'),
            ], 201));

            $r->put('/items/{id}', static fn (Request $req): Response => Response::json([
                'updated' => $req->param('id'),
            ]));

            $r->delete('/items/{id}', static fn (Request $req): Response => Response::json([
                'deleted' => $req->param('id'),
            ]));
        });

        $getRes = $router->dispatch(new Request('GET', '/api/v1/items/42', '', [], [], [], []));
        self::assertSame(200, $getRes->status());
        $getBody = json_decode($getRes->content(), true);
        self::assertSame('42', $getBody['id'] ?? null);
        self::assertSame(['grp', 'route'], $getRes->headers()['X-Trace'] ?? null ? explode(',', $getRes->headers()['X-Trace']) : []);

        $postRes = $router->dispatch(new Request('POST', '/api/v1/items', '', [], ['name' => 'FKTP Makassar'], [], []));
        self::assertSame(201, $postRes->status());
        self::assertStringContainsString('FKTP Makassar', $postRes->content());

        $putRes = $router->dispatch(new Request('PUT', '/api/v1/items/9', '', [], [], [], []));
        self::assertSame(200, $putRes->status());
        self::assertStringContainsString('"updated":"9"', $putRes->content());

        $delRes = $router->dispatch(new Request('DELETE', '/api/v1/items/9', '', [], [], [], []));
        self::assertSame(200, $delRes->status());
        self::assertStringContainsString('"deleted":"9"', $delRes->content());

        $notFoundJson = $router->dispatch(new Request(
            'GET',
            '/api/v1/missing',
            '',
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json']
        ));
        self::assertSame(404, $notFoundJson->status());
        self::assertStringContainsString('Rute tidak ditemukan', $notFoundJson->content());

        $notFoundHtml = $router->dispatch(new Request('GET', '/halaman-tidak-ada', '', [], [], [], []));
        self::assertSame(404, $notFoundHtml->status());
        self::assertStringContainsString('404', $notFoundHtml->content());
    }

    public function testRequestInputPrecedenceHeadersJsonAndResponseImmutability(): void
    {
        $req = new Request(
            method: 'POST',
            path: '/pengguna',
            basePath: '',
            query: ['page' => '2', 'shared' => 'from_query'],
            post: ['shared' => 'from_post'],
            files: [],
            server: [
                'REMOTE_ADDR' => '10.10.0.5',
                'HTTP_USER_AGENT' => 'Mozilla/5.0 Test',
                'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
                'CONTENT_TYPE' => 'application/json',
            ],
            rawBody: '{"json_only":"val","shared":"from_json"}'
        );

        self::assertTrue($req->isMethod('post'));
        self::assertSame('2', $req->query('page'));
        self::assertSame('from_post', $req->input('shared'));
        self::assertSame('val', $req->input('json_only'));
        self::assertSame('10.10.0.5', $req->ip());
        self::assertSame('Mozilla/5.0 Test', $req->userAgent());
        self::assertSame('application/json', $req->header('Content-Type'));
        self::assertTrue($req->expectsJson());

        $res1 = Response::html('<p>Halo</p>', 200);
        $res2 = $res1->withHeader('X-Custom', 'abc');

        self::assertArrayNotHasKey('X-Custom', $res1->headers());
        self::assertSame('abc', $res2->headers()['X-Custom'] ?? null);
        self::assertSame('nosniff', $res2->headers()['X-Content-Type-Options'] ?? null);
        self::assertSame('SAMEORIGIN', $res2->headers()['X-Frame-Options'] ?? null);
        self::assertSame('strict-origin-when-cross-origin', $res2->headers()['Referrer-Policy'] ?? null);
    }

    public function testUrlHelperAvoidsPortMismatchOnActiveHttpRequests(): void
    {
        Config::set('app.url', 'http://127.0.0.1:8000');

        // Saat CLI / unit test tanpa HTTP_HOST -> memakai APP_URL
        unset($_SERVER['HTTP_HOST'], $_SERVER['SCRIPT_NAME']);
        self::assertSame('http://127.0.0.1:8000/login', Url::to('/login'));

        // Saat server HTTP berjalan di port berbeda (mis. php -S 127.0.0.1:8089 -t public)
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8089';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        self::assertSame('/login', Url::to('/login'));
        self::assertSame('/assets/css/app.css', Url::to('/assets/css/app.css'));

        // Saat berjalan di subdirektori Apache (mis. /simonev-bpjs/public)
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['SCRIPT_NAME'] = '/simonev-bpjs/public/index.php';
        self::assertSame('/simonev-bpjs/public/login', Url::to('/login'));
    }

    public function testCsrfTokenGenerationVerificationAndRegeneration(): void
    {
        $token1 = Csrf::token();
        self::assertSame(64, strlen($token1));
        self::assertSame($token1, Csrf::token());
        self::assertTrue(Csrf::verify($token1));
        self::assertFalse(Csrf::verify(null));
        self::assertFalse(Csrf::verify(''));
        self::assertFalse(Csrf::verify(str_repeat('a', 64)));

        $fieldHtml = Csrf::field();
        self::assertStringContainsString('name="_csrf"', $fieldHtml);
        self::assertStringContainsString($token1, $fieldHtml);

        $token2 = Csrf::regenerate();
        self::assertNotSame($token1, $token2);
        self::assertFalse(Csrf::verify($token1));
        self::assertTrue(Csrf::verify($token2));
    }

    public function testViewEscapeHelperBlocksXssAndRendersLayout(): void
    {
        file_put_contents(
            $this->tmpViewsDir . '/layouts/simple.php',
            '<main data-title="<?= $e($title ?? "") ?>"><?= $content ?></main>'
        );
        file_put_contents(
            $this->tmpViewsDir . '/xss.php',
            '<p><?= $e($payload) ?></p><script>var data = <?= $js($payload) ?>;</script>'
        );

        $view = new View($this->tmpViewsDir);
        $xssPayload = '<script>alert("xss")</script>&\'<b>';

        $rendered = $view->render('xss', [
            'title' => '"><img src=x onerror=alert(1)>',
            'payload' => $xssPayload,
        ], 'layouts/simple');

        self::assertStringNotContainsString('<script>alert("xss")</script>', $rendered);
        self::assertStringNotContainsString('<img src=x onerror=alert(1)>', $rendered);
        self::assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;&amp;&#039;&lt;b&gt;', $rendered);
        self::assertStringContainsString('\u003Cscript\u003E', $rendered);

        $this->expectException(RuntimeException::class);
        $view->render('tidak_ada', [], null);
    }

    public function testViewPropagatesLayoutSlotVariablesDefinedInChildTemplate(): void
    {
        file_put_contents(
            $this->tmpViewsDir . '/layouts/shell.php',
            '<header><h1><?= $e($pageTitle ?? "") ?></h1><div class="actions"><?= $pageActions ?? "" ?></div></header>'
            . '<main><?= $content ?></main><?= $extraScripts ?? "" ?>'
        );
        file_put_contents(
            $this->tmpViewsDir . '/daftar_contoh.php',
            '<?php $pageTitle = "Daftar FKTP"; $pageActions = "<a href=\"/tambah\">Tambah FKTP</a>"; $extraScripts = "<script src=\"/app.js\"></script>"; ?>'
            . '<section>Isi tabel</section>'
        );

        $view = new View($this->tmpViewsDir);
        $rendered = $view->render('daftar_contoh', [], 'layouts/shell');

        self::assertStringContainsString('<h1>Daftar FKTP</h1>', $rendered);
        self::assertStringContainsString('<div class="actions"><a href="/tambah">Tambah FKTP</a></div>', $rendered);
        self::assertStringContainsString('<section>Isi tabel</section>', $rendered);
        self::assertStringContainsString('<script src="/app.js"></script>', $rendered);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}

final class DummyTraceMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly string $tag = '',
    ) {}

    public function handle(Request $request, callable $next): Response
    {
        $response = $next($request);
        $existing = $response->headers()['X-Trace'] ?? '';
        $nextVal = $existing === '' ? $this->tag : ($this->tag . ',' . $existing);
        return $response->withHeader('X-Trace', $nextVal);
    }
}
