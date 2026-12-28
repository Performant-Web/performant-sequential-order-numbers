# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4), then **v0.2** (the **v0.2** scope table in SPEC §7 and the **v0.2** rows in SPEC §4). v0.2 issues do not wait for a v0.1 release. The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: the transaction test that answers §15 question 2, then `Lifecycle`, `Counter\Counter`, `Counter\Transaction`, `Settings\Rules`, `Format\Label` and the settings screen (F1, F6, F7). Milestone 2: `Assign\Eligibility`, `Assign\Assigner`, `Assign\Triggers`, `Assign\Retry` (F2, F3). Milestone 3: `Display\NumberFilter`, `Search\AdminSearch`, `Search\TrackingLookup` (F4, F5). Milestone 4: `Audit\DeletionWatch`, `Admin\Status`, `Rest\Routes`, Copy diagnostics, the multisite and uninstall suites (F8, F9, F10).

**v0.2 build order** (after the v0.1 milestones): Milestone 5: `Settings\Rules` and `Rest\Routes` take the four new settings, and the suffix in `Format\Label` (F11). Milestone 6: `Format\DateStamp` and the date in `Format\Label` (F12). Milestone 7: the increment in `Counter\Counter`, with the parallel and rollback tests at increment 5 (F13). Milestone 8: `Format\Preview`, the preview on the settings screen, the upgrade test from v0.1 data (F14).

**v0.3** (after v0.2): reset by year, month or day (F15), allowed only when the label carries a date at least as fine as the reset (SPEC §7 v0.3 scope, §6.2 and §6.5). The planner files its build issues from SPEC.md.

**Next:** feedback from the first users, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
