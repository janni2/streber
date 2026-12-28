# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Streber is a PHP5-based wiki-driven project management tool for freelancers and small teams. It manages projects, tasks, issues, bugs, efforts, and provides user rights management with multi-language support.

## Development Environment

This is a **PHP-based web application** with no build system. Changes to PHP files take effect immediately.

**Key commands:**
- Start: `docker compose up -d --build`, tests: `composer test`, static analysis: `composer analyse`, page test: `tests/smoke.py`, attack test: `tests/security_test.py`, rights tests: `tests/rights_test.py`, `tests/levels_test.py`, `tests/plan_test.py`, `tests/visibility_test.py`, `tests/decision_test.py`, `tests/token_test.py`, `tests/mcp_test.py`, `tests/assigned_test.py`, `tests/planner_test.py`, `tests/queries_test.py`, `tests/numbers_test.py`, `tests/costs_test.py` (needs `STREBER_COSTS=1`)
- The application is accessed through `index.php`
- Testing: PHPUnit in `/tests/unit/`, the python tests in `/tests/` need a running installation
- Installation: Run `/install/install.php` (should be deleted in production)

## Architecture

### Core Entry Point (index.php)

**All requests** go through `index.php`, which:
1. Initializes profiler and configuration
2. Loads database settings (or redirects to installer)
3. Authenticates users via cookies
4. Sets language/translation
5. Routes to appropriate page handler based on `?go=` parameter

**Important:** There are NO other entry PHP pages except `index.php` and `install/install.php`.

### Page Handler System

The application uses a **PageHandler** pattern where all pages are defined as PageHandle objects in `src/pages/_handles.inc.php`.

**Page types:**
- `PageHandle` - Normal pages (views, lists)
- `PageHandleForm` - Form pages (editing)
- `PageHandleSubm` - Submit handlers (form processing)
- `PageHandleFunc` - Function handlers (actions like delete, create)

**Page definition example:**
```php
new PageHandle(array(
    'id' => 'taskView',
    'req' => 'pages/task_view.inc.php',
    'title' => __('View Task'),
    'valid_params' => array('tsk' => '\d*'),
    'test' => 'yes',
));
```

The `id` parameter maps to the `?go=` query parameter, and `req` points to the file containing the page function.

### Database Layer (ORM)

**DbItem and DbProjectItem** (in `src/db/db_item.inc.php`) provide base classes for database objects:
- `DbItem` - Base class for all database items
- `DbProjectItem` - Extended class for project-related items (tasks, projects, etc.)
- All database classes inherit from these and define fields using Field objects
- Lazy loading of data from database
- SQL is constructed dynamically based on field definitions

**Database classes** (in `/src/db/`):
- `class_task.inc.php` - Tasks
- `class_project.inc.php` - Projects
- `class_person.inc.php` - Users/People
- `class_effort.inc.php` - Time tracking efforts
- `class_comment.inc.php` - Comments
- `class_file.inc.php` - File uploads
- `class_company.inc.php` - Companies

**Database handler:**
- `src/db/db_pgsql_class.php` (default, translates the MySQL dialect of the queries) or `src/db/db_mysqli_class.php` (untested)
- Tables prefixed by `DB_TABLE_PREFIX` configuration

### Configuration System

**Configuration files:**
- `config/conf.inc.php` - Main configuration (DO NOT edit directly)
- `config/customize.inc.php` - User customizations (override settings here)
- `<data>/settings/db_settings.php` - Database credentials (created by installer)
- `<data>/settings/site_settings.php` - Site-specific settings

`<data>/` is `STREBER_DATA_DIR` (`/var/lib/streber/` with Docker). Without it, the directories are `_settings`, `_tmp` etc.

**Configuration functions:**
- `confGet('KEY')` - Get configuration value, also `USER_PROFILES`, `LANGUAGES` and `THEMES`
- `confChange('KEY', 'value')` - Change configuration value (use in customize.inc.php)

### Rendering System

