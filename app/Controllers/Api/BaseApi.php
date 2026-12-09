<?php

namespace App\Controllers\Api;

use App\Libraries\ApiException;
use App\Libraries\AuthContext;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Every API controller extends this. Responses use one envelope:
 *   success: {"data": ..., "meta": {...}, "error": null}
 *   failure: {"data": null, "error": {"code", "message", "fields"}}
 */
abstract class BaseApi extends Controller
{
    protected function ok($data, array $meta = [], int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['data' => $data, 'meta' => (object) $meta, 'error' => null]);
    }

    protected function created($data): ResponseInterface
    {
        return $this->ok($data, [], 201);
    }

    protected function error(ApiException $e): ResponseInterface
    {
        return $this->response->setStatusCode($e->status)->setJSON(['data' => null, 'error' => [
            'code'    => $e->errorCode,
            'message' => $e->getMessage(),
            'fields'  => (object) $e->fields,
        ]]);
    }

    /** Run an action and turn ApiExceptions (and unexpected errors) into the error envelope. */
    protected function handle(callable $fn): ResponseInterface
    {
        try {
            return $fn();
        } catch (ApiException $e) {
            return $this->error($e);
        } catch (Throwable $e) {
            log_message('error', '[api] {msg} at {file}:{line}', ['msg' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
            $msg = ENVIRONMENT === 'production' ? 'Something went wrong. Please try again.' : $e->getMessage();

            return $this->error(new ApiException('SERVER_ERROR', $msg, 500));
        }
    }

    /** JSON body as an array (also accepts form posts). */
    protected function body(): array
    {
        $json = $this->request->getJSON(true);

        return is_array($json) ? $json : (array) $this->request->getPost();
    }

    protected function user(): array
    {
        return AuthContext::user() ?? throw new ApiException('UNAUTHENTICATED', 'Please sign in', 401);
    }

    /** Validate $data with CI rules; throws a 422 with per-field messages. */
    protected function check(array $data, array $rules): void
    {
        if (! $rules) {
            return;
        }
        $v = service('validation');
        $v->reset()->setRules($rules);
        if (! $v->run($data)) {
            throw new ApiException('VALIDATION', 'Please correct the highlighted fields', 422, $v->getErrors());
        }
    }

    /** page / per_page from the query string. */
    protected function paging(int $default = 25, int $max = 100): array
    {
        $per  = max(1, min($max, (int) ($this->request->getGet('per_page') ?? $default)));
        $page = max(1, (int) ($this->request->getGet('page') ?? 1));

        return [$page, $per, ($page - 1) * $per];
    }
}
