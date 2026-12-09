<?php

namespace App\Controllers\Api\V1\Masters;

use App\Controllers\Api\MasterController;
use CodeIgniter\Database\BaseBuilder;

class AcademicYears extends MasterController
{
    protected string $table  = 'academic_years';
    protected array $writable = ['label', 'starts_on', 'ends_on', 'is_current'];
    protected array $rules    = [
        'label'      => 'required|max_length[20]',
        'starts_on'  => 'required|valid_date[Y-m-d]',
        'ends_on'    => 'required|valid_date[Y-m-d]',
        'is_current' => 'permit_empty|in_list[0,1]',
    ];
    protected array $search = ['t.label'];
    protected string $order = 't.starts_on DESC';

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*');
    }

    /** Only one year can be current. */
    protected function prepare(array $data, ?array $existing): array
    {
        if (! empty($data['is_current'])) {
            db_connect()->table('academic_years')->update(['is_current' => 0]);
        }

        return $data;
    }
}
