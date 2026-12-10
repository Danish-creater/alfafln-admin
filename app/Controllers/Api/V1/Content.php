<?php

namespace App\Controllers\Api\V1;

use App\Controllers\Api\BaseApi;
use App\Services\ContentBuilder;

/**
 * GET /content — the teaching content as the engine keeps it (books, notes, games, quizzes,
 * ALfA House, lines), built from the content tables the admin edits. Sends an ETag; a client
 * that already has this version gets 304.
 */
class Content extends BaseApi
{
    public function index()
    {
        return $this->handle(function () {
            $c = ContentBuilder::get();
            if (trim((string) $this->request->getHeaderLine('If-None-Match')) === $c['etag']) {
                return $this->response->setStatusCode(304)->setHeader('ETag', $c['etag']);
            }

            return $this->ok($c['data'])->setHeader('ETag', $c['etag'])->setHeader('Cache-Control', 'private, no-cache');
        });
    }
}
