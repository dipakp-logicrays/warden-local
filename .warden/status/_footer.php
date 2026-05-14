<?php
/**
 * Shared footer. Renders:
 *   - Served-by line (left)
 *   - Page-specific info text (set $footerInfo before include)
 *   - Stack pills (running / stopped) computed via listContainers (statically cached)
 *   - Docker engine + Compose + API + OS version tags (right)
 */
declare(strict_types=1);

$footerInfo     = $footerInfo ?? '';
$dockerVersion  = getDockerVersion();
$composeVersion = getComposeVersion();

$footerRows = listContainers();
$footerRunning = 0;
$footerStopped = 0;
if (!isset($footerRows['error'])) {
    foreach ($footerRows as $r) {
        if ($r['state'] === 'running') {
            $footerRunning++;
        } else {
            $footerStopped++;
        }
    }
}
?>
<footer>
    <div class="footer-inner">
        <div class="footer-main">
            <span class="footer-line">
                Served by <code><?= htmlspecialchars(getProjectPrefix()) ?>-status</code> · Read-only Docker socket · Local dev only
            </span>
            <?php if (!isset($footerRows['error'])): ?>
                <span class="footer-stats">
                    <span class="pill pill-sm"><b><?= $footerRunning ?></b> running</span>
                    <?php if ($footerStopped > 0): ?>
                        <span class="footer-stopped"><b><?= $footerStopped ?></b> stopped</span>
                    <?php endif; ?>
                    <?php if ($footerInfo !== ''): ?>
                        <span class="footer-info"><?= $footerInfo ?></span>
                    <?php endif; ?>
                </span>
            <?php endif; ?>
        </div>
        <div class="footer-versions">
            <?php if (!isset($dockerVersion['error'])): ?>
                <span class="footer-tag">
                    <span class="footer-tag-label">Docker</span>
                    <span class="footer-tag-value"><?= htmlspecialchars($dockerVersion['engine']) ?></span>
                </span>
                <?php if ($composeVersion): ?>
                    <span class="footer-tag">
                        <span class="footer-tag-label">Compose</span>
                        <span class="footer-tag-value"><?= htmlspecialchars($composeVersion) ?></span>
                    </span>
                <?php endif; ?>
                <span class="footer-tag footer-tag--muted">
                    <span class="footer-tag-label">API</span>
                    <span class="footer-tag-value">v<?= htmlspecialchars($dockerVersion['api']) ?></span>
                </span>
                <span class="footer-tag footer-tag--muted">
                    <span class="footer-tag-label">OS</span>
                    <span class="footer-tag-value"><?= htmlspecialchars($dockerVersion['os']) ?>/<?= htmlspecialchars($dockerVersion['arch']) ?></span>
                </span>
            <?php else: ?>
                <span class="footer-tag footer-tag--muted">Docker engine info unavailable</span>
            <?php endif; ?>
        </div>
    </div>
</footer>
