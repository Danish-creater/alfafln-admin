<?php

namespace App\Services;

use App\Libraries\ApiException;
use Config\Database;

/**
 * State → district → block → cluster → school.
 * Given the lowest known level, fills in every level above it from the masters,
 * so users and schools always carry a complete, consistent chain.
 */
class Hierarchy
{
    public const LEVELS = ['state_id', 'district_id', 'block_id', 'cluster_id', 'school_id'];

    /** level column => master table */
    public const TABLES = [
        'state_id'    => 'states',
        'district_id' => 'districts',
        'block_id'    => 'blocks',
        'cluster_id'  => 'clusters',
        'school_id'   => 'schools',
    ];

    /**
     * Resolve a full chain from whichever ids are given. The lowest given id wins;
     * any higher id that was also given must agree with it.
     *
     * @return array{state_id:?int,district_id:?int,block_id:?int,cluster_id:?int,school_id:?int}
     */
    public static function resolve(array $given): array
    {
        $db    = Database::connect();
        $chain = array_fill_keys(self::LEVELS, null);
        $given = array_map(static fn ($v) => ($v === '' || $v === null) ? null : (int) $v, array_intersect_key($given, $chain));

        $lowest = null;
        foreach (array_reverse(self::LEVELS) as $col) {
            if (! empty($given[$col])) {
                $lowest = $col;
                break;
            }
        }
        if ($lowest === null) {
            return $chain;
        }

        $id = $given[$lowest];
        switch ($lowest) {
            case 'school_id':
                $r = $db->table('schools')->select('id, state_id, district_id, block_id, cluster_id')->where('id', $id)->get()->getRowArray();
                if (! $r) {
                    throw new ApiException('NOT_FOUND', 'School not found', 422, ['school_id' => 'Unknown school']);
                }
                $chain = ['state_id' => (int) $r['state_id'], 'district_id' => (int) $r['district_id'],
                    'block_id' => $r['block_id'] ? (int) $r['block_id'] : null,
                    'cluster_id' => $r['cluster_id'] ? (int) $r['cluster_id'] : null, 'school_id' => (int) $r['id']];
                break;

            case 'cluster_id':
                $r = $db->table('clusters c')->select('c.id, c.block_id, b.district_id, d.state_id')
                    ->join('blocks b', 'b.id = c.block_id')->join('districts d', 'd.id = b.district_id')
                    ->where('c.id', $id)->get()->getRowArray();
                if (! $r) {
                    throw new ApiException('NOT_FOUND', 'Cluster not found', 422, ['cluster_id' => 'Unknown cluster']);
                }
                $chain = ['state_id' => (int) $r['state_id'], 'district_id' => (int) $r['district_id'],
                    'block_id' => (int) $r['block_id'], 'cluster_id' => (int) $r['id'], 'school_id' => null];
                break;

            case 'block_id':
                $r = $db->table('blocks b')->select('b.id, b.district_id, d.state_id')
                    ->join('districts d', 'd.id = b.district_id')->where('b.id', $id)->get()->getRowArray();
                if (! $r) {
                    throw new ApiException('NOT_FOUND', 'Block not found', 422, ['block_id' => 'Unknown block']);
                }
                $chain = ['state_id' => (int) $r['state_id'], 'district_id' => (int) $r['district_id'],
                    'block_id' => (int) $r['id'], 'cluster_id' => null, 'school_id' => null];
                break;

            case 'district_id':
                $r = $db->table('districts')->select('id, state_id')->where('id', $id)->get()->getRowArray();
                if (! $r) {
                    throw new ApiException('NOT_FOUND', 'District not found', 422, ['district_id' => 'Unknown district']);
                }
                $chain = ['state_id' => (int) $r['state_id'], 'district_id' => (int) $r['id'],
                    'block_id' => null, 'cluster_id' => null, 'school_id' => null];
                break;

            case 'state_id':
                if (! $db->table('states')->where('id', $id)->countAllResults()) {
                    throw new ApiException('NOT_FOUND', 'State not found', 422, ['state_id' => 'Unknown state']);
                }
                $chain['state_id'] = $id;
                break;
        }

        foreach ($given as $col => $v) {
            if ($v !== null && $chain[$col] !== null && $chain[$col] !== $v) {
                throw new ApiException('HIERARCHY_MISMATCH', "The {$col} given does not belong to the chosen " . str_replace('_id', '', $lowest), 422, [$col => 'Does not match']);
            }
        }

        return $chain;
    }

    /** Is $inner (a resolved chain) inside the area of $outer (an actor's chain)? */
    public static function contains(array $outer, array $inner): bool
    {
        foreach (self::LEVELS as $col) {
            if (! empty($outer[$col]) && (int) ($inner[$col] ?? 0) !== (int) $outer[$col]) {
                return false;
            }
        }

        return true;
    }
}
