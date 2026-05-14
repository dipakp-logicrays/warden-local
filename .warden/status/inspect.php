<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

$rawId = (string)($_GET['id'] ?? '');
$id    = preg_replace('/[^a-f0-9]/i', '', $rawId) ?? '';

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

$info = $row ? getContainerDetails($row['id']) : null;
$pageTitle = $row ? $row['name'] : 'Container not found';

/**
 * Walk the inspect payload and mask any value whose key looks sensitive.
 * Operates recursively but only on associative entries (env arrays come back as KEY=VALUE strings; we split those out first).
 */
function sanitizeInspect(mixed $value, string $parentKey = ''): mixed
{
    if (is_array($value)) {
        if ($parentKey === 'Env' && array_is_list($value)) {
            $out = [];
            foreach ($value as $line) {
                [$k, $v] = array_pad(explode('=', (string)$line, 2), 2, '');
                $out[] = $k . '=' . maskSensitiveEnv((string)$k, (string)$v);
            }
            return $out;
        }
        $out = [];
        foreach ($value as $k => $v) {
            $out[$k] = sanitizeInspect($v, (string)$k);
        }
        return $out;
    }
    if (is_string($value) && $parentKey !== '') {
        return maskSensitiveEnv($parentKey, $value);
    }
    return $value;
}

/**
 * Decide whether a top-level inspect value is "simple" enough to fit in half-width.
 * Scalars, empty arrays, and pure lists of scalars are simple; anything nested is complex.
 */
function isSimpleInspectValue(mixed $v): bool
{
    if ($v === null || is_scalar($v)) {
        return true;
    }
    if (!is_array($v)) {
        return true;
    }
    if ($v === []) {
        return true;
    }
    if (array_is_list($v)) {
        foreach ($v as $item) {
            if (!is_scalar($item) && $item !== null) {
                return false;
            }
        }
        return true;
    }
    return false;
}

/**
 * If $list is a non-empty indexed list whose elements are all associative arrays,
 * return the union of their keys (used as table headers). Otherwise return null.
 */
function homogeneousObjectListKeys(array $list): ?array
{
    if (empty($list) || !array_is_list($list)) {
        return null;
    }
    $keys = [];
    foreach ($list as $item) {
        if (!is_array($item) || array_is_list($item)) {
            return null;
        }
        foreach (array_keys($item) as $k) {
            $keys[$k] = true;
        }
    }
    return array_keys($keys);
}

/**
 * Recursively render any value from the Docker inspect payload as readable HTML.
 *  - scalars  → <code>value</code> (booleans → ok/mute badge, null/empty → em-dash)
 *  - assoc    → key/value table
 *  - list of homogeneous objects → real table with columns
 *  - list of scalars → comma-separated codes
 *  - list of mixed → nested cards keyed by index
 */
