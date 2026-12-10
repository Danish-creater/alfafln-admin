<?php

namespace App\Controllers\Api\V1;

use App\Controllers\Api\BaseApi;
use App\Libraries\ApiException;
use App\Libraries\AuthContext;
use App\Libraries\Roles;
use App\Services\AuthService;
use App\Services\Hierarchy;
use App\Services\SchoolImporter;
use App\Services\UserPresenter;
use CodeIgniter\Database\BaseBuilder;
use Config\Alfa;

/**
 * Accounts for all eight roles. Username = mobile; new accounts get the default password.
 *
 * Who may manage whom: an account can create and edit accounts of lower roles inside its own
 * area (state / district / block / cluster / school). Superadmin manages everyone.
 * Principals manage the teachers and student logins of their school; teachers manage student logins.
 */
class Users extends BaseApi
{
    private const FIELDS = ['role', 'name', 'mobile', 'email', 'preferred_lang', 'status',
        'state_id', 'district_id', 'block_id', 'cluster_id', 'school_id'];

    private function base(): BaseBuilder
    {
        $b = db_connect()->table('users t')
            ->select('t.*, st.name AS state_name, d.name AS district_name, b.name AS block_name, c.name AS cluster_name, s.name AS school_name, s.udise_code')
            ->join('states st', 'st.id = t.state_id', 'left')
            ->join('districts d', 'd.id = t.district_id', 'left')
            ->join('blocks b', 'b.id = t.block_id', 'left')
            ->join('clusters c', 'c.id = t.cluster_id', 'left')
            ->join('schools s', 's.id = t.school_id', 'left')
            ->where('t.deleted_at', null);

        $me = $this->user();
        foreach (AuthContext::chain() as $col => $id) {
            $b->where('t.' . $col, $id);
        }
        if ($me['role'] !== Roles::SUPERADMIN) {
            $b->groupStart()->whereIn('t.role', $this->manageableRoles())->orWhere('t.id', $me['id'])->groupEnd();
        }

        return $b;
    }

    private function manageableRoles(): array
    {
        $me = $this->user()['role'];

        return array_values(array_filter(Roles::all(), static fn ($r) => Roles::canManage($me, $r)));
    }

    /** GET /users?role=&q=&status=&state_id=&district_id=&block_id=&cluster_id=&school_id=&default_password=1 */
    public function index()
    {
        return $this->handle(function () {
            [$page, $per, $offset] = $this->paging();
            $b                     = $this->base();
            if ($role = $this->request->getGet('role')) {
                $b->whereIn('t.role', explode(',', $role));
            }
            if ($status = $this->request->getGet('status')) {
                $b->where('t.status', $status);
            }
            foreach (Hierarchy::LEVELS as $col) {
                if ($v = $this->request->getGet($col)) {
                    $b->where('t.' . $col, (int) $v);
                }
            }
            if ($this->request->getGet('default_password') === '1') {
                $b->where('t.password_changed_at', null);
            }
            if (($q = trim((string) $this->request->getGet('q'))) !== '') {
                $b->groupStart()->like('t.name', $q)->orLike('t.mobile', $q)->orLike('s.name', $q)->orLike('s.udise_code', $q)->groupEnd();
            }
            $total = $b->countAllResults(false);
            $rows  = $b->orderBy('t.role', 'ASC')->orderBy('t.name', 'ASC')->limit($per, $offset)->get()->getResultArray();

            return $this->ok(array_map([UserPresenter::class, 'row'], $rows), [
                'page' => $page, 'per_page' => $per, 'total' => $total, 'manageable_roles' => $this->manageableRoles(),
            ]);
        });
    }

    public function show($id = null)
    {
        return $this->handle(fn () => $this->ok(UserPresenter::row($this->find((int) $id))));
    }

    /** POST /users — the account starts with the default password. */
    public function create()
    {
        return $this->handle(function () {
            $in = array_intersect_key($this->body(), array_flip(self::FIELDS));
            $this->check($in, [
                'role'           => 'required|in_list[' . implode(',', Roles::all()) . ']',
                'name'           => 'required|min_length[2]|max_length[160]',
                'mobile'         => 'required',
                'email'          => 'permit_empty|valid_email|max_length[190]',
                'preferred_lang' => 'permit_empty|in_list[hi,en]',
            ]);
            $data           = $this->prepare($in, null);
            $data['uuid']   = $this->uuid();
            $data['password_hash'] = AuthService::hash(config(Alfa::class)->defaultPassword);
            $data['created_by']    = $this->user()['id'];
            $data['created_at']    = date('Y-m-d H:i:s');

            $db = db_connect();
            $db->transStart();
            if ($data['role'] === Roles::STUDENT) {
                $data['guardian_id'] = $this->guardianFor($data['mobile'], $data['name']);
            }
            $db->table('users')->insert($data);
            $id = (int) $db->insertID();
            $db->transComplete();

            return $this->created(UserPresenter::row($this->find($id)) + ['initial_password' => config(Alfa::class)->defaultPassword]);
        });
    }

