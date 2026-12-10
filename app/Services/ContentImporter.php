<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Loads the teaching engine's content (exported to app/Database/Content/content_v1.json by
 * the front end's tools/proto/export_content.py) into the content tables.
 *
 * Re-runnable: rows are matched on their natural keys (book code, level no, page no, game code,
 * quiz set code + question code, house part code, line key) and updated, so ids that practice
 * sessions, quiz attempts and lesson sessions point to never change. Lists that nothing points
 * to (page notes, level activities, demo lines, look-fors, level games) are replaced.
 */
class ContentImporter
{
    /** engine book code => subjects.code */
    public const SUBJECT = ['hin' => 'hin', 'num' => 'mat', 'eng' => 'eng'];

    private BaseConnection $db;
    private string $now;
    private array $counts = [];

    public function __construct(?BaseConnection $db = null)
    {
        $this->db  = $db ?? db_connect();
        $this->now = date('Y-m-d H:i:s');
    }

    public static function defaultFile(): string
    {
        return APPPATH . 'Database/Content/content_v1.json';
    }

    /** @return array<string,int> rows written per table */
    public function import(string $file): array
    {
        if (! is_file($file)) {
            throw new RuntimeException("Content file not found: {$file}");
        }
        $c = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        $this->db->transStart();
        $books = $this->books($c);
        $this->media($c);
        $levels = $this->levels($c, $books);
        $this->pages($c, $books, $levels);
        $games = $this->games($c, $books);
        $this->levelGames($c, $levels, $games);
        $parts = $this->house($c);
        $this->quizzes($c, $parts);
        $this->lines($c);
        $this->db->transComplete();
        if (! $this->db->transStatus()) {
            throw new RuntimeException('Content import failed: ' . json_encode($this->db->error()));
        }
        ContentBuilder::forget();

        return $this->counts;
    }

    // ---------------------------------------------------------------- helpers

    /** Insert or update by $key; returns the row id. */
    private function upsert(string $table, array $key, array $data): int
    {
        $row = $this->db->table($table)->select('id')->where($key)->get()->getRowArray();
        if ($row) {
            if ($data) {
                $this->db->table($table)->where('id', $row['id'])->update($data);
            }
            $id = (int) $row['id'];
        } else {
            $this->db->table($table)->insert($key + $data);
            $id = (int) $this->db->insertID();
        }
        $this->counts[$table] = ($this->counts[$table] ?? 0) + 1;

        return $id;
    }

    private function insert(string $table, array $data): void
    {
        $this->db->table($table)->insert($data);
        $this->counts[$table] = ($this->counts[$table] ?? 0) + 1;
    }

    private static function pair($v): array
    {
        $v = is_array($v) ? $v : [$v, $v];

        return [(string) ($v[0] ?? ''), (string) ($v[1] ?? $v[0] ?? '')];
    }

    private static function nz(?string $s): ?string
    {
        return ($s === null || trim($s) === '') ? null : $s;
    }

    // ---------------------------------------------------------------- books & pages

    private function books(array $c): array
    {
        $ids = [];
        $sort = 0;
        foreach ($c['books'] as $code => $b) {
            $scode   = self::SUBJECT[$code] ?? $code;
            $subject = $this->db->table('subjects')->select('id')->where('code', $scode)->get()->getRowArray();
            if (! $subject) {
                // a new database: migrations run before the BaseDataSeeder, so add the book's subject here
                $names = ['hin' => ['हिंदी', 'Hindi'], 'mat' => ['गणित', 'Mathematics'], 'eng' => ['अंग्रेज़ी', 'English']][$scode] ?? [$scode, $scode];
                $this->db->table('subjects')->insert(['code' => $scode, 'name_hi' => $names[0], 'name_en' => $names[1]]);
                $subject = ['id' => $this->db->insertID()];
            }
            [$th, $te] = self::pair($b['book']);
            [$uh, $ue] = self::pair($b['unit']);
            $ids[$code] = $this->upsert('books', ['code' => $code], [
                'subject_id'    => $subject['id'],
                'title_hi'      => $th,
                'title_en'      => $te,
                'unit_label_hi' => $uh,
                'unit_label_en' => $ue,
                'color_hex'     => $b['hx'],
                'total_pages'   => (int) ($c['npg'][$code] ?? 0),
            ]);
            $sort++;
        }

        return $ids;
    }

    private function media(array $c): void
    {
        foreach ($c['pages'] as $key => $url) {
            $this->upsert('media_assets', ['asset_key' => 'page:' . $key], ['kind' => 'page_image', 'lang' => 'x', 'url' => $url, 'mime' => 'image/webp']);
        }
    }

    private function levels(array $c, array $books): array
    {
        $ids = [];
        foreach ($c['ins'] as $code => $book) {
            foreach ($book['levels'] as $i => $lv) {
                $en = $c['en_titles'][$code][$i] ?? $lv['t'];
                $ids[$code][$i] = $this->upsert('book_levels', ['book_id' => $books[$code], 'level_no' => $i + 1], [
                    'title_hi' => $lv['t'],
                    'title_en' => $en,
                ]);
            }
        }

        return $ids;
    }

