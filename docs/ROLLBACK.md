# Rollback

How to go back to an earlier version, what the plugin leaves in the database, and what deactivating stops. Each claim names the code that proves it.

## Going back to the previous zip

- Version 0.1.0 is the first release, so there is no earlier public version to return to. If you need to remove the plugin entirely, see "Removing the plugin" below.
- To go back to an earlier build you have as a zip: deactivate the current version, delete it, then upload the earlier zip under Plugins → Add New → Upload Plugin, and activate it.
- Held and dismissed notices and the settings are kept across upgrades (SPEC §14, `src/Lifecycle.php` `maybe_migrate`: migrations only add or record, and missing settings keys read as their defaults). Deleting the plugin is what removes them.
- Not checked: how an older build reads settings keys that a newer build added. Test that before relying on a rollback across a version that added keys.

## What the plugin stores

The complete list is `Lifecycle::registry()` in `src/Lifecycle.php`. Nothing else is written.

| Where | Name | What it holds |
| --- | --- | --- |
| Options table | `perfnotices_settings` | Settings: Show everything, Keep error notices where they are, Keep data on uninstall, per-source rules, collected roles, screen placement and list order. Loaded on every admin page. |
| Options table | `perfnotices_version` | The schema version the migrations last reached. |
| User meta, per site | `{prefix}perfnotices_held`, `{prefix}perfnotices_dismissed` (for example `wp_perfnotices_held`) | Each user's held notices, with their text as printed, and the dismissed notices as a hash and a time. |
| User meta, network and user admin lists | `perfnotices_held`, `perfnotices_dismissed` (no prefix) | The same lists for notices printed on the network admin and user admin screens. |

The plugin creates no database tables, schedules no cron events or Action Scheduler jobs, sets no transients and writes no files. It registers no deactivation hook and no activation output (`performant-admin-notices-manager.php`, `src/Plugin.php`).

## What deactivating stops

Deactivating does nothing to stored data. From the next admin screen:

- Other plugins' and themes' notices print where they were printed. Capture only runs while the plugin is loaded (`src/Plugin.php` `boot`, `start_capture`).
- The Notices screen, the count bubbles and the WP-CLI commands are not loaded.
- Held notices, dismissed notices and settings remain in the database, and come back when the plugin is activated again.
- WordPress's own notices print where they always did; this plugin never changed them.

## Removing the plugin

Deleting the plugin runs `uninstall.php`, which calls `Lifecycle::uninstall()`:

- On every site where "Keep data on uninstall" is off, it deletes `perfnotices_settings`, `perfnotices_version` and every user's `perfnotices_held` and `perfnotices_dismissed` on that site.
- The network and user admin lists follow the main site's "Keep data on uninstall" setting.
- If "Keep data on uninstall" is on for a site, that site's data stays. The setting is read per site.

To remove the data without deleting the plugin, use WP-CLI on each site: `wp option delete perfnotices_settings` and `wp option delete perfnotices_version`, then for each user `wp user meta delete <id> wp_perfnotices_held` and `wp user meta delete <id> wp_perfnotices_dismissed` (use your table prefix). Deleting the plugin does the same and is simpler.

## Checks

- `uninstall.php` and `src/Lifecycle.php` were read for this document; `tests/phpunit/UninstallTest.php` and `LifecycleTest.php` cover them.
- Nothing on a front-end request reads or writes these keys (SPEC §10, F8).
