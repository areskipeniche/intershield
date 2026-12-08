<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Config;

class Registrar
{
    /** Connect Shield to the AuditLog-aware user provider shipped by this package. */
    public static function Auth(): array
    {
        return ['userProvider' => \AreskiPeniche\InterShield\Models\AuditableUserModel::class];
    }

    /** Enable the package's custom access-management audit events. */
    public static function AuditLog(): array
    {
        return ['enabledActions' => [
            'intershield.group_saved',
            'intershield.group_deleted',
            'intershield.permission_saved',
            'intershield.permission_deleted',
        ]];
    }
}
