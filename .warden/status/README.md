# Warden Services Status Dashboard

**Last Updated:** 2026-05-01
**Designed for:** Warden + Magento 2 (any project)
**URL pattern:** `https://status.<TRAEFIK_DOMAIN>/` — e.g. `https://status.m248ci.test/` for this project

> 🔧 **Drop-in for any Warden project.** All project-specific values — env name,
> domain, dashboard label, frontend / admin URLs — are read at runtime from your
> `<magento_root>/.env`. No PHP edits required to use the dashboard in another
> project; just clone, mount, and bring it up.

> All paths in this documentation use the convention `<magento_root>/<relative-path>`.
> For this project, `<magento_root>` is `/home/logicrays/warden-sites/ci` — so e.g.
> `<magento_root>/.warden/status` resolves to `/home/logicrays/warden-sites/ci/.warden/status`.
> **In your project, replace `<magento_root>` with your own project root.**

---

## Overview

A multi-page dashboard that gives you a complete operational view of a Warden Magento 2 stack:

- **Home** — Project overview, Warden environment, Service health, Docker engine info, Disk usage
- **Containers** — Live table of all project containers with memory meters, IP, image, ports
- **Activity** — Container lifecycle events feed with filterable window and per-container dropdown
- **Networks** — Docker networks with attached containers, subnets, gateways
- **Volumes** — Docker volumes with size, ref count, mountpoint
- **Images** — Docker images sorted by size, tags, in-use status, dangling flag
- **Inspect** — Per-container deep-dive (`docker inspect` + `docker top`)
- **Logs** — Per-container terminal-style log viewer (tail / head + custom line count)

Served by a small PHP-Apache container that mounts the Docker socket **read-only** and queries
the Docker Engine API. The home and containers pages auto-refresh every 10 seconds.

---

## Documentation

The detailed docs live in `<magento_root>/.warden/status/docs/`.

### Menu / page docs (one per nav tab)

| Page | Doc | What's inside |
|---|---|---|
| **Status** (home) | [docs/menu-status.md](docs/menu-status.md) | Project overview cards, Warden environment, Service health, Docker engine, Disk usage, Quick-jump cards |
| **Containers** | [docs/menu-containers.md](docs/menu-containers.md) | Live containers table — columns, memory meters, filtering, hover and click interactions |
| **Activity** | [docs/menu-activity.md](docs/menu-activity.md) | Events feed — window selector, Lifecycle/All filter, container dropdown, action color coding |
| **Networks** | [docs/menu-networks.md](docs/menu-networks.md) | Per-network cards — driver, scope, IPAM, attached containers |
| **Volumes** | [docs/menu-volumes.md](docs/menu-volumes.md) | Volumes table — sizes, ref counts, mountpoints, project flags |
| **Images** | [docs/menu-images.md](docs/menu-images.md) | Images table — sorted by size, tags, in-use status, dangling flag |

### Reference docs

| Doc | What's inside |
|---|---|
| [docs/installation.md](docs/installation.md) | **Start here.** Step-by-step setup, git clone (HTTPS + SSH), the exact `warden-env.yml` snippet, volume mount explanations, all `warden` commands you'll need |
| [docs/features.md](docs/features.md) | Complete feature list — header nav, dropdowns, footer, error panel, themed 404, collapsible sections, animations, etc. |
| [docs/pages.md](docs/pages.md) | Index linking to all menu docs + sub-pages (inspect, logs) and special pages (404) |
| [docs/configuration.md](docs/configuration.md) | The 4 `.env` variables that drive every project-specific value (`WARDEN_ENV_NAME`, `TRAEFIK_DOMAIN`, `TRAEFIK_SUBDOMAIN`, `STATUS_DASHBOARD_LABEL`) plus runtime knobs |
| [docs/architecture.md](docs/architecture.md) | Component diagram, data flow, Docker API endpoints used |
| [docs/security.md](docs/security.md) | Read-only mounts, env masking, htaccess restrictions, threat model |
| [docs/troubleshooting.md](docs/troubleshooting.md) | Common issues — missing socket, hidden Warden card, broken 404, runtime errors |

---

## Quick start

> Replace `<magento_root>` with **your own project root** (the directory that
> contains `app/etc/env.php` and `.warden/`). For this project that's
> `/home/logicrays/warden-sites/ci`.

```
cd <magento_root>
warden env build status
warden env up -d status
```

Then open `https://status.<TRAEFIK_DOMAIN>/` — the hostname is built from your
own `<magento_root>/.env`. Print yours with:

```
echo "https://status.$(grep '^TRAEFIK_DOMAIN=' <magento_root>/.env | cut -d= -f2)/"
```

| `TRAEFIK_DOMAIN` in `.env` | Your dashboard URL |
|---|---|
| `m248ci.test` *(this project)* | <https://status.m248ci.test/> |
| `acme-store.test` | `https://status.acme-store.test/` |
| `warden.test` *(default)* | `https://status.warden.test/` |

If this is a fresh install or you've never set up the status service before, follow
**[docs/installation.md](docs/installation.md)** end-to-end — it walks you through the
git clone, the `warden-env.yml` snippet, the required volume mounts, the
`STATUS_DASHBOARD_LABEL` variable, and the build/recreate commands.

---

## File reference

```
<magento_root>/.warden/status/
├── README.md              ← this file (overview + links)
├── docs/
│   ├── installation.md
│   ├── features.md
│   ├── pages.md                ← index linking to per-menu docs below
│   ├── menu-status.md
│   ├── menu-containers.md
│   ├── menu-activity.md
│   ├── menu-networks.md
│   ├── menu-volumes.md
│   ├── menu-images.md
│   ├── configuration.md
│   ├── architecture.md
│   ├── security.md
│   └── troubleshooting.md
├── Dockerfile
├── .htaccess
├── lib.php                ← Docker API helpers + error infrastructure
├── styles.css             ← single shared stylesheet
├── _header.php            ← shared sticky header partial
├── _footer.php            ← shared full-width footer partial
├── index.php              ← home dashboard
├── containers.php         ← containers table
├── activity.php           ← events feed
├── inspect.php            ← per-container inspect
├── logs.php               ← per-container logs
├── networks.php           ← networks browser
├── volumes.php            ← volumes browser
├── images.php             ← images browser
└── 404.php                ← themed not-found page
```

---

## Security note

The Docker socket is mounted **read-only** (`:ro`). The dashboard cannot start, stop,
build, exec into, or otherwise mutate containers — it only reads state. All host-mounted
project files (`composer.lock`, `app/etc/env.php`, `.env`, `.git`) are also read-only.

This dashboard is published on `status.<TRAEFIK_DOMAIN>` inside the Warden network and is
**not exposed to the internet**. Treat it as a local dev tool. See
**[docs/security.md](docs/security.md)** for the full threat model.
