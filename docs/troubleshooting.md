# Troubleshooting

A record of every issue we hit while bringing this Warden-based PHP
playground online and then exercising it. The numbered issues below
are the full walkthrough; the **Quick checks** section just above
collects the one-line fixes for the most common things that go
sideways day-to-day.

---

## Quick checks

Read these first — most problems are one of these five.

- **`warden env up` fails with "service has no image"** — open `.env`,
  confirm `WARDEN_ENV_TYPE=wordpress` (not `local`). Full detail in
  [§1](#1-warden_env_typelocal-had-no-services-to-extend).
- **Browser shows "Not secure" / cert error** — rerun
  `warden sign-certificate local.test`, then **fully restart** the
  browser (not just the tab). The system trust store is only read at
  browser launch.
- **`local.test` doesn't resolve** — confirm your `/etc/hosts` line
  (`127.0.0.1 local.test mailpit.local.test status.local.test`) is
  present, and that `warden svc up` succeeded so dnsmasq is running.
- **Directory listing returns 403** — `autoindex on;` lives in
  `.warden/nginx/custom.conf` inside a `location ~ /$ { … }` block.
  After editing that file, run `warden env restart nginx`. Background:
  [§5](#5-duplicate-autoindex-directive).
- **PHP changes aren't reflected in the browser** — opcache is
  intentionally off in this image (see `.warden/php/10-opcache.ini`),
  so edits should be live. If they aren't, `warden env restart php-fpm`.

---

# Bootstrap log

The numbered issues below walk through every problem we hit getting
Warden up and serving a page. Read top-to-bottom — each issue was
hiding the next, so the order matters.

---

## 1. `WARDEN_ENV_TYPE=local` had no services to extend

**Symptom**

```
$ warden env config
service "nginx" has neither an image nor a build context specified: invalid compose project
```

**Why**

The `local` env type only declares Warden's project network — it does
**not** provide nginx, php-fpm, or db. Our `warden-env.yml` was written
to *extend* those services (just attaching labels / volumes), but with
no base service to extend, Docker Compose rejected the project.

**Fix**

`.env`:

```diff
- WARDEN_ENV_TYPE=local
+ WARDEN_ENV_TYPE=wordpress
```

The `wordpress` env type ships a working nginx + php-fpm + db. All our
overrides now have something to attach to.

---

## 2. Wordpress env type pulled in services we didn't need

**Symptom**

```
$ warden env ps
local-elasticsearch-hq-1   …   Up
local-redis-1              …   Up
```

…and several others we'd never use in a generic PHP sandbox.

**Why**

Warden's env types enable optional services by default, gated by
`WARDEN_*` flags. With those flags **unset**, they default to **on**.

**Fix**

Added explicit opt-outs to `.env`:

```dotenv
WARDEN_REDIS=0
WARDEN_ELASTICSEARCH=0
WARDEN_OPENSEARCH=0
WARDEN_VARNISH=0
WARDEN_RABBITMQ=0
WARDEN_BLACKFIRE=0
```

`elasticsearch-hq` is tied to `WARDEN_ELASTICSEARCH` — turning
elasticsearch off also disables its admin UI.

---

## 3. Traefik 404 on every host (broken router rule)

**Symptom**

```
$ curl -sk https://app.local.test/
404 page not found
```

The body was Traefik's default 404, not nginx's — meaning no router
rule matched the request.

**Why**

The router rule was defined as a multi-line YAML folded scalar:

```yaml
labels:
  - traefik.http.routers.local-nginx.rule=
      HostRegexp(`{subdomain:.+}.local.test`)
      || Host(`local.test`)
```

After YAML folding, the value started with a stray space immediately
after the `=`. Traefik's rule parser silently dropped that as
malformed, so the router was never registered → no route → 404.

**Fix**

Collapsed it to a single quoted line so YAML can't refold or mangle it:

```yaml
labels:
  - "traefik.http.routers.${WARDEN_ENV_NAME}-nginx.rule=HostRegexp(`{subdomain:.+}.${TRAEFIK_DOMAIN}`) || Host(`${TRAEFIK_DOMAIN}`)"
```

**Diagnostic that pinpointed it**

```bash
docker inspect local-nginx-1 --format '{{json .Config.Labels}}' \
  | python3 -c "import json,sys; [print(k,'=',v) for k,v in sorted(json.load(sys.stdin).items()) if k.startswith('traefik')]"
```

This dumps the *rendered* label as Docker stored it, after all
variable interpolation and YAML folding.

---

## 4. Nginx crash-looping (referenced a template that doesn't exist)

**Symptom**

```
$ docker ps -a --filter name=local-nginx-1
NAMES           STATUS
local-nginx-1   Exited (1) 20 seconds ago

$ docker logs local-nginx-1
nginx: [emerg] open() "/etc/nginx/available.d/generic.conf" failed
  (2: No such file or directory) in /etc/nginx/conf.d/default.conf:34
```

Traefik couldn't route to nginx because nginx had no IP — it was
crash-looping before the network endpoint stabilised.

**Why**

We had set `NGINX_TEMPLATE=generic.conf` in `warden-env.yml`, trying
to bypass the wordpress-specific rewrites. That filename doesn't exist
in the `wardenenv/nginx` image — its startup script symlinks
`/etc/nginx/available.d/${NGINX_TEMPLATE}` into the active config, and
the symlink target was missing.

**Fix**

Removed the `NGINX_TEMPLATE` override entirely. The default
`wordpress.conf` template works fine for us, because its
`try_files $uri $uri/ /index.php?$args` falls through to autoindex on
directory requests anyway.

---

## 5. Duplicate `autoindex` directive

**Symptom**

```
$ docker logs local-nginx-1
nginx: [emerg] "autoindex" directive is duplicate in
  /etc/nginx/default.d/custom.conf:7
```

**Why**

The `wordpress.conf` template declares `autoindex off;` at **server**
scope. Our `custom.conf` is included at the end of the server block via:

```nginx
include /etc/nginx/default.d/*.conf;
```

…so `autoindex on;` in `custom.conf` landed in the **same** server
scope as the existing `autoindex off;`. Nginx errors on duplicate
directives within one scope.

**Fix**

Moved `autoindex on;` into a **location** block (a different scope, so
no collision):

```nginx
location ~ /$ {
    autoindex on;
    autoindex_exact_size off;
    autoindex_localtime on;
}
```

The regex `~ /$` matches every URI that ends with `/` — i.e.,
directory requests. PHP files don't end with `/`, so they keep
matching the template's `~ \.php$` location and still go to php-fpm.

---

## 6. PHP files 404 (mount mismatch between nginx and php-fpm)

**Symptom**

| URL | Result |
|---|---|
| `https://local.test/` | 200 — directory listing |
| `https://local.test/php-scripts/` | 200 — listing |
| `https://local.test/phpinfo.php` | **404** |
| `https://local.test/php-scripts/arr.php` | **404** |

**Why**

The two containers had **different** views of the host filesystem
mounted at the same path:

| Container | Host path | Mounted at |
|---|---|---|
| nginx     | `./src`   | `/var/www/html` |
| php-fpm   | `.` (project root) | `/var/www/html` |

The nginx mount came from Warden's wordpress template honouring
`WARDEN_WEB_ROOT=/src`. The php-fpm mount came from our explicit
`.:/var/www/html:cached` line in `warden-env.yml`.

Sequence of the failure:

1. Request: `GET /phpinfo.php`
2. Nginx resolves it relative to its root → file exists at
   `/var/www/html/phpinfo.php` (✓ in nginx's view).
3. Nginx sends php-fpm `SCRIPT_FILENAME=/var/www/html/phpinfo.php`
   over FastCGI.
4. Php-fpm looks for that path inside its own filesystem. Its
   `/var/www/html` is the project root — the file is actually at
   `/var/www/html/src/phpinfo.php`.
5. Php-fpm returns "No input file" → 404.

Directory listings worked because nginx handled those itself and
never asked php-fpm anything.

**Fix**

`.warden/warden-env.yml`, php-fpm service:

```diff
  volumes:
-   - .:/var/www/html:cached
+   - ./src:/var/www/html:cached
```

Both containers now see the same files at the same paths.

**Diagnostic that pinpointed it**

```bash
docker exec local-nginx-1   ls /var/www/html/        # sees src contents
docker exec local-php-fpm-1 ls /var/www/html/        # sees project root
docker inspect local-nginx-1   --format '{{range .Mounts}}{{.Source}} → {{.Destination}}{{"\n"}}{{end}}'
docker inspect local-php-fpm-1 --format '{{range .Mounts}}{{.Source}} → {{.Destination}}{{"\n"}}{{end}}'
```

When two containers in a request path "agree" on a path but disagree
on its contents, always compare their actual mount tables.

---

## Why each issue hid the next

The browser kept showing **404 page not found**, but the same string
was actually masking three different failures:

| Phase | Who returned the 404 | Root cause |
|---|---|---|
| 1 | Traefik | Router rule malformed → no router → nothing routed |
| 2 | Traefik | Nginx crash-looping → traefik had no healthy backend |
| 3 | PHP-FPM (via nginx) | Mounts misaligned → file not found inside the FPM container |

Each fix peeled back one layer and exposed the next.

**Lesson for next time:** when a reverse-proxied stack 404s, identify
**which layer produced the 404** before changing anything:

- Traefik's default 404 — plain `404 page not found`, served with no
  styling. Means no router matched, or the routed backend is
  unhealthy.
- Nginx's 404 — has the `Server: nginx/x.y.z` header and a small HTML
  body. Means the request reached nginx but the file/location
  doesn't exist there.
- PHP / app 404 — comes from inside the application code (or from
  php-fpm reporting "No input file specified"). Means nginx reached
  php-fpm but php-fpm couldn't open the script.

`curl -skI https://local.test/...` to read the `Server:` header is
usually the fastest way to tell.

---

# After bootstrap — issues hit while using the playground

The six issues above were all about getting Warden up and serving a
page. The ones below were uncovered later, while actually exercising
the stack (sending mail, querying the DB, viewing the dashboard).

---

## 7. PHP `mail()` returns `true` but the message never reaches Mailpit

**Symptom**

`src/php-scripts/test-mail.php` renders a green **"Sent. Open Mailpit
to view it."** banner, but `https://mailpit.local.test/` shows no new
message — only stale ones from another project.

**Why**

PHP's `mail()` returns `true` based on the **exit code of the sendmail
process** (here, `mhsendmail`), not on whether the SMTP server
accepted a valid message. The script built its headers like this:

```php
$headers = implode("\r\n", [
    'From: ' . $from,
    'Reply-To: ' . $from,
    'Content-Type: text/plain; charset=UTF-8',
    'X-Sent-By: test-mail.php',
]);
```

`implode` joins with `\r\n` between entries but **does not append a
trailing `\r\n`**. PHP then auto-injects `To:` and `Subject:` ahead of
the `\r\n\r\n` body separator, so the last custom header (`X-Sent-By:
test-mail.php`) runs straight into PHP's automation with no line
break. The resulting RFC-5322 stream is malformed. `mhsendmail`
accepts the broken stream, exits `0`, `mail()` returns `true`, and
Mailpit's SMTP parser silently drops the message.

**Fix**

Pass headers as an **array** (PHP 7.2+). PHP terminates each entry
correctly when given an array, eliminating the entire class of
trailing-CRLF bugs:

```diff
- $headers = implode("\r\n", [
-     'From: ' . $from,
-     'Reply-To: ' . $from,
-     'Content-Type: text/plain; charset=UTF-8',
-     'X-Sent-By: test-mail.php',
- ]);
+ $headers = [
+     'From'         => $from,
+     'Reply-To'     => $from,
+     'Content-Type' => 'text/plain; charset=UTF-8',
+     'X-Sent-By'    => 'test-mail.php',
+ ];
  $sent = mail($to, $subject, $body, $headers);
```

**Diagnostic that pinpointed it**

Drive `mhsendmail` directly from inside `php-fpm` and watch the
Mailpit message count change:

```bash
docker exec local-php-fpm-1 sh -c \
  "printf 'From: a@x\nTo: b@x\nSubject: probe\n\nbody\n' \
   | /usr/local/bin/mhsendmail --smtp-addr=mailpit:1025 -t"

docker exec local-mailpit-1 wget -qO- \
  "http://127.0.0.1:8025/api/v1/search?query=probe"
```

If raw `mhsendmail` delivers but PHP's `mail()` doesn't — it's always
headers.

**Lesson:** `mail()` returning `true` only means sendmail didn't
crash. For real verification, always confirm with the actual mail
server / inbox. Use the array form of `mail()` in modern PHP.

---

## 8. MySQL `[1044] Access denied` on any non-default database

**Symptom**

Connecting via `src/php-scripts/test-db.php` (or any code) to a
freshly-created database — e.g. `test` — with the documented
`wordpress` / `wordpress` credentials returns:

```
SQLSTATE[HY000] [1044] Access denied for user 'wordpress'@'%' to database 'test'
```

The same credentials connect fine to the default `wordpress` database.

**Why**

Warden's `wardenenv/mysql:8.0` image, on first init, creates exactly
one application grant:

```sql
GRANT ALL PRIVILEGES ON `wordpress`.* TO `wordpress`@`%`
```

— scoped to `MYSQL_DATABASE` (= `wordpress`). Any database created
later (via phpMyAdmin's "New", or `CREATE DATABASE`) is **invisible**
to the `wordpress` user because no GRANT covers it. MySQL's `[1044]`
response is literally "this user has no privilege on that schema."

**Fix (playground default — broad grant)**

```bash
docker exec local-db-1 mysql -uroot -pwordpress -e "
  GRANT ALL PRIVILEGES ON *.* TO 'wordpress'@'%' WITH GRANT OPTION;
  FLUSH PRIVILEGES;"
```

Now any database the `wordpress` user creates or touches just works.

**Fix (narrower — per-database)**

```bash
docker exec local-db-1 mysql -uroot -pwordpress -e \
  "GRANT ALL ON \`test\`.* TO 'wordpress'@'%'; FLUSH PRIVILEGES;"
```

**Alternative — use root**

`root` / `wordpress` already has access to everything; if you'd
rather not change grants, just use those credentials. Both root and
wordpress users share the password `wordpress` (set by
`MYSQL_ROOT_PASSWORD` in the image env).

**Persistence**

Grants live in `mysql.user` inside MySQL's system tables, which sit
in your bind-mounted `dbdata/`. They survive `warden env restart`,
`warden env down`, and `warden env up`. They are wiped only if
`dbdata/` is deleted — at which point MySQL re-initializes with just
the default `wordpress`-database grant and you'll need to re-apply.

**Diagnostic that pinpointed it**

```bash
docker exec local-db-1 mysql -uroot -pwordpress -e \
  "SELECT user, host FROM mysql.user; SHOW GRANTS FOR 'wordpress'@'%';"
```

The output lists exactly which schemas the user can see. If the new
database isn't in the grants, that's the whole story.

---

## 9. Mailpit shows emails from a different project

**Symptom**

A brand-new local project starts with several emails already in its
Mailpit inbox, with `From:` addresses pointing at another project
(e.g. `sales@app.mage249.test`).

**Why**

`mailpitdata/mailpit.db` is a SQLite file bind-mounted into the
mailpit container at `/data`. If that file already contains rows when
Mailpit starts, those rows are visible. In this case the
`mailpitdata/` directory had been seeded (probably copied) from
another Warden project at setup time:

```
$ ls -la warden-sites/*/mailpitdata/mailpit.db
… same size, same mtime — same content, different paths
```

**Fix**

Either click **Delete all** in the Mailpit UI, or wipe the file:

```bash
warden env stop mailpit
rm /home/logicrays/warden-sites/local/mailpitdata/mailpit.db*
warden env start mailpit
```

Mailpit recreates an empty `mailpit.db` on startup.

**Lesson**

When `mailpit.db` (or `dbdata/`) is bind-mounted from the host, the
container's data is whatever's on disk on day 1 — not a guaranteed
clean slate. Inspect the host directory before assuming a service
"started fresh."

---

## 10. Portainer shows "Your Portainer instance timed out for security purposes"

**Symptom**

Visiting `http://localhost:9000/` redirects to `/timeout.html#!/auth`
and shows:

> **New Portainer installation**
> Your Portainer instance timed out for security purposes. To
> re-enable your Portainer instance, you will need to restart
> Portainer.

A toast in the top-right also reports **"Unable to retrieve server
settings and status."**

**Why**

Portainer's first-launch behaviour is deliberate. When it starts and
finds no admin user in its database
(`portainer_data` volume, file `/data/portainer.db`), it opens a
short setup window — roughly **5 minutes** — for you to create the
first admin. If nobody completes setup in that window, Portainer
**disables itself** until it's restarted. The reasoning: as long as
the setup screen is open, anyone who can reach port 9000 could
become admin, and an unattended container shouldn't stay in that
state forever.

This is not specific to this repo — it's stock Portainer behaviour
documented at [docs.portainer.io](https://docs.portainer.io).

**Fix**

Restart the container — the timer resets and the setup screen is
available again:

```bash
warden env restart portainer
```

Then **within five minutes**:

1. Open `http://localhost:9000/` (use a fresh incognito tab — your
   old tab is still pinned to the timed-out state).
2. Fill in the **New Portainer installation** form:
   - Username (any — `admin` works)
   - Password (must be **at least 12 characters** in current
     Portainer versions)
3. On the next screen pick **"Get started"** to manage the local
   Docker environment Portainer is already wired into via the
   mounted Docker socket.

Once you've created the admin user, the credentials are stored in
the `portainer_data` Docker volume and the timeout never returns —
you can leave the container running indefinitely.

**Avoiding it next time**

- Don't `warden env up` if you're not going to use Portainer right
  away. The 5-minute clock starts the moment the container is healthy.
- If you genuinely don't need Portainer, remove the whole service
  from `.warden/warden-env.yml` (and the `portainer_data:` volume at
  the bottom of that file). The `Status` dashboard at
  `https://status.local.test/` plus `warden env ps` and `docker ps`
  cover the same ground without the first-launch dance.

**Lesson**

A "timeout" error from a Docker service isn't always about the
network or your config — sometimes it's the service's own
state-machine deliberately fencing itself off. Read the actual error
text; Portainer literally tells you the fix is to restart it.
