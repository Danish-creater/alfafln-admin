<?php

namespace App\Controllers\Api\V1\ContentAdmin;

use CodeIgniter\Database\BaseBuilder;

/** Practice games: the 20 game engines live in the app; names and order are edited here. */
class Games extends ContentMaster
{
    protected string $table   = 'games';
    protected bool $canCreate = false;
    protected bool $canDelete = false;
    protected array $writable = ['name_hi', 'name_en', 'sort_order'];
    protected array $rules    = ['name_hi' => 'required|max_length[80]', 'name_en' => 'required|max_length[80]', 'sort_order' => 'permit_empty|is_natural'];
    protected array $search   = ['t.name_hi', 't.name_en', 't.code'];
    protected array $filters  = ['book_id' => 't.book_id'];
    protected string $order   = 't.sort_order ASC, t.id ASC';

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*, b.code AS book_code, (SELECT COUNT(*) FROM practice_sessions p WHERE p.game_id = t.id) AS rounds_count')->join('books b', 'b.id = t.book_id');
    }
}
