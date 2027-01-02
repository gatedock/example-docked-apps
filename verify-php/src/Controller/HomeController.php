<?php
declare(strict_types=1);

namespace VerifyPhp\Controller;

final class HomeController
{
    /**
     * @param array<string, mixed> $claims
     */
    public function handle(array $claims): void
    {
        $embedded = ($_SERVER['HTTP_X_GATEDOCK_EMBEDDED'] ?? '') === '1';
        $username = is_string($claims['preferred_username'] ?? null) ? $claims['preferred_username'] : '';
        $pretty = json_encode($claims, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        header('Content-Type: text/html; charset=utf-8');
        $userHtml = htmlspecialchars($username !== '' ? $username : '(none)', ENT_QUOTES);
        $claimsHtml = htmlspecialchars(is_string($pretty) ? $pretty : '{}', ENT_QUOTES);
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8"/>
  <title>Verified Identity</title>
  <style>
    :root { --ink:#0f172a; --muted:#64748b; --line:#e2e8f0; --sky:#0284c7; --bg:#f8fafc; }
    body { margin:0; font-family:ui-sans-serif,system-ui,sans-serif; color:var(--ink); background:var(--bg); }
    .chrome { background:var(--ink); color:#fff; padding:.75rem 1.25rem; display:flex; justify-content:space-between; }
    .wrap { max-width:42rem; margin:1.5rem auto; padding:1.25rem 1.5rem; background:#fff; border:1px solid var(--line); border-radius:12px; }
    h1 { margin:0 0 .35rem; font-size:1.35rem; }
    .lede { color:var(--muted); margin:0 0 1.15rem; }
    pre { background:#0f172a; color:#e2e8f0; padding:1rem; border-radius:8px; overflow:auto; font-size:.85rem; }
    a { color:var(--sky); }
  </style>
</head>
<body>
<?php if (!$embedded): ?>
  <div class="chrome"><strong>PHP Assertion Verifier</strong><span><?= $userHtml ?></span></div>
<?php endif; ?>
  <div class="wrap">
    <h1>Verified identity</h1>
    <p class="lede">This page required a valid <code>X-GateDock-Assertion</code>. Claims below were checked against the Gateway JWKS.</p>
    <p>Signed in as <strong><?= $userHtml ?></strong>. JSON: <a href="api/whoami">/api/whoami</a></p>
    <pre><?= $claimsHtml ?></pre>
  </div>
</body>
</html>
        <?php
    }
}
