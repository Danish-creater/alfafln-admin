<?php

namespace App\Controllers\Api\V1;

use App\Controllers\Api\BaseApi;
use App\Libraries\ApiException;
use App\Libraries\Roles;
use App\Services\AuthService;
use App\Services\TeachingRecorder;
use Config\Alfa;

/**
 * Data behind the teaching engine (docs/08-teaching-engine.md).
 *
 * GET /me/app-state            every saved key for the signed-in user  → {key: value}
 * PUT /me/app-state            {set: {key: value}, del: [key]}
 * POST /me/events             practice rounds, quiz attempts, lesson steps, send-home (TeachingRecorder)
 * PUT /me/kids                 the teacher's children list from the engine → students, class sections,
 *                              guardians and the family (student) login for each parent mobile
 */
class AppState extends BaseApi
{
    private const KEY = '/^alfa[\w\-]{1,110}$/';
    private const MAX_VALUE = 2_000_000; // bytes per key
    private const MAX_KEYS  = 400;

    public function index()
    {
        return $this->handle(function () {
            $rows = db_connect()->table('user_app_state')->select('state_key, state_value')
                ->where('user_id', $this->user()['id'])->get()->getResultArray();

            return $this->ok((object) array_column($rows, 'state_value', 'state_key'));
        });
    }

    public function update()
    {
        return $this->handle(function () {
            $b   = $this->body();
            $set = is_array($b['set'] ?? null) ? $b['set'] : [];
            $del = is_array($b['del'] ?? null) ? $b['del'] : [];
            if (count($set) + count($del) > self::MAX_KEYS) {
                throw new ApiException('VALIDATION', 'Too many keys in one save', 422);
            }
            $uid = (int) $this->user()['id'];
            $db  = db_connect();
            $now = date('Y-m-d H:i:s');
            $db->transStart();
            foreach ($set as $k => $v) {
                if (! preg_match(self::KEY, (string) $k) || ! is_string($v) || strlen($v) > self::MAX_VALUE) {
                    continue;
                }
                $db->query('INSERT INTO user_app_state (user_id, state_key, state_value, updated_at) VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE state_value = VALUES(state_value), updated_at = VALUES(updated_at)', [$uid, $k, $v, $now]);
            }
            $del = array_values(array_filter($del, fn ($k) => is_string($k) && preg_match(self::KEY, $k)));
            if ($del) {
                $db->table('user_app_state')->where('user_id', $uid)->whereIn('state_key', $del)->delete();
            }
            $this->markActive();
            $db->transComplete();
            // after the save is committed: mirror it into the learning tables (levels, game levels, attendance)
            $saved = array_filter($set, fn ($v, $k) => is_string($v) && preg_match(self::KEY, (string) $k), ARRAY_FILTER_USE_BOTH);
            try {
                (new TeachingRecorder($this->user(), $db))->project($saved);
            } catch (\Throwable $e) {
                // the save itself must never fail because of the reporting copy
                log_message('error', '[app-state projection] {msg}', ['msg' => $e->getMessage()]);
            }

            return $this->ok(['saved' => count($set), 'deleted' => count($del)]);
        });
    }

    /** POST /me/events {events: [{type: practice|quiz|lesson|send, uuid, …}]} */
    public function events()
    {
        return $this->handle(function () {
            $events = $this->body()['events'] ?? null;
            if (! is_array($events)) {
                throw new ApiException('VALIDATION', 'events must be a list', 422);
            }
            $db = db_connect();
            $db->transStart();
            $out = (new TeachingRecorder($this->user(), $db))->record($events);
            $this->markActive();
            $db->transComplete();

            return $this->ok($out);
        });
    }

    /** GET /me/kids — the children this teacher added, as the engine needs them */
    public function kidsList()
    {
        return $this->handle(function () {
            $me   = $this->user();
            $rows = db_connect()->table('students s')
                ->select('s.uuid AS uid, s.name, s.name_local AS name_en, cs.grade AS cls, cs.section AS sec, g.mobile')
                ->join('class_sections cs', 'cs.id = s.class_section_id')
                ->join('guardians g', 'g.id = s.guardian_id', 'left')
                ->where(['s.created_by' => $me['id'], 's.deleted_at' => null])
                ->orderBy('s.id', 'DESC')->get()->getResultArray();
            foreach ($rows as &$r) {
                $r['cls'] = (int) $r['cls'];
            }

            return $this->ok($rows);
        });
    }

