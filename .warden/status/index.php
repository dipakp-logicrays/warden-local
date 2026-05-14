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

$stats        = getContainerStats($runningIds);
$projectInfo  = getProjectInfo();
$diskUsage    = getDiskUsage();
$dockerInfo   = getDockerInfo();
$wardenEnv    = readWardenEnv();
$warden       = $wardenEnv ? summarizeWardenEnv($wardenEnv) : null;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta http-equiv="refresh" content="10">
    <title><?= htmlspecialchars(getProjectPrefix()) ?> · Warden Status</title>
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
</head>
<body>
<?php
$headerActive   = 'home';
$headerSubtitle = 'Warden services status';
$footerInfo     = 'Auto-refresh <b>10s</b> · Last refresh <b>' . date('H:i:s') . '</b>';
require __DIR__ . '/_header.php';
?>

<main>
    <section class="project-overview">
        <div class="overview-card overview-card--primary">
            <span class="label">Warden env</span>
            <span class="value value--xl"><?= htmlspecialchars($projectInfo['env']) ?></span>
        </div>
        <div class="overview-card">
            <span class="label">PHP</span>
            <span class="value"><?= htmlspecialchars($projectInfo['php']) ?></span>
        </div>
    </section>

    <details class="collapsible" id="health" data-key="health" open>
        <summary class="collapsible-summary">
            <h2>Service health<span class="lead">Live checks against each backing service.</span></h2>
            <span class="collapse-icon" aria-hidden="true">▾</span>
        </summary>
        <div class="collapsible-body">
            <div class="health-list">
                <?php
                $checks = [
                    ['PHP-FPM', checkPhpFpm(),  'php-fpm:9000'],
                    ['MySQL',   checkMySQL(),   'db:3306'],
                    ['Mailpit', checkMailpit(), 'mailpit:8025'],
                ];
                foreach ($checks as [$name, $h, $endpoint]):
                ?>
                    <div class="health-row">
                        <div class="health-row-main">
                            <div class="health-row-head">
                                <span class="health-row-name"><?= htmlspecialchars($name) ?></span>
                                <span class="health-row-endpoint"><?= htmlspecialchars($endpoint) ?></span>
                            </div>
                            <span class="health-row-detail"><?= htmlspecialchars($h['detail']) ?></span>
                        </div>
                        <span class="<?= healthBadge($h['state']) ?>"><?= htmlspecialchars($h['label']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </details>

    <details class="collapsible" id="disk" data-key="disk" open>
        <summary class="collapsible-summary">
            <h2>Docker disk usage<span class="lead">Storage consumed by images, containers, volumes, and build cache.</span></h2>
            <span class="collapse-icon" aria-hidden="true">▾</span>
        </summary>
        <div class="collapsible-body">
            <?php if (isset($diskUsage['error'])): ?>
                <div class="alert">⚠ <?= htmlspecialchars($diskUsage['error']) ?></div>
            <?php else: ?>
                <div class="info-strip disk-strip">
                    <div class="item">
                        <span class="label">Images</span>
                        <span class="value"><?= htmlspecialchars(formatBytes($diskUsage['images_size'])) ?> <span class="value-sub">· <?= (int)$diskUsage['images_count'] ?> images</span></span>
                    </div>
                    <div class="item">
                        <span class="label">Containers (writable)</span>
                        <span class="value"><?= htmlspecialchars(formatBytes($diskUsage['containers_size'])) ?> <span class="value-sub">· <?= (int)$diskUsage['containers_count'] ?> containers</span></span>
                    </div>
                    <div class="item">
                        <span class="label">Volumes</span>
                        <span class="value"><?= htmlspecialchars(formatBytes($diskUsage['volumes_size'])) ?> <span class="value-sub">· <?= (int)$diskUsage['volumes_count'] ?> volumes</span></span>
                    </div>
                    <div class="item">
                        <span class="label">Build cache</span>
                        <span class="value"><?= htmlspecialchars(formatBytes($diskUsage['buildcache_size'])) ?></span>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </details>

    <?php if ($warden): ?>
    <details class="collapsible" id="warden" data-key="warden" open>
        <summary class="collapsible-summary">
            <h2>
                Warden environment
                <span class="section-stats">
                    <span class="badge badge-ok"><?= htmlspecialchars($warden['type']) ?></span>
                    <?php if ($warden['tls']): ?>
                        <span class="badge badge-ok">TLS</span>
                    <?php endif; ?>
                    <?php if ($warden['varnish']): ?>
                        <span class="badge badge-ok">Varnish</span>
                    <?php endif; ?>
                </span>
                <span class="lead">Configuration from <code>.env</code> · runtime versions and enabled services.</span>
            </h2>
            <span class="collapse-icon" aria-hidden="true">▾</span>
        </summary>
        <div class="collapsible-body">
            <div class="info-strip disk-strip">
                <div class="item">
                    <span class="label">Env type</span>
                    <span class="value"><?= htmlspecialchars($warden['type']) ?></span>
                </div>
                <div class="item">
                    <span class="label">Domain</span>
                    <span class="value"><?= htmlspecialchars($warden['domain']) ?></span>
                </div>
                <?php if ($warden['php']): ?>
                <div class="item">
                    <span class="label">PHP</span>
                    <span class="value"><?= htmlspecialchars($warden['php']) ?></span>
                </div>
                <?php endif; ?>
                <?php if ($warden['db_ver']): ?>
                <div class="item">
                    <span class="label"><?= htmlspecialchars(strtoupper($warden['db_dist'])) ?></span>
                    <span class="value"><?= htmlspecialchars($warden['db_ver']) ?></span>
                </div>
                <?php endif; ?>
                <?php if ($warden['redis']): ?>
                <div class="item">
                    <span class="label">Redis</span>
                    <span class="value"><?= htmlspecialchars($warden['redis']) ?></span>
                </div>
                <?php endif; ?>
                <?php if ($warden['opensearch']): ?>
                <div class="item">
                    <span class="label">OpenSearch</span>
                    <span class="value"><?= htmlspecialchars($warden['opensearch']) ?></span>
                </div>
                <?php endif; ?>
                <?php if ($warden['rabbitmq']): ?>
                <div class="item">
                    <span class="label">RabbitMQ</span>
                    <span class="value"><?= htmlspecialchars($warden['rabbitmq']) ?></span>
                </div>
                <?php endif; ?>
                <?php if ($warden['node']): ?>
                <div class="item">
                    <span class="label">Node</span>
                    <span class="value"><?= htmlspecialchars($warden['node']) ?></span>
                </div>
                <?php endif; ?>
            </div>
            <?php
            $features = [];
            if ($warden['tls'])       $features[] = 'TLS';
            if ($warden['varnish'])   $features[] = 'Varnish';
            if ($warden['blackfire']) $features[] = 'Blackfire';
            if ($warden['splitdb'])   $features[] = 'Split DB';
            if ($warden['magepack'])  $features[] = 'Magepack';
            if ($warden['allure'])    $features[] = 'Allure';
            if ($warden['tunnel'])    $features[] = 'Tunnel';
            if ($features):
            ?>
                <p class="logs-footnote" style="margin-top: 12px;">
                    Enabled features:
                    <?php foreach ($features as $f): ?>
                        <span class="badge badge-ok" style="margin-right: 4px;"><?= htmlspecialchars($f) ?></span>
                    <?php endforeach; ?>
                </p>
            <?php endif; ?>
        </div>
    </details>
    <?php endif; ?>

    <details class="collapsible" id="engine" data-key="engine" open>
        <summary class="collapsible-summary">
            <h2>
                Docker engine
                <?php if (!isset($dockerInfo['error'])): ?>
                    <span class="section-stats">
                        <span class="badge badge-ok"><?= htmlspecialchars($dockerInfo['server_version']) ?></span>
                    </span>
                <?php endif; ?>
                <span class="lead">Host capacity and runtime configuration — <code>docker info</code>.</span>
            </h2>
            <span class="collapse-icon" aria-hidden="true">▾</span>
        </summary>
        <div class="collapsible-body">
            <?php if (isset($dockerInfo['error'])): ?>
                <div class="alert">⚠ <?= htmlspecialchars($dockerInfo['error']) ?></div>
            <?php else: ?>
                <div class="info-strip disk-strip">
                    <div class="item">
                        <span class="label">CPUs</span>
                        <span class="value"><?= (int)$dockerInfo['cpus'] ?> <span class="value-sub">cores</span></span>
                    </div>
                    <div class="item">
                        <span class="label">Memory</span>
                        <span class="value"><?= htmlspecialchars(formatBytes($dockerInfo['memory_total'])) ?> <span class="value-sub">total</span></span>
                    </div>
                    <div class="item">
                        <span class="label">Containers</span>
                        <span class="value"><?= (int)$dockerInfo['containers_running'] ?> / <?= (int)$dockerInfo['containers'] ?> <span class="value-sub">running</span></span>
                    </div>
                    <div class="item">
                        <span class="label">Images</span>
                        <span class="value"><?= (int)$dockerInfo['images'] ?> <span class="value-sub">total</span></span>
                    </div>
                    <div class="item">
                        <span class="label">Storage</span>
                        <span class="value"><?= htmlspecialchars($dockerInfo['storage_driver']) ?></span>
                    </div>
                    <div class="item">
                        <span class="label">Cgroup</span>
                        <span class="value"><?= htmlspecialchars($dockerInfo['cgroup_driver']) ?></span>
                    </div>
                </div>
                <p class="logs-footnote" style="margin-top: 12px;">
                    <code><?= htmlspecialchars($dockerInfo['name']) ?></code> · <?= htmlspecialchars($dockerInfo['os']) ?>
                    (<?= htmlspecialchars($dockerInfo['architecture']) ?>) · kernel <code><?= htmlspecialchars($dockerInfo['kernel']) ?></code>
                </p>
            <?php endif; ?>
        </div>
    </details>

    <section class="quick-jump">
        <a class="quick-jump-card" href="containers.php">
            <div class="quick-jump-meta">
                <span class="label">Containers</span>
                <span class="value"><?= count($rows) ?> total · <?= $running ?> running<?= $stopped > 0 ? ' · ' . $stopped . ' stopped' : '' ?></span>
            </div>
            <span class="quick-jump-arrow" aria-hidden="true">→</span>
        </a>
        <a class="quick-jump-card" href="activity.php">
            <div class="quick-jump-meta">
                <span class="label">Activity</span>
                <span class="value">Container lifecycle events</span>
            </div>
            <span class="quick-jump-arrow" aria-hidden="true">→</span>
        </a>
    </section>
</main>

<?php require __DIR__ . '/_footer.php'; ?>
<script>
(function () {
    var KEY_PREFIX = <?= json_encode(getProjectPrefix() . '-status:collapse:') ?>;
    var els = document.querySelectorAll('details.collapsible[data-key]');
    els.forEach(function (d) {
        var key = KEY_PREFIX + d.dataset.key;
        try {
            var stored = localStorage.getItem(key);
            if (stored === '0') d.open = false;
            if (stored === '1') d.open = true;
        } catch (e) {}
        d.addEventListener('toggle', function () {
            try { localStorage.setItem(key, d.open ? '1' : '0'); } catch (e) {}
        });
    });
    function openHashTarget() {
        if (!location.hash) return;
        var t = document.querySelector(location.hash);
        if (!t) return;
        var d = t.tagName === 'DETAILS' ? t : t.closest('details');
        if (d && !d.open) d.open = true;
    }
    window.addEventListener('hashchange', openHashTarget);
    openHashTarget();
})();
</script>
</body>
</html>
