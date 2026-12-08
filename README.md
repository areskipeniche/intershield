# InterShield

Interface administrativa para o [CodeIgniter Shield](https://github.com/codeigniter4/shield), com integração ao [AuditLog](https://github.com/areskipeniche/ci4-auditlog).

O InterShield reúne em uma interface Bootstrap as tarefas comuns de administração de contas e permissões do Shield. A autorização continua usando os grupos e as permissões oficiais configurados no Shield.

## Recursos

- Página de perfil para o usuário autenticado.
- Listagem paginada de usuários cadastrados.
- Criação, edição e exclusão de usuários, incluindo nome de usuário, e-mail e senha.
- Ativação e desativação de contas.
- Ações em lote para ativar/desativar usuários e adicionar usuários a um grupo, com as proteções contra auto-desativação e alterações privilegiadas aplicadas também no servidor.
- Importação e exportação CSV de usuários; senhas não são exportadas e contas importadas recebem redefinição obrigatória.
- Envio de link de acesso/redefinição usando o fluxo magic link do Shield, quando habilitado.
- Histórico paginado de alterações do AuditLog por usuário, sem renderizar snapshots que possam conter dados sensíveis.
- Preferências locais do navegador para filtros recentes e colunas visíveis na listagem.
- Detalhes da conta na edição: último acesso, métodos de autenticação, etapa pendente e redefinição obrigatória de senha.
- Proteção contra a desativação da própria conta pelo usuário logado.
- Proteção contra a exclusão da própria conta, na interface e no controlador.
- Atribuição de grupos e permissões individuais aos usuários.
- Proteção contra escalada de privilégios: contas administrativas só podem ser gerenciadas por quem tem `users.manage-admins`.
- Perfil próprio em `/profile`, disponível a qualquer usuário autenticado sem exigir `admin.access`.
- Criação, edição e exclusão de grupos e permissões do Shield, persistidas pelo serviço Settings.
- Edição da matriz de permissões por grupo.
- Busca por nome/e-mail, filtros combináveis, ordenação e seleção do tamanho da página.
- Permissões configuráveis para administração de usuários, visualização de grupos e edição da matriz.
- Validação de nome, e-mail, senha e metadados com erros apresentados junto aos campos.
- Campos adicionais de perfil configuráveis na interface e armazenados em `user_metadata`.
- Gravação transacional do cadastro do usuário, suas associações e metadados.
- URLs compatíveis com aplicações instaladas em subdiretórios.
- Interface responsiva baseada em Bootstrap 5 e Bootstrap Icons.
- Páginas amigáveis para acesso não autorizado, com resposta HTTP 403.
- Integração com o AuditLog para registrar operações de usuário e alterações de grupos/permissões.

> `Config\AuthGroups` fornece as definições iniciais do Shield. O InterShield permite gerenciar grupos, permissões e a matriz pela interface; as alterações ficam persistidas no serviço Settings do Shield.

## Requisitos

- PHP 8.2 ou superior.
- CodeIgniter 4.7 ou superior.
- CodeIgniter Shield 1.5 ou superior.
- `areskipeniche/ci4-auditlog` 1.0 ou superior.
- Banco de dados configurado na aplicação.

## Instalação

Quando o pacote estiver publicado no Packagist, instale-o na raiz da aplicação CodeIgniter:

```bash
composer require areskipeniche/intershield
php spark migrate --all
```

O Shield e o AuditLog são instalados como dependências. O comando de migração executa as migrações pendentes dos pacotes descobertos, incluindo a criação da tabela `user_metadata`. As migrações do Shield devem estar habilitadas e ser executadas para que a tabela de usuários exista.

O CodeIgniter descobre as rotas, a migração e o registrador do InterShield automaticamente quando `Config\Modules::$discoverInComposer` está habilitado (padrão do framework). Não copie os arquivos do pacote para `app/`.

## Configuração

### Permissão administrativa

O perfil `/profile` exige somente autenticação. As permissões das áreas administrativas podem ser separadas em `app/Config/InterShield.php`:

Cadastre as permissões necessárias em `app/Config/AuthGroups.php` e conceda-as aos grupos apropriados. A configuração padrão usa `admin.access` para as áreas administrativas e `users.manage-admins` para mudanças de grupos e permissões:

```php
public array $permissions = [
    'admin.access' => 'Acessar a administração do Shield',
    'users.manage-admins' => 'Gerenciar contas administrativas e permissões',
    // Outras permissões da aplicação...
];

public array $matrix = [
    'superadmin' => ['admin.access', 'users.manage-admins'],
    // Outros grupos...
];
```

Para separar essas permissões, declare as propriedades na classe `Config\InterShield`:

```php
use AreskiPeniche\InterShield\Config\InterShield as InterShieldConfig;

class InterShield extends InterShieldConfig
{
    public string $userManagementPermission = 'staff.users';
    public string $accessViewPermission = 'staff.users';
    public string $accessManagementPermission = 'staff.access';
}
```

Por padrão, as áreas administrativas exigem `admin.access` e a edição de grupos/permissões exige `users.manage-admins`. A permissão `users.manage-admins` continua sendo a proteção específica para editar usuários privilegiados ou conceder privilégios administrativos, mesmo quando as permissões de área são personalizadas. Cadastre as permissões no `AuthGroups` e conceda-as aos grupos apropriados.

Conceda `users.manage-admins` ao grupo ou às contas que podem administrar usuários privilegiados e editar grupos/permissões. Um operador sem essa permissão não pode editar, remover, ativar/desativar ou conceder privilégios administrativos a outros usuários. A definição e a concessão dessa permissão precisam existir em `AuthGroups` antes do primeiro uso do InterShield.

### AuditLog

O pacote registra seu model de usuário como provider do Shield. Esse model combina o `UserModel` do Shield com os hooks de auditoria do AuditLog e usa a entidade de usuário auditável fornecida pelo AuditLog. Leituras da tabela de usuários não são auditadas pelo provider do Shield: a resolução do ator pelo AuditLog consulta o próprio usuário e registrar essa leitura causaria recursão. As operações de gravação e mudanças de associação continuam cobertas.

Para habilitar eventos de autenticação e mudanças de associação, configure `app/Config/AuditLog.php`:

```php
$this->shieldAuditEvents = [
    'login',
    'logout',
    'failedLogin',
    'register',
    'groupChanges',
    'permissionChanges',
];
```

Os nomes de eventos disponíveis são `login`, `logout`, `failedLogin`, `register`, `groupChanges` e `permissionChanges`. Consulte a documentação do AuditLog para configurar o ator, as ações habilitadas, a conexão e as políticas de retenção. Campos sensíveis, como senhas e tokens, são excluídos dos snapshots pelo AuditLog por padrão.

O InterShield registra também `intershield.group_saved`, `intershield.group_deleted`, `intershield.permission_saved` e `intershield.permission_deleted`, incluindo os valores anteriores e novos. O registrador do pacote adiciona essas ações à configuração do AuditLog automaticamente. As alterações de grupos e permissões individuais em usuários são registradas pelos eventos `groupChanges` e `permissionChanges` do Shield.

### Listagem e paginação

O formulário de usuários combina busca, grupo, status, ordenação e tamanho da página. Os padrões são 20 registros por página; personalize as opções em `app/Config/InterShield.php`:

```php
public array $usersPerPageOptions = [25, 50, 100];
public int $defaultUsersPerPage = 25;
public int $maxUserSearchLength = 100;
```

Os campos permitidos para ordenação são ID, nome de usuário e status. Valores de ordenação e tamanho de página são limitados a opções conhecidas antes de chegar ao query builder.

Os filtros recentes e as colunas visíveis ficam salvos no `localStorage` do navegador. Essa preferência é local e não é sincronizada entre dispositivos. A lista permite selecionar usuários para ativação, desativação ou inclusão em grupo; as proteções de acesso continuam sendo verificadas no servidor.

### Operações CSV e links de acesso

A exportação gera `intershield-users.csv` com `id`, `username`, `email`, `active` e `groups`. Senhas e hashes não são exportados; valores textuais que poderiam ser interpretados como fórmulas por planilhas recebem proteção. Limites configuráveis em `app/Config/InterShield.php`:

```php
public int $maxCsvExportRows = 10000;
public int $maxCsvImportRows = 500;
```

Para importar, envie CSV UTF-8 com `username` e `email`; `groups` é opcional e aceita aliases separados por `|`:

```csv
username,email,groups
ana,ana@example.test,staff|support
```

Todas as linhas são validadas antes de gravar. Cada conta recebe uma senha aleatória e redefinição obrigatória. Após a importação, use o botão de envelope na listagem para enviar um link de acesso do Shield. O recurso depende de `Auth.allowMagicLinkLogins`, da configuração de e-mail e do template `magic-link-email`.

### Histórico de atividade

A ação de relógio na listagem abre `/admin/shield/users/{id}/activity`, consultando eventos do AuditLog associados à tabela de usuários. O AuditLog precisa estar instalado, migrado e configurado para gravar os eventos desejados. O histórico mostra data, ação e responsável sem exibir valores completos de antes/depois.

### Campos adicionais de perfil

O InterShield armazena campos extras em `user_metadata` com as colunas `user_id`, `meta_key` e `meta_value`. Os formulários permitem adicionar e remover campos sem alterar as views. O model `AreskiPeniche\InterShield\Models\UserMetadataModel` também disponibiliza:

```php
$metadata = model(UserMetadataModel::class)->valuesFor($userId);
model(UserMetadataModel::class)->syncFor($userId, ['department' => 'Financeiro']);
```

Use chaves com até 100 caracteres, começando por uma letra e contendo letras, números, `_`, `.`, ou `-`. Não armazene segredos em metadados de perfil.

Para exibir campos definidos pela aplicação com rótulos, tipos e validação, crie `app/Config/InterShield.php`:

```php
<?php

namespace Config;

use AreskiPeniche\InterShield\Config\InterShield as InterShieldConfig;

class InterShield extends InterShieldConfig
{
    public array $userMetadataFields = [
        'contact_email' => [
            'label' => 'E-mail de contato',
            'type' => 'email', // text, email, url, tel, number, date, textarea ou select
            'rules' => 'valid_email',
            'required' => true,
        ],
        'department' => [
            'label' => 'Departamento',
            'type' => 'select',
            'options' => ['ops' => 'Operações', 'sales' => 'Vendas'],
        ],
    ];

    // false aceita somente as chaves listadas acima; o padrão é true.
    public bool $allowUnconfiguredMetadata = false;
}
```

Campos obrigatórios e regras são validados no servidor. Para `select`, os valores são limitados às chaves de `options`. Com `allowUnconfiguredMetadata` habilitado (padrão), formulários também mantêm o fluxo livre de chave/valor usado nas versões anteriores.

## Rotas

| Caminho | Função |
| --- | --- |
| `/admin/shield` | Lista de usuários |
| `/profile` | Perfil próprio do usuário autenticado |
| `/admin/shield/users` | Lista paginada de usuários |
| `/admin/shield/users/new` | Cadastro de usuário |
| `/admin/shield/users/{id}` | Edição de usuário |
| `/admin/shield/users/{id}/activity` | Histórico de auditoria do usuário |
| `/admin/shield/users/export` | Exportação CSV |
| `/admin/shield/users/import` | Importação CSV (POST) |
| `/admin/shield/access` | Administração de grupos, permissões e matriz do Shield |

As operações que alteram dados usam requisições POST e o filtro CSRF do CodeIgniter.

## Testes e compatibilidade

Execute `composer test` localmente. O workflow do GitHub Actions testa PHP 8.2 a 8.5 com SQLite e executa a suíte completa também em MySQL 8 e MariaDB 11. Outra execução atualiza as dependências dentro das faixas permitidas pelo Composer para detectar incompatibilidades com versões mais recentes do CodeIgniter, Shield e AuditLog.

## Histórico de versões

### v1.3.0

- Adiciona operações em lote para ativar, desativar e atribuir grupos com validações de privilégio no servidor.
- Adiciona importação/exportação CSV, com validação antes da gravação, limite de linhas, proteção contra fórmulas e redefinição de senha obrigatória para contas importadas.
- Adiciona links de acesso do Shield, redefinição de senha no perfil, histórico de atividade individual via AuditLog e detalhes de login/autenticação na edição de usuário.
- Salva filtros recentes e colunas escolhidas no navegador.
- Amplia a suíte para 81 testes, incluindo integração para operações em lote, importação/exportação CSV e consulta de atividade.

### v1.2.0

- Permite configurar permissões diferentes para administrar usuários, visualizar grupos e alterar permissões.
- Valida nome de usuário, e-mail, senha e metadados no servidor; mostra erros junto aos campos e preserva os valores enviados.
- Audita salvamento e exclusão de grupos e permissões com valores anteriores e novos.
- Amplia a listagem com ordenação, tamanho da página configurável e busca por prefixo.
- Torna o teste da migration compatível com SQLite e MySQL/MariaDB.
- Adiciona CI para PHP 8.2–8.5, SQLite, MySQL 8, MariaDB 11 e dependências compatíveis recentes.
- Amplia a suíte para 78 testes, incluindo integração real com Shield e AuditLog.

### v1.1.1

- Substitui a saída abrupta do processo no redirecionamento de login por `RedirectException` do CodeIgniter.
- Adiciona testes para rotas, filtros CSRF, fluxos administrativos, views e migration de metadados.
- Ajusta o relatório PHPUnit para medir somente o código do pacote em `src/`.

### v1.1.0

- Protege contra escalada de privilégios ao editar contas administrativas e conceder permissões elevadas.
- Adiciona manutenção persistente de grupos, permissões e matriz pelo serviço Settings do Shield.
- Permite adicionar/remover campos de metadados nos formulários de perfil e usuário.
- Agrupa as alterações do cadastro de usuário, associações e metadados em transação.
- Adiciona busca por nome/e-mail e filtros por grupo e status à listagem.
- Gera links usando `site_url()` para suportar instalação em subdiretório.
- Adiciona testes unitários para as políticas de acesso e proteção da própria conta.

### v1.0.3

- Desabilita na listagem o botão de exclusão da conta atualmente autenticada; o controlador também mantém o bloqueio.

### v1.0.2

- Impede que o usuário logado desative a própria conta.
- Move o perfil para `/profile` e remove a exigência de `admin.access` nessa rota.
- Corrige o formulário de criação de usuário para não tentar carregar identidades antes de a conta existir.

### v1.0.1

- Evita recursão na resolução do ator do AuditLog ao não auditar leituras feitas pelo provider de usuários do Shield.

### v1.0.0

- Primeira versão do InterShield para CodeIgniter 4.
- Adiciona perfil e administração paginada de usuários do Shield.
- Inclui criação, edição, exclusão, ativação e desativação de contas.
- Permite atribuir grupos e permissões individuais configurados no Shield.
- Exibe a configuração de grupos, permissões e matriz de autorização.
- Cria armazenamento `user_metadata` para campos extras de perfil.
- Usa Bootstrap 5 e Bootstrap Icons, com página de acesso negado HTTP 403.
- Integra o model de usuário ao AuditLog para auditoria de operações e associações do Shield.
