<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

http_response_code(404);

$attemptedUrl = (string)($_SERVER['REDIRECT_URL'] ?? $_SERVER['REQUEST_URI'] ?? '');
if ($attemptedUrl !== '') {
    $qs = strpos($attemptedUrl, '?');
    if ($qs !== false) {
        $attemptedUrl = substr($attemptedUrl, 0, $qs);
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>404 · Page not found · <?= htmlspecialchars(getProjectPrefix()) ?></title>
    <link rel="stylesheet" href="/styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
</head>
<body>
<?php
$headerActive   = '';
$headerSubtitle = 'Page not found';
$footerInfo     = '';
require __DIR__ . '/_header.php';
?>

<main>
    <section class="error-hero">
        <div class="error-code" aria-hidden="true">404</div>
        <h2 class="error-title">Page not found</h2>
        <p class="error-message">
            The page or container you're looking for doesn't exist on this Warden status dashboard.
            It may have been moved, removed, or the URL is wrong.
        </p>

        <?php if ($attemptedUrl !== '' && $attemptedUrl !== '/'): ?>
            <div class="error-attempted">
                <span class="error-attempted-label">You tried</span>
                <code><?= htmlspecialchars($attemptedUrl) ?></code>
            </div>
        <?php endif; ?>

        <div class="error-actions">
            <a class="error-btn error-btn--primary" href="/index.php">← Back to Status</a>
            <a class="error-btn" href="/containers.php">View Containers</a>
            <a class="error-btn" href="/activity.php">View Activity</a>
        </div>

        <p class="error-suggest">
            Or jump to:
            <a href="/networks.php">Networks</a>
            ·
            <a href="/volumes.php">Volumes</a>
            ·
            <a href="/images.php">Images</a>
        </p>
    </section>
</main>

<?php require __DIR__ . '/_footer.php'; ?>
</body>
</html>
