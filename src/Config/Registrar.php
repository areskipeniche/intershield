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
}
