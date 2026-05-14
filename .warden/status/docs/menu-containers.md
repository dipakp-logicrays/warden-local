# Containers

[← Back to README](../README.md) · [Pages index](pages.md)

**URL:** `/containers.php`
**File:** `<magento_root>/.warden/status/containers.php`
**Auto-refresh:** Every 10 seconds
**Active nav tab:** **Containers**

A live, refreshing table of every Docker container in the m248ci stack with memory
metrics, networking, and per-container drill-downs.

---

## What this page provides

A high-density operational view of the running stack. Use this page when you need to:

- See which containers are running, stopped, or unhealthy
- Read live memory usage to find the resource hog
- Get the internal IP for SSH/curl debugging from another container
- Click into a specific container's full inspect or logs

---

## Header

Top section heading reads: `Containers` with two badges:

- `N running` (green) — count of containers in the `running` state
- `N stopped` (muted) — only shown when there are stopped containers

Section subtitle: *"Every Docker container in the m248ci stack with live memory metrics.
Click View more for inspect data, See logs for tail/head output."*

---

## Table columns

| Column | What it shows | Source |
|---|---|---|
| **Name** | Container name (mono, **bold orange**) — sorted alphabetically | `Names[0]` from `/containers/json` |
| **State** | `running` / `exited` / `paused` / etc. with optional health suffix as a colored dot badge | `State` + parsed health from `Status` |
| **Uptime** | "10 minutes", "2 hours", etc. | parsed from `Status` text |
| **Memory** | Gradient meter bar showing `<used> / <limit>` | `/containers/{id}/stats?stream=false` |
| **IP Address** | Per-network IPv4. Multiple networks shown line-broken | `NetworkSettings.Networks[*].IPAddress` |
| **Status** | Raw Docker status string | `Status` |
| **Image** | Image tag (mono, muted) | `Image` |
| **Published Ports** | Comma-separated `host->container/proto` (mono, muted) | `Ports` |
| **Details** | `View more →` link to `/inspect.php?id=<short-id>` | — |
| **Logs** | `See logs →` link to `/logs.php?id=<short-id>` | — |

### Memory meter color coding

| Usage | Bar gradient |
|---|---|
| < 60% | Green (default) |
| 60% – 80% | Amber/orange |
| > 80% | Red |

Bars animate width changes with a 0.4s ease.

---

## Container filtering

The list is filtered to "project containers" — i.e. names matching the
`PROJECT_PREFIX` constant in `<magento_root>/.warden/status/lib.php`
(default `m248ci`) PLUS the `SHARED_CONTAINERS` list (Warden's shared services like
`traefik`, `dnsmasq`, `mailpit`, `phpmyadmin`, `tunnel`).

To customize the filter for another project, edit:
```php
const PROJECT_PREFIX = 'm248ci';      // change to your env name
const SHARED_CONTAINERS = [...];      // shared services without the prefix
```
in `<magento_root>/.warden/status/lib.php`. See
**[configuration.md](configuration.md)** for details.

---

## Row interactions

- **Hover row** → background tints soft accent orange
- **Click `View more →`** → navigate to `/inspect.php?id=<id>` for the full Docker
  inspect dump
- **Click `See logs →`** → navigate to `/logs.php?id=<id>` for the terminal-style log
  viewer

---

## Auto-refresh

The whole page reloads every 10 seconds via `<meta http-equiv="refresh" content="10">`.
The footer shows the last-refresh timestamp.

To pause auto-refresh temporarily, you can use the browser's "Stop" button or open the
page in DevTools' Sources panel and pause script execution.

---

## Empty / error states

| Condition | Message |
|---|---|
| Docker socket unavailable | Top-of-page alert: ⚠ Docker socket not available at /var/run/docker.sock |
| Docker API call fails | Top-of-page alert with HTTP status code |
| No containers found | "No matching containers found. Make sure the m248ci stack is up." |

If a runtime error occurs while building the table (e.g. parsing per-container stats),
the runtime error panel surfaces it at the top of `<main>` — see **[features.md](features.md#runtime-error-panel)**.

---

## Data sources

- `/containers/json?all=true` — the container list with name, state, image, ports
- `/containers/{id}/stats?stream=false&one-shot=true` — per-container CPU + memory stats,
  fetched in parallel via `curl_multi`

---

[← Status](menu-status.md) · [Activity →](menu-activity.md)
