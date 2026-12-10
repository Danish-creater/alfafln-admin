<?php

namespace App\Controllers\Api\V1\ContentAdmin;

use CodeIgniter\Database\BaseBuilder;

/** The M1/M2 demo dialogue for each level ("How to" in the book). */
class DemoLines extends ContentMaster
{
    protected string $table   = 'level_demo_lines';
    protected array $writable = ['book_level_id', 'seq', 'text_hi', 'text_en'];
    protected array $rules    = [
        'book_level_id' => 'required|is_natural_no_zero', 'seq' => 'required|is_natural_no_zero',
        'text_hi' => 'required', 'text_en' => 'required',
    ];
    protected array $search  = ['t.text_hi', 't.text_en'];
    protected array $filters = ['book_id' => 'bl.book_id', 'book_level_id' => 't.book_level_id'];
    protected string $order  = 'bl.book_id ASC, bl.level_no ASC, t.seq ASC';

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*, bl.level_no, bl.book_id, b.code AS book_code')->join('book_levels bl', 'bl.id = t.book_level_id')->join('books b', 'b.id = bl.book_id');
    }
}
