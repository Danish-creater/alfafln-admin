# 08 · Teaching engine (the prototype inside the app)

**Why:** the product owner asked that teacher and student screens look and behave exactly like prototype 3.4 — same colours, background, animations, sounds and flow. Re-drawing 2,000+ lines of tuned UI would drift. So the app runs the prototype's own code, and connects it to the real login, database and API.

## How it works
```
React app ── /login, /teach, /learn ──► <iframe src="/proto/engine.html">   (full screen)
   │  window.__ALFA_BOOT = {mode, state, start, content, user, children, login(), save(), event(), syncKids(), logout()}
   │                              │
   │             bridge.js (head) │ gives the prototype window.__ALFA_LS (its storage) and __ALFA_START
   │          prototype JS + CSS  │ unchanged: screens, games, quizzes, reader, house, register…
   │          overrides.js (end)  │ real sign-in + forgot password on the photo wall, Sign out,
   │                              │ children → API, student mode, content overlay, events
   ▼
API: GET/PUT /me/app-state   ← every prototype storage key, per user (table user_app_state);
                               each save is also mirrored into the learning tables (TeachingRecorder::project)
     GET/PUT /me/kids        ← children ⇄ students, class_sections, guardians, family (student) logins
     GET /content            ← the teaching content from the database (what the admin edits), ETag-cached
     POST /me/events         ← practice rounds, quiz attempts, lesson steps, send home (TeachingRecorder::record)
```

- **Build:** `python3 -I tools/proto/build_engine.py <prototype.html>` writes `public/proto/engine.html` and 448 media files under `public/proto/a/`. The script changes only 6 hooks (listed at its top) and stops if any hook is not found exactly once, so a new prototype version can be dropped in and rebuilt.
- **Modes:**
  - `auth` (`/login`) — the prototype's photo-wall login with Tina-Toto; mobile + password, forgot password by OTP. All roles sign in here; superadmin/officers/principals then go to the React console.
  - `teacher` (`/teach`) — the full prototype: home, books & reader, ALfA House, today's class, 4 steps, 20 games, children, attendance, send home, Galvaniser quizzes, points, register, my attendance, my classes, research.
  - `student` (`/learn`) — family login on the parent's mobile: pick the child, then the **same 5 tabs** as the teacher (decision #24); practice rounds are recorded for that child.
- **Data:** each prototype storage key is saved per user via `PUT /me/app-state` (batched every ~1 s, retried when offline, flushed when the page closes). On sign-in all keys are loaded. So progress (stars, levels, points, steps, notes, bookmarks, game levels) follows the teacher to any device.
- **Teacher profile:** `alfa26_prof` is rebuilt from the account on every start (name, mobile, school, UDISE, district, block); the teacher's classes are kept from the engine ("My classes").
- **New teachers start at zero:** without seeds the prototype shows its demo story (3/9 steps, 110 points, 36 sample children). `EngineFrame.freshTeacher()` stores empty progress first.
- **Children:** the database is the source of truth. Adding a child in the prototype (name, class, section, area, parent mobile) saves through `PUT /me/kids`: student row, class section (created if missing, current academic year), guardian (consent recorded, decision #16) and a **family login** for the parent's mobile with the default password. Removing a child marks the student as left. On start the engine's list is rebuilt from `GET /me/kids`.
- **Activity → reports:** every save by a teacher marks `teacher_activity_days`, so "active in the last 7 days" and "my attendance" are real.

## Content from the database (v0.4.0)
The engine's built-in content (books, level titles, page notes, class/home activities, demo dialogue, game names, games per level, the level/house quizzes, the 8 Galvaniser quizzes, ALfA House texts, Tina-Toto's lines) is in the content tables and editable in the console (**Teaching content**, super admin).
- **Load:** `tools/proto/export_content.py` (front-end repo) reads the constants from the running engine into `alfafln-admin/app/Database/Content/content_v1.json`; migration `LoadContent` imports it on a new database; `php spark content:import --force` refreshes from the file (overwrites admin edits).
- **Serve:** `GET /content` (`ContentBuilder`) rebuilds the engine's shapes from the tables; cached, cleared on every content edit; round-trip of the export is exact (0 differences).
- **Use:** `EngineFrame` loads it with the app state; `overrides.js → applyContent` replaces texts and lists **in place** before the first render. Page images, audio and the 20 game generators stay in the app. Not editable yet: games per level (composite key), adding books/levels/games (they need page images or game code).

## Recorded for reports (v0.4.0)
| What | How it is captured | Table |
|---|---|---|
| Practice round finished (teacher with class, or child on the family login) | event `practice` when the done screen shows: game, level, each answer (first try / after a try / wrong), child | `practice_sessions`, `practice_answers`; child: `student_book_levels`, `game_level_unlocks` |
| Quiz finished (house, level, Galvaniser) | event `quiz`: set, score, chosen options; points once when passed | `quiz_attempts`, `quiz_attempt_answers`, `points_ledger` |
| Today's class (page → 4 steps → practice → send home → register) | event `lesson` at every stage change, `done` at the end | `lesson_sessions` |
| Send home | event `send` when the Send button is tapped (`S.sent` goes up) | `home_assignments` (with a link token for the coming parent link) |
| Level taught / sent home / level quiz passed | mirrored from `alfa26_lv` on save | `teacher_level_progress` (star = taught + sent home) |
| Game level opened (teacher) | mirrored from `alfa22_lv_<game>` | `game_level_unlocks` |
| Class attendance | mirrored from `alfa24_abs_<day>` (absent children by list position → uid) | `attendance_sessions`, `attendance_records` |
| Teacher's own question | mirrored from `alfa27_myq` | `teacher_questions` |
Events are queued in the browser (`localStorage alfa_evq_<user>`), sent in batches of 50, retried, and carry a uuid so a resend never doubles a row. Reports (`/reports/overview`, `/reports/learning`) count these tables live.

## Not yet real (next steps)
| Area | Today | Next |
|---|---|---|
| Send home / parent messages | prototype screens (links/QR not live) | WhatsApp share links + public `/h/{token}`, child app `/k/{token}` |
| Reflection register photos & voice | stay on the device (IndexedDB) | upload to S3 via presigned URLs |
| Media | `public/proto/a/` on Amplify | S3 + CloudFront, `media_assets` |
| Teacher password change | forgot-password flow on sign-in | a "change password" item in the Me tab |
