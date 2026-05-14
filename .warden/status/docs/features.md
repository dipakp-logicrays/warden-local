# Features

[← Back to README](../README.md)

Comprehensive feature list. For a per-page reference, see **[pages.md](pages.md)**.

---

## Header navigation (sticky)

A frosted-glass sticky header that follows you on every page:

- **Logo**: `m248**ci**` (the `ci` is gradient orange) — clicks to home
- **Internal tabs**: Status · Containers · Activity · Networks · Volumes · Images
  - Active tab gets a soft accent background and an underline
- **Cell-Israel ▾ dropdown** (non-clickable trigger, opens on hover):
  - Frontend → `https://app.<TRAEFIK_DOMAIN>/`
  - Admin login → `https://app.<TRAEFIK_DOMAIN>/admin/`
- **External links**: Mailpit ↗ · Portainer ↗ · Traefik ↗ · phpMyAdmin ↗
  - Open in new tabs
  - The `↗` arrow icon highlights orange on hover
- **Backdrop blur** — `backdrop-filter: saturate(180%) blur(10px)` so the header reads
  cleanly even with content scrolling under it
- **Mobile responsive** — below 980px the nav wraps to a second row

---

## Footer (full-width)

Pinned at the bottom of every page, full edge-to-edge background:

- Left: `Served by m248ci-status · Read-only Docker socket · Local dev only`
- Stack pills:
  - **Live running counter** — pulsing green dot animation (`@keyframes pulse-ok`)
  - **Stopped counter** (only shown when there are stopped containers)
  - **Page-specific info** — auto-refresh time on home/containers, event count on activity, container name on inspect/logs
- Right: 4 version pill tags
  - `DOCKER 29.x`, `COMPOSE 5.x`, `API v1.54`, `OS linux/amd64`
  - Docker comes from `/version`, Compose from a container label
- Centered orange accent line at the very top edge

---

## Project overview cards (home)

5 stat cards in a horizontal grid:

| Card | Source | Special styling |
|---|---|---|
| Warden env | `WARDEN_ENV_NAME` | **Primary** — orange gradient background, larger 22px value |
| Magento | `<magento_root>/composer.lock` (magento/product-community-edition version) | Value in accent orange |
| Mode | `<magento_root>/app/etc/env.php` (`MAGE_MODE`) | Colored dot — orange (developer) or green (production) |
| PHP | `PHP_VERSION` runtime constant | — |
| Git branch | `<magento_root>/.git/HEAD` | `⎇` icon + smaller font (branches are long) |

Cards have hover states (lift, shadow, accent left-edge bar). Below 1100px the grid
collapses to auto-fit responsive columns.

---

## Warden environment card (home, collapsible)

Reads `<magento_root>/.env` and surfaces:

- `WARDEN_ENV_TYPE` (e.g. `magento2`)
- `TRAEFIK_DOMAIN`
- `PHP_VERSION`
- `MARIADB_VERSION` / `MYSQL_VERSION` (whichever is set)
- `REDIS_VERSION`
- `OPENSEARCH_VERSION` / `ELASTICSEARCH_VERSION`
- `RABBITMQ_VERSION`
- `NODE_VERSION`

And a row of feature pills built from the boolean flags in `.env`:

- TLS · Varnish · Blackfire · Split DB · Magepack · Allure · Tunnel

Only the features that are enabled are shown. The card auto-hides if `<magento_root>/.env`
is missing or unreadable.

---

## Docker engine card (home, collapsible)

Calls `/info` on the Docker daemon. Shows in a horizontal stat strip:

- **CPUs** (cores)
- **Memory** total
- **Containers** running / total
- **Images** count
- **Storage driver** (overlay2, etc.)
- **Cgroup driver** (systemd / cgroupfs)

Plus a footnote line with `Hostname · OS · Architecture · Kernel`.

Top-right badge shows the engine version (`29.4.2`).

---

## Service health (home, collapsible)

Stacked list of 6 service probes. Each row shows: name · internal endpoint · detail · status badge.

