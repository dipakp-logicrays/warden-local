<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

$rangeRaw = (string)($_GET['range'] ?? '1440');
$rangeMap = [
    '15'    => 15,
    '60'    => 60,
    '360'   => 360,
    '1440'  => 1440,
    '10080' => 10080,
];
$rangeMinutes = $rangeMap[$rangeRaw] ?? 1440;

$filter = (string)($_GET['filter'] ?? 'lifecycle');
if (!in_array($filter, ['lifecycle', 'all'], true)) {
    $filter = 'lifecycle';
}

$containerFilter = trim((string)($_GET['container'] ?? ''));

$rows = listContainers();
if (isset($rows['error'])) {
    $rows = [];
}
$validNames = array_map(static fn(array $r): string => $r['name'], $rows);
if ($containerFilter !== '' && !in_array($containerFilter, $validNames, true)) {
    $containerFilter = '';
}

$dockerEvents = getRecentDockerEvents($rangeMinutes, 200, $filter, $containerFilter);
$eventsErr    = $dockerEvents['error']  ?? null;
$events       = $dockerEvents['events'] ?? [];
$totalSeen    = $dockerEvents['total_seen']   ?? 0;
$filteredOut  = $dockerEvents['filtered_out'] ?? 0;

function rangeLabel(int $minutes): string
{
    if ($minutes < 60)   return $minutes . 'm';
    if ($minutes < 1440) return ($minutes / 60) . 'h';
    return ($minutes / 1440) . 'd';
}

