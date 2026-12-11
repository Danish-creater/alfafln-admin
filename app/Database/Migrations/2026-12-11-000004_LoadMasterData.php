<?php

namespace App\Database\Migrations;

use App\Services\MasterData;
use CodeIgniter\Database\Migration;

/**
 * v0.4.13 — loads the ALfA integrated master database (36,649 schools, 39,176 teacher/principal logins,
 * switched off) when the CSVs are available: env MASTER_DATA_DIR, MASTER_SCHOOLS_CSV_URL /
 * MASTER_TEACHERS_CSV_URL, or writable/imports/. The files hold names and mobiles, so they are not in git.
 * If none are found this does nothing; run `php spark master:import <folder>` later (it is re-runnable).
 * No table changes: schools.udise_code (VARCHAR 20) already holds a UDISE or a temporary "S-…" code.
 */
class LoadMasterData extends Migration
{
    public function up(): void
    {
        if (ENVIRONMENT === 'testing') {
            return;
        }
        MasterData::load($this->db, null, static function (string $m): void {
            if (is_cli()) {
                echo "   master data: {$m}\n";
            }
        });
    }

    public function down(): void
    {
        // data stays: accounts and schools may already have teaching records
    }
}
