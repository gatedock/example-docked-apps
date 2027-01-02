<?php
declare(strict_types=1);

namespace GateDock;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Verifies GateDock `X-GateDock-Assertion` JWTs (Ed25519 / EdDSA).
 *
 * Copy this file into a legacy PHP app, `composer require firebase/php-jwt`,
 * and call `AssertionVerifier::fromEnv()`. The class has no other app
 * dependencies.
 *
 * Environment:
 *   GATEDOCK_ISSUERS          comma-separated trusted Gateway issuer URLs (required)
 *   GATEDOCK_JWKS_URL         Gateway JWKS URL, typically {issuer}/.well-known/jwks.json
 *   GATEDOCK_PUBLIC_KEY       optional pinned key: JWKS JSON, a JWK JSON object,
 *                             base64/base64url 32-byte Ed25519 public key, or PEM
 *   GATEDOCK_APP_ID           this app's GateDock instance id
 *   GATEDOCK_AUDIENCES        comma-separated base URLs this app is registered as
 *   GATEDOCK_SKIP_AUDIENCE    set to 1 to skip the aud check (logs a loud warning)
 *   GATEDOCK_JWKS_CACHE       optional cache file path (default: sys temp dir)
 *   GATEDOCK_JWKS_CACHE_TTL   cache lifetime in seconds (default 300)
 *
 * At least one of GATEDOCK_JWKS_URL or GATEDOCK_PUBLIC_KEY is required.
 * Audience is required unless GATEDOCK_SKIP_AUDIENCE=1: set GATEDOCK_APP_ID
 * and/or GATEDOCK_AUDIENCES. Skipping aud is safe only on a private network
 * reachable solely by the Gateway; otherwise a compromised sibling app can
 * replay a user's assertion here within its TTL.
 *
 * Verification steps:
 *   1. Pin alg to EdDSA (reject HS256 / none / anything else).
 *   2. Resolve the signing key from the pinned key or cached JWKS; on an
 *      unknown `kid`, refetch JWKS once.
 *   3. Verify the signature with libsodium.
 *   4. Check `iss` is in the trusted issuer list.
 *   5. Check `aud` (string or array) contains the app id or a configured URL.
 *   6. Check `exp` (firebase/php-jwt) with a small leeway.
 *   7. Discovery: require `gd_caller_type == gateway` and
 *      `gd_purpose == discovery`. User pages: require a non-gateway
 *      `gd_caller_type`. `sub` is omitted for anonymous callers and
 *      discovery; `email` is omitted when empty.
 *
 * Failures throw RuntimeException. Callers should map every failure to HTTP
 * 401 with a short JSON body and must not echo the exception message.
 */
final class AssertionVerifier
{
    public const MODE_USER = 'user';
    public const MODE_DISCOVERY = 'discovery';

    private const LEEWAY_SECONDS = 5;
    private const DEFAULT_CACHE_TTL = 300;

    /** @var list<string> */
    private array $issuers;
    private string $appId;
    /** @var list<string> */
    private array $audiences;
    private bool $skipAudience;
    private ?string $jwksUrl;
    private ?string $pinnedPublicKey;
    private string $cacheFile;
    private int $cacheTtl;
    /** @var callable(string): string */
    private $httpGet;

    /** In-process JWKS document, refreshed on unknown kid. */
    private ?array $jwks = null;
    private bool $jwksRefetched = false;

