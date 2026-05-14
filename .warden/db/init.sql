-- Mounted into local-db-1 at /docker-entrypoint-initdb.d/01-grants.sql
-- (see .warden/warden-env.yml, db service).
--
-- MySQL's official entrypoint runs every *.sql in that directory in
-- alphabetical order, ONCE, the first time it initialises an empty
-- datadir. After that, the file is ignored on every subsequent start.
--
-- Goal: spare the user from re-running troubleshooting.md §8's GRANT
-- by hand whenever they `rm -rf dbdata && warden env up`.

GRANT ALL PRIVILEGES ON *.* TO 'wordpress'@'%' WITH GRANT OPTION;
FLUSH PRIVILEGES;
