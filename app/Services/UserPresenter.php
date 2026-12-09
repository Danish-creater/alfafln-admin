<?php

namespace App\Services;

use App\Libraries\Roles;
use Config\Database;

/** Shapes user rows for API output (never exposes password hashes). */
class UserPresenter
{
    public static function row(array $u): array
    {
        return [
            'id'               => (int) $u['id'],
            'uuid'             => $u['uuid'],
            'role'             => $u['role'],
            'role_label'       => Roles::LABELS[$u['role']] ?? $u['role'],
            'name'             => $u['name'],
            'mobile'           => $u['mobile'],
            'email'            => $u['email'],
            'preferred_lang'   => $u['preferred_lang'],
            'status'           => $u['status'],
            'state_id'         => self::int($u['state_id']),
            'district_id'      => self::int($u['district_id']),
            'block_id'         => self::int($u['block_id']),
            'cluster_id'       => self::int($u['cluster_id']),
            'school_id'        => self::int($u['school_id']),
            'guardian_id'      => self::int($u['guardian_id'] ?? null),
            'default_password' => $u['password_changed_at'] === null,
            'last_login_at'    => $u['last_login_at'],
            'created_at'       => $u['created_at'],
        ] + array_filter([
            'state_name'    => $u['state_name'] ?? null,
            'district_name' => $u['district_name'] ?? null,
            'block_name'    => $u['block_name'] ?? null,
            'cluster_name'  => $u['cluster_name'] ?? null,
            'school_name'   => $u['school_name'] ?? null,
            'udise_code'    => $u['udise_code'] ?? null,
        ], static fn ($v) => $v !== null);
    }

    /** The signed-in user, with the names of their place in the hierarchy and (for families) their children. */
    public static function me(array $u): array
    {
        $db  = Database::connect();
        $out = self::row($u);
        foreach (['state' => 'states', 'district' => 'districts', 'block' => 'blocks', 'cluster' => 'clusters', 'school' => 'schools'] as $k => $t) {
            if (! empty($u[$k . '_id'])) {
                $r                    = $db->table($t)->select('name' . ($k === 'school' ? ', udise_code' : ''))->where('id', $u[$k . '_id'])->get()->getRowArray();
                $out[$k . '_name']    = $r['name'] ?? null;
                if ($k === 'school') {
                    $out['udise_code'] = $r['udise_code'] ?? null;
                }
            }
        }
        if ($u['role'] === Roles::STUDENT && ! empty($u['guardian_id'])) {
            $out['children'] = array_map(static fn ($c) => ['uuid' => $c['uuid'], 'name' => $c['name'], 'class_section_id' => (int) $c['class_section_id']],
                $db->table('students')->select('uuid, name, class_section_id')->where(['guardian_id' => $u['guardian_id'], 'deleted_at' => null, 'status' => 'active'])->get()->getResultArray());
        }

        return $out;
    }

    private static function int($v): ?int
    {
        return $v === null || $v === '' ? null : (int) $v;
    }
}
