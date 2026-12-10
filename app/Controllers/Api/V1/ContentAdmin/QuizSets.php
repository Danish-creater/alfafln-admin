<?php

namespace App\Controllers\Api\V1\ContentAdmin;

use CodeIgniter\Database\BaseBuilder;

/** ALfA House quiz, level quiz and the 8 Galvaniser steps. */
class QuizSets extends ContentMaster
{
    protected string $table   = 'quiz_sets';
    protected bool $canCreate = false;
    protected bool $canDelete = false;
    protected array $writable = ['title_hi', 'title_en', 'theme_hi', 'theme_en', 'pass_mark', 'points'];
    protected array $rules    = [
        'title_hi' => 'required|max_length[160]', 'title_en' => 'required|max_length[160]',
        'theme_hi' => 'permit_empty|max_length[255]', 'theme_en' => 'permit_empty|max_length[255]',
        'pass_mark' => 'required|is_natural_no_zero', 'points' => 'required|is_natural',
    ];
    protected array $search = ['t.title_hi', 't.title_en', 't.code'];
    protected string $order = 't.sort_order ASC';

    protected function select(BaseBuilder $b): BaseBuilder
    {
        return $b->select('t.*, (SELECT COUNT(*) FROM quiz_questions q WHERE q.quiz_set_id = t.id) AS questions_count,
            (SELECT COUNT(*) FROM quiz_attempts a WHERE a.quiz_set_id = t.id) AS attempts_count');
    }
}
