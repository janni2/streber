# TODO

Background and long-term ideas are described in [MODERNIZATION_PLAN.md](MODERNIZATION_PLAN.md).

## Done

- [x] Run with PHP 8.3
- [x] PostgreSQL driver and structure
- [x] Docker setup, unit tests for the driver, smoke test, static analysis

## Security (before running it publicly)

- [ ] Store passwords with `password_hash()`, upgrade old hashes at login
- [ ] Random login cookies, with `HttpOnly`, `Secure` and `SameSite`
- [ ] CSRF tokens for all forms and for links which change data
- [ ] Lock the installer once streber is installed
- [ ] Review all queries which are built from request variables
- [ ] Move `_settings`, `_tmp` and `_files` out of the document root
- [ ] Do not log function arguments, they might contain passwords

## Code

- [ ] Work off `phpstan-baseline.neon`
- [ ] Replace `strftime()` / `gmstrftime()`, which are deprecated
- [ ] Migrate existing MySQL data to PostgreSQL
- [ ] Test or remove the `mysqli` driver
- [ ] Port or remove the old SimpleTest suites

## User interface

- [ ] Replace jQuery 1.x
- [ ] Script error on the login page (autocomplete without search field)
- [ ] Usable on small screens, while keeping the look
