<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\ExceptionHandler;
use App\Core\Request;
use App\Middleware\SecurityHeadersMiddleware;
use Database\AutoMigrator;

require dirname(__DIR__) . '/vendor/autoload.php';

$app = new Application(dirname(__DIR__));
$request = Request::capture();

try {
    AutoMigrator::boot($app->basePath());
    $response = $app->handle($request);
} catch (Throwable $e) {
    $response = (new SecurityHeadersMiddleware())->apply(ExceptionHandler::handle($e, $request));
}

$response->send();
