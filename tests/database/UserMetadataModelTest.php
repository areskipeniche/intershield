<?php

declare(strict_types=1);

namespace Tests\Database;

use AreskiPeniche\InterShield\Models\UserMetadataModel;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class UserMetadataModelTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $forge = Database::forge(db_connect('tests'));
        $forge->dropTable('user_metadata', true);
        $forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'INT', 'unsigned' => true],
            'meta_key' => ['type' => 'VARCHAR', 'constraint' => 100],
            'meta_value' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addKey(['user_id', 'meta_key'], false, true);
        $forge->createTable('user_metadata');
    }

    protected function tearDown(): void
    {
        Database::forge(db_connect('tests'))->dropTable('user_metadata', true);
        parent::tearDown();
    }

    public function testSyncCreatesAndUpdatesMetadata(): void
    {
        $model = model(UserMetadataModel::class);
        $model->syncFor(7, ['department' => 'Finance']);
        $model->syncFor(7, ['department' => 'Operations', 'office' => 'Rio']);

        self::assertSame(
            ['department' => 'Operations', 'office' => 'Rio'],
            $model->valuesFor(7),
        );
    }

    public function testDeleteRemovesOnlySelectedUserKeys(): void
    {
        $model = model(UserMetadataModel::class);
        $model->syncFor(7, ['department' => 'Finance', 'office' => 'Rio']);
        $model->syncFor(8, ['department' => 'Engineering']);
        $model->deleteFor(7, ['department']);

        self::assertSame(['office' => 'Rio'], $model->valuesFor(7));
        self::assertSame(['department' => 'Engineering'], $model->valuesFor(8));
    }

    public function testSyncSkipsInvalidKeysAndStoresNonscalarValuesAsNull(): void
    {
        $model = model(UserMetadataModel::class);
        $model->syncFor(7, [
            'valid.key' => ['not', 'scalar'],
            '7invalid' => 'ignored',
            'also invalid!' => 'ignored',
        ]);

        self::assertSame(['valid.key' => null], $model->valuesFor(7));
    }

    public function testDeleteIgnoresAnEmptyOrInvalidKeyList(): void
    {
        $model = model(UserMetadataModel::class);
        $model->syncFor(7, ['department' => 'Finance']);
        $model->deleteFor(7, []);
        $model->deleteFor(7, ['invalid key']);

        self::assertSame(['department' => 'Finance'], $model->valuesFor(7));
    }
}
