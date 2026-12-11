<?php

namespace App\Services;

use App\Libraries\Roles;
use CodeIgniter\Database\BaseConnection;
use Config\Alfa;

/**
 * Creates teacher / principal logins from CSV rows (shared by POST /users/import, `php spark master:import`
 * and the LoadMasterData migration).
 *
 * Row: name, mobile, school_code (UDISE or temporary "S-…" code), role? (teacher|principal), email?
 * Each account is placed at that school with its state/district/block/cluster, gets the default password
 * and the given status (switched off = "suspended" by default). A mobile that already has an account is
 * left alone, so running the same file again changes nothing.
 */
class TeacherImporter
{
    public array $stats = ['created' => 0, 'existing' => 0, 'no_school' => 0, 'invalid' => 0];

    public const REQUIRED = ['name', 'mobile', 'school_code'];

    private string $hash;

    public function __construct(private BaseConnection $db, private string $status = 'suspended', private ?int $createdBy = null)
    {
        $this->status = $status === 'active' ? 'active' : 'suspended';
        $this->hash   = AuthService::hash(config(Alfa::class)->defaultPassword);
    }

    public function importRows(array $rows): array
    {
        $before = $this->stats;
        $clean  = [];
        foreach ($rows as $r) {
            $mobile = AuthService::normaliseMobile((string) ($r['mobile'] ?? ''));
            $code   = SchoolImporter::code((string) ($r['school_code'] ?? ''));
            if (! preg_match('/^[6-9]\d{9}$/', $mobile) || ! $code) {
                $this->stats['invalid']++;

                continue;
            }
            $clean[$mobile] = [
                'mobile' => $mobile, 'code' => $code,
                'role'   => ($r['role'] ?? 'teacher') === 'principal' ? Roles::PRINCIPAL : Roles::TEACHER,
                'name'   => mb_substr(trim((string) ($r['name'] ?? '')) ?: 'Teacher', 0, 160),
                'email'  => filter_var(trim((string) ($r['email'] ?? '')), FILTER_VALIDATE_EMAIL) ?: null,
            ];
        }
        if ($clean) {
            $taken = array_flip(array_column($this->db->table('users')->select('mobile')
                ->whereIn('mobile', array_keys($clean))->get()->getResultArray(), 'mobile'));
            $schools = [];
            foreach ($this->db->table('schools')->select('id, udise_code, state_id, district_id, block_id, cluster_id')
                ->whereIn('udise_code', array_values(array_unique(array_column($clean, 'code'))))->get()->getResultArray() as $s) {
                $schools[$s['udise_code']] = $s;
            }
            $now = date('Y-m-d H:i:s');
            $ins = [];
            foreach ($clean as $r) {
                if (isset($taken[$r['mobile']])) {
                    $this->stats['existing']++;

                    continue;
                }
                $s = $schools[$r['code']] ?? null;
                if (! $s) {
                    $this->stats['no_school']++;

                    continue;
                }
                $ins[] = ['uuid' => self::uuid(), 'role' => $r['role'], 'name' => $r['name'], 'mobile' => $r['mobile'],
                    'email' => $r['email'], 'password_hash' => $this->hash, 'preferred_lang' => 'hi', 'status' => $this->status,
                    'state_id' => $s['state_id'], 'district_id' => $s['district_id'], 'block_id' => $s['block_id'],
                    'cluster_id' => $s['cluster_id'], 'school_id' => $s['id'], 'created_by' => $this->createdBy, 'created_at' => $now];
            }
            foreach (array_chunk($ins, 200) as $chunk) {
                $this->db->table('users')->insertBatch($chunk);
            }
            $this->stats['created'] += count($ins);
        }

        return array_map(fn ($k) => $this->stats[$k] - $before[$k], array_combine(array_keys($this->stats), array_keys($this->stats)));
    }

    public static function uuid(): string
    {
        $b    = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
