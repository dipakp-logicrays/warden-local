# Troubleshooting

[← Back to README](../README.md)

Common issues and how to fix them. If nothing here helps, check the **Runtime errors
panel** at the top of `<main>` — every captured error tells you the file and line of
origin.

---

## "Docker socket not available at /var/run/docker.sock"

The status container can't reach the Docker socket. Check:

```bash
ls -la /var/run/docker.sock
```

on the **host**, and verify the bind mount:

```bash
docker inspect m248ci-status-1 --format '{{range .Mounts}}{{println .Source "→" .Destination}}{{end}}'
```

You should see:
```
/var/run/docker.sock → /var/run/docker.sock
```

If missing, ensure your `<magento_root>/.warden/warden-env.yml` has:
```yaml
- /var/run/docker.sock:/var/run/docker.sock:ro
```

Then force-recreate the container:
```bash
warden env up -d --force-recreate status
```

---

## "Failed to connect to <service>" on Service Health

The dashboard probes services on their internal Docker hostnames (`opensearch`, `redis`,
`db`, `rabbitmq`, `mailpit`, `php-fpm`).

If the corresponding container isn't running, that probe will report `unreachable`. Check
the **Containers** page for the container's state. If it's stopped, bring it up:

```bash
warden env start <service>
```

If the container IS running but the probe says unreachable, the network might not have
populated yet. Wait 10 seconds for the auto-refresh, or hit reload.

---

## Warden environment section is hidden on home page

The home page only renders the **Warden environment** section if `<magento_root>/.env`
is readable inside the status container.

Check:
```bash
docker exec m248ci-status-1 ls -la /host/.env
```

If this errors, the `.env` mount is missing. Add it to your
`<magento_root>/.warden/warden-env.yml`:

```yaml
volumes:
  - ./.env:/host/.env:ro
```

Then:
```bash
warden env up -d --force-recreate status
```

---

## Custom 404 page doesn't appear (browser shows Apache default)

The `.htaccess` requires `AllowOverride All`. The provided Dockerfile enables this:

```dockerfile
RUN sed -i 's|AllowOverride None|AllowOverride All|g' /etc/apache2/apache2.conf
```

If you replaced the Dockerfile and removed this line, restore it and rebuild:

```bash
warden env build --no-cache status
warden env up -d --force-recreate status
```

---

## Runtime errors panel keeps appearing

The panel surfaces real PHP / Docker / Warden issues. Each entry shows the **type**,
**message**, and **file:line** of the problem.

If you see Docker errors:
- Check the failing endpoint shown in the panel (e.g. `/containers/json`)
- Probe it manually with curl from inside the container:
  ```bash
  docker exec m248ci-status-1 curl --unix-socket /var/run/docker.sock http://localhost/v1.43/containers/json | head
  ```

If you see PHP warnings about file reads:
- The mount may be missing or unreadable. See the **Warden environment** section above
  for an example fix.

If you see PHP fatal errors after editing the source:
- Run `php -l <magento_root>/.warden/status/<file>.php` to check syntax
- The file is bind-mounted — no rebuild needed after fixing

---

## Disk usage shows zero / "unavailable"

`/system/df` requires Docker engine 17.04+ and may take several seconds on busy daemons.

If it consistently fails:
- Check the runtime panel for the exact error
- Verify with: `docker system df`
- The dashboard will show the Docker error in the panel with the failing endpoint

---

## Container list is empty

Likely causes:
1. The `PROJECT_PREFIX` constant in `<magento_root>/.warden/status/lib.php` doesn't match
   your `WARDEN_ENV_NAME`. Default is `m248ci`. Edit the constant and refresh — no
   rebuild needed.
2. Containers aren't actually running. Run `warden env ps` to check.
3. The Docker socket is read-only (correct) but the API call is failing — check the
   runtime panel.

---

## Memory meter shows 0 / "-"

The memory meter requires per-container stats from `/containers/{id}/stats`. If the
container hasn't been running long enough to produce stats samples, the meter will be
empty.

Wait 5 seconds for the daemon to populate the stats and refresh the page.

---

## "Container not found" on inspect/logs

The container ID in the URL doesn't match anything in the current `listContainers()`
result. Common causes:
1. The container was removed since you opened the link
2. You typed an ID by hand and got it wrong
3. The container is on a different daemon (impossible with read-only socket bind)

Click `← Back to status` and pick a fresh container from the table.

---

## Logs page shows empty / no output

Possible reasons:
1. The container hasn't logged anything yet
2. The container uses a non-default log driver (json-file is required for
   `/containers/{id}/logs`)
3. You're in **head** mode on a container with very few log lines

Try:
- Switch to **tail** mode with a high count (e.g. 2000)
- Verify with `docker logs <container>` from the host — that should show the same
  output

---

## "Compose 5.x" shown but you have an older Compose

The footer reads the Compose version from the `com.docker.compose.version` label on
project containers. If your project containers were started with an older Compose, that
label reflects what was used at start time — not what's currently installed.

Recreate to refresh:
```bash
warden env up -d --force-recreate
```

---

## Stale CSS / JS after editing styles.css

CSS is loaded with a cache-bust query string: `styles.css?v=<filemtime>`. The browser
should always pick up changes on refresh.

If it doesn't:
- Hard-refresh: `Ctrl+Shift+R` (Cmd+Shift+R on macOS)
- Open DevTools → Network → Disable cache, then reload

---

## `git pull` says "uncommitted changes"

If you've edited the dashboard source locally (e.g. the `PROJECT_PREFIX` in `lib.php`),
your changes will conflict with `git pull`.

To stash your changes, pull, then re-apply:
```bash
cd /home/logicrays/warden-sites/ci/.warden/status
git stash
git pull
git stash pop
```

Or commit your customizations to a fork and pull from there.

---

## Reporting an issue

If none of the above helps, open an issue at
<https://github.com/dipakp-logicrays/warden-status-dashboard/issues> with:

- Output of `warden env ps`
- Output of `docker version` and `warden version`
- Screenshot of the **Runtime errors panel** (top of `<main>`)
- The browser's Console + Network tabs (F12 → Console / Network)

---

[← Back to README](../README.md)
