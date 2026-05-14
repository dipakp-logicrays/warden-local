# Installation Guide

[← Back to README](../README.md)

This guide walks you through installing the Warden Services Status Dashboard end-to-end.
All paths shown use the `<magento_root>/<relative-path>` convention.

For this project, `<magento_root>` is `/home/logicrays/warden-sites/ci` — so e.g.
`<magento_root>/.warden/status` resolves to `/home/logicrays/warden-sites/ci/.warden/status`.

> 🔧 **Zero code edits required.** Every project-specific value (env name, domain,
> dashboard label, frontend / admin URLs) is read dynamically from
> `<magento_root>/.env`. Drop the dashboard into any Warden-based project and it
> picks up that project's identity automatically.

---

## Prerequisites

- Warden installed and configured
- A Magento 2 project where Warden is already running (`warden env ps` lists running containers)
- Docker Engine 20+ (for `/system/df` and modern API calls)
- `git` available on the host

---

## Step 1 — Clone the dashboard source

The dashboard lives in the GitHub repository
[`dipakp-logicrays/warden-status-dashboard`](https://github.com/dipakp-logicrays/warden-status-dashboard).
Clone it directly into `<magento_root>/.warden/status/`.

### Option A — HTTPS clone (no SSH key required)

```
cd /home/logicrays/warden-sites/ci/.warden
git clone https://github.com/dipakp-logicrays/warden-status-dashboard.git status
```

### Option B — SSH clone (requires an SSH key registered on GitHub)

```
cd /home/logicrays/warden-sites/ci/.warden
git clone git@github.com:dipakp-logicrays/warden-status-dashboard.git status
```

After cloning, the dashboard source must be at:

```
<magento_root>/.warden/status/
```

Example absolute path for this project:
```
/home/logicrays/warden-sites/ci/.warden/status/
```

If your `<magento_root>/.warden/` directory doesn't yet exist, create it first:

```
mkdir -p /home/logicrays/warden-sites/ci/.warden
```

### Pulling future updates

```
cd /home/logicrays/warden-sites/ci/.warden/status
git pull
```

PHP/CSS edits don't need a container restart — `<magento_root>/.warden/status` is
bind-mounted into the container, so a browser refresh picks up the changes immediately.
Only Dockerfile changes require a rebuild (see Step 4).

### Verify the clone

Your directory should contain:

```
<magento_root>/.warden/status/
├── 404.php
├── Dockerfile
├── README.md
├── _footer.php
├── _header.php
├── activity.php
├── containers.php
├── docs/
│   ├── architecture.md
│   ├── configuration.md
│   ├── features.md
│   ├── installation.md
│   ├── menu-activity.md
│   ├── menu-containers.md
│   ├── menu-images.md
│   ├── menu-networks.md
│   ├── menu-status.md
│   ├── menu-volumes.md
│   ├── pages.md
│   ├── security.md
│   └── troubleshooting.md
├── images.php
├── index.php
├── inspect.php
├── lib.php
├── logs.php
├── networks.php
├── styles.css
├── volumes.php
└── .htaccess
```

---

## Step 2 — Add the status service to your Warden compose override

Open (or create):

```
<magento_root>/.warden/warden-env.yml
```

Example absolute path:
```
/home/logicrays/warden-sites/ci/.warden/warden-env.yml
```

Add the following service block under the top-level `services:` key:

```yaml
services:
  status:
    build:
      context: ./.warden/status
      dockerfile: Dockerfile
    volumes:
      - /var/run/docker.sock:/var/run/docker.sock:ro
      - ./.warden/status:/var/www/html:cached
      - ./composer.lock:/host/composer.lock:ro
      - ./app/etc/env.php:/host/app/etc/env.php:ro
      - ./.env:/host/.env:ro
      - ./.git:/host/.git:ro
    labels:
      - traefik.enable=true
      - traefik.http.routers.${WARDEN_ENV_NAME}-status.tls=true
      - traefik.http.routers.${WARDEN_ENV_NAME}-status.rule=Host(`status.${TRAEFIK_DOMAIN}`)
      - traefik.http.services.${WARDEN_ENV_NAME}-status.loadbalancer.server.port=80
    restart: ${WARDEN_RESTART_POLICY:-always}
```

### What each volume mount does

| Mount | Why it's needed |
|---|---|
| `/var/run/docker.sock:/var/run/docker.sock:ro` | Read-only Docker socket so the dashboard can query the engine for containers, networks, volumes, images, events, stats, and logs |
| `./.warden/status:/var/www/html:cached` | Mounts the source tree so PHP edits show up without rebuilding the image |
| `./composer.lock:/host/composer.lock:ro` | Used to read the Magento Open Source / Adobe Commerce version |
| `./app/etc/env.php:/host/app/etc/env.php:ro` | Used by the MySQL health probe (DB credentials) and to surface MAGE_MODE on the dashboard |
| `./.env:/host/.env:ro` | Powers the **Warden environment** card on the home page (env type, domain, PHP/DB/Redis versions, feature flags) |
| `./.git:/host/.git:ro` | Used to resolve and display the current Git branch in the project overview |

### What the labels do

Traefik routes `https://status.${TRAEFIK_DOMAIN}/` (e.g. `https://status.m248ci.test/`)
to this container's port 80. TLS is auto-provisioned through Warden's local CA, so the
URL works in your browser as long as you've run `warden install` once on this machine.

---

## Step 3 — Customize for your project (optional)

The dashboard reads everything it shows from your `<magento_root>/.env` file —
no PHP edits required. Most values come from variables Warden already manages
(`WARDEN_ENV_NAME`, `TRAEFIK_DOMAIN`, `TRAEFIK_SUBDOMAIN`); one is dashboard-specific.

| `.env` variable | Used for | Default if unset | Example |
|---|---|---|---|
| `WARDEN_ENV_NAME` | Header brand, page titles, footer "Served by", localStorage key, project-container filter | `warden` | `m248ci` |
| `TRAEFIK_DOMAIN` | Frontend / admin URLs in the header dropdown, dashboard hostname (`status.<domain>`) | `warden.test` | `m248ci.test` |
| `TRAEFIK_SUBDOMAIN` | Subdomain piece of the frontend / admin URLs | `app` | `app` (→ `app.m248ci.test`) |
| `STATUS_DASHBOARD_LABEL` ⭐ | Friendly project label shown on the right-side dropdown in the header | falls back to `WARDEN_ENV_NAME` | `Cell-Israel` |

⭐ = added by this dashboard; the rest are standard Warden variables.

### Add the optional dashboard label

Open `<magento_root>/.env` and append:

```
# Status dashboard label - shown in the header dropdown.
# Defaults to WARDEN_ENV_NAME if unset.
STATUS_DASHBOARD_LABEL=My-Project
```

### What the dashboard infers from these values

For an example `.env` containing:
```
WARDEN_ENV_NAME=m248ci
TRAEFIK_DOMAIN=m248ci.test
TRAEFIK_SUBDOMAIN=app
STATUS_DASHBOARD_LABEL=Cell-Israel
```

The dashboard renders:
- **Header brand:** `m248ci` (orange, top-left)
- **Header dropdown label:** `Cell-Israel` → expands to `Frontend` (`https://app.m248ci.test/`) and `Admin` (`https://app.m248ci.test/admin/`)
- **Page titles:** `Containers · m248ci · Warden Status`, etc.
- **Project-container filter:** containers whose name starts with `m248ci-`
- **Project-volume filter:** volumes whose name starts with `m248ci_`
- **Footer "Served by":** `m248ci-status`
- **Dashboard URL:** `https://status.m248ci.test/`

No PHP file references any of these values directly — they're all resolved at request time.

---

## Step 4 — Bring up the stack

Make sure Warden's shared services are up first (Traefik, dnsmasq, mailpit, tunnel,
Portainer):

