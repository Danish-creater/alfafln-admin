<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Loads rows of the school list into states → districts → blocks → clusters → programmes → schools.
 * Used by `php spark schools:import` and by the admin's "Import schools" (POST /masters/schools/import,
 * which receives the CSV in batches). Re-runnable: places are matched by name within their parent,
 * schools by UDISE (or name + block when there is no UDISE) and updated, never duplicated.
 *
 * Row keys: state, district, block, cluster, school_name, udise_code, and optionally geography,
 * programme, school_type, head_teacher, teachers, students_gr1_5, note.
 */
class SchoolImporter
{
    /** Short codes for states and UTs in the list; unknown names get the first 3 letters. */
    public const STATE_CODES = [
        'Andhra Pradesh' => 'AP', 'Himachal Pradesh' => 'HP', 'Jammu & Kashmir' => 'JK', 'Jharkhand' => 'JH',
        'Ladakh' => 'LA', 'Madhya Pradesh' => 'MP', 'Maharashtra' => 'MH', 'Odisha' => 'OD', 'Rajasthan' => 'RJ',
        'Uttar Pradesh' => 'UP', 'Uttarakhand' => 'UK', 'Bihar' => 'BR', 'Gujarat' => 'GJ', 'Haryana' => 'HR',
        'Karnataka' => 'KA', 'Punjab' => 'PB', 'Tamil Nadu' => 'TN', 'Telangana' => 'TS', 'West Bengal' => 'WB',
        'Chhattisgarh' => 'CG', 'Assam' => 'AS', 'Delhi' => 'DL', 'Kerala' => 'KL', 'Goa' => 'GA',
    ];

    public const PROGRAMMES = [
        'RCT (intervention)'         => 'rct_intervention',
        'Geography-wide, high-touch' => 'geo_high_touch',
        'Light-touch'                => 'light_touch',
    ];

    public const REQUIRED = ['state', 'district', 'block', 'cluster', 'school_name', 'udise_code'];

    private BaseConnection $db;
    private array $cache = [];
    public array $stats = ['states' => 0, 'districts' => 0, 'blocks' => 0, 'clusters' => 0, 'programmes' => 0,
        'schools_new' => 0, 'schools_updated' => 0, 'duplicate_udise' => 0, 'skipped' => 0];
    /** UDISE codes already used in this import (duplicates in the source keep the school, lose the code). */
    public array $seenUdise = [];

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /** @param list<array<string,string>> $rows */
    public function importRows(array $rows): void
    {
        $now   = date('Y-m-d H:i:s');
        $clean = [];
        foreach ($rows as $r) {
            $r = array_map(static fn ($v) => trim((string) $v), $r);
            if (($r['state'] ?? '') === '' || ($r['district'] ?? '') === '' || ($r['school_name'] ?? '') === '') {
                $this->stats['skipped']++;

                continue;
            }
            $clean[] = $r;
        }
        if (! $clean) {
            return;
        }

        // one query for the UDISE codes of this batch that already exist
        $codes = array_values(array_filter(array_map(static fn ($r) => self::code($r['udise_code'] ?? ''), $clean)));
        $have  = [];
        if ($codes) {
            foreach ($this->db->table('schools')->select('id, udise_code')->whereIn('udise_code', array_unique($codes))->get()->getResultArray() as $x) {
                $have[$x['udise_code']] = (int) $x['id'];
            }
        }

        $inserts = [];
        foreach ($clean as $r) {
            $stateId = $this->upsert('states', ['name' => $r['state']], [
                'code' => self::STATE_CODES[$r['state']] ?? strtoupper(substr(preg_replace('/\W/', '', $r['state']), 0, 3)),
            ]);
            $districtId = $this->upsert('districts', ['state_id' => $stateId, 'name' => $r['district']]);
            $blockId    = ($r['block'] ?? '') !== '' ? $this->upsert('blocks', ['district_id' => $districtId, 'name' => $r['block']]) : null;
            $clusterId  = ($blockId && ($r['cluster'] ?? '') !== '') ? $this->upsert('clusters', ['block_id' => $blockId, 'name' => $r['cluster']]) : null;
            $progId     = null;
            if (($r['programme'] ?? '') !== '') {
                $code   = self::PROGRAMMES[$r['programme']] ?? substr(preg_replace('/[^a-z0-9]+/', '_', strtolower($r['programme'])), 0, 40);
                $progId = $this->upsert('programmes', ['code' => $code], ['name' => $r['programme']]);
            }

            $udise = self::code($r['udise_code'] ?? '');
            $note  = $r['note'] ?? '';
            if ($udise !== null && isset($this->seenUdise[$udise])) {
                // same UDISE twice in the source: keep the school, drop the code, flag it for the admin
                $this->stats['duplicate_udise']++;
                $note  = trim($note . ' [duplicate UDISE ' . $udise . ' in source list]');
                $udise = null;
            }
            if ($udise !== null) {
                $this->seenUdise[$udise] = true;
            }

            $data = [
                'name'            => mb_substr($r['school_name'], 0, 255),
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

            $existingId = null;
            if ($udise !== null) {
                $existingId = $have[$udise] ?? null;
                if (! $existingId && self::isTemporary($udise)) {
                    // a school loaded earlier without any code gets its temporary code now
                    $e = $this->db->table('schools')->select('id')->where(['name' => $data['name'], 'district_id' => $districtId])
                        ->where('block_id', $blockId)->where('udise_code', null)->get()->getRowArray();
                    if ($e) {
                        $existingId          = (int) $e['id'];
                        $data['udise_code'] = $udise;
                    }
                }
            } else {
                $e = $this->db->table('schools')->select('id')->where(['name' => $data['name'], 'district_id' => $districtId])
                    ->where('block_id', $blockId)->where('udise_code', null)->get()->getRowArray();
                $existingId = $e ? (int) $e['id'] : null;
            }
            if ($existingId) {
                $this->db->table('schools')->where('id', $existingId)->update($data + ['updated_at' => $now]);
                $this->stats['schools_updated']++;
            } else {
                $inserts[] = $data + ['udise_code' => $udise, 'created_at' => $now];
                $this->stats['schools_new']++;
            }
        }
        foreach (array_chunk($inserts, 200) as $chunk) {
            $this->db->table('schools')->insertBatch($chunk);
        }
    }

    /**
     * A school's code: the 11-digit UDISE (digits only), or a temporary ALfA school id such as
     * "S-F3E41BFFD31DCB" for schools whose UDISE is not known yet (replace it in Edit once known).
     */
    public static function code(string $raw): ?string
    {
        $raw = strtoupper(trim($raw));
        if (self::isTemporary($raw)) {
            return $raw;
        }

        return preg_replace('/\D/', '', $raw) ?: null;
    }

    public static function isTemporary(string $code): bool
    {
        return (bool) preg_match('/^S-[0-9A-F]{6,18}$/', $code);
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
        if ($table === 'states' && isset($extra['code'])) {
            // a state added by hand may already use this short code: take the next free one instead of failing
            $base = substr($extra['code'], 0, 6);
            for ($n = 2; $this->db->table('states')->where('code', $extra['code'])->countAllResults() > 0; $n++) {
                $extra['code'] = $base . $n;
            }
        }
        $this->db->table($table)->insert($key + $extra);
        $this->stats[$table]++;

        return $this->cache[$ck] = (int) $this->db->insertID();
    }
}
