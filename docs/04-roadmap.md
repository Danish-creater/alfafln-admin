# 04 · Roadmap

Phases are ordered so that each one ends with something a teacher can use on a real phone. Sizes are in two-week sprints for one full-stack developer pair (one front end, one back end); they are estimates to plan with, not commitments.

| Phase | Goal | Sprints | Status |
|---|---|---|---|
| 0 | Foundations | 1 | **Mostly done** — AWS set-up and first push pending |
| 1a | Logins, masters, accounts, reports | 1 | **Done (local)** — v0.2.0, waiting to push to GitHub |
| 1c | Teaching engine: prototype screens for teachers and students, data per user in the API | 1 | **Done (v0.3.0)** |
| 1b | Teacher onboarding & home shell | 1 | covered by 1c (prototype intro, welcome, My classes) |
| 2 | Books, reader, ALfA House, today's class | 2 | screens live via engine; structured lesson events pending |
| 3 | Practice games | 2 | screens live via engine (teacher + child); practice events pending |
| 4 | Children, attendance, send home, parents, child app | 2–3 | children + family logins done; WhatsApp/links/child-app tokens pending |
| 5 | Teacher learning: staircase, quizzes, points, certificates, register, research | 2 | screens live via engine; certificates PDF, register uploads pending |
| 6 | Offline hardening, officer reports, launch | 2 | not started |

## Phase 0 — Foundations
- [x] Feature inventory of prototype 3.4 (`01-feature-inventory.md`)
- [x] Architecture, API outline, roadmap, decisions
- [x] Database schema v0.1.0 validated on MySQL 8 (65 tables, 120 FKs) + ER diagram generator, published page
- [x] Content extraction script: 136 pages, 244 audio, 68 images, content JSON, 27,841 schools CSV
- [x] Repos received (`alfafln-frontend`, `alfafln-admin`); both scaffolded (Vite React TS; CI4 4.7 API-only)
- [ ] Push to GitHub — waiting for GitHub to be connected to Claude
- [x] CI4 migration for schema v0.2.0; `BaseDataSeeder` (subjects, programmes, academic year)
- [ ] Content seeders: books/levels/pages/notes, house, games, quizzes, ui lines (Phase 2)
- [x] `spark schools:import` (CSV → states, districts, blocks, clusters, programmes, schools; re-runnable)
- [ ] `spark content:upload` (assets → S3 content bucket + `media_assets`)
- [ ] AWS: VPC, RDS, EC2 + Nginx/PHP-FPM, two S3 buckets, CloudFront, SSM parameters, IAM role; Amplify app with `develop`/`main`
- [ ] GitHub Actions: API tests + deploy to staging; Amplify auto-build
**Done when:** staging URL shows the React shell, `/api/v1/health` returns OK from EC2 talking to RDS, schools are searchable.

## Phase 1a — Logins, masters, accounts, reports (v0.2.0) ✅
- [x] 8 roles; username = mobile; default password `alfafln`; JWT + rotating refresh tokens
- [x] Forgot password by MSG91 OTP (debug mode until DLT approval); change password; superadmin/officer/principal reset to default
- [x] Masters for state → district → block → cluster → school, programmes, subjects, academic years (superadmin writes; others read their area)
- [x] Accounts: create / edit / suspend / remove / reset, limited to lower roles in the caller's area; family login for students
- [x] Progress report with drill-down to teachers; hierarchy-scoped lookups
- [x] React console (Hindi / English) for superadmin, officers, principals; teacher and family landing pages
- [x] API smoke test (60+ checks) and browser test of every role; GitHub Actions for both repos; Amplify + Nginx + deploy script
- [x] CSV bulk import of accounts (teachers + principals, switched off; switch on by district) — v0.4.12
- [x] Master data migration + `spark master:import` (files kept out of git) — v0.4.13
- [ ] Load the master data on the live site; replace 8,274 temporary school codes with real UDISE; fix the 8,686 teacher records without a login

## Phase 1d — Dynamic content and learning records (v0.4.0) ✅
- [x] Teaching content in the database (books, levels, page notes, activities, demo lines, games, quizzes, ALfA House, lines) — `GET /content`, engine overlay
- [x] Content editor in the console (super admin)
- [x] Practice rounds, quizzes, lesson steps, send home recorded as events; levels, game levels, attendance mirrored from the engine
- [x] Per-child practice on the family login
- [x] Reports: live counts + learning report (per subject, per game, per quiz, per child)
- [ ] WhatsApp share links + public parent page `/h/{token}` (tokens already stored)
- [ ] Register photos/voice to S3; media to S3/CloudFront

## Phase 1b — Teacher onboarding & home shell
- Photo-wall entry, my classes (sections + subjects), "4 things" intro
- "Your 4 things" intro, daily welcome, language toggle, mobile/desktop layout, bottom nav, prompt audio
- `GET /me/bootstrap`, My classes (roles, subjects)
**Done when:** a teacher signs up on a phone against a real school, logs in on a second device and sees the same profile.

## Phase 2 — Books, reader, ALfA House, today's class
- Content API + offline content packs ("Download once"), media from CloudFront
- Books, chapters with stars, resume chips; reader with flip, zoom, hotspots, full screen; notes tabs (Notes, How to, Teacher, Home, My notes), bookmarks
- ALfA House with sheets and narration
- 4-step routine and the guided today's-class flow; lesson sessions sync; level marked taught
- Outbox + `POST /sync` v1 (reader state, notes, lessons)
**Done when:** with the phone in airplane mode a teacher opens a downloaded book, teaches the 4 steps, and it syncs when back online.

## Phase 3 — Practice games
- Port the 20 generators to TypeScript with unit tests (seeded, matching prototype output ranges)
- Player (listen, pause, next, praise bags, hints, sparkles, child speaks), results, level unlocks, 9 practice sets per page
- Practice sessions + answers with skill tags sync
**Done when:** every game plays levels 1–9 offline and rounds appear in the database after sync.

## Phase 4 — Children, attendance, send home, parents, child app
- Students CRUD with guardian mobile and area; class progress list; child sheet
- Daily attendance with register photo (presigned upload)
- Send home (practice / pages / child app QR), voice note, WhatsApp share links; parent link page `/h/{token}`; child app `/k/{token}` with practice counted per child
- Parent messages (templates, one/all, voice); stuck-skill alert from real answers; class goals
**Done when:** a parent opens the WhatsApp link on another phone, the child practises, and the teacher sees "practised today" update.

## Phase 5 — Teacher learning
- Galvaniser staircase scene and quiz with scaffolds; own question; level quizzes
- Points ledger and "points saved"; certificates (PDF on S3, verify code, WhatsApp share)
- Reflection register (prompts, mood, speak-to-write, voice, photos) with sync
- My attendance (activity-derived); research (locked until certificate); Me tab
**Done when:** a teacher climbs the staircase across two devices and downloads a verifiable certificate.

## Phase 6 — Offline hardening, reports, launch
- `GET /sync/changes`, conflict handling, retry/backoff, storage quota handling, low-end Android testing
- Officer dashboards (block / district / state): teachers active, lessons taught, stars, practice at home, certificates
- Content editor tools and quiz question review; WhatsApp Business API if chosen
- Load test, security review, backups/restore drill, monitoring and alerts; production cut-over
