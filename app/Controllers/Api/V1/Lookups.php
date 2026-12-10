<?php

namespace App\Controllers\Api\V1;

use App\Controllers\Api\BaseApi;
use App\Libraries\ApiException;
use App\Libraries\AuthContext;

/**
 * Small id/name lists for dropdowns, limited to the caller's area and active rows.
 * GET /lookups/{states|districts|blocks|clusters|schools|programmes|subjects}?parent_id=&q=&limit=
 */
class Lookups extends BaseApi
{
    private const DEF = [
        'states'     => ['table' => 'states', 'parent' => null, 'scope' => ['state_id' => 't.id']],
        'districts'  => ['table' => 'districts', 'parent' => 't.state_id', 'scope' => ['state_id' => 't.state_id', 'district_id' => 't.id']],
        'blocks'     => ['table' => 'blocks', 'parent' => 't.district_id', 'join' => ['districts d', 'd.id = t.district_id'],
            'scope' => ['state_id' => 'd.state_id', 'district_id' => 't.district_id', 'block_id' => 't.id']],
        'clusters'   => ['table' => 'clusters', 'parent' => 't.block_id', 'join' => ['blocks b', 'b.id = t.block_id'],
            'scope' => ['district_id' => 'b.district_id', 'block_id' => 't.block_id', 'cluster_id' => 't.id']],
        'schools'    => ['table' => 'schools', 'parent' => null, 'scope' => ['state_id' => 't.state_id', 'district_id' => 't.district_id',
            'block_id' => 't.block_id', 'cluster_id' => 't.cluster_id', 'school_id' => 't.id']],
        'programmes' => ['table' => 'programmes', 'parent' => null, 'scope' => []],
        'subjects'   => ['table' => 'subjects', 'parent' => null, 'scope' => [], 'name' => 'name_en', 'active' => false],
    ];

    /** Content lists for the content editor (no area scoping; content is the same everywhere). */
    private const CONTENT = [
        'books'       => "SELECT id, CONCAT(title_en, ' (', code, ')') AS name FROM books ORDER BY id",
        'book-levels' => "SELECT l.id, CONCAT(b.title_en, ' · ', b.unit_label_en, ' ', l.level_no, ': ', l.title_en) AS name, l.book_id AS parent_id FROM book_levels l JOIN books b ON b.id = l.book_id ORDER BY l.book_id, l.level_no",
        'book-pages'  => "SELECT p.id, CONCAT(b.title_en, ' · page ', p.page_no, IF(l.level_no IS NULL, '', CONCAT(' (', b.unit_label_en, ' ', l.level_no, ')'))) AS name, p.book_id AS parent_id FROM book_pages p JOIN books b ON b.id = p.book_id LEFT JOIN book_levels l ON l.id = p.book_level_id ORDER BY p.book_id, p.page_no",
        'quiz-sets'   => "SELECT id, CONCAT(title_en, ' (', code, ')') AS name FROM quiz_sets ORDER BY sort_order",
        'house-parts' => "SELECT id, CONCAT(title_en, ' · ', title_hi) AS name FROM house_parts ORDER BY sort_order",
    ];

    public function list($what = null)
    {
        if (isset(self::CONTENT[$what])) {
            return $this->handle(function () use ($what) {
                $rows = db_connect()->query(self::CONTENT[$what])->getResultArray();
                $pid  = (int) $this->request->getGet('parent_id');
                if ($pid) {
                    $rows = array_values(array_filter($rows, static fn ($r) => (int) ($r['parent_id'] ?? 0) === $pid));
                }

                return $this->ok(array_map(static fn ($r) => ['id' => (int) $r['id'], 'name' => $r['name']], $rows));
            });
        }

        return $this->handle(function () use ($what) {
            $def = self::DEF[$what] ?? throw new ApiException('NOT_FOUND', 'Unknown list', 404);
            $nm  = $def['name'] ?? 'name';
            $b   = db_connect()->table($def['table'] . ' t');
            $b->select($what === 'schools' ? 't.id, t.name, t.udise_code, t.block_id, t.cluster_id' : "t.id, t.{$nm} AS name" . ($what === 'subjects' ? ', t.code, t.name_hi' : ''));
            if (isset($def['join'])) {
                $b->join(...$def['join']);
            }
            if (($def['active'] ?? true)) {
                $b->where('t.is_active', 1);
            }
            foreach (AuthContext::chain() as $lvl => $id) {
                if (isset($def['scope'][$lvl])) {
                    $b->where($def['scope'][$lvl], $id);
                }
            }
            $pid = $this->request->getGet('parent_id');
            if ($def['parent'] && $pid) {
                $b->where($def['parent'], (int) $pid);
            }
            if ($what === 'schools') {
                foreach (['district_id', 'block_id', 'cluster_id'] as $c) {
                    if ($v = $this->request->getGet($c)) {
                        $b->where('t.' . $c, (int) $v);
                    }
                }
            }
            if (($q = trim((string) $this->request->getGet('q'))) !== '') {
                $b->groupStart()->like("t.{$nm}", $q);
                if ($what === 'schools') {
                    $b->orLike('t.udise_code', $q);
                }
                $b->groupEnd();
            }
            $limit = max(1, min(1000, (int) ($this->request->getGet('limit') ?? 500)));
            $rows  = $b->orderBy("t.{$nm}", 'ASC')->limit($limit)->get()->getResultArray();
            foreach ($rows as &$r) {
                foreach ($r as $k => $v) {
                    if ($v !== null && ($k === 'id' || str_ends_with($k, '_id'))) {
                        $r[$k] = (int) $v;
                    }
                }
            }

            return $this->ok($rows);
        });
    }
}
