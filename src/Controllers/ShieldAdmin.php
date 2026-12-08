<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Controllers;

use AreskiPeniche\InterShield\Models\UserMetadataModel;
use AreskiPeniche\InterShield\Security\UserManagementPolicy;
use CodeIgniter\Controller;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Authorization\PermissionMatcher;
use CodeIgniter\Shield\Entities\User;
use AreskiPeniche\InterShield\Models\AuditableUserModel as UserModel;
use Throwable;

class ShieldAdmin extends Controller
{
    private function guard(): ?string
    {
        $user = $this->requireLogin();
        if (! $user->can('admin.access')) return $this->forbidden();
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

    private function isPrivilegedUser(User $user): bool
    {
        return UserManagementPolicy::isPrivilegedAssignment(
            $user->getGroups() ?? [],
            $user->getPermissions() ?? [],
            setting('AuthGroups.matrix') ?? [],
        );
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

    private function page(string $title, string $content, array $data = []): string
    {
        return view('AreskiPeniche\\InterShield\\Views\\shield_admin\\layout', ['title' => $title, 'content' => $content, ...$data]);
    }

    public function index(): string { return $this->users(); }

    public function profile(): string
    {
        $user = $this->requireLogin();
        return $this->page('Meu perfil', 'AreskiPeniche\\InterShield\\Views\\shield_admin\\profile', ['user' => $user, 'metadata' => model(UserMetadataModel::class)->valuesFor($user->id)]);
    }

    public function saveProfile()
    {
        $user = $this->requireLogin();
        $user->fill(['username' => trim((string) $this->request->getPost('username'))]);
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
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 100) : '';
        $rawGroup = $this->request->getGet('group');
        $group = is_string($rawGroup) ? trim($rawGroup) : '';
        $status = $this->request->getGet('status');
        $userModel = model(UserModel::class)->withIdentities()->withGroups()->withPermissions();
        if ($search !== '') {
            $identityTable = config('Auth')->tables['identities'];
            $identitySearch = db_connect(config('Auth')->DBGroup)->table($identityTable)
                ->select('user_id')
                ->where('type', Session::ID_TYPE_EMAIL_PASSWORD)
                ->like('secret', $search);
            $userModel->groupStart()->like('username', $search)->orWhereIn('id', $identitySearch)->groupEnd();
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

        $users = $userModel->orderBy('id', 'DESC')->paginate(20, 'users');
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
            'filters' => ['q' => $search, 'group' => $group, 'status' => is_string($status) ? $status : ''],
            'groups' => setting('AuthGroups.groups') ?? [],
        ]);
    }

