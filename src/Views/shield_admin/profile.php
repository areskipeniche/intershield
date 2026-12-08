<form method="post" action="<?= site_url('profile') ?>" class="card card-body gap-3"><?= csrf_field() ?>
    <div><label class="form-label">Nome de usuário</label><input class="form-control" name="username" value="<?= esc($user->username) ?>" required></div>
    <div><label class="form-label">E-mail</label><input class="form-control" value="<?= esc($user->email) ?>" disabled></div>
    <fieldset><legend class="h5">Campos adicionais</legend>
        <?php foreach ($metadata as $key => $value): ?><div class="row align-items-end g-2 mb-2"><div class="col-md-3"><label class="form-label">Chave</label><input class="form-control" value="<?= esc($key) ?>" disabled></div><div class="col-md-7"><label class="form-label">Valor</label><input class="form-control" name="metadata[<?= esc($key) ?>]" value="<?= esc($value) ?>"></div><div class="col-md-2"><label class="form-check"><input class="form-check-input" type="checkbox" name="metadata_delete[]" value="<?= esc($key) ?>"> Remover</label></div></div><?php endforeach ?>
        <div class="row g-2 mt-2"><div class="col-md-4"><label class="form-label">Nova chave</label><input class="form-control" name="new_metadata_key" pattern="[a-zA-Z][a-zA-Z0-9_.-]{0,99}"></div><div class="col-md-8"><label class="form-label">Novo valor</label><input class="form-control" name="new_metadata_value"></div></div>
    </fieldset><button class="btn btn-primary align-self-start">Salvar perfil</button>
</form>
