<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * v0.3.0 — storage for the teaching engine (the ALfA prototype run inside the app).
 * One row per user per prototype storage key (alfa26_prof, alfa26_lv, notes, bookmarks, quiz progress …).
 */
class UserAppState extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE user_app_state (
            user_id    BIGINT UNSIGNED NOT NULL,
            state_key  VARCHAR(120) NOT NULL,
            state_value MEDIUMTEXT NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, state_key),
            FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(): void
    {
        $this->forge->dropTable('user_app_state', true);
    }
}