function renderInspect(mixed $value): string
{
    if ($value === null) {
        return '<span class="muted">—</span>';
    }
    if (is_bool($value)) {
        return $value
            ? '<span class="badge badge-ok">true</span>'
            : '<span class="badge badge-mute">false</span>';
    }
    if (is_scalar($value)) {
        $s = (string)$value;
        if ($s === '') {
            return '<span class="muted">—</span>';
        }
        return '<code class="inspect-scalar">' . nl2br(htmlspecialchars($s)) . '</code>';
    }
    if (!is_array($value)) {
        return htmlspecialchars((string)$value);
    }
    if ($value === []) {
        return '<span class="muted">empty</span>';
    }

    if (array_is_list($value)) {
        $allScalars = true;
        foreach ($value as $v) {
            if (!is_scalar($v) && $v !== null) {
                $allScalars = false;
                break;
            }
        }
        if ($allScalars) {
            $parts = [];
            foreach ($value as $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $parts[] = '<code class="inspect-scalar">' . htmlspecialchars((string)$v) . '</code>';
            }
            return $parts ? implode(' ', $parts) : '<span class="muted">empty</span>';
        }

        $cols = homogeneousObjectListKeys($value);
        if ($cols !== null) {
            $out = '<table class="inspect-table"><thead><tr>';
            foreach ($cols as $c) {
                $out .= '<th>' . htmlspecialchars((string)$c) . '</th>';
            }
            $out .= '</tr></thead><tbody>';
            foreach ($value as $row) {
                $out .= '<tr>';
                foreach ($cols as $c) {
                    $out .= '<td>' . renderInspect($row[$c] ?? null) . '</td>';
                }
                $out .= '</tr>';
            }
            $out .= '</tbody></table>';
            return $out;
        }

        $out = '<div class="inspect-list">';
        foreach ($value as $idx => $v) {
            $out .= '<div class="inspect-list-item">'
                  . '<div class="inspect-list-idx">[' . (int)$idx . ']</div>'
                  . '<div class="inspect-list-body">' . renderInspect($v) . '</div>'
                  . '</div>';
        }
        $out .= '</div>';
        return $out;
    }

    $out = '<table class="kv"><tbody>';
    foreach ($value as $k => $v) {
        $out .= '<tr><th>' . htmlspecialchars((string)$k) . '</th><td>' . renderInspect($v) . '</td></tr>';
    }
    $out .= '</tbody></table>';
    return $out;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?= htmlspecialchars($pageTitle) ?> · <?= htmlspecialchars(getProjectPrefix()) ?> Inspect</title>
    <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/styles.css') ?>">
</head>
<body>
<?php
$headerActive   = 'containers';
$headerBackLink = true;
$headerSubtitle = 'Container details' . ($row ? ' · ' . htmlspecialchars($row['name']) : '');
$headerStats    = '';
if ($row) {
    $headerStats = stateBadge($row['state'], $row['health'])
        . '<a class="logs-inspect-link" href="logs.php?id=' . htmlspecialchars(substr($row['id'], 0, 12)) . '">See logs →</a>';
}
$footerInfo = $row ? 'Container · <b>' . htmlspecialchars($row['name']) . '</b>' : '';
require __DIR__ . '/_header.php';
?>

<main>
<?php if (!$row): ?>
    <div class="alert">Container <code><?= htmlspecialchars($rawId) ?></code> was not found in the <?= htmlspecialchars(getProjectPrefix()) ?> stack.</div>
<?php elseif (!$info): ?>
    <div class="alert">Failed to inspect container <code><?= htmlspecialchars($row['name']) ?></code>. Docker socket may be unavailable.</div>
<?php else:
    $sanitized = sanitizeInspect($info);
?>
    <?php
    $statusVal     = strtolower((string)($info['State']['Status'] ?? '-'));
    $statusModeCls = $statusVal === 'running' ? 'mode-production' : ($statusVal === 'exited' || $statusVal === 'dead' ? 'mode-developer' : '');
    ?>
    <section class="project-overview">
        <div class="overview-card overview-card--primary">
            <span class="label">Name</span>
            <span class="value value--xl"><?= htmlspecialchars(ltrim($info['Name'] ?? '', '/')) ?></span>
        </div>
        <div class="overview-card">
            <span class="label">Container ID</span>
            <span class="value value--accent"><?= htmlspecialchars(substr($info['Id'] ?? '', 0, 12)) ?></span>
        </div>
        <div class="overview-card">
            <span class="label">Image</span>
            <span class="value value--image" title="<?= htmlspecialchars($info['Config']['Image'] ?? '-') ?>"><?= htmlspecialchars($info['Config']['Image'] ?? '-') ?></span>
        </div>
        <div class="overview-card">
            <span class="label">Status</span>
            <span class="value <?= $statusModeCls ?>"><?= htmlspecialchars($info['State']['Status'] ?? '-') ?></span>
        </div>
        <div class="overview-card">
            <span class="label">Created</span>
            <span class="value value--time"><?= htmlspecialchars(formatDockerTime($info['Created'] ?? null)) ?></span>
        </div>
        <div class="overview-card">
            <span class="label">Started</span>
            <span class="value value--time"><?= htmlspecialchars(formatDockerTime($info['State']['StartedAt'] ?? null)) ?></span>
        </div>
        <?php
        $restartCount = (int)($info['RestartCount'] ?? 0);
        $exitCode     = $info['State']['ExitCode']  ?? null;
        $memLimit     = (int)($info['HostConfig']['Memory'] ?? 0);
        $cpuShares    = (int)($info['HostConfig']['CpuShares'] ?? 0);
        ?>
        <div class="overview-card">
            <span class="label">Restart count</span>
            <span class="value <?= $restartCount > 0 ? 'value--accent' : '' ?>"><?= $restartCount ?></span>
        </div>
        <?php if ($exitCode !== null && (int)$exitCode !== 0): ?>
        <div class="overview-card">
            <span class="label">Last exit code</span>
            <span class="value" style="color: var(--bad-text);"><?= (int)$exitCode ?></span>
        </div>
        <?php endif; ?>
        <div class="overview-card">
            <span class="label">Memory limit</span>
            <span class="value value--time"><?= $memLimit > 0 ? htmlspecialchars(formatBytes($memLimit)) : 'unlimited' ?></span>
        </div>
        <div class="overview-card">
            <span class="label">CPU shares</span>
            <span class="value value--time"><?= $cpuShares > 0 ? $cpuShares : 'default' ?></span>
        </div>
    </section>

    <?php if (!empty($info['State']['Running'])):
        $top = getContainerTop($row['id']);
        $topTitles    = $top['titles']    ?? [];
        $topProcesses = $top['processes'] ?? [];
        $topErr       = $top['error']     ?? null;
    ?>
        <section>
            <h2>
                Processes
                <?php if (!$topErr): ?>
                    <span class="section-stats">
                        <span class="badge badge-ok"><?= count($topProcesses) ?> running</span>
                    </span>
                <?php endif; ?>
                <span class="lead">Live process list inside the container — equivalent to <code>docker top <?= htmlspecialchars(ltrim($info['Name'] ?? '', '/')) ?></code>.</span>
            </h2>
            <?php if ($topErr): ?>
                <div class="alert">⚠ <?= htmlspecialchars($topErr) ?></div>
            <?php elseif (empty($topProcesses)): ?>
                <div class="empty">No processes reported.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <?php foreach ($topTitles as $t): ?>
                                <th><?= htmlspecialchars((string)$t) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($topProcesses as $proc): ?>
                        <tr>
                            <?php foreach ($proc as $i => $cell):
                                $title = $topTitles[$i] ?? '';
                                $isCmd = in_array(strtoupper((string)$title), ['COMMAND', 'CMD'], true);
                                $cls   = $isCmd ? 'mono' : 'mono muted';
                            ?>
                                <td class="<?= $cls ?>"><?= htmlspecialchars((string)$cell) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section>
        <h2>Docker Inspect # <?= htmlspecialchars(ltrim($info['Name'] ?? '', '/')) ?><span class="lead">Every field returned by <code>/containers/{id}/json</code>. Sensitive env values are masked.</span></h2>
        <div class="inspect-grid">
            <?php foreach ($sanitized as $topKey => $topVal):
                $simple = isSimpleInspectValue($topVal);
            ?>
                <div class="card inspect-card<?= $simple ? '' : ' inspect-card-wide' ?>">
                    <h3><?= htmlspecialchars((string)$topKey) ?></h3>
                    <?= renderInspect($topVal) ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
</main>

<?php require __DIR__ . '/_footer.php'; ?>
</body>
</html>
