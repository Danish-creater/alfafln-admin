<?php

namespace App\Controllers\Api\V1\ContentAdmin;

use CodeIgniter\Database\BaseBuilder;

/** "More" activities per level: in class and at home. */
class Activities extends ContentMaster
{
    protected string $table   = 'level_activities';
    protected array $writable = ['book_level_id', 'setting', 'text_hi', 'sort_order'];
    protected array $rules    = [
        'book_level_id' => 'required|is_natural_no_zero', 'setting' => 'required|in_list[class,home]',
        'text_hi' => 'required', 'sort_order' => 'permit_empty|is_natural',
    ];
    protected array $search  = ['t.text_hi'];
    protected array $filters = ['book_id' => 'bl.book_id', 'book_level_id' => 't.book_level_id', 'setting' => 't.setting'];
    protected string $order  = 'bl.book_id ASC, bl.level_no ASC, t.setting ASC, t.sort_order ASC, t.id ASC';

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*, bl.level_no, bl.book_id, b.code AS book_code')->join('book_levels bl', 'bl.id = t.book_level_id')->join('books b', 'b.id = bl.book_id');
    }
}
