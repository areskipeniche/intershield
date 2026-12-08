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
        $tableName = $db->getPrefix() . 'user_metadata';
        $definition = $db->query('SELECT sql FROM sqlite_master WHERE type = ? AND name = ?', ['table', $tableName])->getRow()->sql;
        self::assertMatchesRegularExpression('/id[^,]*PRIMARY KEY[^,]*AUTOINCREMENT/i', $definition);

        $indexes = $db->query('SELECT sql FROM sqlite_master WHERE type = ? AND tbl_name = ?', ['index', $tableName])->getResultArray();
        self::assertNotEmpty(array_filter(
            $indexes,
            static fn (array $index): bool => preg_match('/CREATE UNIQUE INDEX .*user_id.*meta_key/i', (string) $index['sql']) === 1,
        ));

        (new CreateUserMetadata($forge))->down();
        $forge->dropTable('users', true);
    }
}
