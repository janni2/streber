# streber

Streber is a free, wiki driven project management tool written in PHP. Freelancers and small teams can easily set up
projects and keep track of tasks, issues, bugs, efforts etc. Project-User-Rights can be adjusted, e.g. to provide clients
a limited view of the current project state. It is available in a couple of languages.

This is a modernized version of [pixtur/streber](https://github.com/pixtur/streber) by Thomas Mann and the Streber
Development Team (see also [streber-pm.org](http://www.streber-pm.org)). It runs with **PHP 8.3** and **PostgreSQL**.

> **Do not expose this version to the internet yet.** Passwords are still stored as unsalted MD5, forms have no CSRF
> protection and the installer stays reachable until you remove it. See [TODO.md](TODO.md).

## Getting started

```
docker compose up -d --build
```

Open http://localhost:8080 and complete the installer. Host, user and database name are already filled in, the database
password is `streber`. To use another port or password, create a `.env` file with `STREBER_PORT` and `DB_PASSWORD`
before the first start.

`docker compose down` stops streber and keeps the data. Adding `-v` deletes the database and all uploaded files.

## Databases

The queries are written in the MySQL dialect. For PostgreSQL, `db/db_pgsql_class.php` translates them and converts written
values to the type of their column. New tables and columns have to be added to
`install/create_structure_pgsql_v*.sql`. Requires PostgreSQL 13 or newer with the `citext` extension.

The `mysqli` driver is still included, but it has not been tested with this version. There is no migration of existing
MySQL data to PostgreSQL yet.

## Development

```
docker compose exec web composer install
docker compose exec web composer test
docker compose exec web composer analyse
```

`tests/smoke.py` logs into a running installation, creates items through the forms and visits all kinds of pages:

```
STREBER_PASSWORD=... python tests/smoke.py
```

The old SimpleTest suites in `tests/` have not been ported.

## License

GPL-2.0-or-later, see [COPYRIGHT](COPYRIGHT) and [LICENSE](LICENSE).
