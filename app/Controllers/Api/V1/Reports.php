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
 * Activity numbers come from teacher_activity_days (live) and report_school_daily (nightly);
 * both fill up as teachers use the app.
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
                        (SELECT MAX(a.activity_date) FROM teacher_activity_days a WHERE a.teacher_id = u.id) AS last_active_on
                    FROM users u WHERE u.school_id = ? AND u.role IN ('principal','teacher') AND u.deleted_at IS NULL
                    ORDER BY u.role, u.name", [$since, (int) $id])->getResultArray();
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
            (SELECT COALESCE(SUM(r.lessons_taught),0) FROM report_school_daily r JOIN schools s ON s.id = r.school_id WHERE {$where} AND r.report_date >= '{$since}') AS lessons_taught,
            (SELECT COALESCE(SUM(r.home_sends),0) FROM report_school_daily r JOIN schools s ON s.id = r.school_id WHERE {$where} AND r.report_date >= '{$since}') AS home_sends,
            (SELECT COALESCE(SUM(r.practice_sessions),0) FROM report_school_daily r JOIN schools s ON s.id = r.school_id WHERE {$where} AND r.report_date >= '{$since}') AS practice_sessions,
            (SELECT COALESCE(SUM(r.quizzes_passed),0) FROM report_school_daily r JOIN schools s ON s.id = r.school_id WHERE {$where} AND r.report_date >= '{$since}') AS quizzes_passed")->getRowArray();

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
