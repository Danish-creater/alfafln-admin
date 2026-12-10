<?php

namespace App\Database\Migrations;

use App\Services\ContentImporter;
use CodeIgniter\Database\Migration;

/**
 * v0.4.0 — the teaching content (books, levels, page notes, games, quizzes, ALfA House, spoken
 * lines) moves into the database, so the admin can edit it. Loads app/Database/Content/content_v1.json
 * the first time; later runs of `php spark content:import --force` refresh it from the file.
 */
class LoadContent extends Migration
{
    public function up(): void
    {
        if ($this->db->table('books')->countAllResults() === 0) {
            (new ContentImporter($this->db))->import(ContentImporter::defaultFile());
        }
    }

    public function down(): void
    {
        // content stays: practice, quiz and lesson records point to it
    }
}
