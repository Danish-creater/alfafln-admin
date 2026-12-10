<?php

namespace App\Controllers\Api\V1\Masters;

use App\Controllers\Api\MasterController;
use App\Libraries\ApiException;
use App\Services\Hierarchy;
use App\Services\SchoolImporter;
use CodeIgniter\Database\BaseBuilder;

class Schools extends MasterController
{
    protected string $table  = 'schools';
    protected array $writable = ['udise_code', 'name', 'state_id', 'district_id', 'block_id', 'cluster_id', 'programme_id',
        'geography_label', 'school_type', 'head_teacher', 'teachers_count', 'students_count', 'note', 'is_active'];
    protected array $rules = [
        'udise_code'     => 'permit_empty|regex_match[/^(\d{11}|S-[0-9A-F]{6,18})$/]',
        'name'           => 'required|min_length[2]|max_length[255]',
        'district_id'    => 'permit_empty|is_natural_no_zero',
        'block_id'       => 'permit_empty|is_natural_no_zero',
        'cluster_id'     => 'permit_empty|is_natural_no_zero',
        'programme_id'   => 'permit_empty|is_natural_no_zero',
        'teachers_count' => 'permit_empty|is_natural',
        'students_count' => 'permit_empty|is_natural',
        'is_active'      => 'permit_empty|in_list[0,1]',
    ];
    protected array $search  = ['t.name', 't.udise_code'];
    protected array $filters = ['state_id' => 't.state_id', 'district_id' => 't.district_id', 'block_id' => 't.block_id',
        'cluster_id' => 't.cluster_id', 'programme_id' => 't.programme_id'];
    protected array $scope = ['state_id' => 't.state_id', 'district_id' => 't.district_id', 'block_id' => 't.block_id',
        'cluster_id' => 't.cluster_id', 'school_id' => 't.id'];

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*, st.name AS state_name, d.name AS district_name, b.name AS block_name, c.name AS cluster_name, p.name AS programme_name,
            (SELECT COUNT(*) FROM users u WHERE u.school_id = t.id AND u.role = "teacher" AND u.deleted_at IS NULL) AS teacher_accounts_count')
            ->join('states st', 'st.id = t.state_id')
            ->join('districts d', 'd.id = t.district_id')
            ->join('blocks b', 'b.id = t.block_id', 'left')
            ->join('clusters c', 'c.id = t.cluster_id', 'left')
            ->join('programmes p', 'p.id = t.programme_id', 'left');
    }

    /** The lowest level given decides the chain; a school needs at least a district. */
    protected function prepare(array $data, ?array $existing): array
    {
        $levels = array_intersect_key($data, array_flip(['state_id', 'district_id', 'block_id', 'cluster_id']));
        if ($levels || ! $existing) {
            $given = $levels + ($existing ? array_intersect_key($existing, $levels) : []);
            // when a lower level is cleared or changed, drop the old lower levels
            $chain = Hierarchy::resolve($given);
            if (empty($chain['district_id'])) {
                throw new ApiException('VALIDATION', 'Choose at least the district for the school', 422, ['district_id' => 'Required']);
            }
            unset($chain['school_id']);
            $data = $chain + $data;
        }

        return $data;
    }

    /**
     * POST /masters/schools/import {rows: [{state, district, block, cluster, school_name, udise_code, …}]}
     * The admin's "Import schools": the browser reads the CSV and sends it in batches (≤ 1000 rows).
     */
    public function import()
    {
        return $this->handle(function () {
            $rows = $this->body()['rows'] ?? null;
            if (! is_array($rows) || count($rows) > 1000) {
                throw new ApiException('VALIDATION', 'rows must be a list of at most 1000 schools', 422);
            }
            if ($rows && ($missing = array_diff(SchoolImporter::REQUIRED, array_keys((array) $rows[0])))) {
                throw new ApiException('VALIDATION', 'Missing columns: ' . implode(', ', $missing), 422);
            }
            $db  = db_connect();
            $imp = new SchoolImporter($db);
            $db->transStart();
            $imp->importRows(array_map(static fn ($r) => array_map('strval', (array) $r), $rows));
            $db->transComplete();

            return $this->ok($imp->stats);
        });
    }
}