    /**
     * POST /users/import {rows: [{name, mobile, email?, role: teacher|principal, school_code}], status?: active|suspended}
     * Super admin only; the admin sends a CSV in batches of up to 1000. Each account is placed at the school whose
     * UDISE (or temporary code) is school_code, with that school's state/district/block/cluster. New accounts get the
     * default password. A mobile that is already an account is left alone (counted as "existing").
     */
    public function import()
    {
        return $this->handle(function () {
            $rows = $this->body()['rows'] ?? null;
            if (! is_array($rows) || count($rows) > 1000) {
                throw new ApiException('VALIDATION', 'Send rows (at most 1000 at a time)', 422);
            }
            $status = ($this->body()['status'] ?? 'suspended') === 'active' ? 'active' : 'suspended';
            $stats  = ['created' => 0, 'existing' => 0, 'no_school' => 0, 'invalid' => 0];
            $db     = db_connect();

            $clean = [];
            foreach ($rows as $r) {
                $mobile = AuthService::normaliseMobile((string) ($r['mobile'] ?? ''));
                $code   = SchoolImporter::code((string) ($r['school_code'] ?? ''));
                $role   = ($r['role'] ?? 'teacher') === 'principal' ? Roles::PRINCIPAL : Roles::TEACHER;
                if (! preg_match('/^[6-9]\d{9}$/', $mobile) || ! $code) {
                    $stats['invalid']++;

                    continue;
                }
                $clean[$mobile] = ['mobile' => $mobile, 'code' => $code, 'role' => $role,
                    'name' => mb_substr(trim((string) ($r['name'] ?? '')) ?: 'Teacher', 0, 160),
                    'email' => filter_var(trim((string) ($r['email'] ?? '')), FILTER_VALIDATE_EMAIL) ?: null];
            }
            if (! $clean) {
                return $this->ok($stats);
            }
            $taken = array_column($db->table('users')->select('mobile')->whereIn('mobile', array_keys($clean))->get()->getResultArray(), 'mobile');
            $schools = [];
            foreach ($db->table('schools')->select('id, udise_code, state_id, district_id, block_id, cluster_id')
                ->whereIn('udise_code', array_unique(array_column($clean, 'code')))->get()->getResultArray() as $s) {
                $schools[$s['udise_code']] = $s;
            }

            $now  = date('Y-m-d H:i:s');
            $hash = AuthService::hash(config(Alfa::class)->defaultPassword);
            $ins  = [];
            foreach ($clean as $r) {
                if (in_array($r['mobile'], $taken, true)) {
                    $stats['existing']++;

                    continue;
                }
                $s = $schools[$r['code']] ?? null;
                if (! $s) {
                    $stats['no_school']++;

                    continue;
                }
                $ins[] = ['uuid' => $this->uuid(), 'role' => $r['role'], 'name' => $r['name'], 'mobile' => $r['mobile'],
                    'email' => $r['email'], 'password_hash' => $hash, 'preferred_lang' => 'hi', 'status' => $status,
                    'state_id' => $s['state_id'], 'district_id' => $s['district_id'], 'block_id' => $s['block_id'],
                    'cluster_id' => $s['cluster_id'], 'school_id' => $s['id'], 'created_by' => $this->user()['id'], 'created_at' => $now];
            }
            foreach (array_chunk($ins, 200) as $chunk) {
                $db->table('users')->insertBatch($chunk);
            }
            $stats['created'] = count($ins);

            return $this->ok($stats);
        });
    }

