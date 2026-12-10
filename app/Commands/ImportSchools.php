<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use App\Services\SchoolImporter;
use Config\Database;

/**
 * php spark schools:import <file.csv> [--dry-run]
 *
 * Loads the ALfA implementation school list into the master hierarchy:
 * state → district → block → cluster → school. Re-runnable: existing rows are matched
 * by name within their parent (and schools by UDISE) and updated, never duplicated.
 *
 * CSV columns (header row required; produced by tools/content/extract_prototype.py from the xlsx):
 * s_no, geography, programme, state, district, block, cluster, school_name, udise_code,
 * school_type, head_teacher, teachers, students_gr1_5, note
 */
class ImportSchools extends BaseCommand
{
    protected $group       = 'ALfA';
    protected $name        = 'schools:import';
    protected $description = 'Import the school list CSV into states, districts, blocks, clusters and schools.';
    protected $usage       = 'schools:import <file.csv> [--dry-run]';

    private $db;

    public function run(array $params)
    {
        $file = $params[0] ?? null;
        // spark runs from public/, so also try a relative path against the project root
        if ($file && ! is_file($file) && is_file(ROOTPATH . $file)) {
            $file = ROOTPATH . $file;
        }
        if (! $file || ! is_file($file)) {
            CLI::error('Give the path to the CSV file. ' . $this->usage);

            return EXIT_ERROR;
        }
        $dry      = CLI::getOption('dry-run') !== null;
        $this->db = Database::connect();

        $fh     = fopen($file, 'rb');
        $header = array_map('trim', fgetcsv($fh, escape: '\\'));
        if ($missing = array_diff(SchoolImporter::REQUIRED, $header)) {
            CLI::error('Missing columns: ' . implode(', ', $missing));

            return EXIT_ERROR;
        }

        $imp = new SchoolImporter($this->db);
        $this->db->transStart();
        $batch = [];
        $n     = 0;
        while (($row = fgetcsv($fh, escape: '\\')) !== false) {
            if (count($row) < count($header)) {
                $imp->stats['skipped']++;

                continue;
            }
            $batch[] = array_combine($header, $row);
            if (count($batch) === 500) {
                $imp->importRows($batch);
                $batch = [];
                CLI::print('.');
            }
            $n++;
        }
        $imp->importRows($batch);
        fclose($fh);

        if ($dry) {
            $this->db->transRollback();
            CLI::newLine();
            CLI::write('Dry run: nothing saved.', 'yellow');
        } else {
            $this->db->transComplete();
            CLI::newLine();
        }

        foreach ($imp->stats as $k => $v) {
            CLI::write(str_pad($k, 18) . $v);
        }

        return EXIT_SUCCESS;
    }
}
