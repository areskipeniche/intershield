<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Controllers;

use AreskiPeniche\InterShield\Models\UserMetadataModel;
use AreskiPeniche\InterShield\Security\UserManagementPolicy;
use AreskiPeniche\InterShield\Services\ShieldAccessManager;
use AreskiPeniche\InterShield\Services\ShieldAccessLinkService;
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

    private function requiresPasswordReset(User $user): bool
    {
        $identity = $user->getEmailIdentity();
        return $identity !== null && (bool) $identity->force_reset;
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
        return $this->page('Meu perfil', 'AreskiPeniche\\InterShield\\Views\\shield_admin\\profile', ['user' => $user, 'metadata' => model(UserMetadataModel::class)->valuesFor($user->id), 'metadataFields' => (new UserMetadataSchema())->fields(), 'requiresPasswordReset' => $this->requiresPasswordReset($user)]);
    }

    public function saveProfile()
    {
        $user = $this->requireLogin();
        $metadataErrors = $this->metadataErrors();
        if ($metadataErrors !== []) return redirect()->back()->withInput()->with('errors', $metadataErrors);
        $username = trim((string) $this->request->getPost('username'));
        $inputErrors = $this->validateInput(['username' => $username], ['username' => config('Auth')->usernameValidationRules]);
        if ($inputErrors !== []) return redirect()->back()->withInput()->with('errors', $inputErrors);
        $newPassword = (string) $this->request->getPost('new_password');
        $passwordResetRequired = $this->requiresPasswordReset($user);
        if ($newPassword !== '') {
            $passwordErrors = $this->validateInput(
                ['new_password' => $newPassword, 'new_password_confirm' => (string) $this->request->getPost('new_password_confirm')],
                [
                    'new_password' => ['label' => 'Nova senha', 'rules' => ['required', 'min_length[' . config('Auth')->minimumPasswordLength . ']']],
                    'new_password_confirm' => ['label' => 'Confirmação da senha', 'rules' => ['required', 'matches[new_password]']],
                ],
            );
            if ($passwordErrors !== []) return redirect()->back()->withInput()->with('errors', $passwordErrors);
            $identity = $user->getEmailIdentity();
            if ($identity === null) return redirect()->back()->with('error', 'A conta não possui identidade de senha para atualizar.');
            if (! $passwordResetRequired && ! service('passwords')->verify((string) $this->request->getPost('current_password'), (string) $identity->secret2)) {
                return redirect()->back()->withInput()->with('errors', ['current_password' => 'A senha atual está incorreta.']);
            }
            $user->setPassword($newPassword);
        }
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
            if ($newPassword !== '' && $passwordResetRequired) $user->undoForcePasswordReset();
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
            'magicLinksEnabled' => (bool) setting('Auth.allowMagicLinkLogins'),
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
        $accountDetails = null;
        if ($id !== null) {
            $lastLogin = $user->lastLogin();
            $accountDetails = [
                'lastLogin' => $lastLogin?->date ?? null,
                'authenticationMethods' => array_values(array_unique(array_map(
                    static fn ($identity): string => match ((string) $identity->type) {
                        Session::ID_TYPE_EMAIL_PASSWORD => 'E-mail e senha',
                        Session::ID_TYPE_MAGIC_LINK => 'Link mágico',
                        'access_token' => 'Token de acesso',
                        Session::ID_TYPE_EMAIL_ACTIVATE => 'Ativação por e-mail',
                        Session::ID_TYPE_EMAIL_2FA => 'Autenticação de dois fatores por e-mail',
                        default => ucwords(str_replace(['_', '-'], ' ', (string) $identity->type)),
                    },
                    $user->getIdentities(),
                ))),
                'pendingShieldAction' => count(array_intersect(
                    array_map(static fn ($identity): string => (string) $identity->type, $user->getIdentities()),
                    ['email_activate', 'email_2fa'],
                )) > 0,
                'requiresPasswordReset' => $user->requiresPasswordReset(),
            ];
        }
        return $this->page($id ? 'Editar usuário' : 'Novo usuário', 'AreskiPeniche\\InterShield\\Views\\shield_admin\\user_form', [
            'user' => $user,
            'groups' => array_keys(setting('AuthGroups.groups') ?? []),
            'permissions' => array_keys(setting('AuthGroups.permissions') ?? []),
            'metadata' => $id ? model(UserMetadataModel::class)->valuesFor($id) : [],
            'metadataFields' => (new UserMetadataSchema())->fields(),
            'isNew' => $id === null,
            'accountDetails' => $accountDetails,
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

    public function userActivity(int $id): string
    {
        if ($denied = $this->guard(config('InterShield')->userManagementPermission)) return $denied;
        $user = model(UserModel::class)->withIdentities()->withGroups()->withPermissions()->find($id);
        if ($user === null) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($this->isPrivilegedUser($user) && ! $this->canManageAdmins()) return $this->forbidden();

        $page = max(1, (int) $this->request->getGet('page'));
        $activity = service('auditLog')->searchPage([
            'record_id' => (string) $id,
            'table_name' => config('Auth')->tables['users'],
        ], $page, 25, db_connect(config('Auth')->DBGroup));

        return $this->page('Atividade de ' . $user->username, 'AreskiPeniche\\InterShield\\Views\\shield_admin\\user_activity', [
            'user' => $user,
            'activity' => $activity,
        ]);
    }

    public function sendAccessLink(int $id)
    {
        if ($denied = $this->guard(config('InterShield')->userManagementPermission)) return $denied;
        $user = model(UserModel::class)->find($id);
        if ($user === null) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($this->isPrivilegedUser($user) && ! $this->canManageAdmins()) return $this->forbidden();

        if ($user->getEmailIdentity() === null) return redirect()->back()->with('error', 'A conta não possui identidade de senha para enviar um link de redefinição.');
        $alreadyRequiresReset = $this->requiresPasswordReset($user);
        if (! $alreadyRequiresReset) $user->forcePasswordReset();
        $result = (new ShieldAccessLinkService())->send($user);
        if (! $result['success'] && ! $alreadyRequiresReset) $user->undoForcePasswordReset();
        return redirect()->back()->with($result['success'] ? 'message' : 'error', $result['message']);
    }

    public function bulkUsers()
    {
        if ($denied = $this->guard(config('InterShield')->userManagementPermission)) return $denied;
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $this->request->getPost('user_ids')), static fn (int $id): bool => $id > 0)));
        $operation = (string) $this->request->getPost('operation');
        $groupAlias = trim((string) $this->request->getPost('group'));
        if ($ids === [] || ! in_array($operation, ['activate', 'deactivate', 'add_group'], true)) {
            return redirect()->back()->with('error', 'Selecione usuários e uma ação válida.');
        }
        $groups = setting('AuthGroups.groups') ?? [];
        if ($operation === 'add_group' && ! isset($groups[$groupAlias])) {
            return redirect()->back()->with('error', 'Selecione um grupo válido.');
        }

        $model = model(UserModel::class);
        $targets = $model->withIdentities()->withGroups()->withPermissions()->whereIn('id', $ids)->findAll();
        if (count($targets) !== count($ids)) return redirect()->back()->with('error', 'Um ou mais usuários não foram encontrados.');
        foreach ($targets as $user) {
            if (! $this->canManageAdmins() && $this->isPrivilegedUser($user)) return $this->forbidden();
            if ($operation === 'deactivate' && (string) $user->id === (string) auth()->user()->id) {
                return redirect()->back()->with('error', 'A operação em lote não pode desativar sua própria conta.');
            }
            if ($operation === 'add_group' && ! $this->canManageAdmins()) {
                $nextGroups = array_values(array_unique([...($user->getGroups() ?? []), $groupAlias]));
                if (UserManagementPolicy::isPrivilegedAssignment($nextGroups, $user->getPermissions() ?? [], setting('AuthGroups.matrix') ?? [])) return $this->forbidden();
            }
        }

        if ($operation === 'deactivate') {
            $activeManagers = model(UserModel::class)->withGroups()->withPermissions()->where('active', 1)->findAll();
            $managerIds = [];
            foreach ($activeManagers as $manager) {
                if (UserManagementPolicy::isAdminManagerAssignment($manager->getGroups() ?? [], $manager->getPermissions() ?? [], setting('AuthGroups.matrix') ?? [])) {
                    $managerIds[] = (string) $manager->id;
                }
            }
            $remainingManagers = array_diff($managerIds, array_map('strval', $ids));
            if ($managerIds !== [] && $remainingManagers === []) return redirect()->back()->with('error', 'Mantenha ao menos um usuário ativo com users.manage-admins.');
        }

        $db = db_connect(config('Auth')->DBGroup);
        $db->transBegin();
        try {
            foreach ($targets as $user) {
                if ($operation === 'add_group') {
                    $user->addGroup($groupAlias);
                } else {
                    $user->active = $operation === 'activate' ? 1 : 0;
                    if (! $model->save($user)) throw new \RuntimeException('Não foi possível atualizar o usuário ' . $user->id . '.');
                }
            }
            if (! $db->transCommit()) throw new \RuntimeException('Não foi possível confirmar a operação em lote.');
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }

        return redirect()->to(site_url('admin/shield/users'))->with('message', count($targets) . ' usuário(s) atualizado(s).');
    }

    public function exportUsers()
    {
        if ($denied = $this->guard(config('InterShield')->userManagementPermission)) return $denied;
        $limit = max(1, min(50000, config('InterShield')->maxCsvExportRows));
        $model = model(UserModel::class)->withIdentities()->withGroups();
        $rows = [];
        for ($page = 1; count($rows) < $limit; $page++) {
            $batch = $model->paginate(min(500, $limit - count($rows)), 'csv-export', $page);
            if ($batch === []) break;
            foreach ($batch as $user) {
                $rows[] = [$user->id, $user->username, $user->email, (int) $user->active, implode('|', $user->getGroups() ?? [])];
            }
            if (count($batch) < 500) break;
        }

        $stream = fopen('php://temp', 'w+');
        $safeCell = static function (mixed $value): mixed {
            if (! is_string($value)) return $value;
            return preg_match('/^[\s]*[=+@-]/u', $value) === 1 ? "'" . $value : $value;
        };
        fputcsv($stream, ['id', 'username', 'email', 'active', 'groups']);
        foreach ($rows as $row) fputcsv($stream, array_map($safeCell, $row));
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        return $this->response->download('intershield-users.csv', (string) $csv)->setContentType('text/csv; charset=UTF-8');
    }

    public function importUsers()
    {
        if ($denied = $this->guard(config('InterShield')->userManagementPermission)) return $denied;
        if (! setting('Auth.allowMagicLinkLogins')) {
            return redirect()->back()->with('error', 'Ative os links mágicos do Shield antes de importar: as contas importadas precisam receber o link de acesso para definir a senha.');
        }
        $file = $this->request->getFile('csv_file');
        if ($file === null || ! $file->isValid() || strtolower($file->getClientExtension()) !== 'csv') {
            return redirect()->back()->with('error', 'Envie um arquivo CSV válido.');
        }
        $handle = fopen($file->getTempName(), 'r');
        if ($handle === false) return redirect()->back()->with('error', 'Não foi possível ler o arquivo CSV.');
        $header = fgetcsv($handle);
        if (is_array($header) && isset($header[0])) $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        if (is_array($header)) $header = array_map(static fn ($column): string => trim((string) $column), $header);
        if (! is_array($header) || count($header) !== count(array_unique($header)) || ! in_array('username', $header, true) || ! in_array('email', $header, true)) {
            fclose($handle);
            return redirect()->back()->with('error', 'O CSV deve conter as colunas username e email.');
        }
        $rows = [];
        $maximumRows = max(1, min(10000, config('InterShield')->maxCsvImportRows));
        while (($row = fgetcsv($handle)) !== false) {
            if (count($rows) >= $maximumRows) {
                fclose($handle);
                return redirect()->back()->with('error', 'O CSV excede o limite de linhas permitido.');
            }
            if ($row === [null] || count($row) === 1 && trim((string) $row[0]) === '') continue;
            if (count($row) !== count($header)) {
                fclose($handle);
                return redirect()->back()->with('error', 'O CSV possui uma linha com quantidade incorreta de colunas.');
            }
            $rows[] = array_combine($header, $row);
        }
        fclose($handle);
        if ($rows === []) return redirect()->back()->with('error', 'O CSV não contém usuários para importar.');

        $knownGroups = setting('AuthGroups.groups') ?? [];
        $prepared = [];
        foreach ($rows as $index => $row) {
            $values = ['username' => trim((string) $row['username']), 'email' => trim((string) $row['email'])];
            $errors = $this->validateInput($values, [
                'username' => config('Auth')->usernameValidationRules,
                'email' => config('Auth')->emailValidationRules,
            ]);
            $groups = array_values(array_filter(array_map('trim', explode('|', (string) ($row['groups'] ?? '')))));
            foreach ($groups as $group) if (! isset($knownGroups[$group])) $errors['groups'] = 'Grupo inexistente: ' . $group;
            if (! $this->canManageAdmins() && UserManagementPolicy::isPrivilegedAssignment($groups, [], setting('AuthGroups.matrix') ?? [])) $errors['groups'] = 'Somente quem gerencia administradores pode importar grupos privilegiados.';
            if ($errors !== []) return redirect()->back()->with('error', 'Erro na linha ' . ($index + 2) . ': ' . implode(' ', $errors));
            $prepared[] = [$values, $groups];
        }

        helper('text');
        $model = model(UserModel::class);
        $db = db_connect(config('Auth')->DBGroup);
        $db->transBegin();
        try {
            foreach ($prepared as [$values, $groups]) {
                $user = new User(['username' => $values['username']]);
                $user->setEmail($values['email']);
                $user->setPassword(random_string('crypto', 48));
                if (! $model->save($user)) throw new \RuntimeException(implode('; ', $model->errors()));
                $user = $model->find($model->getInsertID());
                if ($user === null) throw new \RuntimeException('Não foi possível recarregar o usuário importado.');
                if ($groups !== []) $user->syncGroups(...$groups);
                $user->forcePasswordReset();
            }
            if (! $db->transCommit()) throw new \RuntimeException('Não foi possível confirmar a importação.');
        } catch (Throwable $exception) {
            $db->transRollback();
            return redirect()->back()->with('error', 'Importação cancelada: ' . $exception->getMessage());
        }
        return redirect()->to(site_url('admin/shield/users'))->with('message', count($prepared) . ' usuário(s) importado(s). Envie links de acesso para concluir a configuração das senhas.');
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
