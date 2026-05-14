<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

$rawId = (string)($_GET['id'] ?? '');
$id    = preg_replace('/[^a-f0-9]/i', '', $rawId) ?? '';

$mode = (string)($_GET['mode'] ?? 'tail');
if (!in_array($mode, ['tail', 'head'], true)) {
    $mode = 'tail';
}

$tailRaw = $_GET['tail'] ?? 200;
$tailErr = null;
if (!is_numeric($tailRaw)) {
    $tailErr = 'Lines must be a whole number.';
    $tail = 200;
} else {
    $tailNum = (int)$tailRaw;
    if ($tailNum < 1) {
        $tailErr = 'Lines must be at least 1.';
        $tail = 1;
    } elseif ($tailNum > 10000) {
        $tailErr = 'Lines capped at 10,000.';
        $tail = 10000;
    } else {
        $tail = $tailNum;
    }
}

$rows = listContainers();
if (isset($rows['error'])) {
    $rows = [];
}

$row = null;
foreach ($rows as $r) {
    if ($r['id'] === $id || str_starts_with($r['id'], $id)) {
        $row = $r;
        break;
    }
}

$logs = $row ? getContainerLogs($row['id'], $tail, $mode) : null;
$frames   = $logs['frames'] ?? [];
$logsErr  = $logs['error']  ?? null;
$pageTitle = $row ? $row['name'] : 'Container not found';
$shortId   = $row ? substr($row['id'], 0, 12) : '';

/**
 * Split a Docker log line (with --timestamps) into [timestamp, message].
 * Falls back to ['', $line] when no parseable RFC3339 prefix is present.
 */
function splitLogLine(string $line): array
{
    if (preg_match('/^(\S+)\s(.*)$/s', $line, $m)) {
        $ts = strtotime($m[1]);
        if ($ts !== false) {
            return [date('H:i:s', $ts), $m[2]];
        }
    }
    return ['', $line];
}

function logsLink(string $shortId, string $mode, int $tail, bool $bust = false): string
{
    $params = ['id' => $shortId, 'mode' => $mode, 'tail' => (string)$tail];
    if ($bust) {
        $params['t'] = (string)time();
    }
    return 'logs.php?' . http_build_query($params);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?= htmlspecialchars($pageTitle) ?> · Logs</title>
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
</head>
<body>
<?php
$headerActive   = 'containers';
$headerBackLink = true;
$headerSubtitle = 'Container logs' . ($row ? ' · ' . htmlspecialchars($row['name']) : '');
$headerStats    = $row
    ? stateBadge($row['state'], $row['health'])
      . '<a class="logs-inspect-link" href="inspect.php?id=' . htmlspecialchars(substr($row['id'], 0, 12)) . '">Inspect →</a>'
    : '';
$footerInfo = $row ? 'Container · <b>' . htmlspecialchars($row['name']) . '</b>' : '';
require __DIR__ . '/_header.php';
?>

<main>
<?php if (!$row): ?>
    <div class="alert">Container <code><?= htmlspecialchars($rawId) ?></code> was not found in the <?= htmlspecialchars(getProjectPrefix()) ?> stack.</div>
<?php elseif ($logsErr): ?>
    <div class="alert">⚠ <?= htmlspecialchars($logsErr) ?></div>
<?php else: ?>
    <section>
        <h2>Logs # <?= htmlspecialchars($row['name']) ?><span class="lead">
            <?php if ($mode === 'head'): ?>
                First <code><?= (int)$tail ?></code> lines · stdout + stderr · oldest at the top.
            <?php else: ?>
                Last <code><?= (int)$tail ?></code> lines · stdout + stderr · most recent at the bottom.
            <?php endif; ?>
        </span></h2>

        <div class="logs-toolbar">
            <span class="logs-toolbar-label">Mode</span>
            <div class="logs-mode-group" role="tablist">
                <a class="logs-mode-btn<?= $mode === 'tail' ? ' is-active' : '' ?>"
                   href="<?= htmlspecialchars(logsLink($shortId, 'tail', $tail)) ?>" role="tab" aria-selected="<?= $mode === 'tail' ? 'true' : 'false' ?>">↓ Tail</a>
                <a class="logs-mode-btn<?= $mode === 'head' ? ' is-active' : '' ?>"
                   href="<?= htmlspecialchars(logsLink($shortId, 'head', $tail)) ?>" role="tab" aria-selected="<?= $mode === 'head' ? 'true' : 'false' ?>">↑ Head</a>
            </div>

            <span class="logs-toolbar-divider"></span>

            <span class="logs-toolbar-label">Lines</span>
            <?php foreach ([100, 200, 500, 1000, 2000] as $opt): ?>
                <a class="logs-tail-btn<?= $opt === $tail ? ' is-active' : '' ?>"
                   href="<?= htmlspecialchars(logsLink($shortId, $mode, $opt)) ?>"><?= $opt ?></a>
            <?php endforeach; ?>

            <form method="get" action="logs.php" class="logs-custom-form" novalidate>
                <input type="hidden" name="id" value="<?= htmlspecialchars($shortId) ?>">
                <input type="hidden" name="mode" value="<?= htmlspecialchars($mode) ?>">
                <input type="number" name="tail" min="1" max="10000" step="1"
                       value="<?= htmlspecialchars((string)$tail) ?>"
                       placeholder="custom"
                       class="logs-custom-input"
                       aria-label="Custom number of lines (1 – 10000)"
                       required>
                <button type="submit" class="logs-custom-btn">Apply</button>
            </form>

            <div class="logs-toolbar-actions">
                <a class="logs-refresh"
                   href="<?= htmlspecialchars(logsLink($shortId, $mode, $tail, true)) ?>">↻ Refresh</a>
            </div>
        </div>

        <?php if ($tailErr): ?>
            <div class="logs-validation-warn">⚠ <?= htmlspecialchars($tailErr) ?> Showing <code><?= (int)$tail ?></code> lines.</div>
        <?php endif; ?>

        <?php if (!$frames): ?>
            <div class="empty">No log output captured for this container.</div>
        <?php else: ?>
            <pre class="log-viewer" id="log-viewer" data-mode="<?= htmlspecialchars($mode) ?>"><?php foreach ($frames as $f):
    [$ts, $msg] = splitLogLine($f['line']);
?><span class="log-line log-<?= $f['stream'] ?>"><?php if ($ts !== ''): ?><span class="log-ts"><?= htmlspecialchars($ts) ?></span><?php endif ?><span class="log-stream-tag log-stream-<?= $f['stream'] ?>"><?= $f['stream'] === 'stderr' ? 'err' : 'out' ?></span><span class="log-msg"><?= htmlspecialchars($msg) ?></span></span>
<?php endforeach ?></pre>
            <p class="logs-footnote"><?= count($frames) ?> line<?= count($frames) === 1 ? '' : 's' ?> · stderr in red, stdout in slate · <?= $mode === 'head' ? 'oldest first' : 'newest last' ?>.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>
</main>

<?php require __DIR__ . '/_footer.php'; ?>
<script>
(function () {
    var v = document.getElementById('log-viewer');
    if (!v) return;
    var mode = v.getAttribute('data-mode') || 'tail';
    v.scrollTop = mode === 'head' ? 0 : v.scrollHeight;
})();
</script>
</body>
</html>
