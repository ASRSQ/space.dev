# Painel, membros e colaboração em tarefas — 01/11/2026

Este relatório complementa e atualiza `filament-administration-audit.md`. O desenvolvimento, os testes e a atualização de esquema ocorreram exclusivamente na máquina local. Nenhuma conexão com produção, alteração de contas remotas, commit, push ou publicação foi realizada.

## Diagnóstico local confirmado

O inventário somente leitura encontrou MySQL **8.4.3**, banco local `spacedev_test`, **5 usuários**, **6 papéis**, **2 projetos** e **4 vínculos de projeto**. Há um administrador ativo com slug `admin` e quatro contas ativas com slug `programmer`. Não foi presumida a presença de Lauro, de Alex ou de qualquer ID do servidor. Nenhuma conta fictícia foi criada no banco local principal.

Antes da atualização, **não existiam as tabelas `organizations` e `teams`**. A migration `2026_10_23_000001_add_organization_access_management` estava pendente. Isso tornava as operações desses Resources incompatíveis com o esquema local, embora os Resources já estivessem implementados e registrados. A colaboração de tarefas também ainda não tinha tabelas.

O histórico local marca várias migrations antigas `0000_*` e `0001_*` como pendentes, apesar de já existirem tabelas equivalentes. Por isso, **não foi executado um `migrate` geral no banco local principal**. A reconciliação completa desse histórico não faz parte desta alteração.

Após a atualização incremental, o inventário confirmou os mesmos usuários, papéis, projetos e vínculos, além das tabelas novas vazias. Todos os oito Resources estão descobertos, e `canViewAny()` retorna verdadeiro para o administrador local ativo. A hipótese de falta de autorização global não foi reproduzida. Não havia cache local de componentes, rotas ou configuração em `bootstrap/cache`. A ausência visual de um menu em outra instalação exige conferir a versão implantada, o esquema e o cache dessa instalação; esta execução não inspecionou o servidor.

Evidências sem nomes/e-mails/senhas:

- `local-access-inventory-before.json`: inventário anterior.
- `local-access-inventory.json`: inventário após atualização e permissões do administrador local.
- `local-collaboration-upgrade.json`: backup, cópia isolada e comparação de preservação.
- `task-collaboration-mysql-validation.json`: validação funcional em MySQL temporário.

## Navegação e administração

| Grupo | Itens em ordem |
| --- | --- |
| Projetos | Projetos, Tarefas, Documentação, Problemas e erros |
| Organizações e equipes | Organizações, Equipes, Membros dos projetos |
| Administração | Usuários, Papéis e permissões, Auditoria |

Documentação agora tem uma Page de entrada que lista somente projetos visíveis e abre a **central existente** de cada projeto. Nenhum CRUD de documentos, contextos, revisões ou aprovação foi duplicado. Auditoria usa o modelo existente e oferece consulta, sem edição/exclusão nem exposição dos JSONs sensíveis dos eventos.

Os formulários de usuários, organizações, equipes e membros existentes foram reutilizados. Para operar pelo painel:

1. **Usuários:** criar/editar conta, papel global e estado.
2. **Organizações → Gerenciar membro:** incluir usuário e definir o papel organizacional.
3. **Equipes → Gerenciar membro:** incluir membro ativo da organização.
4. **Membros dos projetos:** selecionar projeto, usuário e papel contextual. Projetos organizacionais exigem vínculo organizacional ativo.
5. **Tarefas:** escolher responsável e colaboração entre os membros elegíveis do projeto.

Os seletores consultam o banco do ambiente atual. Não dependem de IDs, e-mails, nomes ou de um slug global específico de programador. O teste com slug global local `programmer` confirma que o papel contextual `developer` permite execução sem conceder administração global. Equipe continua sem conceder acesso automático aos seus projetos.

`ProjectAccess::panel()` foi preservado. Administrador global ativo entra sem projeto; administrador ativo de organização não arquivada pode entrar sem projeto; membro comum sem projeto visível não recebe acesso ao painel. Policies e serviços continuam protegendo rotas e gravações, incluindo bloqueio de autoelevação por programadores.

## Colaboração de tarefas

Relator e Responsável mantêm seus significados e campos originais. Os campos adicionados são:

