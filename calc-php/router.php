<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

function send_json(mixed $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function gatedock_ready(): ?string
{
    // GateDock treats the metadata fetch as the health check. Run lightweight
    // dependency checks here and return a message to answer 503. This demo has
    // no database or upstreams, so there is nothing to probe.
    return null;
}

function gatedock_metadata(): array
{
    return [
        'discoveryVersion' => '0.6',
        'name' => 'PHP Calculator',
        'version' => '0.1.0',
        'defaultUIMode' => 'server-rendered',
        'packages' => [
            ['name' => 'php', 'version' => PHP_VERSION],
        ],
        'navigation' => [[
            'category' => 'Calculators',
            'label' => 'PHP Calculator',
            'path' => '/',
            'requiredPermission' => '/Routes/{app-id}',
            'order' => 20,
            'icon' => 'calculator',
        ]],
        'permissions' => [
            ['path' => '/Routes/{app-id}', 'label' => 'Calculator'],
        ],
        'roles' => [[
            'slug' => 'user',
            'name' => 'Calculator User',
            'permissions' => ['/Routes/{app-id}'],
        ]],
    ];
}

// Custom Metadata URL demo: GateDock fetches this PHP script when the admin
// sets Metadata URL to <base URL>/gatedock-metadata.php. The default
// /.well-known/gatedock/metadata.json path is intentionally not served.
// A 2xx or 304 on this URL is healthy; 503 means the app is down.
if ($path === '/gatedock-metadata.php') {
    if ($reason = gatedock_ready()) {
        send_json(['error' => $reason], 503);
    }
    send_json(gatedock_metadata());
}

if ($path !== '/' && $path !== '') {
    http_response_code(404);
    echo 'not found';
    exit;
}

$embedded = ($_SERVER['HTTP_X_GATEDOCK_EMBEDDED'] ?? '') === '1';
$user = $_SERVER['HTTP_X_GATEDOCK_USER'] ?? '';
$roles = $_SERVER['HTTP_X_GATEDOCK_ROLES'] ?? '';
$groups = $_SERVER['HTTP_X_GATEDOCK_GROUPS'] ?? '';

$sum = null;
$a = null;
$b = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawA = $_POST['a'] ?? '';
    $rawB = $_POST['b'] ?? '';
    if ($rawA === '' || $rawB === '' || !is_numeric($rawA) || !is_numeric($rawB)) {
        $error = 'Enter two valid numbers.';
    } else {
        $a = 0 + $rawA;
        $b = 0 + $rawB;
        $sum = $a + $b;
        header(sprintf('X-GateDock-Audit-Note: added %s + %s = %s', $a, $b, $sum));
    }
} elseif (isset($_GET['a'], $_GET['b']) && $_GET['a'] !== '' && $_GET['b'] !== '') {
    if (!is_numeric($_GET['a']) || !is_numeric($_GET['b'])) {
        $error = 'Enter two valid numbers.';
    } else {
        $a = 0 + $_GET['a'];
        $b = 0 + $_GET['b'];
        $sum = $a + $b;
        header(sprintf('X-GateDock-Audit-Note: added %s + %s = %s', $a, $b, $sum));
    }
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8"/>
  <title>PHP Calculator</title>
  <style>
    :root { --ink:#0f172a; --muted:#64748b; --line:#e2e8f0; --sky:#0284c7; --bg:#f8fafc; }
    body { margin:0; font-family:ui-sans-serif,system-ui,sans-serif; color:var(--ink); background:var(--bg); }
    .chrome { background:var(--ink); color:#fff; padding:.75rem 1.25rem; display:flex; justify-content:space-between; }
    .wrap { max-width:28rem; margin:1.5rem auto; padding:1.25rem 1.5rem; background:#fff; border:1px solid var(--line); border-radius:12px; }
    h1 { margin:0 0 .35rem; font-size:1.35rem; }
    .lede { color:var(--muted); margin:0 0 1.15rem; }
    label { display:grid; gap:.35rem; font-size:.85rem; font-weight:600; margin-bottom:.85rem; }
    input { padding:.55rem .7rem; border:1px solid var(--line); border-radius:8px; font:inherit; }
    button { padding:.65rem 1rem; border:0; border-radius:8px; background:var(--sky); color:#fff; font:inherit; font-weight:650; cursor:pointer; }
    .meta { color:var(--muted); font-size:.9rem; }
    .sum { font-size:1.15rem; margin:1rem 0 0; padding-top:1rem; border-top:1px solid var(--line); }
    .error { color:#b91c1c; }
  </style>
</head>
<body>
<?php if (!$embedded): ?>
  <div class="chrome"><strong>PHP Calculator</strong><span><?= htmlspecialchars($user !== '' ? $user : 'direct access', ENT_QUOTES) ?></span></div>
<?php endif; ?>
  <div class="wrap">
    <h1>Add two numbers</h1>
    <p class="lede">Server-rendered PHP form. Audit notes are emitted on successful adds.</p>
    <p class="meta">Signed in via GateDock as <strong><?= htmlspecialchars($user !== '' ? $user : '(none)', ENT_QUOTES) ?></strong></p>
    <?php if ($roles !== ''): ?><p class="meta">Roles: <?= htmlspecialchars($roles, ENT_QUOTES) ?></p><?php endif; ?>
    <?php if ($groups !== ''): ?><p class="meta">Groups: <?= htmlspecialchars($groups, ENT_QUOTES) ?></p><?php endif; ?>
    <form method="POST" action="./">
      <label>A <input type="number" step="any" name="a" value="<?= htmlspecialchars((string)($a ?? '2'), ENT_QUOTES) ?>" required></label>
      <label>B <input type="number" step="any" name="b" value="<?= htmlspecialchars((string)($b ?? '3'), ENT_QUOTES) ?>" required></label>
      <button type="submit">Add</button>
    </form>
    <?php if ($error !== null): ?>
      <p class="error"><?= htmlspecialchars($error, ENT_QUOTES) ?></p>
    <?php elseif ($sum !== null): ?>
      <p class="sum"><?= htmlspecialchars((string)$a, ENT_QUOTES) ?> + <?= htmlspecialchars((string)$b, ENT_QUOTES) ?> = <strong><?= htmlspecialchars((string)$sum, ENT_QUOTES) ?></strong></p>
    <?php endif; ?>
  </div>
</body>
</html>
