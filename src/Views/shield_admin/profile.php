<form method="post" action="<?= site_url('profile') ?>" class="card card-body gap-3"><?= csrf_field() ?>
    <?php $validationErrors = $validationErrors ?? []; ?>
    <div><label class="form-label">Nome de usuário</label><input class="form-control <?= isset($validationErrors['username']) ? 'is-invalid' : '' ?>" name="username" value="<?= esc(old('username', $user->username)) ?>" required><?php if (isset($validationErrors['username'])): ?><div class="invalid-feedback"><?= esc($validationErrors['username']) ?></div><?php endif ?></div>
    <div><label class="form-label">E-mail</label><input class="form-control" value="<?= esc($user->email) ?>" disabled></div>
    <?= view('AreskiPeniche\\InterShield\\Views\\shield_admin\\metadata_fields', ['metadataFields' => $metadataFields, 'metadata' => $metadata]) ?>
    <button class="btn btn-primary align-self-start">Salvar perfil</button>
</form>