| Campo | Seleção e efeito |
| --- | --- |
| Participantes | Vários membros operacionais ativos (`owner`, `lead`, `tech_lead`, `contributor`, `developer`, `developer_editor`). Podem executar/editar a tarefa quando ainda possuem permissão de contribuição no projeto. Não podem distribuir membros ou alterar permissões. |
| Revisores | Vários membros ativos com papel contextual `owner`, `lead`, `tech_lead` ou `reviewer`, explicitamente designados para a tarefa. |
| Aprovador | Um membro opcional, com os mesmos papéis elegíveis de revisão. Somente o aprovador designado pode concluir a tarefa em revisão quando esse campo está definido. |

As contas devem estar ativas, ter acesso atual ao projeto e, quando aplicável, pertencer à organização ativa. Papel global de leitor é excluído. Nem administrador global entra nesses seletores sem vínculo de projeto elegível. Gestores autorizados pela policy `assign` definem a colaboração; o servidor valida novamente os dados, mesmo em submissões forjadas.

O fluxo usa **os mesmos status e o mesmo `TaskLifecycleService`**:

- Execução envia para `review` usando a permissão atual de edição.
- Revisor ou aprovador designado pode devolver de `review` para `in_progress`.
- Com aprovador definido, somente ele conclui de `review` para `done`.
- Sem aprovador, havendo revisores, um dos revisores designados conclui de `review` para `done`.
- Sem revisores nem aprovador, a tarefa conserva o comportamento anterior de alteração de status.
- Criar diretamente em `done` com revisão/aprovação configurada é bloqueado no serviço; o fluxo deve passar pela revisão.

A ação Alterar status é compartilhada entre tabela e visualização. O Kanban passa pela mesma policy de transição e pelo mesmo serviço. Nenhuma nova máquina de aprovação, tabela de decisões ou aprovação de documentação foi criada. Ser revisor/aprovador de tarefa não concede aprovação de documentação.

Participantes aparecem na tabela e na visualização; revisores e aprovador aparecem na visualização. O histórico registra, por alteração, autor, data e snapshots anterior/posterior do responsável, participantes, revisores e aprovador. O histórico de status existente continua registrando as transições e seus motivos. O novo histórico começa a registrar mudanças desta versão em diante; não inventa eventos retroativos.

Vínculos antigos deixam de conceder operações quando revogados, mas continuam identificados na tarefa e no histórico. O gestor pode removê-los. Depois de removidos e salvos, só poderão ser incluídos novamente se voltarem a ser elegíveis. A edição inclui proteção contra sobrescrita por formulário desatualizado. Falhas de autorização/validação revertem a gravação e o histórico juntos.

## Migration e atualização local

Nova migration: **`database/migrations/2026_11_01_000001_add_task_collaboration.php`**.

Cria somente:

- `task_collaborators`: associação por tarefa, usuário e papel, sem duplicar o mesmo usuário/papel.
- `task_assignment_histories`: snapshots JSON e autoria do histórico.

Usa InnoDB, FKs, índices comuns e JSON sem default. Não altera/remove os campos existentes de tarefas, não atualiza contas e não faz backfill. O rollback destrutivo é bloqueado para preservar o histórico.

A migration de organizações de **23/10/2026 já existia e não foi alterada**. Ela e a nova migration foram aplicadas primeiro a uma cópia isolada do banco local, gerada de backup, e depois ao banco local principal com `--path` explícito. O backup está em:

`storage/app/private/local-access-before-20261101_131748_257e3c9e.sql`

A cópia de preflight está identificada no JSON de atualização. A comparação por hashes confirmou **todos os valores das colunas originais de todas as tabelas preexistentes**, excluindo apenas o registro de execução das migrations. Foram preservados usuários, hashes de senha, papéis, vínculos, projetos e tarefas. Tabelas novas e a coluna organizacional aditiva são mudanças esperadas. Não houve `migrate:fresh`, `db:wipe`, seeder, limpeza de tabelas nem importação de produção.

As ferramentas auxiliares têm funções distintas:

- `tools/inspect-local-access.php`: inventário somente leitura, restrito a ambiente local e conexão loopback.
- `tools/upgrade-local-collaboration.php`: backup e preflight em cópia local; só atualiza o banco local principal com `--apply`. Não usar na HostGator.
- `tools/validate-task-collaboration-mysql.php`: instalação/testes em banco aleatório de um servidor temporário local em porta não padrão. Não acessa o banco local principal.