**Rendering files** (in `/src/render/`):
- `render_page.inc.php` - Page scaffolding, headers, footers
- `render_form.inc.php` - Form rendering helpers
- `render_list.inc.php` - List/table rendering
- `render_block.inc.php` - Block/widget rendering
- `render_wiki.inc.php` - Wiki syntax parsing
- `render_fields.inc.php` - Field rendering

### Directory Structure

```
/public/          - Document root
  index.php       - Entry point
  install/        - Installer page (code and sql files are in /src/install/)
  js/, themes/    - JavaScript files and CSS themes
/src/             - PHP code, `confGet('DIR_STREBER')`
  blocks/         - Reusable UI blocks (login, project summary, etc.)
  db/             - Database classes and ORM
  install/        - Installation forms, sql files, updates of the database
  lib/            - Third-party libraries
  lists/          - List rendering definitions
  pages/          - Page implementations (functions)
  render/         - Rendering helper functions
  std/            - Standard utilities, authentication, common functions
/config/          - conf.inc.php, defines.inc.php, customize.inc.php
/lang/            - Translation files (de.inc.php, fr.inc.php, etc.)
/tests/           - Unit tests and tests of a running installation
```

Classes are loaded automatically (`src/std/autoload.inc.php`). Run `composer classmap` after adding, moving or renaming a class, it writes `src/std/class_map.inc.php`.
Files with functions or constants have to be included where they are used: `require_once(confGet('DIR_STREBER') . 'std/layers.inc.php')`, except for those `index.php` includes. `tests/unit/AutoloadTest.php` finds forgotten and needless includes. The working directory is `/public/`.
Paths of page handles (`req`) are relative to `/src/`.

### Authentication & Rights

**Authentication** (`src/std/class_auth.inc.php`):
- Users authenticated via cookies
- Anonymous user support (configurable)
- HTTP auth for RSS feeds
- Programs send an access token (`Authorization: Bearer`, `src/std/access_token.inc.php`). It opens only page handles with `valid_for_token`, which answer with json (`src/pages/api.inc.php`). These pages can't be opened with a cookie
- `src/pages/mcp.inc.php` is the MCP server (`/mcp`). Its tools call the functions of these pages with `callApi()`, which check the rights. Answer with `answerApi()` there. What is written with a token is `PUB_LEVEL_SUGGESTED`, except for the project role `PROFILE_AGENT_PLANNER` (`src/std/planner.inc.php`)
- User activation via email links (TUID - temporary user ID)
- `Auth::user()` is the current user and throws an exception if nobody is logged in. Pages with `valid_for_anonymous`, and what they and mails use, need `Auth::userOrNull()`

**Dates and sums:**
- `getToday()`, `getClientDate()` and `getDaysLeft()` count in the time zone of the user. Never compare days with `gmdate('Y-m-d', time())`
- `Task::getMilestoneTasksSummary()` calculates the progress of milestones, add up seconds and round only what is shown

- `$effort->getDay()` is the day of an effort: durations belong to a day regardless of time zones
- `ItemPerson::getReminderTime()` decides when somebody is reminded of an unchanged item, for the list and the mails

**Costs:**
- Salaries and calculations (`INTERNAL_COST_FEATURE`, `STREBER_COSTS=1` with Docker) are `FieldCosts`, which only `Auth::canSeeCosts()` can read and change. `Effort::getCosts()` is the only place that calculates costs

**Few queries:**
- Don't query in a loop over a list. Load what the rows need before, e.g. `Person::loadByIds()`, `DbProjectItem::loadViewsOfUser()`, `Task::getAssignmentsOfTasks()`, `DbProjectItem::getVisibleObjects()` (checks rights), `Project::getAllByCompany()`, or once in the column of the list
- Prefer several simple queries to a big one
- `Person::getById()` ignores rights, only `getVisibleById()` checks them
- Queries with the membership `upp` need `upp.project = i.project`

