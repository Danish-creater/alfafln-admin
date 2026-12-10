<?php

namespace App\Controllers\Api\V1\ContentAdmin;

use CodeIgniter\Database\BaseBuilder;

class Books extends ContentMaster
{
    protected string $table   = 'books';
    protected bool $canCreate = false;
    protected bool $canDelete = false;
    protected array $writable = ['title_hi', 'title_en', 'unit_label_hi', 'unit_label_en', 'color_hex'];
    protected array $rules    = [
        'title_hi' => 'required|max_length[120]', 'title_en' => 'required|max_length[120]',
        'unit_label_hi' => 'required|max_length[20]', 'unit_label_en' => 'required|max_length[20]',
        'color_hex' => 'required|regex_match[/^#[0-9a-fA-F]{6}$/]',
    ];
    protected array $search = ['t.title_hi', 't.title_en', 't.code'];

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*, (SELECT COUNT(*) FROM book_levels l WHERE l.book_id = t.id) AS levels_count');
    }
}
