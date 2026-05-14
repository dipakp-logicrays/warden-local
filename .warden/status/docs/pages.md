# Pages Reference

[← Back to README](../README.md)

Index of every page in the dashboard. Each main nav tab has its own dedicated doc with
detailed coverage of what's on the page, the data sources, query parameters, and edge
cases.

---

## Main nav tabs (one doc each)

| Page | URL | Doc |
|---|---|---|
| **Status** (home) | `/` | **[menu-status.md](menu-status.md)** |
| **Containers** | `/containers.php` | **[menu-containers.md](menu-containers.md)** |
| **Activity** | `/activity.php` | **[menu-activity.md](menu-activity.md)** |
| **Networks** | `/networks.php` | **[menu-networks.md](menu-networks.md)** |
| **Volumes** | `/volumes.php` | **[menu-volumes.md](menu-volumes.md)** |
| **Images** | `/images.php` | **[menu-images.md](menu-images.md)** |

---

## Sub-pages (per-container drill-downs)

Reached by clicking a row in the **Containers** table.

| Page | URL pattern | File |
|---|---|---|
| Container inspect | `/inspect.php?id=<short-id>` | `<magento_root>/.warden/status/inspect.php` |
| Container logs | `/logs.php?id=<short-id>` | `<magento_root>/.warden/status/logs.php` |

These are documented in **[features.md](features.md)** under "Inspect page" and
"Logs page".

---

## Special pages

| Page | URL | File | Notes |
|---|---|---|---|
| 404 | any unknown URL | `<magento_root>/.warden/status/404.php` | Auto-served via Apache `ErrorDocument`. See **[features.md](features.md#themed-404-page)** |

---

## External links from the header dropdown

These are not part of the dashboard — they open external services in new tabs:

| Link | Target |
|---|---|
| **Cell-Israel ▾** → Frontend | `https://app.<TRAEFIK_DOMAIN>/` |
| **Cell-Israel ▾** → Admin login | `https://app.<TRAEFIK_DOMAIN>/admin/` |
| Mailpit ↗ | `http://localhost:8025/` |
| Portainer ↗ | `http://localhost:9000/` |
| Traefik ↗ | `https://traefik.warden.test/` |
| phpMyAdmin ↗ | `https://phpmyadmin.warden.test/` |

To customize these, edit `$externalLinks` in
`<magento_root>/.warden/status/_header.php`. See **[configuration.md](configuration.md)**.

---

## Hidden / partial files

These are not navigable URLs — they're included by the pages above:

| File | Role |
|---|---|
| `<magento_root>/.warden/status/_header.php` | Renders the sticky header |
| `<magento_root>/.warden/status/_footer.php` | Renders the full-width footer |
| `<magento_root>/.warden/status/lib.php` | All Docker API helpers, error infrastructure, parsers |
| `<magento_root>/.warden/status/styles.css` | Single shared stylesheet |
| `<magento_root>/.warden/status/.htaccess` | `ErrorDocument 404 /404.php` + locks the partials from direct browser access |

The `.htaccess` blocks direct browser requests for `_header.php`, `_footer.php`,
`lib.php`, and any dotfile (`.htaccess`, `.env`, etc.).

---

[← Back to README](../README.md)
