<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

$networks = listProjectNetworks();
$err      = $networks['error'] ?? null;
if ($err) {
    $networks = [];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Networks · <?= htmlspecialchars(getProjectPrefix()) ?> · Warden Status</title>
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
</head>
<body>
<?php
$headerActive   = 'networks';
$headerSubtitle = 'Docker networks · ' . count($networks) . ' total';
$footerInfo     = '';
require __DIR__ . '/_header.php';
?>

<main>
    <section>
        <h2>
            Networks
            <?php if (!$err): ?>
                <span class="section-stats">
                    <span class="badge badge-ok"><?= count($networks) ?> networks</span>
                </span>
            <?php endif; ?>
            <span class="lead">Docker networks attached to <?= htmlspecialchars(getProjectPrefix()) ?> containers — <code>docker network ls</code> + <code>inspect</code>.</span>
        </h2>

        <?php if ($err): ?>
            <div class="alert">⚠ <?= htmlspecialchars($err) ?></div>
        <?php elseif (!$networks): ?>
            <div class="empty">No project networks found.</div>
        <?php else: ?>
            <?php foreach ($networks as $n): ?>
                <div class="card network-card">
                    <div class="network-head">
                        <div>
                            <h3 class="network-name"><?= htmlspecialchars($n['name']) ?></h3>
                            <span class="network-id"><?= htmlspecialchars($n['id']) ?></span>
                        </div>
                        <div class="network-meta">
                            <span class="badge badge-mute"><?= htmlspecialchars($n['driver']) ?></span>
                            <span class="badge badge-mute"><?= htmlspecialchars($n['scope']) ?></span>
                            <?php if ($n['internal']): ?>
                                <span class="badge badge-warn">internal</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($n['subnet'] || $n['gateway']): ?>
                        <div class="network-ipam">
                            <?php if ($n['subnet']): ?>
                                <span><span class="kv-label">Subnet</span> <code><?= htmlspecialchars($n['subnet']) ?></code></span>
                            <?php endif; ?>
                            <?php if ($n['gateway']): ?>
                                <span><span class="kv-label">Gateway</span> <code><?= htmlspecialchars($n['gateway']) ?></code></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($n['attached'])): ?>
                        <table class="network-attached">
                            <thead>
                                <tr>
                                    <th>Container</th>
                                    <th>IPv4</th>
                                    <th>MAC</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($n['attached'] as $c): ?>
                                <tr>
                                    <td class="mono container-name"><?= htmlspecialchars($c['name']) ?></td>
                                    <td class="mono"><?= htmlspecialchars($c['ipv4'] ?: '—') ?></td>
                                    <td class="mono muted"><?= htmlspecialchars($c['mac'] ?: '—') ?></td>
                                    <td><a class="link-more" href="inspect.php?id=<?= htmlspecialchars($c['id']) ?>">inspect →</a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="empty" style="margin-top: 12px;">No project containers attached.</div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</main>

<?php require __DIR__ . '/_footer.php'; ?>
</body>
</html>
