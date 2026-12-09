<?php

namespace App\Commands;

use App\Libraries\Roles;
use App\Services\AuthService;
use App\Services\Hierarchy;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Alfa;
use Throwable;

/**
 * php spark user:create <role> <mobile> "<name>" [--state=ID] [--district=ID] [--block=ID] [--cluster=ID] [--school=ID]
 *
 * Creates an account with the default password. Mainly used to create the first superadmin:
 *   php spark user:create superadmin 9876543210 "Programme Admin"
 */
class CreateUser extends BaseCommand
{
    protected $group       = 'ALfA';
    protected $name        = 'user:create';
    protected $description = 'Create a login (username = mobile, default password).';
    protected $usage       = 'user:create <role> <mobile> "<name>" [--district=ID] [--school=ID] ...';

    public function run(array $params)
    {
        [$role, $mobile, $name] = array_pad($params, 3, null);
        $mobile                 = AuthService::normaliseMobile($mobile);
        if (! $role || ! Roles::isValid($role) || ! preg_match('/^[6-9]\d{9}$/', $mobile) || ! $name) {
            CLI::error('Usage: ' . $this->usage . "\nRoles: " . implode(', ', Roles::all()));

            return EXIT_ERROR;
        }
        try {
            $chain = Hierarchy::resolve([
                'state_id' => CLI::getOption('state'), 'district_id' => CLI::getOption('district'), 'block_id' => CLI::getOption('block'),
                'cluster_id' => CLI::getOption('cluster'), 'school_id' => CLI::getOption('school'),
            ]);
            $anchor = Roles::ANCHOR[$role];
            if ($anchor && empty($chain[$anchor])) {
                CLI::error("A {$role} needs --" . str_replace('_id', '', $anchor) . '=ID');

                return EXIT_ERROR;
            }
            $db = db_connect();
            if ($db->table('users')->where('mobile', $mobile)->countAllResults()) {
                CLI::error('That mobile already has an account.');

                return EXIT_ERROR;
            }
            $db->table('users')->insert($chain + [
                'uuid'          => sprintf('%04x%04x-%04x-4%03x-%04x-%04x%04x%04x', ...array_map(static fn ($i) => random_int(0, $i), [0xffff, 0xffff, 0xffff, 0x0fff, 0x3fff, 0xffff, 0xffff, 0xffff])),
                'role'          => $role,
                'name'          => $name,
                'mobile'        => $mobile,
                'password_hash' => AuthService::hash(config(Alfa::class)->defaultPassword),
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }
        CLI::write("Created {$role} {$name}. Username {$mobile}, password " . config(Alfa::class)->defaultPassword, 'green');

        return EXIT_SUCCESS;
    }
}
