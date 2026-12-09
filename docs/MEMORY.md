# Project memory — ALfA FLN platform

> Working memory for anyone (human or Claude) picking this project up. Keep it short and current.
> Update it at the end of every piece of work, together with the docs, CHANGELOG and ER diagram.
> The same file is in `docs/MEMORY.md` of both repos; `CLAUDE.md` at each repo root points here.

_Last updated: 2026-12-09 · v0.2.0 (Phase 1a: logins, masters, accounts, reports) · schema v0.2.0_

## What we are building
Production version of the **ALfA teacher app** (prototype 3.4, a 31 MB offline single HTML file) for government primary schools (grades 1–5) running **ALfA — Accelerated Learning for All**, plus an admin/reporting side for the programme hierarchy. Hindi first, English second. Full prototype inventory: `01-feature-inventory.md`.

## Repos and stack (fixed by the product owner)
- `GETI-EDU/alfafln-frontend` — **React** (Vite 8, React 19, TypeScript) on **AWS Amplify**. Every login's screens live here (admin, officers, principal, teacher, student).
- `GETI-EDU/alfafln-admin` — **CodeIgniter 4.7** (PHP 8.3) **API only** on **EC2**.
- **RDS MySQL 8** · **S3** (+ CloudFront for content) · region ap-south-1.
- Domains: not decided yet (product owner will share).

## Logins (decided 2026-12-09)
- Roles: superadmin · state_admin · district_admin · block_admin · cluster_admin · principal · teacher · student.
- Username = 10-digit mobile (unique). Default password **`alfafln`** for every new account; **no forced change** (product owner's choice). Reset to default by an account above them.
- Forgot password = OTP over SMS via **MSG91** (registration/DLT in progress → `alfa.otpDebug = true` on local/staging shows the OTP).
- Student = **family login on the parent's mobile**, then pick the child (`users.guardian_id` → `guardians` → `students`).
- Hierarchy state → district → block → cluster → school, kept as masters; **only superadmin edits masters**; every account carries its full chain and sees only its area. Accounts can manage lower roles inside their area.
- WhatsApp = share links from the teacher's own WhatsApp. Parent consent = tick box + line on parent link (`guardians.consent_at`).

## How things are done
- API: `/api/v1`, envelope `{data, meta, error}`, JWT bearer (15 min) + rotating refresh token (30 days). Route filter `jwt:<roles>`; area limits via `AuthContext::chain()`; `Hierarchy::resolve()` fills a chain from its lowest level.
- Masters: one generic `MasterController`; each master is a small subclass (table, fields, rules, joins, scope map).
- DB: `docs/database/schema.sql` is the source. First migration loads the frozen copy `app/Database/Schema/schema_v0.2.0.sql`; every later change = new incremental migration + edit schema.sql + bump version + `python3 tools/er/build_er.py` + republish ER page (artifact slug `a1485b5d-ab7f-4caa-8980-f38592608c3b`, https://claude.ai/artifact/Lv7yw1zfmeNoBKLEJmqhm4).
- Front end: `src/api/client.ts` (auto refresh on 401), `auth/AuthContext.tsx`, `i18n/index.ts` (hi + en for every string), `components/HierarchyPicker.tsx` (cascading selects, locks levels above the user's area), console pages in `pages/console/`.
- Tests: `alfafln-admin/tests/smoke/smoke_api.py` (60+ API checks, runs in GitHub Actions with MySQL); `create_demo_accounts.py` makes one login per role (Vidisha, MP). Browser test was run locally with Playwright for every role.
- Every change: update docs, tick `04-roadmap.md`, add `CHANGELOG.md` line, update this file, copy `docs/` to both repos.

## Current state
- Built (v0.2.0, local, all checks passing): auth (login, refresh, logout, forgot/reset by OTP, change password), accounts for all roles, masters CRUD for 8 masters, lookups, reports drill-down, React console in Hindi/English, teacher & family landing pages, CI workflows, Amplify config, Nginx config, deploy script.
- Data: school list imported → 11 states, 28 districts, 257 blocks, 204 clusters, 27,838 schools.
- **Not yet pushed to GitHub**: GitHub is not connected to Claude in this workspace. Both repos are committed locally and ready to push.
- Next: push; AWS staging (EC2, RDS, buckets, Amplify); CSV bulk import of accounts; Phase 1b teacher onboarding; then Phase 2 (books, reader, today's class).

## Gotchas
- Packagist is blocked in Claude's workspace; PHP packages were installed from GitHub sources (`COMPOSER=composer.offline.json`). The committed `composer.json` is normal; CI/EC2 install from Packagist. No `composer.lock` committed yet — generate it on the first CI/EC2 install and commit it.
- Clusters exist in the source list only for Vidisha (MP). Other districts have no cluster level yet → reports show "Not assigned to a cluster"; superadmin can add clusters and move schools.
- 7 duplicate UDISE codes in the source list: the second school is kept with no UDISE and a note "[duplicate UDISE …]"; 372 schools have no UDISE; 2 rows had no school name (skipped); 1 exact repeat merged.
- A mobile can belong to only one account: a parent who is also a teacher needs a different number for the family login.
- In CI4, `CI_ENVIRONMENT = testing` switches to the `tests` DB group — CI uses `development`.
- The prototype is layered: later versions override earlier functions (`SCR.home` is defined 4 times). The **last** definition is the live behaviour.
- Hindi/Maths page notes exist only in Hindi; level titles have English in the prototype's `EN_T` map.
- Browser speech recognition works only on Chrome/Android.
