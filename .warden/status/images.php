<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

$images = listImages();
$err    = $images['error'] ?? null;
if ($err) {
    $images = [];
}

$totalSize = 0;
$totalContainers = 0;
foreach ($images as $img) {
    $totalSize += $img['size'];
    if ($img['containers'] > 0) {
        $totalContainers += $img['containers'];
    }
}
$danglingCount = 0;
foreach ($images as $img) {
    if (!$img['tags'] || ($img['tags'][0] ?? '') === '<none>:<none>') {
        $danglingCount++;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Images · <?= htmlspecialchars(getProjectPrefix()) ?> · Warden Status</title>
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
</head>
<body>
<?php
$headerActive   = 'images';
$headerSubtitle = 'Docker images · ' . count($images) . ' total · ' . formatBytes($totalSize);
$footerInfo     = '';
require __DIR__ . '/_header.php';
?>

<main>
    <section>
        <h2>
            Images
            <?php if (!$err): ?>
                <span class="section-stats">
                    <span class="badge badge-ok"><?= count($images) ?> images</span>
                    <?php if ($danglingCount > 0): ?>
                        <span class="badge badge-warn"><?= $danglingCount ?> dangling</span>
                    <?php endif; ?>
                </span>
            <?php endif; ?>
            <span class="lead">All Docker images on the host — <code>docker image ls</code>. Sorted by size, largest first.</span>
        </h2>

        <?php if ($err): ?>
            <div class="alert">⚠ <?= htmlspecialchars($err) ?></div>
        <?php elseif (!$images): ?>
            <div class="empty">No images found.</div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Repository : Tag</th>
                        <th>Image ID</th>
                        <th>Size</th>
                        <th>Containers</th>
                        <th>Created</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($images as $img):
                    $isDangling = !$img['tags'] || ($img['tags'][0] ?? '') === '<none>:<none>';
                    $tagDisplay = $img['tags']
                        ? implode(' · ', array_map('htmlspecialchars', $img['tags']))
                        : '&lt;none&gt;:&lt;none&gt;';
                ?>
                    <tr>
                        <td class="mono<?= $isDangling ? ' muted' : ' container-name' ?>" style="white-space: normal; word-break: break-all;">
                            <?= $tagDisplay ?>
                        </td>
                        <td class="mono muted"><?= htmlspecialchars($img['id']) ?></td>
                        <td class="mono"><?= htmlspecialchars(formatBytes($img['size'])) ?></td>
                        <td>
                            <?php if ($img['containers'] > 0): ?>
                                <span class="badge badge-ok"><?= (int)$img['containers'] ?> in use</span>
                            <?php elseif ($img['containers'] === 0): ?>
                                <span class="badge badge-mute">unused</span>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="muted"><?= htmlspecialchars(timeAgo($img['created'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="logs-footnote">
                Total: <strong><?= count($images) ?></strong> images ·
                <strong><?= htmlspecialchars(formatBytes($totalSize)) ?></strong> on disk
                <?php if ($danglingCount > 0): ?>
                    · <?= $danglingCount ?> dangling (run <code>docker image prune</code> to remove).
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </section>
</main>

<?php require __DIR__ . '/_footer.php'; ?>
</body>
</html>
