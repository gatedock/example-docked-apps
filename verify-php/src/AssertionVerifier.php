<?php
declare(strict_types=1);

/**
 * Verifies GateDock X-GateDock-Assertion JWTs (Ed25519 / EdDSA).
 */
final class AssertionVerifier
{
    /** @var list<string> */
    private array $issuers;
    private string $jwksUrl;
    private string $appId;
    /** @var list<string> */
    private array $audiences;
    private bool $skipAudience;
    /** @var array<string, array{raw:string, at:int, keys:array<string, string>}> */
    private array $jwksCache = [];

    public function __construct(
        array $issuers,
        string $jwksUrl,
        string $appId,
        array $audiences,
        bool $skipAudience
    ) {
        $this->issuers = $issuers;
        $this->jwksUrl = $jwksUrl;
        $this->appId = $appId;
        $this->audiences = $audiences;
        $this->skipAudience = $skipAudience;
    }

    public static function fromEnv(): self
    {
        $issuers = self::csv(getenv('GATEDOCK_ISSUERS') ?: '');
        $jwksUrl = trim((string)(getenv('GATEDOCK_JWKS_URL') ?: ''));
        $appId = trim((string)(getenv('GATEDOCK_APP_ID') ?: ''));
        $audiences = array_map([self::class, 'normalizeBaseURL'], self::csv(getenv('GATEDOCK_AUDIENCES') ?: ''));
        $skip = getenv('GATEDOCK_SKIP_AUDIENCE') === '1';
        if ($skip) {
            fwrite(STDERR, "WARNING: GATEDOCK_SKIP_AUDIENCE=1 disables audience checks. This is safe only on a private network reachable only by the Gateway.\n");
        }
        return new self($issuers, $jwksUrl, $appId, $audiences, $skip);
    }

    /**
     * @return array<string, mixed>
     */
    public function verify(string $token, bool $discovery): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('malformed assertion');
        }
        $header = $this->json(self::b64url($parts[0]));
        $payload = $this->json(self::b64url($parts[1]));
        $sig = self::b64url($parts[2]);

        if (($header['alg'] ?? '') !== 'EdDSA') {
            throw new RuntimeException('unexpected alg');
        }
        $iss = rtrim((string)($payload['iss'] ?? ''), '/');
        if ($iss === '' || !in_array($iss, $this->issuers, true)) {
            throw new RuntimeException('untrusted issuer');
        }
        $kid = (string)($header['kid'] ?? '');
        $pub = $this->publicKey($iss, $kid, false);
        $signed = $parts[0] . '.' . $parts[1];
        if ($pub === '' || !sodium_crypto_sign_verify_detached($sig, $signed, $pub)) {
            $pub = $this->publicKey($iss, $kid, true);
            if ($pub === '' || !sodium_crypto_sign_verify_detached($sig, $signed, $pub)) {
                throw new RuntimeException('bad signature');
            }
        }
        $now = time();
        $exp = (int)($payload['exp'] ?? 0);
        if ($exp <= $now) {
            throw new RuntimeException('expired');
        }
        if (!$this->skipAudience && !$this->audienceOK($payload['aud'] ?? null)) {
            throw new RuntimeException('audience');
        }
        if ($discovery && (($payload['caller_type'] ?? '') !== 'gateway')) {
            throw new RuntimeException('caller_type');
        }
        return $payload;
    }

    public static function normalizeBaseURL(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $u = parse_url($raw);
        if ($u === false || empty($u['scheme']) || empty($u['host'])) {
            return rtrim($raw, '/');
        }
        $scheme = strtolower($u['scheme']);
        $host = strtolower($u['host']);
        $port = isset($u['port']) ? (int)$u['port'] : 0;
        if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) {
            $port = 0;
        }
        $hostport = $host;
        if (str_contains($host, ':') && !str_starts_with($host, '[')) {
            $hostport = '[' . $host . ']';
        }
        if ($port > 0) {
            $hostport .= ':' . $port;
        }
        $path = isset($u['path']) ? rtrim($u['path'], '/') : '';
        return $scheme . '://' . $hostport . $path;
    }

    /** @return list<string> */
    private static function csv(string $raw): array
    {
        $out = [];
        foreach (explode(',', $raw) as $part) {
            $part = rtrim(trim($part), '/');
            if ($part !== '') {
                $out[] = $part;
            }
        }
        return $out;
    }

    private function audienceOK(mixed $aud): bool
    {
        $values = [];
        if (is_string($aud)) {
            $values[] = $aud;
        } elseif (is_array($aud)) {
            foreach ($aud as $v) {
                if (is_string($v)) {
                    $values[] = $v;
                }
            }
        }
        if ($this->appId !== '' && in_array($this->appId, $values, true)) {
            return true;
        }
        foreach ($this->audiences as $want) {
            if ($want !== '' && in_array($want, $values, true)) {
                return true;
            }
            foreach ($values as $got) {
                if (self::normalizeBaseURL($got) === $want) {
                    return true;
                }
            }
        }
        return false;
    }

    private function publicKey(string $iss, string $kid, bool $force): string
    {
        $keys = $this->jwksKeys($iss, $force);
        if ($kid !== '' && isset($keys[$kid])) {
            return $keys[$kid];
        }
        if ($kid === '' && count($keys) === 1) {
            return array_values($keys)[0];
        }
        return '';
    }

    /** @return array<string, string> kid => raw 32-byte key */
    private function jwksKeys(string $iss, bool $force): array
    {
        $cached = $this->jwksCache[$iss] ?? null;
        if (!$force && $cached !== null && (time() - $cached['at']) < 300) {
            return $cached['keys'];
        }
        $url = $this->jwksUrl !== '' ? $this->jwksUrl : ($iss . '/.well-known/jwks.json');
        $raw = $this->httpGet($url);
        $doc = $this->json($raw);
        $keys = [];
        foreach (($doc['keys'] ?? []) as $k) {
            if (!is_array($k) || ($k['kty'] ?? '') !== 'OKP' || ($k['crv'] ?? '') !== 'Ed25519') {
                continue;
            }
            $x = (string)($k['x'] ?? '');
            $id = (string)($k['kid'] ?? '');
            $bin = self::b64url($x);
            if ($id !== '' && strlen($bin) === 32) {
                $keys[$id] = $bin;
            }
        }
        $this->jwksCache[$iss] = ['raw' => $raw, 'at' => time(), 'keys' => $keys];
        return $keys;
    }

    private function httpGet(string $url): string
    {
        $ctx = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false || $raw === '') {
            throw new RuntimeException('jwks fetch failed');
        }
        return $raw;
    }

    /** @return array<string, mixed> */
    private function json(string $raw): array
    {
        $doc = json_decode($raw, true);
        if (!is_array($doc)) {
            throw new RuntimeException('invalid json');
        }
        return $doc;
    }

    private static function b64url(string $segment): string
    {
        $pad = strlen($segment) % 4;
        if ($pad > 0) {
            $segment .= str_repeat('=', 4 - $pad);
        }
        $out = base64_decode(strtr($segment, '-_', '+/'), true);
        if ($out === false) {
            throw new RuntimeException('invalid base64');
        }
        return $out;
    }
}
