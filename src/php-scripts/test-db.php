<?php
declare(strict_types=1);

/**
 * Tests the MySQL connection from inside the php-fpm container.
 *
 *   PHP  →  PDO mysql:host=db  →  local-db-1 (wardenenv/mysql:8.0)
 *
 * Defaults match the Warden `wordpress` env type
 * (wordpress / wordpress / wordpress on host `db`). Override any of them
 * in the form below to probe other credentials or hosts.
 */

$ok        = null;   // null = not submitted, true = connected, false = failed
$error     = '';
$version   = '';
$tables    = [];
$durationMs = 0.0;

$defaults = [
    'host' => 'db',
    'port' => '3306',
    'user' => 'wordpress',
    'pass' => 'wordpress',
    'name' => 'wordpress',
];

$host = trim((string)($_POST['host'] ?? $defaults['host']));
$port = trim((string)($_POST['port'] ?? $defaults['port']));
$user = trim((string)($_POST['user'] ?? $defaults['user']));
$pass = (string)($_POST['pass']      ?? $defaults['pass']);
$name = trim((string)($_POST['name'] ?? $defaults['name']));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);
    $started = microtime(true);
    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT            => 3,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $version = (string)$pdo->query('SELECT VERSION()')->fetchColumn();

        $stmt = $pdo->query('SHOW TABLES');
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            $tables[] = $row[0];
        }

        $durationMs = (microtime(true) - $started) * 1000;
        $ok = true;
    } catch (Throwable $e) {
        $durationMs = (microtime(true) - $started) * 1000;
        $error = $e->getMessage();
        $ok = false;
    }
}

$h = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>MySQL · connection test</title>
    <style>
        body { font: 14px/1.5 system-ui, sans-serif; max-width: 720px; margin: 2rem auto; padding: 0 1rem; color: #222; }
        h1 { margin-bottom: 0.25rem; }
        p.lead { color: #666; margin-top: 0; }
        form { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; margin: 1.5rem 0; }
        form .full { grid-column: 1 / -1; }
        label { display: grid; gap: 0.25rem; font-weight: 600; }
        input { font: inherit; padding: 0.5rem 0.6rem; border: 1px solid #ccc; border-radius: 4px; font-family: ui-monospace, monospace; }
        button { font: inherit; padding: 0.55rem 1rem; background: #2563eb; color: #fff; border: 0; border-radius: 4px; cursor: pointer; }
        button:hover { background: #1d4ed8; }
        .result { padding: 0.85rem 1rem; border-radius: 4px; margin: 1rem 0; }
        .result.ok   { background: #ecfdf5; color: #065f46; border: 1px solid #6ee7b7; }
        .result.fail { background: #fef2f2; color: #991b1b; border: 1px solid #fca5a5; }
        .result strong { display: inline-block; min-width: 6em; }
        .meta { background: #f3f4f6; border-radius: 4px; padding: 0.75rem 1rem; font-size: 13px; }
        .meta code { background: #fff; padding: 0.1em 0.4em; border-radius: 3px; font-family: ui-monospace, monospace; }
        table { width: 100%; border-collapse: collapse; margin-top: 0.5rem; font-size: 13px; }
        table th, table td { text-align: left; padding: 0.3rem 0.5rem; border-bottom: 1px solid #e5e7eb; font-family: ui-monospace, monospace; }
        .muted { color: #6b7280; font-style: italic; }
    </style>
</head>
<body>

<h1>MySQL connection test</h1>
<p class="lead">Tries to <code>PDO::__construct</code> against the container, runs <code>SELECT VERSION()</code> and <code>SHOW TABLES</code>.</p>

<?php if ($ok === true): ?>
    <div class="result ok">
        <div><strong>Status</strong> connected in <?= number_format($durationMs, 1) ?> ms</div>
        <div><strong>Server</strong> <?= $h($version) ?></div>
        <div><strong>Database</strong> <?= $h($name) ?> · <?= count($tables) ?> table<?= count($tables) === 1 ? '' : 's' ?></div>
    </div>
    <?php if ($tables): ?>
        <table>
            <thead><tr><th>Tables in <?= $h($name) ?></th></tr></thead>
            <tbody>
                <?php foreach ($tables as $t): ?>
                    <tr><td><?= $h($t) ?></td></tr>
                <?php endforeach ?>
            </tbody>
        </table>
    <?php else: ?>
        <p class="muted">The database exists but has no tables yet.</p>
    <?php endif ?>
<?php elseif ($ok === false): ?>
    <div class="result fail">
        <div><strong>Status</strong> connection failed after <?= number_format($durationMs, 1) ?> ms</div>
        <div><strong>Error</strong> <code><?= $h($error) ?></code></div>
    </div>
<?php endif ?>

<form method="post">
    <label>Host
        <input type="text" name="host" value="<?= $h($host) ?>" required>
    </label>
    <label>Port
        <input type="text" name="port" value="<?= $h($port) ?>" required>
    </label>
    <label>User
        <input type="text" name="user" value="<?= $h($user) ?>" required>
    </label>
    <label>Password
        <input type="text" name="pass" value="<?= $h($pass) ?>">
    </label>
    <label class="full">Database
        <input type="text" name="name" value="<?= $h($name) ?>" required>
    </label>
    <div class="full">
        <button type="submit">Test connection</button>
    </div>
</form>

<div class="meta">
    <strong>Defaults</strong> (Warden wordpress env): host=<code>db</code> · user=<code>wordpress</code> · pass=<code>wordpress</code> · db=<code>wordpress</code><br>
    <strong>From PHP code:</strong> <code>new PDO('mysql:host=db;dbname=wordpress', 'wordpress', 'wordpress')</code><br>
    <strong>From host shell:</strong> <code>warden db connect</code>
</div>

</body>
</html>
