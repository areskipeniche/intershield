<?php

declare(strict_types=1);

namespace Tests\Integration;

use AreskiPeniche\InterShield\Database\Migrations\CreateUserMetadata;
use AreskiPeniche\InterShield\Entities\AuditableUser;
use AreskiPeniche\InterShield\Models\AuditableUserModel;
use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\HTTP\Files\FileCollection;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Shield\Auth;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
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
        Services::resetSingle('auth');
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

    public function testBulkUserOperationAndActivityHistoryUseShieldAndAuditLog(): void
    {
        $this->configureAdminActor();
        service('settings')->setMany([
            'AuthGroups.groups' => ['staff' => ['title' => 'Staff', 'description' => '']],
            'AuthGroups.permissions' => [],
            'AuthGroups.matrix' => ['staff' => []],
        ]);

        $model = new AuditableUserModel();
        $user = new User(['username' => 'bulk-history-user']);
        $user->setEmail('bulk-history@example.test');
        $user->setPassword('Strong-integration-password-123');
        self::assertTrue($model->save($user), implode('; ', $model->errors()));
        $userId = (int) $model->getInsertID();

        service('request')->setGlobal('post', ['user_ids' => [(string) $userId], 'operation' => 'deactivate']);
        $this->controller()->bulkUsers();
        self::assertSame(0, (int) $model->find($userId)->active);
        service('request')->setGlobal('post', ['user_ids' => [(string) $userId], 'operation' => 'activate']);
        $this->controller()->bulkUsers();
        self::assertSame(1, (int) $model->find($userId)->active);

        service('request')->setGlobal('post', ['user_ids' => [(string) $userId], 'operation' => 'add_group', 'group' => 'staff']);
        $controller = $this->controller();
        $response = $controller->bulkUsers();
        self::assertSame(site_url('admin/shield/users'), $response->getHeaderLine('Location'));
        self::assertSame(1, db_connect('tests')->table(config('Auth')->tables['groups_users'])->where('user_id', $userId)->where('group', 'staff')->countAllResults());

        $csvResponse = $this->controller()->exportUsers();
        self::assertStringContainsString('text/csv', $csvResponse->getHeaderLine('Content-Type'));
        ob_start();
        $csvResponse->send();
        $csv = (string) ob_get_clean();
        self::assertStringContainsString('bulk-history-user', $csv);

        $html = $this->controller()->userActivity($userId);
        self::assertStringContainsString('Atividade de bulk-history-user', $html);
        self::assertStringContainsString('create', $html);
    }

    public function testCsvImportCreatesUsersWithForcedPasswordReset(): void
    {
        $this->configureAdminActor();
        service('settings')->setMany([
            'Auth.allowMagicLinkLogins' => true,
            'AuthGroups.groups' => ['staff' => ['title' => 'Staff', 'description' => '']],
            'AuthGroups.permissions' => [],
            'AuthGroups.matrix' => ['staff' => []],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'intershield-csv-');
        self::assertNotFalse($path);
        file_put_contents($path, "username,email,groups\nimporteduser,imported@example.test,staff\n");
        try {
            $file = $this->getMockBuilder(UploadedFile::class)
                ->setConstructorArgs([$path, 'users.csv', 'text/csv', filesize($path), UPLOAD_ERR_OK])
                ->onlyMethods(['isValid', 'getTempName'])
                ->getMock();
            $file->method('isValid')->willReturn(true);
            $file->method('getTempName')->willReturn($path);
            $collection = new FileCollection();
            (new \ReflectionProperty(FileCollection::class, 'files'))->setValue($collection, ['csv_file' => $file]);
            (new \ReflectionProperty(IncomingRequest::class, 'files'))->setValue(service('request'), $collection);

            $response = $this->controller()->importUsers();
            self::assertSame(site_url('admin/shield/users'), $response->getHeaderLine('Location'), (string) session()->getFlashdata('error'));
            $identity = db_connect('tests')->table(config('Auth')->tables['identities'])->where('type', Session::ID_TYPE_EMAIL_PASSWORD)->where('secret', 'imported@example.test')->get()->getRowArray();
            self::assertIsArray($identity);
            $user = (new AuditableUserModel())->withGroups()->find((int) $identity['user_id']);
            self::assertInstanceOf(User::class, $user);
            self::assertTrue($user->requiresPasswordReset());
            self::assertSame(['staff'], $user->getGroups());
        } finally {
            @unlink($path);
        }
    }

    private function configureAdminActor(): void
    {
        $actor = new User(['id' => 991, 'username' => 'integration-admin']);
        $actor->setIdentities([]);
        $actor->setGroupsCache([]);
        $actor->setPermissionsCache(['admin.access', 'users.manage-admins']);
        $auth = $this->getMockBuilder(Auth::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['user'])
            ->getMock();
        $auth->method('user')->willReturn($actor);
        Services::injectMock('auth', $auth);
    }

    private function controller(): \AreskiPeniche\InterShield\Controllers\ShieldAdmin
    {
        $controller = new \AreskiPeniche\InterShield\Controllers\ShieldAdmin();
        $controller->initController(service('request'), service('response'), service('logger'));

        return $controller;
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
