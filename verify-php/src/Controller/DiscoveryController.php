<?php
declare(strict_types=1);

namespace VerifyPhp\Controller;

use VerifyPhp\App;

final class DiscoveryController
{
    public function metadata(): void
    {
        App::json([
            'discoveryVersion' => '0.6',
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
                ['path' => '/Routes/{app-id}', 'label' => 'Verified Identity page'],
                ['path' => '/Routes/{app-id}/api/whoami', 'label' => 'API: whoami'],
            ],
            'roles' => [
                [
                    'slug' => 'user',
                    'name' => 'Verifier User',
                    'permissions' => [
                        '/Routes/{app-id}',
                        '/Routes/{app-id}/api/whoami',
                    ],
                ],
            ],
            'health' => '/healthz',
        ]);
    }
}
