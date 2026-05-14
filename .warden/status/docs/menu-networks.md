# Networks

[← Back to README](../README.md) · [Pages index](pages.md)

**URL:** `/networks.php`
**File:** `<magento_root>/.warden/status/networks.php`
**Auto-refresh:** None
**Active nav tab:** **Networks**

A view of the Docker networks attached to project containers, with subnet/gateway info
and a list of attached containers per network.

---

## What this page provides

When you want to debug "why can `php-fpm` reach `redis` but not `opensearch`?" — this is
the page. It shows you exactly which Docker networks each container is on, what IPs they
got, and how the networks are configured.

---

## Page layout

One **card per network**. Networks with no project containers (e.g. unrelated bridge
networks) are filtered out automatically.

### Card header

```
┌──────────────────────────────────────────┬───────────────────────────────┐
│ <network-name>   <12-char-id>            │ <driver> <scope> [internal]   │
└──────────────────────────────────────────┴───────────────────────────────┘
```

- **Name** in mono accent orange (left)
- **Short ID** (12-char) in muted mono below the name
- **Driver badge** — usually `bridge` or `overlay`
- **Scope badge** — `local` / `swarm` / `global`
- **Internal badge** — only shown for networks marked internal (no external connectivity)

### IPAM line

```
SUBNET 172.21.0.0/16    GATEWAY 172.21.0.1
```

Both values rendered as inline `<code>` blocks. If either is unset for the network, that
piece is hidden.

### Attached containers sub-table

Lists every project container connected to this network. Columns:

| Column | Source |
|---|---|
| **Container** | `Containers[*].Name` |
| **IPv4** | `Containers[*].IPv4Address` (with mask, e.g. `172.21.0.10/16`) |
| **MAC** | `Containers[*].MacAddress` |
| (action) | `inspect →` link to the per-container view |

Sorted alphabetically by container name. The sub-table uses a softer (`bg-soft`)
background so it nests visually inside the card.

If no project containers are attached to the network, the sub-table is replaced with:
*"No project containers attached."*

---

## Filtering

A network is considered "project-related" if **either** of these is true:

1. At least one of its attached containers belongs to the m248ci project (per `isProjectContainer()`)
2. The network's name contains the `PROJECT_PREFIX` constant (`m248ci`)

This catches both Warden's per-project user-defined networks (`m248ci_default`) and any
shared networks that happen to host a project container (rare but possible).

---

## Header section

```
Networks   [N networks]   ↩ Docker networks attached to m248ci containers — docker network ls + inspect.
```

The badge on the heading shows the total count of networks rendered.

---

## Empty / error states

| Condition | Message |
|---|---|
| Docker `/networks` API fails | Top-of-page red alert with the HTTP status |
| All networks filtered out | "No project networks found." |
| Network has no project containers | "No project containers attached." (per-card) |

---

## Data sources

- Docker API: `/networks` to list, then `/networks/{id}` per network for the detailed
  inspect (containers, subnet, gateway)
- `isProjectContainer()` for filtering

The per-network inspect calls happen sequentially (one curl per network), so on a stack
with 10+ networks this page may take a couple hundred milliseconds to render.

---

[← Activity](menu-activity.md) · [Volumes →](menu-volumes.md)
