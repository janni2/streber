# How streber was modernized

The last version of the original project is from February 2017. It was written for PHP 5 and MySQL. This page sums up what has
been changed since then, why, and what has been left as it was. The messages of the commits contain the details.

## At a glance

| | 2017 | Today |
| --- | --- | --- |
| Language | PHP 5 | PHP 8.3 |
| Database | MySQL | PostgreSQL, `mysqli` is included but untested |
| Installation | Your own web server | `docker compose up`, or your own web server |
| Passwords | MD5 | `password_hash()` |
| Document root | The whole source code | Only `public/` |
| Scripts | jQuery 1.8, inline scripts | jQuery 3.7, only from files, Content-Security-Policy |
| Tests | SimpleTest | PHPUnit, tests of a running installation, PHPStan, all in CI |
| Programs | - | Access tokens and an MCP server for AI agents |

## Steps

### 1. Run again (`81228e8`)

- PHP 8.3, Docker, Composer and static analysis
- A driver for PostgreSQL translates the MySQL dialect of the queries, so they did not have to be rewritten

### 2. Security (`51bf027`, `95dc33f`, `2dad190`)

- New passwords, cookies and links in mails, tokens for all requests that change data, limit for failed logins
- Checked values in SQL and names of uploaded files, locked installer
- Settings and uploads moved out of the document root, scripts only from files

The README describes the [current state](../README.md#security).

### 3. User interface (`6849d79`, `43a8b24`, `0abbd9c`)

- New jQuery. Its old plugins (5100 lines for calendar, dragging, suggestions, editing in place) were later replaced by
  date fields of the browser and three small scripts: `autocomplete.js`, `inline-edit.js` and a part of `tasklist.js`
- Small screens, dragging on touch screens, dark colors
- A modern theme with the same structure: tabs, breadcrumbs and dense tables. The old look is still available as "Clean"

### 4. Clean up (`07d290d`, `d628e1d`, `fcc34f5`)

- The old tests were ported before they were removed. This revealed several mistakes in the rights of people
- Code in `src/`, settings in `config/`, translations in `lang/`
- [Quick start](quick-start.md) with screenshots

### 5. Layers and plan (`bb0bae3` to `297f85a`, `580844a`)

The first ideas of the [direction](direction.md): everybody sees only what is meant for them, and what to do next.

- The publication levels are applied on every way to save an item. Before, a wrong comparison never refused anything
- "Your plan" at home, visible layers, "Who sees what", decisions about suggestions and completed tasks
- People from outside see only what is assigned to them

### 6. Agents (`c7896d3`, `3580b53`, `6ccdef0`, `93a48d2`)

- Profiles for agents, access tokens and pages which answer with json
- The MCP server, first as a separate program in Python, now a part of streber

### 7. Fewer queries (`5378503`, `7ca230f`)

- Lists load what they need at once instead of for each row. With 155 projects, home needs 116 queries instead of 5948
- `tests/queries_test.py` checks that it stays this way

## Upgrading an old installation

There is **no migration of MySQL data to PostgreSQL** yet, and nobody has tried this version with an old MySQL database. Work
with a copy of your data. These changes affect existing installations:

- Move `customize.inc.php` to `config/` and your own pages to `src/pages/`
- The document root should be `public/`
- Old passwords are replaced at the next login
- Own pages that change data need a token, see [Security](../README.md#security). Own inline scripts are blocked by the
  Content-Security-Policy
- Own pages with queries: `execute("",1)` is `execute()` now, and `asSecureString()` is gone. Use placeholders like `:name`
  and `execute(array('name' => $name))`
- People keep their rights in existing projects, even if these were wrong. Check them in the team of the project
- What clients write is a suggestion until the project manager accepts it

## What was planned differently

The first plan of October 2025 proposed to rebuild the code in eight phases. Only the first one (tools) and the last one
(tests) were done, the rest was replaced by the steps above. They change what people notice, while a rebuild would have
changed almost every file at once. The original plan is in the history: `git show 7ca230f:MODERNIZATION_PLAN.md`

These proposals were **not** implemented:

- Namespaces and a container
- A query builder or PDO. Queries are still readable SQL, but text and dates are sent separately with placeholders
- Type hints for all existing code. The rights and the database layer have them, other code gets them when somebody works on it. There is also no common code style
- Another router instead of the `PageHandler`

Two others have been done later. `src/std/autoload.inc.php` loads the classes, 547 `require_once` are gone. And there are no `global`
variables any more, which had about 900 lines. PHPStan can check what replaced them. Own pages and `customize.inc.php` have to use it, too:

| before | now |
|---|---|
| `$auth->cur_user` | `Auth::user()` |
| `$PH->getLink()`, `$PH->hash` | `PageHandler::getLink()`, `PageHandler::$hash` |
| `$g_status_names`, `$g_prio_names` ... | `Names::status()`, `Names::priorities()` ... |
| `$g_user_profiles`, `$g_languages`, `$g_theme_names` | `confGet('USER_PROFILES')`, `confGet('LANGUAGES')`, `confGet('THEMES')` |
| `$g_wiki_project`, `$g_wiki_task` | `WikiContext::$project`, `WikiContext::$task` |
| `$g_lang_table= array(...)` in own translations | `return array(...)` |

## PHPStan levels

PHPStan finds errors without running the code. It has the levels 0 to 10, each one includes those below. streber is checked at level 4.
The number of messages has been counted on 2026-12-28, before the errors of level 3 and 4 were fixed:

| level | what it also checks (selection) | messages |
|---|---|---|
| 0 to 2 | unknown classes, functions, methods and variables, wrong number of arguments | 0 |
| 3 | types of return values and properties | 16, fixed |
| 4 | dead code: conditions that are never true, lines that are never reached | 363, fixed |
| 5 | types of arguments | 389 |
| 6 | missing type hints | 2871 |
| 7 | union types: a method has to exist in all of them | 3190 |
| 8 | methods and properties of values that can be `null` | 3412 |
| 9 | `mixed` can only be passed on as `mixed` | 3477 |
| 10 | also `mixed` that nobody has declared | 12089 |

Each number includes the levels below. So level 5 is a small step. Level 6 needs type hints everywhere, and most of what follows depends on them.

## Still open

- Higher levels of PHPStan, see above
- Sending mails: the Docker image contains no program for it, streber tells that a mail could not be sent
- Migration of MySQL data, and testing or removing the `mysqli` driver

See [TODO.md](../TODO.md).
