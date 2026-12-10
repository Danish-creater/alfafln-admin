<?php

namespace App\Services;

use App\Libraries\ApiException;
use CodeIgniter\Database\BaseConnection;

/**
 * Turns what happens in the teaching engine into rows in the learning tables, so reports can
 * count real teaching and learning (docs/08-teaching-engine.md, "Recorded").
 *
 * Two inputs:
 *  1. project()  — after every app-state save: the engine's own stored state is mirrored
 *                  (levels taught / sent home / quiz passed, game levels opened, class attendance,
 *                  the teacher's own question).
 *  2. record()   — POST /me/events: things the stored state does not keep
 *                  (each practice round with its answers, each quiz attempt, each lesson-flow step,
 *                  each "send home").
 * Every event carries a client uuid, so a retried save never makes a second row.
 */
class TeachingRecorder
{
    private BaseConnection $db;
    private array $user;
    private string $now;
    private array $levelIds = [];

    public function __construct(array $user, ?BaseConnection $db = null)
    {
        $this->db   = $db ?? db_connect();
        $this->user = $user;
        $this->now  = date('Y-m-d H:i:s');
    }

    private function uid(): int
    {
        return (int) $this->user['id'];
    }

    private function isTeacher(): bool
    {
        return $this->user['role'] !== 'student';
    }

    /** engine book code + 0-based level index → book_levels.id */
    public function levelId(string $book, int $index): ?int
    {
        $k = $book . ':' . $index;
        if (! array_key_exists($k, $this->levelIds)) {
            $r = $this->db->query('SELECT bl.id FROM book_levels bl JOIN books b ON b.id = bl.book_id WHERE b.code = ? AND bl.level_no = ?', [$book, $index + 1])->getRowArray();
            $this->levelIds[$k] = $r ? (int) $r['id'] : null;
        }

        return $this->levelIds[$k];
    }

    private function gameId(string $code): ?int
    {
        $r = $this->db->table('games')->select('id')->where('code', $code)->get()->getRowArray();

        return $r ? (int) $r['id'] : null;
    }

    private function student(?string $uuid): ?array
    {
        if (! $uuid) {
            return null;
        }
        $s = $this->db->table('students s')->select('s.id, s.class_section_id, s.guardian_id, s.created_by')
            ->where('s.uuid', $uuid)->where('s.deleted_at', null)->get()->getRowArray();
        if (! $s) {
            return null;
        }
        // a family login may only record for its own children; staff for children they added
        if ($this->user['role'] === 'student' && (int) $s['guardian_id'] !== (int) ($this->user['guardian_id'] ?? -1)) {
            return null;
        }
        if ($this->user['role'] !== 'student' && (int) $s['created_by'] !== $this->uid() && $this->user['role'] === 'teacher') {
            return null;
        }

        return $s;
    }

    private static function ts($v, string $fallback): string
    {
        if (is_numeric($v) && $v > 1_500_000_000_000) {
            return date('Y-m-d H:i:s', (int) floor($v / 1000));
        }

        return $fallback;
    }

    private static function uuid($v): ?string
    {
        $v = substr(preg_replace('/[^\w\-]/', '', (string) $v), 0, 36);

        return strlen($v) >= 8 ? $v : null;
    }

    // ============================================================== 1. projection of stored state

    /** @param array<string,string> $set keys just saved */
    public function project(array $set): void
    {
        if (! $this->isTeacher()) {
            return; // family login: each child's game levels come from its practice events
        }
        foreach ($set as $k => $v) {
            if ($k === 'alfa26_lv') {
                $this->levels($v);
            } elseif (str_starts_with($k, 'alfa22_lv_')) {
                $this->unlock(substr($k, 10), (int) $v, null);
            } elseif (str_starts_with($k, 'alfa24_abs_')) {
                $this->attendance(substr($k, 11), $v);
            } elseif ($k === 'alfa27_myq' && trim($v) !== '') {
                $this->myQuestion($v);
            }
        }
    }

