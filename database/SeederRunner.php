<?php

declare(strict_types=1);

namespace Database;

use App\Core\Config;
use App\Core\Database;
use PDO;
use RuntimeException;

/**
 * Eksekutor seeder terpisah untuk CoreSeeder (aman untuk semua lingkungan)
 * dan DemoSeeder (diblokir di APP_ENV=production kecuali dengan --force).
 */
final class SeederRunner
{
    private const DEMO_SEEDERS = [
        'DemoSeeder',
        'Database\\Seeders\\DemoSeeder',
    ];

    public function __construct(
        private readonly string $seedersPath,
        private readonly string $environment = 'production',
        private readonly ?PDO $pdo = null,
    ) {
    }

    public static function fromBasePath(string $basePath, ?PDO $pdo = null): self
    {
        return new self(
            seedersPath: rtrim($basePath, '/') . '/database/seeders',
            environment: (string) Config::get('app.env', 'production'),
            pdo: $pdo,
        );
    }

    /**
     * @param array<string, mixed> $options
     * @return array{class: string, short_name: string, execution_ms: int}
     */
    public function run(string $seederClass = 'CoreSeeder', bool $force = false, array $options = []): array
    {
        $fqcn = $this->resolveClassName($seederClass);
        $shortName = $this->extractShortName($fqcn);

        if ($this->isDemoSeeder($fqcn, $shortName) && $this->isProduction() && !$force) {
            throw new RuntimeException(
                'DemoSeeder DIBLOKIR pada lingkungan produksi (APP_ENV=production) agar data operasional tidak tercampur data dummy. '
                . 'Tambahkan --force hanya jika Anda benar-benar yakin.'
            );
        }

        if (!class_exists($fqcn)) {
            $expectedFile = rtrim($this->seedersPath, '/') . '/' . $shortName . '.php';
            if (is_file($expectedFile)) {
                require_once $expectedFile;
            }
        }

        if (!class_exists($fqcn)) {
            throw new RuntimeException(sprintf(
                'Kelas seeder "%s" tidak ditemukan (diperiksa di %s/%s.php).',
                $fqcn,
                $this->seedersPath,
                $shortName
            ));
        }

        if (!is_subclass_of($fqcn, SeederInterface::class)) {
            throw new RuntimeException(sprintf(
                'Kelas seeder "%s" wajib mengimplementasikan Database\\SeederInterface.',
                $fqcn
            ));
        }

        /** @var SeederInterface $seeder */
        $seeder = new $fqcn();
        if (method_exists($seeder, 'setOptions')) {
            $seeder->setOptions($options);
        }

        $pdo = $this->pdo ?? Database::connection();

        $startNs = hrtime(true);
        $seeder->run($pdo);
        $executionMs = max(0, (int) round((hrtime(true) - $startNs) / 1_000_000));

        return [
            'class' => $fqcn,
            'short_name' => $shortName,
            'execution_ms' => $executionMs,
        ];
    }

    public function hasSeeder(string $seederClass = 'CoreSeeder'): bool
    {
        $fqcn = $this->resolveClassName($seederClass);
        $shortName = $this->extractShortName($fqcn);

        return is_file(rtrim($this->seedersPath, '/') . '/' . $shortName . '.php');
    }

    public function isProduction(): bool
    {
        return strtolower($this->environment) === 'production';
    }

    private function resolveClassName(string $seederClass): string
    {
        $trimmed = trim($seederClass, "\\ \t\n\r\0\x0B");
        if ($trimmed === '') {
            $trimmed = 'CoreSeeder';
        }

        if (str_contains($trimmed, '\\')) {
            return $trimmed;
        }

        return 'Database\\Seeders\\' . $trimmed;
    }

    private function extractShortName(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');
        return $pos === false ? $fqcn : substr($fqcn, $pos + 1);
    }

    private function isDemoSeeder(string $fqcn, string $shortName): bool
    {
        return in_array($fqcn, self::DEMO_SEEDERS, true)
            || in_array($shortName, self::DEMO_SEEDERS, true)
            || str_contains(strtolower($shortName), 'demo');
    }
}
