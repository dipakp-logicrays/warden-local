# Configuration

[← Back to README](../README.md)

Every configurable knob in the dashboard. Most projects just need to change the
`PROJECT_PREFIX` and the external link URLs.

---

## Project prefix and shared containers

**File:** `<magento_root>/.warden/status/lib.php`

```php
const DOCKER_SOCKET      = '/var/run/docker.sock';
const DOCKER_API_VERSION = 'v1.43';
const PROJECT_PREFIX     = 'm248ci';                 // ← change this for other projects

const SHARED_CONTAINERS = [
    'traefik',
    'dnsmasq',
    'mailpit',
    'phpmyadmin',
    'tunnel',
];
```

| Constant | What it does |
|---|---|
| `DOCKER_SOCKET` | Path to the Docker socket inside the status container. Must match the volume mount in `warden-env.yml` |
| `DOCKER_API_VERSION` | Docker Engine API version. v1.43+ recommended |
| `PROJECT_PREFIX` | Container name prefix used to filter "project containers" from the noise. Default `m248ci` — change to your `WARDEN_ENV_NAME` for other projects |
| `SHARED_CONTAINERS` | List of Warden's shared global service names (which don't carry the project prefix) so they show up alongside project containers |

After editing, no rebuild needed — just refresh the browser. The status directory is
bind-mounted into the container, so PHP edits are picked up immediately.

---

## Header navigation links

**File:** `<magento_root>/.warden/status/_header.php`

### Internal nav tabs

```php
$navItems = [
    ['key' => 'home',       'label' => 'Status',     'href' => 'index.php'],
    ['key' => 'containers', 'label' => 'Containers', 'href' => 'containers.php'],
    ['key' => 'activity',   'label' => 'Activity',   'href' => 'activity.php'],
    ['key' => 'networks',   'label' => 'Networks',   'href' => 'networks.php'],
    ['key' => 'volumes',    'label' => 'Volumes',    'href' => 'volumes.php'],
    ['key' => 'images',     'label' => 'Images',     'href' => 'images.php'],
];
```

These shouldn't normally need editing. The `key` matches `$headerActive` set by each page
and controls which tab is highlighted.

### External links + Cell-Israel dropdown

```php
$externalLinks = [
    [
        'type'  => 'group',
        'label' => 'Cell-Israel',
        'items' => [
            ['label' => 'Frontend',    'href' => 'https://app.m248ci.test/'],
            ['label' => 'Admin login', 'href' => 'https://app.m248ci.test/admin/'],
        ],
    ],
    ['label' => 'Mailpit',    'href' => 'http://localhost:8025/'],
    ['label' => 'Portainer',  'href' => 'http://localhost:9000/'],
    ['label' => 'Traefik',    'href' => 'https://traefik.warden.test/'],
    ['label' => 'phpMyAdmin', 'href' => 'https://phpmyadmin.warden.test/'],
];
```

Two formats are supported:

#### Single link
```php
['label' => 'Mailpit', 'href' => 'http://localhost:8025/']
```

#### Dropdown group
```php
[
    'type'  => 'group',
    'label' => 'Cell-Israel',
    'items' => [
        ['label' => 'Frontend',    'href' => 'https://app.m248ci.test/'],
        ['label' => 'Admin login', 'href' => 'https://app.m248ci.test/admin/'],
    ],
],
```

The dropdown trigger itself is non-clickable — items only open on hover or keyboard
focus.

To customize for another project:
1. Replace `Cell-Israel` with your project's name
2. Update the Frontend / Admin URLs to your `app.<TRAEFIK_DOMAIN>` host
3. Change Traefik / phpMyAdmin URLs if you've customized those subdomains

---

## Apache configuration

**File:** `<magento_root>/.warden/status/Dockerfile`

```dockerfile
RUN sed -i 's|AllowOverride None|AllowOverride All|g' /etc/apache2/apache2.conf
```

Enables `.htaccess` overrides so `ErrorDocument 404 /404.php` works. If you replace this
Dockerfile, make sure to keep this line.

**File:** `<magento_root>/.warden/status/.htaccess`

```
ErrorDocument 404 /404.php

<FilesMatch "^(_header|_footer|lib)\.php$">
    Require all denied
</FilesMatch>

<FilesMatch "^\.">
    Require all denied
</FilesMatch>
```

Configures the 404 routing and blocks direct browser access to partials and dotfiles.

---

## Health probe targets

**File:** `<magento_root>/.warden/status/lib.php`

The health probes use **internal Docker hostnames** that Warden assigns. They're hardcoded
in the check functions:

| Check function | Internal host:port |
|---|---|
| `checkPhpFpm()` | `php-fpm:9000` |
| `checkOpenSearch()` | `opensearch:9200` |
| `checkMySQL()` | host from `<magento_root>/app/etc/env.php`, port `3306` |
| `checkRedis()` | `redis:6379` |
| `checkRabbitMQ()` | `rabbitmq:15672` (auth: `guest:guest`) |
| `checkMailpit()` | `mailpit:8025` |

If your Warden env uses different service names, edit those constants in the respective
check functions in `lib.php`.

---

## Auto-refresh interval

The home and containers pages use a meta tag for auto-refresh:

```html
<meta http-equiv="refresh" content="10">
```

To change the interval, edit the `content="10"` value in:
- `<magento_root>/.warden/status/index.php`
- `<magento_root>/.warden/status/containers.php`

Activity, networks, volumes, images, inspect, and logs pages do **not** auto-refresh —
those are manual refresh only.

---

## Logs page limits

**File:** `<magento_root>/.warden/status/lib.php` — `getContainerLogs()`

```php
$count = max(1, min($count, 10000));   // hard cap at 10000 lines
```

Increasing the cap can stress the Docker API on busy containers. Don't go above
`50000` unless you're prepared for slow loads.

The curl timeout for log fetches is also configured in the same function:
```php
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
```

---

## Styles & theme

**File:** `<magento_root>/.warden/status/styles.css`

Top of the file declares CSS custom properties (design tokens):

```css
:root {
    --bg: #ffffff;
    --bg-soft: #f8fafc;
    --panel: #ffffff;
    --text: #0f172a;
    --muted: #64748b;
    --border: #e2e8f0;
    --accent: #f16124;            /* ← brand orange */
    --accent-hover: #d9501c;
    --accent-soft: #fef1ea;
    --accent-text: #b84415;
    --ok: #10b981;
    --warn: #d9501c;
    --bad: #e11d48;
    --ease: cubic-bezier(0.4, 0, 0.2, 1);
    /* ... */
}
```

To re-skin to a different brand color:
1. Change `--accent`, `--accent-hover`, `--accent-soft`, `--accent-text` to your palette
2. The gradient logo, hover states, badges, and buttons all reference these tokens

---

[← Back to README](../README.md)
