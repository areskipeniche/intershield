<form method="post" action="<?= site_url('profile') ?>" class="card card-body gap-3"><?= csrf_field() ?>
    <?php $validationErrors = $validationErrors ?? []; $requiresPasswordReset = $requiresPasswordReset ?? false; ?>
    <div><label class="form-label">Nome de usuário</label><input class="form-control <?= isset($validationErrors['username']) ? 'is-invalid' : '' ?>" name="username" value="<?= esc(old('username', $user->username)) ?>" required><?php if (isset($validationErrors['username'])): ?><div class="invalid-feedback"><?= esc($validationErrors['username']) ?></div><?php endif ?></div>
    <div><label class="form-label">E-mail</label><input class="form-control" value="<?= esc($user->email) ?>" disabled></div>
    <?php if ($requiresPasswordReset): ?><div class="alert alert-warning">Defina uma nova senha para concluir a redefinição solicitada.</div><?php endif ?>
    <fieldset class="border rounded p-3"><legend class="float-none w-auto px-2 h6">Alterar senha</legend>
        <?php if (! $requiresPasswordReset): ?><div class="mb-2"><label class="form-label">Senha atual</label><input type="password" class="form-control <?= isset($validationErrors['current_password']) ? 'is-invalid' : '' ?>" name="current_password" autocomplete="current-password"><?php if (isset($validationErrors['current_password'])): ?><div class="invalid-feedback"><?= esc($validationErrors['current_password']) ?></div><?php endif ?></div><?php endif ?>
        <div class="mb-2"><label class="form-label">Nova senha</label><input type="password" class="form-control <?= isset($validationErrors['new_password']) ? 'is-invalid' : '' ?>" name="new_password" minlength="8" autocomplete="new-password"><?php if (isset($validationErrors['new_password'])): ?><div class="invalid-feedback"><?= esc($validationErrors['new_password']) ?></div><?php endif ?></div>
        <div><label class="form-label">Confirmar nova senha</label><input type="password" class="form-control <?= isset($validationErrors['new_password_confirm']) ? 'is-invalid' : '' ?>" name="new_password_confirm" autocomplete="new-password"><?php if (isset($validationErrors['new_password_confirm'])): ?><div class="invalid-feedback"><?= esc($validationErrors['new_password_confirm']) ?></div><?php endif ?></div>
    </fieldset>
    <?= view('AreskiPeniche\\InterShield\\Views\\shield_admin\\metadata_fields', ['metadataFields' => $metadataFields, 'metadata' => $metadata]) ?>
    <button class="btn btn-primary align-self-start">Salvar perfil</button>
</form>
