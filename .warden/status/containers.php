<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

$rows = listContainers();
$err = $rows['error'] ?? null;
if ($err) {
    $rows = [];
}

$running = 0;
$stopped = 0;
$runningIds = [];
foreach ($rows as $r) {
    if ($r['state'] === 'running') {
        $running++;
        if (!empty($r['id'])) {
            $runningIds[] = $r['id'];
        }
    } else {
        $stopped++;
    }
}

$stats = getContainerStats($runningIds);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta http-equiv="refresh" content="10">
    <title>Containers · <?= htmlspecialchars(getProjectPrefix()) ?> · Warden Status</title>
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
</head>
<body>
<?php
$headerActive   = 'containers';
$headerSubtitle = 'Containers · ' . count($rows) . ' total';
$footerInfo     = 'Auto-refresh <b>10s</b> · Last refresh <b>' . date('H:i:s') . '</b>';
require __DIR__ . '/_header.php';
?>

<main>
    <section>
        <h2>
            Containers
            <span class="section-stats">
                <span class="badge badge-ok"><?= $running ?> running</span>
                <?php if ($stopped > 0): ?>
                    <span class="badge badge-mute"><?= $stopped ?> stopped</span>
                <?php endif; ?>
            </span>
            <span class="lead">Every Docker container in the <?= htmlspecialchars(getProjectPrefix()) ?> stack with live memory metrics. Click <code>View more</code> for inspect data, <code>See logs</code> for tail/head output.</span>
        </h2>

        <?php if ($err): ?>
            <div class="alert">⚠ <?= htmlspecialchars($err) ?></div>
        <?php elseif (!$rows): ?>
            <div class="alert">No matching containers found. Make sure the <?= htmlspecialchars(getProjectPrefix()) ?> stack is up.</div>
        <?php else: ?>
            <table>
                <thead>
                <tr>
                    <th>Name</th>
                    <th>State</th>
                    <th>Uptime</th>
                    <th>Memory</th>
                    <th>IP Address</th>
                    <th>Status</th>
                    <th>Image</th>
                    <th>Published Ports</th>
                    <th>Details</th>
                    <th>Logs</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <?php
                    $st = $stats[$r['id']] ?? null;
                    $memCell = '<span class="muted">-</span>';
                    if ($st !== null) {
                        if ($st['mem_limit'] > 0) {
                            $memPct = ($st['mem_used'] / $st['mem_limit']) * 100;
                            $memFillCls = $memPct >= 80 ? 'bad' : ($memPct >= 60 ? 'warn' : '');
                            $memFillW = max(2, min(100, $memPct));
                            $memCell = '<div class="meter"><div class="meter-bar"><div class="meter-fill ' . $memFillCls . '" style="width:' . $memFillW . '%"></div></div><span class="meter-text">' . formatBytes($st['mem_used']) . ' / ' . formatBytes($st['mem_limit']) . '</span></div>';
                        } else {
                            $memCell = '<span class="meter-text">' . formatBytes($st['mem_used']) . '</span>';
                        }
                    }
                    ?>
                    <tr>
                        <td class="mono container-name"><?= htmlspecialchars($r['name']) ?></td>
                        <td><?= stateBadge($r['state'], $r['health']) ?></td>
                        <td><?= htmlspecialchars(shortUptime($r['status'], $r['state'])) ?></td>
                        <td><?= $memCell ?></td>
                        <td class="mono"><?= nl2br(htmlspecialchars($r['ips'])) ?></td>
                        <td class="muted"><?= htmlspecialchars($r['status']) ?></td>
                        <td class="mono muted"><?= htmlspecialchars($r['image']) ?></td>
                        <td class="mono muted"><?= htmlspecialchars($r['ports']) ?></td>
                        <td><a class="link-more" href="inspect.php?id=<?= htmlspecialchars(substr($r['id'], 0, 12)) ?>">View more →</a></td>
                        <td><a class="link-more" href="logs.php?id=<?= htmlspecialchars(substr($r['id'], 0, 12)) ?>">See logs →</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</main>

<?php require __DIR__ . '/_footer.php'; ?>
</body>
</html>
