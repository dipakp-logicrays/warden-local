<?php
declare(strict_types=1);

/**
 * Auto-discovering landing page for the playground.
 *
 * Walks the web root recursively (skipping itself and hidden files)
 * and lists every directory and file. PHP files get a "Run" link;
 * other files render with their size and type. No maintenance: drop
 * a new .php file anywhere under src/ and it appears here on next
 * page load.
 */

$root = __DIR__;
$self = basename(__FILE__);

/**
 * List the immediate children of $absPath (single level — no recursion).
 * Subdirectories show up as clickable folders; nginx's autoindex
 * (enabled in .warden/nginx/custom.conf) handles browsing into them.
 *
 * Returns a sorted list, directories first, both alphabetically:
 *   ['type' => 'dir'|'file', 'name' => '...', 'rel' => '...', 'size' => int, 'mtime' => int]
 */
function listRoot(string $absPath, string $skipSelf): array
{
    $entries = [];
    $items = @scandir($absPath);
    if ($items === false) {
        return $entries;
    }

    foreach ($items as $name) {
        if ($name === '.' || $name === '..') continue;
        if ($name[0] === '.') continue;             // hide dotfiles
        if ($name === $skipSelf) continue;          // hide this index.php itself

        $abs = $absPath . DIRECTORY_SEPARATOR . $name;

        if (is_dir($abs)) {
            $entries[] = [
                'type' => 'dir',
                'name' => $name,
                'rel'  => $name,
            ];
        } else {
            $entries[] = [
                'type'  => 'file',
                'name'  => $name,
                'rel'   => $name,
                'size'  => (int)@filesize($abs),
                'mtime' => (int)@filemtime($abs),
                'ext'   => strtolower(pathinfo($name, PATHINFO_EXTENSION)),
            ];
        }
    }

    usort($entries, function ($a, $b) {
        if ($a['type'] !== $b['type']) {
            return $a['type'] === 'dir' ? -1 : 1;
        }
        return strcasecmp($a['name'], $b['name']);
    });

    return $entries;
}

function formatBytes(int $n): string
{
    if ($n < 1024) return $n . ' B';
    $units = ['KB', 'MB', 'GB'];
    $v = $n / 1024;
    foreach ($units as $u) {
        if ($v < 1024) return number_format($v, $v < 10 ? 1 : 0) . ' ' . $u;
        $v /= 1024;
    }
    return number_format($v, 1) . ' TB';
}

function renderTree(array $entries): string
{
    if (!$entries) return '<p class="muted">empty</p>';

    $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $out = '<ul class="tree">';
    foreach ($entries as $e) {
        if ($e['type'] === 'dir') {
            $out .= '<li class="dir">';
            $out .= '<a class="dir-link" href="' . $h($e['rel']) . '/">'
                  . '<span class="icon">📁</span> ' . $h($e['name']) . '/'
                  . '</a>';
            $out .= '</li>';
        } else {
            $isPhp = $e['ext'] === 'php';
            $out .= '<li class="file ' . ($isPhp ? 'is-php' : '') . '">';
            $out .= '<a class="file-link" href="' . $h($e['rel']) . '">'
                  . '<span class="icon">' . ($isPhp ? '⚡' : '📄') . '</span>'
                  . '<span class="name">' . $h($e['name']) . '</span>'
                  . '</a>';
            $out .= '<span class="meta">'
                  . formatBytes($e['size']) . ' · '
                  . date('Y-m-d H:i', $e['mtime'])
                  . '</span>';
            $out .= '</li>';
        }
    }
    $out .= '</ul>';
    return $out;
}

$tree = listRoot($root, $self);
$h    = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>local · PHP playground</title>
    <style>
        :root {
            --bg: #f9fafb;
            --card: #fff;
            --border: #e5e7eb;
            --text: #1f2937;
            --muted: #6b7280;
            --accent: #2563eb;
            --accent-soft: #eff6ff;
            --php: #4f46e5;
        }
        * { box-sizing: border-box; }
        body { font: 14px/1.55 system-ui, -apple-system, sans-serif; background: var(--bg); color: var(--text); margin: 0; padding: 2rem 1rem; }
        .wrap { max-width: 760px; margin: 0 auto; }

        header { margin-bottom: 1.5rem; }
        h1 { margin: 0 0 0.25rem; font-size: 1.5rem; }
        header p { margin: 0; color: var(--muted); }

        .stats { display: flex; gap: 0.5rem; flex-wrap: wrap; margin-top: 0.75rem; }
        .stats .chip { background: var(--card); border: 1px solid var(--border); border-radius: 999px; padding: 0.2rem 0.75rem; font-size: 12px; color: var(--muted); }
        .stats .chip strong { color: var(--text); font-weight: 600; }

        .links { margin: 0 0 1.5rem; display: flex; gap: 0.5rem; flex-wrap: wrap; }
        .links a { text-decoration: none; color: var(--accent); border: 1px solid var(--border); background: var(--card); padding: 0.35rem 0.7rem; border-radius: 6px; font-size: 13px; }
        .links a:hover { background: var(--accent-soft); border-color: var(--accent); }

        .card { background: var(--card); border: 1px solid var(--border); border-radius: 8px; padding: 1rem 1.25rem; }
        .card h2 { margin: 0 0 0.75rem; font-size: 1rem; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; }

        ul.tree { list-style: none; padding-left: 1.1rem; margin: 0; border-left: 1px dashed var(--border); }
        ul.tree:first-of-type { padding-left: 0; border-left: 0; }
        ul.tree li { padding: 0.25rem 0; display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap; }
        ul.tree li.dir { display: block; }
        ul.tree li.dir > .dir-link { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.25rem 0; font-weight: 600; color: var(--text); text-decoration: none; }
        ul.tree li.dir > .dir-link:hover { color: var(--accent); }
        ul.tree li.dir > ul.tree { margin-top: 0.1rem; }

        a.file-link { display: inline-flex; align-items: center; gap: 0.4rem; text-decoration: none; color: var(--text); padding: 0.15rem 0.4rem; border-radius: 4px; }
        a.file-link:hover { background: var(--accent-soft); color: var(--accent); }
        .file.is-php a.file-link { color: var(--php); }
        .file.is-php a.file-link .name { font-weight: 600; }
        .icon { font-size: 1rem; line-height: 1; }
        .meta { color: var(--muted); font-size: 12px; font-family: ui-monospace, monospace; }
        .muted { color: var(--muted); font-style: italic; }
    </style>
</head>
<body>
<div class="wrap">

<header>
    <h1>local · PHP playground</h1>
    <p>Auto-listing of <code><?= $h($root) ?></code> — drop any file in <code>src/</code> and it appears here.</p>
    <div class="stats">
        <span class="chip">PHP <strong><?= PHP_VERSION ?></strong></span>
        <span class="chip">Host <strong><?= $h($_SERVER['HTTP_HOST'] ?? 'local.test') ?></strong></span>
        <span class="chip">Server time <strong><?= date('H:i:s') ?></strong></span>
    </div>
</header>

<nav class="links">
    <a href="https://mailpit.local.test/" target="_blank" rel="noopener">Mailpit ↗</a>
    <a href="https://status.local.test/" target="_blank" rel="noopener">Status ↗</a>
    <a href="https://phpmyadmin.warden.test/" target="_blank" rel="noopener">phpMyAdmin ↗</a>
</nav>

<div class="card">
    <h2>Files in src/</h2>
    <?= renderTree($tree) ?>
</div>

</div>
</body>
</html>
