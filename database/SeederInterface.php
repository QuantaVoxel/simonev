<?php

declare(strict_types=1);

namespace Database;

use PDO;

interface SeederInterface
{
    public function run(PDO $pdo): void;
}