**User rights** (defined in `config/defines.inc.php`):
- Bitfield-based rights system
- Rights defined as constants (e.g., `RIGHT_PROJECT_EDIT`)
- User profiles (Admin, PM, Developer, Client, etc.)
- Project-specific rights via ProjectPerson relationship

**Pub Levels** (publication levels):
- Control item visibility within projects
- `PUB_LEVEL_PRIVATE`, `PUB_LEVEL_OPEN`, `PUB_LEVEL_CLIENT`, etc.
- Each user has view/edit/create/delete/reduce pub levels per project
- `DbProjectItem::insert()` lowers the level of new tasks, comments, efforts and files to what the user may create, `update()` aborts on a level that is not allowed. Pages ask `$item->canSetPubLevel($level)` before

### Language & Translation

**Translation system:**
- Translation files in `/lang/` directory (de.inc.php, en.inc.php, etc.)
- Use `__('string')` function for translations
- The files in `/lang/` return their table, `setLang()` loads it into `Language`
- `Names::status()` etc. are the translated names of the constants in `config/defines.inc.php`
- Language set per user or from `DEFAULT_LANGUAGE` config
- Supports: English, German, French, Polish, Spanish, Italian, Swedish, Norwegian, Russian, Chinese, etc.

### Key Patterns & Conventions

**Naming:**
- Database table prefix via `DB_TABLE_PREFIX`
- Functions named after page IDs (e.g., function `taskView()` for page 'taskView')
- Classes use CamelCase (e.g., `DbProjectItem`)
- Member variables use snake_case (e.g., `$this->pub_level`)

**No global variables:**
- Never use `global`. What belongs to the whole page is a static property: `Auth`, `PageHandler`, `Page::$current`, `Request`, `Language`, `WikiContext`, `Errors`

**Types:**
- New and changed functions declare the types of parameters and return values. Leave other code as it is until you work on it anyway
- Ids and levels from requests or the database are strings: `int|string|null`, cast inside with `intval()`. Values nobody has checked, like tokens, are `mixed`
- Overriding methods need the types of their parent, e.g. `getById(): ?Task` for `?DbProjectItem`
- `PageHandler::abortWarning()` never returns. Fields are described with `@property` at the class, add new ones there
- PHPStan runs at level 5 without exceptions, constants need `define()` in lower case

**JavaScript:**
- No build step, no plugins. `page.js` connects the elements of all pages, `new Autocomplete()` shows suggestions, `makeEditable()` edits in place, `tasklist.js` drags tasks
- Never insert names with `.html()`, use `.text()`
- Dates: `Form_Date` and `Form_DateTime` use the date fields of the browser, `parseDate()` and `parseDateTime()` read them

**Security:**
- All GET/POST parameters filtered via `filterGlobalArrays()`
- Use `get('param')` function to retrieve parameters safely
- HTML entities escaped via `asHtml()`
- SQL: text and dates only as placeholder, `$dbh->prepare("... WHERE name = :name")->execute(array('name' => $name))`. Cast ids with `intval()`, sort with `asOrderBy()`
- Passwords, tokens and CSRF helpers are in `src/std/security.inc.php`. Pages that change data need `requires_token` (default for `PageHandleFunc` and `PageHandleSubm`)
- Cross-site scripting prevention configured via `CLEAN_REFERRED_VARS`

**From-Handle System:**
- Used to track page history and enable "back" navigation
- `PageHandler::defineFromHandle()` - Define current page as a from-handle
- `PageHandler::showFromPage()` - Return to previous page
- MD5 hash stored in temp files per user

**Your plan:**
- `getPlan()` in `src/std/plan.inc.php` returns what waits for the current user, `PlanBlock` shows it at home
- `$project->isCurrentUserInTeam()` and `$project->canBookEfforts()` decide which tabs and buttons are shown. Hiding is no protection, handlers have to check rights themselves
- `getDecision($item)` tells what the current user can decide about an item, `src/pages/decision.inc.php` accepts or rejects it. The comment with the reason gets the level of those who have to read it