    /** alfa26_lv = {hin: {t: [bool…], s: [bool…], q: [bool…]}, …} → teacher_level_progress */
    private function levels(string $json): void
    {
        $lv = json_decode($json, true);
        if (! is_array($lv)) {
            return;
        }
        foreach ($lv as $book => $flags) {
            $n = max(count($flags['t'] ?? []), count($flags['s'] ?? []), count($flags['q'] ?? []));
            for ($i = 0; $i < $n; $i++) {
                $t = ! empty($flags['t'][$i]);
                $s = ! empty($flags['s'][$i]);
                $q = ! empty($flags['q'][$i]);
                if (! $t && ! $s && ! $q) {
                    continue;
                }
                $level = $this->levelId((string) $book, $i);
                if (! $level) {
                    continue;
                }
                $row = $this->db->query('SELECT id, taught_at, sent_home_at, quiz_passed_at FROM teacher_level_progress WHERE teacher_id = ? AND class_section_id IS NULL AND book_level_id = ?', [$this->uid(), $level])->getRowArray();
                $data = [];
                foreach (['taught_at' => $t, 'sent_home_at' => $s, 'quiz_passed_at' => $q] as $col => $on) {
                    if ($on && empty($row[$col])) {
                        $data[$col] = $this->now;
                    }
                }
                if (! $row) {
                    $this->db->table('teacher_level_progress')->insert(['teacher_id' => $this->uid(), 'class_section_id' => null, 'book_level_id' => $level] + $data);
                } elseif ($data) {
                    $this->db->table('teacher_level_progress')->where('id', $row['id'])->update($data);
                }
            }
        }
    }

    private function unlock(string $gameCode, int $level, ?int $studentId): void
    {
        $game = $this->gameId($gameCode);
        if (! $game || $level < 1) {
            return;
        }
        $teacher = $studentId ? null : $this->uid();
        $row     = $this->db->table('game_level_unlocks')->select('id, unlocked_level')
            ->where('game_id', $game)->where('teacher_id', $teacher)->where('student_id', $studentId)->get()->getRowArray();
        $level = min($level, 9);
        if (! $row) {
            $this->db->table('game_level_unlocks')->insert(['game_id' => $game, 'teacher_id' => $teacher, 'student_id' => $studentId, 'unlocked_level' => $level, 'updated_at' => $this->now]);
        } elseif ((int) $row['unlocked_level'] < $level) {
            $this->db->table('game_level_unlocks')->where('id', $row['id'])->update(['unlocked_level' => $level, 'updated_at' => $this->now]);
        }
    }

    /**
     * alfa24_abs_<Date.toDateString()> = [indexes into the children list that are absent].
     * One attendance session per class section that day; every child the teacher added is marked.
     */
    private function attendance(string $day, string $json): void
    {
        $ts = strtotime($day);
        if (! $ts) {
            return;
        }
        $date   = date('Y-m-d', $ts);
        $absent = json_decode($json, true);
        $kidsJs = $this->db->table('user_app_state')->select('state_value')->where(['user_id' => $this->uid(), 'state_key' => 'alfa26_kids'])->get()->getRowArray();
        $kids   = json_decode($kidsJs['state_value'] ?? '[]', true);
        if (! is_array($absent) || ! is_array($kids)) {
            return;
        }
        $absentUid = [];
        foreach ($absent as $i) {
            if (isset($kids[$i]['uid'])) {
                $absentUid[$kids[$i]['uid']] = true;
            }
        }
        $students = $this->db->table('students')->select('id, uuid, class_section_id')
            ->where(['created_by' => $this->uid(), 'deleted_at' => null, 'status' => 'active'])->get()->getResultArray();
        $byClass = [];
        foreach ($students as $s) {
            $byClass[$s['class_section_id']][] = $s;
        }
        foreach ($byClass as $cs => $list) {
            $sess = $this->db->table('attendance_sessions')->select('id')->where(['class_section_id' => $cs, 'att_date' => $date])->get()->getRowArray();
            if ($sess) {
                $sid = (int) $sess['id'];
                $this->db->table('attendance_sessions')->where('id', $sid)->update(['marked_by' => $this->uid(), 'updated_at' => $this->now]);
            } else {
                $this->db->table('attendance_sessions')->insert(['uuid' => self::newUuid(), 'class_section_id' => $cs, 'att_date' => $date, 'marked_by' => $this->uid(), 'created_at' => $this->now]);
                $sid = (int) $this->db->insertID();
            }
            foreach ($list as $s) {
                $this->db->query('INSERT INTO attendance_records (attendance_session_id, student_id, status) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)',
                    [$sid, $s['id'], isset($absentUid[$s['uuid']]) ? 'absent' : 'present']);
            }
        }
    }

    private function myQuestion(string $body): void
    {
        $row = $this->db->table('teacher_questions')->select('id, status')->where('teacher_id', $this->uid())->orderBy('id', 'DESC')->get()->getRowArray();
        if ($row && $row['status'] === 'submitted') {
            $this->db->table('teacher_questions')->where('id', $row['id'])->update(['body' => mb_substr($body, 0, 5000)]);
        } elseif (! $row) {
            $this->db->table('teacher_questions')->insert(['teacher_id' => $this->uid(), 'body' => mb_substr($body, 0, 5000), 'created_at' => $this->now]);
        }
    }

