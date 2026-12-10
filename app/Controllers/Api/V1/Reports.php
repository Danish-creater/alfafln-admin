<?php

namespace App\Controllers\Api\V1;

use App\Controllers\Api\BaseApi;
use App\Libraries\ApiException;
use App\Libraries\AuthContext;
use App\Libraries\Roles;

/**
 * Progress reports that roll up the hierarchy.
 *
 * GET /reports/overview?level=all|state|district|block|cluster|school&id=&days=30
 *   Without level/id the report starts at the caller's own area (superadmin: the whole country).
 *   Returns totals for the area and one row per unit one level below it
 *   (country → states → districts → blocks → clusters → schools → teachers).
 *
 * GET /reports/learning?level=&id=&days=30
 *   What is being taught and learnt in the area, per subject: levels taught (and starred: taught and
 *   sent home), practice per game (rounds, % correct), teacher quizzes (attempts, passed); at school
 *   level also one row per child.
 *
 * All numbers are counted live from the learning tables the teaching engine fills
 * (lesson_sessions, practice_sessions, quiz_attempts, home_assignments, teacher_level_progress,
 * attendance_*); see Services/TeachingRecorder.
 */
class Reports extends BaseApi
{
    private const NEXT = ['all' => 'state', 'state' => 'district', 'district' => 'block', 'block' => 'cluster', 'cluster' => 'school', 'school' => 'teacher'];
    private const TABLE = ['state' => 'states', 'district' => 'districts', 'block' => 'blocks', 'cluster' => 'clusters', 'school' => 'schools'];
    private const PARENT_COL = ['state' => null, 'district' => 'state_id', 'block' => 'district_id', 'cluster' => 'block_id', 'school' => 'cluster_id'];

