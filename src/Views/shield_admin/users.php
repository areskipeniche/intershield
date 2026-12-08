<form method="get" action="<?= site_url('admin/shield/users') ?>" class="card card-body mb-3">
    <?php $filters += ['perPage' => 20, 'sort' => 'id', 'direction' => 'desc']; $pageSizeOptions = $pageSizeOptions ?? [20, 50, 100]; ?>
    <div class="row g-2 align-items-end"><div class="col-md-4"><label class="form-label">Buscar usuário ou e-mail</label><input class="form-control" name="q" value="<?= esc($filters['q']) ?>"></div>
        <div class="col-md-2"><label class="form-label">Grupo</label><select class="form-select" name="group"><option value="">Todos</option><?php foreach ($groups as $alias => $group): ?><option value="<?= esc($alias) ?>" <?= $filters['group'] === $alias ? 'selected' : '' ?>><?= esc($group['title'] ?? $alias) ?></option><?php endforeach ?></select></div>
        <div class="col-md-2"><label class="form-label">Status</label><select class="form-select" name="status"><option value="">Todos</option><option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Ativo</option><option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Inativo</option></select></div>
        <div class="col-md-2"><label class="form-label">Ordenar por</label><select class="form-select" name="sort"><?php foreach (['id' => 'Cadastro', 'username' => 'Usuário', 'active' => 'Status'] as $field => $label): ?><option value="<?= esc($field) ?>" <?= $filters['sort'] === $field ? 'selected' : '' ?>><?= esc($label) ?></option><?php endforeach ?></select></div>
        <div class="col-md-1"><label class="form-label">Ordem</label><select class="form-select" name="direction"><option value="desc" <?= $filters['direction'] === 'desc' ? 'selected' : '' ?>>↓</option><option value="asc" <?= $filters['direction'] === 'asc' ? 'selected' : '' ?>>↑</option></select></div>
        <div class="col-md-1"><label class="form-label">Por página</label><select class="form-select" name="perPage"><?php foreach ($pageSizeOptions as $size): ?><option value="<?= (int) $size ?>" <?= (int) $filters['perPage'] === (int) $size ? 'selected' : '' ?>><?= (int) $size ?></option><?php endforeach ?></select></div>
        <div class="col-12 d-flex gap-2 justify-content-end"><button class="btn btn-outline-primary">Filtrar</button><a class="btn btn-outline-secondary" href="<?= site_url('admin/shield/users') ?>">Limpar</a></div>
    </div>
