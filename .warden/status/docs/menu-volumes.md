# Volumes

[← Back to README](../README.md) · [Pages index](pages.md)

**URL:** `/volumes.php`
**File:** `<magento_root>/.warden/status/volumes.php`
**Auto-refresh:** None
**Active nav tab:** **Volumes**

A complete table of all named Docker volumes on the host with sizes, ref counts, and
mount points. Project volumes shown first.

---

## What this page provides

When `df -h` says your disk is full, this page tells you which Docker volumes are eating
the space. Useful for:

- Finding orphaned volumes from old projects
- Confirming the size of your project's database volume
- Identifying unused volumes ripe for `docker volume prune`

---

## Header

```
Volumes   [N project] [N other] [N unused]   ↩ Named Docker volumes — docker volume ls. Project volumes shown first, sorted by size desc.
```

Three badges in the heading area:

- **N project** (green) — volumes belonging to the m248ci project (matched by name prefix)
- **N other** (muted) — volumes from other projects or unrelated workloads
- **N unused** (orange) — only shown when there are volumes with `RefCount == 0`

---

## Table columns

| Column | What it shows | Source |
|---|---|---|
| **Name** | Volume name. Project volumes get bold orange; others get muted gray | `Name` |
| **Driver** | Storage driver — usually `local` | `Driver` |
| **Size** | Pre-formatted bytes (KB / MB / GB) | `UsageData.Size` |
| **Refs** | `N in use` (green) or `unused` (orange) badge | `UsageData.RefCount` |
| **Mountpoint** | Host path where the volume data lives. Mono, smaller font, breaks on long paths | `Mountpoint` |
| **Scope** | `project` (green) or `other` (muted) badge | derived from name match |

### Sort order

1. Project volumes first
2. Then by size descending

So the biggest project volume is always at the top.

---

## Footer line

```
N volumes · X.X GB total · project: Y.Y GB · N unused (run docker volume prune to remove).
```

Surfaces a quick at-a-glance summary plus a hint to clean up unused volumes.

---

## What "in use" means

A volume's `RefCount` reflects how many containers are currently using it. A running
container counts; a stopped container with the volume attached also counts. The volume
is only "unused" when no container references it — those are safe to prune.

---

## Empty / error states

| Condition | Message |
|---|---|
| Docker `/system/df` fails | Top-of-page red alert with the HTTP status |
| No volumes returned | "No volumes found." |

---

## Data sources

- Docker API: `/system/df` (which returns volumes with `UsageData.Size` and `RefCount`)

The plain `/volumes` endpoint **doesn't** include size data — only `/system/df` does, so
that's what this page uses.

---

[← Networks](menu-networks.md) · [Images →](menu-images.md)
