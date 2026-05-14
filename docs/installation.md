# Installation guide

Step-by-step setup for the Local PHP Playground on a fresh machine.
Total time ≈ 5–10 minutes (most of it Docker pulls on first run).

---

## Prerequisites

- [Warden](https://warden.dev) installed and on your `$PATH` — verify
  with `warden version`
- Docker running
- `git` installed
- `sudo` access (one-time, to edit `/etc/hosts`)

---

## Step 1 — Clone the repo

```bash
mkdir -p ~/warden-sites
cd ~/warden-sites
git clone https://github.com/dipakp-logicrays/warden-local.git local
cd local
```

The directory name (`local`) matters — it becomes Warden's project
name (`WARDEN_ENV_NAME=local`) and the container prefix
(`local-nginx-1`, `local-db-1`, …). If you clone into a differently
named directory, update `WARDEN_ENV_NAME` in `.env` to match.

---

## Step 2 — Create the directories git doesn't track

The repo intentionally ignores `src/` (except two starter files),
`dbdata/` entirely, and everything under `mailpitdata/` except the
`.gitkeep` placeholder (see `.gitignore`). After cloning, recreate
the runtime directories so Warden has somewhere to mount:

```bash
mkdir -p dbdata mailpitdata
touch mailpitdata/.gitkeep
```

- `dbdata/` — **must stay empty until first start.** MySQL refuses to
  initialize into a non-empty datadir, even a `.gitkeep` will block
  it. On `warden env up` MySQL will populate this with `ibdata1`,
  `mysql/`, `performance_schema/`, etc.
- `mailpitdata/.gitkeep` — keeps the empty `mailpitdata/` directory
  tracked in git. Mailpit will create `mailpit.db` here on first
  start; Mailpit doesn't mind the `.gitkeep` sitting next to it.

`src/` already exists in the clone with two reference files
(`phpinfo.php` and `php-scripts/test-mail.php`, `php-scripts/test-db.php`).

---

## Step 3 — Add hostnames to `/etc/hosts`

Warden's bundled dnsmasq usually resolves `*.test` automatically, but
adding explicit entries is the bulletproof way:

```bash
sudo tee -a /etc/hosts >/dev/null <<'EOF'

# Warden local playground
127.0.0.1 app.local.test local.test mailpit.local.test status.local.test traefik.local.test
EOF
```

Or open `/etc/hosts` in your editor and append this single line:

```
127.0.0.1 local.test mailpit.local.test status.local.test
```

---

## Step 4 — Start Warden's global services

```bash
warden svc up
```

Brings up traefik (TLS termination), dnsmasq, portainer, mailpit, and
phpMyAdmin globally on your machine. Safe to re-run; idempotent.

---

## Step 5 — Start this project's environment

```bash
warden env up
```

First run pulls `wardenenv/nginx`, `wardenenv/php-fpm:8.5`, and
`wardenenv/mysql:8.0` — give it a couple of minutes. Subsequent runs
are near-instant.

Confirm everything came up:

```bash
warden env ps
```

You should see `local-nginx-1`, `local-db-1`, `local-php-fpm-1`,
`local-mailpit-1`, `local-status-1`, and `local-portainer-1` all
running (some `(healthy)`).

---

## Step 6 — Trust the local TLS certificate

```bash
warden sign-certificate local.test
```

Adds a Warden-CA-signed cert for `*.local.test` to your system trust
store so the browser stops warning on HTTPS. **Fully restart the
browser** (not just the tab) after running this for the first time —
the trust store is only read at launch.

---

## You're done

| URL | What it serves |
|---|---|
| https://local.test | Directory listing of `src/` (click any `.php` to run it) |
| https://local.test/php-scripts/test-mail.php | Send a test email via Mailpit |
| https://local.test/php-scripts/test-db.php | Test the MySQL connection |
| https://mailpit.local.test | All email sent from PHP, captured |
| https://status.local.test | Container / volume / network dashboard |

---

## Common follow-ups

- **MySQL credentials, dump / import** → [`database.md`](database.md)
- **Something broken?** → [`troubleshooting.md`](troubleshooting.md)
- **Adding more databases / `[1044] Access denied`** →
  [`troubleshooting.md` §8](troubleshooting.md)

---

## Updating an existing installation

```bash
cd ~/warden-sites/local
git pull
warden env up -d           # apply any compose / env changes
warden env restart status  # if .warden/status/* changed
```

If `.env` was changed upstream (e.g. a new `WARDEN_*=0` flag), a full
`warden env down && warden env up` is safer than `up -d`.

---

## Tearing it down

```bash
warden env down               # stop + remove containers (dbdata/ + mailpitdata/ persist)
```

Want a truly clean slate?

```bash
warden env down
rm -rf dbdata mailpitdata/mailpit.db*
mkdir -p dbdata
touch mailpitdata/.gitkeep
warden env up
```

That re-initialises MySQL from scratch (you'll lose the broad GRANT
from the troubleshooting doc) and wipes Mailpit's inbox.
