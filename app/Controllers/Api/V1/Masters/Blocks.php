<?php

namespace App\Controllers\Api\V1\Masters;

use App\Controllers\Api\MasterController;
use CodeIgniter\Database\BaseBuilder;

class Blocks extends MasterController
{
    protected string $table  = 'blocks';
    protected array $writable = ['district_id', 'code', 'name', 'name_hi', 'is_active'];
    protected array $rules    = [
        'district_id' => 'required|is_natural_no_zero',
        'code'        => 'permit_empty|max_length[20]',
        'name'        => 'required|min_length[2]|max_length[120]',
        'name_hi'     => 'permit_empty|max_length[120]',
        'is_active'   => 'permit_empty|in_list[0,1]',
    ];
    protected array $search  = ['t.name', 't.code'];
    protected array $filters = ['district_id' => 't.district_id', 'state_id' => 'd.state_id'];
    protected array $scope   = ['state_id' => 'd.state_id', 'district_id' => 't.district_id', 'block_id' => 't.id'];

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*, d.name AS district_name, d.state_id, st.name AS state_name,
            (SELECT COUNT(*) FROM clusters x WHERE x.block_id = t.id) AS clusters_count,
            (SELECT COUNT(*) FROM schools s WHERE s.block_id = t.id) AS schools_count')
            ->join('districts d', 'd.id = t.district_id')
            ->join('states st', 'st.id = d.state_id');
    }
}
