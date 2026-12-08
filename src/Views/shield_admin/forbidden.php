<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acesso não permitido</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<main class="container min-vh-100 d-flex align-items-center justify-content-center py-5">
    <section class="card border-0 shadow-sm text-center" style="max-width: 30rem; width: 100%;">
        <div class="card-body p-5">
            <div class="text-warning display-3 mb-3"><i class="bi bi-shield-lock"></i></div>
            <p class="text-uppercase text-secondary small fw-semibold mb-2">Erro 403</p>
            <h1 class="h3 mb-3">Acesso não permitido</h1>
            <p class="text-secondary mb-4">Sua conta não tem permissão para acessar esta página. Se você acredita que isso é um engano, fale com o administrador do sistema.</p>
            <a class="btn btn-primary" href="<?= site_url('/') ?>"><i class="bi bi-house me-1"></i> Voltar ao início</a>
        </div>
    </section>
</main>
</body>
</html>
