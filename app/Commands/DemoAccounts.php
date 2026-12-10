<?php

namespace App\Commands;

use App\Services\AuthService;
use App\Services\TeachingRecorder;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Alfa;

/**
 * php spark demo:accounts [--school=ID]
 *
 * One demo login per role, all with the default password, for trying the app (local / pilot):
 *   9100000001 state officer · 9100000002 district · 9100000003 block · 9100000004 cluster
 *   9100000005 principal · 9100000006 teacher (Sunita Sharma)
 *   9100000077 parent/student login, with one child (Reena, class 1A) added by the teacher
 * School: --school=ID, else the Vidisha › Sironj school with the most company in its cluster, else the first school.
 * Re-runnable: numbers that already have an account are left as they are.
 */
class DemoAccounts extends BaseCommand
{
    protected $group       = 'ALfA';
    protected $name        = 'demo:accounts';
    protected $description = 'Create one demo login per role (teacher, principal, officers, parent/student).';
    protected $usage       = 'demo:accounts [--school=ID]';

    public function run(array $params)
    {
        $db  = db_connect();
        $now = date('Y-m-d H:i:s');
        $pw  = AuthService::hash(config(Alfa::class)->defaultPassword);

        $sid = (int) (CLI::getOption('school') ?? 0);
        if (! $sid) {
            $r = $db->query("SELECT s.id FROM schools s JOIN districts d ON d.id = s.district_id JOIN blocks b ON b.id = s.block_id
                WHERE d.name LIKE 'Vidisha%' AND b.name LIKE 'Sironj%' AND s.cluster_id IS NOT NULL AND s.is_active = 1
                ORDER BY (SELECT COUNT(*) FROM schools x WHERE x.cluster_id = s.cluster_id) DESC, s.id LIMIT 1")->getRowArray()
                ?? $db->query('SELECT id FROM schools WHERE is_active = 1 ORDER BY cluster_id IS NULL, id LIMIT 1')->getRowArray();
            $sid = (int) ($r['id'] ?? 0);
        }
        $school = $db->table('schools')->where('id', $sid)->get()->getRowArray();
        if (! $school) {
            CLI::error('No school found. Import the school list first: php spark schools:import <full path to schools.csv>');

            return EXIT_ERROR;
        }
        CLI::write("School: {$school['name']} (id {$school['id']})", 'yellow');

        $place = static fn (array $keys) => array_intersect_key($school, array_flip($keys));
        $people = [
            ['state_admin', '9100000001', 'Demo State Officer', $place(['state_id'])],
            ['district_admin', '9100000002', 'Demo District Officer', $place(['state_id', 'district_id'])],
            ['block_admin', '9100000003', 'Demo Block Officer', $place(['state_id', 'district_id', 'block_id'])],
            ['cluster_admin', '9100000004', 'Demo Cluster Officer', $place(['state_id', 'district_id', 'block_id', 'cluster_id'])],
            ['principal', '9100000005', 'Demo Principal', $place(['state_id', 'district_id', 'block_id', 'cluster_id']) + ['school_id' => $school['id']]],
            ['teacher', '9100000006', 'Sunita Sharma', $place(['state_id', 'district_id', 'block_id', 'cluster_id']) + ['school_id' => $school['id']]],
        ];
        foreach ($people as [$role, $mobile, $name, $where]) {
            if ($role === 'cluster_admin' && empty($where['cluster_id'])) {
                CLI::write(str_pad($role, 15) . " {$mobile}  skipped (this school has no cluster)");

                continue;
            }
            $u = $db->table('users')->select('id, role')->where('mobile', $mobile)->get()->getRowArray();
            if ($u) {
                CLI::write(str_pad($role, 15) . " {$mobile}  already there ({$u['role']})");

                continue;
            }
            $db->table('users')->insert($where + [
                'uuid' => TeachingRecorder::newUuid(), 'role' => $role, 'name' => $name, 'mobile' => $mobile,
                'password_hash' => $pw, 'created_at' => $now,
            ]);
            CLI::write(str_pad($role, 15) . " {$mobile}  created", 'green');
        }

        // the parent/student login comes from a child the teacher adds; make one: Reena, class 1A
        $teacher = $db->table('users')->select('id')->where('mobile', '9100000006')->get()->getRowArray();
        $year    = $db->table('academic_years')->select('id')->where('is_current', 1)->get()->getRowArray();
        $family  = '9100000077';
        if (! $teacher || ! $year) {
            CLI::write('student         ' . $family . '  skipped (needs the teacher and a current academic year)');

            return EXIT_SUCCESS;
        }
        $cs = $db->table('class_sections')->select('id')->where(['school_id' => $school['id'], 'academic_year_id' => $year['id'], 'grade' => 1, 'section' => 'A'])->get()->getRowArray();
        if (! $cs) {
            $db->table('class_sections')->insert(['school_id' => $school['id'], 'academic_year_id' => $year['id'], 'grade' => 1, 'section' => 'A']);
            $cs = ['id' => $db->insertID()];
        }
        $g = $db->table('guardians')->select('id')->where('mobile', $family)->get()->getRowArray();
        if (! $g) {
            $db->table('guardians')->insert(['mobile' => $family, 'consent_at' => $now, 'consent_by' => $teacher['id'], 'created_at' => $now]);
            $g = ['id' => $db->insertID()];
        }
        if (! $db->table('students')->where(['guardian_id' => $g['id'], 'deleted_at' => null])->countAllResults()) {
            $db->table('students')->insert([
                'uuid' => 'demo' . substr(md5((string) $g['id']), 0, 12), 'school_id' => $school['id'], 'class_section_id' => $cs['id'],
                'guardian_id' => $g['id'], 'name' => 'Reena', 'name_local' => 'रीना', 'status' => 'active',
                'created_by' => $teacher['id'], 'created_at' => $now,
            ]);
        }
        $u = $db->table('users')->select('id, role')->where('mobile', $family)->get()->getRowArray();
        if (! $u) {
            $db->table('users')->insert($place(['state_id', 'district_id', 'block_id', 'cluster_id']) + [
                'uuid' => TeachingRecorder::newUuid(), 'role' => 'student', 'name' => 'Reena (family)', 'mobile' => $family,
                'password_hash' => $pw, 'school_id' => $school['id'], 'guardian_id' => $g['id'], 'created_by' => $teacher['id'], 'created_at' => $now,
            ]);
            CLI::write('student         ' . $family . '  created (child: Reena, class 1A)', 'green');
        } else {
            CLI::write('student         ' . $family . "  already there ({$u['role']})");
        }
        CLI::write('All demo logins use the password: ' . config(Alfa::class)->defaultPassword, 'yellow');

        return EXIT_SUCCESS;
    }
}
