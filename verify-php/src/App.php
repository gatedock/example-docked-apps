<?php
declare(strict_types=1);

namespace VerifyPhp;

use GateDock\AssertionVerifier;
use RuntimeException;
use VerifyPhp\Controller\ApiController;
use VerifyPhp\Controller\DiscoveryController;
use VerifyPhp\Controller\HealthController;
use VerifyPhp\Controller\HomeController;

/**
 * Front controller: every request, including discovery documents, enters here.
 */
final class App
{
    private AssertionVerifier $verifier;

    public function __construct(?AssertionVerifier $verifier = null)
    {
        $this->verifier = $verifier ?? AssertionVerifier::fromEnv();
    }

    public function run(?string $method = null, ?string $path = null): void
    {
        $method ??= $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path ??= parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = '/' . ltrim($path, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/') ?: '/';
        }

        if ($path === '/healthz') {
            (new HealthController())->handle();
            return;
        }

        $discovery = new DiscoveryController();
        if ($path === '/.well-known/gatedock/metadata.json') {
            $this->requireAssertion(AssertionVerifier::MODE_DISCOVERY);
            $discovery->metadata();
            return;
        }
        if ($path === '/.well-known/gatedock/permissions.json') {
            $this->requireAssertion(AssertionVerifier::MODE_DISCOVERY);
            $discovery->permissions();
            return;
        }

        $claims = $this->requireAssertion(AssertionVerifier::MODE_USER);
        if ($path === '/' && ($method === 'GET' || $method === 'HEAD')) {
            (new HomeController())->handle($claims);
            return;
        }
        if ($path === '/api/whoami' && ($method === 'GET' || $method === 'HEAD')) {
            (new ApiController())->whoami($claims);
            return;
        }

        self::json(['error' => 'not found'], 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function requireAssertion(string $mode): array
    {
        try {
            return $this->verifier->verify(AssertionVerifier::tokenFromServer(), $mode);
        } catch (RuntimeException) {
            self::json(['error' => 'unauthorized'], 401);
            exit;
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    public static function json(array $body, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($body, JSON_UNESCAPED_SLASHES);
    }
}