    /**
     * @param list<string> $issuers
     * @param list<string> $audiences
     * @param callable(string): string|null $httpGet
     */
    public function __construct(
        array $issuers,
        string $appId = '',
        array $audiences = [],
        bool $skipAudience = false,
        ?string $jwksUrl = null,
        ?string $pinnedPublicKey = null,
        ?string $cacheFile = null,
        int $cacheTtl = self::DEFAULT_CACHE_TTL,
        ?callable $httpGet = null,
    ) {
        $this->issuers = array_values(array_filter(array_map('trim', $issuers), static fn(string $v): bool => $v !== ''));
        if ($this->issuers === []) {
            throw new RuntimeException('GATEDOCK_ISSUERS is required');
        }
        $this->appId = trim($appId);
        $this->audiences = array_values(array_filter(array_map('trim', $audiences), static fn(string $v): bool => $v !== ''));
        $this->skipAudience = $skipAudience;
        $this->jwksUrl = $jwksUrl !== null && trim($jwksUrl) !== '' ? trim($jwksUrl) : null;
        $this->pinnedPublicKey = $pinnedPublicKey !== null && trim($pinnedPublicKey) !== '' ? trim($pinnedPublicKey) : null;
        if ($this->jwksUrl === null && $this->pinnedPublicKey === null) {
            throw new RuntimeException('GATEDOCK_JWKS_URL or GATEDOCK_PUBLIC_KEY is required');
        }
        if (!$this->skipAudience && $this->appId === '' && $this->audiences === []) {
            throw new RuntimeException('GATEDOCK_APP_ID or GATEDOCK_AUDIENCES is required unless GATEDOCK_SKIP_AUDIENCE=1');
        }
        $this->cacheFile = $cacheFile ?: (sys_get_temp_dir() . '/gatedock-jwks-' . sha1((string) $this->jwksUrl) . '.json');
        $this->cacheTtl = $cacheTtl > 0 ? $cacheTtl : self::DEFAULT_CACHE_TTL;
        $this->httpGet = $httpGet ?? self::defaultHttpGet(...);

        JWT::$leeway = self::LEEWAY_SECONDS;

        if ($this->skipAudience) {
            $this->warnSkipAudience();
        }
    }

    public static function fromEnv(): self
    {
        $issuers = self::splitCsv(self::env('GATEDOCK_ISSUERS'));
        $audiences = self::splitCsv(self::env('GATEDOCK_AUDIENCES'));
        $skip = self::env('GATEDOCK_SKIP_AUDIENCE') === '1';
        $ttl = (int) (self::env('GATEDOCK_JWKS_CACHE_TTL') ?: (string) self::DEFAULT_CACHE_TTL);
        $cache = self::env('GATEDOCK_JWKS_CACHE') ?: null;

        return new self(
            $issuers,
            self::env('GATEDOCK_APP_ID'),
            $audiences,
            $skip,
            self::env('GATEDOCK_JWKS_URL') ?: null,
            self::env('GATEDOCK_PUBLIC_KEY') ?: null,
            $cache,
            $ttl,
        );
    }

    public function skipAudience(): bool
    {
        return $this->skipAudience;
    }