    private function pages(array $c, array $books, array $levels): void
    {
        foreach ($c['ins'] as $code => $book) {
            $levelOf = [];
            $items   = [];
            foreach ($book['levels'] as $i => $lv) {
                foreach ($lv['pages'] as $pg) {
                    $levelOf[(int) $pg['p']] = $levels[$code][$i];
                    $items[(int) $pg['p']]   = $pg['items'] ?? [];
                }
                // class and home activities
                $this->db->table('level_activities')->where('book_level_id', $levels[$code][$i])->delete();
                foreach (['c' => 'class', 'h' => 'home'] as $k => $setting) {
                    foreach ($lv['more'][$k] ?? [] as $n => $a) {
                        $this->insert('level_activities', ['book_level_id' => $levels[$code][$i], 'setting' => $setting, 'text_hi' => (string) ($a[1] ?? ''), 'text_en' => null, 'sort_order' => $n]);
                    }
                }
                // M1/M2 demo dialogue
                $this->db->table('level_demo_lines')->where('book_level_id', $levels[$code][$i])->delete();
                foreach ($c['ex'][$code][$i] ?? [] as $n => $line) {
                    [$h, $e] = self::pair($line);
                    $this->insert('level_demo_lines', ['book_level_id' => $levels[$code][$i], 'seq' => $n + 1, 'text_hi' => $h, 'text_en' => $e]);
                }
            }
            $npg = (int) ($c['npg'][$code] ?? 0);
            for ($p = 1; $p <= $npg; $p++) {
                $key   = $code . '-' . str_pad((string) $p, 2, '0', STR_PAD_LEFT);
                $media = $this->db->table('media_assets')->select('id')->where('asset_key', 'page:' . $key)->get()->getRowArray();
                if (! $media) {
                    $media = ['id' => $this->upsert('media_assets', ['asset_key' => 'page:' . $key], ['kind' => 'page_image', 'lang' => 'x', 'url' => "/proto/a/pages/{$key}.webp", 'mime' => 'image/webp'])];
                }
                $pageId = $this->upsert('book_pages', ['book_id' => $books[$code], 'page_no' => $p], [
                    'book_level_id'  => $levelOf[$p] ?? null,
                    'image_media_id' => $media['id'],
                ]);
                $this->db->table('page_notes')->where('book_page_id', $pageId)->delete();
                foreach ($items[$p] ?? [] as $n => $it) {
                    $this->insert('page_notes', ['book_page_id' => $pageId, 'tag' => (string) ($it[0] ?? ''), 'text_hi' => (string) ($it[1] ?? ''), 'text_en' => null, 'sort_order' => $n]);
                }
            }
        }
    }

    // ---------------------------------------------------------------- games

    private function games(array $c, array $books): array
    {
        $ids = [];
        foreach ($c['games'] as $n => $g) {
            $icon = null;
            if (! empty($g['pic'])) {
                $icon = $this->upsert('media_assets', ['asset_key' => 'img:' . $g['pic']], ['kind' => 'image', 'lang' => 'x', 'url' => '/proto/a/img/' . $g['pic'] . '.webp']);
            }
            $ids[$g['id']] = $this->upsert('games', ['code' => $g['id']], [
                'book_id'       => $books[$g['s']],
                'name_hi'       => $g['hi'],
                'name_en'       => $g['en'],
                'icon_media_id' => $icon,
                'icon_text'     => isset($g['ic']) ? mb_substr((string) $g['ic'], 0, 8) : null,
                'max_level'     => 9,
                'sort_order'    => $n,
            ]);
        }

        return $ids;
    }

    private function levelGames(array $c, array $levels, array $games): void
    {
        foreach ($c['gmap'] as $code => $perLevel) {
            foreach ($perLevel as $i => $list) {
                if (! isset($levels[$code][$i])) {
                    continue;
                }
                $this->db->table('level_games')->where('book_level_id', $levels[$code][$i])->delete();
                foreach ($list as $n => $g) {
                    if (isset($games[$g])) {
                        $this->insert('level_games', ['book_level_id' => $levels[$code][$i], 'game_id' => $games[$g], 'sort_order' => $n]);
                    }
                }
            }
        }
    }

    // ---------------------------------------------------------------- ALfA House

