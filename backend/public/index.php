<?php

declare(strict_types=1);

use EduSmart\helpers\EnvLoader;
use EduSmart\helpers\Request;
use EduSmart\helpers\Response;
use EduSmart\services\Kernel;

require_once dirname(__DIR__) . '/vendor/autoload.php';

EnvLoader::load(dirname(__DIR__) . '/.env');

$appConfig = require dirname(__DIR__) . '/config/app.php';
$dbConfig = require dirname(__DIR__) . '/config/database.php';

date_default_timezone_set((string) $appConfig['timezone']);

try {
    $kernel = new Kernel($appConfig, $dbConfig);
    $response = $kernel->handle(Request::fromGlobals());
    $response->send();
} catch (Throwable) {
    Response::makeError('Layanan sementara tidak tersedia.', [], 503)
        ->withHeader('X-Content-Type-Options', 'nosniff')
        ->withHeader('X-Frame-Options', 'DENY')
        ->send();
}
