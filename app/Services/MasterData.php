<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Loads the ALfA integrated master database (schools, then teacher logins) from the two CSVs made by
 * tools/master/prep.py: schools-master.csv and teachers-master.csv.
 *
 * Where the files come from (first that exists wins) — the data has names and mobiles, so it is never in git:
 *   1. the folder given (spark master:import <folder>)
 *   2. env MASTER_DATA_DIR
 *   3. env MASTER_SCHOOLS_CSV_URL / MASTER_TEACHERS_CSV_URL (downloaded; e.g. a private link on Render)
 *   4. writable/imports/ (git-ignored)
 * Safe to run again: schools are matched by UDISE / temporary code, teachers by mobile.
 */
class MasterData
{
    public const FILES = ['schools' => 'schools-master.csv', 'teachers' => 'teachers-master.csv'];

    /** @param callable(string):void $log */
    public static function load(BaseConnection $db, ?string $dir, callable $log, string $teacherStatus = 'suspended'): array
    {
        $files = self::locate($dir, $log);
        $out   = [];
        if (isset($files['schools'])) {
            $imp = new SchoolImporter($db);
            self::eachBatch($files['schools'], SchoolImporter::REQUIRED, static fn ($b) => $imp->importRows($b), $log);
            $out['schools'] = $imp->stats;
            $log('schools: ' . json_encode($imp->stats));
        }
        if (isset($files['teachers'])) {
            $imp = new TeacherImporter($db, $teacherStatus);
            self::eachBatch($files['teachers'], TeacherImporter::REQUIRED, static fn ($b) => $imp->importRows($b), $log);
            $out['teachers'] = $imp->stats;
            $log('teachers: ' . json_encode($imp->stats));
        }
        if (! $files) {
            $log('no master data files found (schools-master.csv / teachers-master.csv) — skipped');
        }
        foreach ($files as $f) {
            if (str_starts_with($f, sys_get_temp_dir())) {
                @unlink($f);
            }
        }

        return $out;
    }

    private static function locate(?string $dir, callable $log): array
    {
        $found = [];
        foreach (array_filter([$dir, getenv('MASTER_DATA_DIR') ?: null, WRITEPATH . 'imports']) as $d) {
            $d = rtrim($d, '/\\');
            if (! is_dir($d) && is_dir(ROOTPATH . $d)) {
                $d = ROOTPATH . $d;
            }
            foreach (self::FILES as $k => $name) {
                if (! isset($found[$k]) && is_file("{$d}/{$name}")) {
                    $found[$k] = "{$d}/{$name}";
                }
            }
            if ($found) {
                return $found;
            }
        }
        foreach (['schools' => 'MASTER_SCHOOLS_CSV_URL', 'teachers' => 'MASTER_TEACHERS_CSV_URL'] as $k => $env) {
            $url = getenv($env);
            if (! $url) {
                continue;
            }
            $tmp  = tempnam(sys_get_temp_dir(), 'alfa');
            $data = @file_get_contents($url);
            if ($data === false || stripos(ltrim($data), '<') === 0) {
                $log("could not download {$env} (or it returned a web page, not CSV)");

                continue;
            }
            file_put_contents($tmp, $data);
            $found[$k] = $tmp;
        }

        return $found;
    }

    private static function eachBatch(string $file, array $required, callable $fn, callable $log): void
    {
        $fh     = fopen($file, 'rb');
        $header = fgetcsv($fh, escape: '\\') ?: [];
        $header = array_map(static fn ($h) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)), $header);
        if ($missing = array_diff($required, $header)) {
            $log(basename($file) . ' is missing columns: ' . implode(', ', $missing));
            fclose($fh);

            return;
        }
        $batch = [];
        while (($row = fgetcsv($fh, escape: '\\')) !== false) {
            if (count($row) !== count($header)) {
                continue;
            }
            $batch[] = array_combine($header, $row);
            if (count($batch) === 500) {
                $fn($batch);
                $batch = [];
            }
        }
        if ($batch) {
            $fn($batch);
        }
        fclose($fh);
    }
}
