<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Controllers;

use AreskiPeniche\InterShield\Models\UserMetadataModel;
use AreskiPeniche\InterShield\Security\UserManagementPolicy;
use AreskiPeniche\InterShield\Services\ShieldAccessManager;
use AreskiPeniche\InterShield\Services\UserMetadataSchema;
use CodeIgniter\Controller;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use AreskiPeniche\InterShield\Models\AuditableUserModel as UserModel;
use Throwable;

class ShieldAdmin extends Controller
{
    private function guard(?string $permission = null): ?string
    {
        $user = $this->requireLogin();
        $permission ??= config('InterShield')->userManagementPermission;
        if (! $user->can($permission)) return $this->forbidden();
        return null;
    }

    private function requireLogin()
    {
        $user = auth()->user();
        if ($user === null) {
            $response = redirect()->to(site_url('login'))->with('error', 'Faça login para continuar.');
            throw new \CodeIgniter\HTTP\Exceptions\RedirectException($response);
        }

        return $user;
    }

    private function forbidden(): string
    {
        service('response')->setStatusCode(403);
        return view('AreskiPeniche\\InterShield\\Views\\shield_admin\\forbidden');
    }

    private function canManageAdmins(): bool
    {
        return auth()->user()->can('users.manage-admins');
    }

    private function canManageAccess(): bool
    {
        return auth()->user()->can(config('InterShield')->accessManagementPermission);
    }

    private function isPrivilegedUser(User $user): bool
    {
        return UserManagementPolicy::isPrivilegedAssignment(
            $user->getGroups() ?? [],
            $user->getPermissions() ?? [],
            setting('AuthGroups.matrix') ?? [],
        );
    }