</form>
<div class="d-flex justify-content-between mb-3"><a class="btn btn-primary" href="<?= site_url('admin/shield/users/new') ?>"><i class="bi bi-person-plus"></i> Novo usuário</a><div class="d-flex gap-2"><a class="btn btn-outline-success" href="<?= site_url('admin/shield/users/export') ?>"><i class="bi bi-download"></i> Exportar CSV</a><details class="dropdown"><summary class="btn btn-outline-secondary list-unstyled">Colunas</summary><div class="dropdown-menu show p-2" id="user-columns-menu"><?php foreach (['username' => 'Usuário', 'email' => 'E-mail', 'groups' => 'Grupos', 'status' => 'Status'] as $key => $label): ?><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2" data-column-toggle="<?= esc($key) ?>" checked><?= esc($label) ?></label><?php endforeach ?></div></details></div></div>
<form method="post" action="<?= site_url('admin/shield/users/bulk') ?>" id="bulk-users-form" class="card card-body mb-3"><?= csrf_field() ?><div class="row g-2 align-items-end"><div class="col-md-3"><label class="form-label">Ação para selecionados</label><select class="form-select" name="operation" required><option value="">Selecione</option><option value="activate">Ativar</option><option value="deactivate">Desativar</option><option value="add_group">Adicionar ao grupo</option></select></div><div class="col-md-3"><label class="form-label">Grupo</label><select class="form-select" name="group"><option value="">Selecione</option><?php foreach ($groups as $alias => $group): ?><option value="<?= esc($alias) ?>"><?= esc($group['title'] ?? $alias) ?></option><?php endforeach ?></select></div><div class="col-md-6 d-flex gap-2"><button class="btn btn-outline-primary">Aplicar aos selecionados</button></div></div></form>
<form method="post" action="<?= site_url('admin/shield/users/import') ?>" enctype="multipart/form-data" class="card card-body mb-3"><?= csrf_field() ?><label class="form-label">Importar usuários CSV (username,email,groups)</label><div class="input-group"><input type="file" name="csv_file" accept=".csv,text/csv" class="form-control" required><button class="btn btn-outline-primary">Importar</button></div><div class="form-text">Cada conta recebe uma senha temporária aleatória e exige redefinição no primeiro acesso.</div></form>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0" id="users-table"><thead><tr><th data-col="select"><input type="checkbox" id="select-visible-users" aria-label="Selecionar usuários visíveis"></th><th data-col="username">Usuário</th><th data-col="email">E-mail</th><th data-col="groups">Grupos</th><th data-col="status">Status</th><th data-col="actions" class="text-end">Ações</th></tr></thead><tbody>
<?php foreach ($users as $user): $isProtected = in_array((string) $user->id, $protectedUserIds, true); ?><tr><td data-col="select"><input type="checkbox" class="user-selection" name="user_ids[]" value="<?= esc($user->id) ?>" form="bulk-users-form" <?= $isProtected ? 'disabled title="Apenas quem pode gerenciar administradores pode selecionar esta conta"' : '' ?>></td><td data-col="username"><?= esc($user->username) ?></td><td data-col="email"><?= esc($user->email) ?></td><td data-col="groups"><?= esc(implode(', ', $user->getGroups() ?? [])) ?></td><td data-col="status"><span class="badge text-bg-<?= (int) $user->active ? 'success' : 'secondary' ?>"><?= (int) $user->active ? 'Ativo' : 'Inativo' ?></span></td><td data-col="actions" class="text-end">
<?php if ($isProtected): ?><span class="text-muted" title="Apenas quem pode gerenciar administradores pode alterar esta conta"><i class="bi bi-shield-lock"></i></span><?php else: ?><a class="btn btn-sm btn-outline-primary" href="<?= site_url('admin/shield/users/' . $user->id) ?>"><i class="bi bi-pencil"></i></a>
<a class="btn btn-sm btn-outline-info" href="<?= site_url('admin/shield/users/' . $user->id . '/activity') ?>" title="Histórico de atividade"><i class="bi bi-clock-history"></i></a>
<form class="d-inline" method="post" action="<?= site_url('admin/shield/users/' . $user->id . '/access-link') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-success" title="Enviar link de acesso com redefinição de senha" <?= ($magicLinksEnabled ?? false) ? '' : 'disabled title="Links mágicos estão desativados no Shield"' ?>><i class="bi bi-envelope-arrow-up"></i></button></form>
<form class="d-inline" method="post" action="<?= site_url('admin/shield/users/toggle/' . $user->id) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" title="Ativar/desativar" <?= (string) $user->id === (string) $currentUserId && (int) $user->active === 1 ? 'disabled' : '' ?>><i class="bi bi-power"></i></button></form>
<form class="d-inline" method="post" action="<?= site_url('admin/shield/users/delete/' . $user->id) ?>" onsubmit="return confirm('Excluir este usuário?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" title="Excluir usuário" <?= (string) $user->id === (string) $currentUserId ? 'disabled' : '' ?>><i class="bi bi-trash"></i></button></form><?php endif ?></td></tr><?php endforeach ?>
</tbody></table></div><div class="card-body"><?= $pager->links('users') ?></div></div>
<script>
(() => {
    const form = document.querySelector('form[action$="/admin/shield/users"]');
    const table = document.getElementById('users-table');
    const key = 'intershield.users.preferences';
    const read = () => { try { return JSON.parse(localStorage.getItem(key) || '{}'); } catch { return {}; } };
    const saved = read();
    if (form && saved.filters && !window.location.search) {
        Object.entries(saved.filters).forEach(([name, value]) => { if (form.elements[name]) form.elements[name].value = value; });
        form.requestSubmit();
    }
    form?.addEventListener('submit', () => {
        const prefs = read(); prefs.filters = Object.fromEntries(new FormData(form).entries()); localStorage.setItem(key, JSON.stringify(prefs));
    });
    const applyColumns = () => {
        document.querySelectorAll('[data-column-toggle]').forEach(input => {
            const visible = saved.columns?.[input.dataset.columnToggle] !== false;
            input.checked = visible;
            table?.querySelectorAll(`[data-col="${input.dataset.columnToggle}"]`).forEach(cell => { cell.hidden = !visible; });
        });
    };
    applyColumns();
    document.querySelectorAll('[data-column-toggle]').forEach(input => input.addEventListener('change', () => {
        const prefs = read(); prefs.columns = {...(prefs.columns || {}), [input.dataset.columnToggle]: input.checked}; localStorage.setItem(key, JSON.stringify(prefs));
        table?.querySelectorAll(`[data-col="${input.dataset.columnToggle}"]`).forEach(cell => { cell.hidden = !input.checked; });
    }));
    document.getElementById('select-visible-users')?.addEventListener('change', event => {
        document.querySelectorAll('.user-selection:not(:disabled)').forEach(box => { box.checked = event.target.checked; });
    });
})();
</script>
