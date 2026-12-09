<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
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

    /** Short codes for states and UTs in the list; unknown names get the first 3 letters. */
    private const STATE_CODES = [
        'Andhra Pradesh' => 'AP', 'Himachal Pradesh' => 'HP', 'Jammu & Kashmir' => 'JK', 'Jharkhand' => 'JH',
        'Ladakh' => 'LA', 'Madhya Pradesh' => 'MP', 'Maharashtra' => 'MH', 'Odisha' => 'OD', 'Rajasthan' => 'RJ',
        'Uttar Pradesh' => 'UP', 'Uttarakhand' => 'UK', 'Bihar' => 'BR', 'Gujarat' => 'GJ', 'Haryana' => 'HR',
        'Karnataka' => 'KA', 'Punjab' => 'PB', 'Tamil Nadu' => 'TN', 'Telangana' => 'TS', 'West Bengal' => 'WB',
        'Chhattisgarh' => 'CG', 'Assam' => 'AS', 'Delhi' => 'DL', 'Kerala' => 'KL', 'Goa' => 'GA',
    ];

    private const PROGRAMMES = [
        'RCT (intervention)'         => 'rct_intervention',
        'Geography-wide, high-touch' => 'geo_high_touch',
        'Light-touch'                => 'light_touch',
    ];

    private $db;
    private array $cache = [];
    private array $stats = ['states' => 0, 'districts' => 0, 'blocks' => 0, 'clusters' => 0, 'programmes' => 0,
        'schools_new' => 0, 'schools_updated' => 0, 'duplicate_udise' => 0, 'skipped' => 0];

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
        $need   = ['state', 'district', 'block', 'cluster', 'school_name', 'udise_code'];
        if ($missing = array_diff($need, $header)) {
            CLI::error('Missing columns: ' . implode(', ', $missing));

            return EXIT_ERROR;
        }

        $this->db->transStart();
        $seenUdise = [];
        $n         = 0;
        while (($row = fgetcsv($fh, escape: '\\')) !== false) {
            if (count($row) < count($header)) {
                $this->stats['skipped']++;

                continue;
            }
            $r = array_combine($header, array_map('trim', $row));
            if ($r['state'] === '' || $r['district'] === '' || $r['school_name'] === '') {
                $this->stats['skipped']++;

                continue;
            }
            $this->importRow($r, $seenUdise);
            if (++$n % 2000 === 0) {
                CLI::print('.');
            }
        }
        fclose($fh);

        if ($dry) {
            $this->db->transRollback();
            CLI::newLine();
            CLI::write('Dry run: nothing saved.', 'yellow');
        } else {
            $this->db->transComplete();
            CLI::newLine();
        }

        foreach ($this->stats as $k => $v) {
            CLI::write(str_pad($k, 18) . $v);
        }

        return EXIT_SUCCESS;
    }

    private function importRow(array $r, array &$seenUdise): void
    {
        $now     = date('Y-m-d H:i:s');
        $stateId = $this->upsert('states', ['name' => $r['state']], [
            'code' => self::STATE_CODES[$r['state']] ?? strtoupper(substr(preg_replace('/\W/', '', $r['state']), 0, 3)),
        ]);
        $districtId = $this->upsert('districts', ['state_id' => $stateId, 'name' => $r['district']]);
        $blockId    = $r['block'] !== '' ? $this->upsert('blocks', ['district_id' => $districtId, 'name' => $r['block']]) : null;
        $clusterId  = ($blockId && $r['cluster'] !== '') ? $this->upsert('clusters', ['block_id' => $blockId, 'name' => $r['cluster']]) : null;
        $progId     = null;
        if (($r['programme'] ?? '') !== '') {
            $code   = self::PROGRAMMES[$r['programme']] ?? substr(preg_replace('/[^a-z0-9]+/', '_', strtolower($r['programme'])), 0, 40);
            $progId = $this->upsert('programmes', ['code' => $code], ['name' => $r['programme']]);
        }

        $udise = preg_replace('/\D/', '', $r['udise_code']) ?: null;
        $note  = $r['note'] ?? '';
        if ($udise !== null && isset($seenUdise[$udise])) {
            // Same UDISE twice in the source: keep the school, drop the code, flag it for the admin to fix.
            $this->stats['duplicate_udise']++;
            $note  = trim($note . ' [duplicate UDISE ' . $udise . ' in source list]');
            $udise = null;
        }
        if ($udise !== null) {
            $seenUdise[$udise] = true;
        }

        $data = [
            'name'            => $r['school_name'],
            'state_id'        => $stateId,
            'district_id'     => $districtId,
            'block_id'        => $blockId,
            'cluster_id'      => $clusterId,
            'programme_id'    => $progId,
            'geography_label' => ($r['geography'] ?? '') ?: null,
            'school_type'     => ($r['school_type'] ?? '') ?: null,
            'head_teacher'    => ($r['head_teacher'] ?? '') ?: null,
            'teachers_count'  => is_numeric($r['teachers'] ?? null) ? (int) $r['teachers'] : null,
            'students_count'  => is_numeric($r['students_gr1_5'] ?? null) ? (int) $r['students_gr1_5'] : null,
            'note'            => $note ?: null,
        ];

        $existing = $udise !== null
            ? $this->db->table('schools')->select('id')->where('udise_code', $udise)->get()->getRowArray()
            : $this->db->table('schools')->select('id')->where(['name' => $r['school_name'], 'district_id' => $districtId])
                ->where('block_id', $blockId)->where('udise_code', null)->get()->getRowArray();

        if ($existing) {
            $this->db->table('schools')->where('id', $existing['id'])->update($data + ['updated_at' => $now]);
            $this->stats['schools_updated']++;
        } else {
            $this->db->table('schools')->insert($data + ['udise_code' => $udise, 'created_at' => $now]);
            $this->stats['schools_new']++;
        }
    }

    /** Find a row by its natural key, or insert it; cached per run. */
    private function upsert(string $table, array $key, array $extra = []): int
    {
        $ck = $table . '|' . json_encode($key);
        if (isset($this->cache[$ck])) {
            return $this->cache[$ck];
        }
        $row = $this->db->table($table)->select('id')->where($key)->get()->getRowArray();
        if ($row) {
            return $this->cache[$ck] = (int) $row['id'];
        }
        $this->db->table($table)->insert($key + $extra);
        $this->stats[$table]++;

        return $this->cache[$ck] = (int) $this->db->insertID();
    }
}
