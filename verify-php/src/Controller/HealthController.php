<?php
declare(strict_types=1);

namespace VerifyPhp\Controller;

final class HealthController
{
    public function handle(): void
    {
        header('Content-Type: text/plain');
        echo 'ok';
    }
}