    /**
     * POST /users/bulk-status {status: active|suspended, role?, state_id?, district_id?, block_id?, cluster_id?, school_id?}
     * Switches on (or off) every account you can manage that matches the filters, e.g. all teachers of one district
     * after an import. At least a district (or a school) must be chosen so a whole state is never switched by accident;
     * the super admin may also use a state. Your own account is never changed.
     */
    public function bulkStatus()
    {
        return $this->handle(function () {
            $in     = $this->body();
            $status = $in['status'] ?? '';
            if (! in_array($status, ['active', 'suspended'], true)) {
                throw new ApiException('VALIDATION', 'status must be active or suspended', 422);
            }
            $isSuper = $this->user()['role'] === Roles::SUPERADMIN;
            if (empty($in['district_id']) && empty($in['school_id']) && ! ($isSuper && ! empty($in['state_id']))) {
                throw new ApiException('VALIDATION', 'Choose a district first', 422, ['district_id' => 'Required']);
            }
            $roles = array_intersect(explode(',', (string) ($in['role'] ?? '')), $this->manageableRoles()) ?: $this->manageableRoles();
            $b     = db_connect()->table('users')->where('deleted_at', null)->whereIn('role', $roles)
                ->where('status !=', $status)->where('id !=', $this->user()['id']);
            foreach (AuthContext::chain() as $col => $id) {
                $b->where($col, $id);
            }
            foreach (Hierarchy::LEVELS as $col) {
                if (! empty($in[$col])) {
                    $b->where($col, (int) $in[$col]);
                }
            }
            $b->update(['status' => $status, 'updated_at' => date('Y-m-d H:i:s')]);

            return $this->ok(['changed' => db_connect()->affectedRows()]);
        });
    }

    /** PUT /users/{id} */
    public function update($id = null)
    {
        return $this->handle(function () use ($id) {
            $existing = $this->find((int) $id);
            if ((int) $existing['id'] === (int) $this->user()['id'] && isset($this->body()['role'])) {
                throw new ApiException('FORBIDDEN', 'You cannot change your own role', 403);
            }
            $in = array_intersect_key($this->body(), array_flip(self::FIELDS));
            if (! $in) {
                throw new ApiException('VALIDATION', 'Nothing to update', 422);
            }
            $this->check($in, [
                'role'           => 'permit_empty|in_list[' . implode(',', Roles::all()) . ']',
                'name'           => 'permit_empty|min_length[2]|max_length[160]',
                'email'          => 'permit_empty|valid_email|max_length[190]',
                'preferred_lang' => 'permit_empty|in_list[hi,en]',
                'status'         => 'permit_empty|in_list[active,suspended]',
            ]);
            $data               = $this->prepare($in, $existing);
            $data['updated_at'] = date('Y-m-d H:i:s');
            db_connect()->table('users')->where('id', (int) $id)->update($data);
            if (($data['status'] ?? null) === 'suspended') {
                db_connect()->table('refresh_tokens')->where(['user_id' => (int) $id, 'revoked_at' => null])->update(['revoked_at' => date('Y-m-d H:i:s')]);
            }

            return $this->ok(UserPresenter::row($this->find((int) $id)));
        });
    }

    /** POST /users/{id}/reset-password — back to the default password; signs the user out everywhere. */
    public function resetPassword($id = null)
    {
        return $this->handle(function () use ($id) {
            $u = $this->find((int) $id);
            $this->assertCanManage($u['role'], $this->chainOf($u), $u);
            (new AuthService())->setPassword((int) $id, null);

            return $this->ok(['password_reset' => true, 'initial_password' => config(Alfa::class)->defaultPassword]);
        });
    }

    /** DELETE /users/{id} — removes the account (kept for history; mobile stays reserved). */
    public function delete($id = null)
    {
        return $this->handle(function () use ($id) {
            $u = $this->find((int) $id);
            if ((int) $u['id'] === (int) $this->user()['id']) {
                throw new ApiException('FORBIDDEN', 'You cannot remove your own account', 403);
            }
            $this->assertCanManage($u['role'], $this->chainOf($u), $u);
            $now = date('Y-m-d H:i:s');
            db_connect()->table('users')->where('id', (int) $id)->update(['deleted_at' => $now, 'status' => 'suspended']);
            db_connect()->table('refresh_tokens')->where(['user_id' => (int) $id, 'revoked_at' => null])->update(['revoked_at' => $now]);

            return $this->ok(['deleted' => true]);
        });
    }

    /** GET /users/roles — roles the caller can create, with the level each needs. */
    public function roles()
    {
        return $this->handle(fn () => $this->ok(array_map(static fn ($r) => [
            'role' => $r, 'label' => Roles::LABELS[$r], 'anchor' => Roles::ANCHOR[$r],
        ], $this->manageableRoles())));
    }

