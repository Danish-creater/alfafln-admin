-- =====================================================================
-- ALfA Teacher Platform — MySQL 8 schema (design source of truth)
-- Version: 0.4.0 (content in DB + learning records live; no table changes)   Engine: InnoDB   Charset: utf8mb4_unicode_ci
--
-- Conventions
--   * id BIGINT UNSIGNED AUTO_INCREMENT primary keys.
--   * uuid CHAR(36) on every row a device can create offline; the client
--     generates it and the sync API upserts by it (idempotent replays).
--   * *_hi / *_en pairs for bilingual content (Hindi first, English second).
--   * created_at / updated_at on mutable tables; deleted_at = soft delete.
--   * Every `-- @domain` line groups the tables below it on the ER diagram.
--   * CodeIgniter 4 migrations are generated from / kept in step with this file.
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- @domain Geography & schools
CREATE TABLE states (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(8)   NOT NULL UNIQUE,
  name          VARCHAR(120) NOT NULL,
  name_hi       VARCHAR(120) NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NULL
);

CREATE TABLE districts (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  state_id      BIGINT UNSIGNED NOT NULL,
  name          VARCHAR(120) NOT NULL,
  name_hi       VARCHAR(120) NULL,
  code          VARCHAR(20)  NULL,                 -- LGD / UDISE district code
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NULL,
  UNIQUE KEY uq_district (state_id, name),
  FOREIGN KEY (state_id) REFERENCES states(id)
);

CREATE TABLE blocks (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  district_id   BIGINT UNSIGNED NOT NULL,
  name          VARCHAR(120) NOT NULL,
  name_hi       VARCHAR(120) NULL,
  code          VARCHAR(20)  NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NULL,
  UNIQUE KEY uq_block (district_id, name),
  FOREIGN KEY (district_id) REFERENCES districts(id)
);

CREATE TABLE clusters (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  block_id      BIGINT UNSIGNED NOT NULL,
  name          VARCHAR(120) NOT NULL,
  name_hi       VARCHAR(120) NULL,
  code          VARCHAR(20)  NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NULL,
  UNIQUE KEY uq_cluster (block_id, name),
  FOREIGN KEY (block_id) REFERENCES blocks(id)
);

