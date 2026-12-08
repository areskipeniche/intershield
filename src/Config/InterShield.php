<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Config;

use CodeIgniter\Config\BaseConfig;

/** Package settings that applications may override in their own Config namespace. */
class InterShield extends BaseConfig
{
    /** @var array<string, array{label?: string, type?: string, rules?: string|array, required?: bool, options?: array}> */
    public array $userMetadataFields = [];

    /** Keep support for metadata keys that are not declared in userMetadataFields. */
    public bool $allowUnconfiguredMetadata = true;

    /** Permissions may be tailored to the host application's roles. */
    public string $userManagementPermission = 'admin.access';
    public string $accessViewPermission = 'admin.access';
    public string $accessManagementPermission = 'users.manage-admins';

    /** Page size choices and maximum search input for the user directory. */
    public array $usersPerPageOptions = [20, 50, 100];
    public int $defaultUsersPerPage = 20;
    public int $maxUserSearchLength = 100;
    public int $maxCsvImportRows = 500;
    public int $maxCsvExportRows = 10000;
}
