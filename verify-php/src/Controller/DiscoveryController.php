<?php
declare(strict_types=1);

namespace VerifyPhp\Controller;

use VerifyPhp\App;

final class DiscoveryController
{
    public function metadata(): void
    {
        App::json([
            'name' => 'PHP Assertion Verifier',
            'version' => '0.1.0',
            'defaultUIMode' => 'server-rendered',
            'packages' => [
                ['name' => 'php', 'version' => PHP_VERSION],
                ['name' => 'firebase/php-jwt', 'version' => '7'],
            ],
            'navigation' => [
                [
                    'category' => 'Identity',
                    'label' => 'Verified Identity',
                    'path' => '/',
                    'order' => 10,
                    'icon' => 'shield-check',
                ],
            ],
            'permissions' => [
                '/Routes/{app-id}',
                '/Routes/{app-id}/api/whoami',
            ],
            'roles' => [
                [
                    'roleId' => 'user',
                    'name' => 'Verifier User',
                    'permissions' => [
                        '/Routes/{app-id}',
                        '/Routes/{app-id}/api/whoami',
                    ],
                ],
            ],
        ]);
    }

    /**
     * GateDock treats the metadata fetch as the health check. Return a reason
     * string to answer 503. Discovery still requires a Gateway assertion first.
     */
    public function ready(): ?string
    {
        if (!extension_loaded('sodium')) {
            return 'sodium extension is required to verify assertions';
        }
        return null;
    }
}
