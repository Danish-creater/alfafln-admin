# 01 · Feature inventory — ALfA Teacher app prototype 3.4

Source: `ALfA-3.4-teacher-app-offline.html` (31 MB single file, version layers 2.0 → 3.4 patched on top of each other).
Everything below was read from the code, not the UI copy. "Demo" marks behaviour that is faked in the prototype and must become real.

## What the prototype is

A bilingual (Hindi default, English toggle) teacher app for **ALfA — Accelerated Learning for All**, used in government primary schools (grades 1–5). It works fully offline: all book pages, audio, images, content and the UP school list are embedded as base64/JSON, and all state lives in `localStorage` / IndexedDB on one device. There is no backend.

Embedded content (extracted to `content-export/`):

| Asset | Count | Size |
|---|---|---|
| Book page images (webp) — Hindi 44, Maths 48, English 44 | 136 | 11.5 MB |
| Audio clips (mp3) — prompts, praise, narration, phonics sounds, hi + en | 244 | 10.1 MB |
| Images — phonics pictures, counting objects, Tina-Toto, classroom photos | 68 | 0.8 MB |
| Book levels with page-wise teacher notes (Hindi 8, Maths 8, English 6) | 22 levels | 160 KB JSON |
| ALfA House (roof, 5 pillars, floor, literacy + numeracy goals, media links) | 10 parts | 14 KB |
| Galvaniser question bank (8 sets, 65 questions with story + 4-part scaffold) | 65 Qs | 177 KB |
| UI lines (praise, try-again, welcome quotes, tour) | ~75 | 14 KB |
| QR / link hotspots on book pages | 102 pages | 20 KB |
| UP school tree (9 districts → 108 blocks → 15,186 schools) | 15,186 | 1.1 MB |

## Screens and features

### 1. Entry, sign-up, onboarding
- **Photo-wall login** (2.7): scrolling classroom photos, Tina-Toto speech bubble, "Continue as {name}" or "Sign up". Demo mode without sign-up.
- **3-step sign-up** (2.6):
  1. School — District → Block dropdowns, search by school name or UDISE, paged list showing UDISE and enrolment (grades 1–5).
  2. Teacher details — name, 10-digit mobile (required), email.
  3. Classes — pick grades 1–5, sections A–D per grade, subjects per section (All / Hindi / English / Other language / Maths / EVS / Computer Science).
- **"Your 4 things" intro** — lessons with children · your own learning · send practice home daily · do research. Tap to hear.
- **Daily welcome** — date, greeting, one of 14 rotating quotes with audio.
- **First-time guided tour** — 8 spotlight steps with voice.
- Global: Hindi/English toggle, every screen has a "listen" button (pre-recorded prompt audio), mobile/desktop layout switch, labelled Back/Close buttons, toast messages.

### 2. Home (3.4 layout: "Children's work" / "My work")
- Progress strip: steps to the certificate (mini staircase) and **points saved** (coins).
- Subject switch: Hindi · Maths · English.
- **Children's work** journey: Attendance → Teach the lesson (today's level and page, thumbnail, Start / Teach again) → Send practice home ("a star lights when you send it"). Shows "x/y practised at home today".
- **My work** tiles: Teacher quiz (next step) · ALfA House · Reflection register · My attendance · My classes · Research.
- **Sky card**: constellation of stars, one per level; a star lights when the level is **taught in class AND sent home**; all stars together form "a child reading".
- Phone shows one section at a time with a switch; desktop shows both columns.

### 3. ALfA House (pedagogy model)
- Interactive house: Roof ("every child matters"), 5 pillars (one-time preparation, daily new pairs, 4-step routine, perfection loop, GROW circle), Floor (school), Foundation (literacy goals, numeracy goals).
- Each part opens a sheet with description, "why", "what to look for in class", photos, narration audio and links to Drive videos/documents.
- Quiz button → current Galvaniser step.

### 4. Books and the reader
- 3 books (ALfA Hindi, Maths, English); chapter list by level with page ranges, star per level, "Today" badge.
- Resume chips: last page, bookmarks, pages with my notes.
- **Reader**: page image fitted to screen, swipe / arrows / keyboard to turn with paper-flip animation and synthesized page sound, tap to zoom (pinch, drag, wheel, +/−), full-screen, tappable QR/video hotspots, next page preloaded.
- **Notes panel** (side on desktop, sheet on phone) with tabs:
  - *Notes* — teacher instructions for the page, tagged M1 / M2 / A-Apply / T-Transfer / in class / at home / Level A-B-C; falls back to the level's class activities.
  - *How to* — scripted M1 (teacher + child) and M2 (child + child, Tina/Toto) dialogues for this level, with video link.
  - *Teacher* — 6 classroom-management tips while pairs work.
  - *Home* — more class activities, home activities with "send to parents", 3 practice games for home.
  - *My notes* — free text per page (autosaved) and bookmark toggle.
  - Read-aloud of the notes via device TTS.
- **9 practice sets for this page** — 9 tiles = the level's mapped games × rising difficulty.

