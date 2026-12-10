<?php

namespace App\Controllers\Api\V1\ContentAdmin;

use App\Libraries\ApiException;
use CodeIgniter\Database\BaseBuilder;

/**
 * Quiz questions with their (up to 4) options edited together: opt0_hi, opt0_en … opt3_hi, opt3_en.
 * correct_index is 0-based (0 = first option).
 */
class QuizQuestions extends ContentMaster
{
    protected string $table   = 'quiz_questions';
    protected array $writable = [
        'quiz_set_id', 'code', 'difficulty', 'story_hi', 'story_en', 'question_hi', 'question_en', 'correct_index',
        'why_hi', 'why_en', 'trap_hi', 'trap_en', 'do_hi', 'do_en', 'dont_hi', 'dont_en', 'sort_order',
    ];
    protected array $rules = [
        'quiz_set_id' => 'required|is_natural_no_zero', 'code' => 'required|max_length[20]', 'difficulty' => 'permit_empty|in_list[1,2,3]',
        'question_hi' => 'required', 'question_en' => 'required', 'correct_index' => 'required|in_list[0,1,2,3]', 'sort_order' => 'permit_empty|is_natural',
    ];
    protected array $search  = ['t.question_hi', 't.question_en', 't.code'];
    protected array $filters = ['quiz_set_id' => 't.quiz_set_id'];
    protected string $order  = 'qs.sort_order ASC, t.sort_order ASC, t.id ASC';

    private const OPT = ['opt0_hi', 'opt0_en', 'opt1_hi', 'opt1_en', 'opt2_hi', 'opt2_en', 'opt3_hi', 'opt3_en'];

    protected function select(BaseBuilder $b): BaseBuilder
    {
        $o = [];
        for ($i = 0; $i < 4; $i++) {
            foreach (['hi', 'en'] as $l) {
                $o[] = "(SELECT o.text_{$l} FROM quiz_options o WHERE o.quiz_question_id = t.id AND o.idx = {$i}) AS opt{$i}_{$l}";
            }
        }

        return $b->select('t.*, qs.code AS set_code, qs.title_en AS set_title, ' . implode(', ', $o))->join('quiz_sets qs', 'qs.id = t.quiz_set_id');
    }

    public function create()
    {
        $opts = array_intersect_key($this->body(), array_flip(self::OPT));
        $r    = parent::create();
        if ($r->getStatusCode() === 201) {
            $id = (int) (json_decode((string) $r->getBody(), true)['data']['id'] ?? 0);
            $this->saveOptions($id, $opts, true);
            $r = $this->ok($this->present($this->find($id)), [], 201);
        }

        return $r;
    }

    public function update($id = null)
    {
        $opts = array_intersect_key($this->body(), array_flip(self::OPT));
        $r    = parent::update($id);
        if ($r->getStatusCode() === 200 && $opts) {
            $this->saveOptions((int) $id, $opts, false);
            $r = $this->ok($this->present($this->find((int) $id)));
        }

        return $r;
    }

    public function delete($id = null)
    {
        return $this->handle(function () use ($id) {
            $this->find((int) $id);
            $db = db_connect();
            if ($db->table('quiz_attempt_answers')->where('quiz_question_id', (int) $id)->countAllResults()) {
                throw new ApiException('IN_USE', 'Teachers have answered this question; edit it instead of deleting', 409);
            }
            $db->table('quiz_options')->where('quiz_question_id', (int) $id)->delete();
            $db->table('quiz_questions')->where('id', (int) $id)->delete();
            \App\Services\ContentBuilder::forget();

            return $this->ok(['deleted' => true]);
        });
    }

    private function saveOptions(int $qid, array $opts, bool $isNew): void
    {
        $db = db_connect();
        for ($i = 0; $i < 4; $i++) {
            $h = trim((string) ($opts["opt{$i}_hi"] ?? ''));
            $e = trim((string) ($opts["opt{$i}_en"] ?? ''));
            if (! $isNew && ! array_key_exists("opt{$i}_hi", $opts) && ! array_key_exists("opt{$i}_en", $opts)) {
                continue;
            }
            if ($h === '' && $e === '') {
                $db->table('quiz_options')->where(['quiz_question_id' => $qid, 'idx' => $i])->delete();

                continue;
            }
            $db->query('INSERT INTO quiz_options (quiz_question_id, idx, text_hi, text_en) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE text_hi = VALUES(text_hi), text_en = VALUES(text_en)', [$qid, $i, $h ?: $e, $e ?: $h]);
        }
    }
}
