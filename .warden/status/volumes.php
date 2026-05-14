<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

$volumes = listVolumes();
$err     = $volumes['error'] ?? null;
if ($err) {
    $volumes = [];
}

$totalSize     = 0;
$projectCount  = 0;
$projectSize   = 0;
$unusedCount   = 0;
foreach ($volumes as $v) {
    $totalSize += $v['size'];
    if ($v['is_project']) {
        $projectCount++;
        $projectSize += $v['size'];
    }
    if ($v['ref_count'] === 0) {
        $unusedCount++;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Volumes · <?= htmlspecialchars(getProjectPrefix()) ?> · Warden Status</title>
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
</head>
<body>
<?php
$headerActive   = 'volumes';
$headerSubtitle = 'Docker volumes · ' . count($volumes) . ' total · ' . formatBytes($totalSize);
$footerInfo     = '';
require __DIR__ . '/_header.php';
?>

<main>
    <section>
        <h2>
            Volumes
            <?php if (!$err): ?>
                <span class="section-stats">
                    <span class="badge badge-ok"><?= $projectCount ?> project</span>
                    <span class="badge badge-mute"><?= count($volumes) - $projectCount ?> other</span>
                    <?php if ($unusedCount > 0): ?>
                        <span class="badge badge-warn"><?= $unusedCount ?> unused</span>
                    <?php endif; ?>
                </span>
            <?php endif; ?>
            <span class="lead">Named Docker volumes — <code>docker volume ls</code>. Project volumes shown first, sorted by size desc.</span>
        </h2>

        <?php if ($err): ?>
            <div class="alert">⚠ <?= htmlspecialchars($err) ?></div>
        <?php elseif (!$volumes): ?>
            <div class="empty">No volumes found.</div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Driver</th>
                        <th>Size</th>
                        <th>Refs</th>
                        <th>Mountpoint</th>
                        <th>Scope</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($volumes as $v):
                    $cls = $v['is_project'] ? 'mono container-name' : 'mono muted';
                ?>
                    <tr>
                        <td class="<?= $cls ?>" style="word-break: break-all;"><?= htmlspecialchars($v['name']) ?></td>
                        <td class="mono muted"><?= htmlspecialchars($v['driver']) ?></td>
                        <td class="mono"><?= htmlspecialchars(formatBytes($v['size'])) ?></td>
                        <td>
                            <?php if ($v['ref_count'] > 0): ?>
                                <span class="badge badge-ok"><?= (int)$v['ref_count'] ?> in use</span>
                            <?php else: ?>
                                <span class="badge badge-warn">unused</span>
                            <?php endif; ?>
                        </td>
                        <td class="mono muted" style="word-break: break-all; font-size: 11px;"><?= htmlspecialchars($v['mountpoint']) ?></td>
                        <td>
                            <?php if ($v['is_project']): ?>
                                <span class="badge badge-ok">project</span>
                            <?php else: ?>
                                <span class="badge badge-mute">other</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="logs-footnote">
                <strong><?= count($volumes) ?></strong> volumes ·
                <strong><?= htmlspecialchars(formatBytes($totalSize)) ?></strong> total ·
                project: <strong><?= htmlspecialchars(formatBytes($projectSize)) ?></strong>
                <?php if ($unusedCount > 0): ?>
                    · <?= $unusedCount ?> unused (run <code>docker volume prune</code> to remove).
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </section>
</main>

<?php require __DIR__ . '/_footer.php'; ?>
</body>
</html>