## Arquivos alterados

| Área | Arquivos |
| --- | --- |
| Navegação/administração | `app/Providers/Filament/AdminPanelProvider.php`; `OrganizationResource`, `TeamResource`, `ProjectMembershipResource`, `ProjectResource`, `ProblemResource`, `UserResource`; `app/Filament/Pages/PermissionMatrix.php`; `resources/views/filament/pages/permission-matrix.blade.php` |
| Entradas novas | `app/Filament/Pages/Documentation.php`; `resources/views/filament/pages/documentation.blade.php`; `app/Filament/Resources/AuditLogs/AuditLogResource.php`; `Pages/ListAuditLogs.php` |
| Tarefas | `app/Models/Task.php`; `app/Models/TaskAssignmentHistory.php`; `app/Policies/TaskPolicy.php`; `app/Services/TaskCollaborationService.php`; `TaskCreationService.php`; `TaskLifecycleService.php` |
| Interface de tarefas | `app/Filament/Resources/Tasks/TaskResource.php`; `Pages/EditTask.php`; `Pages/ViewTask.php`; `Pages/TaskKanban.php` |
| Esquema | Nova migration `2026_11_01_000001_add_task_collaboration.php` |
| Testes | `tests/Feature/AccessManagementTest.php`; `tests/Feature/Filament/TaskResourceTest.php`; `tests/Feature/TaskCollaborationMigrationTest.php` |
| Ferramentas/evidências | Os três scripts e os quatro JSONs listados acima; este relatório e o relatório anterior de administração |

## Testes executados

PHP utilizado: **8.3.16**. O `php` padrão do terminal aponta para 8.2.12; os comandos foram executados com o caminho explícito do PHP 8.3.

| Validação | Resultado final |
| --- | --- |
| Regressão completa em SQLite em memória | **202 testes, 5.362 assertions, 28 ignorados, nenhuma falha** |
| Testes adicionais de atomicidade e ação de revisão, após a regressão | **2 testes, 15 assertions, passaram** |
| Preservação de dados na migration incremental | **1 teste, 7 assertions, passou** |
| Papel global local `programmer` com vínculo contextual | **1 teste, 5 assertions, passou** |
| Matriz e navegação após atualização de sua explicação | **2 testes, 28 assertions, passaram** |
| Consulta individual de Auditoria após reforço de autorização | **1 teste, 8 assertions, passou** |
| MySQL temporário 8.4.3 — AccessManagement + MySqlEditorValidation | **47 testes, 725 assertions, nenhuma falha** |
| MySQL — atomicidade e ação de revisão adicionais | **2 testes, 25 assertions, passaram** |
| MySQL — papel global `programmer` | **1 teste, 10 assertions, passou** |
| Backup + migrations sobre cópia do banco local existente | Preservação dos valores originais confirmada; aplicada depois ao banco local com a mesma confirmação |
| Pint e `git diff --check` | Passaram |

Cobertura inclui administrador/programador fictícios, menus e rotas, CRUD de contas, vínculos organizacionais/equipes/projetos, responsável único com vários participantes, tarefa sem colaboração adicional, participantes externos/inativos/leitores, revisor inadequado, solicitação forjada, atomicidade, histórico, formulário desatualizado, revogação, revisão e conclusão autorizada. Os nomes presentes nos testes antigos são apenas fixtures dentro dos bancos isolados, sem dependência de contas locais ou remotas.

O MySQL temporário usou a porta **13317** e bases aleatórias; os testes fazem rollback de seus dados sintéticos. O relatório confirma zero linhas de aplicação ao final da suíte. A instância temporária foi encerrada por shutdown normal. O diretório de dados e as bases de preflight foram preservados, sem limpeza destrutiva.

**MySQL 5.7:** o DDL e as consultas novos foram revisados para compatibilidade; não há CTE, funções de janela, índices funcionais ou JSON com default. A execução foi em MySQL 8.4.3, **não em 5.7**. A validação em homologação 5.7 continua necessária, respeitando o requisito existente da aplicação de MySQL >= 5.7.44. Não houve teste visual em navegador; foram usadas requisições HTTP e componentes Livewire.

## Git — executar manualmente após revisar o diff

Na máquina local, a partir da raiz do repositório:

```powershell
git switch -c feat/painel-colaboracao-tarefas
git diff --check
git diff --stat
git add app database/migrations/2026_11_01_000001_add_task_collaboration.php
git add resources/views/filament/pages/documentation.blade.php resources/views/filament/pages/permission-matrix.blade.php
git add tests/Feature/AccessManagementTest.php tests/Feature/Filament/TaskResourceTest.php tests/Feature/TaskCollaborationMigrationTest.php
git add tools/inspect-local-access.php tools/upgrade-local-collaboration.php tools/validate-task-collaboration-mysql.php
git add docs/filament-administration-audit.md docs/task-collaboration-and-publication.md
git add docs/local-access-inventory-before.json docs/local-access-inventory.json docs/local-collaboration-upgrade.json docs/task-collaboration-mysql-validation.json
git diff --cached --check
git diff --cached --stat
git commit -m "feat: organiza painel e adiciona colaboração nas tarefas"
git push -u origin HEAD
```

Conferir o conteúdo preparado antes do commit. `.env`, dumps SQL, dados temporários, logs e relatórios XML privados não integram o commit. Não usar `git add -f`. Nenhum desses comandos de alteração do Git foi executado nesta sessão.

## Publicação na HostGator — procedimento manual

1. Validar primeiro em homologação com PHP 8.3/MySQL 5.7 e banco independente. Repetir os cenários de painel/colaboração com contas fictícias. Gerar backup verificável dos arquivos e do banco de destino antes da publicação.
2. Conferir a branch/commit aprovada e o estado limpo do checkout. Na branch de publicação correta, executar `git fetch origin` e `git pull --ff-only origin <branch-aprovada>`. Não sobrescrever alterações locais do servidor.
3. Confirmar que `php -v` e o Composer usam PHP 8.3. Executar `composer install --no-dev --prefer-dist --optimize-autoloader` conforme o processo da instalação. Preservar `.env`, `storage` e os assets de produção; as mudanças não exigem CSS novo. Não enviar o arquivo `public/hot` do desenvolvimento.
4. Executar `php artisan migrate:status` e conferir esquema/histórico. **Não executar `php artisan migrate --force` sem restrição de caminho quando houver tabelas existentes com migrations base pendentes.** Se uma tabela incremental já existe, mas seu histórico está pendente, resolver essa divergência em preflight antes de executar a migration correspondente; não recriar nem apagar a tabela.
5. Com o estado validado em homologação e backup feito, aplicar apenas os caminhos necessários:

```bash
# Somente se a migration de organizações ainda não foi aplicada e suas tabelas não existem:
php artisan migrate --path=database/migrations/2026_10_23_000001_add_organization_access_management.php --force

# Nova colaboração de tarefas:
php artisan migrate --path=database/migrations/2026_11_01_000001_add_task_collaboration.php --force

php artisan filament:clear-cached-components
php artisan route:clear
php artisan config:clear
php artisan view:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Usar o executável PHP 8.3 correto quando `php` apontar para outra versão. Não executar as ferramentas locais de backup/preflight na HostGator. Não copiar o banco local para o servidor nem o servidor para o local. Os usuários e vínculos remotos serão lidos do banco remoto pela própria aplicação, sem depender de IDs locais.

6. Conferir após a publicação:
   - `migrate:status` indica a nova migration como aplicada; não há erros SQL nos logs.
   - Administrador vê os três grupos, Usuários, Papéis e permissões e Auditoria.
   - Programador recebe 403 em `/admin/users`, `/admin/users/create`, `/admin/permission-matrix` e `/admin/audit-logs`.
   - `/admin/documentation` e tarefas mostram somente projetos autorizados.
   - Em homologação, criação/edição de conta e vínculos funcionam; a tarefa mostra responsável, participantes, revisores e aprovador.
   - Em homologação, conclusão com aprovador exige o membro designado; revogação remove operações; nenhuma permissão de documentação é ampliada.
   - Contagens, atribuições, papéis e vínculos preexistentes continuam preservados. Em produção, validar inicialmente por leitura; não alterar Alex/Lauro para realizar testes.

Para reversão da versão, restaurar os arquivos anteriores e preservar as tabelas aditivas e os históricos. Não executar rollback destrutivo. Nenhum push, merge ou deploy foi realizado automaticamente.
