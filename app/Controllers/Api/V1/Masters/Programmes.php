<?php

namespace App\Controllers\Api\V1\Masters;

use App\Controllers\Api\MasterController;
use CodeIgniter\Database\BaseBuilder;

class Programmes extends MasterController
{
    protected string $table  = 'programmes';
    protected array $writable = ['code', 'name', 'is_active'];
    protected array $rules    = [
        'code'      => 'required|alpha_dash|max_length[40]',
        'name'      => 'required|max_length[120]',
        'is_active' => 'permit_empty|in_list[0,1]',
    ];
    protected array $search = ['t.name', 't.code'];

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*, (SELECT COUNT(*) FROM schools s WHERE s.programme_id = t.id) AS schools_count');
    }
}
