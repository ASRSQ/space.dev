# Auditoria e reorganização do painel — 01/11/2026

> Registro da primeira revisão. O diagnóstico local atualizado, a nova migration de colaboração, os testes MySQL e a atualização local posterior estão em [task-collaboration-and-publication.md](task-collaboration-and-publication.md).

## Diagnóstico

Auditoria do código local, com testes em SQLite em memória e PHP 8.3.16. Não houve acesso à HostGator nem alteração de Alex (ID 3), Lauro (ID 4), senhas ou vínculos reais. A conexão MySQL local falhou com código 2002; por isso os dados reais informados e a causa específica no servidor não puderam ser confirmados.

O painel `admin` usa `discoverResources(app/Filament/Resources)` e `discoverPages(app/Filament/Pages)`. `AppServiceProvider` registra explicitamente as policies de usuários, organizações, equipes, projetos, membros, tarefas, problemas e conteúdo. O código local já contém os recursos administrativos. Nenhum deles desabilita a navegação.

`ProjectAccess::platform()` aceita conta **ativa** com papel cujo slug seja `admin` ou `super-admin`. `UserPolicy::viewAny()` delega a essa regra; `OrganizationPolicy::viewAny()` também aceita administradores globais. Portanto, com o estado descrito para Alex, esses menus devem aparecer nesta versão. Os testes de descoberta e das rotas confirmaram isso com superadministrador sintético sem projetos.

A ausência observada não foi reproduzida. Código implantado diferente, cache de componentes/rotas/configuração ou dados/conexão divergentes são hipóteses a verificar, não causas confirmadas. Não havia cache de configuração ou rotas em `bootstrap/cache` local. Não se deve corrigir esse sintoma concedendo permissões adicionais a Lauro.

## Inventário completo de Resources e Pages

| Resource / Page | Páginas existentes | Situação |
| --- | --- | --- |
| ProjectResource | ListProjects, CreateProject, ViewProject, EditProject, ProjectDocumentation | Projetos; documentação contextual protegida por Gates próprios |
| TaskResource | ListTasks, CreateTask, ViewTask, EditTask, TaskKanban | Projetos; consultas por projetos visíveis e operações por policies/services |
| ProblemResource | ListProblems, CreateProblem, ViewProblem, EditProblem | Projetos; rótulo de navegação alterado para Problemas e erros |
| OrganizationResource | ManageOrganizations | Formulário, tabela, consulta, edição, membros, vínculo de projeto e arquivamento existentes |
| TeamResource | ManageTeams | Formulário, tabela, consulta, edição, membros, projetos e arquivamento existentes |
| ProjectMembershipResource | ManageProjectMemberships | Concessão, alteração de papel, revogação e histórico existentes |
| UserResource | ListUsers, CreateUser, ViewUser, EditUser | Formulário e tabela completos; visualização ampliada com organizações e equipes |
| PermissionMatrix | Page própria | Papéis e permissões; consulta da matriz efetiva, restrita à administração global |
| Dashboard | Page do Filament registrada no provider | Página inicial preservada |
| AuditLogResource (novo) | ListAuditLogs (nova) | Consulta dos eventos existentes; criação, edição e exclusão indisponíveis; consulta vazia para perfil sem autorização |

Não havia Resource/Page de Auditoria. O modelo e a tabela já existiam e foram reutilizados. A tela não passa a gerar eventos administrativos adicionais; mostra os eventos que a aplicação já registra. Não expõe JSON de valores antigos/novos, tokens, senhas, IP ou user-agent.

Documentos, contextos técnicos, versões e revisões continuam na central de documentação de cada projeto. Kanban continua nas tarefas. Não foram criados CRUDs globais duplicados para esses fluxos. Não foram encontrados formulários vazios nos sete Resources preexistentes. A matriz de permissões é deliberadamente somente consulta: alterações usam os formulários de papel global e vínculos contextuais.

