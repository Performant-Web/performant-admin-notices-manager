=== Performant Admin Notices Manager ===
Tags: admin notices, hide admin notices, dashboard notices, notifications, admin cleanup
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Gathers other plugins' admin notices into one screen with a count, instead of on every page. Core's update and security notices stay where they are.

== Description ==

Performant Admin Notices Manager is in development and not yet released.

Per-source rules: for one plugin or theme, choose "Keep where it is" and its notices stay on their own screen instead of being gathered. The default is to collect them. A rule only keeps a notice in place or collects it; it never hides a notice, never changes WordPress's own notices, and never overrides "Show everything".

Who gets a collected view: choose which roles have their notices gathered. Administrators always do. Users in other roles see notices where they were printed.

Where and how it shows: put Dashboard → Notices under Dashboard or Tools, show or hide its count bubble on the parent menu item, and list notices by source or newest first. The plugin never adds a notice, banner or admin-bar item of its own.

= What it cannot catch =

Some notices still show on their own screen, because they are not printed where this plugin can collect them:

* Notices printed outside the four notice hooks (for example during admin_init, in admin_head or in the footer).
* Notices added by JavaScript after the page loads.
* Notices in the block editor's own notice area.
* WordPress's own update, security and Site Health notices, error notices (unless you change the setting), and the message after your own action stay where they are on purpose.

To see every notice where it was printed, add ?perfnotices_show_all=1 to the address of any admin screen.

== Frequently Asked Questions ==

= Where do the notices go? =

They are held on one screen: Dashboard → Notices. The count and each notice are there, grouped by the plugin or theme that printed them.

= Why do I still see some notices? =

Some notices still show on their own screen, because they are not printed where this plugin can collect them:

* Notices printed outside the four notice hooks (for example during admin_init, in admin_head or in the footer).
* Notices added by JavaScript after the page loads.
* Notices in the block editor's own notice area.
* WordPress's own update, security and Site Health notices, error notices (unless you change the setting), and the message after your own action stay where they are on purpose.

To see every notice where it was printed, add ?perfnotices_show_all=1 to the address of any admin screen.

= Is there a WP-CLI command? =

Yes. Pass `--user=<id|login|email>` to the first two (add `--network` for the global list).

* `wp admin-notices list [--format=<table|json|csv|ids|count>]` shows the notices held for the user.
* `wp admin-notices dismiss <id>...` dismisses held notices; an unknown id dismisses nothing and exits with an error.
* `wp admin-notices show-all <on|off>` turns "show everything" on or off for the site.
* `wp admin-notices rule list` and `rule set <plugin:slug|theme:slug> <keep|collect>` manage the per-source rules; `wp admin-notices roles set <role>[,<role>...]` chooses who gets a collected view (administrators always do).

= For developers =

Two filters let code set the same choices as the settings screen. `perfnotices_source_rules` receives the per-source rules, keyed "plugin:slug" or "theme:slug". `perfnotices_capture_for_user` receives whether notices are collected for a user ID. Neither can override WordPress's own notices or "Show everything": if a filter tries, the result is ignored.

= How do I get help? =

Open Dashboard → Notices, scroll to Copy diagnostics, and paste that block into your support request. It has versions and settings, and no personal data. Nothing is sent anywhere by the plugin.

== Privacy ==

When a plugin shows an admin notice to a logged-in user, a copy is kept in that user's account so they can read it later on Dashboard → Notices. Notices can contain whatever the plugin printed. Nothing is sent outside this site.

Held notices are included in the WordPress personal-data export (Tools → Export Personal Data) and removed by its eraser (Tools → Erase Personal Data). The plugin suggests a paragraph for your privacy policy under Settings → Privacy.

== Changelog ==

= Unreleased =
* New: per-source rules: "Keep where it is" or "Collect" for each plugin or theme, with the filter `perfnotices_source_rules`.
* New: choose the roles whose notices are collected, with the filter `perfnotices_capture_for_user`.
* New: choose where Dashboard → Notices sits (Dashboard or Tools), whether the parent shows the bubble, and the list order (by source or newest first).
* New: Copy diagnostics and Site Health show the rules, collected roles and placement.

= 0.1.0 =
* In development.
* New: Dashboard → Notices has a Settings section for administrators: Show everything, Keep error notices where they are, and Keep data on uninstall.
* New: deleting the plugin removes its settings and every user's held and dismissed notices on every site, unless "Keep data on uninstall" is ticked on that site.
* New: held notices are included in the WordPress personal-data export and removed by its eraser; a privacy-policy paragraph is suggested.
* New: Dismiss and Restore on Dashboard → Notices work without JavaScript; an identical notice stays dismissed, a changed one is held again.
* New: Dashboard → Notices lists recently dismissed notices with Restore, and what the plugin cannot catch.
* New: a count bubble on Dashboard → Notices and on the Dashboard item shows how many notices are held for you; none when nothing is held.
* New: Dashboard → Notices shows the held notices grouped by source.
* Fix: HTML comments outside a notice (for example `<!-- plugin x -->`) are no longer counted as notices.
* New: WP-CLI: `wp admin-notices list`, `dismiss` and `show-all`.
* New: WP-CLI: `wp admin-notices rule list`, `rule set` and `roles set`.
* New: Copy diagnostics block on Dashboard → Notices and in Site Health → Info, with a warning when another notice manager is active.
* Fix: wp admin-notices dismiss with the same id twice dismisses it once and succeeds.
