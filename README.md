# streber

Streber is a free, wiki driven project management tool written in PHP. Freelancers and small teams can easily set up
projects and keep track of tasks, issues, bugs, efforts etc. Project-User-Rights can be adjusted, e.g. to provide clients
a limited view of the current project state. It is available in a couple of languages and adapts to small screens.

![Tasks of a project, grouped by milestones](docs/images/tasks.png)

![Time tracking](docs/images/time-tracking.png)

The **[quick start](docs/quick-start.md)** shows the way from the installation to the first project.

This is a modernized version of [pixtur/streber](https://github.com/pixtur/streber) by Thomas Mann and the Streber
Development Team (see also [streber-pm.org](http://www.streber-pm.org)). It runs with **PHP 8.3** and **PostgreSQL**.

> The most serious security problems of the original have been fixed, but there has been no independent
> review. Use HTTPS, and don't expose it to the internet without further protection.
> See [Security](#security).

## Getting started

```
docker compose up -d --build
```

Open http://localhost:8080 and complete the installer. Host, user and database name are already filled in, the database
password is `streber`. To use another port or password, create a `.env` file with `STREBER_PORT` and `DB_PASSWORD`
before the first start.

The [quick start](docs/quick-start.md) explains the next steps. `docker compose down` stops streber and keeps the data. Adding `-v` deletes the database and all uploaded files.

## Databases

The queries are written in the MySQL dialect. For PostgreSQL, `src/db/db_pgsql_class.php` translates them and converts written
values to the type of their column. New tables and columns have to be added to
`src/install/create_structure_pgsql_v*.sql`. Requires PostgreSQL 13 or newer with the `citext` extension.

The `mysqli` driver is still included, but it has not been tested with this version. There is no migration of existing
MySQL data to PostgreSQL yet.

## Security

- Passwords are stored with `password_hash()`. MD5 hashes of older versions are replaced at the next login.
- Login cookies are random, `HttpOnly` and `SameSite=Lax`, and `Secure` with HTTPS. Links in mails expire after a week.
- Changing requests need a token. A page that changes data has to be a `PageHandleFunc` or `PageHandleSubm`, or set
  `'requires_token' => true` in `src/pages/_handles.inc.php`.
- The installer is locked after the installation. Create `ENABLE_INSTALLER` in the settings directory to upgrade.
- A Content-Security-Policy only allows scripts from files. Instead of inline scripts, add attributes to the html and
  handle them in `public/js/page.js`. `CONTENT_SECURITY_POLICY` in `config/customize.inc.php` replaces the policy.
- After 10 failed logins for a nickname from the same address, or 50 from one address, further ones are refused for
  15 minutes. Change `LOGIN_LIMIT_...` in `config/customize.inc.php` to adapt it. Behind a proxy, configure the web server to use
  the original address (e.g. `mod_remoteip`), otherwise all people are counted together.
- Settings, uploads and temporary files are written to `STREBER_DATA_DIR`. The Docker image uses `/var/lib/streber`.
  Without this variable they are stored in `_settings`, `_files` etc. next to the source code. To move them, stop the web
  server, move `_settings` to `settings` etc. in the new directory and set the variable.
- Only `public/` should be the document root. If that can't be changed, the `.htaccess` in the main directory redirects
  all requests to it. This needs Apache with `mod_rewrite` and `AllowOverride All`.
- Set `STREBER_DEBUG=0` in production to hide details of errors.
- Set `STREBER_COSTS=1` to calculate costs from booked efforts and salaries. Only people who may see and edit everything see them.

## Directories

| Directory | Content |
| --- | --- |
| `public/` | Document root: `index.php`, installer, `js/` and `themes/` |
| `src/` | PHP code: `pages/`, `lists/`, `blocks/`, `render/`, `db/`, `std/`, `lib/` and `install/` |
| `config/` | Defaults in `conf.inc.php`, your changes in `customize.inc.php` |
| `lang/` | Translations |
| `docs/` | Quick start, [migration](docs/migration.md) from the original version, proposed direction |
| `tests/` | Unit tests and tests of a running installation |

To update an installation from the time before these directories, move your `customize.inc.php` to `config/` and your own
pages to `src/pages/`. Paths like `pages/custom_projView.inc.php` in `customize.inc.php` stay the same.

## Themes

`public/themes/modern` is the default. It keeps the structure of the original look (`public/themes/clean`) and only replaces colors,
type and images; the variables at the top of its `styles.css` are the place to adapt it. Each person can select the theme
in the profile. `confChange('THEME_DEFAULT', 2)` in `config/customize.inc.php` shows the original look to visitors and new people.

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

`tests/rights_test.py` checks what people with different profiles can see and change. `tests/levels_test.py` checks that nobody
moves an item to a publication level their profile does not allow.
`tests/plan_test.py` checks "Your plan" at home, and which tabs and buttons each profile gets. `tests/visibility_test.py`
compares "Who sees what" with the pages people really get. `tests/decision_test.py` accepts and rejects suggestions and
completed tasks. `tests/token_test.py` checks access tokens and the profile *Agent*, `tests/mcp_test.py`
the MCP server for AI agents. `tests/assigned_test.py` opens all pages as somebody who sees only assigned tasks, `tests/planner_test.py` checks what the *Agent: Planner* may do. `tests/costs_test.py` checks the costs of projects and needs `STREBER_COSTS=1`. `tests/numbers_test.py` compares sums, progress, due dates and exports with values calculated by hand. `tests/queries_test.py` checks that pages don't need more database queries with more data.

`tests/demo_data.py` fills an empty installation with the example project of the quick start.

## License

GPL-2.0-or-later, see [COPYRIGHT](COPYRIGHT) and [LICENSE](LICENSE).