## Estrutura final e operação

- **Projetos:** Projetos, Tarefas, Problemas e erros, nessa ordem; documentação e demais funcionalidades contextuais permanecem dentro do respectivo projeto/tarefa.
- **Organizações e equipes:** Organizações, Equipes, Membros dos projetos.
- **Administração:** Usuários, Papéis e permissões, Auditoria.

Para cadastrar e vincular uma conta: criar em Usuários; incluir em Organizações → Gerenciar membro; incluir em Equipes → Gerenciar membro; conceder vínculo em Membros dos projetos. A consulta do usuário apresenta esses vínculos. Equipes não concedem acesso automático aos seus projetos.

Para atribuir tarefa a Lauro, usar vínculo ativo com papel `developer` (ou outro papel operacional autorizado) no projeto. Quando o projeto pertence a organização, a conta também precisa de vínculo ativo nessa organização. O seletor usa `TaskAssignmentService`: contas inativas, leitores, membros revogados e usuários externos ficam fora. Gestores selecionam os elegíveis; programadores só recebem a opção de si mesmos quando autorizados. A atribuição histórica de membro revogado é preservada e identificada, sem autorizar nova atribuição indevida.

## Controle de acesso revisado

- `ProjectAccess::panel()` preservado integralmente. Administrador global ativo entra sem projetos; conta comum sem projetos não entra; administrador ativo de organização não arquivada entra mesmo sem projetos. Ser apenas membro de organização não concede entrada sem projeto visível.
- `ProjectAccess::scope()` e `view()` exigem vínculo ativo no projeto e, quando aplicável, na organização; administradores de organização têm acesso contextual. Organizações arquivadas removem esse acesso contextual.
- `UserPolicy` bloqueia administração global por programadores. `UserAdministrationService` autoriza novamente, valida os campos, restringe super-admin, impede alterar o próprio papel/desativar a própria conta e protege o último administrador ativo. Alterações sensíveis invalidam sessões.
- Organizações, equipes e membros reutilizam serviços com autorização no servidor, transações e validação de vínculos. Alterar papéis contextuais não modifica papel global. Históricos de concessões de projeto são preservados.
- Policies de tarefas, problemas, documentos, prompts, contextos e documentação foram revisadas; acesso de leitura, contribuição, atribuição e aprovação possuem verificações distintas. Programador não recebe aprovação administrativa automaticamente.
- Auditoria verifica acesso na rota do Resource e também restringe a consulta. Não há ações de escrita na tela.

## Arquivos alterados

- `app/Providers/Filament/AdminPanelProvider.php`: ordem explícita dos grupos.
- `app/Filament/Resources/Organizations/OrganizationResource.php`: grupo e ordem.
- `app/Filament/Resources/Teams/TeamResource.php`: grupo e ordem.
- `app/Filament/Resources/ProjectMemberships/ProjectMembershipResource.php`: grupo e ordem.
- `app/Filament/Resources/Projects/ProjectResource.php`: ordem.
- `app/Filament/Resources/Tasks/TaskResource.php`: ordem.
- `app/Filament/Resources/Problems/ProblemResource.php`: ordem e rótulo.
- `app/Filament/Resources/Users/UserResource.php`: ordem e consulta de organizações/equipes.
- `app/Filament/Pages/PermissionMatrix.php`: ordem.
- `app/Filament/Resources/AuditLogs/AuditLogResource.php` e `Pages/ListAuditLogs.php`: consulta de auditoria.
- `tests/Feature/AccessManagementTest.php`: cobertura adicional de super-admin, rotas administrativas, autoelevação, auditoria e acesso sem projetos.
- Este relatório. Nenhuma migration foi alterada ou adicionada.

## Validação executada

Executável: `C:/laragon/bin/php/php-8.3.16-Win32-vs16-x64/php.exe`. O `php` padrão do terminal aponta para 8.2.12; foi usado explicitamente o 8.3.16.

