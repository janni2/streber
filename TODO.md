# TODO

What has been done so far is summed up in [docs/migration.md](docs/migration.md).

## Done

- [x] Run with PHP 8.3
- [x] PostgreSQL driver and structure
- [x] Docker setup, unit tests for the driver, smoke test, static analysis

## Security

- [x] Store passwords with `password_hash()`, upgrade old hashes at login
- [x] Random login cookies, with `HttpOnly`, `Secure` and `SameSite`
- [x] CSRF tokens for all forms and for links which change data
- [x] Lock the installer once streber is installed
- [x] Review all queries which are built from request variables
- [x] Move `_settings`, `_tmp` and `_files` out of the document root (`STREBER_DATA_DIR`)
- [x] Do not log function arguments, they might contain passwords
- [x] Limit failed logins
- [x] Content-Security-Policy, scripts without inline code

## Code

- [x] Fix everything PHPStan reports at level 0
- [x] Replace `strftime()` / `gmstrftime()`, which are deprecated
- [ ] Migrate existing MySQL data to PostgreSQL
- [ ] Test or remove the `mysqli` driver
- [x] Port the old SimpleTest suites, see `tests/rights_test.py`

## User interface

- [x] Replace jQuery 1.x
- [x] Replace the old jQuery plugins
- [x] Script error on the login page (autocomplete without search field)
- [x] Usable on small screens, while keeping the look
- [x] Modern theme with the same navigation, the old look is still available as theme "Clean"
- [x] Dark colors for the modern theme, selected by the system
- [x] Dragging tasks on touch screens
- [x] Time tracking without d3 from d3js.org

## Next

- [x] Clean up unused files and code
- [x] Standard directory structure (`public/`, `src/`, `config/`, `lang/`)
- [x] Quick start with screenshots, see `docs/quick-start.md`
- [x] Apply the publication levels on every way to save an item
- [x] "Your plan" at home, hide pages and buttons without use for the person
- [x] Show the layers, move items out and back, "Who sees what"
- [ ] Decide how to develop streber further, see the proposal in `docs/direction.md`
