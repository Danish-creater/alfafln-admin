# 03 · API outline (`/api/v1`)

JSON only. Envelope: `{ "data": …, "meta": {…}, "error": null }`; errors: `{ "data": null, "error": { "code": "OTP_EXPIRED", "message": "…", "fields": {…} } }`.
Auth header: `Authorization: Bearer <access token>`. Lists are paged with `?page=&per_page=` (max 100) and return `meta.total`.
✅ = built and covered by `tests/smoke/smoke_api.py`. Bilingual content comes with both languages (`title_hi`, `title_en`); the client picks. The detailed contract will live in `docs/api/openapi.yaml`.

| Group | Method & path | Purpose | Phase |
|---|---|---|---|
| **Auth** ✅ | `POST /auth/login` | `{mobile, password}` → access + refresh token + user | 1 |
| | `POST /auth/refresh` · `POST /auth/logout` | rotate / revoke refresh token | 1 |
| | `POST /auth/forgot-password` | `{mobile}` → OTP by SMS (MSG91); same answer for unknown numbers; `debug_otp` when `alfa.otpDebug` | 1 |
| | `POST /auth/reset-password` | `{mobile, otp, password}`; signs out every device | 1 |
| **Accounts** ✅ | `GET /users/roles` | roles the caller may create, with the level each needs | 1 |
| | `GET /users?role=&q=&status=&state_id…school_id=&default_password=1` · `GET /users/{id}` | accounts in the caller's area | 1 |
| | `POST /users` · `PUT /users/{id}` · `DELETE /users/{id}` | create (default password) / edit / remove | 1 |
| | `POST /users/{id}/reset-password` | back to the default password | 1 |
| | `POST /users/import {rows:[{name, mobile, school_code, role?, email?}], status?}` | super admin: teacher/principal logins in batches (≤1000), placed at the school with that UDISE or temporary code; created **switched off**; existing mobiles left alone → `{created, existing, no_school, invalid}` | 1 |
| | `POST /users/bulk-status {status, role?, state_id…school_id}` | switch on/off every account you manage that matches; needs a district or school (super admin: or a state) → `{changed}` | 1 |
| **Masters** ✅ | `GET/POST /masters/{states,districts,blocks,clusters,schools,programmes,subjects,academic-years}` | list (`?q=&page=&per_page=&active=` + parent filters) / create | 1 |
| | `GET/PUT/DELETE /masters/{res}/{id}` | one / update / deactivate (`?hard=1` deletes when unused) — writes superadmin only | 1 |
| | `GET /lookups/{states,districts,blocks,clusters,schools,programmes,subjects}?parent_id=&q=` | id/name lists for dropdowns, scoped | 1 |
| | `POST /masters/schools/import` ✅ | `{rows:[{state, district, block, cluster, school_name, udise_code, …}]}` (≤1000 a call) — the admin's "Import schools (CSV)"; same rules as `schools:import` (Services/SchoolImporter); `udise_code` may be a temporary `S-…` code | 1d |
| CLI | `php spark master:import [folder] [--active]` · migration `LoadMasterData` | schools-master.csv then teachers-master.csv (Services/MasterData, TeacherImporter); re-runnable | 1 |
| **Reports** ✅ | `GET /reports/overview?level=&id=&days=` | totals for an area + one row per unit below (state → … → school → teachers); live counts of lessons, sends, practice (% correct), quizzes, stars, attendance | 1 |
| | `GET /reports/learning?level=&id=&days=` ✅ | per subject: levels taught / sent home / starred / quiz passed, practice per game (rounds, % correct, first try, top level), teacher quizzes; at school level one row per child | 1d |
| **Engine** ✅ | `GET /me/app-state` · `PUT /me/app-state` | teaching-engine storage per user (`{set:{key:value}, del:[key]}`) | 1c |
| | `GET /me/kids` · `PUT /me/kids` | children ⇄ students, class sections, guardians, family logins | 1c |
| | `POST /me/events` ✅ | `{events:[{type: practice\|quiz\|lesson\|send, uuid, …}]}` → learning tables (docs/08) | 1d |
| | `GET /content` ✅ | the teaching content as the engine keeps it, from the database; ETag | 1d |
| **Content admin** ✅ | `GET/POST /content-admin/{books,levels,page-notes,activities,demo-lines,games,quiz-sets,quiz-questions,house-parts,lookfors,lines}` · `GET/PUT/DELETE …/{id}` | super admin edits the teaching content; books, levels, games, quiz sets, house parts, lines are edit-only; quiz questions carry their options as `opt0_hi … opt3_en` | 1d |
| | `GET /lookups/{books,book-levels,book-pages,quiz-sets,house-parts}` | dropdowns for the content editor | 1d |
| **Health** ✅ | `GET /health` | uptime / DB check | 0 |
| **Me** ✅ | `GET /me` · `PATCH /me` · `POST /me/password` | profile (with place names; children for family logins), change password (returns fresh tokens) | 1 |
| | `GET /me/bootstrap` | profile, assignments, students, progress, settings in one call | 1 |
| | `GET/PUT /me/assignments` | my classes: role per section, subjects ("My classes") | 1 |
| | `GET /me/attendance?month=` | teacher activity days | 5 |
| **Content** | `GET /content/manifest` | books, versions, media file list + sizes for offline packs | 2 |
| | `GET /content/books/{code}` | levels, pages, notes, hotspots, activities, demo lines, level→games | 2 |
| | `GET /content/house` · `GET /content/games` · `GET /content/ui-lines` | ALfA House, game catalogue, praise/tour lines | 2 |
| **Reader state** | `PUT /me/reading/{book}` · `PUT/DELETE /me/bookmarks/{page_id}` · `PUT /me/page-notes/{page_id}` | resume, bookmarks, my notes | 2 |
| **Lessons** | `POST /lessons` · `PATCH /lessons/{uuid}` | today's-class session, steps done, flow stage; marks level taught | 2 |
| **Practice** | `POST /practice-sessions` | a finished 5-question round with its answers (class / home / child) | 3 |
| | `GET /classes/{id}/practice-summary?from=&to=` | per child: days practised, rounds, levels; "practised today" | 4 |
| | `GET /classes/{id}/stuck` | skills most children miss (drives the alert) | 4 |
| | `POST /classes/{id}/goals` · `DELETE /goals/{id}` | class goal | 4 |
| **Students** | `GET /classes/{id}/students` · `POST /students` · `PATCH /students/{uuid}` · `DELETE /students/{uuid}` | class list with guardian | 4 |
| **Attendance** | `PUT /classes/{id}/attendance/{date}` | absentees + register photo upload id | 4 |
| | `GET /classes/{id}/attendance?month=` | history | 4 |
| **Send home** | `POST /home-assignments` | kind practice / pages / child_app, level, class, voice note → link token | 4 |
| | `POST /messages` | parent note or broadcast to one/all guardians, template or text, voice note; returns WhatsApp share payloads (phase 4) or queues API sends (later) | 4 |
| | `POST /classes/{id}/child-app-tokens` | QR token for the child's app | 4 |
| **Public** | `GET /public/home-assignments/{token}` · `POST /public/home-assignments/{token}/practice` | parent link | 4 |
| | `GET /public/child/{token}` · `POST /public/child/{token}/practice` | child app | 4 |
| **Learning** | `GET /quiz-sets?kind=galvaniser|level` | sets with my best result and lock state | 5 |
| | `GET /quiz-sets/{code}` | questions + options + scaffolds | 5 |
| | `POST /quiz-attempts` | answers → score, pass, step climbed, points deposited | 5 |
| | `POST /me/own-question` | final Galvaniser step | 5 |
| | `GET /me/progress` | stars per subject, staircase, points balance + ledger | 5 |
| | `GET /me/certificates` · `GET /certificates/verify/{code}` | certificates, public verification | 5 |
| **Register** | `GET /reflections?page=` · `POST /reflections` | reflection register (text, mood, prompt, audio + photo upload ids) | 5 |
| | `POST /evidence` | class photo for the portfolio | 5 |
| **Research** | `GET/POST/PATCH /research` | unlocked after the certificate | 5 |
| **Uploads** | `POST /uploads` → presigned PUT · `POST /uploads/{uuid}/complete` · `GET /uploads/{uuid}/url` | S3 direct upload | 4 |
| **Sync** | `POST /sync` | batch of outbox ops `{op_id, entity, action, uuid, payload, client_ts}` → per-op result | 2–6 |
| | `GET /sync/changes?since=` | server-side changes since cursor | 6 |
| **Admin** | content editing · quiz question review · CSV account import | content team tools | 5–6 |

## Server-side rules (single place, `app/Services`)

- **StarRule** — a level's star is lit for a teacher (per class section) when `taught_at` and `sent_home_at` are both set.
- **Staircase** — Galvaniser order R → 1 → 2 → 3A → 3B → 4 → 5 → F → own question; a step is done on the first passing attempt; the next step is the first not done.
- **Points** — ALfA House/roof step +20 once; each level or Galvaniser step +10; one ledger row per source (unique), so replays never double-count.
- **Teacher attendance** — any synced action (lesson, send home, quiz, attendance, reflection) upserts `teacher_activity_days` for that local date (Asia/Kolkata).
- **Game unlock** — a round with ≥3 correct opens the next level (max 9).
- **Stuck alert** — per class, skills (`practice_answers.skill_tag`) where ≥5 children or ≥30 % of active children answered wrong in their last two rounds.
