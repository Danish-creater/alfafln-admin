<?php

namespace App\Controllers\Api\V1\ContentAdmin;

use CodeIgniter\Database\BaseBuilder;

/** ALfA House: roof, the 5 pillars and the floor. */
class HouseParts extends ContentMaster
{
    protected string $table   = 'house_parts';
    protected bool $canCreate = false;
    protected bool $canDelete = false;
    protected array $writable = ['title_hi', 'title_en', 'short_hi', 'icon', 'description_hi', 'why_hi'];
    protected array $rules    = ['title_hi' => 'required|max_length[160]', 'title_en' => 'required|max_length[160]', 'short_hi' => 'permit_empty|max_length[60]', 'icon' => 'permit_empty|max_length[16]'];
    protected array $search   = ['t.title_hi', 't.title_en'];
    protected string $order   = 't.sort_order ASC';

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*, (SELECT COUNT(*) FROM house_part_lookfors l WHERE l.house_part_id = t.id) AS lookfors_count');
    }
}