```
warden svc up
```

Then, from your `<magento_root>` (project root), build and start the new status
service.

> Replace `/home/logicrays/warden-sites/ci` below with **your own project root** —
> the directory that contains `app/etc/env.php` and `.warden/`.

**First-time setup** (build the image, then start it):

```
cd <magento_root>
warden env build status
warden env up -d status
```

For this project that is:
```
cd /home/logicrays/warden-sites/ci
warden env build status
warden env up -d status
```

**Subsequent starts** (no rebuild needed unless you edited the Dockerfile):

```
warden env up -d status
```

**After editing `<magento_root>/.warden/status/Dockerfile`** — rebuild and recreate:

```
warden env build status
warden env up -d --force-recreate status
```

> ℹ️ Editing PHP / CSS / docs inside `<magento_root>/.warden/status/` does **not**
> require any rebuild — those files are bind-mounted into the container, so a
> browser refresh picks them up immediately.

---

## Step 5 — DNS resolution + TLS trust (one-time per workstation)

The dashboard is reached at `https://status.<TRAEFIK_DOMAIN>/` (e.g.
`https://status.m248ci.test/`). For that URL to work cleanly in your browser, two things
must be true:

1. The hostname must resolve to your machine
2. The browser must trust Warden's local TLS root certificate

### 5a. DNS — `*.test` resolution

