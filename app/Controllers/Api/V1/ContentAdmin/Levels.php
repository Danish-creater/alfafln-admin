<?php

namespace App\Controllers\Api\V1\ContentAdmin;

use CodeIgniter\Database\BaseBuilder;

class Levels extends ContentMaster
{
    protected string $table   = 'book_levels';
    protected bool $canCreate = false;
    protected bool $canDelete = false;
    protected array $writable = ['title_hi', 'title_en'];
    protected array $rules    = ['title_hi' => 'required|max_length[255]', 'title_en' => 'required|max_length[255]'];
    protected array $search   = ['t.title_hi', 't.title_en'];
    protected array $filters  = ['book_id' => 't.book_id'];
    protected string $order   = 't.book_id ASC, t.level_no ASC';

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*, b.code AS book_code, b.title_en AS book_title,
            (SELECT COUNT(*) FROM book_pages p WHERE p.book_level_id = t.id) AS pages_count')->join('books b', 'b.id = t.book_id');
    }
}
