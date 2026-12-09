# 08 · Teaching engine (the prototype inside the app)

**Why:** the product owner asked that teacher and student screens look and behave exactly like prototype 3.4 — same colours, background, animations, sounds and flow. Re-drawing 2,000+ lines of tuned UI would drift. So the app runs the prototype's own code, and connects it to the real login, database and API.

## How it works
```
React app ── /login, /teach, /learn ──► <iframe src="/proto/engine.html">   (full screen)
   │  window.__ALFA_BOOT = {mode, state, start, user, children, login(), save(), syncKids(), logout()}
   │                              │
   │             bridge.js (head) │ gives the prototype window.__ALFA_LS (its storage) and __ALFA_START
   │          prototype JS + CSS  │ unchanged: screens, games, quizzes, reader, house, register…
   │          overrides.js (end)  │ real sign-in + forgot password on the photo wall, Sign out,
   │                              │ children → API, student mode (practice only)
   ▼
API: GET/PUT /me/app-state   ← every prototype storage key, per user (table user_app_state)
     GET/PUT /me/kids        ← children ⇄ students, class_sections, guardians, family (student) logins
```

- **Build:** `python3 -I tools/proto/build_engine.py <prototype.html>` writes `public/proto/engine.html` and 448 media files under `public/proto/a/`. The script changes only 6 hooks (listed at its top) and stops if any hook is not found exactly once, so a new prototype version can be dropped in and rebuilt.
- **Modes:**
  - `auth` (`/login`) — the prototype's photo-wall login with Tina-Toto; mobile + password, forgot password by OTP. All roles sign in here; superadmin/officers/principals then go to the React console.
  - `teacher` (`/teach`) — the full prototype: home, books & reader, ALfA House, today's class, 4 steps, 20 games, children, attendance, send home, Galvaniser quizzes, points, register, my attendance, my classes, research.
  - `student` (`/learn`) — family login on the parent's mobile: pick the child, then **Practice only** (no teacher tabs, no "send home").
- **Data:** each prototype storage key is saved per user via `PUT /me/app-state` (batched every ~1 s, retried when offline, flushed when the page closes). On sign-in all keys are loaded. So progress (stars, levels, points, steps, notes, bookmarks, game levels) follows the teacher to any device.
- **Teacher profile:** `alfa26_prof` is rebuilt from the account on every start (name, mobile, school, UDISE, district, block); the teacher's classes are kept from the engine ("My classes").
- **New teachers start at zero:** without seeds the prototype shows its demo story (3/9 steps, 110 points, 36 sample children). `EngineFrame.freshTeacher()` stores empty progress first.
- **Children:** the database is the source of truth. Adding a child in the prototype (name, class, section, area, parent mobile) saves through `PUT /me/kids`: student row, class section (created if missing, current academic year), guardian (consent recorded, decision #16) and a **family login** for the parent's mobile with the default password. Removing a child marks the student as left. On start the engine's list is rebuilt from `GET /me/kids`.
- **Activity → reports:** every save by a teacher marks `teacher_activity_days`, so "active in the last 7 days" and "my attendance" are real.

## Not yet real (next steps)
| Area | Today | Next |
|---|---|---|
| Lessons taught, practice rounds, quizzes passed | inside the teacher's engine state | write events to `lesson_sessions`, `practice_sessions/answers`, `quiz_attempts` so reports count them |
| Child's practice | levels kept per family login | record per child (`practice_sessions.student_id`) |
| Send home / parent messages | prototype screens (links/QR not live) | WhatsApp share links + public `/h/{token}`, child app `/k/{token}` |
| Reflection register photos & voice | stay on the device (IndexedDB) | upload to S3 via presigned URLs |
| Media | `public/proto/a/` on Amplify | S3 + CloudFront, `media_assets` |
| Teacher password change | forgot-password flow on sign-in | a "change password" item in the Me tab |
