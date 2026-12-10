<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/**
 * Creates the whole v0.2.0 schema from the frozen snapshot app/Database/Schema/schema_v0.2.0.sql
 * (a copy of docs/database/schema.sql at that version). Later schema changes are normal,
 * incremental migrations; docs/database/schema.sql is updated with each of them.
 */
class InitialSchema extends Migration
{
    private const SNAPSHOT = APPPATH . 'Database/Schema/schema_v0.2.0.sql';

    public function up(): void
    {
        $sql = file_get_contents(self::SNAPSHOT);
        if ($sql === false) {
            throw new RuntimeException('Schema snapshot missing: ' . self::SNAPSHOT);
        }

        // TiDB (MySQL-compatible, used for the free hosted pilot) has no FULLTEXT indexes; nothing
        // queries the one on school names, so it is left out there.
        $version = (string) ($this->db->query('SELECT VERSION() AS v')->getRowArray()['v'] ?? '');
        if (stripos($version, 'tidb') !== false) {
            $sql = (string) preg_replace('/^\s*FULLTEXT KEY[^\n]*\n/mi', '', $sql);
        }

        foreach ($this->statements($sql) as $statement) {
            $this->db->query($statement);
        }
    }

    public function down(): void
    {
        $this->db->query('SET FOREIGN_KEY_CHECKS = 0');
        preg_match_all('/CREATE TABLE\s+(\w+)/i', (string) file_get_contents(self::SNAPSHOT), $m);
        foreach (array_reverse($m[1]) as $table) {
            $this->db->query('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->db->query('SET FOREIGN_KEY_CHECKS = 1');
    }

    /** Split on semicolons that end a statement, after removing -- comments. */
    private function statements(string $sql): array
    {
        // Windows checkouts (core.autocrlf) give CRLF line endings: normalise them so ";\n" still splits.
        $sql = str_replace("\r\n", "\n", $sql);
        $lines = array_map(static fn (string $l) => preg_replace('/--.*$/', '', $l), explode("\n", $sql));

        return array_values(array_filter(
            array_map('trim', preg_split('/;[ \t]*\n/', implode("\n", $lines) . "\n")),
            static fn (string $s) => $s !== ''
        ));
    }
}
