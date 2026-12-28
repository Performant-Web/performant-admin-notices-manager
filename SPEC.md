# SPEC: Performant Admin Notices Manager

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-admin-notices-manager` (free on WordPress.org: not confirmed, the plugin URL redirected to search when checked 2026-12-25; recheck before submission) |
| Status | approved 2026-12-25 |
| Category | site-health-performance |
| Last updated | 2026-12-28 (v0.2 added; release text and §14 checked against the code) |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-quiet-admin.md` (figures of 2026-12-25) |
| Prefix | `perfnotices_` (options, user meta, hooks); namespace `Performant\AdminNoticesManager`; CLI `wp admin-notices` |

## 1. One-liner

Gathers other plugins' admin notices into one screen with a count, instead of on every page. Core's update and security notices stay where they are.

(146 characters.)

## 2. The problem and who has it

Plugins and themes print notices at the top of wp-admin: promotions, "rate us", setup nags, warnings. They push the page down on every screen and hide the few that matter. The owner ignores all of them, including the one that says a payment failed or a licence ended.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner or admin | A clean wp-admin, without missing a notice that needs action | Screens are clear; the count tells them something is waiting; nothing important disappears |
| Agency or developer | Hand a client a quiet dashboard | Works with any plugin without a rule per plugin; easy to switch off |

