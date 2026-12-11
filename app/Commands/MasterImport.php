<?php

namespace App\Commands;

use App\Services\MasterData;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

/**
 * php spark master:import [folder] [--active]
 *
 * Loads schools-master.csv then teachers-master.csv (made by tools/master/prep.py from
 * ALfA_Integrated_Master_Database.xlsx). Teacher logins are created switched off unless --active.
 * Re-runnable. See App\Services\MasterData for where the files are looked for.
 */
class MasterImport extends BaseCommand
{
    protected $group       = 'ALfA';
    protected $name        = 'master:import';
    protected $description = 'Load the integrated master database CSVs (schools, then teacher logins).';
    protected $usage       = 'master:import [folder] [--active]';

    public function run(array $params)
    {
        $out = MasterData::load(Database::connect(), $params[0] ?? null, static fn ($m) => CLI::write('   ' . $m),
            CLI::getOption('active') !== null ? 'active' : 'suspended');

        return $out ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
