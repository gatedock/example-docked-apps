<?php
declare(strict_types=1);

namespace VerifyPhp\Controller;

use VerifyPhp\App;

final class ApiController
{
    /**
     * @param array<string, mixed> $claims
     */
    public function whoami(array $claims): void
    {
        App::json([
            'username' => $claims['username'] ?? null,
            'uid' => $claims['uid'] ?? null,
            'email' => $claims['email'] ?? null,
            'name' => $claims['name'] ?? null,
            'caller_type' => $claims['caller_type'] ?? null,
            'claims' => $claims,
        ]);
    }
}