| Service | How probed |
|---|---|
| **PHP-FPM** | TCP connect to `php-fpm:9000` + send `FCGI_GET_VALUES` (FastCGI handshake) and verify response type 10 |
| **OpenSearch** | HTTP GET `http://opensearch:9200/_cluster/health` — green/yellow/red |
| **MySQL** | `mysqli_real_connect` using credentials from `<magento_root>/app/etc/env.php` + `Threads_connected`, `Uptime`, table count |
| **Redis** | Raw RESP `PING` over TCP + `INFO server`, `INFO memory`, `INFO clients` parsing |
| **RabbitMQ** | HTTP GET `http://rabbitmq:15672/api/overview` (basic auth `guest:guest`) |
| **Mailpit** | HTTP GET `http://mailpit:8025/api/v1/info` for message + DB-size counts |

Hover state: row lifts 1px, border darkens, subtle shadow.

---

## Containers page

Auto-refreshes every 10 seconds. Live table with columns:

- **Name** (mono, accent orange, bold) — sorted alphabetically
- **State** badge (running / exited / paused, with optional health suffix)
- **Uptime** (e.g. "10 minutes")
- **Memory** — gradient meter bar + `<used> / <limit>` text. Bar color shifts amber/red at 60%/80%
- **IP Address** — per-network, line-broken
- **Status** (raw Docker status text)
- **Image** (mono, muted)
- **Published Ports** (mono, muted)
- **Details** → `inspect.php?id=<short-id>` link
- **Logs** → `logs.php?id=<short-id>` link

Row hover tints with soft accent orange.

---

## Activity feed (events)

Event-stream view from `/events?since=N&until=now&filters=container`.

### Window selector
- 15m / 1h / 6h / 24h / 7d
- Default: 24h

### Filter modes (segmented control)
- **Lifecycle** — only `start`, `stop`, `kill`, `die`, `restart`, `pause`, `unpause`,
  `destroy`, `rename`, `oom`, plus all `health_status:*` transitions
- **All** — everything Docker emits, with chatty rows (top, exec_*) rendered at 65%
  opacity so lifecycle events still stand out

### Container dropdown (dynamic)
- Auto-populated from `listContainers()`
- Each option prefixed with `●` (running) or `○` (stopped)
- Auto-submits on change

### Empty state
When no events match, a helpful explanation is shown: e.g.
*"No lifecycle events in the last 24h, but Docker emitted 254 chatty events
(healthchecks, polls). [Switch to All →]"*

### Each event row
Time-ago · action badge (color-coded) · container name · optional exit code pill ·
`inspect →` link.

---

## Inspect page (per-container)

### Overview cards (top)
8+ cards in a responsive grid:
- Name (primary, larger)
- Container ID (12-char short)
- Image (auto-wrapping for long tags)
- Status (mode-colored dot)
- Created / Started timestamps
- **Restart count** (orange when > 0)
- **Last exit code** (only shown when non-zero, colored red)
- Memory limit / CPU shares

### Header actions
Right side of header has the state badge plus a **See logs →** soft-orange pill button
that takes you to the per-container log viewer.

### Processes section (only for running containers)
Live `docker top <container>` output:
- Auto-renders columns from the `Titles` array Docker returns
- Standard ps headers: UID, PID, PPID, C, STIME, TTY, TIME, CMD

### Docker Inspect section
Recursive renderer dumps the entire `/containers/{id}/json` payload:
- **Scalars** → inline `<code>` (booleans → green `true` / muted `false` badge)
- **Empty / null** → em-dash placeholder
- **Lists of scalars** → space-separated codes
- **Lists of homogeneous objects** → real HTML tables with auto-detected column headers
- **Lists of mixed values** → indexed `[0]` / `[1]` / `[2]` cards
- **Associative maps** → key/value tables (left column bold)

Top-level keys (Id, Created, Path, Args, State, HostConfig, NetworkSettings, Mounts,
Config, etc.) each render as a card. **Simple values** (strings, empty arrays) get
half-width cards; **complex values** (nested objects, lists) span the full row.

### Sensitive env masking
Env entries whose key matches `*PASSWORD*`, `*SECRET*`, `*TOKEN*`, `*AUTH*`, or `*KEY*`
are replaced with `••••••••` before render.

---

## Logs page (per-container)

Terminal-style log viewer.

