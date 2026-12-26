# Strauss reference

Each plugin scopes `goodforge/foundation` with [Strauss](https://github.com/BrianHenryIE/strauss) into `vendor-prefixed/` (ADR 0005). This page is the reference for the config block every plugin keeps in its `composer.json`, the Composer scripts around it, and the release-time cleanup. The example values come from `custom-order-status-emails`. Another plugin changes only the three prefixes (derived from its namespace) and the slug in the `replace-textdomain` script.

## The `extra.strauss` block

```json
"extra": {
	"strauss": {
		"target_directory": "vendor-prefixed",
		"namespace_prefix": "GoodForge\\CustomOrderStatusEmails\\Vendor\\",
		"classmap_prefix": "GoodForge_CustomOrderStatusEmails_Vendor_",
		"constant_prefix": "GOODFORGE_COSE_VENDOR_",
		"packages": [
			"goodforge/foundation"
		],
		"update_call_sites": false,
		"delete_vendor_packages": false,
		"include_modified_date": false,
		"exclude_from_prefix": {
			"packages": [
				"woocommerce/action-scheduler",
				"freemius/wordpress-sdk"
			]
		},
		"exclude_from_copy": {
			"file_patterns": [
				"#goodforge/foundation/(?!src/)#"
			]
		}
	}
}
```

- `target_directory`: where the prefixed copy is written. `vendor-prefixed/` is git-ignored, built by `composer install` and by CI, and shipped in the zip. It gets its own `autoload.php`.
- `namespace_prefix`: prepended to every namespace of the scoped packages. `GoodForge\Foundation\Container\Container` becomes `GoodForge\CustomOrderStatusEmails\Vendor\GoodForge\Foundation\Container\Container`. Plugin code references the prefixed names explicitly.
- `classmap_prefix`: prefix for classes in the global namespace (rare for the foundation, needed for future third-party libraries).
- `constant_prefix`: prefix for constants defined with `define()` or `const` in the scoped packages.
- `packages`: the Composer packages to scope. Only `goodforge/foundation` for now. Pro adds libraries such as OpenSpout later.
- `update_call_sites`: `false`. Strauss never rewrites our own `src/`. The plugin names the prefixed classes itself, which keeps that code greppable.
- `delete_vendor_packages`: `false` for development, so `vendor/goodforge/foundation` stays available for `composer foundation:link`, the PHPCS ruleset and the shared config. The release build overrides it on the command line (see below).
- `include_modified_date`: `false`. Strauss does not write a "modified on" date into the license headers it adds, so builds are reproducible.
- `exclude_from_prefix.packages`: packages that are never renamed. `woocommerce/action-scheduler` and `freemius/wordpress-sdk` negotiate their own version across plugins and break when renamed (ADR 0005).
- `exclude_from_copy.file_patterns`: regular expressions on file paths. `#goodforge/foundation/(?!src/)#` skips everything in the foundation except `src/`. The `config/`, `docs/`, `js/`, `tests/` folders and the Composer files stay out of `vendor-prefixed/` and out of the zip. Strauss still reads `composer.json` to follow the foundation's dependency tree.

## Composer scripts

- `strauss:fetch`: downloads `bin/strauss.phar` (pinned to Strauss 0.32.0) when it is missing. The phar is not a `require-dev` package, so Strauss's dependencies never mix with ours. `bin/` is git-ignored and excluded by `.distignore`.
- `strauss`: runs `strauss:fetch`, then `php bin/strauss.phar`, then the text domain rewrite.
- `replace-textdomain`: `php vendor/goodforge/foundation/config/bin/replace-textdomain.php vendor-prefixed <slug>` rewrites the placeholder text domain `goodforge-foundation` to the plugin's slug in every PHP file of `vendor-prefixed/` (ADR 0015). In `composer.json` it is the last step of the `strauss` script. It must run after every Strauss run, because Strauss copies the files again from `vendor/`.
- `post-install-cmd` and `post-update-cmd` run `@strauss`, so `composer install` and `composer update` always leave a ready `vendor-prefixed/`.
- `foundation:link`: development only. Points `vendor/goodforge/foundation` at `../foundation` and re-runs Strauss (ADR 0006).

## Release-time vendor deletion

The zip must contain only the prefixed foundation. A raw `vendor/goodforge/foundation` copy would be dead weight and risks being loaded by mistake (ADR 0015). Strauss 0.32.0 has a command line flag for this, shown by `php bin/strauss.phar --help`:

```
--deleteVendorPackages[=DELETEVENDORPACKAGES]   Should original packages be deleted after copying? true|false [default: false]
```

The release workflow (`.github/workflows/reusable-release.yml`) therefore does this, in this order:

1. `composer install --no-dev --no-scripts`. The post-install `strauss` script is skipped so Strauss runs only once.
2. Everything that needs `vendor/goodforge/foundation`: `config/bin/check-version.php`, `npm run build` (webpack aliases `@goodforge/foundation` to `vendor/goodforge/foundation/js`), a copy of `js/` for the zip (WordPress.org guideline 4: human-readable source of the bundled admin shell, shipped under `assets/foundation/`), and a copy of `replace-textdomain.php`.
3. `composer run-script strauss:fetch`, then `php bin/strauss.phar --deleteVendorPackages=true`. Strauss copies and prefixes the foundation, removes `vendor/goodforge/foundation`, and drops its entries from the generated Composer autoload files.
4. `php <copy>/replace-textdomain.php vendor-prefixed <slug>`, run from the copy made in step 2, because the original is gone.
5. A smoke test requires `vendor/autoload.php` and `vendor-prefixed/autoload.php` and fails the build when either is broken.

The flag is preferred over `rm -rf vendor/goodforge/foundation`: Strauss also cleans the autoload data, and `composer dump-autoload` cannot be used afterwards, because Composer would still list the package in `installed.json`.
