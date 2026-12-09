# 02 · Architecture

## System at a glance

```
 Teacher phone / laptop (PWA, works offline)            Parent phone            Child phone
 ┌──────────────────────────────────────────┐        ┌──────────────┐       ┌──────────────┐
 │ React app  ── Service worker (Workbox)    │        │ /h/{token}   │       │ /k/{token}   │
 │   │            precache shell + content   │        │ practice,    │       │ child app    │
 │   ├─ Dexie (IndexedDB): my data + outbox  │        │ book pages   │       │ (same build) │
 │   └─ game generators run on the device    │        └──────┬───────┘       └──────┬───────┘
 └──────┬───────────────────────┬────────────┘               │                      │
        │ HTTPS JSON /api/v1    │ GET media                  │                      │
        ▼                       ▼                            ▼                      ▼
 ┌──────────────┐        ┌──────────────┐  AWS Amplify Hosting serves the React build (all routes)
 │ EC2: Nginx + │        │ CloudFront   │
 │ PHP-FPM +    │──────▶ │ → S3 content │  (book pages, audio, images — public, versioned, long cache)
 │ CodeIgniter 4│ presign│ S3 uploads   │  (voice notes, photos, certificates — private, presigned URLs)
 └──────┬───────┘        └──────────────┘
        │ private subnet
        ▼
 ┌──────────────┐        external: SMS OTP provider · WhatsApp (share links → later Business API)
 │ RDS MySQL 8  │
 └──────────────┘
```

Region: **ap-south-1 (Mumbai)** for everything, so school and child data stays in India.

## Front end — `alfafln-frontend` (React, hosted on AWS Amplify)

| Concern | Choice | Why |
|---|---|---|
| Build | Vite + React 18 + TypeScript (strict) | fast builds on Amplify, typed port of the prototype |
| Routing | React Router (data routers) | screens map 1:1 to prototype `SCR.*` |
| Server state | TanStack Query | caching, retries, background refresh |
| Offline store | Dexie (IndexedDB) | teacher data, outbox of unsent changes, recorded audio blobs |
| Offline shell | vite-plugin-pwa (Workbox) | installable app, precache shell; content packs cached on "Download once" |
| UI state | Zustand | language, layout mode, today's-class flow |
| i18n | i18next, `hi` default + `en` | every string has both; content comes bilingual from the API |
| Styling | CSS modules + design tokens ported from the prototype (`--g`, `--hin`, `--num`, `--eng`, v3.4 type scale with 14 pt floor) | keep the tested look |
| Audio/voice | HTMLAudio for clips; `speechSynthesis` for generated questions; `MediaRecorder` for voice; Web Speech API for speak-to-write | same as prototype, with graceful fallbacks |
| Games | `src/features/practice/generators/*.ts` — the 20 `GEN.*` functions ported as pure functions with a seeded RNG | unit-testable, identical behaviour |
| Tests | Vitest + Testing Library; Playwright smoke on phone viewport | |
| Quality | ESLint, Prettier, Husky pre-commit | |

Folder layout:
```
src/
  app/            router, providers, layout (mobile/desktop), nav, top bar
  api/            typed client, endpoints, auth refresh
  offline/        dexie db, outbox, sync engine, content-pack downloader
  i18n/           hi.json, en.json
  design/         tokens.css, base components (Sheet, Toast, BigButton, Seg, Stars…)
  features/
    auth/ onboarding/ home/ house/ books/ reader/ lesson-flow/ practice/
    children/ attendance/ send-home/ parents/ learning/ (staircase, quizzes)
    register/ certificates/ me/ child-app/ parent-link/
  assets/         icons only (content media comes from the CDN)
```
Amplify: `main` → production, `develop` → staging, pull-request previews on. SPA rewrite `</^[^.]+$|\.(?!(css|js|json|webp|png|svg|mp3|woff2|webmanifest)$)([^.]+$)/>` → `/index.html`. Env: `VITE_API_BASE_URL`, `VITE_CDN_BASE_URL`, `VITE_SENTRY_DSN` (optional).

