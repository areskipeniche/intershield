<?php

declare(strict_types=1);

namespace Tests\Unit;

use AreskiPeniche\InterShield\Security\UserManagementPolicy;
use PHPUnit\Framework\TestCase;

final class UserManagementPolicyTest extends TestCase
{
    public function testAdminGroupIsRecognizedAsPrivileged(): void
    {
        self::assertTrue(UserManagementPolicy::isPrivilegedAssignment(
            ['admin'],
            [],
            ['admin' => ['admin.access']],
        ));
    }

    public function testDirectWildcardPermissionIsRecognizedAsPrivileged(): void
    {
        self::assertTrue(UserManagementPolicy::isPrivilegedAssignment(
            [],
            ['users.*'],
            [],
        ));
    }

    public function testOrdinaryUserAssignmentIsNotPrivileged(): void
    {
        self::assertFalse(UserManagementPolicy::isPrivilegedAssignment(
            ['customer'],
            ['orders.view'],
            ['customer' => ['orders.view']],
        ));
    }

    public function testAdminManagerPermissionIsRecognizedDirectlyOrThroughWildcardGroup(): void
    {
        self::assertTrue(UserManagementPolicy::isAdminManagerAssignment([], ['users.manage-admins'], []));
        self::assertTrue(UserManagementPolicy::isAdminManagerAssignment(
            ['operators'],
            [],
            ['operators' => ['users.*']],
        ));
        self::assertFalse(UserManagementPolicy::isAdminManagerAssignment(
            ['operators'],
            [],
            ['operators' => ['users.create', 'users.edit']],
        ));
    }

    public function testUserCannotDeactivateTheirOwnActiveAccount(): void
    {
        self::assertFalse(UserManagementPolicy::canDeactivate(12, '12', true));
    }

    public function testUserMayReactivateTheirOwnInactiveAccount(): void
    {
        self::assertTrue(UserManagementPolicy::canDeactivate(12, '12', false));
    }

    public function testUserCannotDeleteTheirOwnAccount(): void
    {
        self::assertFalse(UserManagementPolicy::canDelete(12, '12'));
    }
}
