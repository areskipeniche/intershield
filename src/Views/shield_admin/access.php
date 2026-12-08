<div class="alert alert-info">O Shield consome essas definições pelo serviço Settings. A edição é persistida no banco e fica disponível imediatamente para as verificações de autorização.</div>

<section class="mb-5">
    <h2 class="h4">Grupos</h2>
    <?php if ($canManageAccess): ?>
    <form method="post" action="<?= site_url('admin/shield/access/groups/save') ?>" class="card card-body mb-3"><?= csrf_field() ?>
        <h3 class="h6">Adicionar grupo</h3>
        <div class="row g-2"><div class="col-md-3"><label class="form-label">Identificador</label><input class="form-control" name="alias" required pattern="[a-z][a-z0-9_-]{0,63}" placeholder="ex: suporte"></div>
        <div class="col-md-3"><label class="form-label">Título</label><input class="form-control" name="title" required></div><div class="col-md-6"><label class="form-label">Descrição</label><input class="form-control" name="description"></div></div>
        <fieldset class="mt-3"><legend class="h6">Permissões do grupo</legend><?php foreach ($permissions as $key => $description): ?><label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="matrix[]" value="<?= esc($key) ?>"><?= esc($key) ?></label><?php endforeach ?></fieldset>
        <button class="btn btn-primary align-self-start mt-3">Adicionar grupo</button>
    </form>
    <?php endif ?>

    <div class="row g-3">
    <?php foreach ($groups as $alias => $group): $groupGrants = $matrix[$alias] ?? []; ?>
        <div class="col-lg-6"><div class="card h-100"><div class="card-body">
            <?php if ($canManageAccess): ?><form method="post" action="<?= site_url('admin/shield/access/groups/save') ?>"><?= csrf_field() ?><input type="hidden" name="existing_alias" value="<?= esc($alias) ?>"><input type="hidden" name="alias" value="<?= esc($alias) ?>">
            <div class="mb-2"><label class="form-label">Título</label><input class="form-control" name="title" required value="<?= esc($group['title'] ?? $alias) ?>"></div>
            <div class="mb-2"><label class="form-label">Descrição</label><input class="form-control" name="description" value="<?= esc($group['description'] ?? '') ?>"></div>
            <fieldset><legend class="h6">Permissões</legend>
            <?php foreach ($permissions as $key => $description): ?><label class="form-check"><input class="form-check-input" type="checkbox" name="matrix[]" value="<?= esc($key) ?>" <?= in_array($key, $groupGrants, true) ? 'checked' : '' ?>><?= esc($key) ?></label><?php endforeach ?>
            <?php foreach ($groupGrants as $grant): if (! array_key_exists($grant, $permissions)): ?><input type="hidden" name="matrix[]" value="<?= esc($grant) ?>"><div class="small text-secondary">Regra mantida: <code><?= esc($grant) ?></code></div><?php endif; endforeach ?>
            </fieldset><button class="btn btn-sm btn-primary mt-2">Salvar grupo</button></form>
            <form method="post" action="<?= site_url('admin/shield/access/groups/delete/' . rawurlencode($alias)) ?>" class="mt-2" onsubmit="return confirm('Excluir o grupo <?= esc($alias, 'js') ?>?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" <?= $alias === $defaultGroup ? 'disabled title="Grupo padrão"' : '' ?>>Excluir grupo</button></form>
            <?php else: ?><h3 class="h5"><?= esc($group['title'] ?? $alias) ?> <code class="small"><?= esc($alias) ?></code></h3><p><?= esc($group['description'] ?? '') ?></p><p class="mb-0"><strong>Permissões:</strong> <?= esc(implode(', ', $groupGrants)) ?></p><?php endif ?>
        </div></div></div>
    <?php endforeach ?>
    </div>
</section>

<section>
    <h2 class="h4">Permissões disponíveis</h2>
    <?php if ($canManageAccess): ?><form method="post" action="<?= site_url('admin/shield/access/permissions/save') ?>" class="card card-body mb-3"><?= csrf_field() ?><div class="row g-2"><div class="col-md-4"><label class="form-label">Chave</label><input class="form-control" name="permission" required pattern="[a-z][a-z0-9_-]*(\.[a-z][a-z0-9_-]*)+" placeholder="ex: reports.view"></div><div class="col-md-6"><label class="form-label">Descrição</label><input class="form-control" name="description" required></div><div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary w-100">Adicionar</button></div></div></form><?php endif ?>
    <div class="card"><ul class="list-group list-group-flush">
        <?php foreach ($permissions as $key => $description): ?><li class="list-group-item d-flex justify-content-between align-items-center"><span><code><?= esc($key) ?></code> — <?= esc($description) ?></span>
            <?php if ($canManageAccess && ! in_array($key, ['admin.access', 'users.manage-admins'], true)): ?><form method="post" action="<?= site_url('admin/shield/access/permissions/delete/' . rawurlencode($key)) ?>" onsubmit="return confirm('Excluir a permissão <?= esc($key, 'js') ?>?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Excluir</button></form><?php endif ?>
        </li><?php endforeach ?>
    </ul></div>
</section>
