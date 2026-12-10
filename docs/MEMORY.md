# Project memory — ALfA FLN platform

> Working memory for anyone (human or Claude) picking this project up. Keep it short and current.
> Update it at the end of every piece of work, together with the docs, CHANGELOG and ER diagram.
> The same file is in `docs/MEMORY.md` of both repos; `CLAUDE.md` at each repo root points here.

_Last updated: 2026-12-10 · v0.4.12 (master database: schools + teachers import)_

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
- **Design = prototype 3.4 terracotta theme** (decision #21); teacher/student/sign-in screens ARE the prototype (decision #22): `#b8542b` primary, `#faf5ee` paper, `#2b2119` ink, Noto Sans Devanagari, pill buttons, blobs, Tina-Toto bubble, photo-wall sign-in. Never introduce the old green as the main colour (green `#2e8b57` only for success / children's practice). Compare new screens against the prototype before shipping.
- **Dates: always dd-mm-yyyy for users** (dd-mm-yyyy hh:mm for times) — screens, reports, CSV/Excel exports, PDFs, certificates, WhatsApp/SMS text. API + DB stay ISO `yyyy-mm-dd`. Front end: `src/lib/date.ts` (`fmtDate`, `fmtDateTime`, `parseDate`); back end: format with `date('d-m-Y')` only when the server itself writes user-facing text (PDFs, messages, exports). Decision #20.
- API: `/api/v1`, envelope `{data, meta, error}`, JWT bearer (15 min) + rotating refresh token (30 days). Route filter `jwt:<roles>`; area limits via `AuthContext::chain()`; `Hierarchy::resolve()` fills a chain from its lowest level.
- **Master database load** (v0.4.12, decision #28): `tools/master/prep.py <xlsx> <outdir>` → `schools-master.csv` (Places → Schools → Import) then `teachers-master.csv` (Accounts → Import teachers). Order matters: schools first. Teachers arrive **switched off**; Accounts → Sign-in: Switched off → pick a district → Switch on N. Temporary school code = `S-` + hex ALfA school id (`SchoolImporter::code()`); replace with the real UDISE in Edit. Workbook has head-teacher names and mobiles: never commit it or the CSVs.
- **Admin menu = top bar with dropdowns** (v0.4.11, decision #27): `src/layouts/Console.tsx` builds `top` links (Reports, Accounts, principal's Schools) and `groups` (Places, Teaching content, Settings); phones get the same groups in a drawer. Add new admin pages to a group there, not as a new top link. Row actions in lists = Edit + ⋯ `RowMenu`.
- Masters: one generic `MasterController`; each master is a small subclass (table, fields, rules, joins, scope map).
- DB: `docs/database/schema.sql` is the source. First migration loads the frozen copy `app/Database/Schema/schema_v0.2.0.sql`; every later change = new incremental migration + edit schema.sql + bump version + `python3 tools/er/build_er.py` + republish ER page (artifact slug `a1485b5d-ab7f-4caa-8980-f38592608c3b`, https://claude.ai/artifact/Lv7yw1zfmeNoBKLEJmqhm4).
- Front end: `src/api/client.ts` (auto refresh on 401), `auth/AuthContext.tsx`, `i18n/index.ts` (hi + en for every string), `components/HierarchyPicker.tsx` (cascading selects, locks levels above the user's area), console pages in `pages/console/`.
- Tests: `alfafln-admin/tests/smoke/smoke_api.py` (60+ API checks, runs in GitHub Actions with MySQL); `create_demo_accounts.py` makes one login per role (Vidisha, MP). Browser test was run locally with Playwright for every role.
- Every change: update docs, tick `04-roadmap.md`, add `CHANGELOG.md` line, update this file, copy `docs/` to both repos.

## Current state
- **Teacher + student sides run on the teaching engine (v0.3.0, decision #22, docs/08)**: the prototype's own screens in a frame at /login (all roles), /teach, /learn; storage per user via /me/app-state; children via /me/kids create students + family logins. Product owner wants it identical to the prototype — **never restyle engine screens; change behaviour only in public/proto/overrides.js; rebuild with tools/proto/build_engine.py**.
- **v0.4.0 dynamic**: content in DB (GET /content, editor at /console/content/*, superadmin) laid over the engine by overrides.js `applyContent`; events (POST /me/events) + app-state mirroring fill practice/quiz/lesson/home/level/attendance tables (Services/TeachingRecorder); reports count them live (`/reports/overview`, `/reports/learning`). See docs/08 "Content from the database" and "Recorded for reports".
- **Review on other PCs (v0.4.3, owner's actual need on 2026-12-10)**: `share-app.bat` (frontend) — Vite proxy `/api` → 8080, `VITE_API_BASE_URL=/api/v1`, LAN address or Cloudflare quick tunnel (`cloudflared.exe`, allowedHosts `.trycloudflare.com`). Aiven showed no free MySQL for this account (only Developer $5 / Professional $220), so the owner's "free live" deployment uses **TiDB Cloud free** (MySQL-compatible) + Render free (v0.4.4). TiDB: no FULLTEXT → InitialSchema strips it when VERSION() contains TiDB; TLS verified against the system CA bundle when DB_SSL_CA is empty (v0.4.5; before that no-verify got "Access denied" on Render although the password worked from the laptop's mysql client); port 4000; user `xxxx.root`. Never tested against TiDB from Claude's workspace.
- **LIVE since 2026-12-10 15:10**: website https://alfafln-web.onrender.com (Render static, `/api/*` rewritten to the API), API https://alfafln-api.onrender.com (Render Docker, Singapore, free), database TiDB Cloud Starter (free, Singapore). Deploys automatically when `apply-update.bat` pushes to Danish-creater. The Render dashboard is signed in inside Claude's browser pane (Danish-creater via GitHub) — Claude can read logs and create services there; the owner types secrets himself. Live data: 1 real school (GMS AINCHANBADA, UDISE 23310622502, Vidisha › Sironj) + demo logins 9100000001–06, 9100000077; full school list: the owner's first import stopped at 11,500 of 27,838 (16:58) — v0.4.9 import resumes/retries; cause found: hand-made inactive state "uttarpradesh" (code UP) blocked inserting "Uttar Pradesh" — renamed to "Uttar Pradesh", active (id 30001); importer now picks a free code on clashes. Owner must re-run the import to load the rest.
- Owner's UI rules (2026-12-10): tables must be tidy — place levels in separate columns (State/District/Block/Cluster/School), row actions = Edit + "⋯" menu (RowMenu, portal-rendered), form fields aligned (`.field{align-content:start}`, toolbar `align-items:flex-start`). Review every console page with screenshots after UI changes.
- **Deployment — prepared (decided 2026-12-10, owner: "deploy it on render")**: Render free Static Site (frontend render.yaml) + Render free Docker Web Service in Singapore (admin `Dockerfile`, `docker/entrypoint.sh` self-setup from env vars, render.yaml) + Aiven free MySQL with TLS (`DB_SSL`, `DB_SSL_CA`; Config/Database.php). Render can't see GETI-EDU until an org owner approves → owner pushes copies to his own GitHub with `push-to-my-github.bat` (remote `mine`; apply-update pushes there too). Guide: docs/07 "Render + Aiven".
- **Deployment alternative (written first, same day)**: AWS pilot, free tier, Mumbai, no domain yet. Amplify (website) + EC2 t3.micro Ubuntu 24.04 with Elastic IP (API at `https://<ip-dashes>.sslip.io`, Let's Encrypt via certbot) + RDS MySQL db.t4g.micro + private S3 bucket for the school CSV. Owner clicks in the AWS console; `deploy/ec2-setup.sh` does the server; guide = docs/07 "Pilot". Claude has no AWS access (no connector; never handle AWS keys). If Amplify cannot see GETI-EDU repos, use Deploy without Git + `build-for-amplify.bat`.
- Still to do from the "dynamic" ask: WhatsApp share links + /h/{token} parent page (home_assignments.link_token is stored), register uploads to S3, editing games-per-level.
- Built (v0.2.0, local, all checks passing): auth (login, refresh, logout, forgot/reset by OTP, change password), accounts for all roles, masters CRUD for 8 masters, lookups, reports drill-down, React console in Hindi/English, teacher & family landing pages, CI workflows, Amplify config, Nginx config, deploy script.
- Data: school list imported → 11 states, 28 districts, 257 blocks, 204 clusters, 27,838 schools.
- **GitHub**: v0.2.0 pushed by the product owner from his laptop (`Documents\alfafln`, merged with the initial README commits). Claude's GitHub app is requested on GETI-EDU but **waiting for an org owner to approve** — until then Claude hands changes over as patch files and the owner pushes.
- **Local run on the owner's laptop (Windows, Laragon portable at D:\laragon-portable, PHP 8.3, MySQL 8.4)**: DB `alfafln` created, migrated, seeded, 27,838 schools imported, superadmin 9000000001 created, API runs with `php spark serve`. Scripts: `alfafln-admin/setup-local.bat`, `start-api.bat`, `alfafln-frontend/start-local.bat`.
- Next: push; AWS staging (EC2, RDS, buckets, Amplify); CSV bulk import of accounts; Phase 1b teacher onboarding; then Phase 2 (books, reader, today's class).

## Gotchas
- Demo logins (9100000001–06, family 9100000077 with child Reena) exist only where `php spark demo:accounts` was run — the owner's laptop and the live database need it run there (Render: the entrypoint runs it when DEMO_ACCOUNTS=true).
- Owner wants ONE live address for every role (2026-12-10): the Render static site rewrites `/api/*` to the API service and builds with `VITE_API_BASE_URL=/api/v1`. Keep the owner's own changes (Render settings, data, content edits) — never reset them.
- On the owner's laptop both repos need `git config core.filemode false` (set 2026-12-10): otherwise executable bits (spark, *.sh) show as local changes and `git am` refuses patches. Never fix that with `git add --renormalize` (it commits mode changes).
- Docker Hub is blocked in Claude's workspace: the Docker image was never built here. The pieces were tested with local PHP/MySQL (db-ready.php incl. TLS and creating the DB; app over TLS). If the Render build fails, read its log.
- Render free web services have no shell: anything the server must do once goes in docker/entrypoint.sh, driven by environment variables.
- A brand-new database runs migrations before the BaseDataSeeder, so `LoadContent` adds the hin/mat/eng subjects itself if missing (fixed in v0.4.1; tested on an empty DB).
- Amplify's SPA rewrite must list `html` among file extensions, or `/proto/engine.html` is rewritten to index.html and the teaching engine never loads.
- Content edits must keep the engine's shapes: `ContentBuilder` output is compared field by field with the export (0 differences) — re-run that check after changing either side. `content:import --force` overwrites admin edits.
- Events need content ids (game code, quiz set code, book code + level index); if content tables are empty (`/content` returns `{empty:true}`) the engine uses its built-in copy and events are skipped.
- App-state mirroring runs after the save commits and never fails the save; check `writable/logs` for `[app-state projection]`.
- overrides.js must not declare a variable named like a prototype global (`MODE`, `S`, `LANG`, `KIDS`…): use `EMODE` for the engine mode. A clash silently broke sign-in once.
- Layout = width (<900 mobile, ≥900 desktop, decision #23); `alfa2_mode` is device-only and never saved to the API (bridge.js LOCAL_ONLY).
- Do NOT add, hide or move anything in the prototype's `#ctl` bar or nav — the owner wants every icon where the original has it. Sign out lives only in the Me tab. Compare against the original with side-by-side screenshots before shipping UI changes.
- The prototype already uses many short class names (`lnk7`, `tt7`, `sh7`…): give anything added in overrides.js a new, unique name (e.g. `alink9`, `af7`, `kp7`).
- The prototype draws its first screen while loading, before overrides.js runs: only start on screens the prototype itself defines (`intro`, `welcome`, `home`, `games`, `login`), then `go()` to added screens.
- Without seed keys the prototype invents demo progress; `freshTeacher()` in EngineFrame.tsx prevents it.
- `php spark` runs from `public/`, so relative file paths resolve from there; `schools:import` now also tries the path relative to the project root. Give full paths in instructions.
- The owner's Laragon terminal (cmder) runs only the first command when several are typed on one line: give commands one per line.
- `writable/cache|logs|session|debugbar` must exist (tracked via index.html); `git checkout -- writable` restores them.
- Claude's sandbox on the owner's laptop cannot start (low disk space) and this chat has no desktop control, so Claude cannot run commands there — it writes files into `Documents\alfafln` and the owner runs them.
- Packagist is blocked in Claude's workspace; PHP packages were installed from GitHub sources (`COMPOSER=composer.offline.json`). The committed `composer.json` is normal; CI/EC2 install from Packagist. No `composer.lock` committed yet — generate it on the first CI/EC2 install and commit it.
- Clusters exist in the source list only for Vidisha (MP). Other districts have no cluster level yet → reports show "Not assigned to a cluster"; superadmin can add clusters and move schools.
- 7 duplicate UDISE codes in the source list: the second school is kept with no UDISE and a note "[duplicate UDISE …]"; 372 schools have no UDISE; 2 rows had no school name (skipped); 1 exact repeat merged.
- A mobile can belong to only one account: a parent who is also a teacher needs a different number for the family login.
- In CI4, `CI_ENVIRONMENT = testing` switches to the `tests` DB group — CI uses `development`.
- The prototype is layered: later versions override earlier functions (`SCR.home` is defined 4 times). The **last** definition is the live behaviour.
- Hindi/Maths page notes exist only in Hindi; level titles have English in the prototype's `EN_T` map.
- Browser speech recognition works only on Chrome/Android.