1. `vendor/phpunit/phpunit/phpunit`: regressão iniciada antes da inclusão dos novos testes: **192 testes, 5.230 assertions, 28 ignorados, nenhuma falha**. Testes dependentes de infraestrutura MySQL permanecem condicionais.
2. `vendor/phpunit/phpunit/phpunit tests/Feature/AccessManagementTest.php`: após os dois primeiros testes adicionais: **26 testes, 212 assertions, nenhuma falha**. Inclui navegação/rotas com super-admin, criação/edição de usuários, vínculos de organização/equipe/projeto, atribuição de tarefa a Lauro sintético, entrada forjada, isolamento e revogação.
3. Teste adicional `test_audit_list_is_read_only_and_query_is_empty_for_developers`: **1 teste, 6 assertions, passou**. Houve ajuste no teste para limpar a sessão ao trocar de identidade, seguindo o padrão dos testes existentes.
4. Teste adicional `test_panel_access_without_projects_depends_on_active_organization_administration`: **1 teste, 6 assertions, passou**.
5. `vendor/bin/pint --dirty`: executado; `git diff --check`: sem erros.
6. `tools/validate-editors-mysql.php --access`: tentativa de validação em banco local novo e isolado; interrompida antes de criar banco por falha de conexão MySQL **2002**. O JSON histórico `docs/access-mysql-validation.json` não é resultado desta execução.

Os testes funcionais usam requisições HTTP e componentes Livewire; não foi feita inspeção visual em navegador. Nomes Alex/Lauro nos testes são dados sintéticos em memória, sem relação com IDs reais.

Compatibilidade: estas mudanças não adicionam DDL, migrations, recursos SQL exclusivos do MySQL 8 ou dependência nova. As consultas Eloquent adicionadas usam relações, ordenação e predicados comuns. Compatibilidade MySQL 5.7 foi revisada estaticamente; a execução no servidor 5.7 e a confirmação dos IDs reais continuam pendentes.

## Publicação segura (manual)

1. Fazer backup verificável do banco e dos arquivos; preparar homologação com PHP 8.3 e MySQL 5.7, usando contas sintéticas. Validar as migrations pendentes separadamente com `php artisan migrate:status`. Este patch não exige migration nova. Não executar `migrate:fresh`, `db:wipe`, rollback destrutivo ou seeders para resolver menus.
2. Implantar o conjunto completo de arquivos e dependências do lockfile. Se instalar dependências, usar `composer install --no-dev --prefer-dist --optimize-autoloader`. Preservar `.env` e `storage`; garantir assets de produção já compilados, quando necessários.
3. Com o PHP 8.3 correto, executar `php artisan filament:clear-cached-components`, `php artisan route:clear`, `php artisan config:clear` e `php artisan view:clear`. Depois, conforme o processo de implantação, `php artisan config:cache`, `php artisan route:cache` e `php artisan view:cache`. Não limpar sessões reais como parte desta correção.
4. Em homologação, repetir os testes automatizados e validar visualmente os três grupos. Usar conta sintética super-admin e outra developer com projeto isolado; criar/editar conta, incluir na organização/equipe/projeto e atribuir tarefa. Confirmar bloqueio de URLs administrativas, troca de IDs de projetos e submissões forjadas.
5. Na HostGator, verificar somente por leitura que `users.id=3` está ativo e ligado a `roles.slug=super-admin`; que `users.id=4` mantém `developer`; e que existe vínculo ativo de Lauro no projeto 3. Conferir organização quando houver. Confirmar que a conexão usada é a esperada, que os Resources foram enviados e que rotas `/admin/users`, `/admin/organizations` e `/admin/audit-logs` existem. Não alterar essas contas para realizar o teste.
6. Liberar a versão somente após validação em homologação. Para reversão, restaurar os arquivos da versão anterior; este patch não requer reversão de esquema ou dados. Nenhuma publicação foi executada nesta sessão.