### Mode tabs
- **↓ Tail** — last N lines (Docker's native `tail=N`)
- **↑ Head** — first N lines (Docker has no native head; we fetch all and slice)

### Lines selector
- Quick buttons: 100 / 200 / 500 / 1000 / 2000
- Custom input: number field (1 ≤ N ≤ 10000) with `Apply` button — HTML5 + server-side
  validation. Out-of-range values get clamped with a warning banner explaining what was
  clamped.

### Viewer
- Dark `#0b1220` background, mono font
- Each line shows: timestamp · `out`/`err` stream tag · message
- **stderr** entire line tinted red
- Hover row: subtle accent orange tint
- Custom scrollbars
- Auto-scroll: bottom in tail mode, top in head mode
- Footnote: `<N> lines · stderr in red · oldest first / newest last`

---

## Networks page

One card per project network. Each card has:

- **Name** (mono, accent orange) + short network ID (12-char)
- Driver / scope / `internal` badges (top-right)
- IPAM line: `Subnet <code>` · `Gateway <code>`
- Sub-table of attached containers: name · IPv4 · MAC · `inspect →` link

Networks with no project containers (e.g. shared bridge) are filtered out.

---

## Volumes page

Table of all named volumes. Project volumes sorted first, then by size desc.

Columns: Name · Driver · Size · Refs · Mountpoint · Scope.

Badges:
- **Project** (green) vs **other** (muted)
- **N in use** (green) vs **unused** (orange) per ref count

Footnote shows total / project / unused counts and hints at `docker volume prune` when
unused volumes exist.

---

## Images page

Table of all images sorted by size desc. Columns: Repository:Tag · Image ID · Size ·
Containers · Created.

Badges:
- **N in use** (green) vs **unused** (muted)
- **dangling** count in section header (warns if any)

Footnote suggests `docker image prune` when dangling images are present.

---

## Collapsible sections

The home page sections (Warden environment, Docker engine, Service health, Disk usage)
use native HTML5 `<details>`/`<summary>`. Each has:

- Custom chevron icon (rotates on toggle)
- Soft accent background pill on hover
- **State persistence** in `localStorage` (key prefix `m248ci-status:collapse:`) so
  collapse state survives the 10-second auto-refresh
- Auto-expand when the URL hash points at the section (anchor links)

---

## Runtime error panel

Captures and displays in a single top-of-`<main>` panel:

- **PHP errors** — notices, warnings, deprecations, recoverable errors
- **PHP exceptions** — uncaught throwables (class · file · line)
- **Fatal errors** — via `register_shutdown_function`
- **Docker API failures** — every `dockerApi()` call records the failing endpoint
- **Warden config issues** — e.g. `.env` unreadable

The panel shows for each entry:
- Type tag (color-coded: red for fatal/error/exception; orange for warning/docker/warden;
  gray for notice/deprecated)
- Message (full)
- File:line of origin
- Optional endpoint code (for Docker errors)

Auto-injects via `ob_start()` callback into `<main>` — pages don't need to opt in.
**Healthy pages don't render the panel at all** — it's invisible when there are no
issues.

Try/catch wrappers are in place around: `dockerApi`, `getContainerStats`,
`getContainerLogs`, `getRecentDockerEvents`, `parseDockerLogStream`, `readMagentoEnv`,
`readWardenEnv`, `checkPhpFpm`, `checkRedis`, `checkMySQL`.

---

## Themed 404 page

Apache `ErrorDocument 404 /404.php` (configured via `<magento_root>/.warden/status/.htaccess`).

The page shows:
- Massive gradient `404` (orange → amber → coral)
- "Page not found" heading
- The attempted URL in a red soft pill (extracted from `$_SERVER['REDIRECT_URL']`)
- Three primary action buttons: Back to Status / View Containers / View Activity
- Quick-jump line: Networks · Volumes · Images

Same shared header and footer as the rest of the site, so the brand and nav stay
consistent.

---

## Theme

- **Brand color**: `#F16124` (orange)
- **Aesthetic**: MageSmith-inspired, light theme by default
- Soft pill backgrounds for badges and stats
- All transitions use `cubic-bezier(0.4, 0, 0.2, 1)` (`--ease` variable)
- Smooth hover lifts on tiles, cards, table rows, header nav items
- Pulsing green dot on the live-running counter
- Gradient meter bars (memory usage)
- Smooth-scroll for anchor links with `scroll-margin-top: 96px` to compensate for the
  sticky header

---

[← Back to README](../README.md)