    /**
     * Verify a compact JWT and return its claims as an associative array.
     *
     * @return array<string, mixed>
     */
    public function verify(?string $token, string $mode = self::MODE_USER): array
    {
        $token = is_string($token) ? trim($token) : '';
        if ($token === '') {
            throw new RuntimeException('missing assertion');
        }

        $header = $this->peekHeader($token);
        $alg = isset($header['alg']) && is_string($header['alg']) ? $header['alg'] : '';
        if ($alg !== 'EdDSA') {
            throw new RuntimeException('unexpected alg');
        }
        $kid = isset($header['kid']) && is_string($header['kid']) ? $header['kid'] : '';

        $keys = $this->resolveKeys($kid, false);
        try {
            $decoded = JWT::decode($token, $keys);
        } catch (UnexpectedValueException $e) {
            if ($this->pinnedPublicKey === null && $this->isUnknownKid($e, $kid)) {
                $keys = $this->resolveKeys($kid, true);
                $decoded = JWT::decode($token, $keys);
            } else {
                throw new RuntimeException('invalid assertion', 0, $e);
            }
        } catch (Throwable $e) {
            throw new RuntimeException('invalid assertion', 0, $e);
        }

        $claims = json_decode(json_encode($decoded, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($claims)) {
            throw new RuntimeException('invalid assertion');
        }

        $iss = isset($claims['iss']) && is_string($claims['iss']) ? $claims['iss'] : '';
        if ($iss === '' || !in_array($iss, $this->issuers, true)) {
            throw new RuntimeException('untrusted issuer');
        }

        if (!$this->skipAudience && !$this->audienceMatches($claims['aud'] ?? null)) {
            throw new RuntimeException('audience mismatch');
        }

        $caller = isset($claims['gd_caller_type']) && is_string($claims['gd_caller_type']) ? $claims['gd_caller_type'] : '';
        $purpose = isset($claims['gd_purpose']) && is_string($claims['gd_purpose']) ? $claims['gd_purpose'] : '';
        if ($mode === self::MODE_DISCOVERY) {
            if ($caller !== 'gateway' || $purpose !== 'discovery') {
                throw new RuntimeException('discovery requires gateway assertion');
            }
        } else {
            if ($caller === '' || $caller === 'gateway') {
                throw new RuntimeException('user assertion required');
            }
        }

        return $claims;
    }

    /**
     * Read X-GateDock-Assertion from the current request ($_SERVER).
     */
    public static function tokenFromServer(?array $server = null): string
    {
        $server ??= $_SERVER;
        $token = $server['HTTP_X_GATEDOCK_ASSERTION'] ?? '';
        return is_string($token) ? $token : '';
    }

    private function warnSkipAudience(): void
    {
        $msg = 'WARNING: GATEDOCK_SKIP_AUDIENCE=1; assertion aud is not checked. '
            . 'This is safe only when the app is reachable solely by the Gateway.';
        error_log($msg);
        if (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server') {
            fwrite(STDERR, $msg . PHP_EOL);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function peekHeader(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('malformed assertion');
        }
        $json = JWT::urlsafeB64Decode($parts[0]);
        $header = json_decode($json, true);
        if (!is_array($header)) {
            throw new RuntimeException('malformed assertion');
        }
        return $header;
    }

    /**
     * @return array<string, Key>|Key
     */
    private function resolveKeys(string $kid, bool $forceRefresh): array|Key
    {
        if ($this->pinnedPublicKey !== null) {
            return $this->keyFromPinned($this->pinnedPublicKey);
        }

        $jwks = $this->loadJwks($forceRefresh);
        $parsed = $this->parseJwks($jwks);
        if ($kid !== '' && !isset($parsed[$kid]) && !$forceRefresh && !$this->jwksRefetched) {
            $this->jwksRefetched = true;
            $jwks = $this->loadJwks(true);
            $parsed = $this->parseJwks($jwks);
        }
        if ($parsed === []) {
            throw new RuntimeException('empty jwks');
        }
        return $parsed;
    }

    private function isUnknownKid(UnexpectedValueException $e, string $kid): bool
    {
        if ($this->jwksRefetched) {
            return false;
        }
        $msg = strtolower($e->getMessage());
        return $kid !== '' && (str_contains($msg, 'kid') || str_contains($msg, 'key id'));
    }

    /**
     * @return array<string, mixed>
     */
    private function loadJwks(bool $forceRefresh): array
    {
        if (!$forceRefresh && $this->jwks !== null) {
            return $this->jwks;
        }
        if (!$forceRefresh) {
            $cached = $this->readCache();
            if ($cached !== null) {
                $this->jwks = $cached;
                return $cached;
            }
        }
        if ($this->jwksUrl === null) {
            throw new RuntimeException('jwks url missing');
        }
        $raw = ($this->httpGet)($this->jwksUrl);
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['keys']) || !is_array($decoded['keys'])) {
            throw new RuntimeException('invalid jwks');
        }
        $this->jwks = $decoded;
        $this->writeCache($decoded);
        return $decoded;
    }

    /**
     * @param array<string, mixed> $jwks
     * @return array<string, Key>
     */
    private function parseJwks(array $jwks): array
    {
        $filtered = ['keys' => []];
        foreach ($jwks['keys'] as $jwk) {
            if (!is_array($jwk)) {
                continue;
            }
            $alg = isset($jwk['alg']) && is_string($jwk['alg']) ? $jwk['alg'] : '';
            $kty = isset($jwk['kty']) && is_string($jwk['kty']) ? $jwk['kty'] : '';
            $crv = isset($jwk['crv']) && is_string($jwk['crv']) ? $jwk['crv'] : '';
            if ($alg !== '' && $alg !== 'EdDSA') {
                continue;
            }
            if ($kty !== '' && $kty !== 'OKP') {
                continue;
            }
            if ($crv !== '' && $crv !== 'Ed25519') {
                continue;
            }
            if ($alg === '') {
                $jwk['alg'] = 'EdDSA';
            }
            $filtered['keys'][] = $jwk;
        }
        try {
            $parsed = JWK::parseKeySet($filtered, 'EdDSA');
        } catch (Throwable $e) {
            throw new RuntimeException('invalid jwks', 0, $e);
        }
        foreach ($parsed as $kid => $key) {
            if ($key instanceof Key && $key->getAlgorithm() === 'EdDSA') {
                $keys[(string) $kid] = $key;
            }
        }
        return $keys;
    }

