<?php

namespace App\Controllers\Api\V1\ContentAdmin;

use App\Controllers\Api\MasterController;
use App\Libraries\ApiException;
use App\Services\ContentBuilder;

/**
 * Base for the content tables the super admin edits (books, levels, page notes, games, quizzes,
 * ALfA House, lines). Every write refreshes the content the teaching engine loads (GET /content).
 * Resources that the engine cannot grow (books, levels, games, house parts, lines) are edit-only.
 */
abstract class ContentMaster extends MasterController
{
    protected bool $canCreate = true;
    protected bool $canDelete = true;
    protected string $order   = 't.id ASC';

    public function create()
    {
        if (! $this->canCreate) {
            return $this->error(new ApiException('NOT_ALLOWED', 'New entries of this kind cannot be added here; edit the existing ones', 405));
        }
        $r = parent::create();
        ContentBuilder::forget();

        return $r;
    }

    public function update($id = null)
    {
        $r = parent::update($id);
        ContentBuilder::forget();

        return $r;
    }

    public function delete($id = null)
    {
        if (! $this->canDelete) {
            return $this->error(new ApiException('NOT_ALLOWED', 'Entries of this kind cannot be deleted', 405));
        }
        $r = parent::delete($id);
        ContentBuilder::forget();

        return $r;
    }
}
