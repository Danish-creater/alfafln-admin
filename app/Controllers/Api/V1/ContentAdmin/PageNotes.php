<?php

namespace App\Controllers\Api\V1\ContentAdmin;

use CodeIgniter\Database\BaseBuilder;

/** Teacher instructions shown on a book page (M1, M2, A, T, in class, at home, tips…). */
class PageNotes extends ContentMaster
{
    protected string $table   = 'page_notes';
    protected array $writable = ['book_page_id', 'tag', 'text_hi', 'text_en', 'sort_order'];
    protected array $rules    = [
        'book_page_id' => 'required|is_natural_no_zero', 'tag' => 'permit_empty|max_length[40]',
        'text_hi' => 'required', 'sort_order' => 'permit_empty|is_natural',
    ];
    protected array $search  = ['t.text_hi', 't.tag'];
    protected array $filters = ['book_id' => 'bp.book_id', 'book_level_id' => 'bp.book_level_id', 'page_no' => 'bp.page_no'];
    protected string $order  = 'bp.book_id ASC, bp.page_no ASC, t.sort_order ASC, t.id ASC';

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*, bp.page_no, bp.book_id, b.code AS book_code, bl.level_no')
            ->join('book_pages bp', 'bp.id = t.book_page_id')->join('books b', 'b.id = bp.book_id')->join('book_levels bl', 'bl.id = bp.book_level_id', 'left');
    }
}
