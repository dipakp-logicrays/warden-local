# Images

[← Back to README](../README.md) · [Pages index](pages.md)

**URL:** `/images.php`
**File:** `<magento_root>/.warden/status/images.php`
**Auto-refresh:** None
**Active nav tab:** **Images**

Table of every Docker image on the host, sorted by size descending so the biggest ones
are at the top.

---

## What this page provides

Docker image disk usage tends to grow silently — every `docker pull`, `docker build`, or
container recreate can leave new layers behind. This page shows you exactly which
images are eating disk and which are no longer in use.

Use this page to:

- Identify the heaviest images on the host
- Find dangling images (untagged) that are safe to prune
- Confirm an image is actually in use before pruning
- Verify image versions match what your stack expects

---

## Header

```
Images   [N images] [N dangling]   ↩ All Docker images on the host — docker image ls. Sorted by size, largest first.
```

Two badges:

- **N images** (green) — total count of images
- **N dangling** (orange) — only shown when there are untagged images (`<none>:<none>`)

---

## Table columns

| Column | What it shows | Source |
|---|---|---|
| **Repository : Tag** | Image's repo:tag pairs, joined with ` · ` if multi-tagged. Project images bold orange; dangling images shown as muted `<none>:<none>` | `RepoTags` |
| **Image ID** | 12-char short hash (mono, muted) | `Id` (sha256 stripped) |
| **Size** | Pre-formatted bytes (KB / MB / GB) | `Size` |
| **Containers** | `N in use` (green) / `unused` (muted) badge | `Containers` |
| **Created** | Time-ago: "5d ago", "2h ago", "just now" | `Created` (UNIX ts) |

### Container badge meaning

| Containers value | Badge | Notes |
|---|---|---|
| `> 0` | Green `N in use` | At least one container references this image |
| `0`   | Muted `unused`  | No container uses it — safe to prune |
| `-1`  | em-dash         | Docker daemon couldn't determine count |

---

## Sort order

Always by size descending. The biggest disk hog is always at row 1.

---

## Footer line

```
Total: N images · X.X GB on disk · N dangling (run docker image prune to remove).
```

The "dangling" hint only appears when there are untagged images.

---

## How to read the data

A typical Warden Magento stack has 8–15 images:

- **Wardenenv base images** — `wardenenv/php-fpm`, `wardenenv/nginx`, `wardenenv/mysql`,
  etc. These tend to be 200MB–1.5GB each.
- **Built images** — your custom `<project>-php-fpm`, `<project>-status`, etc.
- **Pulled images** — `docker.io/wardenenv/opensearch:3.3`, `redis:7.2`, etc.

If you see lots of `<none>:<none>` entries, those are leftover layers from previous
builds. They usually consume a surprising amount of space.

---

## Empty / error states

| Condition | Message |
|---|---|
| Docker `/images/json` fails | Top-of-page red alert with the HTTP status |
| No images returned | "No images found." |

---

## Data sources

- Docker API: `/images/json?all=false` (the `all=true` flag would include intermediate
  layer images, which are noise for this view)

---

[← Volumes](menu-volumes.md) · [Status (home) →](menu-status.md)
