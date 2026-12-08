<?php

declare(strict_types=1);

namespace Tests\Unit;

use AreskiPeniche\InterShield\Controllers\ShieldAdmin;
use AreskiPeniche\InterShield\Models\AuditableUserModel;
use AreskiPeniche\InterShield\Models\UserMetadataModel;
use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Auth;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Settings\Settings;
use CodeIgniter\Test\CIUnitTestCase;

final class ShieldAdminUserFlowTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config('Auth')->DBGroup = 'tests';
        db_connect('tests')->transRollback();
    }

    protected function tearDown(): void
    {
        db_connect('tests')->transRollback();
        Factories::reset('models');
        Services::resetSingle('auth');
        Services::resetSingle('settings');
        service('request')->setGlobal('post', []);
        parent::tearDown();
    }

    public function testCreateUserSavesIdentityMembershipAndMetadataWithinSuccessfulRequest(): void
    {
        $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => ['support' => ['reports.view']]]);

        $persistedUser = $this->getMockBuilder(User::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['syncGroups', 'syncPermissions'])
            ->getMock();
        $persistedUser->id = 73;
        $persistedUser->expects(self::once())->method('syncGroups')->with('support');
        $persistedUser->expects(self::once())->method('syncPermissions')->with('reports.view');

        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['save', 'getInsertID', 'find'])
            ->getMock();
        $userModel->expects(self::once())->method('save')->with(self::isInstanceOf(User::class))->willReturn(true);
        $userModel->expects(self::once())->method('getInsertID')->willReturn(73);
        $userModel->expects(self::once())->method('find')->with(73)->willReturn($persistedUser);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $metadataModel = $this->getMockBuilder(UserMetadataModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['syncFor', 'deleteFor'])
            ->getMock();
        $metadataModel->expects(self::once())->method('syncFor')->with(73, ['department' => 'Operations', 'office' => 'Rio']);
        $metadataModel->expects(self::once())->method('deleteFor')->with(73, ['legacy']);
        Factories::injectMock('models', UserMetadataModel::class, $metadataModel);

        service('request')->setGlobal('post', [
            'username' => 'newuser',
            'email' => 'new@example.test',
            'password' => 'Strong-pass-123',
            'groups' => ['support'],
            'permissions' => ['reports.view'],
            'metadata' => ['department' => 'Operations'],
            'new_metadata_key' => 'office',
            'new_metadata_value' => 'Rio',
            'metadata_delete' => ['legacy'],
        ]);

        $response = $this->controller()->saveUser();

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
        self::assertSame(site_url('admin/shield/users'), $response->getHeaderLine('Location'));
    }

    public function testUserCreationRejectsShortPasswordBeforeWriting(): void
    {
        $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => []]);

        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['save'])
            ->getMock();
        $userModel->expects(self::never())->method('save');
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        service('request')->setGlobal('post', ['username' => 'newuser', 'email' => 'new@example.test', 'password' => 'short']);

        $response = $this->controller()->saveUser();

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    public function testUserCreationRejectsInvalidUsernameAndEmailBeforePersistence(): void
    {
        $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['save'])
            ->getMock();
        $userModel->expects(self::never())->method('save');
        Factories::injectMock('models', AuditableUserModel::class, $userModel);
        service('request')->setGlobal('post', [
            'username' => 'invalid user', 'email' => 'not-an-email', 'password' => 'Strong-password-123',
        ]);

        $response = $this->controller()->saveUser();

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
        self::assertArrayHasKey('username', session()->getFlashdata('errors'));
        self::assertArrayHasKey('email', session()->getFlashdata('errors'));
    }

    public function testUserCreationValidationFailureRollsBackWithoutSavingMetadata(): void
    {
        $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['save', 'errors'])
            ->getMock();
        $userModel->expects(self::once())->method('save')->willReturn(false);
        $userModel->method('errors')->willReturn(['username' => 'invalid']);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);
        $metadata = $this->getMockBuilder(UserMetadataModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['syncFor', 'deleteFor'])
            ->getMock();
        $metadata->expects(self::never())->method('syncFor');
        $metadata->expects(self::never())->method('deleteFor');
        Factories::injectMock('models', UserMetadataModel::class, $metadata);
        service('request')->setGlobal('post', [
            'username' => 'invalid',
            'email' => 'invalid@example.test',
            'password' => 'Strong-pass-123',
        ]);

        $response = $this->controller()->saveUser();

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    public function testNewUserInsertThatCannotBeReloadedRollsBack(): void
    {
        $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['save', 'getInsertID', 'find'])
            ->getMock();
        $userModel->method('save')->willReturn(true);
        $userModel->method('getInsertID')->willReturn(73);
        $userModel->expects(self::once())->method('find')->with(73)->willReturn(null);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        service('request')->setGlobal('post', [
            'username' => 'newuser',
            'email' => 'new@example.test',
            'password' => 'Strong-pass-123',
        ]);

        $response = $this->controller()->saveUser();

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    public function testUserSaveRethrowsMetadataFailureAfterRollingBack(): void
    {
        $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $persistedUser = $this->getMockBuilder(User::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['syncGroups', 'syncPermissions'])
            ->getMock();
        $persistedUser->id = 73;
        $persistedUser->method('syncGroups');
        $persistedUser->method('syncPermissions');
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['save', 'getInsertID', 'find'])
            ->getMock();
        $userModel->method('save')->willReturn(true);
        $userModel->method('getInsertID')->willReturn(73);
        $userModel->method('find')->with(73)->willReturn($persistedUser);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);
        $metadata = $this->getMockBuilder(UserMetadataModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['syncFor', 'deleteFor'])
            ->getMock();
        $metadata->expects(self::once())->method('syncFor')->willThrowException(new \RuntimeException('metadata failed'));
        Factories::injectMock('models', UserMetadataModel::class, $metadata);
        service('request')->setGlobal('post', [
            'username' => 'newuser',
            'email' => 'new@example.test',
            'password' => 'Strong-pass-123',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->controller()->saveUser();
    }

    public function testUserCannotToggleOwnActiveStatus(): void
    {
        $actor = $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $actor->active = 1;
        $actor->setGroupsCache([]);

        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['find', 'save'])
            ->getMock();
        $userModel->expects(self::once())->method('find')->with(31)->willReturn($actor);
        $userModel->expects(self::never())->method('save');
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $response = $this->controller()->toggleUser(31);

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
        self::assertSame(1, (int) $actor->active);
    }

    public function testAdministratorCanActivateAnotherInactiveUser(): void
    {
        $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $target = new User(['id' => 32, 'active' => 0, 'username' => 'target']);
        $target->setGroupsCache([]);
        $target->setPermissionsCache([]);

        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['find', 'save'])
            ->getMock();
        $userModel->expects(self::once())->method('find')->with(32)->willReturn($target);
        $userModel->expects(self::once())->method('save')->with($target)->willReturn(true);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $response = $this->controller()->toggleUser(32);

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
        self::assertSame(1, (int) $target->active);
    }

    public function testAdministratorCanDeleteAnotherNonprivilegedUser(): void
    {
        $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $target = new User(['id' => 32, 'active' => 1, 'username' => 'target']);
        $target->setGroupsCache([]);
        $target->setPermissionsCache([]);

        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['withGroups', 'withPermissions', 'find', 'delete'])
            ->getMock();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->expects(self::once())->method('find')->with(32)->willReturn($target);
        $userModel->expects(self::once())->method('delete')->with(32)->willReturn(true);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $response = $this->controller()->deleteUser(32);

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
        self::assertSame(site_url('admin/shield/users'), $response->getHeaderLine('Location'));
    }

    public function testCannotDeleteOwnAccount(): void
    {
        $actor = $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $target = new User(['id' => 31, 'active' => 1, 'username' => 'actor']);
        $target->setGroupsCache([]);
        $target->setPermissionsCache([]);
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['withGroups', 'withPermissions', 'find', 'delete'])
            ->getMock();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->expects(self::once())->method('find')->with(31)->willReturn($target);
        $userModel->expects(self::never())->method('delete');
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $response = $this->controller()->deleteUser(31);

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
        self::assertSame(31, $actor->id);
    }

    public function testLastActiveAdminManagerCannotBeDeleted(): void
    {
        $this->injectAdministrator();
        config('Auth')->DBGroup = 'tests';
        $matrix = ['admins' => ['admin.access', 'users.manage-admins']];
        $this->injectSettings(['AuthGroups.matrix' => $matrix]);
        $target = new User(['id' => 32, 'active' => 1, 'username' => 'lastadmin']);
        $target->setGroupsCache(['admins']);
        $target->setPermissionsCache([]);

        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->onlyMethods(['withGroups', 'withPermissions', 'find', 'findAll', 'delete'])
            ->getMock();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->method('find')->with(32)->willReturn($target);
        $userModel->method('findAll')->willReturn([]);
        $userModel->expects(self::never())->method('delete');
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $response = $this->controller()->deleteUser(32);

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    public function testAnotherActiveManagerAllowsDeletingTheCurrentManager(): void
    {
        $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => ['admins' => ['users.manage-admins']]]);
        $target = new User(['id' => 32, 'active' => 1, 'username' => 'adminone']);
        $target->setGroupsCache(['admins']);
        $target->setPermissionsCache([]);
        $other = new User(['id' => 33, 'active' => 1, 'username' => 'admin-two']);
        $other->setGroupsCache(['admins']);
        $other->setPermissionsCache([]);

        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->onlyMethods(['withGroups', 'withPermissions', 'find', 'findAll', 'delete'])
            ->getMock();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->method('find')->with(32)->willReturn($target);
        $userModel->method('findAll')->willReturn([$target, $other]);
        $userModel->expects(self::once())->method('delete')->with(32);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->deleteUser(32));
    }

    public function testManagerMayChangeAssignmentWhenAnotherActiveManagerRemains(): void
    {
        $this->injectAdministrator();
        config('Auth')->DBGroup = 'tests';
        $matrix = ['admins' => ['admin.access', 'users.manage-admins']];
        $this->injectSettings(['AuthGroups.matrix' => $matrix]);
        $target = $this->getMockBuilder(User::class)
            ->setConstructorArgs([['id' => 32, 'active' => 1, 'username' => 'adminone']])
            ->onlyMethods(['syncGroups', 'syncPermissions'])
            ->getMock();
        $target->setGroupsCache(['admins']);
        $target->setPermissionsCache([]);
        $target->expects(self::once())->method('syncGroups')->with();
        $target->expects(self::once())->method('syncPermissions')->with();
        $other = new User(['id' => 33, 'active' => 1, 'username' => 'admin-two']);
        $other->setGroupsCache(['admins']);
        $other->setPermissionsCache([]);
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->onlyMethods(['withIdentities', 'withGroups', 'withPermissions', 'find', 'findAll', 'save'])
            ->getMock();
        $userModel->method('withIdentities')->willReturnSelf();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->method('find')->with(32)->willReturn($target);
        $userModel->method('findAll')->willReturn([$target, $other]);
        $userModel->expects(self::once())->method('save')->with($target)->willReturn(true);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);
        $metadata = $this->getMockBuilder(UserMetadataModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['syncFor', 'deleteFor'])
            ->getMock();
        $metadata->expects(self::once())->method('syncFor')->with(32, []);
        $metadata->expects(self::once())->method('deleteFor')->with(32, []);
        Factories::injectMock('models', UserMetadataModel::class, $metadata);
        service('request')->setGlobal('post', [
            'id' => '32', 'username' => 'adminone', 'email' => 'one@example.test',
            'groups' => [], 'permissions' => [],
        ]);

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->saveUser());
    }

    public function testManagerMayKeepTheAdministrativeGrantAsAnIndividualPermission(): void
    {
        $this->injectAdministrator();
        config('Auth')->DBGroup = 'tests';
        $this->injectSettings(['AuthGroups.matrix' => ['admins' => ['users.manage-admins']]]);
        $target = $this->getMockBuilder(User::class)
            ->setConstructorArgs([['id' => 32, 'active' => 1, 'username' => 'adminone']])
            ->onlyMethods(['syncGroups', 'syncPermissions'])
            ->getMock();
        $target->setGroupsCache(['admins']);
        $target->setPermissionsCache([]);
        $target->expects(self::once())->method('syncGroups')->with();
        $target->expects(self::once())->method('syncPermissions')->with('users.manage-admins');
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->onlyMethods(['withIdentities', 'withGroups', 'withPermissions', 'find', 'save'])
            ->getMock();
        $userModel->method('withIdentities')->willReturnSelf();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->method('find')->with(32)->willReturn($target);
        $userModel->expects(self::once())->method('save')->with($target)->willReturn(true);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);
        $metadata = $this->getMockBuilder(UserMetadataModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['syncFor', 'deleteFor'])
            ->getMock();
        $metadata->expects(self::once())->method('syncFor')->with(32, []);
        $metadata->expects(self::once())->method('deleteFor')->with(32, []);
        Factories::injectMock('models', UserMetadataModel::class, $metadata);
        service('request')->setGlobal('post', [
            'id' => '32', 'username' => 'adminone', 'email' => 'one@example.test',
            'groups' => [], 'permissions' => ['users.manage-admins'],
        ]);

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $this->controller()->saveUser());
    }

    public function testLastActiveAdminManagerCannotBeDeactivated(): void
    {
        $this->injectAdministrator();
        config('Auth')->DBGroup = 'tests';
        $matrix = ['admins' => ['admin.access', 'users.manage-admins']];
        $this->injectSettings(['AuthGroups.matrix' => $matrix]);
        $target = new User(['id' => 32, 'active' => 1, 'username' => 'last-admin']);
        $target->setGroupsCache(['admins']);
        $target->setPermissionsCache([]);

        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->onlyMethods(['find', 'findAll', 'save'])
            ->getMock();
        $userModel->method('find')->with(32)->willReturn($target);
        $userModel->method('findAll')->willReturn([]);
        $userModel->expects(self::never())->method('save');
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $response = $this->controller()->toggleUser(32);

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
        self::assertSame(1, (int) $target->active);
    }

    public function testLastActiveAdminManagerCannotRemoveTheirOwnAdminAssignment(): void
    {
        $this->injectAdministrator();
        config('Auth')->DBGroup = 'tests';
        $matrix = ['admins' => ['admin.access', 'users.manage-admins']];
        $this->injectSettings(['AuthGroups.matrix' => $matrix]);
        $target = new User(['id' => 32, 'active' => 1, 'username' => 'lastadmin']);
        $target->setGroupsCache(['admins']);
        $target->setPermissionsCache([]);

        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->onlyMethods(['withIdentities', 'withGroups', 'withPermissions', 'find', 'findAll', 'save'])
            ->getMock();
        $userModel->method('withIdentities')->willReturnSelf();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->method('find')->with(32)->willReturn($target);
        $userModel->method('findAll')->willReturn([]);
        $userModel->expects(self::never())->method('save');
        Factories::injectMock('models', AuditableUserModel::class, $userModel);
        service('request')->setGlobal('post', [
            'id' => '32',
            'username' => 'lastadmin',
            'email' => 'admin@example.test',
            'groups' => [],
            'permissions' => [],
        ]);

        $response = $this->controller()->saveUser();

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
        self::assertSame('Mantenha ao menos um usuário ativo com users.manage-admins.', session()->getFlashdata('error'));
    }

    public function testUsersPageRendersEmptySearchableList(): void
    {
        $this->injectAdministrator();
        $this->injectSettings([
            'AuthGroups.matrix' => [],
            'AuthGroups.groups' => ['support' => ['title' => 'Support']],
        ]);
        $pager = new class {
            public function links(string $group): string
            {
                return '<nav>' . esc($group) . '</nav>';
            }
        };
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->onlyMethods(['withIdentities', 'withGroups', 'withPermissions', 'paginate'])
            ->getMock();
        $userModel->method('withIdentities')->willReturnSelf();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->expects(self::once())->method('paginate')->with(20, 'users')->willReturn([]);
        $userModel->pager = $pager;
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $html = $this->controller()->users();

        self::assertStringContainsString('Buscar usuário ou e-mail', $html);
        self::assertStringContainsString('<nav>users</nav>', $html);
        self::assertStringContainsString('Novo usuário', $html);
    }

    public function testUserManagementPermissionCanBeConfiguredPerApplication(): void
    {
        $config = config('InterShield');
        $originalPermission = $config->userManagementPermission;
        $config->userManagementPermission = 'staff.users';
        try {
            $actor = $this->getMockBuilder(User::class)
                ->setConstructorArgs([['id' => 9, 'username' => 'operator']])
                ->onlyMethods(['can'])
                ->getMock();
            $actor->method('can')->willReturnCallback(static fn (string $permission): bool => $permission === 'staff.users');
            $auth = $this->getMockBuilder(Auth::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['setAuthenticator', 'user'])
                ->getMock();
            $auth->method('setAuthenticator')->willReturnSelf();
            $auth->method('user')->willReturn($actor);
            Services::injectMock('auth', $auth);
            $this->injectSettings(['AuthGroups.matrix' => [], 'AuthGroups.groups' => []]);
            $userModel = $this->getMockBuilder(AuditableUserModel::class)
                ->onlyMethods(['withIdentities', 'withGroups', 'withPermissions', 'paginate'])
                ->getMock();
            $userModel->method('withIdentities')->willReturnSelf();
            $userModel->method('withGroups')->willReturnSelf();
            $userModel->method('withPermissions')->willReturnSelf();
            $userModel->method('paginate')->with(20, 'users')->willReturn([]);
            $userModel->pager = new class {
                public function links(string $group): string { return ''; }
            };
            Factories::injectMock('models', AuditableUserModel::class, $userModel);

            self::assertStringContainsString('Novo usuário', $this->controller()->users());
        } finally {
            $config->userManagementPermission = $originalPermission;
        }
    }

    public function testUsersPageAcceptsSearchGroupAndStatusFilters(): void
    {
        $this->injectAdministrator();
        $this->injectSettings([
            'AuthGroups.matrix' => [],
            'AuthGroups.groups' => ['support' => ['title' => 'Support']],
        ]);
        config('Auth')->DBGroup = 'tests';
        service('request')->setGlobal('get', [
            'q' => 'person@example.test', 'group' => 'support', 'status' => 'inactive',
            'perPage' => '50', 'sort' => 'username', 'direction' => 'asc',
        ]);

        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->onlyMethods(['withIdentities', 'withGroups', 'withPermissions', 'paginate'])
            ->getMock();
        $userModel->method('withIdentities')->willReturnSelf();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->expects(self::once())->method('paginate')->with(50, 'users')->willReturn([]);
        $userModel->pager = new class {
            public function links(string $group): string
            {
                return '';
            }
        };
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $html = $this->controller()->users();

        self::assertStringContainsString('value="person@example.test"', $html);
        self::assertStringContainsString('value="support" selected', $html);
        self::assertStringContainsString('value="inactive" selected', $html);
        self::assertStringContainsString('value="50" selected', $html);
        self::assertStringContainsString('value="username" selected', $html);
        self::assertStringContainsString('value="asc" selected', $html);
    }

    public function testUnknownGroupFilterProducesAnEmptyList(): void
    {
        $this->injectAdministrator();
        $this->injectSettings([
            'AuthGroups.matrix' => [],
            'AuthGroups.groups' => ['support' => ['title' => 'Support']],
        ]);
        config('Auth')->DBGroup = 'tests';
        service('request')->setGlobal('get', ['group' => 'missing']);
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->onlyMethods(['withIdentities', 'withGroups', 'withPermissions', 'paginate'])
            ->getMock();
        $userModel->method('withIdentities')->willReturnSelf();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->expects(self::once())->method('paginate')->with(20, 'users')->willReturn([]);
        $userModel->pager = new class {
            public function links(string $group): string
            {
                return '';
            }
        };
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $html = $this->controller()->users();

        self::assertStringContainsString('name="group"', $html);
        self::assertStringNotContainsString('value="missing"', $html);
    }

    public function testUserListHidesPrivilegedAccountsFromNonManager(): void
    {
        $actor = $this->getMockBuilder(User::class)
            ->setConstructorArgs([['id' => 31, 'username' => 'operator']])
            ->onlyMethods(['can'])
            ->getMock();
        $actor->method('can')->willReturnCallback(static fn (string $permission): bool => $permission === 'admin.access');
        $auth = $this->getMockBuilder(Auth::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setAuthenticator', 'user'])
            ->getMock();
        $auth->method('setAuthenticator')->willReturnSelf();
        $auth->method('user')->willReturn($actor);
        Services::injectMock('auth', $auth);
        $this->injectSettings([
            'AuthGroups.matrix' => ['admins' => ['admin.access']],
            'AuthGroups.groups' => ['admins' => ['title' => 'Administrators']],
        ]);
        config('Auth')->DBGroup = 'tests';
        $protectedUser = new User(['id' => 88, 'username' => 'protected', 'active' => 1]);
        $protectedUser->setEmail('protected@example.test');
        $protectedUser->setGroupsCache(['admins']);
        $protectedUser->setPermissionsCache([]);

        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->onlyMethods(['withIdentities', 'withGroups', 'withPermissions', 'paginate'])
            ->getMock();
        $userModel->method('withIdentities')->willReturnSelf();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->method('paginate')->willReturn([$protectedUser]);
        $userModel->pager = new class {
            public function links(string $group): string
            {
                return '';
            }
        };
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $html = $this->controller()->users();

        self::assertStringContainsString('bi-shield-lock', $html);
        self::assertStringNotContainsString('admin/shield/users/88', $html);
    }

    public function testNewUserPageOffersConfiguredGroupsPermissionsAndMetadata(): void
    {
        $this->injectAdministrator();
        $this->injectSettings([
            'AuthGroups.matrix' => [],
            'AuthGroups.groups' => ['support' => ['title' => 'Support']],
            'AuthGroups.permissions' => ['reports.view' => 'View reports'],
        ]);
        $metadata = $this->getMockBuilder(UserMetadataModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['valuesFor'])
            ->getMock();
        Factories::injectMock('models', UserMetadataModel::class, $metadata);

        $html = $this->controller()->editUser();

        self::assertStringContainsString('Novo usuário', $html);
        self::assertStringContainsString('value="support"', $html);
        self::assertStringContainsString('value="reports.view"', $html);
    }

    public function testEditUserLoadsExistingAccountAndMetadata(): void
    {
        $this->injectAdministrator();
        $this->injectSettings([
            'AuthGroups.matrix' => [],
            'AuthGroups.groups' => ['support' => ['title' => 'Support']],
            'AuthGroups.permissions' => ['reports.view' => 'View reports'],
        ]);
        $user = $this->getMockBuilder(User::class)
            ->setConstructorArgs([['id' => 45, 'username' => 'existing']])
            ->onlyMethods(['lastLogin', 'requiresPasswordReset'])
            ->getMock();
        $user->method('lastLogin')->willReturn(null);
        $user->method('requiresPasswordReset')->willReturn(false);
        $user->setIdentities([]);
        $user->setEmail('existing@example.test');
        $user->setGroupsCache(['support']);
        $user->setPermissionsCache(['reports.view']);
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['withIdentities', 'withGroups', 'withPermissions', 'find'])
            ->getMock();
        $userModel->method('withIdentities')->willReturnSelf();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->expects(self::once())->method('find')->with(45)->willReturn($user);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);
        $metadata = $this->getMockBuilder(UserMetadataModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['valuesFor'])
            ->getMock();
        $metadata->expects(self::once())->method('valuesFor')->with(45)->willReturn(['office' => 'Rio']);
        Factories::injectMock('models', UserMetadataModel::class, $metadata);

        $html = $this->controller()->editUser(45);

        self::assertStringContainsString('Editar usuário', $html);
        self::assertStringContainsString('value="support" checked', $html);
        self::assertStringContainsString('name="metadata[office]"', $html);
    }

    public function testProfilePageShowsOnlyTheAuthenticatedUsersProfile(): void
    {
        $actor = $this->injectAdministrator();
        $actor->username = 'profile-owner';
        $actor->setEmail('owner@example.test');
        $actor->setIdentities([]);
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $metadata = $this->getMockBuilder(UserMetadataModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['valuesFor'])
            ->getMock();
        $metadata->expects(self::once())->method('valuesFor')->with(31)->willReturn(['department' => 'Research']);
        Factories::injectMock('models', UserMetadataModel::class, $metadata);

        $html = $this->controller()->profile();

        self::assertStringContainsString('Meu perfil', $html);
        self::assertStringContainsString('profile-owner', $html);
        self::assertStringContainsString('Research', $html);
    }

    public function testProfileSaveUpdatesUsernameAndMetadataTransactionally(): void
    {
        $actor = $this->injectAdministrator();
        $actor->setIdentities([]);
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['save'])
            ->getMock();
        $userModel->expects(self::once())->method('save')->with($actor)->willReturn(true);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $metadata = $this->getMockBuilder(UserMetadataModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['syncFor', 'deleteFor'])
            ->getMock();
        $metadata->expects(self::once())->method('syncFor')->with(31, ['department' => 'Research']);
        $metadata->expects(self::once())->method('deleteFor')->with(31, []);
        Factories::injectMock('models', UserMetadataModel::class, $metadata);
        service('request')->setGlobal('post', ['username' => 'newname', 'metadata' => ['department' => 'Research']]);

        $response = $this->controller()->saveProfile();

        self::assertSame('newname', $actor->username);
        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
        self::assertSame(site_url('profile'), $response->getHeaderLine('Location'));
    }

    public function testProfileSaveFailureRollsBackAndSkipsMetadata(): void
    {
        $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['save', 'errors'])
            ->getMock();
        $userModel->method('save')->willReturn(false);
        $userModel->method('errors')->willReturn(['username' => 'invalid']);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);
        $metadata = $this->getMockBuilder(UserMetadataModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['syncFor', 'deleteFor'])
            ->getMock();
        $metadata->expects(self::never())->method('syncFor');
        $metadata->expects(self::never())->method('deleteFor');
        Factories::injectMock('models', UserMetadataModel::class, $metadata);
        service('request')->setGlobal('post', ['username' => 'invalid']);

        $response = $this->controller()->saveProfile();

        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    public function testProfileSaveRethrowsMetadataFailureAfterRollingBack(): void
    {
        $actor = $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['save'])
            ->getMock();
        $userModel->method('save')->with($actor)->willReturn(true);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);
        $metadata = $this->getMockBuilder(UserMetadataModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['syncFor', 'deleteFor'])
            ->getMock();
        $metadata->expects(self::once())->method('syncFor')->willThrowException(new \RuntimeException('metadata failed'));
        Factories::injectMock('models', UserMetadataModel::class, $metadata);
        service('request')->setGlobal('post', ['username' => 'updated']);

        $this->expectException(\RuntimeException::class);
        $this->controller()->saveProfile();
    }

    public function testEditUserUpdatesExistingUserWithoutRequiringPassword(): void
    {
        $this->injectAdministrator();
        $this->injectSettings(['AuthGroups.matrix' => []]);
        $target = $this->getMockBuilder(User::class)
            ->setConstructorArgs([['id' => 45, 'username' => 'before']])
            ->onlyMethods(['syncGroups', 'syncPermissions'])
            ->getMock();
        $target->setGroupsCache([]);
        $target->setPermissionsCache([]);
        $target->expects(self::once())->method('syncGroups');
        $target->expects(self::once())->method('syncPermissions');

        $userModel = $this->getMockBuilder(AuditableUserModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['withIdentities', 'withGroups', 'withPermissions', 'find', 'save'])
            ->getMock();
        $userModel->method('withIdentities')->willReturnSelf();
        $userModel->method('withGroups')->willReturnSelf();
        $userModel->method('withPermissions')->willReturnSelf();
        $userModel->expects(self::once())->method('find')->with(45)->willReturn($target);
        $userModel->expects(self::once())->method('save')->with($target)->willReturn(true);
        Factories::injectMock('models', AuditableUserModel::class, $userModel);

        $metadata = $this->getMockBuilder(UserMetadataModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['syncFor', 'deleteFor'])
            ->getMock();
        $metadata->expects(self::once())->method('syncFor')->with(45, []);
        $metadata->expects(self::once())->method('deleteFor')->with(45, []);
        Factories::injectMock('models', UserMetadataModel::class, $metadata);
        service('request')->setGlobal('post', [
            'id' => '45',
            'username' => 'after',
            'email' => 'after@example.test',
            'password' => '',
            'groups' => [],
            'permissions' => [],
        ]);

        $response = $this->controller()->saveUser();

        self::assertSame('after', $target->username);
        self::assertInstanceOf(\CodeIgniter\HTTP\RedirectResponse::class, $response);
    }

    private function injectAdministrator(): User
    {
        $user = new User(['id' => 31, 'username' => 'admin']);
        $user->setIdentities([]);
        $user->setGroupsCache([]);
        $user->setPermissionsCache(['admin.access', 'users.manage-admins']);

        $auth = $this->getMockBuilder(Auth::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setAuthenticator', 'user'])
            ->getMock();
        $auth->method('setAuthenticator')->willReturnSelf();
        $auth->method('user')->willReturn($user);
        Services::injectMock('auth', $auth);

        return $user;
    }

    /** @param array<string, mixed> $values */
    private function injectSettings(array $values): void
    {
        $values += ['Auth.allowMagicLinkLogins' => false];
        $settings = $this->getMockBuilder(Settings::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $settings->method('get')->willReturnCallback(static fn (string $key) => $values[$key] ?? null);
        Services::injectMock('settings', $settings);
    }

    private function controller(): ShieldAdmin
    {
        $controller = new ShieldAdmin();
        $controller->initController(service('request'), service('response'), service('logger'));

        return $controller;
    }
}
