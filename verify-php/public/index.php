<?php
declare(strict_types=1);

/**
 * Single entry script for every request, including
 * /.well-known/gatedock/metadata.json.
 *
 * Built-in server:
 *   php -S 127.0.0.1:8094 -t public public/index.php
 *
 * nginx / Apache: point the document root at public/ and rewrite every
 * request that is not a real file to index.php. See README.md.
 */

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'server misconfigured']);
    exit;
}
require $autoload;

$app = new VerifyPhp\App();
$app->run();
