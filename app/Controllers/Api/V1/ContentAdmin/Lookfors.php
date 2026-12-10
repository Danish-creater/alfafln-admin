<?php

namespace App\Controllers\Api\V1\ContentAdmin;

use CodeIgniter\Database\BaseBuilder;

/** ALfA House: "what to look for in class" under the roof and each pillar. */
class Lookfors extends ContentMaster
{
    protected string $table   = 'house_part_lookfors';
    protected array $writable = ['house_part_id', 'text_hi', 'sort_order'];
    protected array $rules    = ['house_part_id' => 'required|is_natural_no_zero', 'text_hi' => 'required', 'sort_order' => 'permit_empty|is_natural'];
    protected array $search   = ['t.text_hi'];
    protected array $filters  = ['house_part_id' => 't.house_part_id'];
    protected string $order   = 'h.sort_order ASC, t.sort_order ASC, t.id ASC';

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*, h.title_hi AS part_title, h.code AS part_code')->join('house_parts h', 'h.id = t.house_part_id');
    }
}
