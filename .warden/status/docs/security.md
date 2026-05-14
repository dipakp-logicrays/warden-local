# Security Notes

[← Back to README](../README.md)

The dashboard is a **local development tool**. It is not exposed to the public internet
and is not designed to be — but the design still follows least-privilege defaults so
that even local accidents are contained.

---

## Threat model

This dashboard is intended for use by the developer who **owns** the local Warden
environment, on a workstation that **owns** the Docker daemon. It is published on
`status.<TRAEFIK_DOMAIN>` inside Warden's local network and is not reachable from outside
your machine.

**In scope:**
- Preventing accidental destructive actions (e.g. an exploited XSS that could mutate
  containers)
- Avoiding leaking secrets (DB passwords, encryption keys) in plain HTML
- Preventing direct browser access to internal partials and config files

**Out of scope:**
- Network-level attackers (the Warden Traefik network is not exposed to the LAN)
- Multi-user access controls (single-developer tool, no auth layer)
- DoS protection (it's local)

---

## Read-only Docker socket

The Docker socket is mounted **read-only** in
`<magento_root>/.warden/warden-env.yml`:

```yaml
- /var/run/docker.sock:/var/run/docker.sock:ro
```

The dashboard has zero ability to:
- Start, stop, kill, restart, or pause a container
- Build or pull an image
- `docker exec` into a container
- Mutate networks or volumes

It can **only read** state. Even an attacker who somehow got code execution inside the
status container couldn't damage your stack via Docker.

---

## Read-only host file mounts

Every host file mounted into the container is read-only:

| File | Purpose | Mode |
|---|---|---|
| `/host/composer.lock` | Magento version | RO |
| `/host/app/etc/env.php` | MAGE_MODE, DB creds | RO |
| `/host/.env` | Warden env config | RO |
| `/host/.git` | Branch resolution | RO |

The dashboard cannot write back to any of these.

---

## Sensitive env masking

When `<magento_root>/.warden/status/inspect.php` renders a container's environment
variables, any key matching one of these patterns is masked:

- `*PASSWORD*`
- `*SECRET*`
- `*TOKEN*`
- `*AUTH*`
- `*KEY*` (case-insensitive, but excludes `KEYBOARD` and similar non-credential terms
  via a stricter regex)

The value is replaced with `••••••••` before render. The original value never reaches
the HTML output.

The masking is implemented in `<magento_root>/.warden/status/lib.php` →
`maskSensitiveEnv()`.

---

## .htaccess restrictions

`<magento_root>/.warden/status/.htaccess` blocks direct browser access to:

```
<FilesMatch "^(_header|_footer|lib)\.php$">
    Require all denied
</FilesMatch>

<FilesMatch "^\.">
    Require all denied
</FilesMatch>
```

This means:

- `/_header.php` → 403 Forbidden
- `/_footer.php` → 403 Forbidden
- `/lib.php` → 403 Forbidden
- `/.htaccess`, `/.env`, etc. → 403 Forbidden

These files are still includable from PHP (server-side); only direct HTTP access is
denied.

---

## Output escaping

Every variable rendered into HTML goes through `htmlspecialchars()`. This includes:

- Container names, image tags, status text
- Environment variable keys (values are masked first)
- File paths in the runtime error panel
- Network/volume names

The recursive inspect renderer in `lib.php` → `renderInspect()` always applies
`htmlspecialchars()` to scalar values. JSON content from the Docker API is
`json_decode()`'d into PHP arrays before rendering, so there's no unescaped HTML
injection from the API.

---

## No user input -> Docker API

The dashboard never sends user input to the Docker API beyond:
- Container IDs (validated against `listContainers()` results, then sanitized to hex
  characters via `preg_replace('/[^a-f0-9]/i', '', $rawId)`)
- Hardcoded API paths

URL query params (`tail`, `mode`, `range`, `filter`, `container`) are validated against
allowlists or numeric ranges before use.

---

## CSRF / authentication

There is **no authentication** on this dashboard. It assumes you trust whoever can
reach `status.<TRAEFIK_DOMAIN>` on your local machine.

If you need to share access (e.g. a CI agent or another developer's machine), put the
dashboard behind a real authentication proxy. **Do not expose it to the public
internet.**

---

## What the dashboard *cannot* see

- Other Docker daemons (only the one whose socket is mounted)
- Files outside the explicit host mounts (it can't read your home directory or other
  projects)
- Browser cookies for other domains (it has no JS, no cross-origin reads)
- Magento DB contents directly (only metadata via the MySQL probe — table count, uptime,
  threads)

---

## Reporting issues

Open an issue at <https://github.com/dipakp-logicrays/warden-status-dashboard/issues>.

---

[← Back to README](../README.md)
