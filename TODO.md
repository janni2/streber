# Streber Modernization TODO List

This document provides a concrete to-do list for modernizing the Streber codebase, building upon the excellent `MODERNIZATION_PLAN.md`. It prioritizes actionable steps, starting with quick wins and security hardening.

## Phase 1: Quick Wins (Low Risk, High Impact)

These tasks can be done quickly and have a significant impact on code quality and developer experience.

- [ ] **Adopt PSR-12 Coding Style:** Run `vendor/bin/php-cs-fixer fix` to automatically format the entire codebase. This standardizes code style, making it more readable and consistent.
- [ ] **Use Short Array Syntax:** Replace all instances of `array()` with `[]`. This can be done automatically with `php-cs-fixer`.
- [ ] **Enable Strict Types in New Files:** Add `declare(strict_types=1);` to all new PHP files to enforce stricter type checking.
- [ ] **Replace `isset()` with Null Coalescing Operator:** Convert ternary operators using `isset()` to the more concise `??` operator.
  - **Example:** ` $value = isset($arr['key']) ? $arr['key'] : 'default';` becomes `$value = $arr['key'] ?? 'default';`
- [ ] **Update `.gitignore`:** Ensure all necessary directories and files (like `_settings/`, `_tmp/`, `vendor/`) are properly ignored.

## Phase 2: Security Hardening

Addressing security vulnerabilities is a top priority.

- [ ] **Implement Content Security Policy (CSP):** Create a strict CSP to prevent XSS attacks by controlling which resources can be loaded. Start with a reporting-only policy to gather information.
- [ ] **Enforce Prepared Statements:** Audit all database queries to ensure they are using prepared statements to prevent SQL injection. Replace any remaining `mysql_*` functions with their `mysqli_*` or PDO equivalents.
- [ ] **Add CSRF Protection:** Implement CSRF tokens on all forms to prevent cross-site request forgery attacks.
- [ ] **Secure Session Management:** Configure session cookies with `HttpOnly`, `Secure`, and `SameSite` attributes.
- [ ] **Update Dependencies:** Regularly run `composer update` to keep dependencies up-to-date and patch security vulnerabilities.
- [ ] **Add Password Hashing:** Ensure all passwords are hashed using `password_hash()` and `password_verify()`.

## Phase 3: Codebase Modernization

These tasks focus on improving the codebase's structure and maintainability.

- [ ] **Introduce Namespacing:** Gradually move classes into the `Streber\` namespace, following the PSR-4 autoloading standard. Use `class_alias()` for backward compatibility.
- [ ] **Refactor Global Variables:** Systematically replace global variables (`$auth`, `$PH`, `$g_config`) with a dependency injection container.
- [ ] **Add Type Hinting:** Add scalar and return type hints to functions and methods, starting with new code and then gradually adding them to existing code.
- [ ] **Replace `each()` with `foreach`:** The `each()` function is deprecated in PHP 7.2 and removed in PHP 8.0. Replace it with `foreach`.
- [ ] **Remove `get_magic_quotes_gpc()`:** This function is deprecated and removed in PHP 8.0. Remove all calls to it.
- [ ] **Adopt a Modern Error Handling Strategy:** Replace `trigger_error` with exceptions and implement a global exception handler.

## Phase 4: Tech Stack Upgrades

Upgrading the tech stack will improve performance and developer experience.

- [ ] **Upgrade to PHP 8.3:** The project is already using PHP 8.3, which is great. Ensure the codebase takes advantage of new features like constructor property promotion, attributes, and enums where appropriate.
- [ ] **Upgrade MySQL:** The `docker-compose.yml` uses MySQL 5.7. Upgrade to MySQL 8.0 to take advantage of performance improvements and new features.
- [ ] **Introduce a Modern Frontend Framework (Optional):** For new features, consider using a lightweight JavaScript framework like Vue.js or Svelte to create more interactive user interfaces.
- [ ] **Implement a Command-Line Interface (CLI):** Use a library like `symfony/console` to create CLI commands for common tasks like database migrations, cache clearing, and user management.
- [ ] **Adopt a Modern Routing System:** Replace the custom `PageHandler` with a modern routing library like `symfony/routing` or `fast-route` for better performance and flexibility.

This to-do list is a living document and should be updated as the modernization process progresses.
