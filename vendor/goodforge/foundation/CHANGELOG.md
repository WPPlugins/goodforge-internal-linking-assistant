# Changelog

All notable changes to `goodforge/foundation`. Versions follow SemVer; while in 0.x, a minor bump may break the API. Entries are grouped by Conventional Commits type.

## [0.4.1] - 2026-12-12

### Bug Fixes

- Review request: the message no longer speaks of "store owners", so it fits plugins for any site: "Enjoying %s? A short review on WordPress.org helps others find it." No API change.

## [0.4.0] - 2026-12-11

Additions for the Link Health plugins. Nothing changes for existing plugins unless they opt in.

### Features

- Database: `Database\Schema`, a base for a plugin's custom tables (`{$wpdb->prefix}goodforge_<short>_*`) applied with `dbDelta()`. It throws when a table is still missing, so the lifecycle manager logs the failure and retries. `LifecycleManager` takes an optional schema and applies it on a fresh install (before the install routine) and on every upgrade (after the migrations, before the version is stored), as ADR 0011 specifies. `suffixes()` feeds `Uninstaller` (ADR 0011).
- Admin: `Admin\SuitePage` and `Admin\SuiteTab`, one shared page for the plugins of a bundle, such as Tools > Link Health. The first plugin to load registers it; every plugin adds its tab through the `goodforge_suite_<suite>_tabs` filter with a versioned contract, so differently scoped foundation copies agree on one page (ADR 0023). The page title may be a closure, so plugins can translate it lazily.
- CLI: `Cli\Command`, a base for `wp goodforge <short> <command>` commands (registered only under WP-CLI, with description, synopsis, messages, error exit and a `Cli\Progress` bar). PHPStan reads a small local WP-CLI stub, `config/phpstan/wp-cli-stubs.php`.

### Continuous Integration

- Tests workflow: matrix entries without `wc` (or with `"wc": "none"`) run plugins without WooCommerce: it isn't installed or activated, and `hpos` is ignored. The default matrix and WooCommerce plugins are unchanged.

## [0.3.1] - 2026-12-09

### Bug Fixes

- Release workflow: mode `wporg` without the `SVN_USERNAME` and `SVN_PASSWORD` secrets no longer fails. It builds, checks and uploads the zip and skips only the WordPress.org deploy, with a warning. A plugin's first version is submitted by hand, and the SVN password only exists after approval.

## [0.3.0] - 2026-12-09

### Features

- WordPress.org review request on the plugin's own screens: plugin-defined usage threshold, "Maybe later" (30 days) and "Don't ask again" per user, gated on the install's first version. The uninstaller can now delete given user meta keys (ADR 0008, 0011).
- WooCommerce system status report section with the plugin's version, database and first-installed versions, migration error and plugin-defined rows (ADR 0009, 0014).
- Freemius bootstrap for Pro add-ons: one `fs_dynamic_init()` per product per request, a `goodforge_<short>_freemius_loaded` action and `is_paying()`. No SDK code inside (ADR 0013).

## [0.2.1] - 2026-12-09

### Bug Fixes

- Tests workflow: mount WooCommerce and the plugin with wp-env mappings, so WooCommerce lives at `wp-content/plugins/woocommerce` (wp-env names zip plugins after the zip file), and activate both explicitly.
- Tests workflow: skip Playwright's download of browsers other than Chromium, whose system libraries aren't installed.

## [0.2.0] - 2026-12-09

### Features

- Action Scheduler job queue and self-requeueing batch jobs (ADR 0010).
- Lifecycle manager with install and upgrade detection, ordered migrations (inline or queued), a run lock with retry backoff, and an uninstaller (ADR 0011).
- Nonce helper, logger (WooCommerce logger with an `error_log` fallback) and HPOS-aware order screen helper (ADR 0009, 0014).
- Shared GitHub Actions workflows: PHP CI, wp-env tests (PHPUnit in HPOS and legacy mode, Playwright) and release (Plugin Check, WordPress.org deploy or zip artifact), plus a version consistency check (ADR 0016, 0017).
- WordPress Playground blueprint template and Strauss reference.

### CI

- Main branch guard workflow and versioned pre-push hook (ADR 0020).

## [0.1.0] - 2026-12-09

### Features

- Plugin bootstrap: `PluginContext`, `Kernel`, runtime requirement checks with an inert-plugin admin notice (ADR 0001).
- Autowiring service container with service providers, hookable and conditional services (ADR 0002, 0003).
- Feature flags for dark launches (ADR 0003).
- Schema-validated `OptionStore` (ADR 0007).
- Admin page, asset loader and own-screen notices for React admin apps (ADR 0008).
- REST base controller with mandatory capabilities, and an `OptionStore` controller (ADR 0009).
- WooCommerce HPOS and block-checkout compatibility declarations and WooCommerce requirement (ADR 0014).
- React admin shell: `AdminShell`, `NoticesArea`, `SaveBar`, `ProTab`, `useOptionStore`, `readConfig` (ADR 0008).
- Shared PHPCS ruleset, PHPStan base config, webpack config with text-domain rewriting, Strauss text-domain script and local-link script (ADR 0015, 0016, 0018).
