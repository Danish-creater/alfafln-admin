# 05 · Decisions

## Decided (ADR log)

| # | Decision | Reason | Date |
|---|---|---|---|
| 1 | React (Vite, TypeScript) PWA on AWS Amplify; CodeIgniter 4 API on EC2; RDS MySQL; S3 for storage | Given by the product owner | 2026-12-09 |
| 2 | One React build serves the teacher app, the parent link (`/h/`) and the child app (`/k/`) | One codebase, the game engine is shared | 2026-12-09 |
| 3 | Offline-first: content packs + IndexedDB outbox + idempotent `POST /sync` with client UUIDs | The prototype's core promise; patchy rural data | 2026-12-09 |
| 4 | Practice questions are generated on the device; the server stores sessions and answers, not questions | Matches the prototype, works offline, tiny payloads | 2026-12-09 |
| 5 | Two S3 buckets: public content via CloudFront, private uploads via presigned URLs | Cacheable media vs. children's and teachers' private files | 2026-12-09 |
| 6 | Bilingual content stored as `*_hi` / `*_en` column pairs | Only two languages today; simple queries. Revisit if a third language arrives | 2026-12-09 |
| 7 | Points, stars and certificates are computed on the server from synced events | Cannot be inflated by editing the device | 2026-12-09 |
| 8 | `docs/database/schema.sql` is the design source; CI4 migrations follow it; the ER diagram is generated from it | One place to change; diagram never drifts | 2026-12-09 |
| 9 | AWS region ap-south-1 (Mumbai) | Keep school and child data in India | 2026-12-09 |
| 10 | Eight roles: superadmin, state / district / block / cluster officer, principal, teacher, student | Product owner | 2026-12-09 |
| 11 | Hierarchy state → district → block → cluster → school is kept as masters, editable by the superadmin; every account carries its full chain and sees only its own area | Product owner: reports per level, masters editable from admin | 2026-12-09 |
| 12 | Username = 10-digit mobile; every new account starts with password `alfafln`; changing it is optional (no forced change) | Product owner | 2026-12-09 |
| 13 | Forgot password by 6-digit OTP sent through **MSG91** (OTP API v5, DLT template); OTP is generated and checked by our server. `alfa.otpDebug` shows the OTP on screen until MSG91/DLT approval is done | Product owner; MSG91 registration in progress | 2026-12-09 |
| 14 | Student login = the parent's mobile (family login); siblings share it and pick their name | Product owner | 2026-12-09 |
| 15 | WhatsApp: share links that open the teacher's own WhatsApp (no Business API for now) | Product owner | 2026-12-09 |
| 16 | Parental consent: tick box when a teacher adds a guardian mobile, plus a line on the first parent link; stored on `guardians.consent_at` | Product owner accepted the default | 2026-12-09 |
| 17 | Every screen (admin, officers, principal, teacher, student) is in the React repo `alfafln-frontend`; `alfafln-admin` is API-only | Product owner | 2026-12-09 |
| 18 | Who manages whom: an account manages accounts of lower roles inside its own area (principal → teachers and family logins of the school). Masters are written only by the superadmin; others can read their area | Keeps the hierarchy clean while letting the field create its own logins | 2026-12-09 |
| 20 | **Dates are shown as dd-mm-yyyy everywhere** (screens, reports, exports, certificates, messages, PDFs); date-times as dd-mm-yyyy hh:mm. Date entry is typed as dd-mm-yyyy. The API and database keep ISO `yyyy-mm-dd` (Asia/Kolkata); convert only at display/entry with `src/lib/date.ts` (`fmtDate`, `fmtDateTime`, `parseDate`) — never `toLocaleDateString` or a raw `<input type=date>` | Product owner | 2026-12-09 |
| 21 | **Look and feel follows prototype 3.4's terracotta theme** (layer 2.7): primary `#b8542b` (gradient `#c8673a→#9c4522`), paper `#faf5ee`, ink `#2b2119`, muted `#8b7d6f`, lines `#e4d6c5`, selected `#f3e3d3`, success `#2e8b57`; Noto Sans Devanagari; pill buttons; translucent white cards with warm shadow; soft colour blobs; light icon rail; Tina-Toto bubble; classroom photo wall on sign-in. Teacher/student screens use the prototype's 21 px body text; the admin console uses 17 px so tables stay readable. Tokens live in `src/styles/app.css` | Product owner: design must match the prototype | 2026-12-09 |
| 22 | **Teacher and student screens are the prototype itself**, run in a full-screen frame with a storage bridge to the API (docs/08-teaching-engine.md). Sign-in uses the prototype's photo-wall login. The React app keeps routing, auth, the admin/officer console and all API calls. Prototype screens are replaced by React components only when a screen needs real structured data it cannot provide | Product owner: "same animation, same background as it is" | 2026-12-09 |
| 25 | **Teaching content lives in the database and is edited in the console**; the engine keeps its own copy as a fallback and lays the database copy over it at start. Images, audio and game generators stay in the app | Product owner ("make it dynamic") | 2026-12-10 |
| 26 | **What happens in the app is recorded as rows** (practice rounds with answers, quizzes, lesson steps, send home, levels, attendance) and reports are counted live from them; the nightly `report_school_daily` stays for later scale | Product owner ("make it dynamic") | 2026-12-10 |
| 24 | **Student/parent login shows the same 5 tabs** (Home, Books, Practice, Children, Me) and the same screens as the teacher app, after picking the child; starts at zero like a new teacher. Only teachers and principals can add children | Product owner | 2026-12-09 |
| 27 | **Admin menu runs across the top with dropdowns** (Reports · Accounts · Places ▾ · Teaching content ▾ · Settings ▾; drawer on phones) instead of the side icon rail; pages get the full width. Replaces the "light icon rail" part of #21 for the admin panel only | Product owner asked for a different menu and chose this style | 2026-12-10 |
| 28 | **Teachers are loaded from the integrated master database by CSV, switched off.** Accounts → Import teachers creates logins (mobile + `alfafln`) at the school given by UDISE or a **temporary code `S-…`** (the ALfA school id, for 8,274 schools with no UDISE yet; replace in Edit once known). Designations with head/HM/principal become principals. A mobile used by several records gets one login (the first); masked/missing mobiles get none — both listed in `teachers-not-loaded.csv`. Accounts stay switched off until an officer switches a district on (`POST /users/bulk-status`), because anyone knowing a teacher's number could otherwise sign in with the default password | Product owner chose: schools + teachers, switched off, load everything | 2026-12-10 |
| 23 | **Screens stay exactly as the prototype**: same control bar (📱 Mobile · 🖥 Desktop · हि · EN, top right on desktop, hidden on phones as in the original), same icons and positions. The app opens in the layout that fits the screen (<900 px mobile, else desktop); the Mobile/Desktop buttons still switch it for that visit; the choice is never saved to the account. Sign out is at the end of the Me tab (not in the control bar) | Product owner | 2026-12-09 |
| 19 | The first migration loads a frozen copy of `schema.sql` (`app/Database/Schema/schema_v0.2.0.sql`); later changes are normal incremental migrations | One source of truth, no hand-copied DDL | 2026-12-09 |

## Open questions

1. **Custom domains** — waiting for the domain from the product owner (e.g. `app.<domain>` on Amplify, `api.<domain>` on EC2). Needed for CORS (`alfa.corsOrigins`) and the API URL in Amplify.
2. **MSG91 DLT** — registration in progress. Needed: auth key, a DLT-approved OTP template id (with `##OTP##`). Until then `alfa.otpDebug = true` on staging only.
3. **Clusters** — the school list has clusters only for Vidisha (MP); other districts have none. Cluster officers can only be created where clusters exist; the superadmin can add clusters and move schools into them from Masters.
4. **Officer dashboards** — which numbers matter most at each level once teachers are active (current report: schools, teachers, sign-in coverage, active in 7 days, enrolment, lessons, practice, home sends, quizzes).
5. ~~**Bulk account creation**~~ — decided 2026-12-10 (#28): CSV import in Accounts.
6. **Speech-to-text** — browser speech recognition only works in Chrome on Android. Default: browser STT where available, otherwise save the voice note only.
