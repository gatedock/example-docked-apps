<?php
declare(strict_types=1);

require __DIR__ . '/src/AssertionVerifier.php';
require __DIR__ . '/src/Controller.php';

$verifier = AssertionVerifier::fromEnv();
$controller = new Controller($verifier);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

match ($path) {
    '/healthz' => $controller->health(),
    '/.well-known/gatedock/metadata.json' => $controller->metadata(),
    '/', '' => $controller->home(),
    default => $controller->notFound(),
};
