<?php

namespace App\Controllers\Api\V1\Masters;

use App\Controllers\Api\MasterController;
use CodeIgniter\Database\BaseBuilder;

class Subjects extends MasterController
{
    protected string $table  = 'subjects';
    protected array $writable = ['code', 'name_hi', 'name_en'];
    protected array $rules    = [
        'code'    => 'required|alpha_dash|max_length[10]',
        'name_hi' => 'required|max_length[80]',
        'name_en' => 'required|max_length[80]',
    ];
    protected array $search = ['t.name_en', 't.name_hi', 't.code'];
    protected string $order = 't.id ASC';

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*');
    }
}
