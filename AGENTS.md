# Formcrier for WordPress: project guide

The WordPress plugin (slug `formcrier`) that sends form submissions to Formcrier from the server. It's a submodule of the Formcrier app at `plugins/wordpress`; the app's project guide (`AGENTS.md`) covers the API it talks to. Keep this file short and current.

## What it does

- Hooks each supported form plugin's "submitted" action (`src/Adapters`), builds a `Capture`, strips sensitive fields (`SensitiveDataFilter`) and queues it (`Queue`).
- Sends from the `{prefix}formcrier_queue` table on `shutdown`, after `fastcgi_finish_request()` where available, to `POST /api/v1/submissions` with the row's UUID as `Idempotency-Key`. Retries run on WP-Cron (1m, 5m, 30m, 2h, 6h). 401 and `plan_upgrade_required` stop sending (`Connection::blocked()`) until the key or plan changes.
- `FormSync` sends every form to `PUT /api/v1/forms/sync` (settings save, a minute after a form is saved, twice a day, and when the settings screen opens) and caches which are switched on. Switched-off forms aren't sent; unknown ones are, and Formcrier decides.
- Settings → Formcrier (`src/Admin/SettingsPage.php`, `views/settings.php`): the key (or `FORMCRIER_API_KEY` in wp-config), the site, per-form switches (`PATCH /api/v1/forms/{id}`), **Send test alert** (`POST /api/v1/test`), the script setting and recent sends (`Log`, no content).
- "The Formcrier script is also on this site" prints `window.formcrierServer = [adapter keys]` so the script leaves those forms alone (`ScriptGuard`).

## Rules

- **Refs and keys match the listener script** (`snippet/src/adapters` in the app), so Formcrier adopts the script's form when a site switches: `cf7-{id}`, `gf-{id}`, `nf-{id}`, `wpforms-{id}`, `ff-{id}`, `el-{widget id}`, `frm-{id}`. Field keys are the names on the page (`input_3`, `wpforms[fields][3]`, `form_fields[name]`, `item_meta[7]`, CF7 tag names, Ninja Forms field keys, Fluent name attributes). `form.plugin` is the adapter key.
- **`SensitiveDataFilter` is a copy of the app's.** `tests/Fixtures/sensitive-fields.json` is copied from the app; update both together.
- **WordPress.org rules:** PHP 7.4+, WordPress 6.2+ (`$wpdb->prepare()` with `%i` for every table name, nothing interpolated into SQL), no runtime Composer dependencies, everything escaped and translated (text domain `formcrier`), `check_admin_referer()` and `manage_options` in every action handler, no printed `<script>`/`<style>` tags or `style=""` attributes (the screen's CSS is `assets/settings.css`, enqueued on that screen only; `ScriptGuard` goes through `wp_add_inline_script()`), variables in `views/` prefixed `formcrier_`. `readme.txt` is the listing; its External services section must say what's sent.
- WordPress coding standards (tabs, `array()`), except PSR-4 file names. Hook arguments come from other plugins, so check their types.
- **WooCommerce orders aren't forms, but are sent as one:** a virtual form, ref `woocommerce-orders` (no script counterpart, so nothing to adopt). `Adapters\WooCommerce` alerts on `woocommerce_order_status_processing`/`_completed` only when `$order->is_paid()`, once per order (order meta `_formcrier_alerted`, and `Queue::push()`'s idempotency key, which makes the queue row's UUID the same every time for that order). The IP and browser are the customer's, from the order (left out for orders made in the admin, where they'd be the staff member's). HPOS compatibility is declared in `Plugin::boot()`, because `before_woocommerce_init` runs before adapters register. Bookly is not supported yet: Bookly Lite's source isn't published on WordPress.org and it documents no PHP hook for a new booking, so check what Bookly Pro provides before building it.
- Adding a form plugin: a class in `src/Adapters` implementing `Adapter`, registered in `Plugin::ADAPTERS` with the script's adapter key, plus pure helpers covered in `tests/Unit`.

## Commands

| Task | Command |
|---|---|
| All checks (PHPCS, PHPStan, PHPUnit) | `composer check` |
| Fix code style | `composer fix` |
| Test site (DDEV, WordPress plus the free form plugins) | `bin/test-site`, then https://formcrier-wp.ddev.site (admin / admin) |
| Release zip | `bin/build-zip` → `build/formcrier.zip` |

## Local testing

- The test site's DDEV project is `formcrier-wp`. `FORMCRIER_API_URL` is set in `.ddev/config.yaml` (DDEV rewrites `wp-config.php`, so don't put it there), and `.ddev/docker-compose.formcrier-api.yaml` routes `api.formcrier.ddev.site` through DDEV's router to the app.
- The plugin is **bind-mounted** into `wordpress/wp-content/plugins/formcrier`. Don't symlink it: WordPress then maps every path under the project to this plugin, and other plugins (WPForms) refuse to load.
- DDEV on macOS syncs with Mutagen; run `ddev mutagen sync` if a change doesn't show.
- Develop in `~/www/formcrier-wordpress` (DDEV won't run a project inside the app's), and update the app's submodule pointer after pushing.