    private function house(array $c): array
    {
        $h   = $c['house'];
        $ids = [];
        $ids['R'] = $this->upsert('house_parts', ['code' => 'R'], [
            'kind' => 'roof', 'title_hi' => $h['ROOF']['t'], 'title_en' => $h['ROOF']['en'],
            'description_hi' => $h['ROOF']['d'] ?? null, 'sort_order' => 0,
        ]);
        $this->lookfors($ids['R'], $h['ROOF']['q'] ?? []);
        foreach ($h['PIL'] as $p) {
            $code       = (string) $p['n'];
            $ids[$code] = $this->upsert('house_parts', ['code' => $code], [
                'kind' => 'pillar', 'title_hi' => $p['t'], 'title_en' => $p['en'], 'short_hi' => $p['sh'] ?? null,
                'icon' => $p['ic'] ?? null, 'description_hi' => $p['d'] ?? null, 'why_hi' => $p['w'] ?? null,
                'sort_order' => (int) $p['n'],
            ]);
            $this->lookfors($ids[$code], $p['look'] ?? []);
        }
        $ids['F'] = $this->upsert('house_parts', ['code' => 'F'], [
            'kind' => 'floor', 'title_hi' => $h['FLOOR']['t'], 'title_en' => $h['FLOOR']['en'],
            'description_hi' => $h['FLOOR']['d'] ?? null, 'sort_order' => 9,
        ]);

        return $ids;
    }

    private function lookfors(int $partId, array $list): void
    {
        $this->db->table('house_part_lookfors')->where('house_part_id', $partId)->delete();
        foreach ($list as $n => $txt) {
            $this->insert('house_part_lookfors', ['house_part_id' => $partId, 'text_hi' => (string) $txt, 'sort_order' => $n]);
        }
    }

    // ---------------------------------------------------------------- quizzes

    private function quizzes(array $c, array $parts): void
    {
        // the ALfA House quiz (stage 1) and the level quiz: pass marks and points as in the engine
        $this->quizSet('house', 'basic', null, ['ALfA घर क्विज़', 'ALfA House quiz'], null, 8, 20, 0, $c['house_quiz'], 'H');
        $this->quizSet('level', 'level', null, ['शिक्षक क्विज़', 'Teacher quiz'], null, 6, 4, 1, $c['level_quiz'], 'L');
        foreach ($c['galvaniser'] as $n => $set) {
            $code = (string) $set['id'];
            $this->quizSet('gp-' . $code, 'galvaniser', $parts[$code] ?? null, [$set['hi'], $set['en']], [$set['th'] ?? null, $set['te'] ?? null], (int) $set['pass_'], 10, 10 + $n, $set['qs'], null);
        }
    }

    private function quizSet(string $code, string $kind, ?int $part, array $title, ?array $theme, int $pass, int $points, int $sort, array $qs, ?string $prefix): void
    {
        $setId = $this->upsert('quiz_sets', ['code' => $code], [
            'kind' => $kind, 'house_part_id' => $part, 'title_hi' => $title[0], 'title_en' => $title[1],
            'theme_hi' => $theme[0] ?? null, 'theme_en' => $theme[1] ?? null,
            'pass_mark' => $pass, 'points' => $points, 'sort_order' => $sort,
        ]);
        $keep = [];
        foreach ($qs as $n => $q) {
            $qcode = $prefix ? $prefix . ($n + 1) : (string) $q['id'];
            [$qh, $qe] = self::pair($q['q']);
            [$sh, $se] = self::pair($q['s'] ?? ['', '']);
            [$xh, $xe] = self::pair($q['x'] ?? ['', '']);
            [$mh, $me] = self::pair($q['m'] ?? ['', '']);
            [$dh, $de] = self::pair($q['do'] ?? ['', '']);
            [$nh, $ne] = self::pair($q['dn'] ?? ['', '']);
            $qid = $this->upsert('quiz_questions', ['quiz_set_id' => $setId, 'code' => $qcode], [
                'difficulty' => (int) ($q['d'] ?? 1), 'story_hi' => self::nz($sh), 'story_en' => self::nz($se),
                'question_hi' => $qh, 'question_en' => $qe, 'correct_index' => (int) $q['a'],
                'why_hi' => self::nz($xh), 'why_en' => self::nz($xe), 'trap_hi' => self::nz($mh), 'trap_en' => self::nz($me),
                'do_hi' => self::nz($dh), 'do_en' => self::nz($de), 'dont_hi' => self::nz($nh), 'dont_en' => self::nz($ne),
                'sort_order' => $n,
            ]);
            $keep[] = $qid;
            foreach ($q['o'] as $i => $o) {
                [$oh, $oe] = self::pair($o);
                $this->upsert('quiz_options', ['quiz_question_id' => $qid, 'idx' => $i], ['text_hi' => $oh, 'text_en' => $oe]);
            }
            $this->db->table('quiz_options')->where('quiz_question_id', $qid)->where('idx >=', count($q['o']))->delete();
        }
    }

    // ---------------------------------------------------------------- spoken / shown lines

    private function lines(array $c): void
    {
        foreach ($c['lines'] as $key => $v) {
            [$h, $e] = self::pair($v);
            $this->upsert('ui_lines', ['line_key' => mb_substr((string) $key, 0, 40)], ['text_hi' => $h, 'text_en' => $e]);
        }
    }
}
