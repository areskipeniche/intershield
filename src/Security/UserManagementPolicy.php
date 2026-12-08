<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Security;

use CodeIgniter\Shield\Authorization\PermissionMatcher;

final class UserManagementPolicy
{
    /** @var list<string> */
    private const PRIVILEGED_PERMISSIONS = ['admin.access', 'admin.settings', 'users.manage-admins'];

    /**
     * @param list<string>                         $groups
     * @param list<string>                         $permissions
     * @param array<string, list<string>>          $matrix
     */
    public static function isPrivilegedAssignment(array $groups, array $permissions, array $matrix): bool
    {
        foreach (self::PRIVILEGED_PERMISSIONS as $privilegedPermission) {
            if (PermissionMatcher::matches($privilegedPermission, $permissions)) {
                return true;
            }

            foreach ($groups as $group) {
                if (PermissionMatcher::matches($privilegedPermission, $matrix[$group] ?? [])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param list<string>                $groups
     * @param list<string>                $permissions
     * @param array<string, list<string>> $matrix
     */
    public static function isAdminManagerAssignment(array $groups, array $permissions, array $matrix): bool
    {
        if (PermissionMatcher::matches('users.manage-admins', $permissions)) {
            return true;
        }

        foreach ($groups as $group) {
            if (PermissionMatcher::matches('users.manage-admins', $matrix[$group] ?? [])) {
                return true;
            }
        }

        return false;
    }

    public static function canDeactivate(int|string $actorId, int|string $targetId, bool $targetIsActive): bool
    {
        return (string) $actorId !== (string) $targetId || ! $targetIsActive;
    }

    public static function canDelete(int|string $actorId, int|string $targetId): bool
    {
        return (string) $actorId !== (string) $targetId;
    }
}
