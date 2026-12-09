<?php

namespace App\Controllers\Api\V1\Masters;

use App\Controllers\Api\MasterController;
use CodeIgniter\Database\BaseBuilder;

class States extends MasterController
{
    protected string $table  = 'states';
    protected array $writable = ['code', 'name', 'name_hi', 'is_active'];
    protected array $rules    = [
        'code'      => 'required|alpha_numeric|max_length[8]',
        'name'      => 'required|min_length[2]|max_length[120]',
        'name_hi'   => 'permit_empty|max_length[120]',
        'is_active' => 'permit_empty|in_list[0,1]',
    ];
    protected array $search = ['t.name', 't.code'];
    protected array $scope  = ['state_id' => 't.id'];

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*,
            (SELECT COUNT(*) FROM districts x WHERE x.state_id = t.id) AS districts_count,
            (SELECT COUNT(*) FROM schools s WHERE s.state_id = t.id) AS schools_count');
    }
}