    /** PUT /me/kids {kids: [{uid, name, name_en, cls, sec, area, mobile}]} */
    public function kids()
    {
        return $this->handle(function () {
            $me = $this->user();
            if (! in_array($me['role'], [Roles::TEACHER, Roles::PRINCIPAL], true) || empty($me['school_id'])) {
                throw new ApiException('FORBIDDEN', 'Only teachers and principals of a school can save children', 403);
            }
            $kids = $this->body()['kids'] ?? null;
            if (! is_array($kids) || count($kids) > 500) {
                throw new ApiException('VALIDATION', 'kids must be a list (max 500)', 422);
            }
            $db     = db_connect();
            $school = $db->table('schools')->select('id, state_id, district_id, block_id, cluster_id')->where('id', $me['school_id'])->get()->getRowArray();
            $year   = $db->table('academic_years')->select('id')->where('is_current', 1)->get()->getRowArray()
                ?? throw new ApiException('SERVER_CONFIG', 'No current academic year. Ask the administrator to set one.', 500);
            $now    = date('Y-m-d H:i:s');
            $pw     = AuthService::hash(config(Alfa::class)->defaultPassword);
            $seen   = [];
            $created = [];
            $skipped = [];

            $db->transStart();
            foreach ($kids as $k) {
                $uid   = substr(preg_replace('/[^\w\-]/', '', (string) ($k['uid'] ?? '')), 0, 36);
                $name  = trim((string) ($k['name'] ?? ''));
                $grade = (int) ($k['cls'] ?? 0);
                $sec   = strtoupper(substr((string) ($k['sec'] ?? 'A'), 0, 1));
                if ($uid === '' || $name === '' || $grade < 1 || $grade > 5 || ! in_array($sec, ['A', 'B', 'C', 'D'], true)) {
                    $skipped[] = $uid ?: $name;

                    continue;
                }
                $seen[] = $uid;

                $cs = $db->table('class_sections')->select('id')->where(['school_id' => $school['id'], 'academic_year_id' => $year['id'], 'grade' => $grade, 'section' => $sec])->get()->getRowArray();
                if (! $cs) {
                    $db->table('class_sections')->insert(['school_id' => $school['id'], 'academic_year_id' => $year['id'], 'grade' => $grade, 'section' => $sec]);
                    $csId = (int) $db->insertID();
                } else {
                    $csId = (int) $cs['id'];
                }

                $guardianId = null;
                $mobile     = AuthService::normaliseMobile((string) ($k['mobile'] ?? ''));
                if (preg_match('/^[6-9]\d{9}$/', $mobile)) {
                    $g = $db->table('guardians')->select('id')->where('mobile', $mobile)->get()->getRowArray();
                    if ($g) {
                        $guardianId = (int) $g['id'];
                    } else {
                        // consent default (decision #16): recorded when the teacher adds the parent's number
                        $db->table('guardians')->insert(['mobile' => $mobile, 'consent_at' => $now, 'consent_by' => $me['id'], 'created_at' => $now]);
                        $guardianId = (int) $db->insertID();
                    }
                    $u = $db->table('users')->select('id, role, guardian_id')->where('mobile', $mobile)->get()->getRowArray();
                    if (! $u) {
                        $db->table('users')->insert([
                            'uuid' => $this->uuid(), 'role' => Roles::STUDENT, 'name' => $name . ' (family)', 'mobile' => $mobile,
                            'password_hash' => $pw, 'state_id' => $school['state_id'], 'district_id' => $school['district_id'],
                            'block_id' => $school['block_id'], 'cluster_id' => $school['cluster_id'], 'school_id' => $school['id'],
                            'guardian_id' => $guardianId, 'created_by' => $me['id'], 'created_at' => $now,
                        ]);
                        $created[] = $mobile;
                    } elseif ($u['role'] === Roles::STUDENT && ! $u['guardian_id']) {
                        $db->table('users')->where('id', $u['id'])->update(['guardian_id' => $guardianId]);
                    }
                }

                $row = [
                    'school_id' => $school['id'], 'class_section_id' => $csId, 'guardian_id' => $guardianId,
                    'name' => mb_substr($name, 0, 160), 'name_local' => mb_substr(trim((string) ($k['name_en'] ?? '')), 0, 160) ?: null,
                    'status' => 'active', 'deleted_at' => null, 'updated_at' => $now,
                ];
                $ex = $db->table('students')->select('id')->where('uuid', $uid)->get()->getRowArray();
                if ($ex) {
                    $db->table('students')->where('id', $ex['id'])->update($row);
                } else {
                    $db->table('students')->insert($row + ['uuid' => $uid, 'created_by' => $me['id'], 'created_at' => $now]);
                }
            }
            // children this teacher added earlier and has now removed
            $q = $db->table('students')->where(['created_by' => $me['id'], 'school_id' => $school['id'], 'deleted_at' => null]);
            if ($seen) {
                $q->whereNotIn('uuid', $seen);
            }
            $removed = $q->update(['deleted_at' => $now, 'status' => 'left']) ? $db->affectedRows() : 0;
            $this->markActive();
            $db->transComplete();

            return $this->ok(['saved' => count($seen), 'removed' => $removed, 'family_logins_created' => $created, 'skipped' => $skipped]);
        });
    }

    /** Teacher attendance comes from activity (prototype 2.8): any save today marks the day. */
    private function markActive(): void
    {
        $me = $this->user();
        if (! in_array($me['role'], [Roles::TEACHER, Roles::PRINCIPAL], true)) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        db_connect()->query('INSERT INTO teacher_activity_days (teacher_id, activity_date, first_at, last_at, actions) VALUES (?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE last_at = VALUES(last_at), actions = LEAST(actions + 1, 65000)', [$me['id'], date('Y-m-d'), $now, $now]);
    }

    private function uuid(): string
    {
        $b    = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
