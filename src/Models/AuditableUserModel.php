<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Models;

use AuditLog\AuditableModel;
use AreskiPeniche\InterShield\Entities\AuditableUser;
use CodeIgniter\Shield\Models\UserModel;

class AuditableUserModel extends UserModel
{
    use AuditableModel;

    protected $returnType = AuditableUser::class;
}