    // ---------------------------------------------------------------------

    /** Validate role + hierarchy + mobile and return the row to write. */
    private function prepare(array $in, ?array $existing): array
    {
        $role = $in['role'] ?? $existing['role'];

        // hierarchy: the anchor level of the role decides; lower levels are cleared
        $levelsIn = array_intersect_key($in, array_flip(Hierarchy::LEVELS));
        if ($levelsIn || ! $existing || isset($in['role'])) {
            $given = $levelsIn + ($existing ? array_intersect_key($existing, array_flip(Hierarchy::LEVELS)) : []);
            if ($levelsIn) {
                // levels the client sent replace the stored chain entirely
                $given = $levelsIn;
            }
            $chain  = Hierarchy::resolve($given);
            $anchor = Roles::ANCHOR[$role];
            if ($anchor !== null && empty($chain[$anchor])) {
                $label = str_replace('_id', '', $anchor);

                throw new ApiException('VALIDATION', "Choose the {$label} for a " . Roles::LABELS[$role], 422, [$anchor => 'Required']);
            }
            if ($anchor === null) {
                $chain = array_fill_keys(Hierarchy::LEVELS, null);
            } else {
                $keep = array_slice(Hierarchy::LEVELS, 0, array_search($anchor, Hierarchy::LEVELS, true) + 1);
                foreach (Hierarchy::LEVELS as $col) {
                    if (! in_array($col, $keep, true)) {
                        $chain[$col] = null;
                    }
                }
            }
            $in = $chain + $in;
        }
        $chain = array_intersect_key($in + ($existing ?? []), array_flip(Hierarchy::LEVELS));
        $this->assertCanManage($role, $chain, $existing);

        if (isset($in['mobile'])) {
            $in['mobile'] = AuthService::normaliseMobile($in['mobile']);
            if (! preg_match('/^[6-9]\d{9}$/', $in['mobile'])) {
                throw new ApiException('VALIDATION', 'Enter a valid 10-digit mobile number', 422, ['mobile' => 'Invalid mobile number']);
            }
            $clash = db_connect()->table('users')->select('id, role, deleted_at')->where('mobile', $in['mobile'])
                ->where('id !=', $existing['id'] ?? 0)->get()->getRowArray();
            if ($clash) {
                $msg = $clash['deleted_at'] ? 'This mobile belongs to a removed account' : 'This mobile is already the username of a ' . Roles::LABELS[$clash['role']] . ' account';

                throw new ApiException('DUPLICATE', $msg, 409, ['mobile' => 'Already in use']);
            }
        }

        foreach (['email', 'name'] as $k) {
            if (isset($in[$k])) {
                $in[$k] = trim((string) $in[$k]) ?: null;
            }
        }

        return $in;
    }

    private function assertCanManage(string $targetRole, array $targetChain, ?array $existing): void
    {
        $me = $this->user();
        if ($existing && (int) $existing['id'] === (int) $me['id']) {
            return; // editing yourself (name, email, language) — role/area changes are blocked above
        }
        if (! Roles::canManage($me['role'], $targetRole) || ($existing && ! Roles::canManage($me['role'], $existing['role']))) {
            throw new ApiException('FORBIDDEN', 'You cannot manage ' . Roles::LABELS[$targetRole] . ' accounts', 403);
        }
        if (! Hierarchy::contains(AuthContext::chain(), $targetChain)) {
            throw new ApiException('FORBIDDEN', 'That place is outside your area', 403);
        }
    }

    private function chainOf(array $u): array
    {
        return array_intersect_key($u, array_flip(Hierarchy::LEVELS));
    }

    private function find(int $id): array
    {
        $row = $this->base()->where('t.id', $id)->get()->getRowArray();
        if (! $row) {
            throw new ApiException('NOT_FOUND', 'Account not found', 404);
        }

        return $row;
    }

    /** The family's guardian row for a student login (the parent's mobile). */
    private function guardianFor(string $mobile, string $name): int
    {
        $db = db_connect();
        $g  = $db->table('guardians')->select('id')->where('mobile', $mobile)->get()->getRowArray();
        if ($g) {
            return (int) $g['id'];
        }
        $db->table('guardians')->insert(['mobile' => $mobile, 'name' => $name, 'created_at' => date('Y-m-d H:i:s')]);

        return (int) $db->insertID();
    }

    private function uuid(): string
    {
        $b    = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
