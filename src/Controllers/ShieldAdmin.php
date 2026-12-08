<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Controllers;

use AreskiPeniche\InterShield\Models\UserMetadataModel;
use CodeIgniter\Controller;
use CodeIgniter\Shield\Entities\User;
use AreskiPeniche\InterShield\Models\AuditableUserModel as UserModel;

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
            redirect()->to('/login')->with('error', 'Faça login para continuar.')->send();
            exit;
        }

        return $user;
    }

    private function forbidden(): string
    {
        service('response')->setStatusCode(403);
        return view('AreskiPeniche\\InterShield\\Views\\shield_admin\\forbidden');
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
        if (! $model->save($user)) return redirect()->back()->withInput()->with('errors', $model->errors());
        model(UserMetadataModel::class)->syncFor($user->id, (array) $this->request->getPost('metadata'));
        return redirect()->to('/profile')->with('message', 'Perfil atualizado.');
    }

    public function users(): string
    {
        if ($denied = $this->guard()) return $denied;
        $users = model(UserModel::class)->withIdentities()->withGroups()->orderBy('id', 'DESC')->paginate(20);
        return $this->page('Usuários', 'AreskiPeniche\\InterShield\\Views\\shield_admin\\users', ['users' => $users, 'pager' => model(UserModel::class)->pager, 'currentUserId' => auth()->user()->id]);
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
        return $this->page($id ? 'Editar usuário' : 'Novo usuário', 'AreskiPeniche\\InterShield\\Views\\shield_admin\\user_form', [
            'user' => $user,
            'groups' => array_keys(config('AuthGroups')->groups),
            'permissions' => array_keys(config('AuthGroups')->permissions),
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
        if ($id === null || $id === '') {
            $password = (string) $this->request->getPost('password');
            if (strlen($password) < 8) return redirect()->back()->withInput()->with('error', 'A senha deve ter ao menos 8 caracteres.');
            $user = new User($data);
            $user->setEmail($email);
            $user->setPassword($password);
            if (! $model->save($user)) return redirect()->back()->withInput()->with('errors', $model->errors());
            $user = $model->find($model->getInsertID());
            if ($user === null) return redirect()->back()->withInput()->with('error', 'Não foi possível criar o usuário.');
        } else {
            $user = $model->withIdentities()->withGroups()->withPermissions()->find((int) $id);
            if ($user === null) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
            $user->fill($data);
            $user->setEmail($email);
            $password = (string) $this->request->getPost('password');
            if ($password !== '') $user->setPassword($password);
            if (! $model->save($user)) return redirect()->back()->withInput()->with('errors', $model->errors());
        }
        $user->syncGroups(...array_values((array) $this->request->getPost('groups')));
        $user->syncPermissions(...array_values((array) $this->request->getPost('permissions')));
        model(UserMetadataModel::class)->syncFor($user->id, (array) $this->request->getPost('metadata'));
        return redirect()->to('/admin/shield/users')->with('message', 'Usuário salvo.');
    }

    public function toggleUser(int $id)
    {
        if ($denied = $this->guard()) return $denied;
        $user = model(UserModel::class)->find($id);
        if ($user === null) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ((string) $id === (string) auth()->user()->id && (int) $user->active === 1) {
            return redirect()->back()->with('error', 'Você não pode desativar sua própria conta.');
        }
        if ((int) $user->active === 1) $user->active = 0; else $user->active = 1;
        model(UserModel::class)->save($user);
        return redirect()->back()->with('message', 'Status atualizado.');
    }

    public function deleteUser(int $id)
    {
        if ($denied = $this->guard()) return $denied;
        if ((string) auth()->user()->id === (string) $id) return redirect()->back()->with('error', 'Não é possível excluir a própria conta.');
        model(UserModel::class)->delete($id);
        return redirect()->to('/admin/shield/users')->with('message', 'Usuário excluído.');
    }

    public function access(): string
    {
        if ($denied = $this->guard()) return $denied;
        return $this->page('Grupos e permissões', 'AreskiPeniche\\InterShield\\Views\\shield_admin\\access', ['groups' => config('AuthGroups')->groups, 'permissions' => config('AuthGroups')->permissions, 'matrix' => config('AuthGroups')->matrix]);
    }

    public function saveGroups()
    {
        if ($denied = $this->guard()) return $denied;
        return redirect()->back()->with('error', 'Grupos e permissões disponíveis são definidos em app/Config/AuthGroups.php; edite a configuração para preservar a fonte oficial do Shield.');
    }
}
