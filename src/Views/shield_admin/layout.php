<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= esc($title) ?> · Shield Admin</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"></head>
<body class="bg-light"><nav class="navbar navbar-expand-lg navbar-dark bg-dark"><div class="container"><a class="navbar-brand" href="/admin/shield"><i class="bi bi-shield-lock"></i> Shield Admin</a><div class="navbar-nav"><a class="nav-link" href="/admin/shield/users">Usuários</a><a class="nav-link" href="/admin/shield/profile">Perfil</a><a class="nav-link" href="/admin/shield/access">Grupos e permissões</a></div></div></nav>
<main class="container py-4"><h1 class="h3 mb-4"><?= esc($title) ?></h1>
<?php foreach (['message' => 'success', 'error' => 'danger'] as $key => $type): if (session()->getFlashdata($key)): ?><div class="alert alert-<?= $type ?>"><?= esc(session()->getFlashdata($key)) ?></div><?php endif; endforeach ?>
<?= view($content, $data ?? []) ?></main><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script></body></html>
