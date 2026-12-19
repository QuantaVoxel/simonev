<?php

declare(strict_types=1);

namespace Database;

use App\Core\Config;
use PDO;

/**
 * Penggerak auto-migrasi ringan saat bootstrap HTTP (public/index.php).
 * Hanya aktif jika APP_ENV=local DAN AUTO_MIGRATE=true.
 * Memakai cache berkas (storage/framework/migrations.cache) agar request normal
 * tidak terbebani query DDL ataupun advisory lock.
 */
final class AutoMigrator
{
    /**
     * @return array{ran: bool, reason: string, executed_count: int}
     */
    public static function boot(
        string $basePath,
        ?PDO $pdo = null,
        ?string $environment = null,
        ?bool $autoMigrate = null,
    ): array {
        $env = strtolower($environment ?? (string) Config::get('app.env', 'production'));
        $enabled = $autoMigrate ?? (bool) Config::get('app.auto_migrate', false);

        if ($env !== 'local') {
            return [
                'ran' => false,
                'reason' => 'ignored_non_local_env',
                'executed_count' => 0,
            ];
        }

        if (!$enabled) {
            return [
                'ran' => false,
                'reason' => 'disabled',
                'executed_count' => 0,
            ];
        }

        $runner = new MigrationRunner(
            migrationsPath: rtrim($basePath, '/') . '/database/migrations',
            environment: $env,
            dbConfig: null,
            pdo: $pdo,
            cachePath: rtrim($basePath, '/') . '/storage/framework/migrations.cache',
            backupDir: rtrim($basePath, '/') . '/storage/backups',
        );

        if ($runner->isCacheCurrent()) {
            return [
                'ran' => false,
                'reason' => 'cache_hit',
                'executed_count' => 0,
            ];
        }

        $result = $runner->migrate();
        $executedCount = count($result['executed']);

        if ($executedCount > 0) {
            $seederRunner = SeederRunner::fromBasePath($basePath, $pdo);
            if ($seederRunner->hasSeeder('CoreSeeder')) {
                $seederRunner->run('CoreSeeder');
            }
        }

        return [
            'ran' => true,
            'reason' => 'migrated',
            'executed_count' => $executedCount,
        ];
    }
}
