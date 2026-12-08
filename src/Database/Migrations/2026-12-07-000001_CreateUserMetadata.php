<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateUserMetadata extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'    => ['type' => 'INT', 'unsigned' => true],
            'meta_key'   => ['type' => 'VARCHAR', 'constraint' => 100],
            'meta_value' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        // The auto-increment id is the only primary key. Keep this composite
        // key unique so each user can have one value per metadata key.
        $this->forge->addKey(['user_id', 'meta_key'], false, true);
        $usersTable = config('Auth')->tables['users'] ?? 'users';
        $this->forge->addForeignKey('user_id', $usersTable, 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('user_metadata', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('user_metadata', true);
    }
}
