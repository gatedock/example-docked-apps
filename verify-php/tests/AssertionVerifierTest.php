<?php
declare(strict_types=1);

namespace VerifyPhp\Tests;

use Firebase\JWT\JWT;
use GateDock\AssertionVerifier;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AssertionVerifierTest extends TestCase
{
    private string $kid = 'test-kid';
    private string $secretKey;
    private string $publicKey;
    /** @var array<string, mixed> */
    private array $jwks;
    private string $cacheFile;

    protected function setUp(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($pair);
        $this->publicKey = sodium_crypto_sign_publickey($pair);
        $this->jwks = $this->jwksFor($this->kid, $this->publicKey);
        $this->cacheFile = sys_get_temp_dir() . '/gatedock-verify-php-test-' . bin2hex(random_bytes(4)) . '.json';
    }

    protected function tearDown(): void
    {
        if (is_file($this->cacheFile)) {
            unlink($this->cacheFile);
        }
    }

    public function testValidUserAssertion(): void
    {
        $token = $this->sign($this->userClaims());
        $claims = $this->verifier()->verify($token, AssertionVerifier::MODE_USER);
        $this->assertSame('alice', $claims['username']);
        $this->assertSame('user', $claims['caller_type']);
    }

    public function testValidDiscoveryAssertion(): void
    {
        $token = $this->sign($this->discoveryClaims());
        $claims = $this->verifier()->verify($token, AssertionVerifier::MODE_DISCOVERY);
        $this->assertSame('gateway', $claims['caller_type']);
        $this->assertSame('discovery', $claims['purpose']);
    }

    public function testWrongIssuerRejected(): void
    {
        $claims = $this->userClaims();
        $claims['iss'] = 'https://evil.example';
        $this->expectException(RuntimeException::class);
        $this->verifier()->verify($this->sign($claims), AssertionVerifier::MODE_USER);
    }

    public function testWrongAudienceRejected(): void
    {
        $claims = $this->userClaims();
        $claims['aud'] = ['other-app', 'https://other.internal'];
        $this->expectException(RuntimeException::class);
        $this->verifier()->verify($this->sign($claims), AssertionVerifier::MODE_USER);
    }

    public function testAudienceMatchedByUrl(): void
    {
        $claims = $this->userClaims();
        $claims['aud'] = ['https://Verify.Example:443/app/'];
        $verifier = $this->verifier(appId: '', audiences: ['https://verify.example/app']);
        $got = $verifier->verify($this->sign($claims), AssertionVerifier::MODE_USER);
        $this->assertSame('alice', $got['username']);
    }

    public function testExpiredTokenRejected(): void
    {
        $claims = $this->userClaims();
        $claims['iat'] = time() - 120;
        $claims['exp'] = time() - 30;
        $this->expectException(RuntimeException::class);
        $this->verifier()->verify($this->sign($claims), AssertionVerifier::MODE_USER);
    }

    public function testAlgConfusionRejected(): void
    {
        $payload = $this->userClaims();
        $token = JWT::encode($payload, $this->publicKey, 'HS256', $this->kid);
        $this->expectException(RuntimeException::class);
        $this->verifier()->verify($token, AssertionVerifier::MODE_USER);
    }

    public function testUnknownKidRefetchesJwksOnce(): void
    {
        $fetches = 0;
        $first = $this->jwksFor('old-kid', $this->publicKey);
        $second = $this->jwks;
        $httpGet = function (string $url) use (&$fetches, $first, $second): string {
            $fetches++;
            $doc = $fetches === 1 ? $first : $second;
            return json_encode($doc, JSON_THROW_ON_ERROR);
        };
        $verifier = $this->verifier(httpGet: $httpGet);
        $token = $this->sign($this->userClaims());
        $claims = $verifier->verify($token, AssertionVerifier::MODE_USER);
        $this->assertSame('alice', $claims['username']);
        $this->assertSame(2, $fetches);
    }

    public function testSkipAudienceFlag(): void
    {
        $claims = $this->userClaims();
        $claims['aud'] = 'someone-else';
        $verifier = $this->verifier(skipAudience: true);
        $this->assertTrue($verifier->skipAudience());
        $got = $verifier->verify($this->sign($claims), AssertionVerifier::MODE_USER);
        $this->assertSame('alice', $got['username']);
    }

    public function testUserTokenRejectedOnDiscovery(): void
    {
        $this->expectException(RuntimeException::class);
        $this->verifier()->verify($this->sign($this->userClaims()), AssertionVerifier::MODE_DISCOVERY);
    }

    public function testDiscoveryTokenRejectedOnUserPage(): void
    {
        $this->expectException(RuntimeException::class);
        $this->verifier()->verify($this->sign($this->discoveryClaims()), AssertionVerifier::MODE_USER);
    }

    public function testMissingAssertionRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->verifier()->verify('', AssertionVerifier::MODE_USER);
    }

    /**
     * @param list<string> $audiences
     * @param callable(string): string|null $httpGet
     */
    private function verifier(
        string $appId = 'verify-php',
        array $audiences = ['http://verify-php:8094'],
        bool $skipAudience = false,
        ?callable $httpGet = null,
    ): AssertionVerifier {
        $jwks = $this->jwks;
        $httpGet ??= static fn(string $url): string => json_encode($jwks, JSON_THROW_ON_ERROR);
        return new AssertionVerifier(
            ['https://gatedock.example'],
            $appId,
            $audiences,
            $skipAudience,
            'https://gatedock.example/.well-known/jwks.json',
            null,
            $this->cacheFile,
            300,
            $httpGet,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function userClaims(): array
    {
        $now = time();
        return [
            'iss' => 'https://gatedock.example',
            'aud' => ['verify-php', 'http://verify-php:8094'],
            'iat' => $now,
            'exp' => $now + 60,
            'jti' => 'req-1',
            'uid' => 'u1',
            'username' => 'alice',
            'email' => 'alice@example.com',
            'name' => 'Alice',
            'caller_type' => 'user',
            'authenticated' => true,
            'request_id' => 'req-1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function discoveryClaims(): array
    {
        $now = time();
        return [
            'iss' => 'https://gatedock.example',
            'aud' => ['verify-php', 'http://verify-php:8094'],
            'iat' => $now,
            'exp' => $now + 60,
            'jti' => 'disc-1',
            'caller_type' => 'gateway',
            'purpose' => 'discovery',
        ];
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function sign(array $claims, ?string $kid = null, ?string $secret = null): string
    {
        return JWT::encode($claims, base64_encode($secret ?? $this->secretKey), 'EdDSA', $kid ?? $this->kid);
    }

    /**
     * @return array<string, mixed>
     */
    private function jwksFor(string $kid, string $publicKey): array
    {
        return [
            'keys' => [[
                'kty' => 'OKP',
                'crv' => 'Ed25519',
                'x' => rtrim(strtr(base64_encode($publicKey), '+/', '-_'), '='),
                'kid' => $kid,
                'alg' => 'EdDSA',
                'use' => 'sig',
            ]],
        ];
    }
}
