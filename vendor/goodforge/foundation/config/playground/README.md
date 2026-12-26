# WordPress Playground blueprint template

`blueprint.template.json` is a [Playground blueprint](https://wordpress.github.io/wordpress-playground/blueprints) shared by every GoodForge plugin. It starts a site with WooCommerce, installs and activates the plugin from a zip, and creates sample data (3 simple products and 10 orders with mixed statuses, through the WooCommerce CRUD API) so a reviewer or visitor can try the plugin right away.

The file is a template, not a ready blueprint. Two tokens must be replaced before Playground can use it:

- `{{PLUGIN_ZIP_URL}}`: a public URL of the plugin zip to install, for example a release asset or the zip artifact of a CI run published somewhere reachable by Playground. Playground fetches it from the browser, so the URL must allow cross-origin requests.
- `{{LANDING_PAGE}}`: the admin path Playground opens after the setup finishes, for example `/wp-admin/admin.php?page=goodforge-cose`.

Replace the tokens with `sed` (or any templating step) and write the result next to the plugin's own docs:

```sh
sed -e 's#{{PLUGIN_ZIP_URL}}#https://...#' -e 's#{{LANDING_PAGE}}#/wp-admin/admin.php?page=goodforge-cose#' \
  config/playground/blueprint.template.json > blueprint.json
```

Open the result with `https://playground.wordpress.net/?blueprint-url=<URL of blueprint.json>`. The blueprint JSON can be validated against `https://playground.wordpress.net/blueprint-schema.json`.

Notes:

- The login step uses Playground's default `admin` / `password` account. The site lives only in the browser.
- The sample data step is idempotent per site start only: it creates new products and orders each time it runs, so it belongs in a fresh Playground, never in a real store.
- Order statuses used: pending, processing (2), on-hold, completed (3), cancelled, refunded, failed. A plugin that needs its own statuses can add a `runPHP` step after the plugin is activated.
