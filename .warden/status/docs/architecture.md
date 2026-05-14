# Architecture

[← Back to README](../README.md)

How the dashboard is structured, what data flows where, and which Docker API endpoints
each feature uses.

---

## High-level diagram

```
┌────────────────────────────────────────────────────────────────┐
│  Browser                                                        │
│  https://status.<TRAEFIK_DOMAIN>/                              │
└──────────────────────┬─────────────────────────────────────────┘
                       │ HTTPS (Traefik route, local CA)
                       ▼
┌────────────────────────────────────────────────────────────────┐
│  m248ci-status-1   (php:8.4-apache-bookworm)                   │
│  ┌──────────────────────────────────────────────────────────┐  │
│  │ index.php / containers.php / activity.php / inspect.php  │  │
│  │ logs.php / networks.php / volumes.php / images.php       │  │
│  │ 404.php   (each page is one PHP file at the docroot)     │  │
│  │                                                           │  │
│  │   require lib.php       → Docker API helpers             │  │
│  │   require _header.php   → shared sticky header           │  │
│  │   require _footer.php   → shared full-width footer       │  │
│  │                                                           │  │
│  │   <link styles.css>     → single shared stylesheet       │  │
│  └──────────────────────────────────────────────────────────┘  │
│           │                          │                          │
│           ▼                          ▼                          │
│  ┌────────────────────┐   ┌────────────────────────────────┐   │
│  │ /var/run/          │   │ /host/.env                     │   │
│  │   docker.sock (ro) │   │ /host/app/etc/env.php (ro)     │   │
│  │                    │   │ /host/composer.lock    (ro)    │   │
│  │                    │   │ /host/.git/HEAD        (ro)    │   │
│  └────────┬───────────┘   └────────────────────────────────┘   │
└───────────┼────────────────────────────────────────────────────┘
            │ Docker Engine API v1.43
            ▼
┌────────────────────────────────────────────────────────────────┐
│  Docker daemon                                                  │
│  • /containers/json    /containers/{id}/json                    │
│  • /containers/{id}/stats  /containers/{id}/logs                │
│  • /containers/{id}/top                                         │
│  • /events  /networks  /volumes  /images/json                   │
│  • /system/df  /info  /version                                  │
└────────────────────────────────────────────────────────────────┘
```

---

## Container layer

Single PHP-Apache container (`php:8.4-apache-bookworm`) running with `mysqli` enabled.

### Volumes mounted into the container

| Volume | Purpose | Permissions |
|---|---|---|
| `/var/run/docker.sock:/var/run/docker.sock:ro` | Read-only Docker socket | RO |
| `./.warden/status:/var/www/html:cached` | Source tree (PHP, CSS) | RW (cached) |
| `./composer.lock:/host/composer.lock:ro` | Magento version | RO |
| `./app/etc/env.php:/host/app/etc/env.php:ro` | MAGE_MODE + DB creds | RO |
| `./.env:/host/.env:ro` | Warden env config | RO |
| `./.git:/host/.git:ro` | Branch resolution | RO |

The container runs as `www-data` (UID 1000 / GID 1000 — remapped in the Dockerfile to
match the host user). This lets Apache read host-mounted files that have mode 660.

### Apache configuration

- `DocumentRoot` is `/var/www/html`
- `AllowOverride All` enabled (set via Dockerfile) so `.htaccess` works
- `ErrorDocument 404 /404.php` is set in `<magento_root>/.warden/status/.htaccess`
- Direct browser access to `_header.php`, `_footer.php`, `lib.php`, and dotfiles is
  blocked via `.htaccess`

---

## Application layer

### Page lifecycle

1. Apache routes the request to a PHP file (e.g. `index.php`)
2. `require lib.php` — loads helpers and registers error handlers
3. `lib.php` calls `statusInitErrorHandling()` which:
   - Registers `set_error_handler`, `set_exception_handler`,
     `register_shutdown_function`
   - Starts an output buffer with a callback that injects the runtime errors panel into
     `<main>` if any errors were captured
4. The page calls Docker API helpers (`listContainers`, `getDockerInfo`, etc.) to fetch
   data
5. `require _header.php` — emits the sticky nav
6. Page-specific markup renders content
7. `require _footer.php` — emits the full-width footer (which itself calls
   `getDockerVersion`, `getComposeVersion`, and `listContainers` to fill version pills
   and stack stats)
8. Output buffer flushes, callback runs, error panel injected if needed

### Static caching

`listContainers()` uses a function-static cache so subsequent calls within the same
request are free. This keeps the footer's "running count" call from re-hitting the
Docker API after the page already fetched the list.

### Error infrastructure

See **[features.md → Runtime error panel](features.md#runtime-error-panel)** and the
`StatusErrorBag` class in `<magento_root>/.warden/status/lib.php`.

Try/catch wrappers are applied to the riskiest operations:
- All Docker API curl calls (`dockerApi`, `getContainerStats`, `getContainerLogs`,
  `getRecentDockerEvents`)
- File reads (`readMagentoEnv`, `readWardenEnv`)
- Binary parsing (`parseDockerLogStream`, `parseStats`)
- Network probes (`checkPhpFpm`, `checkRedis`, `checkMySQL`)

Each catch logs to `StatusErrorBag` with class, file, line, and a context hint.

---

## Docker API endpoints used

| Endpoint | Page(s) | Purpose |
|---|---|---|
| `/version` | footer | Engine version, API version, OS/arch |
| `/info` | home | Daemon-wide stats (CPU/RAM/storage) |
| `/system/df` | home (disk usage), volumes | Image/container/volume sizes |
| `/containers/json?all=true` | home, containers, activity (dropdown) | Container list with metadata |
| `/containers/{id}/json` | inspect | Full inspect data |
| `/containers/{id}/stats?stream=false` | containers | Live CPU + memory (per-container, parallel) |
| `/containers/{id}/logs?stdout=true&stderr=true&timestamps=true&tail=N` | logs | Multiplexed log stream |
| `/containers/{id}/top` | inspect | Running processes inside container |
| `/events?since=<unix>&until=<unix>&filters={"type":["container"]}` | activity | Container lifecycle events |
| `/networks` + `/networks/{id}` | networks | List + per-network inspect |
| `/images/json?all=false` | images | Image list with size |

All requests go through `dockerApi(string $path)` which:
- Validates the socket exists
- Adds the API version prefix (`v1.43`)
- Configures a 5-second curl timeout
- JSON-decodes the response
- Adds errors to `StatusErrorBag` on failure

---

## Front-end

- **Single shared stylesheet**: `<magento_root>/.warden/status/styles.css` (~1500 lines)
- **CSS custom properties** drive the theme — change `--accent` to re-skin
- **No JS framework** — only small inline scripts:
  - Collapsible sections persist state in `localStorage`
  - Anchor links auto-expand the target collapsible
  - Logs viewer scrolls to top (head mode) / bottom (tail mode) on load
  - Custom-tail input form auto-submits on enter

---

## Auto-refresh model

| Page | Refresh |
|---|---|
| `/` | meta refresh every 10s |
| `/containers.php` | meta refresh every 10s |
| `/activity.php`, `/networks.php`, `/volumes.php`, `/images.php`, `/inspect.php`, `/logs.php` | manual refresh button only |

Auto-refresh resets scroll position, so it's not used on pages where the user might be
scrolling through a long list.

---

[← Back to README](../README.md)
