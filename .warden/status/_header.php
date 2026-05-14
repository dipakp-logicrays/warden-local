<?php
/**
 * Shared sticky header. Each page sets these variables before requiring this file:
 *   $headerActive    'home' | 'containers' | 'activity'  default: '' (no tab highlighted)
 *   $headerBackLink  bool                 default: false  (show "← Back to status")
 *   $headerSubtitle  string (HTML allowed) default: ''     small text under brand
 *   $headerStats     string (HTML)        default: ''     right-side content (badges/links)
 *
 * All project-specific values (env name, domain, dropdown label) are read dynamically
 * from the Warden project's .env via the helpers in lib.php, so this file works
 * unchanged across Warden projects.
 */
declare(strict_types=1);

$headerActive   = $headerActive   ?? '';
$headerBackLink = $headerBackLink ?? false;
$headerSubtitle = $headerSubtitle ?? '';
$headerStats    = $headerStats    ?? '';

// Dynamic config from the Warden project's .env (with sensible fallbacks).
$envName       = getProjectPrefix();
$projectLabel  = getProjectLabel();
$traefikDomain = getTraefikDomain();
$appHost       = getAppHost();

// Per-Warden-project dropdown built from the env config so any project that adopts
// this dashboard gets the right URLs without code changes.
$navItems = [
    ['key' => 'home',       'label' => 'Status',     'href' => 'index.php'],
    ['key' => 'containers', 'label' => 'Containers', 'href' => 'containers.php'],
    ['key' => 'activity',   'label' => 'Activity',   'href' => 'activity.php'],
    ['key' => 'networks',   'label' => 'Networks',   'href' => 'networks.php'],
    ['key' => 'volumes',    'label' => 'Volumes',    'href' => 'volumes.php'],
    ['key' => 'images',     'label' => 'Images',     'href' => 'images.php'],
];

$externalLinks = [
    [
        'type'  => 'group',
        'label' => $projectLabel,
        'items' => [
            ['label' => 'Frontend', 'href' => 'https://' . $appHost . '/'],
        ],
    ],
    // Warden's shared global services live at fixed hostnames regardless of project.
    ['label' => 'Mailpit',    'href' => 'http://localhost:8025/'],
    ['label' => 'Portainer',  'href' => 'http://localhost:9000/'],
    ['label' => 'Traefik',    'href' => 'https://traefik.' . $traefikDomain . '/'],
    ['label' => 'phpMyAdmin', 'href' => 'https://phpmyadmin.warden.test/'],
];
?>
<div class="header-wrap is-sticky">
<header>
    <div class="header-brand">
        <?php if ($headerBackLink): ?>
            <a class="back-link" href="index.php">← Back to status</a>
        <?php endif; ?>
        <h1><a href="index.php"><span class="brand-accent"><?= htmlspecialchars($envName) ?></span></a><?php if ($headerSubtitle !== ''): ?><small><?= $headerSubtitle ?></small><?php endif ?></h1>
    </div>
    <nav class="header-nav" aria-label="Site sections">
        <?php foreach ($navItems as $item): ?>
            <a class="header-nav-item<?= $item['key'] === $headerActive ? ' is-active' : '' ?>"
               href="<?= htmlspecialchars($item['href']) ?>">
                <?= htmlspecialchars($item['label']) ?>
            </a>
        <?php endforeach; ?>
        <span class="nav-divider" aria-hidden="true"></span>
        <?php foreach ($externalLinks as $link): ?>
            <?php if (($link['type'] ?? '') === 'group'): ?>
                <div class="header-nav-group">
                    <button type="button" class="header-nav-item header-nav-trigger" aria-haspopup="menu" aria-expanded="false">
                        <?= htmlspecialchars($link['label']) ?>
                        <span class="nav-caret" aria-hidden="true">▾</span>
                    </button>
                    <div class="header-nav-dropdown" role="menu">
                        <?php foreach ($link['items'] as $item): ?>
                            <a class="header-nav-dropdown-item"
                               href="<?= htmlspecialchars($item['href']) ?>"
                               target="_blank" rel="noopener" role="menuitem">
                                <span><?= htmlspecialchars($item['label']) ?></span>
                                <span class="nav-ext" aria-hidden="true">↗</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <a class="header-nav-item header-nav-ext"
                   href="<?= htmlspecialchars($link['href']) ?>"
                   target="_blank" rel="noopener">
                    <?= htmlspecialchars($link['label']) ?> <span class="nav-ext">↗</span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <?php if ($headerStats !== ''): ?>
        <div class="stats">
            <?= $headerStats ?>
        </div>
    <?php endif; ?>
</header>
</div>