    private function hasAnotherActiveAdminManager(int|string $excludedUserId, array $matrix): bool
    {
        $users = model(UserModel::class)
            ->withGroups()
            ->withPermissions()
            ->where('active', 1)
            ->findAll();

        foreach ($users as $user) {
            if ((string) $user->id === (string) $excludedUserId) {
                continue;
            }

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

    private function removingLastAdminManager(User $user, array $groups, array $permissions, array $matrix): bool
    {
        if ((int) $user->active !== 1 || ! UserManagementPolicy::isAdminManagerAssignment(
            $user->getGroups() ?? [],
            $user->getPermissions() ?? [],
            setting('AuthGroups.matrix') ?? [],
        )) {
            return false;
        }

        if (UserManagementPolicy::isAdminManagerAssignment($groups, $permissions, $matrix)) {
            return false;
        }

        return ! $this->hasAnotherActiveAdminManager($user->id, $matrix);
    }

    private function syncPostedMetadata(int|string $userId): void
    {
        $metadata = (array) $this->request->getPost('metadata');
        $newKey = trim((string) $this->request->getPost('new_metadata_key'));
        if ($newKey !== '') $metadata[$newKey] = $this->request->getPost('new_metadata_value');

        $metadataModel = model(UserMetadataModel::class);
        $metadataModel->syncFor($userId, $metadata);
        $metadataModel->deleteFor($userId, (array) $this->request->getPost('metadata_delete'));
    }

    private function metadataErrors(): array
    {
        $metadata = (array) $this->request->getPost('metadata');
        $newKey = trim((string) $this->request->getPost('new_metadata_key'));
        if ($newKey !== '') $metadata[$newKey] = $this->request->getPost('new_metadata_value');
        return (new UserMetadataSchema())->validate($metadata, (array) $this->request->getPost('metadata_delete'));
    }

    /** @param array<string, mixed> $data
     * @param array<string, array{label?: string, rules?: array|string}> $rules
     * @return array<string, string>
     */
    private function validateInput(array $data, array $rules): array
    {
        $validation = service('validation');
        $validation->reset();
        $validation->setRules($rules);
        return $validation->run($data) ? [] : $validation->getErrors();
    }

    private function page(string $title, string $content, array $data = []): string
    {
        return view('AreskiPeniche\\InterShield\\Views\\shield_admin\\layout', ['title' => $title, 'content' => $content, ...$data]);
    }

    public function index(): string { return $this->users(); }

    public function profile(): string
    {
        $user = $this->requireLogin();
        return $this->page('Meu perfil', 'AreskiPeniche\\InterShield\\Views\\shield_admin\\profile', ['user' => $user, 'metadata' => model(UserMetadataModel::class)->valuesFor($user->id), 'metadataFields' => (new UserMetadataSchema())->fields()]);
    }

    public function saveProfile()
    {
        $user = $this->requireLogin();
        $metadataErrors = $this->metadataErrors();
        if ($metadataErrors !== []) return redirect()->back()->withInput()->with('errors', $metadataErrors);
        $username = trim((string) $this->request->getPost('username'));
        $inputErrors = $this->validateInput(['username' => $username], ['username' => config('Auth')->usernameValidationRules]);
        if ($inputErrors !== []) return redirect()->back()->withInput()->with('errors', $inputErrors);
        $user->fill(['username' => $username]);
        $model = model(UserModel::class);
        $db = db_connect(config('Auth')->DBGroup);
        $db->transBegin();
        try {
            if (! $model->save($user)) {
                $db->transRollback();
                return redirect()->back()->withInput()->with('errors', $model->errors());
            }
            $this->syncPostedMetadata($user->id);
            if (! $db->transCommit()) throw new \RuntimeException('Não foi possível confirmar a atualização do perfil.');
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
        return redirect()->to(site_url('profile'))->with('message', 'Perfil atualizado.');
    }

    public function users(): string
    {
        if ($denied = $this->guard()) return $denied;
        $rawSearch = $this->request->getGet('q');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, min(500, max(1, config('InterShield')->maxUserSearchLength))) : '';
        $rawGroup = $this->request->getGet('group');
        $group = is_string($rawGroup) ? trim($rawGroup) : '';
        $status = $this->request->getGet('status');
        $pageOptions = array_values(array_unique(array_filter(
            array_map('intval', config('InterShield')->usersPerPageOptions),
            static fn (int $size): bool => $size > 0 && $size <= 500,
        )));
        if ($pageOptions === []) $pageOptions = [20];
        $defaultPageSize = (int) config('InterShield')->defaultUsersPerPage;
        if (! in_array($defaultPageSize, $pageOptions, true)) $defaultPageSize = $pageOptions[0];
        $requestedPageSize = $this->request->getGet('perPage');
        $perPage = is_numeric($requestedPageSize) && in_array((int) $requestedPageSize, $pageOptions, true)
            ? (int) $requestedPageSize
            : $defaultPageSize;
        $sortOptions = ['id', 'username', 'active'];
        $sortInput = $this->request->getGet('sort');
        $sort = is_string($sortInput) && in_array($sortInput, $sortOptions, true) ? $sortInput : 'id';
        $directionInput = strtolower((string) $this->request->getGet('direction'));
        $direction = in_array($directionInput, ['asc', 'desc'], true) ? strtoupper($directionInput) : 'DESC';
        $userModel = model(UserModel::class)->withIdentities()->withGroups()->withPermissions();
        if ($search !== '') {
            $identityTable = config('Auth')->tables['identities'];
            $identitySearch = db_connect(config('Auth')->DBGroup)->table($identityTable)
                ->select('user_id')
                ->where('type', Session::ID_TYPE_EMAIL_PASSWORD)
                ->like('secret', $search, 'after');
            $userModel->groupStart()->like('username', $search, 'after')->orWhereIn('id', $identitySearch)->groupEnd();
        }
        if ($group !== '') {
            if (array_key_exists($group, setting('AuthGroups.groups') ?? [])) {
                $groupTable = config('Auth')->tables['groups_users'];
                $groupUsers = db_connect(config('Auth')->DBGroup)->table($groupTable)->select('user_id')->where('group', $group);
                $userModel->whereIn('id', $groupUsers);
            } else {
                $userModel->where('id', 0);
            }
        }
        if ($status === 'active') $userModel->where('active', 1);
        elseif ($status === 'inactive') $userModel->where('active', 0);

        $users = $userModel->orderBy($sort, $direction)->paginate($perPage, 'users');
        $protectedUserIds = [];
        if (! $this->canManageAdmins()) {
            foreach ($users as $user) {
                if ($this->isPrivilegedUser($user)) $protectedUserIds[] = (string) $user->id;
            }
        }
        return $this->page('Usuários', 'AreskiPeniche\\InterShield\\Views\\shield_admin\\users', [
            'users' => $users,
            'pager' => $userModel->pager,
            'currentUserId' => auth()->user()->id,
            'protectedUserIds' => $protectedUserIds,
            'filters' => ['q' => $search, 'group' => $group, 'status' => is_string($status) ? $status : '', 'perPage' => $perPage, 'sort' => $sort, 'direction' => strtolower($direction)],
            'pageSizeOptions' => $pageOptions,
            'groups' => setting('AuthGroups.groups') ?? [],
        ]);
    }

    public function editUser(?int $id = null): string
    {
        if ($denied = $this->guard(config('InterShield')->userManagementPermission)) return $denied;
        $model = model(UserModel::class);
        if ($id === null) {
            $user = new User();
            $user->setGroupsCache([]);
            $user->setPermissionsCache([]);
        } else {
            $user = $model->withIdentities()->withGroups()->withPermissions()->find($id);
        }
        if ($user === null) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($id !== null && $this->isPrivilegedUser($user) && ! $this->canManageAdmins()) return $this->forbidden();
        return $this->page($id ? 'Editar usuário' : 'Novo usuário', 'AreskiPeniche\\InterShield\\Views\\shield_admin\\user_form', [
            'user' => $user,
            'groups' => array_keys(setting('AuthGroups.groups') ?? []),
            'permissions' => array_keys(setting('AuthGroups.permissions') ?? []),
            'metadata' => $id ? model(UserMetadataModel::class)->valuesFor($id) : [],
            'metadataFields' => (new UserMetadataSchema())->fields(),
            'isNew' => $id === null,
        ]);
    }

    public function saveUser()
    {
        if ($denied = $this->guard(config('InterShield')->userManagementPermission)) return $denied;
        $id = $this->request->getPost('id');
        $model = model(UserModel::class);
        $email = trim((string) $this->request->getPost('email'));
        $data = ['username' => trim((string) $this->request->getPost('username'))];
        $groups = array_values(array_filter((array) $this->request->getPost('groups'), static fn ($value): bool => is_string($value) && $value !== ''));
        $permissions = array_values(array_filter((array) $this->request->getPost('permissions'), static fn ($value): bool => is_string($value) && $value !== ''));
        $matrix = setting('AuthGroups.matrix') ?? [];
        $isNew = $id === null || $id === '';
        $password = (string) $this->request->getPost('password');
        $metadataErrors = $this->metadataErrors();
        if ($metadataErrors !== []) return redirect()->back()->withInput()->with('errors', $metadataErrors);
        $userRules = [
            'username' => config('Auth')->usernameValidationRules,
            'email' => config('Auth')->emailValidationRules,
        ];
        $userValues = ['username' => $data['username'], 'email' => $email];
        if ($isNew || $password !== '') {
            $minimumPasswordLength = config('Auth')->minimumPasswordLength;
            $userRules['password'] = [
                'label' => 'Senha',
                'rules' => [$isNew ? 'required' : 'permit_empty', 'min_length[' . $minimumPasswordLength . ']'],
            ];
            $userValues['password'] = $password;
        }
        $inputErrors = $this->validateInput($userValues, $userRules);
        if ($inputErrors !== []) return redirect()->back()->withInput()->with('errors', $inputErrors);
        if (! $this->canManageAdmins() && UserManagementPolicy::isPrivilegedAssignment($groups, $permissions, $matrix)) return $this->forbidden();

        $user = null;
        if (! $isNew) {
            $user = $model->withIdentities()->withGroups()->withPermissions()->find((int) $id);
            if ($user === null) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
            if (! $this->canManageAdmins() && $this->isPrivilegedUser($user)) return $this->forbidden();
            if ($this->removingLastAdminManager($user, $groups, $permissions, $matrix)) {
                return redirect()->back()->with('error', 'Mantenha ao menos um usuário ativo com users.manage-admins.');
            }
        }

        $db = db_connect(config('Auth')->DBGroup);
        $db->transBegin();
        try {
            if ($isNew) {
                $user = new User($data);
                $user->setEmail($email);
                $user->setPassword($password);
            } else {
                $user->fill($data);
                $user->setEmail($email);
                if ($password !== '') $user->setPassword($password);
            }

            if (! $model->save($user)) {
                $db->transRollback();
                return redirect()->back()->withInput()->with('errors', $model->errors());
            }
            if ($isNew) {
                $user = $model->find($model->getInsertID());
                if ($user === null) {
                    $db->transRollback();
                    return redirect()->back()->withInput()->with('error', 'Não foi possível criar o usuário.');
                }
            }

            $user->syncGroups(...$groups);
            $user->syncPermissions(...$permissions);
            $this->syncPostedMetadata($user->id);
            if (! $db->transCommit()) throw new \RuntimeException('Não foi possível confirmar as alterações do usuário.');
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
        return redirect()->to(site_url('admin/shield/users'))->with('message', 'Usuário salvo.');
    }

    public function toggleUser(int $id)
    {
        if ($denied = $this->guard(config('InterShield')->userManagementPermission)) return $denied;
        $user = model(UserModel::class)->find($id);
        if ($user === null) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($this->isPrivilegedUser($user) && ! $this->canManageAdmins()) return $this->forbidden();
        if (! UserManagementPolicy::canDeactivate(auth()->user()->id, $id, (int) $user->active === 1)) {
            return redirect()->back()->with('error', 'Você não pode desativar sua própria conta.');
        }
        $matrix = setting('AuthGroups.matrix') ?? [];
        if ((int) $user->active === 1
            && UserManagementPolicy::isAdminManagerAssignment($user->getGroups() ?? [], $user->getPermissions() ?? [], $matrix)
            && ! $this->hasAnotherActiveAdminManager($id, $matrix)) {
            return redirect()->back()->with('error', 'Mantenha ao menos um usuário ativo com users.manage-admins.');
        }
        if ((int) $user->active === 1) $user->active = 0; else $user->active = 1;
        model(UserModel::class)->save($user);
        return redirect()->back()->with('message', 'Status atualizado.');
    }

    public function deleteUser(int $id)
    {
        if ($denied = $this->guard(config('InterShield')->userManagementPermission)) return $denied;
        $target = model(UserModel::class)->withGroups()->withPermissions()->find($id);
        if ($target === null) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if (! UserManagementPolicy::canDelete(auth()->user()->id, $id)) return redirect()->back()->with('error', 'Não é possível excluir a própria conta.');
        if ($this->isPrivilegedUser($target) && ! $this->canManageAdmins()) return $this->forbidden();
        $matrix = setting('AuthGroups.matrix') ?? [];
        if ((int) $target->active === 1
            && UserManagementPolicy::isAdminManagerAssignment($target->getGroups() ?? [], $target->getPermissions() ?? [], $matrix)
            && ! $this->hasAnotherActiveAdminManager($id, $matrix)) {
            return redirect()->back()->with('error', 'Mantenha ao menos um usuário ativo com users.manage-admins.');
        }
        model(UserModel::class)->delete($id);
        return redirect()->to(site_url('admin/shield/users'))->with('message', 'Usuário excluído.');
    }

    public function access(): string
    {
        if ($denied = $this->guard(config('InterShield')->accessViewPermission)) return $denied;
        return $this->page('Grupos e permissões', 'AreskiPeniche\\InterShield\\Views\\shield_admin\\access', [
            'groups' => setting('AuthGroups.groups') ?? [],
            'permissions' => setting('AuthGroups.permissions') ?? [],
            'matrix' => setting('AuthGroups.matrix') ?? [],
            'canManageAccess' => $this->canManageAccess(),
            'defaultGroup' => setting('AuthGroups.defaultGroup'),
        ]);
    }

    private function accessMutationGuard(): ?string
    {
        if ($denied = $this->guard(config('InterShield')->accessViewPermission)) return $denied;
        return $this->canManageAccess() ? null : $this->forbidden();
    }

    public function saveGroup()
    {
        if ($denied = $this->accessMutationGuard()) return $denied;
        return $this->accessMutationResponse((new ShieldAccessManager())->saveGroup((array) $this->request->getPost()));
    }

    public function deleteGroup(string $alias)
    {
        if ($denied = $this->accessMutationGuard()) return $denied;
        return $this->accessMutationResponse((new ShieldAccessManager())->deleteGroup($alias));
    }

    public function savePermission()
    {
        if ($denied = $this->accessMutationGuard()) return $denied;
        return $this->accessMutationResponse((new ShieldAccessManager())->savePermission((array) $this->request->getPost()));
    }

    public function deletePermission(string $permission)
    {
        if ($denied = $this->accessMutationGuard()) return $denied;
        return $this->accessMutationResponse((new ShieldAccessManager())->deletePermission($permission));
    }

    private function accessMutationResponse(array $result)
    {
        $response = $result['success']
            ? redirect()->to(site_url('admin/shield/access'))
            : redirect()->back();
        if ($result['preserveInput']) $response->withInput();
        return $response->with($result['success'] ? 'message' : 'error', $result['message']);
    }
}