    public function editUser(?int $id = null): string
    {
        if ($denied = $this->guard()) return $denied;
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
            'isNew' => $id === null,
        ]);
    }

    public function saveUser()
    {
        if ($denied = $this->guard()) return $denied;
        $id = $this->request->getPost('id');
        $model = model(UserModel::class);
        $email = trim((string) $this->request->getPost('email'));
        $data = ['username' => trim((string) $this->request->getPost('username'))];
        $groups = array_values(array_filter((array) $this->request->getPost('groups'), static fn ($value): bool => is_string($value) && $value !== ''));
        $permissions = array_values(array_filter((array) $this->request->getPost('permissions'), static fn ($value): bool => is_string($value) && $value !== ''));
        $matrix = setting('AuthGroups.matrix') ?? [];
        $isNew = $id === null || $id === '';
        $password = (string) $this->request->getPost('password');
        if ($isNew && strlen($password) < 8) return redirect()->back()->withInput()->with('error', 'A senha deve ter ao menos 8 caracteres.');
        if (! $this->canManageAdmins() && UserManagementPolicy::isPrivilegedAssignment($groups, $permissions, $matrix)) return $this->forbidden();

        $user = null;
        if (! $isNew) {
            $user = $model->withIdentities()->withGroups()->withPermissions()->find((int) $id);
            if ($user === null) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
            if (! $this->canManageAdmins() && $this->isPrivilegedUser($user)) return $this->forbidden();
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
        if ($denied = $this->guard()) return $denied;
        $user = model(UserModel::class)->find($id);
        if ($user === null) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($this->isPrivilegedUser($user) && ! $this->canManageAdmins()) return $this->forbidden();
        if (! UserManagementPolicy::canDeactivate(auth()->user()->id, $id, (int) $user->active === 1)) {
            return redirect()->back()->with('error', 'Você não pode desativar sua própria conta.');
        }
        if ((int) $user->active === 1) $user->active = 0; else $user->active = 1;
        model(UserModel::class)->save($user);
        return redirect()->back()->with('message', 'Status atualizado.');
    }

    public function deleteUser(int $id)
    {
        if ($denied = $this->guard()) return $denied;
        $target = model(UserModel::class)->withGroups()->withPermissions()->find($id);
        if ($target === null) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if (! UserManagementPolicy::canDelete(auth()->user()->id, $id)) return redirect()->back()->with('error', 'Não é possível excluir a própria conta.');
        if ($this->isPrivilegedUser($target) && ! $this->canManageAdmins()) return $this->forbidden();
        model(UserModel::class)->delete($id);
        return redirect()->to(site_url('admin/shield/users'))->with('message', 'Usuário excluído.');
    }

    public function access(): string
    {
        if ($denied = $this->guard()) return $denied;
        return $this->page('Grupos e permissões', 'AreskiPeniche\\InterShield\\Views\\shield_admin\\access', [
            'groups' => setting('AuthGroups.groups') ?? [],
            'permissions' => setting('AuthGroups.permissions') ?? [],
            'matrix' => setting('AuthGroups.matrix') ?? [],
            'canManageAccess' => $this->canManageAdmins(),
            'defaultGroup' => setting('AuthGroups.defaultGroup'),
        ]);
    }

    private function accessMutationGuard(): ?string
    {
        if ($denied = $this->guard()) return $denied;
        return $this->canManageAdmins() ? null : $this->forbidden();
    }

    /** @return list<string>|null */
    private function validatedMatrixEntries(array $entries, array $permissions): ?array
    {
        $valid = [];
        foreach ($entries as $entry) {
            if (! is_string($entry) || $entry === '') continue;
            if (! isset($permissions[$entry]) && ! preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*(?:\.\*)?$/', $entry)) return null;
            $valid[] = $entry;
        }
        return array_values(array_unique($valid));
    }

    public function saveGroup()
    {
        if ($denied = $this->accessMutationGuard()) return $denied;
        $alias = strtolower(trim((string) $this->request->getPost('alias')));
        $title = trim((string) $this->request->getPost('title'));
        $description = trim((string) $this->request->getPost('description'));
        $groups = setting('AuthGroups.groups') ?? [];
        $permissions = setting('AuthGroups.permissions') ?? [];
        $matrix = setting('AuthGroups.matrix') ?? [];
        $existingAlias = trim((string) $this->request->getPost('existing_alias'));
        $grants = $this->validatedMatrixEntries((array) $this->request->getPost('matrix'), $permissions);

        if (! preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $alias) || $title === '' || $grants === null) {
            return redirect()->back()->withInput()->with('error', 'Informe um identificador válido, um título e permissões válidas.');
        }
        if ($existingAlias !== '' && ($existingAlias !== $alias || ! isset($groups[$existingAlias]))) {
            return redirect()->back()->with('error', 'O grupo selecionado não existe.');
        }
        if ($existingAlias === '' && isset($groups[$alias])) {
            return redirect()->back()->withInput()->with('error', 'Já existe um grupo com esse identificador.');
        }

        $groups[$alias] = ['title' => $title, 'description' => $description];
        $matrix[$alias] = $grants;
        service('settings')->setMany(['AuthGroups.groups' => $groups, 'AuthGroups.matrix' => $matrix]);

        return redirect()->to(site_url('admin/shield/access'))->with('message', 'Grupo salvo.');
    }

    public function deleteGroup(string $alias)
    {
        if ($denied = $this->accessMutationGuard()) return $denied;
        $groups = setting('AuthGroups.groups') ?? [];
        $matrix = setting('AuthGroups.matrix') ?? [];
        if (! isset($groups[$alias])) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($alias === setting('AuthGroups.defaultGroup')) return redirect()->back()->with('error', 'Não é possível excluir o grupo padrão do Shield.');

        $groupTable = config('Auth')->tables['groups_users'];
        $membershipCount = db_connect(config('Auth')->DBGroup)->table($groupTable)->where('group', $alias)->countAllResults();
        if ($membershipCount > 0) return redirect()->back()->with('error', 'Reatribua os usuários desse grupo antes de excluí-lo.');

        unset($groups[$alias], $matrix[$alias]);
        service('settings')->setMany(['AuthGroups.groups' => $groups, 'AuthGroups.matrix' => $matrix]);
        return redirect()->to(site_url('admin/shield/access'))->with('message', 'Grupo excluído.');
    }

    public function savePermission()
    {
        if ($denied = $this->accessMutationGuard()) return $denied;
        $permission = strtolower(trim((string) $this->request->getPost('permission')));
        $description = trim((string) $this->request->getPost('description'));
        $permissions = setting('AuthGroups.permissions') ?? [];
        if (! preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/', $permission) || $description === '') {
            return redirect()->back()->withInput()->with('error', 'Informe uma chave de permissão válida e sua descrição.');
        }
        if (isset($permissions[$permission])) return redirect()->back()->withInput()->with('error', 'Essa permissão já existe.');
        $permissions[$permission] = $description;
        setting('AuthGroups.permissions', $permissions);
        return redirect()->to(site_url('admin/shield/access'))->with('message', 'Permissão adicionada.');
    }

    public function deletePermission(string $permission)
    {
        if ($denied = $this->accessMutationGuard()) return $denied;
        $permissions = setting('AuthGroups.permissions') ?? [];
        $matrix = setting('AuthGroups.matrix') ?? [];
        if (! isset($permissions[$permission])) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if (in_array($permission, ['admin.access', 'users.manage-admins'], true)) {
            return redirect()->back()->with('error', 'Essa permissão é reservada ao controle administrativo do InterShield.');
        }

        $permissionsTable = config('Auth')->tables['permissions_users'];
        $assignmentCount = db_connect(config('Auth')->DBGroup)->table($permissionsTable)->where('permission', $permission)->countAllResults();
        if ($assignmentCount > 0) return redirect()->back()->with('error', 'Remova a permissão das contas antes de excluí-la.');
        foreach ($matrix as $group => $grants) {
            foreach ($grants as $grant) {
                if ($grant !== $permission && PermissionMatcher::matches($permission, [$grant])) {
                    return redirect()->back()->with('error', 'Remova a regra ampla ' . $grant . ' do grupo ' . $group . ' antes de excluir esta permissão.');
                }
            }
        }

        unset($permissions[$permission]);
        foreach ($matrix as $group => $grants) $matrix[$group] = array_values(array_diff($grants, [$permission]));
        service('settings')->setMany(['AuthGroups.permissions' => $permissions, 'AuthGroups.matrix' => $matrix]);
        return redirect()->to(site_url('admin/shield/access'))->with('message', 'Permissão excluída.');
    }
}