Warden's `dnsmasq` (part of the shared services brought up by `warden svc up`) resolves
`*.test` domains to `127.0.0.1` automatically — provided your OS uses Warden's resolver.

#### Verify it works

```
ping -c 1 status.m248ci.test
```

If you get a successful ping or `Reply from 127.0.0.1`, **you're done with DNS** — skip
to 5b.

#### If it doesn't resolve

You can either configure your system to use Warden's resolver (preferred, works for all
`*.test` hosts), or add a manual `/etc/hosts` entry per host (quick fix).

##### Option A — Manual /etc/hosts entry (quick, per-host)

```
echo "127.0.0.1  status.m248ci.test app.m248ci.test m248ci.test" | sudo tee -a /etc/hosts
```

Verify:
```
cat /etc/hosts | grep m248ci
```

You should see your new line at the bottom.

To remove later, edit `/etc/hosts` and delete the lines, or:
```
sudo sed -i '/m248ci\.test/d' /etc/hosts
```

##### Option B — Configure systemd-resolved to use Warden's resolver (Linux, preferred)

On Ubuntu / Debian / Fedora using systemd-resolved:

```
sudo mkdir -p /etc/systemd/resolved.conf.d
sudo tee /etc/systemd/resolved.conf.d/warden.conf <<'EOF'
[Resolve]
DNS=127.0.0.1
Domains=~test
EOF
sudo systemctl restart systemd-resolved
```

