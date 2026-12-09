# TBT Students — Claude Code guidance

Keep this file concise. It is loaded at the start of every Claude Code session.

## Start here

- Work from the task rather than scanning the whole repository.
- Inspect `git status`, then use targeted search/read for the relevant class, AJAX action, selector, or shortcode.
- Do not read `README.md` by default; use it when the task needs product or architecture context.
- Do not change unrelated behavior, formatting, copy, or styling.

## Project basics

- WordPress 6.x plugin; PHP 8.0+.
- Pure PHP + vanilla JavaScript; no jQuery, build tools, CDN, or runtime dependency on other TBT plugins.
- Bootstrap: `tbt-students.php`.
- Server-side logic: `includes/`.
- Front-end assets: `assets/`.
- Shortcode: `[tbt_students]`.
- Management capability: `tbtstu_manage`.

## Scope to preserve

- The plugin does three core things: a teacher lists an existing student account, sets that student's overall CEFR level and five CEFR skill levels, and writes short profiles for students **and classes**.
- Class profiles (0.5.0) belong to TBT Notes classes and are for **groups (2+ students)** since 0.5.1: the Classes tab lists only the groups in Notes' own class list (`GROUP_MIN`, one raw member count via `class_member_count()`), a one-to-one class uses its student's own profile, and saving a class profile for fewer than 2 students is refused. Who may write a class's profile is Notes' manage-class rule (`TBT_Notes_Rest::user_can_manage_class()`), not Students' row ownership. Classes are created and deleted in Notes, never here.
- Needs analysis, placement tests, scores, and student-facing views are deliberately out of scope. Do not add placeholder tables, columns, screens, or abstractions for future features unless explicitly asked. In particular there is no placement-test column, and a column waiting for that feature is a column that will be wrong when it arrives.
- Finding a student is the library toolbar: a text search (name, email, Notes class) and a Sort dropdown (name, level band, Notes class) that groups the list and never hides anyone. Filtering by band or by skill is out of scope.
- The plugin is intentionally standalone. The one exception is an optional, read-only bridge to TBT Notes in the frontend class: `TBT_Notes_DB::get_class_for_student()` and, when Notes 1.27.0+ has it, `get_classes_for_student()` for a student's class names (`classes_available()` / `class_title()` / `class_titles()`); and, since 0.5.0, the teacher's classes (`TBT_Notes_Roster::classes_for_user()`, else `get_all_classes()` / `get_classes_for_teacher()`), class members (`get_class()`, `get_student_ids_for_class()`) and the class-manage check (`TBT_Notes_Rest::user_can_manage_class()`), all guarded and failing open to "no Classes tab" (`class_profiles_available()`, `classes_for_current_teacher()`, `user_can_edit_class()`, `class_payload()`). A student in several classes is searchable by all of them (`data-class`) and grouped by class under her home class only (`data-class-home`). Everything must keep working with Notes inactive; with Notes inactive the page has no tabs. Do not add any other dependency on Notes, Swipe, Register or Hub to solve a local task.

## Data and API invariants

- CEFR levels are stored as one of the canonical 25 strings from A0 through C2. The slider index is UI-only and must not be stored as the level.
- Reject values outside the canonical scale server-side.
- The five skills use that same scale. NULL means "not assessed", which is not A0.
- The overall level is the average of the skills that ARE set, unless `level_manual` is 1. Unset skills are ignored, not counted as A0: three set skills average over three.
- The average is computed in PHP (`TBT_Students_DB::average_of_skills()`) and WRITTEN INTO the `level` column on every save — never computed on read. `get_level()` is a published contract, so the column stays the one place the answer lives. The JS average is a preview of that one and must agree with it exactly; the server recomputes on save and the row repaints from the server's answer.
- `TBT_Students_DB::skills()` and `skill_column()` are the only place a skill key, label or column name is written down. The list crosses to JS through `wp_localize_script`, as `LEVELS` does.
- The public integration surface is read-only: `TBT_Students::get_level()`, `get_skills()`, `get_profile()` and `get_class_profile()`, plus the `tbt_student_level`, `tbt_student_skills`, `tbt_student_profile` and `tbt_class_profile` filters. The class → one student → nothing rule lives in each consumer, not in a Students helper — except that `get_class_profile()` itself returns `''` (before its filter) for a class with fewer than 2 students or when Notes can't say. Do not add a write API unless explicitly requested.
- One student belongs to one teacher in the current data model. Reassignment is remove + add.
- A teacher may modify only rows they own (`teacher_id`); administrators may modify any row.
- The broad customer-account search is a known limitation. Do not opportunistically redesign it during unrelated work.

## Namespacing and styling

- Keep plugin symbols isolated: `TBT_Students*`, `TBTSTU_*`, `tbtstu-*`, `.tbtstu-*`, and `--tbtstu-*`.
- Do not reuse another plugin's asset handle or CSS namespace merely because the visual design is similar.
- The plugin's token stylesheet is intentionally private/local to avoid cross-plugin registration races.
- Destructive and error colour comes from `--tbtstu-danger*`, never from `--tbtstu-maroon`. Maroon is the Learn English domain colour and its only remaining job is the level chip; the two hold the same hex for unrelated reasons and must not be merged.
- Domain colours (`--tbtstu-le`, `--tbtstu-gi`, `--tbtstu-pd`) appear only in the card's wash and its left spine, assigned from `user_id % 3` on a student card and `class_id % 3` on a class card. Never key that rotation on list position.
- Preserve existing Tool Hero behavior and the `hero` shortcode/filter override when working on page layout.

## Security rules

- Never commit credentials, secrets, `.env` data, or real server configuration.
- Preserve nonce + capability checks on AJAX actions.
- Capability alone is not ownership; keep teacher-row ownership checks on mutations.
- Sanitize/validate input and escape rendered output using existing WordPress patterns.

## Coding style

- Follow surrounding WordPress/PHP style and existing names rather than reformatting whole files.
- Prefer small local changes and existing helpers over speculative abstractions.
- Keep PHP as the source of truth for level definitions rather than duplicating the scale independently in JavaScript.
- Avoid adding external dependencies when the existing PHP/vanilla-JS stack is sufficient.

## Validation

For PHP changes, lint the changed files or the whole plugin:

```bash
find . -name '*.php' -print0 | xargs -0 -n1 php -l
```

For front-end JavaScript changes:

```bash
node --check assets/js/frontend.js
```

This repository has limited automated behavioral coverage. State clearly which WordPress, permissions, slider, or Divi behavior still needs a live/browser check.

## Git and deployment

- Treat `main` as the integration branch even if repository settings temporarily point elsewhere.
- Do not commit directly to `main`; use a focused feature branch unless explicitly instructed otherwise.
- Inspect the final diff before finishing.
- Code pushed to `main` triggers the FTPS deployment workflow.
- Markdown-only and `.github/**` changes are ignored by the automatic deploy trigger.
- Never alter deployment credentials or FTP paths unless the task is specifically about deployment.

## Context discipline

- Prefer targeted search + narrow reads over broad exploration.
- Summarize long output instead of pasting it when a short result is enough.
- At task completion, report what changed, what was checked, and any live verification still needed in a few bullets.
- For unrelated new work, prefer a fresh Claude Code session over carrying old session context forward.
