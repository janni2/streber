# streber

Streber is a free, wiki driven project management tool written in PHP. Freelancers and small teams can easily set up
projects and keep track of tasks, issues, bugs, efforts etc. Project-User-Rights can be adjusted, e.g. to provide clients
a limited view of the current project state. It is available in a couple of languages and adapts to small screens.

This is a modernized version of [pixtur/streber](https://github.com/pixtur/streber) by Thomas Mann and the Streber
Development Team (see also [streber-pm.org](http://www.streber-pm.org)). It runs with **PHP 8.3** and **PostgreSQL**.

> The most serious security problems of the original have been fixed, but there has been no independent review and there
> is no limit for failed logins yet. Use HTTPS, and don't expose it to the internet without further protection.
> See [Security](#security).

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

## Security

- Passwords are stored with `password_hash()`. MD5 hashes of older versions are replaced at the next login.
- Login cookies are random, `HttpOnly` and `SameSite=Lax`, and `Secure` with HTTPS. Links in mails expire after a week.
- Changing requests need a token. A page that changes data has to be a `PageHandleFunc` or `PageHandleSubm`, or set
  `'requires_token' => true` in `pages/_handles.inc.php`.
- The installer is locked after the installation. Create `_settings/ENABLE_INSTALLER` to upgrade.
- `.htaccess` blocks internal files, so Apache needs `mod_rewrite` and `AllowOverride All`. Other web servers have to be
  configured accordingly.
- Set `STREBER_DEBUG=0` in production to hide details of errors.

## Themes

`themes/modern` is the default. It keeps the structure of the original look (`themes/clean`) and only replaces colors,
type and images; the variables at the top of its `styles.css` are the place to adapt it. Each person can select the theme
in the profile. `confChange('THEME_DEFAULT', 2)` in `customize.inc.php` shows the original look to visitors and new people.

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

`tests/security_test.py` is used the same way and tries known attacks. Both create data, so don't run them against an
installation that is in use. `tests/install.py` completes the installer of a fresh installation.

The old SimpleTest suites in `tests/` have not been ported.

## License

GPL-2.0-or-later, see [COPYRIGHT](COPYRIGHT) and [LICENSE](LICENSE).
