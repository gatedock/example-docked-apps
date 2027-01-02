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
            'preferred_username' => self::stringClaim($claims, 'preferred_username'),
            'sub' => self::stringClaim($claims, 'sub'),
            'email' => self::stringClaim($claims, 'email'),
            'name' => self::stringClaim($claims, 'name'),
            'gd_caller_type' => self::stringClaim($claims, 'gd_caller_type'),
            'gd_principal_type' => self::stringClaim($claims, 'gd_principal_type'),
            'gd_authenticated' => isset($claims['gd_authenticated']) && is_bool($claims['gd_authenticated'])
                ? $claims['gd_authenticated']
                : null,
            'jti' => self::stringClaim($claims, 'jti'),
            'claims' => $claims,
        ]);
    }

    /**
     * @param array<string, mixed> $claims
     */
    private static function stringClaim(array $claims, string $name): ?string
    {
        $value = $claims[$name] ?? null;
        return is_string($value) && $value !== '' ? $value : null;
    }
}
