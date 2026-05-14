# Database — credentials and operations

How to connect to, dump, and restore the MySQL container that ships
with this Warden playground.

---

## Credentials

Set by the Warden `wordpress` env type on first `warden env up`. The
data lives in `./dbdata/` on the host and persists across
`warden env stop` / `start` / `down` / `up` — these credentials stick
until that directory is deleted.

| Setting           | Value                                  |
|-------------------|----------------------------------------|
| Host (from PHP)   | `db` (internal Docker DNS)             |
| Host (from host)  | n/a — use `warden db connect`          |
| Port              | `3306`                                 |
| Database          | `wordpress`                            |
| User              | `wordpress`                            |
| Password          | `wordpress`                            |
| Root user         | `root`                                 |
| Root password     | `wordpress`                            |

---

## Connect from PHP (inside the containers)

```php
// Recommended: PDO
$db = new PDO('mysql:host=db;dbname=wordpress;charset=utf8mb4',
              'wordpress', 'wordpress',
              [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// Or: mysqli
$mysqli = new mysqli('db', 'wordpress', 'wordpress', 'wordpress');
```

Verify it works at **https://local.test/php-scripts/test-db.php** —
the form is pre-filled with these defaults.

---

## Connect from your host shell

```bash
warden db connect              # interactive mysql client, already authenticated
warden db connect --root       # connect as root
```

---

## Export (dump) a database

`warden db dump` defaults to the `wordpress` database. Pass a database
name positionally to dump a different one, and use `--` to forward
any `mysqldump` flag.

```bash
# Default `wordpress` database → file on the host
warden db dump > backup.sql

# A CUSTOM database — pass its name positionally
warden db dump test > test.sql

# Custom database, gzipped on the fly
warden db dump test | gzip > test.sql.gz

# Custom database, schema only (no rows)
warden db dump test -- --no-data > test-schema.sql

# Custom database, only specific tables
warden db dump test -- --tables users orders > test-partial.sql

# Custom database, with stored procedures / triggers / events
warden db dump test -- --routines --triggers --events > test-full.sql
```

Anything after `--` is passed straight through to `mysqldump`, so any
flag works (`--single-transaction`, `--where=…`, `--no-create-info`,
etc.).

---

## Import (restore) a database

`warden db import` reads SQL from **stdin**. Pass a database name to
target a non-default database:

```bash
# Restore into the default `wordpress` database
warden db import < backup.sql

# Restore into a CUSTOM database (must already exist)
warden db import test < test.sql

# Gzipped dump → custom database (decompress first)
gunzip -c test.sql.gz | warden db import test

# A *.sql.gz file straight from another tool
zcat someone-else-dump.sql.gz | warden db import test
```

If the target database doesn't exist yet, create it first. The
`wordpress` user can `CREATE DATABASE` only once you've granted it
broader access (see [Adding more databases](#adding-more-databases));
otherwise use `root`:

```bash
# As the wordpress user (after the grant below)
warden db connect <<< "CREATE DATABASE test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# Or as root, no grant needed
warden db connect --root <<< "CREATE DATABASE test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

warden db import test < test.sql
```

> **Heads up:** if your dump file starts with a `USE \`somename\`;`
> statement (Sequel Pro / phpMyAdmin often include one), the import
> will target *that* database regardless of the positional argument
> you pass. Either strip the `USE` line or rename the database in it
> before importing.

---

## Adding more databases

`CREATE DATABASE foo;` works, but by default the `wordpress` user has
**no privileges** on it — connecting with `wordpress` / `wordpress` to
`foo` will fail with `[1044] Access denied`. Either grant access once
(persists in `dbdata/`):

```bash
docker exec local-db-1 mysql -uroot -pwordpress -e \
  "GRANT ALL PRIVILEGES ON *.* TO 'wordpress'@'%' WITH GRANT OPTION; FLUSH PRIVILEGES;"
```

…or connect as `root` / `wordpress` for any non-default database. See
[troubleshooting §8](troubleshooting.md) for the full backstory.
