# 06 · Content migration

## Sources
- `ALfA-3.4-teacher-app-offline.html` — embedded `ASSETS` (pages, img, aud, ins, house, ex, lines, qr, npg), `GP` (Galvaniser quiz), `UPD` (UP school tree), plus JS constants (`GAMES`, `GMAP`, `HP`, `EP`, `HS`, `ES`, `QUIZ`, `PQ`, `TR`, `FOUR`, `STEPS`, message templates).
- `DEVI_School_List_Pan_India.xlsx` — sheet *Implementation schools*: 27,841 rows (S.No, geography, programme, state, district, block, cluster, school name, UDISE, type, head teacher, teachers, students gr 1–5, note); sheet *Overview*: 21 geographies.

## Step 1 — extract (done)
`python3 -I tools/content/extract_prototype.py <html> <xlsx> <out>` writes:
- `assets/pages/*.webp` (136), `assets/audio/*.mp3` (244), `assets/img/*.webp|png` (68) — non-ASCII keys such as `h_ब` are encoded as `h_u092c`; the original key is kept in `manifest.json`.
- `content/books_instructions.json`, `book_page_counts.json`, `page_hotspots.json`, `alfa_house.json`, `demo_scripts.json`, `ui_lines.json`, `galvaniser_quiz.json`, `upd_school_tree.json`, `schools.csv`.
The export is not committed (23 MB of media); it goes to S3. The script is committed so the export can be rebuilt.

## Step 2 — upload media (Phase 0)
`php spark content:upload <export_dir> --version=1` puts files at `s3://alfa-content-{env}/content/v1/{pages|audio|img}/…` and inserts `media_assets` rows (`asset_key` = `page:hin-06`, `aud:g_cnt_hi`, `img:h_ब`).

## Step 3 — seed content ✅ (v0.4.0)
Built as: `tools/proto/export_content.py` (front end) → `app/Database/Content/content_v1.json` → `App\Services\ContentImporter` (migration `LoadContent`, command `php spark content:import [--force]`). Natural keys keep ids stable on re-import. Page images are `media_assets` rows pointing at `/proto/a/pages/…` until step 2 moves them to S3. Plan as first written:
`php spark content:import <export_dir>`:
- `books` (hin/num/eng with colours and page counts) → `book_levels` → `book_pages` (level = the level whose page list contains the page) → `page_notes` (tag, text) → `page_hotspots` → `level_activities` (`more.c` class, `more.h` home) → `level_demo_lines` (`ex`).
- English translations of Hindi/Maths level titles come from the prototype's `EN_T`; note texts are Hindi-only for Hindi/Maths books today (`text_en` NULL) — flag for the content team.
- `house_parts`, `house_part_lookfors`, `house_part_media` (Drive links as `media_assets.kind=link`).
- `games` (20, from `GAMES`) and `level_games` (from `GMAP`).
- `quiz_sets` + `quiz_questions` + `quiz_options` from `GP` (8 Galvaniser sets), the basic teacher quiz (`QUIZ`) and the house quiz (`PQ`).
- `ui_lines` from `lines` with their audio clips; `message_templates` from the prototype's parent messages.

## Step 4 — schools (Phase 0)
`php spark schools:import schools.csv`: upsert states → districts (from *district*; geography label kept on the school) → blocks → clusters → programmes (`RCT (intervention)`, `Geography-wide, high-touch`) → schools keyed by UDISE (rows without UDISE inserted by name + block). Re-runnable.
Data notes: 372 rows have no UDISE, 52 no block, 24,105 no cluster, 758 no enrolment.
