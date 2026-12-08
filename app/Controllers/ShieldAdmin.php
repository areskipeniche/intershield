<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\UserMetadataModel;
use CodeIgniter\Controller;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;

class ShieldAdmin extends Controller
{
    private function guard(): void
    {
        $user = auth()->user();
        if ($user === null) {
            redirect()->to('/login')->with('error', 'Faça login para continuar.')->send();
            exit;
        }
        if (! $user->can('admin.access')) {
            throw \CodeIgniter\HTTP\Exceptions\HTTPException::forForbidden('Acesso administrativo necessário.');
        }
    }

    private function page(string $title, string $content, array $data = []): string
    {
        $this->guard();
        return view('shield_admin/layout', ['title' => $title, 'content' => $content, ...$data]);
    }

    public function index(): string { return $this->users(); }

    public function profile(): string
    {
        $this->guard();
        $user = auth()->user();
        return $this->page('Meu perfil', 'shield_admin/profile', ['user' => $user, 'metadata' => model(UserMetadataModel::class)->valuesFor($user->id)]);
    }

    public function saveProfile()
    {
        $this->guard();
        $user = auth()->user();
        $user->fill(['username' => trim((string) $this->request->getPost('username'))]);
        $model = model(UserModel::class);
        if (! $model->save($user)) return redirect()->back()->withInput()->with('errors', $model->errors());
        model(UserMetadataModel::class)->syncFor($user->id, (array) $this->request->getPost('metadata'));
        return redirect()->to('/admin/shield/profile')->with('message', 'Perfil atualizado.');
    }

    public function users(): string
    {
        $this->guard();
        $users = model(UserModel::class)->withIdentities()->withGroups()->orderBy('id', 'DESC')->paginate(20);
        return $this->page('Usuários', 'shield_admin/users', ['users' => $users, 'pager' => model(UserModel::class)->pager]);
    }

    public function editUser(?int $id = null): string
    {
        $this->guard();
        $model = model(UserModel::class);
        $user = $id === null ? new User() : $model->withIdentities()->withGroups()->withPermissions()->find($id);
        if ($user === null) throw \CodeIgniter\HTTP\Exceptions\HTTPException::forPageNotFound();
        return $this->page($id ? 'Editar usuário' : 'Novo usuário', 'shield_admin/user_form', [
            'user' => $user,
            'groups' => array_keys(config('AuthGroups')->groups),
            'permissions' => array_keys(config('AuthGroups')->permissions),
            'metadata' => $id ? model(UserMetadataModel::class)->valuesFor($id) : [],
        ]);
    }

    public function saveUser()
    {
        $this->guard();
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
            $model->save($user);
            $user = $model->find($model->getInsertID());
        } else {
            $user = $model->withIdentities()->withGroups()->withPermissions()->find((int) $id);
            if ($user === null) throw \CodeIgniter\HTTP\Exceptions\HTTPException::forPageNotFound();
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
        $this->guard();
        $user = model(UserModel::class)->find($id);
        if ($user === null) throw \CodeIgniter\HTTP\Exceptions\HTTPException::forPageNotFound();
        if ((int) $user->active === 1) $user->active = 0; else $user->active = 1;
        model(UserModel::class)->save($user);
        return redirect()->back()->with('message', 'Status atualizado.');
    }

    public function deleteUser(int $id)
    {
        $this->guard();
        if ((string) auth()->user()->id === (string) $id) return redirect()->back()->with('error', 'Não é possível excluir a própria conta.');
        model(UserModel::class)->delete($id);
        return redirect()->to('/admin/shield/users')->with('message', 'Usuário excluído.');
    }

    public function access(): string
    {
        $this->guard();
        return $this->page('Grupos e permissões', 'shield_admin/access', ['groups' => config('AuthGroups')->groups, 'permissions' => config('AuthGroups')->permissions, 'matrix' => config('AuthGroups')->matrix]);
    }

    public function saveGroups()
    {
        $this->guard();
        return redirect()->back()->with('error', 'Grupos e permissões disponíveis são definidos em app/Config/AuthGroups.php; edite a configuração para preservar a fonte oficial do Shield.');
    }
}