    private function keyFromPinned(string $material): Key
    {
        $material = trim($material);
        if ($material !== '' && ($material[0] === '{' || $material[0] === '[')) {
            $json = json_decode($material, true);
            if (!is_array($json)) {
                throw new RuntimeException('invalid pinned key');
            }
            if (isset($json['keys'])) {
                $parsed = $this->parseJwks($json);
                $first = reset($parsed);
                if (!$first instanceof Key) {
                    throw new RuntimeException('invalid pinned key');
                }
                return $first;
            }
            if (!isset($json['alg'])) {
                $json['alg'] = 'EdDSA';
            }
            $parsed = JWK::parseKey($json, 'EdDSA');
            if ($parsed->getAlgorithm() !== 'EdDSA') {
                throw new RuntimeException('pinned key is not EdDSA');
            }
            return $parsed;
        }
        if (str_contains($material, 'BEGIN')) {
            return new Key($material, 'EdDSA');
        }
        $raw = $this->decodeKeyBytes($material);
        if (strlen($raw) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new RuntimeException('invalid pinned key length');
        }
        return new Key(base64_encode($raw), 'EdDSA');
    }

    private function decodeKeyBytes(string $material): string
    {
        $b64 = strtr($material, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $raw = base64_decode($b64, true);
        if ($raw === false) {
            throw new RuntimeException('invalid pinned key encoding');
        }
        return $raw;
    }

    private function audienceMatches(mixed $aud): bool
    {
        $values = [];
        if (is_string($aud) && $aud !== '') {
            $values[] = $aud;
        } elseif (is_array($aud)) {
            foreach ($aud as $item) {
                if (is_string($item) && $item !== '') {
                    $values[] = $item;
                }
            }
        }
        if ($values === []) {
            return false;
        }
        foreach ($values as $value) {
            if ($this->appId !== '' && hash_equals($this->appId, $value)) {
                return true;
            }
            $normalizedValue = $this->normalizeAudience($value);
            foreach ($this->audiences as $configured) {
                if (hash_equals($configured, $value) || hash_equals($this->normalizeAudience($configured), $normalizedValue)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Keep the path, lowercase scheme and host, drop the default port and a trailing slash.
     */
    public function normalizeAudience(string $value): string
    {
        $value = trim($value);
        $parts = parse_url($value);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return $value;
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? null;
        $default = ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80);
        $authority = $host;
        if ($port !== null && !$default) {
            $authority .= ':' . $port;
        }
        $path = $parts['path'] ?? '';
        if ($path === '/') {
            $path = '';
        } elseif (str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }
        return $scheme . '://' . $authority . $path;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readCache(): ?array
    {
        if (function_exists('apcu_fetch')) {
            $ok = false;
            $hit = apcu_fetch($this->apcuKey(), $ok);
            if ($ok && is_array($hit) && isset($hit['jwks'], $hit['fetched_at']) && (time() - (int) $hit['fetched_at']) < $this->cacheTtl) {
                return $hit['jwks'];
            }
        }
        if (!is_file($this->cacheFile)) {
            return null;
        }
        $raw = @file_get_contents($this->cacheFile);
        if ($raw === false) {
            return null;
        }
        $hit = json_decode($raw, true);
        if (!is_array($hit) || !isset($hit['jwks'], $hit['fetched_at'])) {
            return null;
        }
        if ((time() - (int) $hit['fetched_at']) >= $this->cacheTtl) {
            return null;
        }
        return is_array($hit['jwks']) ? $hit['jwks'] : null;
    }

    /**
     * @param array<string, mixed> $jwks
     */
    private function writeCache(array $jwks): void
    {
        $payload = ['fetched_at' => time(), 'jwks' => $jwks];
        if (function_exists('apcu_store')) {
            apcu_store($this->apcuKey(), $payload, $this->cacheTtl);
        }
        $dir = dirname($this->cacheFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        @file_put_contents($this->cacheFile, json_encode($payload), LOCK_EX);
    }

    private function apcuKey(): string
    {
        return 'gatedock-jwks-' . sha1((string) $this->jwksUrl);
    }

    private static function defaultHttpGet(string $url): string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new RuntimeException('jwks fetch failed');
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (!is_string($body) || $code !== 200) {
                throw new RuntimeException('jwks fetch failed');
            }
            return $body;
        }
        $ctx = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
        $body = @file_get_contents($url, false, $ctx);
        if (!is_string($body) || $body === '') {
            throw new RuntimeException('jwks fetch failed');
        }
        return $body;
    }

    /**
     * @return list<string>
     */
    private static function splitCsv(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $value)), static fn(string $v): bool => $v !== ''));
    }

    private static function env(string $name): string
    {
        $v = getenv($name);
        return is_string($v) ? $v : '';
    }
}
