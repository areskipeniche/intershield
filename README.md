# InterShield

Interface administrativa para o [CodeIgniter Shield](https://github.com/codeigniter4/shield), com integração ao [AuditLog](https://github.com/areskipeniche/ci4-auditlog).

O InterShield reúne em uma interface Bootstrap as tarefas comuns de administração de contas e permissões do Shield. A autorização continua usando os grupos e as permissões oficiais configurados no Shield.

## Recursos

- Página de perfil para o usuário autenticado.
- Listagem paginada de usuários cadastrados.
- Criação, edição e exclusão de usuários, incluindo nome de usuário, e-mail e senha.
- Ativação e desativação de contas.
- Proteção contra a desativação da própria conta pelo usuário logado.
- Proteção contra a exclusão da própria conta, na interface e no controlador.
- Atribuição de grupos e permissões individuais aos usuários.
- Proteção contra escalada de privilégios: contas administrativas só podem ser gerenciadas por quem tem `users.manage-admins`.
- Perfil próprio em `/profile`, disponível a qualquer usuário autenticado sem exigir `admin.access`.
- Criação, edição e exclusão de grupos e permissões do Shield, persistidas pelo serviço Settings.
- Edição da matriz de permissões por grupo.
- Busca por nome/e-mail e filtros por grupo e status.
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

As rotas administrativas ficam sob `/admin/shield` e exigem que o usuário esteja autenticado e tenha `admin.access`. A página de perfil `/profile` exige somente autenticação.

Declare essa permissão em `app/Config/AuthGroups.php` e conceda-a ao grupo administrativo na matriz do Shield. Por exemplo:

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

Adapte os exemplos às definições já existentes na aplicação. Uma conta sem essa permissão verá a página de acesso negado do InterShield.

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

### Campos adicionais de perfil

O InterShield armazena campos extras em `user_metadata` com as colunas `user_id`, `meta_key` e `meta_value`. Os formulários permitem adicionar e remover campos sem alterar as views. O model `AreskiPeniche\InterShield\Models\UserMetadataModel` também disponibiliza:

```php
$metadata = model(UserMetadataModel::class)->valuesFor($userId);
model(UserMetadataModel::class)->syncFor($userId, ['department' => 'Financeiro']);
```

Use chaves com até 100 caracteres, começando por uma letra e contendo letras, números, `_`, `.`, ou `-`. Não armazene segredos em metadados de perfil.

## Rotas

| Caminho | Função |
| --- | --- |
| `/admin/shield` | Lista de usuários |
| `/profile` | Perfil próprio do usuário autenticado |
| `/admin/shield/users` | Lista paginada de usuários |
| `/admin/shield/users/new` | Cadastro de usuário |
| `/admin/shield/users/{id}` | Edição de usuário |
| `/admin/shield/access` | Administração de grupos, permissões e matriz do Shield |

As operações que alteram dados usam requisições POST e o filtro CSRF do CodeIgniter.

## Histórico de versões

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