## 3. Evidence: the pains we fix

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | Notices crowd every screen: "Admin notices ... overwhelmed ... the WordPress dashboard is below the scroll" (a competitor's own description) | [Admin Notices Manager](https://wordpress.org/plugins/admin-notices-manager/) | Notices move to one screen (F1, F2) |
| P2 | The leading hider "Adds more notices than it removes" and "Plugin adds an admin notice to dashboard." (1-star review titles; bodies not read) | [reviews](https://wordpress.org/support/plugin/disable-admin-notices/reviews/?filter=1) | We never print a notice of our own, anywhere (§6.1) |
| P3 | "Not working (or only for PRO)" and "start collecting money…" (1-star titles) | same | All of it is free (§7) |
| P4 | "Doesn't work." Some notices are still shown | same | We capture each callback on the four notice hooks, and say in the plugin what we cannot catch (F6) |
| P5 | Hiding a notice you needed. The risk of every hider | [competitor's FAQ](https://wordpress.org/plugins/disable-admin-notices/#faq) says critical errors still show; a notice you hid can be restored | The count is never silently zero; error notices stay; everything is restorable; "show everything" (F3, F4, F5) |

Not found: forum threads asking to hide notices were not counted (§15).

## 4. Competitors and our angle

Public facts from each plugin's own page, read 2026-12-25.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Disable Admin Notices](https://wordpress.org/plugins/disable-admin-notices/) | 100,000+ | 2026-12-23 | 4.7 (370) | Hide all or selected notices; compact line; list of hidden notices with restore; also hides update notices and admin-bar items | 1-star titles above; it also hides update notifications, which is the opposite of our rule |
| [Admin and Site Enhancements](https://wordpress.org/plugins/admin-site-enhancements/) | 200,000+ | 2026-12-21 | 5.0 (424) | A suite; hiding notices is one feature of many | Not a focused tool |
| [Admin Notices Manager](https://wordpress.org/plugins/admin-notices-manager/) | 10,000+ | 2026-12-15 | 4.9 (21) | Captures notices to one place; count in the toolbar; per-type actions | Count sits in the admin bar |
| [Hide admin notices – Admin Notification Center](https://wordpress.org/plugins/wp-admin-notification-center/) | 7,000+ | 2026-01-26 | 5.0 (14) | Hides and collects | Last updated nearly a year ago |
| [Unnotifier](https://wordpress.org/plugins/unnotifier/) | 1,000+ | 2026-08-27 | 5.0 (5) | Hides notices | Small |

**Our angle in one sentence:** every notice from other plugins moves to one screen with a count, nothing core says about updates or security is touched, error notices stay put, and nothing is hidden without a way back.

**Parity with the closest competitor's free version** (Admin Notices Manager, plugin page read 2026-12-25; its free plugin's code not read):

| Their free version | Ours (v0.1 / later / not doing) | Where (§ or F-number) |
| --- | --- | --- |
| Capture notices automatically into one place | v0.1 | F1, F2 |
| Count of new notices | v0.1: a bubble on our menu item (their count is in the toolbar) | F2, §9 |
| Core and system notices stay shown | v0.1 | §6.2, F1 |
| Customise where and how notices show | later: one place only in v0.1 | §7 |
| Per-type action for notices | not doing in v0.1: one rule for all (collect), plus "keep errors in place" | F4 |
| Capture notices with custom types | v0.1: any markup is kept as printed | F1 |
| (Leader) hide all or selected notices | v0.1: collect all; hiding per notice is "Dismiss" | F3 |
| (Leader) list of hidden notices with restore | v0.1 | F3 |
| (Leader) hide update notifications | not doing: never, §6.2 | §6 |
| (Leader) hide admin-bar items, block ad redirects | not doing: other jobs | §7 |

**Parity, v0.2** (rows added; the row "Customise where and how notices show" above is built here):

| Their free version | Ours | Where |
| --- | --- | --- |
| Customise where notices show (**v0.2**) | v0.2: choose which menu our screen sits under, and whether the parent shows the bubble; still one place | F12 |
| Customise how notices show (**v0.2**) | v0.2: the panel lists by source (as in v0.1) or newest first | F12 |
| Per-type action for notices (**v0.2**, the "later" half of the row above) | v0.2: per plugin or theme, "keep where it is" or "collect"; not per notice type | F10 |
| Who sees the collected view (**v0.2**; not a row in their free version, taken from §7 "per-role views") | v0.2: choose which roles have notices collected | F11 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | admin notices manager |
| Tags (up to 5) | admin notices, hide admin notices, dashboard notices, notifications, admin cleanup |
| Other phrases for the readme | "remove admin notices", "hide plugin notices", "disable admin notices", "clean wp-admin" |

How these were chosen: the phrases in the competitors' names and descriptions (§4). No search-volume data was available. The name "Admin Notices Manager" is also an existing plugin's name; the "Performant" prefix is ours (NAMING.md).

## 6. Must never

1. **Never print a notice, banner, upsell, rating request or admin-bar item of our own,** on any screen, even after activation (design-guidance 6). Our only visible footprint outside our screen is the count bubble on our menu item (§9).
2. **Never hide core's notices:** anything printed by a callback defined in `wp-admin/` or `wp-includes/`, so update, security, PHP and WordPress version notices and Site Health keep showing, and the same for the update notices in the Plugins and Updates screens.
3. **Never hide a notice by CSS only.** A notice is either printed where it was, or not printed there and held by us (F1).
4. **Never lose a notice silently.** Every notice removed from a screen is in the held list or the dismissed list, and the bubble count equals the held list (F2, F3).
5. **Never make the count zero when something is held.** If capture fails (an error inside a callback, memory or time), the notice is printed where it was (fail open).
6. **Never hide an error notice in the default setting** (class `notice-error`; setting "Keep error notices where they are", on by default, F4).
7. **Never hide the result of the user's own action:** success notices stay in place on a request that is a POST or carries a result parameter (`settings-updated`, `updated`, `message`, `saved`, and the ones core's own screens use for a result: `deleted`, `trashed`, `untrashed`, `activate`, `deactivate`, `update`, `activated`, `activate-multi`, `deactivate-multi`, `locked`, `attached`, `detach`; only the names are read; the list is `KeepInPlaceRules::RESULT_PARAMS`) (F4).
8. **Never edit, deactivate or change another plugin or its settings** (STANDARDS N9). We change only what a notice callback prints, through its own hook.
9. **Never send anything off the site.** No telemetry; no outside request of any kind (§13).
10. **Never add work on the front end** (F8). Nothing is hooked unless `is_admin()`.
11. **Never run captured markup with more power than it had.** A held notice is shown through `wp_kses` (§13); scripts and forms are removed, and the panel says so and links to the screen where the notice came from.
12. **Never block "show everything":** the switch works when settings are broken, from a constant, a setting, or a one-request link (F5).

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Capture notices from `admin_notices`, `all_admin_notices`, `network_admin_notices`, `user_admin_notices`, per callback | yes |
| Show who printed each (plugin, theme, unknown) | yes |
| Panel: held notices grouped by source, with count; Dismiss; Restore | yes |
| Count bubble on our menu item (and its parent) | yes |
| Core, Site Health, error notices (default), result-of-action notices stay in place | yes |
| "Show everything" switch: setting, `PERFORMANT_NOTICES_SHOW_ALL` constant, `?perfnotices_show_all=1` for one request | yes |
| "What we cannot catch" list on the screen and in the readme | yes |
| Copy diagnostics (CORE C8), including the list of callbacks seen | yes |
| WP-CLI: `wp admin-notices list`, `dismiss`, `show-all on|off` | yes |
| Multisite: works in each site admin and in network admin | yes |

**Scope, v0.2** (the "later" lines of the list below, written as features; each line is **v0.2**):

| Capability | In v0.2 |
| --- | --- |
| Per-source rules: for one plugin or theme, "keep where it is" (never "hide": the choices are collect, the default, or keep in place) (F10) | yes, **v0.2** |
| Per-role views: choose the roles whose notices are collected; other roles see notices where they were (F11) | yes, **v0.2** |
| Choosing where our screen appears (Dashboard or Tools) and how it lists (by source, or newest first); no notice, banner or admin-bar item is ever added (F12) | yes, **v0.2** |
| Rules only keep things in place or collect; none can hide a notice, touch core's (§6.2) or override "Show everything" (§6.12) | yes, **v0.2** |

**Not doing (v1), and why:**

- Per-plugin rules, per-role views, choosing where notices appear: not evidenced as needed; later.
  - **v0.2:** now written as F10, F11 and F12 (§8). The line above stays as it was for v0.1.
- Hiding update notifications, admin-bar items, or blocking ad redirects: other jobs; never for updates (§6.2).
- Catching notices printed by JavaScript, in the block editor's own notice area, or echoed outside the four hooks: cannot be done safely without CSS-only hiding (§6.3); listed to the user (F6).
- Notices on the front end: none exist.

## 8. User flows and acceptance criteria

Fixture for all flows: three test plugins that print a notice on `admin_notices` (one info, one warning, one error), one that prints on `network_admin_notices`, one that echoes on `admin_init`, one that prints a notice only for administrators, and a core update notice.

1. **F1: Capture.** Visit any admin screen → other plugins' notices are not printed there; core's are.
   - [ ] Given three plugins print info and warning notices, when an administrator opens Dashboard, then those notices are absent from the page HTML (not hidden by CSS) and the core update notice is present.
   - [ ] Given a callback registered as a closure, a static method and a function in a theme, when the screen loads, then each is captured and attributed (plugin slug, theme, or "unknown").
   - [ ] Given a callback throws an exception, when the screen loads, then the page still renders, that callback's notice is not lost (it prints where it was), and the error is in the debug log only.
   - [ ] Given the hook has callbacks in priority order, when captured, then the remaining callbacks keep their order and none runs twice.
2. **F2: Count and panel.** Held notices appear in the panel, and the bubble shows how many.
   - [ ] Given 3 held notices, when any screen loads, then the menu bubble shows 3.
   - [ ] Given the panel opens, then each notice shows its source, markup as printed (after §13 sanitising), and a Dismiss button; a notice with a link that carries a nonce still works when clicked.
   - [ ] Given a held notice contains a form, a script or an inline event handler, when shown, then those are removed and "Open where it came from" links to the original screen.
   - [ ] Given no notices are held, then no bubble is shown and the panel says so.
   - [ ] Given 60 distinct notices arrive for one user, then at most 50 are kept, oldest dismissed-first; the panel says how many were dropped (§9).
3. **F3: Dismiss and restore.**
   - [ ] Given a held notice, when the user clicks Dismiss (with JavaScript off too), then it leaves the held list and the count drops by one.
   - [ ] Given a dismissed notice is printed again with identical content, then it is not held again; given its content changes, then it is held again.
   - [ ] Given the user opens "Recently dismissed", when they click Restore, then it is held again and counted.
   - [ ] Given a user without the capability a notice needed (an editor), then they never see or hold a notice captured for an administrator (storage is per user).
4. **F4: What stays in place.**
   - [ ] Given a plugin prints a `notice-error` and "Keep error notices where they are" is on (default), then it is printed on the screen and not counted; given it is off, it is held.
   - [ ] Given a POST request or `?settings-updated=true`, when a plugin prints a `notice-success` or `updated` notice, then it is printed in place.
   - [ ] Given core's `update_nag`, `maintenance_nag`, or a Site Health notice, then they are printed in place on every screen.
5. **F5: Show everything.**
   - [ ] Given the setting is on, or the constant is defined true, or the request has `?perfnotices_show_all=1` (user can `read`), then every notice prints where it was and nothing is captured for that request.
   - [ ] Given the settings option is corrupted or missing, then capture is off and notices print normally.
6. **F6: What we cannot catch.**
   - [ ] Given the panel opens, then it lists plainly: notices printed outside the four hooks, by JavaScript, or in the block editor notice area still show on their screen.
   - [ ] Given the fixture plugin that echoes on `admin_init`, then its text still shows and the panel does not claim to have captured it.
7. **F7: Switch off and remove.**
   - [ ] Given the plugin is deactivated, then every notice prints normally and held notices remain stored; on uninstall they are deleted (§14).
8. **F8: Cost.**
   - [ ] Given a front-end page, then our plugin adds 0 queries and 0 bytes and registers no hooks beyond the plugin header.
   - [ ] Given an admin screen, then the budget in §10 holds.
9. **F9: WP-CLI.**
   - [ ] Given `wp admin-notices list`, then it prints held notices for the given `--user`; `dismiss <id>` and `show-all on|off` work and exit non-zero on a bad id.

**v0.2 flows** (same fixture as above, plus a second user with the editor role):

10. **F10: Per-source rules (v0.2).** Settings → "Plugins and themes": one row per source seen in the diagnostics list (`seen`), with "Collect" (default) or "Keep where it is".
    - [ ] Given the rule for the plugin that prints the info notice is "Keep where it is", when the Dashboard loads, then that notice is printed in place, is not counted, and other plugins' notices are still held.
    - [ ] Given a rule names core (source "core") or an unknown slug, then it has no effect for core (still in place by §6.2) and the settings screen shows core's row as fixed.
    - [ ] Given "Show everything" is on in any of its three ways, then rules are ignored and everything prints in place (§6.12).
    - [ ] Given a rule for a plugin that was removed, then the row stays, labelled "removed plugin", until the user deletes the rule; it never errors.
    - [ ] Given the settings are saved by a user without `manage_options`, or with a bad nonce, then nothing changes and the user sees the error state below.
    - Empty state: "No plugin or theme has printed a notice yet." Error state: "Rules were not saved: <cause>. Nothing was changed." Permission: `manage_options` to change; others see no rules screen.
    - [ ] Given a notice already held for a source whose rule changes to "Keep where it is", then it stays in the held list and can be dismissed (never lost, §6.4); only new notices print in place.
11. **F11: Per-role views (v0.2).** Settings → "Who gets a collected view": a checkbox per role, all on by default.
    - [ ] Given the editor role is unticked, when the editor opens a screen, then plugins' notices print where they were, no bubble shows, and nothing is stored for that user.
    - [ ] Given a user has several roles, then collection is on if any of their roles is ticked.
    - [ ] Given the administrator role, then it cannot be unticked (the box is fixed on), so the person who can change settings can always see the held list.
    - [ ] Given a role was unticked and a user of that role still has held notices, then they stay stored, the Notices screen still lists them (for `read`), and Dismiss and Restore still work.
    - [ ] Given a custom role that no longer exists is in the saved list, then it is ignored.
    - Empty state: no custom roles: only the built-in ones are listed. Error state: as F10. Permission: `manage_options`.
12. **F12: Where and how it shows (v0.2).** Settings → "Appearance": screen under Dashboard (default) or Tools; bubble on the parent item on or off; list by source (default) or newest first.
    - [ ] Given the screen is moved to Tools, then it is reachable there, the old Dashboard entry is gone, the bubble is on the new item, and old links to the screen still open it (the old `page` slug is unchanged).
    - [ ] Given "bubble on the parent" is off, then only our own menu item shows the count, and the count equals the held list (§6.5).
    - [ ] Given "newest first", then the held list is one list ordered by first seen, with the source on each notice; the count and the Dismiss and Restore actions are the same.
    - [ ] Given any choice, then no admin-bar item, banner or notice is added anywhere (§6.1), and `NoOwnNoticeTest` still passes.
    - [ ] Given the saved placement is not one of the two allowed values, then the defaults are used.
    - Empty state: unchanged ("Nothing is held"). Error state: as F10. Permission: `manage_options` to change; `read` to use the screen.
13. **F13: WP-CLI for the new settings (v0.2).**
    - [ ] Given `wp admin-notices rule set <source> keep|collect` and `rule list`, then they change and show the per-source rules; a bad source or value exits non-zero.
    - [ ] Given `wp admin-notices roles set <role>[,<role>...]`, then collection is on for exactly those roles plus administrator; an unknown role exits non-zero.

## 9. Design

**Components** (one job each):

| # | Component | Job | Depends on |
| --- | --- | --- | --- |
| 1 | `Bootstrap` | C1: requirement check, admin-only boot | none |
| 2 | `HookWatcher` | At the start of each of the four hooks, takes the other callbacks off the hook for this request | Bootstrap |
| 3 | `SourceResolver` | Works out where a callback lives (core, plugin slug, theme, unknown) from its file path, with reflection; cached per request | HookWatcher |
| 4 | `KeepInPlaceRules` | Decides whether a callback or a captured notice stays where it is (§6.2, 6.6, 6.7, show-all) | SourceResolver, Settings |
| 5 | `Capturer` | Runs a callback with output buffering; on any error prints its output as it was | HookWatcher |
| 6 | `NoticeParser` | Reads the class, type and text of captured markup; builds a stable hash | Capturer |
| 7 | `Store` | Held and dismissed lists per user (§9 data), cap, write only on change | NoticeParser |
| 8 | `Sanitiser` | `wp_kses` allow list for showing held markup | Panel |
| 9 | `Panel` | The screen: held list, dismissed list, "cannot catch" list, settings | Store, Sanitiser, C3 |
| 10 | `Badge` | The count bubble on the menu item | Store |
| 11 | `DismissHandler` | `admin-post` handlers for Dismiss, Restore (nonce, capability) | Store |
| 12 | `Settings` | C2: the two settings and the constant | none |
| 13 | `ShowAll` | The three ways to switch everything on, evaluated first | Settings |
| 14 | `Diagnostics` | C8 block with versions, settings, callbacks seen last | Store |
| 15 | `Cli` | `wp admin-notices` | Store |
| 16 | `Lifecycle` | C12: uninstall registry, versioned migrations | none |
| 17 | `Privacy` | C13: personal-data exporter and eraser for the held and dismissed lists, privacy-policy text | Store |
| 18 | `SourceRules` (**v0.2**) | Reads the per-source rules and answers "keep in place?" for a source; used by `KeepInPlaceRules` | Settings, SourceResolver |
| 19 | `RoleRules` (**v0.2**) | Answers "is collection on for this user's roles?"; administrators are always on | Settings |
| 20 | `Placement` (**v0.2**) | Chooses the parent menu for our screen, whether the parent shows the bubble, and the list order for `Panel` | Settings |
| 21 | `SettingsForm` (**v0.2**) | The v0.2 settings sections (today "Plugins and themes") and the `perfnotices_save_rules` `admin-post` handler: nonce, `manage_options`, every value checked against its allowed list, nothing written on failure | Settings, SourceResolver, Store |
| 22 | `CliSettings` (**v0.2**) | What `wp admin-notices rule set` and `roles set` write: keys and roles checked, at most 200 rules, nothing written on failure; used by `Cli` | Settings, SourceResolver, SourceRules |

`Settings` (component 12) gains the keys below, `KeepInPlaceRules` asks `SourceRules` and `RoleRules` after the rules of §6, and `Panel`, `Badge` and `Cli` read `Placement`; the v0.1 job lines above are unchanged. No new Composer or npm dependency.

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Settings: `show_all` (bool), `keep_errors` (bool), `keep_data` (bool, keep data on uninstall) | option `perfnotices_settings`, autoload yes | off, on, off | yes |
| Held notices per user: id, hash, source, type, sanitised-on-read markup, `url` (the admin screen where it was first held, relative to the admin URL, without `_wpnonce` and `perfnotices_show_all`), first seen; max 50, each at most 10 KB (longer ones are cut and marked); plus an `archive` of the newest 20 dismissed ones, so Restore has their markup; plus `seen`, the source and hook (no markup) of the callbacks taken off on the last request that changed this list, at most 100, for diagnostics | user option `perfnotices_held` (per site; network admin uses the global form) | empty | yes |
| Dismissed per user: hash, time; max 200, entries older than 90 days dropped | user option `perfnotices_dismissed` | empty | yes |
| Schema version | option `perfnotices_version`, autoload yes | none | yes |
| **v0.2** Source rules: map of source slug to `keep` (a source with no entry is collected); plus the label last seen, for removed plugins; at most 200 entries; no personal data | in option `perfnotices_settings` as `source_rules` | empty | yes (with the option) |
| **v0.2** Roles collected: list of role slugs | in option `perfnotices_settings` as `capture_roles` | all roles | yes (with the option) |
| **v0.2** Placement: `menu_parent` (`index.php` or `tools.php`), `bubble_parent` (bool), `order` (`source` or `newest`) | in option `perfnotices_settings` | `index.php`, on, `source` | yes (with the option) |

v0.2 stores nothing per user and adds no option, table or user meta; it adds keys to the existing settings option. A missing key means its default, so an upgrade needs a version bump only (`Lifecycle`, §14).

**Hooks and REST:** no REST routes. `admin-post` actions `perfnotices_dismiss`, `perfnotices_restore` (nonce and `read`; each acts only on the current user's own list). Filters: `perfnotices_keep_in_place` (bool, callback, hook) so a developer can keep a notice visible; `perfnotices_sources` for attribution.

**v0.2 hooks:** filters `perfnotices_source_rules` (array, the rules before they are used) and `perfnotices_capture_for_user` (bool, user ID), so a developer can set either in code. Neither can override core (§6.2) or "Show everything" (§6.12); the result is ignored if it tries.

**Admin UI:** one submenu, Dashboard → Notices, capability `read` (every user who sees notices sees their own). Bubble on that item and on its parent Dashboard item, inside our own menu entries, none in the admin bar (design-guidance 6;). Panel states: empty ("Nothing is held"), loading (not needed: server-rendered), error ("Capture is paused: <cause>; notices are printing normally").


**v0.2 admin UI:** the Dashboard → Notices screen may sit under Tools instead (F12); same capability `read`, same slug. The settings area gains three sections: "Plugins and themes" (F10), "Who gets a collected view" (F11), "Appearance" (F12), all server-rendered, saved through `admin-post` with a nonce and `manage_options`. Their states are written in §8.

**Component → flows map:**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/HookWatcher`, `src/Capturer`, `src/SourceResolver` | F1, F6, F8 | administrator, editor |
| `src/KeepInPlaceRules`, `src/ShowAll`, `src/Settings` | F4, F5 | administrator |
| `src/NoticeParser`, `src/Store` | F1, F2, F3 | administrator, editor |
| `src/Panel`, `src/Sanitiser`, `src/Badge` | F2, F3, F6 | administrator, editor |
| `src/DismissHandler` | F3 | administrator, editor |
| `src/Cli` | F9 | CLI |
| `src/Diagnostics`, `src/Lifecycle`, `src/Plugin` (boot; the file header is `performant-admin-notices-manager.php`) | F5, F7 | administrator |
| `src/Privacy` | F7 | administrator |
| `src/SourceRules`, `src/Settings` (v0.2) | F10 | administrator |
| `src/RoleRules`, `src/Settings` (v0.2) | F11 | administrator, editor |
| `src/Placement`, `src/Panel`, `src/Badge` (v0.2) | F12 | administrator, editor |
| `src/Cli` (v0.2) | F13 | CLI |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| Admin screen with no change in notices | +1 query at most (reading the user's held list, usually already in the user meta cache: 0), 0 writes | query count test on the fixture |
| Admin screen when the notice set changes | +1 write | same |
| Admin screen with 30 callbacks on the four hooks | ≤ 10 ms added, measured nightly | nightly fixture run (row 109) |
| Our panel | ≤ 5 queries, held list rendered in ≤ 50 ms with 50 notices | test on the large fixture |
| Background work | none | no cron, no scheduled event |
| **v0.2** Admin screen, rules and roles read | +0 queries (the settings option is already loaded); a rule lookup is one array read per captured callback; inside the 10 ms line above | query count test on the fixture, nightly fixture run |
| **v0.2** Settings sections | ≤ 5 queries, rendered in ≤ 50 ms with 200 source rules | test on the large fixture |
| **v0.2** Front end | still +0 (F8): none of the three new components is loaded outside `is_admin()` | `FrontendCostTest` |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: the conflict set (§ factory profile), other notice managers (a second manager sees our output: if both are active the panel says so in the diagnostics), WooCommerce and its admin notices, Elementor, security and backup plugins.
- Multisite: supported. Site admin and network admin each capture their own hooks; the user's held list is per site, and network admin has its own.
- Block editor: legacy notices printed above the editor are captured like any other; notices created by JavaScript are not (F6). Classic editor: same as any screen.
- WooCommerce: not required. HPOS and checkout are not touched.
- Another plugin that removes or reorders callbacks on the four hooks after us: out of reach; its callbacks print as they would.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F1 | PHPUnit `CaptureTest` | notices from fixture callbacks (function, closure, static method) are absent from the output buffer and present in the store |
| P1, F1 | Playwright `capture.spec` | the Dashboard HTML has no third-party notice text, and the core update notice is present |
| P4, F1 | PHPUnit `FailOpenTest` | a throwing callback leaves its output in the page and the page renders |
| P5, F2 | PHPUnit `CountInvariantTest` | for random sets of notices, count equals held list length, and held plus printed equals all notices produced |
| P5, F3 | Playwright `dismiss.spec` | Dismiss with JavaScript off, identical reprint not held, changed reprint held, Restore |
| P5, F4 | PHPUnit `KeepInPlaceTest` | each rule in §6.2, 6.6, 6.7 on fixtures, including core's callbacks by file path |
| P5, F5 | PHPUnit `ShowAllTest` | setting, constant, query arg, and a corrupted option each print everything |
| P2 | PHPUnit `NoOwnNoticeTest` | with the plugin active, activated, upgraded, and on every screen, our code prints no notice outside our panel |
| P3 | Plugin Check, review | no locked feature, no upsell string, no outside request (QUALITY.md §3) |
| P4, F6 | Playwright `limits.spec` | the `admin_init` echo still shows; the panel lists the limits |
| F2 | PHPUnit `SanitiserTest` | script, form, `onclick`, `javascript:` href removed; nonce'd link kept |
| F7, §14 | PHPUnit `UninstallTest` | leftover scanner finds nothing after uninstall |
| F8 | PHPUnit `FrontendCostTest` | 0 added queries and no hooks on a front-end request |
| F9 | WP-CLI test | the three commands and their exit codes |
| F10 (**v0.2**) | PHPUnit `SourceRulesTest` | keep rule prints in place and is not counted; core row fixed; show-all beats rules; removed-plugin rule harmless; held notice stays held |
| F10 (**v0.2**) | PHPUnit `RulesSaveTest` | bad nonce and missing capability change nothing; the cap of 200 holds |
| F11 (**v0.2**) | PHPUnit `RoleRulesTest` | unticked role: nothing stored, no bubble; multi-role user; administrator always on; unknown role ignored; existing held list still works |
| F12 (**v0.2**) | Playwright `placement.spec` | screen under Tools, bubble placement, newest-first order, old URL still opens |
| F12 (**v0.2**), P2 | PHPUnit `NoOwnNoticeTest` (extended) | every combination of the three new settings adds no notice, banner or admin-bar item |
| F12 (**v0.2**), §6.5 | PHPUnit `CountInvariantTest` (extended) | count equals held list under every placement and order, and under random rules and roles |
| F10, F11 (**v0.2**), §6.12 | PHPUnit `ShowAllTest` (extended) | all three ways still print everything with rules and roles set |
| F13 (**v0.2**) | WP-CLI test | `rule set|list` and `roles set`, and their exit codes |

Edge cases to test: a notice with no class; a notice with nested notices; the same notice printed on two hooks; a 1 MB notice (cut at 10 KB); invalid UTF-8; a callback that calls `exit`; an AJAX or REST request (nothing captured); the user list at its cap; two users with different roles; multisite network admin; a plugin deactivated between two loads (its held notice stays, source shown as "removed plugin"); a callback that adds another callback while running.

v0.2 edge cases: a rule for a source whose slug looks like core's; two plugins with the same display name; 200 rules and one more; every role unticked except administrator; a saved placement value that is not allowed; a filter that returns a non-bool; a rule set while a notice from that source is held; a rule change on a multisite network (each site has its own; network admin has its own).

## 13. Privacy, security and outside connections

- **External requests:** none. No feature makes one. No telemetry.
- **Personal data:** held notices can contain whatever a plugin printed, such as an email address. They live in the user's own user option, are shown only to that user, are included in the WordPress personal-data exporter, and are removed by the eraser and by uninstall (CORE C13). Dismissed entries hold a hash and a time only. The exporter ("Admin notices held for you") gives one item per held and recently dismissed notice (source, type, first seen, status, screen, text), one page per site plus the global list; the eraser deletes every held and dismissed list of the user. Both are hooked on `admin-ajax.php`, where core runs them; nothing else is. A suggested privacy-policy paragraph is added on `admin_init`.

- **v0.2:** no new personal data, no new outside request. Source rules and roles live in the settings option; role slugs and plugin slugs are not personal data. The exporter and eraser are unchanged. New settings are saved with a nonce and `manage_options`, and every value is checked against its allowed list or the installed roles and sources before saving; output is escaped.
- **Capability and nonces:** the panel needs `read` and shows only the current user's list. Dismiss and Restore use `admin-post` with a nonce and act only on the current user's lists. Settings need `manage_options`.
- **Escaping:** held markup is filtered on output with `wp_kses` and an allow list: the tags in `wp_kses_post` plus `button`; no `script`, `form`, `input`, `style`, `iframe`, no event attributes, no `javascript:` links. Everything else printed by us is escaped. Storage keeps the original so the allow list can change.
- **Why show other plugins' markup at all:** it is what that plugin would have printed to the same user on the same screen.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** no output, no redirect, no notice (design-guidance 6). Capture starts on the next admin screen.
- **Upgrade:** versioned, idempotent migrations (CORE C12). From any released version the held lists stay.
- **Deactivate:** all notices print normally on the next screen; held notices and settings remain.
- **Uninstall:** deletes the settings option, the version record, and every user's held and dismissed lists, on every site, unless "Keep data on uninstall" is ticked (setting, off by default). The plugin stores no transients, tables or scheduled events; the registry in `src/Lifecycle.php` lists everything it stores.

- **v0.2:** Install: no change. Upgrade: a version bump only; missing keys read as their defaults, so nothing is migrated or deleted. Deactivate: rules and placement are kept in the settings option and have no effect while inactive. Uninstall: the new keys are inside the settings option, so they go with it; nothing new is registered.

## 15. Open questions

1. Which parameters mean "the result of an action" in core's own screens (`updated`, `deleted`, `trashed`, ...) and in the commonly used plugins? Core's screens: resolved by reading WordPress 7.2 (file and line in `KeepInPlaceRules::RESULT_PARAMS`, #25); `saved` is kept from the SPEC though no core screen reads it. Commonly used plugins: still open; the developer tests the fixture.
2. Which plugins print notices outside the four hooks (on `admin_init`, `admin_head`, footer), and does a short documented list help users? Not tested. Developer resolves with the fixture plus user reports after release.
3. Whether the callback-removal approach in `HookWatcher` keeps working with plugins that read `$wp_filter` directly. Developer resolves with a test on the three hooks.
4. Whether a captured notice with a "Dismiss" JavaScript button (`is-dismissible`) should keep its own button in the panel. Start without it; the developer confirms on the fixture.
5. Counts of forum threads asking to hide notices were not collected. Not blocking.
6. **v0.2:** Whether a per-source rule should match a plugin's slug, its folder, or both, when a plugin is renamed or moved. Start with the folder-based slug `SourceResolver` already gives; the developer confirms on the fixture.
7. **v0.2:** Whether moving the screen to Tools should keep a redirect from the Dashboard entry for bookmarks. Spec says the page slug is unchanged, so the old URL works; the developer confirms on multisite network admin.
8. **v0.2:** Which other roles should be offered in the list when a plugin adds custom roles. Start with all registered roles; the developer confirms with a custom-role fixture.

## 16. Sources

- Installs, ratings, dates: https://api.wordpress.org/plugins/info/1.2/, searches "admin notices", "hide admin notices", "notices", 2026-12-25.
- Plugin descriptions and FAQ: https://wordpress.org/plugins/disable-admin-notices/ and https://wordpress.org/plugins/admin-notices-manager/ (plugin API text), 2026-12-25.
- Reviews (titles only): https://wordpress.org/support/plugin/disable-admin-notices/reviews/?filter=1, 2026-12-25.
- `admin_notices` and its variants: https://developer.wordpress.org/reference/hooks/admin_notices/