CREATE TABLE programmes (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(40)  NOT NULL UNIQUE,      -- rct_intervention, geo_high_touch, light_touch
  name          VARCHAR(120) NOT NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE schools (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  udise_code       VARCHAR(20)  NULL UNIQUE,        -- 11-digit UDISE, or a temporary ALfA code 'S-…' until the UDISE is known
  name             VARCHAR(255) NOT NULL,
  state_id         BIGINT UNSIGNED NOT NULL,
  district_id      BIGINT UNSIGNED NOT NULL,
  block_id         BIGINT UNSIGNED NULL,
  cluster_id       BIGINT UNSIGNED NULL,
  programme_id     BIGINT UNSIGNED NULL,
  geography_label  VARCHAR(120) NULL,               -- "Lucknow (whole district)"
  school_type      VARCHAR(60)  NULL,
  head_teacher     VARCHAR(160) NULL,
  teachers_count   SMALLINT UNSIGNED NULL,
  students_count   INT UNSIGNED NULL,               -- grades 1–5
  note             VARCHAR(255) NULL,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL,
  KEY ix_school_block (block_id, name),
  FULLTEXT KEY ft_school_name (name),
  FOREIGN KEY (state_id) REFERENCES states(id),
  FOREIGN KEY (district_id) REFERENCES districts(id),
  FOREIGN KEY (block_id) REFERENCES blocks(id),
  FOREIGN KEY (cluster_id) REFERENCES clusters(id),
  FOREIGN KEY (programme_id) REFERENCES programmes(id)
);

-- @domain Identity & access
CREATE TABLE users (                                -- every login: username = mobile, default password 'alfafln'
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  role             ENUM('superadmin','state_admin','district_admin','block_admin','cluster_admin','principal','teacher','student') NOT NULL,
  name             VARCHAR(160) NOT NULL,
  mobile           CHAR(10)     NOT NULL UNIQUE,    -- the username
  email            VARCHAR(190) NULL,
  password_hash    VARCHAR(255) NOT NULL,           -- bcrypt; seeded from the default password
  password_changed_at DATETIME NULL,               -- NULL = still on the default password
  preferred_lang   ENUM('hi','en') NOT NULL DEFAULT 'hi',
  state_id         BIGINT UNSIGNED NULL,            -- jurisdiction: the anchor column for the role is required,
  district_id      BIGINT UNSIGNED NULL,            -- the ones above it are filled in for fast filtering
  block_id         BIGINT UNSIGNED NULL,
  cluster_id       BIGINT UNSIGNED NULL,
  school_id        BIGINT UNSIGNED NULL,            -- principal, teacher
  guardian_id      BIGINT UNSIGNED NULL,            -- student (family) login: the children of this guardian
  status           ENUM('active','suspended') NOT NULL DEFAULT 'active',
  onboarded_at     DATETIME NULL,
  last_login_at    DATETIME NULL,
  created_by       BIGINT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL,
  deleted_at       DATETIME NULL,
  KEY ix_user_role_scope (role, state_id, district_id, block_id, cluster_id, school_id),
  FOREIGN KEY (state_id) REFERENCES states(id),
  FOREIGN KEY (district_id) REFERENCES districts(id),
  FOREIGN KEY (block_id) REFERENCES blocks(id),
  FOREIGN KEY (cluster_id) REFERENCES clusters(id),
  FOREIGN KEY (school_id) REFERENCES schools(id),
  FOREIGN KEY (guardian_id) REFERENCES guardians(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
);

CREATE TABLE otp_requests (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mobile           CHAR(10)     NOT NULL,
  code_hash        VARCHAR(255) NOT NULL,
  purpose          ENUM('reset_password','verify_mobile') NOT NULL,
  attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at       DATETIME NOT NULL,
  consumed_at      DATETIME NULL,
  ip               VARCHAR(45)  NULL,
  provider_ref     VARCHAR(80)  NULL,               -- MSG91 request id
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_otp_mobile (mobile, created_at)
);

CREATE TABLE refresh_tokens (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          BIGINT UNSIGNED NOT NULL,
  token_hash       CHAR(64)     NOT NULL UNIQUE,
  device_label     VARCHAR(120) NULL,
  expires_at       DATETIME NOT NULL,
  revoked_at       DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
);

-- @domain Classes & staffing
CREATE TABLE academic_years (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  label            VARCHAR(20) NOT NULL UNIQUE,     -- 2026-27
  starts_on        DATE NOT NULL,
  ends_on          DATE NOT NULL,
  is_current       TINYINT(1) NOT NULL DEFAULT 0
);

CREATE TABLE subjects (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code             VARCHAR(10) NOT NULL UNIQUE,     -- hin, eng, mat, evs, oth, cs
  name_hi          VARCHAR(80) NOT NULL,
  name_en          VARCHAR(80) NOT NULL
);

CREATE TABLE class_sections (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  school_id        BIGINT UNSIGNED NOT NULL,
  academic_year_id BIGINT UNSIGNED NOT NULL,
  grade            TINYINT UNSIGNED NOT NULL,       -- 1–5
  section          CHAR(1) NOT NULL DEFAULT 'A',    -- A–D
  UNIQUE KEY uq_class (school_id, academic_year_id, grade, section),
  FOREIGN KEY (school_id) REFERENCES schools(id),
  FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
);

CREATE TABLE teacher_assignments (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  class_section_id BIGINT UNSIGNED NOT NULL,
  role             ENUM('class_teacher','subject_teacher') NOT NULL DEFAULT 'subject_teacher',
  UNIQUE KEY uq_assign (teacher_id, class_section_id),
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (class_section_id) REFERENCES class_sections(id)
);

CREATE TABLE teacher_assignment_subjects (
  teacher_assignment_id BIGINT UNSIGNED NOT NULL,
  subject_id            BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (teacher_assignment_id, subject_id),
  FOREIGN KEY (teacher_assignment_id) REFERENCES teacher_assignments(id),
  FOREIGN KEY (subject_id) REFERENCES subjects(id)
);

-- @domain Students & attendance
CREATE TABLE areas (                                 -- mohalla, for filtering and outreach
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  school_id        BIGINT UNSIGNED NOT NULL,
  name             VARCHAR(120) NOT NULL,
  name_hi          VARCHAR(120) NULL,
  UNIQUE KEY uq_area (school_id, name),
  FOREIGN KEY (school_id) REFERENCES schools(id)
);

CREATE TABLE guardians (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name             VARCHAR(160) NULL,
  mobile           CHAR(10) NOT NULL,
  whatsapp_opt_in  TINYINT(1) NOT NULL DEFAULT 1,
  preferred_lang   ENUM('hi','en') NOT NULL DEFAULT 'hi',
  consent_at       DATETIME NULL,                   -- parental consent for the child's data (DPDP)
  consent_by       BIGINT UNSIGNED NULL,            -- teacher who recorded it
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL,
  UNIQUE KEY uq_guardian_mobile (mobile),
  FOREIGN KEY (consent_by) REFERENCES users(id)
);

CREATE TABLE students (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  school_id        BIGINT UNSIGNED NOT NULL,
  class_section_id BIGINT UNSIGNED NOT NULL,
  area_id          BIGINT UNSIGNED NULL,
  guardian_id      BIGINT UNSIGNED NULL,
  name             VARCHAR(160) NOT NULL,
  name_local       VARCHAR(160) NULL,               -- Devanagari spelling
  roll_no          VARCHAR(20)  NULL,
  status           ENUM('active','left') NOT NULL DEFAULT 'active',
  created_by       BIGINT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL,
  deleted_at       DATETIME NULL,
  KEY ix_student_class (class_section_id, status),
  FOREIGN KEY (school_id) REFERENCES schools(id),
  FOREIGN KEY (class_section_id) REFERENCES class_sections(id),
  FOREIGN KEY (area_id) REFERENCES areas(id),
  FOREIGN KEY (guardian_id) REFERENCES guardians(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
);

CREATE TABLE student_book_levels (                  -- where each child is in each ALfA book · [filled by the app, v0.4.0]
  student_id       BIGINT UNSIGNED NOT NULL,
  book_id          BIGINT UNSIGNED NOT NULL,
  current_level    TINYINT UNSIGNED NOT NULL DEFAULT 1,
  updated_at       DATETIME NULL,
  PRIMARY KEY (student_id, book_id),
  FOREIGN KEY (student_id) REFERENCES students(id),
  FOREIGN KEY (book_id) REFERENCES books(id)
);

CREATE TABLE attendance_sessions (  -- [filled by the app, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  class_section_id BIGINT UNSIGNED NOT NULL,
  att_date         DATE NOT NULL,
  marked_by        BIGINT UNSIGNED NOT NULL,
  register_photo_upload_id BIGINT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL,
  UNIQUE KEY uq_att (class_section_id, att_date),
  FOREIGN KEY (class_section_id) REFERENCES class_sections(id),
  FOREIGN KEY (marked_by) REFERENCES users(id),
  FOREIGN KEY (register_photo_upload_id) REFERENCES uploads(id)
);

CREATE TABLE attendance_records (  -- [filled by the app, v0.4.0]
  attendance_session_id BIGINT UNSIGNED NOT NULL,
  student_id            BIGINT UNSIGNED NOT NULL,
  status                ENUM('present','absent') NOT NULL DEFAULT 'present',
  PRIMARY KEY (attendance_session_id, student_id),
  FOREIGN KEY (attendance_session_id) REFERENCES attendance_sessions(id),
  FOREIGN KEY (student_id) REFERENCES students(id)
);

CREATE TABLE student_app_tokens (                   -- QR → the child's own practice app
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token            CHAR(32) NOT NULL UNIQUE,
  class_section_id BIGINT UNSIGNED NOT NULL,
  student_id       BIGINT UNSIGNED NULL,            -- NULL = class-wide code, child picks name
  issued_by        BIGINT UNSIGNED NOT NULL,
  expires_at       DATETIME NULL,
  revoked_at       DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (class_section_id) REFERENCES class_sections(id),
  FOREIGN KEY (student_id) REFERENCES students(id),
  FOREIGN KEY (issued_by) REFERENCES users(id)
);

-- @domain Content: books & ALfA House
CREATE TABLE media_assets (                         -- everything served from S3 / CloudFront · [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  asset_key        VARCHAR(120) NOT NULL UNIQUE,    -- e.g. page:hin-06, aud:g_cnt_hi, img:h_ब
  kind             ENUM('page_image','image','audio','video','document','link') NOT NULL,
  lang             ENUM('hi','en','x') NULL,
  s3_key           VARCHAR(255) NULL,
  url              VARCHAR(500) NULL,               -- external (Drive/YouTube) when not on S3
  mime             VARCHAR(80)  NULL,
  bytes            INT UNSIGNED NULL,
  duration_ms      INT UNSIGNED NULL,
  version          SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE books (  -- [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code             VARCHAR(10) NOT NULL UNIQUE,     -- hin, num, eng
  subject_id       BIGINT UNSIGNED NOT NULL,
  title_hi         VARCHAR(120) NOT NULL,
  title_en         VARCHAR(120) NOT NULL,
  unit_label_hi    VARCHAR(20)  NOT NULL,           -- स्तर / Unit
  unit_label_en    VARCHAR(20)  NOT NULL,
  color_hex        CHAR(7) NOT NULL,
  total_pages      SMALLINT UNSIGNED NOT NULL,
  content_version  SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  FOREIGN KEY (subject_id) REFERENCES subjects(id)
);

CREATE TABLE book_levels (  -- [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  book_id          BIGINT UNSIGNED NOT NULL,
  level_no         TINYINT UNSIGNED NOT NULL,
  title_hi         VARCHAR(255) NOT NULL,
  title_en         VARCHAR(255) NOT NULL,
  UNIQUE KEY uq_level (book_id, level_no),
  FOREIGN KEY (book_id) REFERENCES books(id)
);

CREATE TABLE book_pages (  -- [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  book_id          BIGINT UNSIGNED NOT NULL,
  page_no          SMALLINT UNSIGNED NOT NULL,
  book_level_id    BIGINT UNSIGNED NULL,            -- NULL for intro / practice pages
  image_media_id   BIGINT UNSIGNED NOT NULL,
  UNIQUE KEY uq_page (book_id, page_no),
  FOREIGN KEY (book_id) REFERENCES books(id),
  FOREIGN KEY (book_level_id) REFERENCES book_levels(id),
  FOREIGN KEY (image_media_id) REFERENCES media_assets(id)
);

CREATE TABLE page_notes (                           -- teacher instructions printed in the book · [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  book_page_id     BIGINT UNSIGNED NOT NULL,
  tag              VARCHAR(40) NOT NULL,            -- M1 / M2 / A, Apply / T, Transfer / in class / at home / Level A…
  text_hi          TEXT NOT NULL,
  text_en          TEXT NULL,
  sort_order       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (book_page_id) REFERENCES book_pages(id)
);

CREATE TABLE page_hotspots (                        -- tappable QR / video links on a page
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  book_page_id     BIGINT UNSIGNED NOT NULL,
  url              VARCHAR(500) NOT NULL,
  x0 DECIMAL(6,5) NOT NULL, y0 DECIMAL(6,5) NOT NULL,
  x1 DECIMAL(6,5) NOT NULL, y1 DECIMAL(6,5) NOT NULL,
  FOREIGN KEY (book_page_id) REFERENCES book_pages(id)
);

CREATE TABLE level_activities (                     -- "more" class and home activities per level · [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  book_level_id    BIGINT UNSIGNED NOT NULL,
  setting          ENUM('class','home') NOT NULL,
  text_hi          TEXT NOT NULL,
  text_en          TEXT NULL,
  sort_order       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (book_level_id) REFERENCES book_levels(id)
);

CREATE TABLE level_demo_lines (                     -- the M1/M2 demo dialogue for the level · [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  book_level_id    BIGINT UNSIGNED NOT NULL,
  seq              TINYINT UNSIGNED NOT NULL,
  text_hi          TEXT NOT NULL,
  text_en          TEXT NOT NULL,
  UNIQUE KEY uq_demo (book_level_id, seq),
  FOREIGN KEY (book_level_id) REFERENCES book_levels(id)
);

CREATE TABLE house_parts (                          -- ALfA House: roof, 5 pillars, floor, 2 goals · [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code             VARCHAR(10) NOT NULL UNIQUE,     -- R, 1, 2, 3A, 3B, 4, 5, F, LIT, NUM
  kind             ENUM('roof','pillar','floor','goal') NOT NULL,
  title_hi         VARCHAR(160) NOT NULL,
  title_en         VARCHAR(160) NOT NULL,
  short_hi         VARCHAR(60)  NULL,
  icon             VARCHAR(16)  NULL,
  description_hi   TEXT NULL,
  description_en   TEXT NULL,
  why_hi           TEXT NULL,
  why_en           TEXT NULL,
  narration_media_id BIGINT UNSIGNED NULL,
  sort_order       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (narration_media_id) REFERENCES media_assets(id)
);

CREATE TABLE house_part_lookfors (                  -- "what to look for in class" · [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  house_part_id    BIGINT UNSIGNED NOT NULL,
  text_hi          TEXT NOT NULL,
  text_en          TEXT NULL,
  sort_order       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (house_part_id) REFERENCES house_parts(id)
);

CREATE TABLE house_part_media (
  house_part_id    BIGINT UNSIGNED NOT NULL,
  media_asset_id   BIGINT UNSIGNED NOT NULL,
  label            VARCHAR(160) NULL,
  sort_order       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (house_part_id, media_asset_id),
  FOREIGN KEY (house_part_id) REFERENCES house_parts(id),
  FOREIGN KEY (media_asset_id) REFERENCES media_assets(id)
);

CREATE TABLE ui_lines (                             -- praise, try-again, welcome quotes, tour, prompts · [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  line_key         VARCHAR(40) NOT NULL UNIQUE,
  text_hi          TEXT NOT NULL,
  text_en          TEXT NOT NULL,
  audio_hi_media_id BIGINT UNSIGNED NULL,
  audio_en_media_id BIGINT UNSIGNED NULL,
  FOREIGN KEY (audio_hi_media_id) REFERENCES media_assets(id),
  FOREIGN KEY (audio_en_media_id) REFERENCES media_assets(id)
);

-- @domain Practice games
CREATE TABLE games (                                -- 20 generators live in the client; this is the catalogue · [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code             VARCHAR(10) NOT NULL UNIQUE,     -- cnt, more, bdl, add … esent
  book_id          BIGINT UNSIGNED NOT NULL,
  name_hi          VARCHAR(80) NOT NULL,
  name_en          VARCHAR(80) NOT NULL,
  icon_media_id    BIGINT UNSIGNED NULL,
  icon_text        VARCHAR(8) NULL,                 -- ₹, ▲
  max_level        TINYINT UNSIGNED NOT NULL DEFAULT 9,
  sort_order       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (book_id) REFERENCES books(id),
  FOREIGN KEY (icon_media_id) REFERENCES media_assets(id)
);

CREATE TABLE level_games (                          -- which games fit each chapter (GMAP) · [content: loaded + editable, v0.4.0]
  book_level_id    BIGINT UNSIGNED NOT NULL,
  game_id          BIGINT UNSIGNED NOT NULL,
  sort_order       TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (book_level_id, game_id),
  FOREIGN KEY (book_level_id) REFERENCES book_levels(id),
  FOREIGN KEY (game_id) REFERENCES games(id)
);

CREATE TABLE practice_sessions (                    -- one round of 5 questions · [filled by the app, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  game_id          BIGINT UNSIGNED NOT NULL,
  level            TINYINT UNSIGNED NOT NULL,
  mode             ENUM('class','home','child_app') NOT NULL,
  teacher_id       BIGINT UNSIGNED NULL,
  student_id       BIGINT UNSIGNED NULL,
  class_section_id BIGINT UNSIGNED NULL,
  home_assignment_id BIGINT UNSIGNED NULL,
  questions_total  TINYINT UNSIGNED NOT NULL DEFAULT 5,
  first_try_correct TINYINT UNSIGNED NOT NULL DEFAULT 0,
  correct_total    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  started_at       DATETIME NOT NULL,
  finished_at      DATETIME NULL,
  KEY ix_ps_class_day (class_section_id, started_at),
  KEY ix_ps_student (student_id, started_at),
  FOREIGN KEY (game_id) REFERENCES games(id),
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (student_id) REFERENCES students(id),
  FOREIGN KEY (class_section_id) REFERENCES class_sections(id),
  FOREIGN KEY (home_assignment_id) REFERENCES home_assignments(id)
);

CREATE TABLE practice_answers (  -- [filled by the app, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  practice_session_id BIGINT UNSIGNED NOT NULL,
  q_index          TINYINT UNSIGNED NOT NULL,
  difficulty       TINYINT UNSIGNED NOT NULL,
  result           ENUM('first_try','after_try','wrong','skipped') NOT NULL,
  skill_tag        VARCHAR(40) NULL,                -- e.g. matra:ी — powers "stuck on" alerts
  answered_at      DATETIME NULL,
  UNIQUE KEY uq_pa (practice_session_id, q_index),
  FOREIGN KEY (practice_session_id) REFERENCES practice_sessions(id)
);

CREATE TABLE game_level_unlocks (                   -- highest level opened per game · [filled by the app, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  game_id          BIGINT UNSIGNED NOT NULL,
  teacher_id       BIGINT UNSIGNED NULL,
  student_id       BIGINT UNSIGNED NULL,
  unlocked_level   TINYINT UNSIGNED NOT NULL DEFAULT 1,
  updated_at       DATETIME NULL,
  UNIQUE KEY uq_unlock (game_id, teacher_id, student_id),
  FOREIGN KEY (game_id) REFERENCES games(id),
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (student_id) REFERENCES students(id)
);

CREATE TABLE class_goals (                          -- "make it the class goal"
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  class_section_id BIGINT UNSIGNED NOT NULL,
  game_id          BIGINT UNSIGNED NOT NULL,
  level            TINYINT UNSIGNED NOT NULL,
  title_hi         VARCHAR(160) NOT NULL,
  title_en         VARCHAR(160) NOT NULL,
  set_by           BIGINT UNSIGNED NOT NULL,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  closed_at        DATETIME NULL,
  FOREIGN KEY (class_section_id) REFERENCES class_sections(id),
  FOREIGN KEY (game_id) REFERENCES games(id),
  FOREIGN KEY (set_by) REFERENCES users(id)
);

-- @domain Teaching & teacher progress
CREATE TABLE lesson_sessions (                      -- one run of "today's class" (4 steps) · [filled by the app, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  class_section_id BIGINT UNSIGNED NULL,
  book_level_id    BIGINT UNSIGNED NOT NULL,
  book_page_id     BIGINT UNSIGNED NULL,
  steps_completed  TINYINT UNSIGNED NOT NULL DEFAULT 0,  -- M1, M2, A, T
  flow_stage       ENUM('page','steps','practice','send_home','register','done') NOT NULL DEFAULT 'page',
  started_at       DATETIME NOT NULL,
  completed_at     DATETIME NULL,
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (class_section_id) REFERENCES class_sections(id),
  FOREIGN KEY (book_level_id) REFERENCES book_levels(id),
  FOREIGN KEY (book_page_id) REFERENCES book_pages(id)
);

CREATE TABLE teacher_level_progress (               -- a star lights when taught AND sent home · [filled by the app, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  class_section_id BIGINT UNSIGNED NULL,
  book_level_id    BIGINT UNSIGNED NOT NULL,
  taught_at        DATETIME NULL,
  sent_home_at     DATETIME NULL,
  quiz_passed_at   DATETIME NULL,
  UNIQUE KEY uq_tlp (teacher_id, class_section_id, book_level_id),
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (class_section_id) REFERENCES class_sections(id),
  FOREIGN KEY (book_level_id) REFERENCES book_levels(id)
);

CREATE TABLE teacher_reading_state (                -- resume where the teacher left off
  teacher_id       BIGINT UNSIGNED NOT NULL,
  book_id          BIGINT UNSIGNED NOT NULL,
  last_page_no     SMALLINT UNSIGNED NOT NULL,
  updated_at       DATETIME NULL,
  PRIMARY KEY (teacher_id, book_id),
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (book_id) REFERENCES books(id)
);

CREATE TABLE teacher_bookmarks (
  teacher_id       BIGINT UNSIGNED NOT NULL,
  book_page_id     BIGINT UNSIGNED NOT NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (teacher_id, book_page_id),
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (book_page_id) REFERENCES book_pages(id)
);

CREATE TABLE teacher_page_notes (                   -- "My notes" tab on a page
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  book_page_id     BIGINT UNSIGNED NOT NULL,
  body             TEXT NOT NULL,
  updated_at       DATETIME NOT NULL,
  UNIQUE KEY uq_tpn (teacher_id, book_page_id),
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (book_page_id) REFERENCES book_pages(id)
);

CREATE TABLE teacher_activity_days (                -- teacher attendance, derived from app activity
  teacher_id       BIGINT UNSIGNED NOT NULL,
  activity_date    DATE NOT NULL,
  first_at         DATETIME NOT NULL,
  last_at          DATETIME NOT NULL,
  actions          SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (teacher_id, activity_date),
  FOREIGN KEY (teacher_id) REFERENCES users(id)
);

-- @domain Teacher learning & certification
CREATE TABLE quiz_sets (                            -- Galvaniser steps, level quizzes, basic teacher quiz · [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code             VARCHAR(20) NOT NULL UNIQUE,     -- gp-R, gp-1 … gp-F, lv-hin-3, basic
  kind             ENUM('galvaniser','level','basic') NOT NULL,
  house_part_id    BIGINT UNSIGNED NULL,
  book_level_id    BIGINT UNSIGNED NULL,
  title_hi         VARCHAR(160) NOT NULL,
  title_en         VARCHAR(160) NOT NULL,
  theme_hi         VARCHAR(255) NULL,
  theme_en         VARCHAR(255) NULL,
  pass_mark        TINYINT UNSIGNED NOT NULL,
  points           SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  sort_order       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (house_part_id) REFERENCES house_parts(id),
  FOREIGN KEY (book_level_id) REFERENCES book_levels(id)
);

CREATE TABLE quiz_questions (  -- [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quiz_set_id      BIGINT UNSIGNED NOT NULL,
  code             VARCHAR(20) NOT NULL,            -- R.0a, 1.2 …
  difficulty       TINYINT UNSIGNED NOT NULL DEFAULT 1,
  story_hi         TEXT NULL,
  story_en         TEXT NULL,
  question_hi      TEXT NOT NULL,
  question_en      TEXT NOT NULL,
  correct_index    TINYINT UNSIGNED NOT NULL,
  why_hi           TEXT NULL,  why_en   TEXT NULL,  -- scaffold: reasoning
  trap_hi          TEXT NULL,  trap_en  TEXT NULL,  -- scaffold: common mistake
  do_hi            TEXT NULL,  do_en    TEXT NULL,  -- scaffold: way forward (do)
  dont_hi          TEXT NULL,  dont_en  TEXT NULL,  -- scaffold: way forward (don't)
  sort_order       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_qq (quiz_set_id, code),
  FOREIGN KEY (quiz_set_id) REFERENCES quiz_sets(id)
);

CREATE TABLE quiz_options (  -- [content: loaded + editable, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quiz_question_id BIGINT UNSIGNED NOT NULL,
  idx              TINYINT UNSIGNED NOT NULL,
  text_hi          TEXT NOT NULL,
  text_en          TEXT NOT NULL,
  UNIQUE KEY uq_qo (quiz_question_id, idx),
  FOREIGN KEY (quiz_question_id) REFERENCES quiz_questions(id)
);

CREATE TABLE quiz_attempts (  -- [filled by the app, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  quiz_set_id      BIGINT UNSIGNED NOT NULL,
  score            TINYINT UNSIGNED NOT NULL DEFAULT 0,
  total            TINYINT UNSIGNED NOT NULL,
  passed           TINYINT(1) NOT NULL DEFAULT 0,
  started_at       DATETIME NOT NULL,
  finished_at      DATETIME NULL,
  KEY ix_qa_teacher (teacher_id, quiz_set_id),
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (quiz_set_id) REFERENCES quiz_sets(id)
);

CREATE TABLE quiz_attempt_answers (  -- [filled by the app, v0.4.0]
  quiz_attempt_id  BIGINT UNSIGNED NOT NULL,
  quiz_question_id BIGINT UNSIGNED NOT NULL,
  chosen_index     TINYINT UNSIGNED NOT NULL,
  is_correct       TINYINT(1) NOT NULL,
  PRIMARY KEY (quiz_attempt_id, quiz_question_id),
  FOREIGN KEY (quiz_attempt_id) REFERENCES quiz_attempts(id),
  FOREIGN KEY (quiz_question_id) REFERENCES quiz_questions(id)
);

CREATE TABLE teacher_questions (                    -- last Galvaniser step: "write my own question" · [filled by the app, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  house_part_id    BIGINT UNSIGNED NULL,
  body             TEXT NOT NULL,
  status           ENUM('submitted','accepted','returned') NOT NULL DEFAULT 'submitted',
  reviewed_by      BIGINT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at      DATETIME NULL,
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (house_part_id) REFERENCES house_parts(id),
  FOREIGN KEY (reviewed_by) REFERENCES users(id)
);

CREATE TABLE points_ledger (                        -- "points saved" deposits; balance = SUM(points) · [filled by the app, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  subject_id       BIGINT UNSIGNED NULL,
  source           ENUM('house_quiz','galvaniser_step','level_quiz','evidence','research','adjustment') NOT NULL,
  source_ref_id    BIGINT UNSIGNED NULL,
  points           INT NOT NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_points_once (teacher_id, source, source_ref_id),
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (subject_id) REFERENCES subjects(id)
);

CREATE TABLE evidence_items (                       -- class photos and other portfolio evidence
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  class_section_id BIGINT UNSIGNED NULL,
  kind             ENUM('class_photo','register_photo','video','other') NOT NULL,
  upload_id        BIGINT UNSIGNED NOT NULL,
  caption          VARCHAR(255) NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (class_section_id) REFERENCES class_sections(id),
  FOREIGN KEY (upload_id) REFERENCES uploads(id)
);

CREATE TABLE certificates (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  kind             ENUM('galvaniser','subject','outstanding_teacher') NOT NULL,
  subject_id       BIGINT UNSIGNED NULL,
  verify_code      CHAR(12) NOT NULL UNIQUE,
  pdf_upload_id    BIGINT UNSIGNED NULL,
  issued_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cert (teacher_id, kind, subject_id),
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (subject_id) REFERENCES subjects(id),
  FOREIGN KEY (pdf_upload_id) REFERENCES uploads(id)
);

CREATE TABLE reflections (                          -- reflection register
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  class_section_id BIGINT UNSIGNED NULL,
  lesson_session_id BIGINT UNSIGNED NULL,
  prompt           ENUM('went_well','needs_help','try_tomorrow') NOT NULL,
  mood             TINYINT UNSIGNED NULL,           -- 0–3
  body             TEXT NULL,                       -- typed or speech-to-text
  audio_upload_id  BIGINT UNSIGNED NULL,
  created_at       DATETIME NOT NULL,
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (class_section_id) REFERENCES class_sections(id),
  FOREIGN KEY (lesson_session_id) REFERENCES lesson_sessions(id),
  FOREIGN KEY (audio_upload_id) REFERENCES uploads(id)
);

CREATE TABLE reflection_photos (
  reflection_id    BIGINT UNSIGNED NOT NULL,
  upload_id        BIGINT UNSIGNED NOT NULL,
  sort_order       TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (reflection_id, upload_id),
  FOREIGN KEY (reflection_id) REFERENCES reflections(id),
  FOREIGN KEY (upload_id) REFERENCES uploads(id)
);

CREATE TABLE research_projects (                    -- opens after the certificate
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  class_section_id BIGINT UNSIGNED NULL,
  question         TEXT NOT NULL,
  status           ENUM('draft','active','submitted','reviewed') NOT NULL DEFAULT 'draft',
  started_at       DATETIME NULL,
  submitted_at     DATETIME NULL,
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (class_section_id) REFERENCES class_sections(id)
);

-- @domain Home practice & parent messages
CREATE TABLE message_templates (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code             VARCHAR(40) NOT NULL UNIQUE,
  kind             ENUM('home_practice','parent_note','broadcast','certificate') NOT NULL,
  text_hi          TEXT NOT NULL,
  text_en          TEXT NOT NULL
);

CREATE TABLE home_assignments (                     -- "Send home": practice, book pages, or child app · [filled by the app, v0.4.0]
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  class_section_id BIGINT UNSIGNED NULL,            -- NULL = all my classes
  book_level_id    BIGINT UNSIGNED NOT NULL,
  game_id          BIGINT UNSIGNED NULL,            -- focus game; all 9 levels stay open
  kind             ENUM('practice','pages','child_app') NOT NULL,
  link_token       CHAR(16) NOT NULL UNIQUE,        -- /h/{token} public parent link
  voice_upload_id  BIGINT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at       DATETIME NULL,
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (class_section_id) REFERENCES class_sections(id),
  FOREIGN KEY (book_level_id) REFERENCES book_levels(id),
  FOREIGN KEY (game_id) REFERENCES games(id),
  FOREIGN KEY (voice_upload_id) REFERENCES uploads(id)
);

CREATE TABLE messages (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  teacher_id       BIGINT UNSIGNED NOT NULL,
  kind             ENUM('home_assignment','parent_note','broadcast','certificate') NOT NULL,
  template_id      BIGINT UNSIGNED NULL,
  home_assignment_id BIGINT UNSIGNED NULL,
  body             TEXT NOT NULL,
  voice_upload_id  BIGINT UNSIGNED NULL,
  channel          ENUM('whatsapp_share','whatsapp_api','sms') NOT NULL DEFAULT 'whatsapp_share',
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (teacher_id) REFERENCES users(id),
  FOREIGN KEY (template_id) REFERENCES message_templates(id),
  FOREIGN KEY (home_assignment_id) REFERENCES home_assignments(id),
  FOREIGN KEY (voice_upload_id) REFERENCES uploads(id)
);

CREATE TABLE message_recipients (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id       BIGINT UNSIGNED NOT NULL,
  student_id       BIGINT UNSIGNED NULL,
  guardian_id      BIGINT UNSIGNED NULL,
  status           ENUM('queued','sent','delivered','read','opened','failed') NOT NULL DEFAULT 'queued',
  provider_msg_id  VARCHAR(120) NULL,
  updated_at       DATETIME NULL,
  KEY ix_mr_msg (message_id, status),
  FOREIGN KEY (message_id) REFERENCES messages(id),
  FOREIGN KEY (student_id) REFERENCES students(id),
  FOREIGN KEY (guardian_id) REFERENCES guardians(id)
);

-- @domain Reports
CREATE TABLE report_school_daily (                  -- nightly aggregate; officer dashboards roll it up the hierarchy
  school_id            BIGINT UNSIGNED NOT NULL,
  report_date          DATE NOT NULL,
  state_id             BIGINT UNSIGNED NOT NULL,
  district_id          BIGINT UNSIGNED NOT NULL,
  block_id             BIGINT UNSIGNED NULL,
  cluster_id           BIGINT UNSIGNED NULL,
  teachers_total       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  teachers_active      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  students_total       INT UNSIGNED NOT NULL DEFAULT 0,
  students_present     INT UNSIGNED NOT NULL DEFAULT 0,
  lessons_taught       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  home_sends           SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  practice_sessions    INT UNSIGNED NOT NULL DEFAULT 0,
  students_practised   INT UNSIGNED NOT NULL DEFAULT 0,
  quizzes_passed       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  stars_lit_total      INT UNSIGNED NOT NULL DEFAULT 0,
  certificates_total   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  computed_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (school_id, report_date),
  KEY ix_rsd_district (district_id, report_date),
  KEY ix_rsd_block (block_id, report_date),
  KEY ix_rsd_cluster (cluster_id, report_date),
  FOREIGN KEY (school_id) REFERENCES schools(id),
  FOREIGN KEY (state_id) REFERENCES states(id),
  FOREIGN KEY (district_id) REFERENCES districts(id),
  FOREIGN KEY (block_id) REFERENCES blocks(id),
  FOREIGN KEY (cluster_id) REFERENCES clusters(id)
);

-- @domain Files, sync & audit
CREATE TABLE user_app_state (                       -- teaching engine storage: one row per prototype key per user
  user_id          BIGINT UNSIGNED NOT NULL,
  state_key        VARCHAR(120) NOT NULL,           -- alfa26_prof, alfa26_lv, alfa21_note_*, alfa27_gp …
  state_value      MEDIUMTEXT NOT NULL,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, state_key),
  FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE uploads (                              -- user files in S3 (private bucket, presigned)
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  owner_user_id    BIGINT UNSIGNED NOT NULL,
  purpose          ENUM('reflection_audio','reflection_photo','register_photo','class_photo','voice_note','certificate_pdf','other') NOT NULL,
  s3_key           VARCHAR(255) NOT NULL UNIQUE,
  mime             VARCHAR(80) NOT NULL,
  bytes            INT UNSIGNED NULL,
  status           ENUM('pending','stored','deleted') NOT NULL DEFAULT 'pending',
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (owner_user_id) REFERENCES users(id)
);

CREATE TABLE sync_batches (                         -- offline outbox replays; idempotency log
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          BIGINT UNSIGNED NOT NULL,
  client_batch_id  CHAR(36) NOT NULL UNIQUE,
  ops_count        SMALLINT UNSIGNED NOT NULL,
  applied_count    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  status           ENUM('applied','partial','rejected') NOT NULL,
  errors           JSON NULL,
  received_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE audit_log (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          BIGINT UNSIGNED NULL,
  action           VARCHAR(60) NOT NULL,
  entity           VARCHAR(60) NOT NULL,
  entity_id        BIGINT UNSIGNED NULL,
  meta             JSON NULL,
  ip               VARCHAR(45) NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_audit_entity (entity, entity_id),
  FOREIGN KEY (user_id) REFERENCES users(id)
);

SET FOREIGN_KEY_CHECKS = 1;
