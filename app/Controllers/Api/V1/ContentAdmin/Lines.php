<?php

namespace App\Controllers\Api\V1\ContentAdmin;

use CodeIgniter\Database\BaseBuilder;

/** What Tina-Toto says and shows: praise, try again, welcome, tour, end of a round… */
class Lines extends ContentMaster
{
    protected string $table   = 'ui_lines';
    protected bool $canCreate = false;
    protected bool $canDelete = false;
    protected array $writable = ['text_hi', 'text_en'];
    protected array $rules    = ['text_hi' => 'required', 'text_en' => 'required'];
    protected array $search   = ['t.text_hi', 't.text_en', 't.line_key'];
    protected string $order   = 't.line_key ASC';

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*');
    }
}
