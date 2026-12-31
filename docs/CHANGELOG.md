# Changelog

## 2026-12-09 — Phase 0 planning
- Analysed prototype 3.4 and the pan-India school list; wrote feature inventory, architecture, API outline, roadmap, decisions, content-migration notes.
- Schema v0.1.0: 65 tables, 120 foreign keys, 10 domains; validated on MySQL 8.0.
- ER generator (`tools/er/build_er.py`) → `er.json`, Mermaid `er-diagram.md`, interactive `er-diagram.html`; published the ER page.
- Content extractor (`tools/content/extract_prototype.py`): 136 page images, 244 audio clips, 68 images, content JSON, 27,841 schools.
- Project memory started (`docs/MEMORY.md`).

## 2026-12-09 — v0.2.0 · Logins, masters, accounts, reports
- Decisions: 8 roles; username = mobile; default password `alfafln` (no forced change); forgot password by MSG91 OTP; family login for students; WhatsApp share links; consent default; all screens in React, API-only backend.
- Schema v0.2.0: roles enum, hierarchy columns on `users`, `guardian_id` for family logins, codes/active flags/timestamps on geography masters, OTP purpose `reset_password`, guardian consent, `report_school_daily`; `user_scopes` removed. 65 tables, 131 foreign keys, 11 domains. ER page republished.
- `alfafln-admin` (CodeIgniter 4.7): initial migration, `BaseDataSeeder`, `schools:import`, `user:create`, JWT auth, MSG91 OTP, masters CRUD (8), accounts, lookups, reports, health, CORS, CI workflow, Nginx config, deploy script, smoke test.
- `alfafln-frontend` (React 19 + Vite 8 + TS): sign in, forgot password, console (reports drill-down, accounts, masters, my account), teacher and family landing pages, Hindi/English, Amplify config, CI workflow.
- Imported 27,838 schools (11 states, 28 districts, 257 blocks, 204 clusters).