    public function overview()
    {
        return $this->handle(function () {
            $days  = max(1, min(365, (int) ($this->request->getGet('days') ?? 30)));
            $since = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
            $wk    = date('Y-m-d', strtotime('-6 days'));
            [$level, $id] = $this->resolveScope();
            $db = db_connect();

            $col   = $level === 'all' ? null : $this->col($level);
            $where = $col ? "s.{$col} = " . (int) $id : '1=1';

            $totals = $this->metrics($where, $since, $wk);
            if ($level !== 'school') {
                $totals['units'] = $this->unitCounts($level, $id);
            }

            $child = self::NEXT[$level];
            $rows  = [];
            if ($child === 'teacher') {
                $rows = $db->query("SELECT u.id, u.name, u.mobile, u.role, u.last_login_at,
                        (u.password_changed_at IS NULL) AS default_password,
                        (SELECT COUNT(*) FROM teacher_activity_days a WHERE a.teacher_id = u.id AND a.activity_date >= ?) AS active_days,
                        (SELECT MAX(a.activity_date) FROM teacher_activity_days a WHERE a.teacher_id = u.id) AS last_active_on,
                        (SELECT COUNT(*) FROM lesson_sessions l WHERE l.teacher_id = u.id AND l.started_at >= ?) AS lessons_taught,
                        (SELECT COUNT(*) FROM home_assignments h WHERE h.teacher_id = u.id AND h.created_at >= ?) AS home_sends,
                        (SELECT COUNT(*) FROM practice_sessions p WHERE p.teacher_id = u.id AND p.started_at >= ?) AS practice_sessions,
                        (SELECT COUNT(*) FROM quiz_attempts q WHERE q.teacher_id = u.id AND q.passed = 1) AS quizzes_passed,
                        (SELECT COUNT(*) FROM teacher_level_progress t WHERE t.teacher_id = u.id AND t.taught_at IS NOT NULL AND t.sent_home_at IS NOT NULL) AS stars,
                        (SELECT COALESCE(SUM(pl.points), 0) FROM points_ledger pl WHERE pl.teacher_id = u.id) AS points,
                        (SELECT COUNT(*) FROM students st WHERE st.created_by = u.id AND st.deleted_at IS NULL) AS children
                    FROM users u WHERE u.school_id = ? AND u.role IN ('principal','teacher') AND u.deleted_at IS NULL
                    ORDER BY u.role, u.name", [$since, $since, $since, $since, (int) $id])->getResultArray();
                foreach ($rows as &$r) {
                    foreach (['id', 'active_days', 'lessons_taught', 'home_sends', 'practice_sessions', 'quizzes_passed', 'stars', 'points', 'children', 'default_password'] as $k) {
                        $r[$k] = (int) $r[$k];
                    }
                }
                unset($r);
            } else {
                $t      = self::TABLE[$child];
                $ccol   = $this->col($child);
                $parent = self::PARENT_COL[$child];
                // children: rows of the next level; for schools in a block without clusters, list them by block too
                $filter = $level === 'all' ? '1=1' : ($child === 'school' ? "g.{$level}_id = " . (int) $id : "g.{$parent} = " . (int) $id);
                $extra  = $child === 'school' ? ', g.udise_code' : '';
                $units  = $db->query("SELECT g.id, g.name{$extra} FROM {$t} g WHERE {$filter} ORDER BY g.name")->getResultArray();
                foreach ($units as $u) {
                    $rows[] = ['id' => (int) $u['id'], 'name' => $u['name'], 'level' => $child] + array_filter(['udise_code' => $u['udise_code'] ?? null])
                        + $this->metrics("s.{$ccol} = " . (int) $u['id'], $since, $wk);
                }
                // schools not yet placed under a unit of this level (e.g. no cluster in the source list)
                if ($level !== 'all' && $child !== 'school') {
                    $m = $this->metrics('s.' . $this->col($level) . ' = ' . (int) $id . " AND s.{$ccol} IS NULL", $since, $wk);
                    if ($m['schools'] > 0) {
                        $rows[] = ['id' => null, 'name' => 'Not assigned to a ' . $child, 'level' => $child, 'unassigned' => true] + $m;
                    }
                }
            }

            return $this->ok([
                'scope'       => ['level' => $level, 'id' => $id, 'name' => $this->nameOf($level, $id), 'path' => $this->path($level, $id)],
                'period_days' => $days,
                'totals'      => $totals,
                'rows_level'  => $child,
                'rows'        => $rows,
            ]);
        });
    }

    public function learning()
    {
        return $this->handle(function () {
            $days  = max(1, min(365, (int) ($this->request->getGet('days') ?? 30)));
            $since = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
            [$level, $id] = $this->resolveScope();
            $db    = db_connect();
            $where = $level === 'all' ? '1=1' : 's.' . $this->col($level) . ' = ' . (int) $id;
            // teachers of the area / practice rounds of the area (a child's school, else the teacher's)
            $T = "JOIN users u ON u.id = %s JOIN schools s ON s.id = u.school_id WHERE {$where}";
            $P = "LEFT JOIN students st ON st.id = p.student_id LEFT JOIN users u ON u.id = p.teacher_id JOIN schools s ON s.id = COALESCE(st.school_id, u.school_id) WHERE {$where} AND p.started_at >= '{$since}'";

            $subjects = [];
            foreach ($db->query('SELECT id, code, title_hi, title_en, unit_label_en FROM books ORDER BY id')->getResultArray() as $b) {
                $levels = $db->query('SELECT bl.id, bl.level_no, bl.title_hi, bl.title_en,
                        (SELECT COUNT(*) FROM teacher_level_progress t ' . sprintf($T, 't.teacher_id') . ' AND t.book_level_id = bl.id AND t.taught_at IS NOT NULL) AS teachers_taught,
                        (SELECT COUNT(*) FROM teacher_level_progress t ' . sprintf($T, 't.teacher_id') . ' AND t.book_level_id = bl.id AND t.sent_home_at IS NOT NULL) AS teachers_sent_home,
                        (SELECT COUNT(*) FROM teacher_level_progress t ' . sprintf($T, 't.teacher_id') . ' AND t.book_level_id = bl.id AND t.taught_at IS NOT NULL AND t.sent_home_at IS NOT NULL) AS teachers_starred,
                        (SELECT COUNT(*) FROM teacher_level_progress t ' . sprintf($T, 't.teacher_id') . ' AND t.book_level_id = bl.id AND t.quiz_passed_at IS NOT NULL) AS teachers_quiz_passed,
                        (SELECT COUNT(*) FROM lesson_sessions l ' . sprintf($T, 'l.teacher_id') . " AND l.book_level_id = bl.id AND l.started_at >= '{$since}') AS lessons
                    FROM book_levels bl WHERE bl.book_id = ? ORDER BY bl.level_no", [$b['id']])->getResultArray();
                $games = $db->query("SELECT g.code, g.name_hi, g.name_en,
                        (SELECT COUNT(*) FROM practice_sessions p {$P} AND p.game_id = g.id) AS rounds,
                        (SELECT COALESCE(ROUND(100 * SUM(p.correct_total) / NULLIF(SUM(p.questions_total), 0)), 0) FROM practice_sessions p {$P} AND p.game_id = g.id) AS accuracy,
                        (SELECT COALESCE(ROUND(100 * SUM(p.first_try_correct) / NULLIF(SUM(p.questions_total), 0)), 0) FROM practice_sessions p {$P} AND p.game_id = g.id) AS first_try,
                        (SELECT COALESCE(MAX(p.level), 0) FROM practice_sessions p {$P} AND p.game_id = g.id) AS top_level
                    FROM games g WHERE g.book_id = ? ORDER BY g.sort_order", [$b['id']])->getResultArray();
                $subjects[] = [
                    'code' => $b['code'], 'title_hi' => $b['title_hi'], 'title_en' => $b['title_en'], 'unit' => $b['unit_label_en'],
                    'levels' => array_map(static fn ($r) => array_map(static fn ($v) => is_numeric($v) ? (int) $v : $v, $r), $levels),
                    'games'  => array_map(static fn ($r) => array_map(static fn ($v) => is_numeric($v) ? (int) $v : $v, $r), $games),
                ];
            }
            $quizzes = $db->query('SELECT qs.code, qs.kind, qs.title_hi, qs.title_en, qs.pass_mark,
                    (SELECT COUNT(*) FROM quiz_attempts q ' . sprintf($T, 'q.teacher_id') . " AND q.quiz_set_id = qs.id AND q.started_at >= '{$since}') AS attempts,
                    (SELECT COUNT(DISTINCT q.teacher_id) FROM quiz_attempts q " . sprintf($T, 'q.teacher_id') . ' AND q.quiz_set_id = qs.id AND q.passed = 1) AS teachers_passed,
                    (SELECT COALESCE(ROUND(AVG(100 * q.score / q.total)), 0) FROM quiz_attempts q ' . sprintf($T, 'q.teacher_id') . " AND q.quiz_set_id = qs.id AND q.started_at >= '{$since}') AS avg_score
                FROM quiz_sets qs ORDER BY qs.sort_order")->getResultArray();

            $children = null;
            if ($level === 'school') {
                $children = $db->query("SELECT st.uuid, st.name, cs.grade, cs.section, u.name AS teacher,
                        COUNT(p.id) AS rounds, COALESCE(ROUND(100 * SUM(p.correct_total) / NULLIF(SUM(p.questions_total), 0)), 0) AS accuracy,
                        MAX(p.started_at) AS last_practice_at,
                        (SELECT COALESCE(ROUND(100 * SUM(ar.status = 'present') / NULLIF(COUNT(*), 0)), NULL) FROM attendance_records ar JOIN attendance_sessions a ON a.id = ar.attendance_session_id WHERE ar.student_id = st.id AND a.att_date >= ?) AS attendance_pct
                    FROM students st JOIN class_sections cs ON cs.id = st.class_section_id LEFT JOIN users u ON u.id = st.created_by
                    LEFT JOIN practice_sessions p ON p.student_id = st.id AND p.started_at >= ?
                    WHERE st.school_id = ? AND st.deleted_at IS NULL AND st.status = 'active'
                    GROUP BY st.id ORDER BY cs.grade, cs.section, st.name", [$since, $since, (int) $id])->getResultArray();
                $lv = $db->query('SELECT sbl.student_id, s2.uuid, b.code, sbl.current_level FROM student_book_levels sbl JOIN students s2 ON s2.id = sbl.student_id JOIN books b ON b.id = sbl.book_id WHERE s2.school_id = ?', [(int) $id])->getResultArray();
                $byKid = [];
                foreach ($lv as $r) {
                    $byKid[$r['uuid']][$r['code']] = (int) $r['current_level'];
                }
                foreach ($children as &$c) {
                    $c['grade']  = (int) $c['grade'];
                    $c['rounds'] = (int) $c['rounds'];
                    $c['accuracy'] = (int) $c['accuracy'];
                    $c['attendance_pct'] = $c['attendance_pct'] === null ? null : (int) $c['attendance_pct'];
                    $c['levels'] = (object) ($byKid[$c['uuid']] ?? []);
                }
                unset($c);
            }

            return $this->ok([
                'scope'       => ['level' => $level, 'id' => $id, 'name' => $this->nameOf($level, $id), 'path' => $this->path($level, $id)],
                'period_days' => $days,
                'subjects'    => $subjects,
                'quizzes'     => array_map(static fn ($r) => array_map(static fn ($v) => is_numeric($v) ? (int) $v : $v, $r), $quizzes),
                'children'    => $children,
            ]);
        });
    }

    /** Requested area, defaulting to (and limited to) the caller's own area. */
    private function resolveScope(): array
    {
        $me    = $this->user();
        $chain = AuthContext::chain();
        $level = $this->request->getGet('level');
        $id    = (int) $this->request->getGet('id');

        if (! $level) {
            $anchor = Roles::ANCHOR[$me['role']];
            if ($anchor === null) {
                return ['all', null];
            }

            return [str_replace('_id', '', $anchor), (int) $me[$anchor]];
        }
        if (! isset(self::NEXT[$level]) || ($level !== 'all' && ! $id)) {
            throw new ApiException('VALIDATION', 'Unknown report level', 422);
        }
        if ($level === 'all') {
            if ($me['role'] !== Roles::SUPERADMIN) {
                throw new ApiException('FORBIDDEN', 'That area is outside yours', 403);
            }

            return ['all', null];
        }
        // the requested unit must sit inside the caller's area
        $unitChain = \App\Services\Hierarchy::resolve([$level . '_id' => $id]);
        if (! \App\Services\Hierarchy::contains($chain, $unitChain)) {
            throw new ApiException('FORBIDDEN', 'That area is outside yours', 403);
        }

        return [$level, $id];
    }

    private function metrics(string $where, string $since, string $wk): array
    {
        $r = db_connect()->query("SELECT
            (SELECT COUNT(*) FROM schools s WHERE {$where} AND s.is_active = 1) AS schools,
            (SELECT COUNT(*) FROM users u JOIN schools s ON s.id = u.school_id WHERE {$where} AND u.role = 'principal' AND u.deleted_at IS NULL) AS principals,
            (SELECT COUNT(*) FROM users u JOIN schools s ON s.id = u.school_id WHERE {$where} AND u.role = 'teacher' AND u.deleted_at IS NULL) AS teachers,
            (SELECT COUNT(*) FROM users u JOIN schools s ON s.id = u.school_id WHERE {$where} AND u.role IN ('principal','teacher') AND u.deleted_at IS NULL AND u.last_login_at IS NOT NULL) AS teachers_logged_in,
            (SELECT COUNT(DISTINCT a.teacher_id) FROM teacher_activity_days a JOIN users u ON u.id = a.teacher_id JOIN schools s ON s.id = u.school_id WHERE {$where} AND a.activity_date >= '{$wk}') AS teachers_active_7d,
            (SELECT COUNT(*) FROM students st JOIN schools s ON s.id = st.school_id WHERE {$where} AND st.deleted_at IS NULL AND st.status = 'active') AS students,
            (SELECT COALESCE(SUM(s.students_count),0) FROM schools s WHERE {$where}) AS students_enrolled,
            (SELECT COUNT(*) FROM lesson_sessions l JOIN users u ON u.id = l.teacher_id JOIN schools s ON s.id = u.school_id WHERE {$where} AND l.started_at >= '{$since}') AS lessons_taught,
            (SELECT COUNT(*) FROM lesson_sessions l JOIN users u ON u.id = l.teacher_id JOIN schools s ON s.id = u.school_id WHERE {$where} AND l.completed_at >= '{$since}') AS lessons_completed,
            (SELECT COUNT(*) FROM home_assignments h JOIN users u ON u.id = h.teacher_id JOIN schools s ON s.id = u.school_id WHERE {$where} AND h.created_at >= '{$since}') AS home_sends,
            (SELECT COUNT(*) FROM practice_sessions p LEFT JOIN students st ON st.id = p.student_id LEFT JOIN users u ON u.id = p.teacher_id JOIN schools s ON s.id = COALESCE(st.school_id, u.school_id) WHERE {$where} AND p.started_at >= '{$since}') AS practice_sessions,
            (SELECT COALESCE(ROUND(100 * SUM(p.correct_total) / NULLIF(SUM(p.questions_total), 0)), 0) FROM practice_sessions p LEFT JOIN students st ON st.id = p.student_id LEFT JOIN users u ON u.id = p.teacher_id JOIN schools s ON s.id = COALESCE(st.school_id, u.school_id) WHERE {$where} AND p.started_at >= '{$since}') AS practice_accuracy,
            (SELECT COUNT(DISTINCT p.student_id) FROM practice_sessions p JOIN students st ON st.id = p.student_id JOIN schools s ON s.id = st.school_id WHERE {$where} AND p.started_at >= '{$since}') AS children_practising,
            (SELECT COUNT(*) FROM quiz_attempts q JOIN users u ON u.id = q.teacher_id JOIN schools s ON s.id = u.school_id WHERE {$where} AND q.passed = 1 AND q.started_at >= '{$since}') AS quizzes_passed,
            (SELECT COUNT(*) FROM teacher_level_progress t JOIN users u ON u.id = t.teacher_id JOIN schools s ON s.id = u.school_id WHERE {$where} AND t.taught_at IS NOT NULL AND t.sent_home_at IS NOT NULL) AS stars,
            (SELECT COALESCE(ROUND(100 * SUM(ar.status = 'present') / NULLIF(COUNT(*), 0)), -1) FROM attendance_records ar JOIN attendance_sessions a ON a.id = ar.attendance_session_id JOIN class_sections cs ON cs.id = a.class_section_id JOIN schools s ON s.id = cs.school_id WHERE {$where} AND a.att_date >= '{$since}') AS attendance_pct")->getRowArray();

        return array_map('intval', $r);
    }

    /** Column on `schools` that holds a level (a school is its own id). */
    private function col(string $level): string
    {
        return $level === 'school' ? 'id' : $level . '_id';
    }

    private function unitCounts(string $level, ?int $id): array
    {
        $db = db_connect();
        $w  = $level === 'all' ? '1=1' : 's.' . $this->col($level) . ' = ' . (int) $id;

        return array_map('intval', $db->query("SELECT COUNT(DISTINCT s.district_id) AS districts, COUNT(DISTINCT s.block_id) AS blocks,
            COUNT(DISTINCT s.cluster_id) AS clusters, COUNT(*) AS schools FROM schools s WHERE {$w}")->getRowArray());
    }

    private function nameOf(string $level, ?int $id): string
    {
        if ($level === 'all') {
            return 'All states';
        }
        $r = db_connect()->table(self::TABLE[$level])->select('name')->where('id', $id)->get()->getRowArray();

        return $r['name'] ?? '';
    }

    /** Breadcrumb from the caller's own area down to this unit. */
    private function path(string $level, ?int $id): array
    {
        if ($level === 'all') {
            return [['level' => 'all', 'id' => null, 'name' => 'All states']];
        }
        $chain = \App\Services\Hierarchy::resolve([$level . '_id' => $id]);
        $mine  = AuthContext::chain();
        $out   = $this->user()['role'] === Roles::SUPERADMIN ? [['level' => 'all', 'id' => null, 'name' => 'All states']] : [];
        foreach (['state', 'district', 'block', 'cluster', 'school'] as $l) {
            $cid = $chain[$l . '_id'] ?? null;
            if (! $cid) {
                continue;
            }
            // skip levels above the caller's own anchor
            $anchor = Roles::ANCHOR[$this->user()['role']];
            if ($anchor && array_search($l . '_id', \App\Services\Hierarchy::LEVELS, true) < array_search($anchor, \App\Services\Hierarchy::LEVELS, true)) {
                continue;
            }
            $out[] = ['level' => $l, 'id' => $cid, 'name' => $this->nameOf($l, $cid)];
            if ($l === $level) {
                break;
            }
        }
        unset($mine);

        return $out;
    }
}
