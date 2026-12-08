<?php

declare(strict_types=1);

namespace Tests\Integration;

use AreskiPeniche\InterShield\Database\Migrations\CreateUserMetadata;
use AreskiPeniche\InterShield\Entities\AuditableUser;
use AreskiPeniche\InterShield\Models\AuditableUserModel;
use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class ShieldAuditIntegrationTest extends CIUnitTestCase
{
    private ?string $originalAuthDBGroup = null;
    private ?string $originalSettingsDBGroup = null;
    private ?string $originalAuditSearchDBGroup = null;
    private array $originalAuditEvents = [];
    private array $originalEnabledActions = [];
    private mixed $originalActorResolver = null;

    protected function setUp(): void
    {
        parent::setUp();

        $auth = config('Auth');
        $settings = config('Settings');
        $audit = config('AuditLog');
        $this->originalAuthDBGroup = $auth->DBGroup;
        $this->originalSettingsDBGroup = $settings->database['group'] ?? null;
        $this->originalAuditSearchDBGroup = $audit->searchDatabaseGroup;
        $this->originalAuditEvents = $audit->shieldAuditEvents;
        $this->originalEnabledActions = $audit->enabledActions;
        $this->originalActorResolver = $audit->actorResolver;

        $auth->DBGroup = 'tests';
        $settings->database['group'] = 'tests';
        $audit->searchDatabaseGroup = 'tests';
        $audit->shieldAuditEvents = ['groupChanges', 'permissionChanges'];
        $audit->enabledActions = [
            'create', 'read', 'update', 'delete',
            'shield.group_changes', 'shield.permission_changes',
            'intershield.group_saved', 'intershield.group_deleted',
            'intershield.permission_saved', 'intershield.permission_deleted',
        ];
        $audit->actorResolver = static fn (): array => [
            'id' => 991,
            'access_level' => 'admin',
            'roles' => ['integration-test'],
        ];

        $this->dropTables();
        $this->createSchemas();
        Services::resetSingle('settings');
        Services::resetSingle('auditLog');
        Factories::reset('models');
    }

    protected function tearDown(): void
    {
        $this->dropTables();

        config('Auth')->DBGroup = $this->originalAuthDBGroup;
        config('Settings')->database['group'] = $this->originalSettingsDBGroup;
        config('AuditLog')->searchDatabaseGroup = $this->originalAuditSearchDBGroup;
        config('AuditLog')->shieldAuditEvents = $this->originalAuditEvents;
        config('AuditLog')->enabledActions = $this->originalEnabledActions;
        config('AuditLog')->actorResolver = $this->originalActorResolver;

        Services::resetSingle('settings');
        Services::resetSingle('auditLog');
        Factories::reset('models');

        parent::tearDown();
    }

    public function testShieldUserWritesAndMembershipChangesAreAuditedWithoutSecretsOrReadNoise(): void
    {
        $db = db_connect('tests');
        $model = new AuditableUserModel();

        $user = new User(['username' => 'shield-audit-integration']);
        $user->setEmail('shield-audit-integration@example.test');
        $user->setPassword('Strong-integration-password-123');

        self::assertTrue($model->save($user), implode('; ', $model->errors()));
        $userId = $model->getInsertID();
        self::assertGreaterThan(0, $userId);

        $auditTable = config('AuditLog')->tableName;
        $countAfterCreate = $db->table($auditTable)->countAllResults();
        self::assertGreaterThan(0, $countAfterCreate);

        $savedUser = $model->withGroups()->withPermissions()->find($userId);
        self::assertInstanceOf(AuditableUser::class, $savedUser);
        self::assertSame($countAfterCreate, $db->table($auditTable)->countAllResults(), 'Provider reads must not recursively create read-audit records.');

        $savedUser->addGroup('user');
        $savedUser->addPermission('beta.access');

        service('settings')->setMany([
            'AuthGroups.groups' => ['user' => ['title' => 'User', 'description' => '']],
            'AuthGroups.permissions' => [],
            'AuthGroups.matrix' => ['user' => []],
        ]);
        $accessManager = new \AreskiPeniche\InterShield\Services\ShieldAccessManager();
        $groupResult = $accessManager->saveGroup(['alias' => 'audited', 'title' => 'Audited', 'matrix' => []]);
        self::assertTrue($groupResult['success']);
        self::assertTrue($accessManager->savePermission(['permission' => 'audit.demo', 'description' => 'Audit demo'])['success']);
        self::assertTrue($accessManager->deletePermission('audit.demo')['success']);
        self::assertTrue($accessManager->deleteGroup('audited')['success']);

        $entries = $db->table($auditTable)->orderBy('id')->get()->getResultArray();
        $actions = array_column($entries, 'action');
        self::assertContains('create', $actions);
        self::assertContains('shield.group_changes', $actions);
        self::assertContains('shield.permission_changes', $actions);
        self::assertContains('intershield.group_saved', $actions);
        self::assertContains('intershield.group_deleted', $actions);
        self::assertContains('intershield.permission_saved', $actions);
        self::assertContains('intershield.permission_deleted', $actions);
        $groupAudit = current(array_filter($entries, static fn (array $entry): bool => $entry['action'] === 'intershield.group_saved'));
        self::assertIsArray($groupAudit);
        self::assertSame('audited', json_decode($groupAudit['context'] ?? '{}', true)['subject_key'] ?? null);

        $createEntry = current(array_filter($entries, static fn (array $entry): bool => $entry['action'] === 'create'));
        self::assertIsArray($createEntry);
        self::assertSame('users', $createEntry['table_name']);
        self::assertSame('991', $createEntry['actor_id']);
        self::assertStringNotContainsString('Strong-integration-password-123', $createEntry['new_values'] ?? '');
        self::assertStringNotContainsString('password', strtolower($createEntry['new_values'] ?? ''));
    }

    private function createSchemas(): void
    {
        require_once ROOTPATH . 'vendor/codeigniter4/shield/src/Database/Migrations/2020-12-28-223112_create_auth_tables.php';
        require_once ROOTPATH . 'vendor/codeigniter4/settings/src/Database/Migrations/2021-07-04-041948_CreateSettingsTable.php';
        require_once ROOTPATH . 'vendor/codeigniter4/settings/src/Database/Migrations/2021-11-14-143905_AddContextColumn.php';
        require_once ROOTPATH . 'vendor/areskipeniche/ci4-auditlog/src/Database/Migrations/2026-12-07-000001_CreateAuditLogs.php';
        require_once ROOTPATH . 'src/Database/Migrations/2026-12-07-000001_CreateUserMetadata.php';

        $forge = Database::forge(db_connect('tests'));
        (new \CodeIgniter\Shield\Database\Migrations\CreateAuthTables($forge))->up();
        (new \CodeIgniter\Settings\Database\Migrations\CreateSettingsTable($forge))->up();
        (new \CodeIgniter\Settings\Database\Migrations\AddContextColumn($forge))->up();
        (new \AuditLog\Database\Migrations\CreateAuditLogs($forge))->up();
        (new CreateUserMetadata($forge))->up();
    }

    private function dropTables(): void
    {
        $forge = Database::forge(db_connect('tests'));
        foreach ([
            'user_metadata',
            config('AuditLog')->tableName,
            config('Settings')->database['table'],
            ...array_values(config('Auth')->tables),
        ] as $table) {
            $forge->dropTable($table, true);
        }
    }
}
