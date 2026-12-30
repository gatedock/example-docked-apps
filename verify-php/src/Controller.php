<?php
declare(strict_types=1);

final class Controller
{
    public function __construct(private AssertionVerifier $verifier)
    {
    }

    public function health(): void
    {
        header('Content-Type: text/plain');
        echo 'ok';
    }

    public function metadata(): void
    {
        $this->requireAssertion(true);
        $this->json([
            'discoveryVersion' => '0.5',
            'name' => 'PHP Assertion Verifier',
            'version' => '0.1.0',
            'defaultUIMode' => 'server-rendered',
            'packages' => [
                ['name' => 'php', 'version' => PHP_VERSION],
            ],
            'navigation' => [[
                'category' => 'Examples',
                'label' => 'PHP Assertion Verifier',
                'path' => '/',
                'order' => 30,
                'icon' => 'shield',
            ]],
            'permissions' => [
                ['path' => '/Routes/{app-id}', 'label' => 'Verifier'],
            ],
            'health' => '/healthz',
        ]);
    }

    public function home(): void
    {
        $claims = $this->requireAssertion(false);
        $embedded = ($_SERVER['HTTP_X_GATEDOCK_EMBEDDED'] ?? '') === '1';
        $user = htmlspecialchars((string)($claims['username'] ?? ''), ENT_QUOTES);
        $aud = htmlspecialchars(json_encode($claims['aud'] ?? null, JSON_UNESCAPED_SLASHES), ENT_QUOTES);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"/><title>PHP Assertion Verifier</title>';
        echo '<style>body{font-family:ui-sans-serif,system-ui,sans-serif;margin:1.5rem;color:#0f172a} code{background:#f1f5f9;padding:.1rem .3rem}</style>';
        echo '</head><body>';
        if (!$embedded) {
            echo '<p><strong>PHP Assertion Verifier</strong></p>';
        }
        echo '<h1>Verified GateDock assertion</h1>';
        echo '<p>Signed in as <strong>' . ($user !== '' ? $user : '(none)') . '</strong></p>';
        echo '<p>Audience: <code>' . $aud . '</code></p>';
        echo '<p>This app checks EdDSA, issuer, audience, expiry, and <code>caller_type=gateway</code> on discovery.</p>';
        echo '</body></html>';
    }

    public function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/plain');
        echo 'not found';
    }

    /** @return array<string, mixed> */
    private function requireAssertion(bool $discovery): array
    {
        $token = $_SERVER['HTTP_X_GATEDOCK_ASSERTION'] ?? '';
        if ($token === '') {
            http_response_code(401);
            header('Content-Type: text/plain');
            echo 'missing assertion';
            exit;
        }
        try {
            return $this->verifier->verify($token, $discovery);
        } catch (Throwable $e) {
            http_response_code(403);
            header('Content-Type: text/plain');
            echo 'invalid assertion';
            exit;
        }
    }

    private function json(mixed $data): void
    {
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_SLASHES);
    }
}