## Back end — `alfafln-admin` (CodeIgniter 4 on EC2, API only)

| Concern | Choice |
|---|---|
| Runtime | PHP 8.3, CodeIgniter 4 (latest 4.x), Composer |
| Web | Nginx + PHP-FPM on Amazon Linux 2023 / Ubuntu 24.04, behind an ALB with an ACM certificate (pilot: single EC2 + Let's Encrypt is acceptable) |
| API style | REST JSON under `/api/v1`, `ResourceController`s, one response envelope `{data, meta, error}` |
| Auth | Mobile number + password → JWT access token (15 min, HS256) + rotating refresh token (30 days, SHA-256 hashed in `refresh_tokens`); forgot password by MSG91 OTP; `jwt:<roles>` route filter + area scoping |
| Libraries | `firebase/php-jwt` today; later `aws/aws-sdk-php` (S3 presign) and `dompdf/dompdf` (certificates). School import reads CSV, so no spreadsheet library is needed |
| Data access | CI4 Models + Entities; business rules in `app/Services` (StarRule, PointsService, SyncService, QuizService…) |
| Schema | CI4 migrations kept in step with `docs/database/schema.sql`; seeders + `spark` commands for content and schools |
| Jobs | `spark` commands run by cron/systemd timers: send queued messages, generate certificate PDFs, nightly aggregates for officer reports |
| Tests | PHPUnit with CI4 `FeatureTestTrait` against a MySQL test database |
| Docs | OpenAPI 3.1 at `docs/api/openapi.yaml`, served at `/api/docs` in staging |

Folder layout:
```
app/
  Config/            Routes.php (all /api/v1 routes), Filters.php, Cors.php
  Controllers/Api/V1/ Auth, Schools, Me, Classes, Students, Attendance, Content, Practice,
                      Lessons, Progress, Quizzes, Points, Certificates, Reflections,
                      HomeAssignments, Messages, Uploads, Sync, Public (parent/child links), Admin/*
  Filters/           JwtAuth, Role, Scope, Throttle, Cors, RequestId
  Services/          domain logic (no HTTP)
  Models/ Entities/
  Database/Migrations/ Database/Seeds/
  Commands/          ImportSchools, ImportContent, UploadContentToS3, BuildEr, SendMessages
tests/
docs/                same docs folder as the web repo (copy kept in sync)
```

## Roles and areas (v0.2.0, built)

| Role | Anchored to | Signs in to | Can manage accounts | Masters |
|---|---|---|---|---|
| superadmin | — | Console | everyone | read + write all |
| state_admin | state | Console | district, block, cluster officers, principals, teachers, students in the state | read own state |
| district_admin | district | Console | block, cluster officers and below in the district | read own district |
| block_admin | block | Console | cluster officers and below in the block | read own block |
| cluster_admin | cluster | Console | principals, teachers, students in the cluster | read own cluster |
| principal | school | Console (school view) | teachers and student logins of the school | read own school |
| teacher | school | Teacher app | student logins of the school | — |
| student | school (+ guardian) | Student app (family login, pick child) | — | — |

- Username is the mobile number (unique across all accounts); new accounts get `alfafln`; superadmin, officers and principals can reset an account back to it.
- Every account stores its full chain (`state_id … school_id`); `Hierarchy::resolve()` fills it from the lowest level chosen, and `AuthContext::chain()` limits every list, lookup and report to the caller's area.
- Reports (`/reports/overview`) start at the caller's area and drill down one level per click to the teachers of a school; schools with no block/cluster show as "Not assigned".

## Data and storage

- **RDS MySQL 8** (8.0 or 8.4 LTS), `utf8mb4_unicode_ci`, private subnets, automated backups 14 days, Multi-AZ in production. Schema: `docs/database/schema.sql`, diagram: `docs/database/er-diagram.html` (published) and `er-diagram.md` (Mermaid).
- **S3 `alfa-content-{env}`**: book pages, audio, images under `content/v{n}/…`, served through CloudFront (origin access control), immutable cache headers; a new content version gets a new prefix.
- **S3 `alfa-uploads-{env}`**: private, SSE-S3, block public access. Flow: client asks `POST /uploads` → API returns a presigned PUT (5 min) + `upload_id` → client uploads directly → client confirms → API marks `stored`. Reads use short-lived presigned GETs. Lifecycle: voice notes for parents expire after 90 days.
- The EC2 instance uses an **IAM role** for S3; secrets (DB password, JWT key, SMS key) in **SSM Parameter Store**; nothing secret in either repo.

## Offline and sync (the core design constraint)

The prototype promises "download once, then works offline"; teachers are on low-end Android phones with patchy data.

1. **App shell** precached by the service worker.
2. **Content packs**: `GET /content/manifest` lists each book's version and files. "Download" stores the JSON (levels, notes, house, games, quizzes) in IndexedDB and media in Cache Storage. Updates download only changed files.
3. **My data**: `GET /me/bootstrap` (profile, classes, students, progress, settings) on login and pull-to-refresh; `GET /sync/changes?since=cursor` for deltas.
4. **Writes go to an outbox first.** Every create/update carries a client-generated `uuid`; the UI updates immediately. The sync engine posts batches to `POST /sync` when online. The server applies each op idempotently (upsert by `uuid`), records the batch in `sync_batches`, and returns per-op results.
5. **Conflicts**: event rows (practice sessions/answers, quiz attempts, lesson sessions, reflections) are append-only, so they never conflict. Editable rows (students, page notes, attendance for a day) use last-write-wins on `updated_at`, with the server copy returned when it wins.
6. **Media offline**: voice notes and photos are kept as blobs in IndexedDB and uploaded via presigned URLs when back online, then linked by `upload_id`.
7. Server-side rules that must not be gamed (points, certificates, the star rule) are recomputed on the server from synced events; the client shows its own estimate until synced.

## Public links (no login)

- `/h/{token}` parent link → `GET /public/home-assignments/{token}`: level, focus game, book page URLs, teacher's voice note. Practice results post back with the token.
- `/k/{token}` child app → `GET /public/child/{token}`: child picks their name (first name only shown), practises; sessions post with the token and count for the class.
- Tokens are random, revocable, expire, and are rate-limited per IP. No other child data is exposed.

## Security and privacy

- Children's personal data (name, class, guardian mobile, voice recordings of a child) falls under India's **DPDP Act 2023**, which requires verifiable parental consent for children's data. Collect the minimum, record consent per guardian (to add to `guardians` once the programme decides the consent method), and never expose child data on public links beyond first names.
- Passwords: bcrypt. Forgot-password OTP: 6 digits, bcrypt-hashed, 5-minute expiry, 5 attempts, one per minute per mobile; the forgot endpoint answers the same for unknown numbers. JWT signed with a key from SSM, rotated yearly.
- Officers see only their area (the hierarchy columns on their own `users` row), enforced in every list, lookup and report query.
- HTTPS only, HSTS, CORS restricted to the Amplify domains, request IDs, audit log for staff actions and deletions.

## Environments and delivery

| Env | Front end | API | DB |
|---|---|---|---|
| local | `npm run dev` | `php spark serve` or Docker compose (php-fpm, nginx, mysql) | local MySQL |
| staging | Amplify `develop` branch | EC2 staging (t3.small) | RDS db.t4g.micro |
| production | Amplify `main` branch | EC2 (t3.medium+) behind ALB, auto-recovery | RDS db.t4g.small+, Multi-AZ |

CI/CD: GitHub Actions on the API repo runs PHPUnit + PHPStan, then deploys to EC2 (SSH or CodeDeploy), runs `php spark migrate`, reloads PHP-FPM. Amplify builds the web repo on push.
