<?php

namespace App\Commands;

use App\Services\ContentImporter;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark content:import [file.json] [--force]
 *
 * Loads the teaching content into the database (the migration does this once on a new database).
 * With --force it also runs when content is already there: texts edited in the admin are then
 * replaced by the file's, so use it only to refresh from a new export.
 */
class ImportContent extends BaseCommand
{
    protected $group       = 'ALfA';
    protected $name        = 'content:import';
    protected $description = 'Load books, page notes, games, quizzes, ALfA House and lines from the content JSON.';
    protected $usage       = 'content:import [file.json] [--force]';

    public function run(array $params)
    {
        $file = $params[0] ?? ContentImporter::defaultFile();
        if (! is_file($file) && is_file(ROOTPATH . $file)) {
            $file = ROOTPATH . $file;
        }
        $has = db_connect()->table('books')->countAllResults() > 0;
        if ($has && ! CLI::getOption('force')) {
            CLI::write('Content is already loaded. Add --force to overwrite it from the file (admin edits will be replaced).', 'yellow');

            return EXIT_ERROR;
        }
        $counts = (new ContentImporter())->import($file);
        foreach ($counts as $t => $n) {
            CLI::write(str_pad($t, 24) . $n);
        }
        CLI::write('Content loaded.', 'green');

        return EXIT_SUCCESS;
    }
}