**Layers (publication levels):**
- `src/std/layers.inc.php` shows them: `buildLayerBadge()`, `buildLayerStrip()` with links to move an item, `buildLayerSummary()` with everybody who sees it
- `canMemberSeeItem()` has to follow the same rule as `Project::validateViewItem()`
- `level_view` `PUB_LEVEL_ASSIGNED` shows only assigned tasks with their comments, files and milestone. The rule is only in `src/std/assigned.inc.php`. Each query with `i.pub_level >= upp.level_view` for tasks, comments, files or items needs `getSqlForAssigned()`
- `canAttachFiles($item)` also allows files for those who suggested a task or work on it. `validateFormCrc()` accepts the checksum of any own form, so never rely on it for rights
- `$project->isCurrentUserManager()` decides who gets "Seen by" and the page `projViewVisibility`

**Feedback Messages:**
- `new FeedbackMessage($text)` - Info message
- `new FeedbackWarning($text)` - Warning message
- `new FeedbackError($text)` - Error message
- `new FeedbackHint($text)` - Hint message
- Messages rendered in page header

**Item Change Tracking:**
- All item modifications logged to `itemchange` table
- Change highlighting for users (new/updated indicators)
- Item-person relationship tracks viewed state
- Diff rendering for wiki-style text fields

### Testing

- `tests/unit/`: PHPUnit, without database. `AutoloadTest.php` checks the class map and the includes with `tools/SourceFiles.php`
- `tests/smoke.py`: creates items, visits all pages, reports php errors, wrong escaping of names and inline scripts
- `tests/rights_test.py`: what people with different profiles can see and change, all languages
- `tests/levels_test.py`: every way to save an item, with each profile and publication level
- `tests/plan_test.py`: "Your plan" at home, and which tabs and buttons each profile gets
- `tests/visibility_test.py`: layers on pages, moving items, "Who sees what" compared with the real pages
- `tests/decision_test.py`: accepting and rejecting suggestions, approving completed tasks
- `tests/token_test.py`: access tokens and the profile Agent
- `tests/mcp_test.py`: the MCP server as an AI client uses it
- `tests/assigned_test.py [people|agents]`: the view "only what is assigned to me" on all pages, reporting tasks as done, the limit for suggestions
- `tests/planner_test.py`: what the profile Agent: Planner can plan and decide, and what stays with humans
- `tests/numbers_test.py`: sums, progress, due dates, efforts, exports and reminders compared with values calculated by hand, for a user in a distant time zone
- `tests/costs_test.py`: costs of projects, and that only `Auth::canSeeCosts()` reads and changes salaries
- `tests/queries_test.py`: pages must not need more queries with more projects, people or tasks
- `tests/security_test.py`: attacks. All python tests create data, only use them with a development installation

### Important Notes

**Customization:**
- NEVER edit `config/conf.inc.php` directly
- Use `config/customize.inc.php` to override settings
- Custom page implementations can be defined via `postInitCustomize()` function
- Example: `PageHandler::$hash['projView']->req = 'pages/custom_projView.inc.php';`

**Database Schema:**
- Item table is central - all project items reference it
- Two-table pattern: `item` table + specific table (e.g., `task`)
- `item.id` = `task.id` (shared primary key)
- Item types defined in `config/defines.inc.php` (e.g., `ITEM_TASK = 4`)

**Profiling:**
- Enable via `confChange('USE_PROFILER', true)`
- Use `measure_start('id')` and `measure_stop('id')` to track performance
- Results rendered in page footer

**Error Handling:**
- Errors logged to `errors.log` (configurable)
- Display level controlled via `DISPLAY_ERROR_LIST` and `DISPLAY_ERROR_FULL`

**Clean URLs (mod_rewrite):**
- Enable via `confChange('USE_MOD_REWRITE', true)`
- PageHandles define clean URL patterns via `cleanurl` parameter
- Example: `/123` instead of `/index.php?go=taskView&tsk=123`