    // ============================================================== 2. events

    /** @return array{recorded:int, skipped:int} */
    public function record(array $events): array
    {
        if (count($events) > 100) {
            throw new ApiException('VALIDATION', 'At most 100 events in one call', 422);
        }
        $done = 0;
        $skip = 0;
        foreach ($events as $e) {
            $ok = is_array($e) && match ($e['type'] ?? '') {
                'practice' => $this->practice($e),
                'quiz'     => $this->isTeacher() && $this->quiz($e),
                'lesson'   => $this->isTeacher() && $this->lesson($e),
                'send'     => $this->isTeacher() && $this->send($e),
                default    => false,
            };
            $ok ? $done++ : $skip++;
        }

        return ['recorded' => $done, 'skipped' => $skip];
    }

    /** {type:'practice', uuid, game, level, res:[1|0.5|0…], first, right, child?, at} */
    private function practice(array $e): bool
    {
        $uuid = self::uuid($e['uuid'] ?? null);
        $game = $this->gameId((string) ($e['game'] ?? ''));
        $res  = array_slice(is_array($e['res'] ?? null) ? $e['res'] : [], 0, 20);
        if (! $uuid || ! $game || ! $res) {
            return false;
        }
        if ($this->db->table('practice_sessions')->where('uuid', $uuid)->countAllResults()) {
            return true;
        }
        $child = $this->student($e['child'] ?? null);
        if ($this->user['role'] === 'student' && ! $child) {
            return false;
        }
        $level = max(1, min(9, (int) ($e['level'] ?? 1)));
        $at    = self::ts($e['at'] ?? null, $this->now);
        $first = 0;
        $right = 0;
        foreach ($res as $r) {
            $first += ((float) $r >= 1) ? 1 : 0;
            $right += ((float) $r > 0) ? 1 : 0;
        }
        $this->db->table('practice_sessions')->insert([
            'uuid'              => $uuid,
            'game_id'           => $game,
            'level'             => $level,
            'mode'              => $child ? ($this->user['role'] === 'student' ? 'child_app' : 'class') : 'class',
            'teacher_id'        => $this->isTeacher() ? $this->uid() : ($child['created_by'] ?? null),
            'student_id'        => $child['id'] ?? null,
            'class_section_id'  => $child['class_section_id'] ?? null,
            'questions_total'   => count($res),
            'first_try_correct' => $first,
            'correct_total'     => $right,
            'started_at'        => $at,
            'finished_at'       => $at,
        ]);
        $sid = (int) $this->db->insertID();
        foreach ($res as $i => $r) {
            $r = (float) $r;
            $this->db->table('practice_answers')->insert([
                'practice_session_id' => $sid, 'q_index' => $i, 'difficulty' => $level,
                'result' => $r >= 1 ? 'first_try' : ($r > 0 ? 'after_try' : 'wrong'), 'answered_at' => $at,
            ]);
        }
        if ($child && $right >= 3) {
            $this->unlock((string) $e['game'], $level + 1, (int) $child['id']);
        }
        if ($child) {
            $this->db->query('INSERT INTO student_book_levels (student_id, book_id, current_level, updated_at)
                SELECT ?, g.book_id, ?, ? FROM games g WHERE g.id = ?
                ON DUPLICATE KEY UPDATE current_level = GREATEST(current_level, VALUES(current_level)), updated_at = VALUES(updated_at)', [$child['id'], $level, $this->now, $game]);
        }

        return true;
    }

    /** {type:'quiz', uuid, set:'house'|'level'|'gp-R'…, book?, level?, score, total, answers:[chosen…], at} */
    private function quiz(array $e): bool
    {
        $uuid = self::uuid($e['uuid'] ?? null);
        $set  = $this->db->table('quiz_sets')->where('code', (string) ($e['set'] ?? ''))->get()->getRowArray();
        if (! $uuid || ! $set) {
            return false;
        }
        if ($this->db->table('quiz_attempts')->where('uuid', $uuid)->countAllResults()) {
            return true;
        }
        $total  = max(1, min(50, (int) ($e['total'] ?? 1)));
        $score  = max(0, min($total, (int) ($e['score'] ?? 0)));
        $passed = $score >= (int) $set['pass_mark'];
        $at     = self::ts($e['at'] ?? null, $this->now);
        $this->db->table('quiz_attempts')->insert([
            'uuid' => $uuid, 'teacher_id' => $this->uid(), 'quiz_set_id' => $set['id'],
            'score' => $score, 'total' => $total, 'passed' => $passed ? 1 : 0, 'started_at' => $at, 'finished_at' => $at,
        ]);
        $aid = (int) $this->db->insertID();
        $qs  = $this->db->table('quiz_questions')->select('id, correct_index')->where('quiz_set_id', $set['id'])->orderBy('sort_order, id')->get()->getResultArray();
        foreach (array_slice(is_array($e['answers'] ?? null) ? $e['answers'] : [], 0, count($qs)) as $i => $chosen) {
            if (! is_numeric($chosen)) {
                continue;
            }
            $this->db->table('quiz_attempt_answers')->insert([
                'quiz_attempt_id' => $aid, 'quiz_question_id' => $qs[$i]['id'],
                'chosen_index' => (int) $chosen, 'is_correct' => (int) $chosen === (int) $qs[$i]['correct_index'] ? 1 : 0,
            ]);
        }
        if ($passed) {
            // points once per house quiz / Galvaniser step / book level
            $source = $set['kind'] === 'galvaniser' ? 'galvaniser_step' : ($set['code'] === 'house' ? 'house_quiz' : 'level_quiz');
            $ref    = (int) $set['id'];
            $subj   = null;
            if ($set['code'] === 'level' && isset($e['book'])) {
                $ref  = (int) ($this->levelId((string) $e['book'], (int) ($e['level'] ?? 0)) ?? 0);
                $subj = $this->db->query('SELECT b.subject_id FROM books b WHERE b.code = ?', [(string) $e['book']])->getRowArray()['subject_id'] ?? null;
            }
            $this->db->query('INSERT IGNORE INTO points_ledger (teacher_id, subject_id, source, source_ref_id, points, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$this->uid(), $subj, $source, $ref, (int) $set['points'], $at]);
        }

        return true;
    }

    /** {type:'lesson', uuid, book, level, page, stage 0–4 (page, 4 steps, practice, send home, register), done, at} */
    private function lesson(array $e): bool
    {
        $uuid  = self::uuid($e['uuid'] ?? null);
        $level = $this->levelId((string) ($e['book'] ?? ''), (int) ($e['level'] ?? -1));
        if (! $uuid || ! $level) {
            return false;
        }
        $stage  = max(0, min(5, (int) ($e['stage'] ?? 0)));
        $names  = ['page', 'steps', 'practice', 'send_home', 'register', 'done'];
        $done   = ! empty($e['done']) || $stage >= 5;
        $at     = self::ts($e['at'] ?? null, $this->now);
        $page   = $this->db->query('SELECT bp.id FROM book_pages bp JOIN books b ON b.id = bp.book_id WHERE b.code = ? AND bp.page_no = ?', [(string) $e['book'], (int) ($e['page'] ?? 0)])->getRowArray();
        $row    = $this->db->table('lesson_sessions')->select('id, steps_completed')->where('uuid', $uuid)->get()->getRowArray();
        $data   = [
            'book_level_id'   => $level,
            'book_page_id'    => $page['id'] ?? null,
            'steps_completed' => $stage >= 1 ? min(4, max((int) ($row['steps_completed'] ?? 0), $stage >= 2 ? 4 : 0)) : 0,
            'flow_stage'      => $done ? 'done' : $names[$stage],
            'completed_at'    => $done ? $at : null,
        ];
        if ($row) {
            $this->db->table('lesson_sessions')->where('id', $row['id'])->update($data);
        } else {
            $this->db->table('lesson_sessions')->insert(['uuid' => $uuid, 'teacher_id' => $this->uid(), 'class_section_id' => null, 'started_at' => $at] + $data);
        }

        return true;
    }

    /** {type:'send', uuid, book, level, game?, parents, at} → home_assignments */
    private function send(array $e): bool
    {
        $uuid  = self::uuid($e['uuid'] ?? null);
        $level = $this->levelId((string) ($e['book'] ?? ''), (int) ($e['level'] ?? -1));
        if (! $uuid || ! $level) {
            return false;
        }
        if ($this->db->table('home_assignments')->where('uuid', $uuid)->countAllResults()) {
            return true;
        }
        $this->db->table('home_assignments')->insert([
            'uuid'          => $uuid,
            'teacher_id'    => $this->uid(),
            'book_level_id' => $level,
            'game_id'       => isset($e['game']) ? $this->gameId((string) $e['game']) : null,
            'kind'          => 'practice',
            'link_token'    => substr(bin2hex(random_bytes(8)), 0, 16),
            'created_at'    => self::ts($e['at'] ?? null, $this->now),
        ]);

        return true;
    }

    public static function newUuid(): string
    {
        $d    = random_bytes(16);
        $d[6] = chr((ord($d[6]) & 0x0F) | 0x40);
        $d[8] = chr((ord($d[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
    }
}
