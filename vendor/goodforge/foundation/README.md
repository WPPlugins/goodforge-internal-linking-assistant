# goodforge/foundation

Shared foundation for GoodForge WordPress plugins: bootstrap and requirement checks, a small autowiring container, settings storage, a React admin shell, a REST base controller, WooCommerce compatibility helpers, and the shared QA and build configuration.

Private Composer package. Every plugin scopes its own copy with Strauss, so two GoodForge plugins on one site never share foundation code at runtime. Decisions and their reasons live in [`docs/adr/`](docs/adr/README.md). Step-by-step guides live in [`docs/guides/`](docs/guides/), for example the [first WordPress.org submission](docs/guides/first-wordpress-org-submission.md).

Requirements: PHP 8.1+, WordPress 7.0+. The `WooCommerce\` namespace requires WooCommerce 10.0+. Nothing else in the package references WooCommerce.

## Using it in a plugin

1. Require the package from the private repository (`composer.json`):

   ```json
   "repositories": [ { "type": "vcs", "url": "git@github.com:goodforge/foundation.git" } ],
   "require": { "goodforge/foundation": "^0.1" }
   ```

2. Configure Strauss under `extra.strauss`: target `vendor-prefixed`, namespace prefix `GoodForge\<Plugin>\Vendor\`, `update_call_sites: false`. Then run `config/bin/replace-textdomain.php vendor-prefixed <plugin-slug>` after Strauss. See `custom-order-status-emails/composer.json` for the reference setup.

3. Reference the **prefixed** classes, then boot:

   ```php
   use GoodForge\MyPlugin\Vendor\GoodForge\Foundation\Plugin\Kernel;
   use GoodForge\MyPlugin\Vendor\GoodForge\Foundation\Plugin\PluginContext;

   $context = new PluginContext( __FILE__, '1.0.0', 'my-plugin', 'mp', 'GoodForge\\MyPlugin', 'My Plugin' );
   ( new Kernel( $context, [ MyServiceProvider::class ], [ new WordPressRequirement( '7.0' ) ] ) )->run();
   ```

4. Build the admin app with the shared webpack config, which aliases `@goodforge/foundation` to `js/`:

   ```js
   module.exports = require( './vendor/goodforge/foundation/config/webpack.config.js' )( {
   	root: __dirname,
   	textDomain: 'my-plugin',
   	entries: { admin: './assets/admin/index.js' },
   } );
   ```

## Developing the foundation alongside a plugin

From the plugin root:

```sh
composer foundation:link   # install against ../foundation (symlink) via composer.local.json
composer strauss           # re-scope after changing foundation PHP
composer install           # back to the tagged release
```

## Quality checks

```sh
composer lint      # PHPCS: WordPress-Extra, WordPress-Docs, PHPCompatibilityWP 8.1-
composer analyse   # PHPStan level 8, phpVersion 8.1
composer test      # PHPUnit unit tests with Brain Monkey
```

## Branches and releasing

Work on `develop`; `main` holds releases only and moves only through merged pull requests (ADR 0019, 0020). After cloning, enable the pre-push hook that blocks pushes to `main`:

```sh
git config core.hooksPath .githooks
```

To release: add a dated `CHANGELOG.md` entry on `develop`, open a pull request from `develop` into `main` (`gh pr create --base main --head develop`), merge it with "Create a merge commit", then tag the merge commit:

```sh
git switch main && git pull --ff-only
git tag -a vX.Y.Z -m "vX.Y.Z" && git push origin vX.Y.Z
git switch develop
```

Commits, pull requests, merges and tags need the owner's approval.