This tells your system: "for any `*.test` host, query the resolver at 127.0.0.1
(Warden's dnsmasq)".

##### Option C — macOS resolver file

```
sudo mkdir -p /etc/resolver
sudo tee /etc/resolver/test <<'EOF'
nameserver 127.0.0.1
EOF
```

macOS automatically picks up `/etc/resolver/<tld>` files.

### 5b. Trust the Warden TLS root certificate

```
warden install
```

This generates and installs Warden's root certificate into your system trust store. It's
a **one-time** operation per workstation.

#### Verify

After running `warden install`, open `https://status.m248ci.test/` in your browser. You
should see a green padlock with no warnings.

#### Browser-specific notes

| Browser | Notes |
|---|---|
| **Chrome / Edge / Brave** | Picks up the system trust store automatically. Restart the browser if it's already open. |
| **Safari** | Picks up the macOS Keychain automatically. |
| **Firefox** | Uses its own trust store. You may need to manually import the cert: see below. |

#### Firefox manual import (if needed)

1. Locate the cert: `~/.warden/ssl/rootca/certs/ca.cert.pem`
2. Open Firefox → `about:preferences#privacy` → scroll to **Certificates** → **View Certificates**
3. Switch to the **Authorities** tab → **Import**
4. Pick `ca.cert.pem` and check **Trust this CA to identify websites**
5. Restart Firefox

#### Per-host TLS certificate

When you bring up the status service for the first time, Warden auto-generates a TLS
certificate for `status.m248ci.test` signed by its root CA. The Traefik labels in your
`warden-env.yml` (which you added in Step 2) tell Traefik to serve this hostname with
that certificate.

You don't need to install per-host certificates separately — the root CA trust covers
all `status.m248ci.test`, `app.m248ci.test`, etc.

---

## Step 6 — Visit the dashboard

The dashboard URL is **always** built from the `TRAEFIK_DOMAIN` value in your
`<magento_root>/.env` file:

```
https://status.<TRAEFIK_DOMAIN>/
```

### Find your URL

Run this from your project root:

```
grep '^TRAEFIK_DOMAIN=' <magento_root>/.env
```

Whatever value comes back, prefix it with `status.` and `https://`.

| `TRAEFIK_DOMAIN` in `.env` | Your dashboard URL |
|---|---|
| `m248ci.test` | `https://status.m248ci.test/` |
| `acme-store.test` | `https://status.acme-store.test/` |
| `client-x.test` | `https://status.client-x.test/` |
| `warden.test` *(default if unset)* | `https://status.warden.test/` |

> 🛈 **For this project:** `TRAEFIK_DOMAIN=m248ci.test`, so the dashboard is at
> <https://status.m248ci.test/>. **For your project, the URL will be different —
> always derive it from your own `.env`, not from the examples in this guide.**

### Tip: print your URL right from the terminal

```
echo "https://status.$(grep '^TRAEFIK_DOMAIN=' <magento_root>/.env | cut -d= -f2)/"
```

---

## Commands reference

All commands assume your shell's working directory is `<magento_root>` —
i.e. `/home/logicrays/warden-sites/ci` for this project.

### One-time setup

```
# Trust the Warden root cert (first time on this machine only)
warden install

# Bring up Warden's shared services (Traefik, dnsmasq, mailpit, tunnel, Portainer)
warden svc up
```

### Bring up the project, including the status service

```
# First time — build the image, then start the container
warden env build status
warden env up -d status

# Subsequent starts (no rebuild)
warden env up -d status

# After editing the Dockerfile — rebuild and recreate
warden env build status
warden env up -d --force-recreate status

# Bring up the entire stack at once
warden env up -d
```

### After editing volume mounts in warden-env.yml

A change to volumes requires a **container recreate** — Compose can't apply mount changes
to a running container.

```
warden env up -d --force-recreate status
```

### After editing files in the status directory

`<magento_root>/.warden/status/` is bind-mounted into the container, so PHP and CSS edits
take effect immediately on the next browser refresh. **No restart needed.**

### Other useful commands

```
# Check the status of all containers
warden env ps

# Stop the status service
warden env stop status

# Tail the status container's Apache logs
warden env logs -f status

# Open a shell inside the status container
warden env exec status bash

# Bring everything down (stops containers, keeps volumes)
warden env down

# Restart only the status service
warden env restart status

# Rebuild the image from scratch (after a Dockerfile change)
warden env build --no-cache status
warden env up -d --force-recreate status
```

---

## Verifying the install

After `warden env build status && warden env up -d status`, run:

```
warden env ps | grep status
```

You should see something like:

```
<WARDEN_ENV_NAME>-status-1   ...   Up X seconds   80/tcp
```

For this project that resolves to `m248ci-status-1`. On your project the prefix
will be your own `WARDEN_ENV_NAME` (e.g. `acme-store-status-1`).

Then open `https://status.<TRAEFIK_DOMAIN>/` (for this project: <https://status.m248ci.test/>) — you should see:

- **Header**: `<WARDEN_ENV_NAME>` brand on the left (orange), nav tabs in the center, the
  `<STATUS_DASHBOARD_LABEL>` dropdown on the right with `Frontend` and `Admin` items
  pointing at `https://<TRAEFIK_SUBDOMAIN>.<TRAEFIK_DOMAIN>/` and `/admin/`
- **Project overview**: 5 cards (Warden env / Magento / Mode / PHP / Git branch)
- **Warden environment** section (only shown if `<magento_root>/.env` is mounted)
- **Service health**: 6 service rows with green badges
- **Docker engine** section with CPU/memory totals
- **Docker disk usage** strip
- **Footer** with stack pills (running / stopped) and `Docker · Compose · API · OS`
  version tags

If any of these are missing, check **[docs/troubleshooting.md](troubleshooting.md)**.

### Customization checklist

After the install, double-check the dashboard reflects your project's identity:

- [ ] Header brand matches `WARDEN_ENV_NAME`
- [ ] Right-side dropdown label matches `STATUS_DASHBOARD_LABEL` (or `WARDEN_ENV_NAME` if you didn't set it)
- [ ] `Frontend` link in dropdown opens `https://<TRAEFIK_SUBDOMAIN>.<TRAEFIK_DOMAIN>/`
- [ ] `Admin` link opens the same host with `/admin/` appended
- [ ] Footer shows `Served by <env>-status`

If any of these show `warden` (the default) instead of your project value, your
container probably can't read `<magento_root>/.env` — confirm the
`./.env:/host/.env:ro` volume mount from Step 2 and recreate the container with
`warden env up -d --force-recreate status`.

---

[← Back to README](../README.md)
