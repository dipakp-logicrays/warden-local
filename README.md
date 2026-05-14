# Local PHP Playground — Warden

A batteries-included PHP / MySQL sandbox you can clone and run in
under ten minutes. Drop any `.php` file into `src/`, open it in your
browser at `https://local.test/`, and it runs — no framework, no
build step, no install scripts to write.

Built on [Warden](https://warden.dev), which wraps Docker Compose
with TLS termination, `*.test` DNS, and a curated stack of service
containers. This repo is a stripped-down `wordpress`-type Warden
environment retrofitted as a generic PHP/MySQL playground.

## Why this exists

You want to:

- Try out a PHP snippet without scaffolding a real framework
- Reproduce a bug from a coworker's code in a clean environment
- Teach PHP / MySQL without making someone set up LAMP locally
- Keep a scratch directory for one-off scripts separate from your
  main projects

…but you don't want to install PHP / Composer / MySQL / Mailpit on
your host machine, write a Docker Compose file from scratch, or
re-derive HTTPS + hosts + ports every time you start a new repo.

This project gives you all of the above with `git clone && setup`.

## Features

- **PHP 8.5** with Composer pre-installed; opcache off so edits show
  up live
- **MySQL 8.0** persisted to `dbdata/` on the host, with a first-boot
  GRANT that lets the `wordpress` user touch any database you create
- **HTTPS out of the box** at `https://local.test/` and any
  `*.local.test` subdomain, via Warden's Traefik
- **Mailpit** catches every email PHP sends — no real SMTP, no inbox
  to clean, web UI at `https://mailpit.local.test/`
- **Auto-discovering landing page** at the project root listing
  every file you drop into `src/` — zero maintenance
- **Status dashboard** at `https://status.local.test/` for live
  container / volume / network health
- **`warden db dump | import`** thin wrappers around `mysqldump` for
  any database (default or custom)
- **Two reference scripts** (`test-mail.php`, `test-db.php`) prove
  the whole stack works end-to-end immediately after install
- **Bloat-free defaults** — Redis, OpenSearch, RabbitMQ, Varnish,
  Blackfire all disabled (re-enable any one via a single `.env` flag)
- **Comprehensive docs** — full installation walkthrough, database
  cookbook, and every troubleshooting issue we hit getting here

## Specs at a glance

| | |
|---|---|
| Web root | `src/` → served at `https://local.test/` |
| PHP | 8.5 (FPM) |
| MySQL | 8.0 |
| TLS | Auto-signed `*.local.test` cert |
| Extras | Mailpit, Portainer, Status dashboard, phpMyAdmin (global) |

## Not the right fit if you…

- need a managed framework (Laravel, Symfony, Magento, etc.) — use
  that framework's own dev environment or Warden's `laravel` /
  `symfony` / `magento2` env types instead
- are deploying to production — this is dev-only and has no security
  hardening
- want zero Docker — this absolutely requires Docker running

---

## Screenshots

**Auto-discovering landing page** — the project root lists every
file you've dropped into `src/`, with one-click run for PHP files.

![Landing page](screenshots/landing-page-app.local.test.jpg)

**Status dashboard** at `https://status.local.test/` — live
container health, service checks, disk usage, all auto-refreshing.

![Status dashboard](screenshots/Warden-Status.jpg)

More screenshots — Mailpit, phpMyAdmin, Traefik, Portainer, and every
Status sub-page (Containers, Networks, Volumes, Images, Activity,
container Inspect / Logs) — live in **[`screenshots/`](screenshots/)**.

---

## Install

```bash
mkdir -p ~/warden-sites && cd ~/warden-sites
git clone https://github.com/dipakp-logicrays/warden-local.git local
cd local
```

Then follow the 6-step setup in **[`docs/installation.md`](docs/installation.md)**
(create runtime directories → `/etc/hosts` entry → `warden svc up` →
`warden env up` → `warden sign-certificate local.test`).

Once it's running:

| URL | What it serves |
|---|---|
| https://local.test | Directory listing of `src/` (click any `.php` to run it) |
| https://local.test/php-scripts/test-mail.php | Send a test email via Mailpit |
| https://local.test/php-scripts/test-db.php | Test the MySQL connection |
| https://mailpit.local.test | All email sent from PHP, captured |
| https://status.local.test | Container / volume / network dashboard |

---

## Daily use

Drop a file into `src/`:

```bash
echo '<?php phpinfo();' > src/info.php
```

Visit https://local.test → click `info.php`. Subdirectories are
auto-listed too (e.g. `src/scripts/foo.php` →
`https://local.test/scripts/foo.php`).

### Database

Default credentials (set by the Warden `wordpress` env type):

```
host=db  port=3306  user=wordpress  pass=wordpress  database=wordpress
root password: wordpress
```

Verify in the browser: **https://local.test/php-scripts/test-db.php**

Full reference — connection snippets, `warden db connect`,
**dump / import (default and custom databases)**, granting access to
new databases — lives in **[`docs/database.md`](docs/database.md)**.

### Useful commands

```bash
warden shell             # bash into the php-fpm container
warden db connect        # mysql client, already authenticated
warden env stop          # stop containers, keep data
warden env start         # start them back up
warden env down          # stop + remove containers (dbdata/ persists)
warden env logs -f nginx # tail nginx logs
warden env restart nginx # apply nginx config edits
```

---

## What's customized vs. a stock Warden wordpress env

This project is a Warden `wordpress`-type environment retrofitted as
a generic PHP playground. Three files do the work:

1. **`.env`** — `WARDEN_ENV_TYPE=wordpress` (not `local`).
   The `local` type only declares the project network and provides
   no services, so `warden env up` would fail with
   `service "nginx" has neither an image nor a build context
   specified`. The `wordpress` type gives us `nginx + php-fpm + db`
   out of the box. Env name stays `local`; domain stays `local.test`.

2. **`.warden/warden-env.yml`** — forces
   `NGINX_TEMPLATE=generic.conf` on the nginx service so it serves
   `/var/www/html/src` directly with no WordPress-specific rewrites
   (no `/wp-admin/` routing, no `index.php` fallback magic). Also
   comments out three status-panel volume mounts
   (`composer.lock`, `app/etc/env.php`, `.git`) that point at
   non-existent Magento files — Docker would otherwise silently
   create them as empty directories and break the status panel.

3. **`.warden/nginx/custom.conf`** — adds `autoindex on;` so
   visiting `https://local.test/` (and any subdir without an
   `index.php`) renders a clickable file listing instead of a 403.

---

## File layout

```
.
├── .env                     # Warden env config (env name, domain, php version)
├── .gitignore
├── README.md
├── .warden/
│   ├── warden-env.yml       # Compose overrides (nginx template, status mounts)
│   ├── nginx/custom.conf    # autoindex on; client_max_body_size 100M;
│   ├── php/zz-config.ini    # PHP timezone, limits, mailpit sendmail
│   ├── php/10-opcache.ini   # opcache off (PHP 8.5 ships no opcache.so)
│   ├── php-fpm/www.conf     # FPM pool config
│   └── status/              # Status dashboard source
├── dbdata/                  # MySQL data files (host-mounted, persistent)
├── mailpitdata/             # Mailpit DB (host-mounted, persistent)
└── src/                     # ← your PHP files go here
```

---

## Troubleshooting

Quick five-bullet first-pass (cert error, `local.test` not resolving,
"service has no image", 403 directory listing, PHP edits not picking
up) plus a full bootstrap log with root-cause walkthroughs for every
issue we hit getting this stack online —
**[`docs/troubleshooting.md`](docs/troubleshooting.md)**.
