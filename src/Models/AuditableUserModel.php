<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Models;

use AuditLog\AuditableModel;
use AreskiPeniche\InterShield\Entities\AuditableUser;
use CodeIgniter\Shield\Models\UserModel;

class AuditableUserModel extends UserModel
{
    use AuditableModel {
        __construct as private initializeAuditableUserModel;
    }

    protected $returnType = AuditableUser::class;

    public function __construct()
    {
        $this->initializeAuditableUserModel();

        // Resolving the AuditLog actor calls auth()->user(), which reads this
        // same model. Auditing that read would recursively resolve the actor.
        $this->afterFind = array_values(array_filter(
            $this->afterFind,
            static fn (string $callback): bool => $callback !== 'auditRead',
        ));
    }
}