## 2026-12-09 — v0.2.1 · Date format, local Windows setup
- Rule: all dates shown as **dd-mm-yyyy** (decision #20). Front end `src/lib/date.ts`; last sign-in, last active, academic year dates converted; academic-year forms take dd-mm-yyyy.
- `schools:import` accepts paths relative to the project root (spark runs from `public/`).
- Windows helpers: `alfafln-admin/setup-local.bat`, `start-api.bat`, `alfafln-frontend/start-local.bat`.

## 2026-12-09 — v0.2.2 · Prototype look and feel
- Restyled the whole front end to the prototype's terracotta theme (decision #21): tokens, pill buttons, translucent cards, colour blobs, light icon rail with line icons, greeting with weekday and dd-mm-yyyy date, Tina-Toto bubble, classroom photo wall on sign-in and forgot-password.
- Added 15 classroom photos and the Tina-Toto image (from the prototype) under `public/img/`.

## 2026-12-09 — v0.3.0 · Teaching engine: teacher and student sides
- Teacher and student screens are now the prototype itself (decision #22, docs/08-teaching-engine.md): `tools/proto/build_engine.py` turns the 31 MB HTML into `public/proto/engine.html` + 448 media files; `bridge.js` and `overrides.js` connect it.
- Sign-in for every role uses the prototype's photo-wall login with real mobile/password and OTP reset.
- Teachers: every prototype feature, with progress saved per user (`/me/app-state`, table `user_app_state`, schema v0.3.0); new teachers start at zero; adding a child saves the student and creates the family login (`/me/kids`).
- Students (family login): pick the child, then the 20 practice games; teacher-only buttons hidden.
- Console rail now matches the prototype's desktop navigation; teacher activity feeds the reports.

## 2026-12-09 — v0.3.1 · Phone and PC layouts
- Layout follows the screen width (phone → mobile layout with bottom tabs, PC → desktop with side rail), live on resize; Mobile/Desktop preview buttons removed (decision #23).
- Sign out added to the Me tab on phones; phone sign-in panel gets a paper background so it no longer sits on the photos.
- Fixed: an internal variable clash that could show the prototype's demo login instead of the real sign-in.
- `start-api.bat` finds Laragon's PHP when run from plain cmd.

## 2026-12-09 — v0.3.2 · Exactly the prototype's controls
- The top-right bar is back exactly as in the original (📱 Mobile · 🖥 Desktop · हि · EN); the buttons switch layout for the visit, while the first layout still follows the screen.
- Sign out moved out of the bar to the end of the Me tab, so no icon differs from the original.

## 2026-12-09 — v0.3.3 · Student login: all 5 tabs
- Student/parent login now shows Home, Books, Practice, Children and Me exactly like the original (was Practice only), on phone and desktop.
- Each account starts at zero; only teachers and principals can add children.

## 2026-12-10 — v0.4.0 · Dynamic content and learning records
- Teaching content moved into the database: books, levels, page notes, class/home activities, demo dialogue, games, quizzes with options, ALfA House, Tina-Toto lines (migration `LoadContent`, `php spark content:import`).
- New **Teaching content** section in the console (super admin) to edit all of it; the app shows changes the next time it opens.
- The app now records practice rounds (with each answer), quizzes (with points), today's-class steps, send home, levels taught/sent/passed, game levels and class attendance.
- Family login: each child's practice is saved for that child (rounds, % correct, level reached).
- Reports: live numbers (lessons, sends, practice, % correct, children practising, stars, attendance) and a new learning section (per level, per game, per quiz, per child).
- API: `GET /content`, `POST /me/events`, `GET /reports/learning`, `/content-admin/*`, content lookups. Smoke test extended (all passing).

## 2026-12-10 — v0.4.1 · AWS pilot deployment kit
- `deploy/ec2-setup.sh`: one command sets up the API server (Nginx, PHP 8.3, database, content, schools, super admin, free HTTPS on `<ip>.sslip.io`).
- docs/07: step-by-step pilot on AWS free tier in Mumbai (Amplify + EC2 + RDS + S3), updating, limits.
- Amplify: Node 22 in the build; rewrite rule keeps `/proto/engine.html` as a file. `build-for-amplify.bat` for deploying without GitHub access.
- Fixed: on a brand-new database the content load now adds the subjects it needs.

## 2026-12-10 — v0.4.2 · Deploy on Render + Aiven
- API container: `Dockerfile` (PHP 8.3 + Apache), `docker/entrypoint.sh` (settings from environment, waits for MySQL, migrates, seeds, super admin, schools once), `docker/db-ready.php`.
- MySQL over TLS for hosted databases (`DB_SSL`, `DB_SSL_CA`).
- `render.yaml` Blueprints for the API (Singapore, free) and the website (static, free).
- `push-to-my-github.bat`: copy the repos to your own GitHub so Render can deploy them; `apply-update.bat` keeps that copy updated.
- docs/07: Render + Aiven guide (AWS guide kept as the alternative).

## 2026-12-10 — v0.4.3 · Show the app on other PCs
- `share-app.bat`: other PCs on the same network open the laptop's address; with `cloudflared.exe` a free https link works from anywhere while the laptop is on.
- The website can reach the API through itself (`/api/v1` → port 8080), so only one port is shared.
- Render + Aiven paused: Aiven offered no free MySQL for this account.

## 2026-12-10 — v0.4.4 · Free live: Render + TiDB Cloud
- Database setup works on TiDB Cloud's free MySQL-compatible database (the unused school-name full-text index is skipped there; MySQL unchanged).
- Render settings and docs/07 guide switched to TiDB Cloud (Aiven kept as the paid alternative).

## 2026-12-10 — v0.4.5 · Database TLS like the mysql client
- Hosted databases without their own CA (TiDB Cloud) are now reached with a verified TLS connection using the system's trusted certificates (the API image installs them).
- The start log shows the TLS mode, user and password length (never the password) to make sign-in problems easy to spot.

## 2026-12-10 — v0.4.6 · One live address for everyone
- The Render website passes `/api/*` on to the API, so students, teachers, principals, officers and the admin all use one address; nothing to fill in when creating the website.

## 2026-12-10 — v0.4.7 · Demo logins anywhere
- `php spark demo:accounts`: creates one login per role (officers, principal, teacher, parent/student with a child) at a Vidisha school, password `alfafln`; re-runnable. On Render set `DEMO_ACCOUNTS=true` to create them on start.

## 2026-12-10 — Local setup on Windows
- Migration `InitialSchema` splits the schema snapshot on CRLF as well as LF, so a Windows checkout (`core.autocrlf`) migrates on the first run instead of failing.
- `composer.lock` committed (generated by the first install on Windows); `package-lock.json` root version synced to 0.2.0.
- Local setup: `alfa-fln` folders hold `frontend` and `backend` clones; the API runs with `php spark serve --port 8080`, the web app with `npm run dev`.

## 2026-12-10 — v0.4.8 · Live site, tidy admin, school import button
- Live: https://alfafln-web.onrender.com (Render + TiDB Cloud, free).
- Masters → Schools → **Import schools (CSV)**: upload the school list from the admin; adds states, districts, blocks, clusters and schools in batches with a progress bar; never duplicates (same rules as `schools:import`, now in Services/SchoolImporter).
- Accounts: State / District / Block / Cluster / School in separate columns; mobile under the name; actions = Edit + ⋯ menu (Reset password, Suspend, Delete).
- Masters lists: place levels in their own columns (Blocks, Clusters, Schools).
- Alignment: filter bars and form fields line up even when some show a hint; table cells centred; full-width filters on phones.

## 2026-12-10 — v0.4.9 · School import that finishes
- Import schools (CSV) retries a batch up to 4 times when the free server is slow or waking up, remembers how far it got, and continues from there when the same file is chosen again.

## 2026-12-10 — v0.4.10 · Import never blocked by a hand-made state
- Live fix: a hand-made, deactivated state "uttarpradesh" held the code UP, so every import batch with an Uttar Pradesh row failed (Uttar Pradesh, Odisha, Ladakh, Rajasthan, Uttarakhand, Andhra Pradesh and part of Himachal were missing). It was renamed to "Uttar Pradesh" and switched on.
- The school import now takes the next free state code (e.g. UP2) instead of failing when a code is already used.

## 2026-12-10 — v0.4.11 · Admin menu across the top
- The admin panel's side rail is gone. The menu now runs across the top: **Reports · Accounts · Places ▾ · Teaching content ▾ · Settings ▾**, with the language button and a name button (My account, Sign out) on the right. Pages use the full width.
- Places = States, Districts, Blocks, Clusters, Schools (each officer still sees only these; a principal gets a plain Schools link). Teaching content (super admin only) = the 11 content lists. Settings = Programmes, Subjects, Academic years (super admin) and My account.
- Dropdowns open on click, close on outside click, Escape or moving to another page; the group is highlighted when you are inside it. On screens up to 1180 px the single links show only their icons; on phones (≤ 900 px) a ☰ button opens a drawer with every group listed under a heading.
- Places and Settings lists: Deactivate/Delete moved into the ⋯ menu next to Edit, the same as on Accounts.

## 2026-12-10 — v0.4.12 · Load the integrated master database (schools + teachers)
- `ALfA_Integrated_Master_Database.xlsx` converted by `tools/master/prep.py` (admin repo) into `schools-master.csv` (36,649 schools: 28,375 with UDISE, 8,274 with a temporary code `S-…`) and `teachers-master.csv` (39,176 logins: 34,906 teachers, 4,270 principals; 791 with email). `teachers-not-loaded.csv` lists 8,686 records without a login: 4,332 no usable mobile (missing/masked/format), 4,269 mobile already used by another record, 85 not linked to a school.
- School import keeps temporary codes `S-…`; a school loaded earlier without any code picks up its temporary code instead of being added twice. School edit accepts a UDISE or a temporary code.
- Accounts: **Import teachers (CSV)** (super admin; batches of 500, retries, resume), new **Sign-in** filter (switched on / off) and **Switch on N** for all switched-off accounts shown in one district or school (`POST /users/import`, `POST /users/bulk-status`). Switched-off chip reads "Switched off".
- Tested locally with the full files: 8,818 schools added, 27,831 updated, 37 blocks added; 39,176 accounts created; a second run changes nothing (36,649 updated, 39,176 existing). Smoke test extended (temporary code, teacher import, switch on) — all passed.

## 2026-12-11 — v0.4.13 · Master data as a migration
- New migration `2026-12-11-000004_LoadMasterData`: on `php spark migrate` it loads `schools-master.csv` then `teachers-master.csv` when they can be found — `MASTER_DATA_DIR`, `MASTER_SCHOOLS_CSV_URL` / `MASTER_TEACHERS_CSV_URL`, or `writable/imports/` (git-ignored). Without files it logs "skipped". No table changes (temporary `S-…` codes fit `schools.udise_code`).
- New command `php spark master:import [folder] [--active]` (re-runnable; teachers switched off unless `--active`). Render: `MASTER_IMPORT=true` runs it on every start.
- `TeacherImporter` service now shared by `POST /users/import`, the command and the migration; `MasterData` finds/downloads the files (strips the Excel BOM).
- `.gitignore`: master data files never committed. Smoke test uses per-run names and mobiles (no more clashes with leftovers).
- Tested: empty database → all migrations + 36,649 schools + 39,176 switched-off logins in ~8 s; again on the full local DB → nothing duplicated (36,649 updated, 39,176 existing); no files → skipped; smoke test passed twice in a row.
- Fixed `apply-update.bat`: it now looks back 300 commits for applied versions (it looked back 20 and tried to re-apply v0.2.1).

## 2026-12-31 — Live server on EC2 + Apache
- `.github/workflows/deploy.yml`: every push to `main` deploys to `/var/www/html/alfa-fln` and runs migrations (same secrets and pattern as chapter-challenge).
- Root `.htaccess` (copied from chapter-challenge): only `public/` is reachable from the web.
- Removed the Ubuntu/nginx pilot scripts (`deploy/`): the box runs Apache.
- docs/07: "Live server" section (API `https://api-jbacademy.alfaway.net/alfa-fln/public/`, website `alfa.guru` on Amplify, `.env` and first-run steps).

