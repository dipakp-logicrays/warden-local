# Status (Home dashboard)

[← Back to README](../README.md) · [Pages index](pages.md)

**URL:** `/`
**File:** `<magento_root>/.warden/status/index.php`
**Auto-refresh:** Every 10 seconds
**Active nav tab:** **Status**

The home dashboard. Gives you a single-screen, at-a-glance overview of the entire Warden
stack — project metadata, runtime versions, service health, host capacity, and storage
usage.

---

## What this page provides

A collection of small, focused panels designed for fast scanning. You should be able to
answer "is anything broken?" within 1–2 seconds of opening the page.

---

## Sections (top to bottom)

### 1. Project overview — 5 stat cards

| Card | Source | Notes |
|---|---|---|
| **Warden env** | `WARDEN_ENV_NAME` from `.env` | **Primary** card with orange gradient background |
| **Magento** | `magento/product-community-edition` version in `<magento_root>/composer.lock` | Value rendered in accent orange |
| **Mode** | `MAGE_MODE` from `<magento_root>/app/etc/env.php` | Colored dot — orange (developer) / green (production) |
| **PHP** | `PHP_VERSION` constant of the status container | — |
| **Git branch** | `<magento_root>/.git/HEAD` | `⎇` icon and slightly smaller text (branches are long) |

Hover any card → it lifts 2px with an orange left-edge accent bar fading in.

### 2. Warden environment (collapsible)

Reads `<magento_root>/.env` and surfaces the runtime knobs that define the stack:

- **Env type** — e.g. `magento2`
- **Domain** — `TRAEFIK_DOMAIN`
- **PHP** — `PHP_VERSION`
- **MariaDB / MySQL** — `MARIADB_VERSION` or `MYSQL_VERSION`
- **Redis** — `REDIS_VERSION`
- **OpenSearch** — `OPENSEARCH_VERSION` or `ELASTICSEARCH_VERSION`
- **RabbitMQ** — `RABBITMQ_VERSION`
- **Node** — `NODE_VERSION`

Plus a row of feature pills (only enabled features are shown):
**TLS** · **Varnish** · **Blackfire** · **Split DB** · **Magepack** · **Allure** · **Tunnel**

> **Important:** This section auto-hides if `<magento_root>/.env` is not mounted into
> the container. See **[installation.md](installation.md)** for the volume mount.

### 3. Service health (collapsible)

Stacked list of 6 live probes against the backing services:

| Service | Endpoint | What's checked |
|---|---|---|
| **PHP-FPM** | `php-fpm:9000` | TCP connect + real FastCGI handshake (`FCGI_GET_VALUES`) |
| **OpenSearch** | `opensearch:9200` | Cluster health (green / yellow / red) |
| **MySQL** | `db:3306` | mysqli connect + `Threads_connected` + `Uptime` + table count |
| **Redis** | `redis:6379` | Raw RESP `PING` + `INFO server/memory/clients` |
| **RabbitMQ** | `rabbitmq:15672` | Management API `/api/overview` |
| **Mailpit** | `mailpit:8025` | API info: message + unread + DB-size |

Each row shows: **service name** · endpoint (mono, faint) · detail text · status badge
(green/orange/red dot). Hover lifts the row 1px with a soft shadow.

### 4. Docker engine (collapsible)

Calls `/info` on the Docker daemon. Surfaces:

- **CPUs** — host CPU cores
- **Memory** — total host memory
- **Containers** — running / total
- **Images** — total count
- **Storage** driver (overlay2, etc.)
- **Cgroup** driver (systemd / cgroupfs)

Plus a footnote line: `<hostname> · <OS> (<architecture>) · kernel <kernel-version>`.

Top-right of the section title shows the engine version badge (e.g. `29.4.2`).

### 5. Docker disk usage (collapsible)

Horizontal stat strip showing where the daemon's disk is going:

- **Images** — total bytes + image count
- **Containers (writable)** — writable layer bytes + container count
- **Volumes** — total volume bytes + volume count
- **Build cache** — build cache bytes

Numbers are pre-formatted (KB / MB / GB / TB). The section auto-hides if `/system/df`
returns an error.

### 6. Quick-jump cards

Two large clickable cards at the bottom:

- **Containers** — count + running/stopped summary, links to `/containers.php`
- **Activity** — links to `/activity.php`

Each card has a hover lift, accent left-edge bar, and an arrow that moves right when you
hover.

---

## Collapsible state

Each collapsible section's open/closed state is persisted in `localStorage` under the
key `m248ci-status:collapse:<section-id>`. So if you collapse the Service health section,
it stays collapsed across the 10-second auto-refresh and across page reloads.

The chevron icon rotates 180° when the section is open.

---

## Data sources used

| What it reads | Where |
|---|---|
| `<magento_root>/.env` (Warden config) | mounted RO at `/host/.env` |
| `<magento_root>/composer.lock` (Magento version) | mounted RO at `/host/composer.lock` |
| `<magento_root>/app/etc/env.php` (mode + DB creds) | mounted RO at `/host/app/etc/env.php` |
| `<magento_root>/.git/HEAD` (branch) | mounted RO at `/host/.git/HEAD` |
| Docker daemon | `/var/run/docker.sock` (RO) |

---

[← Back to README](../README.md) · [Containers →](menu-containers.md)
