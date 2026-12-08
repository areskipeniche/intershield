<?php

declare(strict_types=1);

namespace Tests\Database;

use AreskiPeniche\InterShield\Database\Migrations\CreateUserMetadata;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class CreateUserMetadataMigrationTest extends CIUnitTestCase
{
    public function testMigrationCreatesSingleAutoIncrementPrimaryKeyAndUniqueUserKeyIndex(): void
    {
        require_once ROOTPATH . 'src/Database/Migrations/2026-12-07-000001_CreateUserMetadata.php';
        $db = db_connect('tests');
        $forge = Database::forge($db);
        $forge->dropTable('user_metadata', true);
        $forge->dropTable('users', true);
        $forge->addField(['id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true]]);
        $forge->addKey('id', true);
        $forge->createTable('users');

        (new CreateUserMetadata($forge))->up();

        self::assertTrue($db->tableExists('user_metadata'));
        $fields = $db->getFieldData('user_metadata');
        self::assertCount(6, $fields);
        self::assertSame('id', $fields[0]->name);
        $db->table('users')->insert(['id' => 1]);
        $userId = $db->insertID();
        $db->table('user_metadata')->insert(['user_id' => $userId, 'meta_key' => 'department', 'meta_value' => 'Finance']);
        $firstId = $db->insertID();
        self::assertGreaterThan(0, $firstId, 'The metadata primary key must auto-increment.');
        $db->table('user_metadata')->insert(['user_id' => $userId, 'meta_key' => 'office', 'meta_value' => 'Rio']);
        self::assertGreaterThan($firstId, $db->insertID(), 'Metadata rows must receive distinct generated IDs.');
        try {
            $db->table('user_metadata')->insert(['user_id' => $userId, 'meta_key' => 'department', 'meta_value' => 'Operations']);
            self::fail('A duplicate user/key pair must be rejected by the unique index.');
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException) {
            self::assertTrue(true);
        }

        (new CreateUserMetadata($forge))->down();
        $forge->dropTable('users', true);
    }
}