### 5. Today's class — guided flow
One continuous flow launched from "Teach the lesson": **See the page → 4 steps → Practice → Send home → Register**, with a progress bar overlay and "Next: …" button; completion shows confetti and "Today's class is complete".
- **4-step routine** (M1 Model teacher+child · M2 Model two children · A Apply whole class in pairs · T Transfer stretch + home), each with photo, narration (0.8× / 2× speed), the chapter's exact demo dialogue, tips, home tasks. Finishing marks the level **taught**.

### 6. Practice games (the "game engine", 2.2+)
- **20 games**, each **9 difficulty levels**, **5 questions per round**; difficulty rises within the round (`d = level + floor(q/2)`).
  - Maths (10): Count, Which is more, Bundles & sticks (place value), Addition, Subtraction, Multiply & share, What comes next (sequences), Money, Clock, Shapes.
  - Hindi (5): First sound, Fill the letter, Add the matra, Read and pick, Read and understand.
  - English (5): First sound, Build the word (CVC), Read and pick, Rhyme time, Read and answer.
- Questions are **generated procedurally** (numbers, distractors, confusable letters/matras, word problems with names, clock/shape/coin SVGs); higher levels become word problems read aloud by TTS.
- Player: question card, listen again, pause, next; tap answer → praise line + audio + sparkle (non-repeating praise "bags"), wrong → "try" line + hint; auto-advance; progress dots; **child speaks** (records 6 s of the child's voice and plays it back); confirm before quitting.
- Result: stars, first-try vs after-try counts, end message, level picker 1–9; passing ≥3 unlocks the next level; Try again / Next level / Send home.
- Game ↔ chapter map (`GMAP`): which 3 games fit each level of each book.

### 7. Children (class progress)
- Filters: class, area (mohalla). Add child (name, class, section, area, parent WhatsApp mobile). Remove child (two-tap confirm).
- "x/y practised at home today" bar; per-child row with 7-day home-practice dots and quizzes this week per subject.
- **Alert**: "5 children are stuck on the ‘ee’ matra" → make it the **class goal** (shows on home, goes into home practice) or practise now. *Demo: hard-coded.*
- **Attendance**: everyone present by default, tap absentees, optional photo of the paper register, save per day.
- **Child sheet**: days practised this week, quiz counts and level per subject, message parent, remove.
- **Message parents** (one or all): 3 message templates + optional voice note → "sent". *Demo: nothing is sent.*

### 8. Send home
Three tabs, class filter, link, optional teacher voice note, "Send on WhatsApp · n parents":
- *Practice* — all games of the subject × all 9 levels (e.g. 10 × 9 = 90 quizzes), untaught lessons stay open.
- *Book pages* — the lesson's pages as JPGs parents can zoom.
- *Child's app* — QR code that gives the child their own practice app; practice counts for the class.
Sending marks the level **sent home** (lights the star with "taught"). *Demo: links `alfa.app/h/…` and the QR are fake.*

### 9. Teacher's own learning
- **Galvaniser staircase** (2.7b): 9 steps — Roof, Pillar 1, 2, 3A, 3B, 4, 5, Floor, My question — drawn as a staircase to a school with the certificate at the door.
- **Galvaniser quiz**: 7–9 questions per step; first two direct, then classroom stories; pass mark 6–7; after every answer a scaffold — right answer · reasoning · common trap · way forward (do / don't); auto-advance 7 s / 20 s.
- Final step: write one question of your own (story + question + 4 options).
- Older layers still present: basic 8-question teacher quiz (pass 6), ALfA House quiz (10 Qs, pass 8), per-level quizzes (one step each).
- **Points saved**: ALfA House quiz +20 once, +10 per level step per subject; each subject has its own steps and certificate.
- **Certificate** sheet (name, school, "has completed…", share on WhatsApp). *Demo.*
- **My progress** (Me tab): stars per subject, staircase bar, reflection register, certificates, the 4 things, tour.
- **Reflection register**: prompt (what went well / which child needs help / what will I try tomorrow), mood (4 faces), **speak to write** (records audio + live speech-to-text), type, up to 4 photos (downscaled to 900 px), saved list with pages and detail view (play voice).
- **My attendance** (2.8): any day the teacher teaches, sends or quizzes in the app counts as present; last 14 days list, days this month.
- **My classes** (2.8): per class-section role (class teacher / subject teacher) and subjects; add a class.
- **Research**: 4-step explainer (pick a question → 4 weeks → speak in the register → submit); locked until the certificate.

## What is fake today (must be built for real)
1. Identity and data are per-device; no login, no sync, no multi-device, nothing reaches the programme team.
2. Children list is seeded demo data; per-child practice, quiz counts, "stuck" alerts and "practised today" are random/hard-coded.
3. WhatsApp sending, parent messages, certificates, QR/child app and links are toasts only.
4. Uploads (register photo, class photo) are discarded; reflection audio/photos live only in the browser.
5. School list covers 9 UP districts only; the xlsx has 27,841 schools across 11 states and union territories.
6. No reporting for block/district/state officers.
