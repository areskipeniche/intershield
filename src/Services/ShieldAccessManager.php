<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Services;

use AreskiPeniche\InterShield\Models\AuditableUserModel;
use AreskiPeniche\InterShield\Security\UserManagementPolicy;
use CodeIgniter\Shield\Authorization\PermissionMatcher;
use CodeIgniter\Exceptions\PageNotFoundException;

/** Owns persistence and safety rules for Shield groups and permissions. */
final class ShieldAccessManager
{
    /**
     * @param array<string, mixed> $input
     * @return array{success: bool, message: string, preserveInput: bool}
     */
    public function saveGroup(array $input): array
    {
        $alias = strtolower(trim((string) ($input['alias'] ?? '')));
        $title = trim((string) ($input['title'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $groups = setting('AuthGroups.groups') ?? [];
        $permissions = setting('AuthGroups.permissions') ?? [];
        $matrix = setting('AuthGroups.matrix') ?? [];
        $existingAlias = trim((string) ($input['existing_alias'] ?? ''));
        $grants = $this->validatedMatrixEntries((array) ($input['matrix'] ?? []), $permissions);

        if (! preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $alias) || $title === '' || $grants === null) {
            return $this->result(false, 'Informe um identificador válido, um título e permissões válidas.', true);
        }
        if ($existingAlias !== '' && ($existingAlias !== $alias || ! isset($groups[$existingAlias]))) {
            return $this->result(false, 'O grupo selecionado não existe.');
        }
        if ($existingAlias === '' && isset($groups[$alias])) {
            return $this->result(false, 'Já existe um grupo com esse identificador.', true);
        }

        $nextMatrix = $matrix;
        $nextMatrix[$alias] = $grants;
        if ($existingAlias !== ''
            && UserManagementPolicy::isAdminManagerAssignment([$existingAlias], [], $matrix)
            && ! UserManagementPolicy::isAdminManagerAssignment([$alias], [], $nextMatrix)
            && ! $this->hasActiveAdminManager($nextMatrix)) {
            return $this->result(false, 'Mantenha ao menos um usuário ativo com users.manage-admins.');
        }

        $oldGroup = $existingAlias === '' ? [] : ($groups[$alias] ?? []);
        $oldGrants = $existingAlias === '' ? [] : ($matrix[$alias] ?? []);
        $groups[$alias] = ['title' => $title, 'description' => $description];
        service('settings')->setMany(['AuthGroups.groups' => $groups, 'AuthGroups.matrix' => $nextMatrix]);
        $this->auditAccessChange(
            'intershield.group_saved',
            'group',
            $alias,
            ['definition' => $oldGroup, 'permissions' => $oldGrants],
            ['definition' => $groups[$alias], 'permissions' => $grants],
        );

        return $this->result(true, 'Grupo salvo.');
    }

    /** @return array{success: bool, message: string, preserveInput: bool} */
    public function deleteGroup(string $alias): array
    {
        $groups = setting('AuthGroups.groups') ?? [];
        $matrix = setting('AuthGroups.matrix') ?? [];
        if (! isset($groups[$alias])) {
            throw PageNotFoundException::forPageNotFound();
        }
        if ($alias === setting('AuthGroups.defaultGroup')) {
            return $this->result(false, 'Não é possível excluir o grupo padrão do Shield.');
        }

        $groupTable = config('Auth')->tables['groups_users'];
        $membershipCount = db_connect(config('Auth')->DBGroup)->table($groupTable)->where('group', $alias)->countAllResults();
        if ($membershipCount > 0) {
            return $this->result(false, 'Reatribua os usuários desse grupo antes de excluí-lo.');
        }

        $oldGroup = $groups[$alias];
        $oldGrants = $matrix[$alias] ?? [];
        unset($groups[$alias], $matrix[$alias]);
        service('settings')->setMany(['AuthGroups.groups' => $groups, 'AuthGroups.matrix' => $matrix]);
        $this->auditAccessChange('intershield.group_deleted', 'group', $alias, ['definition' => $oldGroup, 'permissions' => $oldGrants], []);

        return $this->result(true, 'Grupo excluído.');
    }

    /** @param array<string, mixed> $input
     * @return array{success: bool, message: string, preserveInput: bool}
     */
    public function savePermission(array $input): array
    {
        $permission = strtolower(trim((string) ($input['permission'] ?? '')));
        $description = trim((string) ($input['description'] ?? ''));
        $permissions = setting('AuthGroups.permissions') ?? [];
        if (! preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/', $permission) || $description === '') {
            return $this->result(false, 'Informe uma chave de permissão válida e sua descrição.', true);
        }
        if (isset($permissions[$permission])) {
            return $this->result(false, 'Essa permissão já existe.', true);
        }

        $permissions[$permission] = $description;
        setting('AuthGroups.permissions', $permissions);
        $this->auditAccessChange('intershield.permission_saved', 'permission', $permission, [], ['description' => $description]);

        return $this->result(true, 'Permissão adicionada.');
    }

    /** @return array{success: bool, message: string, preserveInput: bool} */
    public function deletePermission(string $permission): array
    {
        $permissions = setting('AuthGroups.permissions') ?? [];
        $matrix = setting('AuthGroups.matrix') ?? [];
        if (! isset($permissions[$permission])) {
            throw PageNotFoundException::forPageNotFound();
        }
        if (in_array($permission, ['admin.access', 'users.manage-admins'], true)) {
            return $this->result(false, 'Essa permissão é reservada ao controle administrativo do InterShield.');
        }

        $permissionsTable = config('Auth')->tables['permissions_users'];
        $assignmentCount = db_connect(config('Auth')->DBGroup)->table($permissionsTable)->where('permission', $permission)->countAllResults();
        if ($assignmentCount > 0) {
            return $this->result(false, 'Remova a permissão das contas antes de excluí-la.');
        }
        foreach ($matrix as $group => $grants) {
            foreach ($grants as $grant) {
                if ($grant !== $permission && PermissionMatcher::matches($permission, [$grant])) {
                    return $this->result(false, 'Remova a regra ampla ' . $grant . ' do grupo ' . $group . ' antes de excluir esta permissão.');
                }
            }
        }

        $oldDescription = $permissions[$permission];
        $oldGrants = [];
        foreach ($matrix as $group => $grants) {
            if (in_array($permission, $grants, true)) $oldGrants[$group] = $permission;
        }
        unset($permissions[$permission]);
        foreach ($matrix as $group => $grants) {
            $matrix[$group] = array_values(array_diff($grants, [$permission]));
        }
        service('settings')->setMany(['AuthGroups.permissions' => $permissions, 'AuthGroups.matrix' => $matrix]);
        $this->auditAccessChange('intershield.permission_deleted', 'permission', $permission, ['description' => $oldDescription, 'groups' => $oldGrants], []);

        return $this->result(true, 'Permissão excluída.');
    }

    /** @param array<string, list<string>> $matrix */
    private function hasActiveAdminManager(array $matrix): bool
    {
        $users = model(AuditableUserModel::class)
            ->withGroups()
            ->withPermissions()
            ->where('active', 1)
            ->findAll();

        foreach ($users as $user) {
            if (UserManagementPolicy::isAdminManagerAssignment(
                $user->getGroups() ?? [],
                $user->getPermissions() ?? [],
                $matrix,
            )) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $permissions
     * @return list<string>|null
     */
    private function validatedMatrixEntries(array $entries, array $permissions): ?array
    {
        $valid = [];
        foreach ($entries as $entry) {
            if (! is_string($entry) || $entry === '') {
                continue;
            }
            if (! isset($permissions[$entry]) && ! preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*(?:\.\*)?$/', $entry)) {
                return null;
            }
            $valid[] = $entry;
        }

        return array_values(array_unique($valid));
    }

    /** @param array<string, mixed> $oldValues
     * @param array<string, mixed> $newValues
     */
    private function auditAccessChange(string $action, string $subjectType, string $subjectKey, array $oldValues, array $newValues): void
    {
        $config = config('AuditLog');
        if (! in_array($action, $config->enabledActions, true)) return;
        $db = db_connect(config('Auth')->DBGroup);
        if (! $db->tableExists($config->tableName)) return;

        service('auditLog')->recordCustomAction(
            $action,
            config('Auth')->tables['users'],
            null,
            $newValues,
            ['source' => 'intershield', 'subject_type' => $subjectType, 'subject_key' => $subjectKey],
            $db,
            $oldValues,
        );
    }

    /** @return array{success: bool, message: string, preserveInput: bool} */
    private function result(bool $success, string $message, bool $preserveInput = false): array
    {
        return compact('success', 'message', 'preserveInput');
    }
}
