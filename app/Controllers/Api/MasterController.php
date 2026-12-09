<?php

namespace App\Controllers\Api;

use App\Libraries\ApiException;
use App\Libraries\AuthContext;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * Generic CRUD for master tables (state, district, block, cluster, school, programme…).
 * Subclasses describe their table; reading is limited to the signed-in user's part of the
 * hierarchy, writing is limited by the route filter (superadmin).
 *
 * GET    /masters/{res}            list (?q=, ?page=, ?per_page=, filters, ?active=1|0)
 * GET    /masters/{res}/{id}       one
 * POST   /masters/{res}            create
 * PUT    /masters/{res}/{id}       update (partial allowed)
 * DELETE /masters/{res}/{id}       deactivate; ?hard=1 deletes if nothing uses it
 */
abstract class MasterController extends BaseApi
{
    /** Table name; the list query aliases it as `t`. */
    protected string $table;

    /** Fields a client may write. */
    protected array $writable = [];

    /** CI validation rules for create (update runs them on the fields sent only). */
    protected array $rules = [];

    /** Columns matched by ?q= */
    protected array $search = ['t.name'];

    /** ?param=value filters: param => SQL column */
    protected array $filters = [];

    /** Hierarchy level => SQL expression for that level on this resource (drives scoping). */
    protected array $scope = [];

    protected string $order = 't.name ASC';

    /** Add joins and the select list. */
    abstract protected function select(BaseBuilder $b): BaseBuilder;

    /** Adjust data before insert/update (e.g. resolve the hierarchy). */
    protected function prepare(array $data, ?array $existing): array
    {
        return $data;
    }

    protected function present(array $row): array
    {
        foreach ($row as $k => $v) {
            if ($v !== null && ($k === 'id' || str_ends_with($k, '_id') || str_ends_with($k, '_count') || $k === 'is_active')) {
                $row[$k] = (int) $v;
            }
        }

        return $row;
    }

    protected function base(): BaseBuilder
    {
        $b = $this->select(db_connect()->table($this->table . ' t'));
        foreach (AuthContext::chain() as $level => $id) {
            if (isset($this->scope[$level])) {
                $b->where($this->scope[$level], $id);
            }
        }

        return $b;
    }

    public function index()
    {
        return $this->handle(function () {
            [$page, $per, $offset] = $this->paging();
            $b                     = $this->base();
            if (($q = trim((string) $this->request->getGet('q'))) !== '') {
                $b->groupStart();
                foreach ($this->search as $i => $col) {
                    $i === 0 ? $b->like($col, $q) : $b->orLike($col, $q);
                }
                $b->groupEnd();
            }
            foreach ($this->filters as $param => $col) {
                $v = $this->request->getGet($param);
                if ($v !== null && $v !== '') {
                    $v === 'null' ? $b->where($col, null) : $b->where($col, $v);
                }
            }
            $active = $this->request->getGet('active');
            if ($active === '1' || $active === '0') {
                $b->where('t.is_active', (int) $active);
            }
            $total = $b->countAllResults(false);
            $rows  = $b->orderBy($this->order, '', false)->limit($per, $offset)->get()->getResultArray();

            return $this->ok(array_map([$this, 'present'], $rows), ['page' => $page, 'per_page' => $per, 'total' => $total]);
        });
    }

    public function show($id = null)
    {
        return $this->handle(fn () => $this->ok($this->present($this->find((int) $id))));
    }

    public function create()
    {
        return $this->handle(function () {
            $data = array_intersect_key($this->body(), array_flip($this->writable));
            $this->check($data, $this->rules);
            $data = $this->prepare($this->clean($data), null);
            $now  = date('Y-m-d H:i:s');
            if ($this->hasColumn('created_at')) {
                $data['created_at'] = $now;
            }
            $db = db_connect();
            $this->guardUnique(fn () => $db->table($this->table)->insert($data));

            return $this->created($this->present($this->find((int) $db->insertID())));
        });
    }

    public function update($id = null)
    {
        return $this->handle(function () use ($id) {
            $existing = $this->find((int) $id);
            $data     = array_intersect_key($this->body(), array_flip($this->writable));
            if (! $data) {
                throw new ApiException('VALIDATION', 'Nothing to update', 422);
            }
            $rules = array_intersect_key($this->rules, $data);
            $rules = array_map(static fn ($r) => str_replace('{id}', (string) (int) $id, $r), $rules);
            $this->check($data, $rules);
            $data = $this->prepare($this->clean($data), $existing);
            if ($this->hasColumn('updated_at')) {
                $data['updated_at'] = date('Y-m-d H:i:s');
            }
            $this->guardUnique(fn () => db_connect()->table($this->table)->where('id', (int) $id)->update($data));

            return $this->ok($this->present($this->find((int) $id)));
        });
    }

    public function delete($id = null)
    {
        return $this->handle(function () use ($id) {
            $this->find((int) $id);
            $db = db_connect();
            if ($this->request->getGet('hard') === '1' || ! $this->hasColumn('is_active')) {
                try {
                    $db->table($this->table)->where('id', (int) $id)->delete();
                } catch (DatabaseException) {
                    throw new ApiException('IN_USE', 'This record is in use and can only be deactivated', 409);
                }
                if ($db->error()['code']) {
                    throw new ApiException('IN_USE', 'This record is in use and can only be deactivated', 409);
                }

                return $this->ok(['deleted' => true]);
            }
            $db->table($this->table)->where('id', (int) $id)->update(['is_active' => 0] + ($this->hasColumn('updated_at') ? ['updated_at' => date('Y-m-d H:i:s')] : []));

            return $this->ok($this->present($this->find((int) $id)));
        });
    }

    protected function find(int $id): array
    {
        $row = $this->base()->where('t.id', $id)->get()->getRowArray();
        if (! $row) {
            throw new ApiException('NOT_FOUND', 'Not found', 404);
        }

        return $row;
    }

    /** Trim strings, turn '' into NULL. */
    protected function clean(array $d): array
    {
        foreach ($d as $k => $v) {
            if (is_string($v)) {
                $v     = trim($v);
                $d[$k] = $v === '' ? null : $v;
            }
            if (is_bool($v)) {
                $d[$k] = (int) $v;
            }
        }

        return $d;
    }

    protected function hasColumn(string $col): bool
    {
        static $cache = [];

        return $cache[$this->table][$col] ??= db_connect()->fieldExists($col, $this->table);
    }

    private function guardUnique(callable $write): void
    {
        $db = db_connect();
        try {
            $write();
        } catch (DatabaseException $e) {
            $this->throwDbError($e->getCode(), $e->getMessage());
        }
        if (($err = $db->error())['code']) {
            $this->throwDbError($err['code'], $err['message']);
        }
    }

    private function throwDbError(int $code, string $message): void
    {
        if ($code === 1062) {
            throw new ApiException('DUPLICATE', 'A record with the same name or code already exists here', 409);
        }
        if ($code === 1452) {
            throw new ApiException('BAD_PARENT', 'The parent record does not exist', 422);
        }

        throw new ApiException('DB_ERROR', ENVIRONMENT === 'production' ? 'Could not save' : $message, 500);
    }
}