function activityLink(string $range, string $filter, string $container = '', bool $bust = false): string
{
    $params = ['range' => $range, 'filter' => $filter];
    if ($container !== '') {
        $params['container'] = $container;
    }
    if ($bust) {
        $params['t'] = (string)time();
    }
    return 'activity.php?' . http_build_query($params);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Activity · <?= htmlspecialchars(getProjectPrefix()) ?> · Warden Status</title>
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
</head>
<body>
<?php
$headerActive   = 'activity';
$headerSubtitle = 'Container activity · last ' . rangeLabel($rangeMinutes) . ' · ' . htmlspecialchars($filter)
    . ($containerFilter !== '' ? ' · ' . htmlspecialchars($containerFilter) : '');
$footerInfo     = '<b>' . count($events) . '</b> events shown';
require __DIR__ . '/_header.php';
?>

<main>
    <section>
        <h2>
            Container activity
            <span class="lead">
                <?php if ($filter === 'lifecycle'): ?>
                    Lifecycle events (start, stop, restart, kill, oom, rename) and healthcheck transitions for the <?= htmlspecialchars(getProjectPrefix()) ?> stack.
                <?php else: ?>
                    All container events including healthchecks (<code>exec_*</code>) and Docker engine polls (<code>top</code>).
                <?php endif; ?>
            </span>
        </h2>

        <form method="get" action="activity.php" class="logs-toolbar" id="activityForm">
            <span class="logs-toolbar-label">Window</span>
            <?php
            $rangeChoices = [
                ['key' => '15',    'label' => '15m'],
                ['key' => '60',    'label' => '1h'],
                ['key' => '360',   'label' => '6h'],
                ['key' => '1440',  'label' => '24h'],
                ['key' => '10080', 'label' => '7d'],
            ];
            foreach ($rangeChoices as $c): ?>
                <a class="logs-tail-btn<?= $c['key'] === $rangeRaw ? ' is-active' : '' ?>"
                   href="<?= htmlspecialchars(activityLink($c['key'], $filter, $containerFilter)) ?>"><?= htmlspecialchars($c['label']) ?></a>
            <?php endforeach; ?>

            <span class="logs-toolbar-divider"></span>

            <span class="logs-toolbar-label">Filter</span>
            <div class="logs-mode-group" role="tablist">
                <a class="logs-mode-btn<?= $filter === 'lifecycle' ? ' is-active' : '' ?>"
                   href="<?= htmlspecialchars(activityLink($rangeRaw, 'lifecycle', $containerFilter)) ?>" role="tab">Lifecycle</a>
                <a class="logs-mode-btn<?= $filter === 'all' ? ' is-active' : '' ?>"
                   href="<?= htmlspecialchars(activityLink($rangeRaw, 'all', $containerFilter)) ?>" role="tab">All</a>
            </div>

            <span class="logs-toolbar-divider"></span>

            <label class="logs-toolbar-label" for="containerSelect">Container</label>
            <input type="hidden" name="range" value="<?= htmlspecialchars($rangeRaw) ?>">
            <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
            <select id="containerSelect" name="container" class="logs-select" onchange="document.getElementById('activityForm').submit()">
                <option value=""<?= $containerFilter === '' ? ' selected' : '' ?>>All containers (<?= count($rows) ?>)</option>
                <?php foreach ($rows as $r):
                    $stateMark = $r['state'] === 'running' ? '●' : '○';
                ?>
                    <option value="<?= htmlspecialchars($r['name']) ?>"<?= $r['name'] === $containerFilter ? ' selected' : '' ?>><?= $stateMark ?> <?= htmlspecialchars($r['name']) ?></option>
                <?php endforeach; ?>
            </select>

            <div class="logs-toolbar-actions">
                <a class="logs-refresh" href="<?= htmlspecialchars(activityLink($rangeRaw, $filter, $containerFilter, true)) ?>">↻ Refresh</a>
            </div>
        </form>

        <?php if ($eventsErr): ?>
            <div class="alert">⚠ <?= htmlspecialchars($eventsErr) ?></div>
        <?php elseif (empty($events)): ?>
            <div class="empty">
                <?php if ($filter === 'lifecycle' && $totalSeen > 0): ?>
                    No lifecycle events
                    <?= $containerFilter !== '' ? 'for <strong>' . htmlspecialchars($containerFilter) . '</strong> ' : '' ?>
                    in the last <?= htmlspecialchars(rangeLabel($rangeMinutes)) ?>, but Docker emitted
                    <strong><?= $filteredOut ?></strong> chatty events (healthchecks, polls).
                    <a class="event-link" href="<?= htmlspecialchars(activityLink($rangeRaw, 'all', $containerFilter)) ?>">Switch to All →</a>
                <?php elseif ($filter === 'lifecycle'): ?>
                    No container events
                    <?= $containerFilter !== '' ? 'for <strong>' . htmlspecialchars($containerFilter) . '</strong> ' : '' ?>
                    in the last <?= htmlspecialchars(rangeLabel($rangeMinutes)) ?>. Try widening the window or restart a container.
                <?php else: ?>
                    Docker reported no events
                    <?= $containerFilter !== '' ? 'for <strong>' . htmlspecialchars($containerFilter) . '</strong> ' : '' ?>
                    in the last <?= htmlspecialchars(rangeLabel($rangeMinutes)) ?>.
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="events-list">
                <?php foreach ($events as $ev):
                    $stateCls = healthBadge(eventActionState($ev['action']));
                    if ($ev['category'] === 'top' || $ev['category'] === 'exec') {
                        $stateCls = 'badge badge-mute';
                    }
                    $exitTag  = ($ev['exit_code'] !== null && (string)$ev['exit_code'] !== '0' && in_array($ev['action'], ['die', 'kill', 'oom'], true))
                        ? ' <span class="event-exit">exit ' . htmlspecialchars((string)$ev['exit_code']) . '</span>'
                        : '';
                ?>
                    <div class="event-row event-row--<?= htmlspecialchars($ev['category']) ?>">
                        <span class="event-time" title="<?= htmlspecialchars(date('Y-m-d H:i:s', $ev['time'])) ?>"><?= htmlspecialchars(timeAgo($ev['time'])) ?></span>
                        <span class="<?= $stateCls ?>"><?= htmlspecialchars($ev['action']) ?></span>
                        <span class="event-name"><?= htmlspecialchars($ev['name']) ?></span>
                        <span class="event-extra"><?= $exitTag ?></span>
                        <a class="event-link" href="inspect.php?id=<?= htmlspecialchars($ev['id']) ?>">inspect →</a>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="logs-footnote">
                <?= count($events) ?> event<?= count($events) === 1 ? '' : 's' ?> shown ·
                <?= $totalSeen ?> total emitted by Docker<?= $containerFilter !== '' ? ' (filtered to <strong>' . htmlspecialchars($containerFilter) . '</strong>)' : '' ?>
                <?php if ($filter === 'lifecycle' && $filteredOut > 0): ?>
                    · <?= $filteredOut ?> chatty events filtered out
                <?php endif; ?>
                · most recent first.
            </p>
        <?php endif; ?>
    </section>
</main>

<?php require __DIR__ . '/_footer.php'; ?>
</body>
</html>
