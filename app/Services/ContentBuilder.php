<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Builds the teaching engine's content from the content tables, in the same shape the
 * engine keeps it (ASSETS.ins, EN_T, ASSETS.ex, GAMES, GMAP, QUIZ, PQ, GP, ASSETS.house,
 * ASSETS.lines, BK). The engine overlays it on its built-in copy at start (overrides.js),
 * so whatever the admin edits shows up in the app.
 *
 * Cached; every content write calls ContentBuilder::forget().
 */
class ContentBuilder
{
    private const CACHE = 'alfa_content_v1';

    public static function forget(): void
    {
        cache()->delete(self::CACHE);
    }

    /** @return array{data: array, etag: string} */
    public static function get(): array
    {
        $hit = cache(self::CACHE);
        if (is_array($hit)) {
            return $hit;
        }
        $data = (new self())->build();
        $out  = ['data' => $data, 'etag' => '"' . md5(json_encode($data, JSON_UNESCAPED_UNICODE)) . '"'];
        cache()->save(self::CACHE, $out, 86400);

        return $out;
    }

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    private function rows(string $sql, array $bind = []): array
    {
        return $this->db->query($sql, $bind)->getResultArray();
    }

    public function build(): array
    {
        $books = $this->rows('SELECT * FROM books ORDER BY id');
        if (! $books) {
            return ['empty' => true];
        }
        $bookCode = array_column($books, 'code', 'id');
        $out      = ['version' => 1, 'books' => [], 'ins' => [], 'en_titles' => [], 'ex' => [], 'games' => [], 'gmap' => []];

        foreach ($books as $b) {
            $out['books'][$b['code']] = ['hx' => $b['color_hex'], 'book' => [$b['title_hi'], $b['title_en']], 'unit' => [$b['unit_label_hi'], $b['unit_label_en']]];
        }

        // levels → pages → notes; class/home activities; demo dialogue
        $levels = $this->rows('SELECT * FROM book_levels ORDER BY book_id, level_no');
        $pages  = $this->rows('SELECT id, book_id, page_no, book_level_id FROM book_pages WHERE book_level_id IS NOT NULL ORDER BY book_id, page_no');
        $notes  = $this->group($this->rows('SELECT book_page_id, tag, text_hi FROM page_notes ORDER BY book_page_id, sort_order, id'), 'book_page_id');
        $acts   = $this->group($this->rows('SELECT book_level_id, setting, text_hi FROM level_activities ORDER BY book_level_id, sort_order, id'), 'book_level_id');
        $demo   = $this->group($this->rows('SELECT book_level_id, text_hi, text_en FROM level_demo_lines ORDER BY book_level_id, seq'), 'book_level_id');
        $byLvl  = $this->group($pages, 'book_level_id');
        foreach ($levels as $l) {
            $code = $bookCode[$l['book_id']];
            $more = ['c' => [], 'h' => []];
            foreach ($acts[$l['id']] ?? [] as $a) {
                $more[$a['setting'] === 'home' ? 'h' : 'c'][] = ['', $a['text_hi']];
            }
            $out['ins'][$code]['levels'][] = [
                'id'    => (int) $l['id'],
                't'     => $l['title_hi'],
                'pages' => array_map(fn ($p) => ['p' => (int) $p['page_no'], 'items' => array_map(fn ($n) => [$n['tag'], $n['text_hi']], $notes[$p['id']] ?? [])], $byLvl[$l['id']] ?? []),
                'more'  => $more,
            ];
            $out['en_titles'][$code][] = $l['title_en'];
            $out['ex'][$code][]        = array_map(fn ($d) => [$d['text_hi'], $d['text_en']], $demo[$l['id']] ?? []);
        }

        // games and which games fit each level
        foreach ($this->rows('SELECT g.*, b.code AS book FROM games g JOIN books b ON b.id = g.book_id ORDER BY g.sort_order, g.id') as $g) {
            $out['games'][] = ['id' => $g['code'], 's' => $g['book'], 'hi' => $g['name_hi'], 'en' => $g['name_en']];
        }
        $lg = $this->group($this->rows('SELECT lg.book_level_id, g.code FROM level_games lg JOIN games g ON g.id = lg.game_id ORDER BY lg.book_level_id, lg.sort_order'), 'book_level_id');
        foreach ($levels as $l) {
            $out['gmap'][$bookCode[$l['book_id']]][] = array_column($lg[$l['id']] ?? [], 'code');
        }

        // quizzes
        $sets = $this->rows('SELECT * FROM quiz_sets ORDER BY sort_order, id');
        $qs   = $this->group($this->rows('SELECT * FROM quiz_questions ORDER BY quiz_set_id, sort_order, id'), 'quiz_set_id');
        $opts = $this->group($this->rows('SELECT quiz_question_id, text_hi, text_en FROM quiz_options ORDER BY quiz_question_id, idx'), 'quiz_question_id');
        $out['galvaniser'] = [];
        foreach ($sets as $s) {
            $list = [];
            foreach ($qs[$s['id']] ?? [] as $q) {
                $o = array_map(fn ($x) => [$x['text_hi'], $x['text_en']], $opts[$q['id']] ?? []);
                if ($s['kind'] !== 'galvaniser') {
                    $list[] = ['q' => [$q['question_hi'], $q['question_en']], 'o' => $o, 'a' => (int) $q['correct_index']];
                    continue;
                }
                $list[] = [
                    'id' => $q['code'], 'p' => substr($s['code'], 3), 'd' => (int) $q['difficulty'],
                    's'  => [(string) $q['story_hi'], (string) $q['story_en']], 'q' => [$q['question_hi'], $q['question_en']],
                    'o'  => $o, 'a' => (int) $q['correct_index'],
                    'x'  => [(string) $q['why_hi'], (string) $q['why_en']], 'm' => [(string) $q['trap_hi'], (string) $q['trap_en']],
                    'do' => [(string) $q['do_hi'], (string) $q['do_en']], 'dn' => [(string) $q['dont_hi'], (string) $q['dont_en']],
                ];
            }
            if ($s['code'] === 'house') {
                $out['house_quiz'] = $list;
            } elseif ($s['code'] === 'level') {
                $out['level_quiz'] = $list;
            } else {
                $out['galvaniser'][] = ['id' => substr($s['code'], 3), 'hi' => $s['title_hi'], 'en' => $s['title_en'], 'th' => $s['theme_hi'], 'te' => $s['theme_en'], 'pass_' => (int) $s['pass_mark'], 'n' => count($list), 'qs' => $list];
            }
        }

        // ALfA House texts
        $look  = $this->group($this->rows('SELECT house_part_id, text_hi FROM house_part_lookfors ORDER BY house_part_id, sort_order, id'), 'house_part_id');
        $house = ['PIL' => []];
        foreach ($this->rows('SELECT * FROM house_parts ORDER BY sort_order, id') as $p) {
            $l = array_column($look[$p['id']] ?? [], 'text_hi');
            if ($p['kind'] === 'roof') {
                $house['ROOF'] = ['t' => $p['title_hi'], 'en' => $p['title_en'], 'd' => $p['description_hi'], 'q' => $l];
            } elseif ($p['kind'] === 'floor') {
                $house['FLOOR'] = ['t' => $p['title_hi'], 'en' => $p['title_en'], 'd' => $p['description_hi']];
            } elseif ($p['kind'] === 'pillar') {
                $house['PIL'][] = ['n' => (int) $p['code'], 'sh' => $p['short_hi'], 't' => $p['title_hi'], 'en' => $p['title_en'], 'ic' => $p['icon'], 'd' => $p['description_hi'], 'w' => $p['why_hi'], 'look' => $l];
            }
        }
        $out['house'] = $house;

        // spoken and shown lines (praise, try again, welcome, tour…)
        $out['lines'] = [];
        foreach ($this->rows('SELECT line_key, text_hi, text_en FROM ui_lines') as $r) {
            $out['lines'][$r['line_key']] = [$r['text_hi'], $r['text_en']];
        }

        return $out;
    }

    private function group(array $rows, string $key): array
    {
        $g = [];
        foreach ($rows as $r) {
            $g[$r[$key]][] = $r;
        }

        return $g;
    }
}
