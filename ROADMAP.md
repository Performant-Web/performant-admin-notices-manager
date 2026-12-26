# Roadmap

**Now: v0.1, then v0.2.** v0.1 is the free scope in SPEC §7 and every **v0.1** row of the parity table in SPEC §4. v0.2 is the **v0.2** scope in SPEC §7 and the **v0.2** parity rows: per-source rules (F10), per-role views (F11), where and how our screen shows (F12), and WP-CLI for them (F13). v0.2 issues do not wait for a release of v0.1 (Mike, 2026-12-25). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order, v0.1:** Milestone 1: `Lifecycle` and the lab (§12). Then the components of §9 in their listed order, each with the tests for the features it serves (§8): the logic before the screen that shows it. The admin screen, REST and WP-CLI follow the components they call. Copy diagnostics, the privacy tools, uninstall and the multisite suite come last. Anything in §6 Must never is tested in the same PR as the component it constrains.

**Build order, v0.2** (after the v0.1 milestones above, in this order; the logic before the screen):
1. `Settings` keys (`source_rules`, `capture_roles`, `menu_parent`, `bubble_parent`, `order`) with defaults, validation, and the version bump in `Lifecycle`.
2. `RoleRules` and F11 logic, with `RoleRulesTest` and the `ShowAllTest` extension.
3. `SourceRules` wired into `KeepInPlaceRules`, F10 logic, with `SourceRulesTest`.
4. `Placement`, then `Panel` and `Badge` reading it (F12), with `placement.spec` and the extended `NoOwnNoticeTest` and `CountInvariantTest`.
5. The three settings sections and their save handler (nonce, `manage_options`), with `RulesSaveTest`.
6. `Cli` additions (F13), the two filters, the §10 budget lines, and the `Diagnostics` rows for rules and roles. Anything in §6 Must never is tested in the same PR as the component it constrains.

**Next:** feedback from the first users, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships). Anything that sends data off the site, adds a dependency, stores new personal data, deletes or migrates data, or changes uninstall is not in v0.2; see the "Decisions for Mike" in the v0.2 pull request.
