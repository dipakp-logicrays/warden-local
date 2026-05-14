# Activity

[← Back to README](../README.md) · [Pages index](pages.md)

**URL:** `/activity.php`
**File:** `<magento_root>/.warden/status/activity.php`
**Auto-refresh:** None (manual refresh button)
**Active nav tab:** **Activity**

A filterable feed of recent Docker container lifecycle events — start, stop, restart,
kill, oom, healthcheck transitions. Perfect for answering "what just happened?"

---

## What this page provides

Docker emits events for every container state transition. This page surfaces them in a
chronological list so you can see exactly when something started, stopped, restarted, or
flipped from healthy to unhealthy.

Use this page when you want to:

- Diagnose why a container that "was working" is now broken
- See the order containers came up after `warden env up`
- Find the timestamp of a kill / oom event
- Watch healthcheck transitions during a deployment

---

## Toolbar

Top of the page has a sticky toolbar with three controls plus a refresh button.

### Window selector (5 options)

How far back to look:

- **15m** — last 15 minutes
- **1h** — last hour
- **6h** — last 6 hours
- **24h** — last 24 hours (default)
- **7d** — last 7 days

The active button is highlighted in soft accent orange. Each click reloads the page with
the new `?range=<minutes>` parameter.

### Filter mode (segmented control)

Two options that determine which events are shown:

- **Lifecycle** (default) — only meaningful state transitions:
  `start`, `stop`, `kill`, `die`, `restart`, `pause`, `unpause`, `destroy`, `rename`,
  `oom`, plus all `health_status:*` transitions
- **All** — everything Docker emits, including chatty `top` and `exec_*` events
  (which fire for healthchecks every few seconds)

In **All** mode, lifecycle events stand out with full colored badges; chatty rows are
muted at 65% opacity so the signal:noise ratio stays readable.

### Container dropdown (dynamic)

Populated from `listContainers()` so it always reflects the live stack. Each option:

- Prefixed with `●` (running) or `○` (stopped)
- Auto-submits the form on change

Default option is "All containers (N)".

### Actions

- **↻ Refresh** — reloads with a cache-bust timestamp
- (Window/filter buttons each cause their own reload)

---

## Event row layout

Each event renders in a 5-column grid:

```
┌──────────┬──────────┬─────────────────┬──────────┬───────────┐
│ time-ago │ action   │ container name  │ exit-tag │ inspect → │
└──────────┴──────────┴─────────────────┴──────────┴───────────┘
```

- **Time-ago** — "2m ago", "5h ago", "just now"
- **Action** — colored badge (green/orange/red/muted depending on type)
- **Container name** — mono font, bold
- **Exit tag** — only shown for `die`/`kill`/`oom` with a non-zero exit code
- **Inspect →** — quick link to `/inspect.php?id=<short-id>`

### Action color coding

| State | Actions | Badge |
|---|---|---|
| `ok` | `start`, `restart`, `unpause`, `health_status: healthy` | Green |
| `bad` | `die`, `kill`, `oom`, `destroy`, `health_status: unhealthy` | Red |
| `warn` | `stop`, `pause`, `rename` | Orange |
| `mute` | `top`, `exec_*`, anything not categorized | Gray |

Below 800px the row collapses into 2 columns with `time` / `action` on row 1 and
`extra` / `link` on row 2.

---

## Empty state

Smart messages depending on what's filtered:

- **Lifecycle mode + chatty events present:**
  *"No lifecycle events in the last 24h, but Docker emitted 254 chatty events
  (healthchecks, polls). Switch to All →"* with a clickable link to All mode.

- **Lifecycle mode + nothing at all:**
  *"No container events in the last 24h. Try widening the window or restart a
  container."*

- **All mode + nothing:**
  *"Docker reported no events for any project container in the last 24h."*

- **Filtered to a specific container:**
  Each message mentions that container by name.

---

## Footer line

Below the events list:

```
N events shown · 254 total emitted by Docker (filtered to <name>) · 100 chatty events filtered out · most recent first.
```

Tells you exactly how much Docker reported vs. how much we displayed, so you can verify
the filter isn't hiding something important.

---

## Query parameters

| Param | Values | Default |
|---|---|---|
| `range` | `15`, `60`, `360`, `1440`, `10080` (minutes) | `1440` |
| `filter` | `lifecycle`, `all` | `lifecycle` |
| `container` | container name (validated against current list) | empty (all) |
| `t` | UNIX timestamp (cache-bust from refresh button) | — |

Invalid values fall back to defaults silently.

---

## Data sources

- Docker API: `/events?since=<unix>&until=<unix>&filters={"type":["container"]}`
- `listContainers()` from `<magento_root>/.warden/status/lib.php` to populate the
  container dropdown

---

[← Containers](menu-containers.md) · [Networks →](menu-networks.md)
