---
name: Bug report
about: Something doesn't behave the way the README / docs say it should
title: "[Bug] "
labels: bug
assignees: ''
---

<!--
  Before filing: please check docs/troubleshooting.md — most common
  setup issues (404 from Traefik, "service has no image", autoindex
  403, Portainer timeout, MySQL [1044] Access denied, mail() returning
  true but no email arriving) already have walkthroughs there.
-->

## Summary

<!-- One sentence. What's broken? -->

## Steps to reproduce

1.
2.
3.

## Expected behaviour

<!-- What you thought would happen. -->

## Actual behaviour

<!-- What actually happened. Include any error messages verbatim. -->

## Environment

| | |
|---|---|
| OS                       | <!-- e.g. Ubuntu 22.04 / macOS 14.5 / Windows 11 + WSL2 --> |
| Docker version           | <!-- `docker --version`  -->                                 |
| Warden version           | <!-- `warden version`    -->                                 |
| Branch / commit of this repo | <!-- `git rev-parse --short HEAD` -->                    |

## Container status

<details>
<summary><code>warden env ps</code></summary>

```
paste output here
```

</details>

## Relevant logs

<!--
  Pick the container(s) that look related to the issue and grab the
  last ~30 lines. Examples:

    warden env logs --tail 30 nginx
    warden env logs --tail 30 php-fpm
    warden env logs --tail 30 db
    docker logs --tail 30 traefik
-->

<details>
<summary>Logs</summary>

```
paste output here
```

</details>

## Anything else?

<!--
  Screenshots, related PRs, links, hunches, "this used to work
  before X" — anything you think might help.
-->
