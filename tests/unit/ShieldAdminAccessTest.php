<?php

declare(strict_types=1);

namespace Tests\Unit;

use AreskiPeniche\InterShield\Controllers\ShieldAdmin;
use CodeIgniter\Config\Services;
use CodeIgniter\Config\Factories;
use CodeIgniter\Shield\Auth;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Settings\Settings;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class ShieldAdminAccessTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        Factories::reset('models');
        Services::resetSingle('auth');
        Services::resetSingle('settings');
        service('request')->setGlobal('post', []);
        parent::tearDown();
    }

    public function testPrivilegedAdministratorCanSaveAGroupAndItsMatrix(): void
    {
        $this->injectAdministrator();
        $current = [
            'AuthGroups.groups' => ['user' => ['title' => 'User', 'description' => '']],
            'AuthGroups.permissions' => ['reports.view' => 'View reports'],
            'AuthGroups.matrix' => ['user' => []],
        ];
        $settings = $this->createMock(Settings::class);
        $settings->method('get')->willReturnCallback(static fn (string $key) => $current[$key] ?? null);
        $settings->expects(self::once())->method('setMany')->with([
            'AuthGroups.groups' => [
                'user' => ['title' => 'User', 'description' => ''],
                'support' => ['title' => 'Support', 'description' => 'Help desk'],
            ],
            'AuthGroups.matrix' => ['user' => [], 'support' => ['reports.view']],
        ]);
        Services::injectMock('settings', $settings);
        service('request')->setGlobal('post', [
            'alias' => 'support',
            'title' => 'Support',
            'description' => 'Help desk',
            'matrix' => ['reports.view'],
        ]);

        $controller = $this->controller();
        $response = $controller->saveGroup();

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    public function testGroupSaveRejectsInvalidAliasAndPermissionWithoutWritingSettings(): void
    {
        $this->injectAdministrator();
        $settings = $this->createMock(Settings::class);
        $settings->method('get')->willReturnMap([
            ['AuthGroups.groups', null, ['user' => ['title' => 'User']]],
            ['AuthGroups.permissions', null, ['reports.view' => 'View reports']],
            ['AuthGroups.matrix', null, ['user' => []]],
        ]);
        $settings->expects(self::never())->method('setMany');
        Services::injectMock('settings', $settings);
        service('request')->setGlobal('post', [
            'alias' => 'Invalid Alias',
            'title' => '',
            'matrix' => ['not valid permission'],
        ]);

        $response = $this->controller()->saveGroup();

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    public function testGroupSaveRejectsAnUnknownEditTargetAndDuplicateNewAlias(): void
    {
        $this->injectAdministrator();
        $settings = $this->settingsMock([
            'AuthGroups.groups' => ['user' => ['title' => 'User']],
            'AuthGroups.permissions' => [],
            'AuthGroups.matrix' => ['user' => []],
        ]);
        $settings->expects(self::never())->method('setMany');
        Services::injectMock('settings', $settings);

        service('request')->setGlobal('post', [
            'alias' => 'support',
            'existing_alias' => 'missing',
            'title' => 'Support',
        ]);
        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->saveGroup());

        service('request')->setGlobal('post', [
            'alias' => 'user',
            'title' => 'Duplicate',
        ]);
        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->saveGroup());
    }

    public function testAdministratorCanRegisterNewPermission(): void
    {
        $this->injectAdministrator();
        $settings = $this->settingsMock(['AuthGroups.permissions' => ['reports.view' => 'View reports']]);
        $settings->expects(self::once())->method('set')->with('AuthGroups.permissions', [
            'reports.view' => 'View reports',
            'reports.export' => 'Export reports',
        ]);
        Services::injectMock('settings', $settings);
        service('request')->setGlobal('post', ['permission' => 'reports.export', 'description' => 'Export reports']);

        $response = $this->controller()->savePermission();

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    public function testAccessManagementPermissionCanBeConfiguredSeparately(): void
    {
        $config = config('InterShield');
        $originalPermission = $config->accessManagementPermission;
        $config->accessManagementPermission = 'security.configure';
        try {
            $user = $this->getMockBuilder(User::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['can'])
                ->getMock();
            $user->method('can')->willReturnCallback(static fn (string $permission): bool => in_array($permission, ['admin.access', 'security.configure'], true));
            $auth = $this->getMockBuilder(Auth::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['setAuthenticator', 'user'])
                ->getMock();
            $auth->method('setAuthenticator')->willReturnSelf();
            $auth->method('user')->willReturn($user);
            Services::injectMock('auth', $auth);
            $settings = $this->settingsMock(['AuthGroups.permissions' => []]);
            $settings->expects(self::once())->method('set')->with('AuthGroups.permissions', ['reports.view' => 'View reports']);
            Services::injectMock('settings', $settings);
            service('request')->setGlobal('post', ['permission' => 'reports.view', 'description' => 'View reports']);

            self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->savePermission());
        } finally {
            $config->accessManagementPermission = $originalPermission;
        }
    }

    public function testPermissionSaveRejectsMalformedOrDuplicateKeys(): void
    {
        $this->injectAdministrator();
        $settings = $this->settingsMock(['AuthGroups.permissions' => ['reports.view' => 'View reports']]);
        $settings->expects(self::never())->method('set');
        Services::injectMock('settings', $settings);

        service('request')->setGlobal('post', ['permission' => 'invalid', 'description' => 'Bad key']);
        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->savePermission());

        service('request')->setGlobal('post', ['permission' => 'reports.view', 'description' => 'Duplicate']);
        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->savePermission());
    }

    public function testReservedPermissionAndDefaultGroupCannotBeDeleted(): void
    {
        $this->injectAdministrator();
        $settings = $this->settingsMock([
            'AuthGroups.permissions' => ['admin.access' => 'Administrative access'],
            'AuthGroups.groups' => ['user' => ['title' => 'User']],
            'AuthGroups.matrix' => ['user' => []],
            'AuthGroups.defaultGroup' => 'user',
        ]);
        $settings->expects(self::never())->method('setMany');
        Services::injectMock('settings', $settings);

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->deletePermission('admin.access'));
        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->deleteGroup('user'));
    }

    public function testAccessPageRendersGroupAndPermissionSettings(): void
    {
        $this->injectAdministrator();
        Services::injectMock('settings', $this->settingsMock([
            'AuthGroups.groups' => ['support' => ['title' => 'Support', 'description' => 'Help desk']],
            'AuthGroups.permissions' => ['reports.view' => 'View reports'],
            'AuthGroups.matrix' => ['support' => ['reports.view']],
            'AuthGroups.defaultGroup' => 'support',
        ]));

        $html = $this->controller()->access();

        self::assertStringContainsString('Grupos e permissões', $html);
        self::assertStringContainsString('access/groups/save', $html);
        self::assertStringContainsString('reports.view', $html);
    }

    public function testUnusedGroupCanBeDeleted(): void
    {
        config('Auth')->DBGroup = 'tests';
        $this->createEmptyTable(config('Auth')->tables['groups_users'], ['user_id' => 'INT', 'group' => 'VARCHAR']);
        $settings = $this->settingsMock([
            'AuthGroups.groups' => ['support' => ['title' => 'Support'], 'user' => ['title' => 'User']],
            'AuthGroups.matrix' => ['support' => ['reports.view'], 'user' => []],
            'AuthGroups.defaultGroup' => 'user',
        ]);
        $settings->expects(self::once())->method('setMany')->with([
            'AuthGroups.groups' => ['user' => ['title' => 'User']],
            'AuthGroups.matrix' => ['user' => []],
        ]);
        $this->injectAdministrator();
        Services::injectMock('settings', $settings);

        $response = $this->controller()->deleteGroup('support');

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    public function testUnassignedPermissionCanBeDeletedAndRemovedFromMatrix(): void
    {
        config('Auth')->DBGroup = 'tests';
        $this->createEmptyTable(config('Auth')->tables['permissions_users'], ['user_id' => 'INT', 'permission' => 'VARCHAR']);
        $settings = $this->settingsMock([
            'AuthGroups.permissions' => ['reports.view' => 'View reports'],
            'AuthGroups.matrix' => ['support' => ['reports.view']],
        ]);
        $settings->expects(self::once())->method('setMany')->with([
            'AuthGroups.permissions' => [],
            'AuthGroups.matrix' => ['support' => []],
        ]);
        $this->injectAdministrator();
        Services::injectMock('settings', $settings);

        $response = $this->controller()->deletePermission('reports.view');

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    public function testPermissionCoveredByWildcardCannotBeDeleted(): void
    {
        config('Auth')->DBGroup = 'tests';
        $this->createEmptyTable(config('Auth')->tables['permissions_users'], ['user_id' => 'INT', 'permission' => 'VARCHAR']);
        $settings = $this->settingsMock([
            'AuthGroups.permissions' => ['reports.view' => 'View reports'],
            'AuthGroups.matrix' => ['support' => ['reports.*']],
        ]);
        $settings->expects(self::never())->method('setMany');
        $this->injectAdministrator();
        Services::injectMock('settings', $settings);

        $response = $this->controller()->deletePermission('reports.view');

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    public function testAdminGroupCannotLoseTheOnlyActiveManagerGrant(): void
    {
        config('Auth')->DBGroup = 'tests';
        $this->injectAdministrator();
        $currentMatrix = ['admins' => ['admin.access', 'users.manage-admins']];
        $settings = $this->settingsMock([
            'AuthGroups.groups' => ['admins' => ['title' => 'Administrators']],
            'AuthGroups.permissions' => ['admin.access' => 'Access', 'users.manage-admins' => 'Manage administrators'],
            'AuthGroups.matrix' => $currentMatrix,
        ]);
        $settings->expects(self::never())->method('setMany');
        Services::injectMock('settings', $settings);
        service('request')->setGlobal('post', [
            'existing_alias' => 'admins',
            'alias' => 'admins',
            'title' => 'Administrators',
            'matrix' => ['admin.access'],
        ]);
        $userModel = $this->getMockBuilder(\AreskiPeniche\InterShield\Models\AuditableUserModel::class)
            ->onlyMethods(['withGroups', 'withPermissions', 'findAll'])
            ->getMock();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->method('findAll')->willReturn([]);
        Factories::injectMock('models', \AreskiPeniche\InterShield\Models\AuditableUserModel::class, $userModel);

        $response = $this->controller()->saveGroup();

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    public function testAdminGroupMayDropGrantWhenAnotherActiveManagerRemains(): void
    {
        $this->injectAdministrator();
        Services::injectMock('settings', $this->settingsMock([
            'AuthGroups.groups' => ['admins' => ['title' => 'Administrators']],
            'AuthGroups.permissions' => ['admin.access' => 'Access', 'users.manage-admins' => 'Manage administrators'],
            'AuthGroups.matrix' => [
                'admins' => ['admin.access', 'users.manage-admins'],
                'owners' => ['users.*'],
            ],
        ]));
        $manager = new User(['id' => 45, 'active' => 1]);
        $manager->setGroupsCache(['owners']);
        $manager->setPermissionsCache([]);
        $userModel = $this->getMockBuilder(\AreskiPeniche\InterShield\Models\AuditableUserModel::class)
            ->onlyMethods(['withGroups', 'withPermissions', 'findAll'])
            ->getMock();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->method('findAll')->willReturn([$manager]);
        Factories::injectMock('models', \AreskiPeniche\InterShield\Models\AuditableUserModel::class, $userModel);
        service('request')->setGlobal('post', [
            'existing_alias' => 'admins', 'alias' => 'admins', 'title' => 'Administrators',
            'matrix' => ['admin.access'],
        ]);

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->saveGroup());
    }

    public function testGroupSaveSkipsEmptyAndNonscalarMatrixEntries(): void
    {
        $this->injectAdministrator();
        $settings = $this->settingsMock([
            'AuthGroups.groups' => [],
            'AuthGroups.permissions' => [],
            'AuthGroups.matrix' => [],
        ]);
        $settings->expects(self::once())->method('setMany')->with([
            'AuthGroups.groups' => ['operators' => ['title' => 'Operators', 'description' => '']],
            'AuthGroups.matrix' => ['operators' => []],
        ]);
        Services::injectMock('settings', $settings);
        service('request')->setGlobal('post', [
            'alias' => 'operators', 'title' => 'Operators', 'matrix' => [null, ''],
        ]);

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->saveGroup());
    }

    public function testGroupDeletionRejectsMembershipAndUnknownGroup(): void
    {
        config('Auth')->DBGroup = 'tests';
        $this->injectAdministrator();
        $groupTable = config('Auth')->tables['groups_users'];
        $this->createEmptyTable($groupTable, ['user_id' => 'INT', 'group' => 'VARCHAR']);
        db_connect('tests')->table($groupTable)->insert(['user_id' => 7, 'group' => 'support']);
        $this->injectAdministrator();
        Services::injectMock('settings', $this->settingsMock([
            'AuthGroups.groups' => ['support' => ['title' => 'Support']],
            'AuthGroups.matrix' => ['support' => []],
            'AuthGroups.defaultGroup' => 'user',
        ]));

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->deleteGroup('support'));
        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->controller()->deleteGroup('missing');
    }

    public function testPermissionDeletionRejectsAssignedPermissionAndUnknownPermission(): void
    {
        config('Auth')->DBGroup = 'tests';
        $this->injectAdministrator();
        $permissionsTable = config('Auth')->tables['permissions_users'];
        $this->createEmptyTable($permissionsTable, ['user_id' => 'INT', 'permission' => 'VARCHAR']);
        db_connect('tests')->table($permissionsTable)->insert(['user_id' => 7, 'permission' => 'reports.view']);
        Services::injectMock('settings', $this->settingsMock([
            'AuthGroups.permissions' => ['reports.view' => 'View reports'],
            'AuthGroups.matrix' => [],
        ]));

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->deletePermission('reports.view'));
        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->controller()->deletePermission('missing.permission');
    }

    public function testAdministrativeActionsRenderForbiddenPageWithoutAdminPermission(): void
    {
        $user = $this->getMockBuilder(User::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['can'])
            ->getMock();
        $user->method('can')->willReturn(false);

        $auth = $this->getMockBuilder(Auth::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setAuthenticator', 'user'])
            ->getMock();
        $auth->method('setAuthenticator')->willReturnSelf();
        $auth->method('user')->willReturn($user);
        Services::injectMock('auth', $auth);

        $actions = [
            static fn (ShieldAdmin $controller) => $controller->index(),
            static fn (ShieldAdmin $controller) => $controller->users(),
            static fn (ShieldAdmin $controller) => $controller->editUser(),
            static fn (ShieldAdmin $controller) => $controller->saveUser(),
            static fn (ShieldAdmin $controller) => $controller->toggleUser(12),
            static fn (ShieldAdmin $controller) => $controller->deleteUser(12),
            static fn (ShieldAdmin $controller) => $controller->access(),
            static fn (ShieldAdmin $controller) => $controller->saveGroup(),
            static fn (ShieldAdmin $controller) => $controller->deleteGroup('staff'),
            static fn (ShieldAdmin $controller) => $controller->savePermission(),
            static fn (ShieldAdmin $controller) => $controller->deletePermission('reports.view'),
        ];

        foreach ($actions as $action) {
            service('response')->setStatusCode(200);
            $controller = new ShieldAdmin();
            $controller->initController(service('request'), service('response'), service('logger'));

            $html = $action($controller);

            self::assertSame(403, service('response')->getStatusCode());
            self::assertStringContainsString('Acesso não permitido', $html);
        }
    }

    public function testUnauthenticatedProfileRequestUsesCodeIgniterRedirectException(): void
    {
        $auth = $this->getMockBuilder(Auth::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setAuthenticator', 'user'])
            ->getMock();
        $auth->method('setAuthenticator')->willReturnSelf();
        $auth->method('user')->willReturn(null);
        Services::injectMock('auth', $auth);

        try {
            $this->controller()->profile();
            self::fail('Expected the unauthenticated request to redirect.');
        } catch (\CodeIgniter\HTTP\Exceptions\RedirectException $exception) {
            self::assertSame(site_url('login'), $exception->getResponse()->getHeaderLine('Location'));
            self::assertSame('Faça login para continuar.', session()->getFlashdata('error'));
        }
    }

    private function injectAdministrator(): void
    {
        $user = $this->getMockBuilder(User::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['can'])
            ->getMock();
        $user->method('can')->willReturn(true);

        $auth = $this->getMockBuilder(Auth::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setAuthenticator', 'user'])
            ->getMock();
        $auth->method('setAuthenticator')->willReturnSelf();
        $auth->method('user')->willReturn($user);
        Services::injectMock('auth', $auth);
    }

    private function controller(): ShieldAdmin
    {
        $controller = new ShieldAdmin();
        $controller->initController(service('request'), service('response'), service('logger'));

        return $controller;
    }

    /** @param array<string, mixed> $values */
    private function settingsMock(array $values): Settings
    {
        $settings = $this->getMockBuilder(Settings::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get', 'set', 'setMany'])
            ->getMock();
        $settings->method('get')->willReturnCallback(static fn (string $key) => $values[$key] ?? null);

        return $settings;
    }

    /** @param array<string, string> $fields */
    private function createEmptyTable(string $name, array $fields): void
    {
        $forge = Database::forge(db_connect('tests'));
        $forge->dropTable($name, true);
        $definitions = [];
        foreach ($fields as $field => $type) {
            $definitions[$field] = $type === 'INT'
                ? ['type' => 'INT', 'null' => false]
                : ['type' => 'VARCHAR', 'constraint' => 255, 'null' => false];
        }
        $forge->addField($definitions);
        $forge->createTable($name);
    }
}
