# CRM: funil de vendas (backend) — `002-crm-funil-vendas`

* **Autor:** Eduardo Sousa
* **Data:** 2026-12-09

## Visão geral

A feature `002-crm-funil-vendas` (branch `feature/002-crm-funil-vendas`) constrói o backend do funil de vendas do CRM. Esse backend ainda não existe: hoje `app/Http/Controllers/TenantCrmController.php` devolve dados fictícios (mock) às telas Vue que já existem em `resources/js/pages/tenant/crm/`.

É a primeira feature de uma cadeia definida em `specs/concepts_brief_integracao_crm.md` (§6.1 a §6.5). Ela entrega os 11 requisitos da §6.2. As features seguintes consomem o que ela expõe:

- `003-crm-funil-telas`: liga as telas ao backend;
- `proposta-no-funil`: cria a Proposta de Documentações a partir de uma oportunidade ganha que tem orçamento, e liga o orçamento à oportunidade;
- `proposta-financeiro`: lançamentos financeiros.

A `001-servicos-unificados` está Concluída.

**O que entra:**

- funis e etapas por tenant;
- oportunidades com dono, contato, prioridade, status (aberta/ganha/perdida), itens e valor calculado em centavos;
- atividades;
- catálogo de motivos de perda;
- reabertura;
- trava;
- Action única de Ganho;
- histórico;
- visibilidade por dono;
- transferência;
- padrões de permissão por cargo;
- métricas.

**O que não entra:** as telas, que ficam para a 003.

Seis lentes revisaram o conceito e conferiram as afirmações no código: design, codebase-details, zoom-out, comprehension, implementation-readiness e structural. A direção foi considerada coerente com a §6.2. Os problemas estão em quatro pontos:

1. o contrato com as telas atuais;
2. o caminho das permissões para os tenants já existentes;
3. as regras de exclusão e de estado;
4. as dependências de colunas que só nascem em `proposta-no-funil`.

## Análise

As referências `arquivo:linha` foram conferidas pelos revisores. Caminhos relativos à raiz do repositório.

### Bloqueador

**B1. "Manter a forma das props do mock" contradiz as decisões 2, 3 e 15.**
*Lentes: todas as seis.*

Cada item abaixo exige mudar o contrato:

- **Prioridade.** A decisão 2 usa `low/medium/high`. O mock, o tipo TS e o formulário usam `baixa/media/alta`, e o mock também usa `'baixa'`:
  - `TenantCrmController.php:83,137,211`;
  - `resources/js/types/crm/Deal.ts:54`;
  - `DealFormModal.vue:33,157-159`.

  O drawer imprime o valor cru (`DealDetailDrawer.vue:175`). Com dados reais, a tela mostraria "Prioridade high", o que fere a P-11.
- **Ganhas e perdidas no quadro.** O Kanban separa os cards só por `crm_stage_id`, sem olhar o status (`Kanban.vue:60-76`). Kanban e lista recebem o mesmo `deals` (`TenantCrmController.php:17-35`). Sem filtro no backend, oportunidades fechadas aparecem nas colunas, o que contradiz a decisão 3.
- **Métricas por funil.** `metrics` é um objeto único (`TenantCrmController.php:58-66`; `Deal.ts:16-21`). O funil é trocado só no cliente, sem nova requisição, e a tela abre em `pipelines[0]`, não no `is_default` (`Kanban.vue:45,62`).
- **"34,8% de 23".** Exige um campo novo de contagem. O template `{{ metrics.conversion_rate }}%` (`Kanban.vue:207`) não trata o caso sem fechamentos nem o arredondamento.
- **Etapas.** O Kanban, o drawer e o formulário mostram as `stages` de todos os funis sem filtro (`Kanban.vue:283`; `DealDetailDrawer.vue:219`; `DealFormModal.vue:196`).
- **Valor digitado.** O formulário tem "Valor Estimado" digitado (`DealFormModal.vue:63,137-145`). As oportunidades 4 e 5 do mock têm valor e `items: []` (`TenantCrmController.php:209-214,227-232`). As duas coisas contradizem "total sempre calculado".

O design precisa de uma tabela de contrato por rota e por campo, antes × depois, no modelo de `specs/001-servicos-unificados/design.md:227-236`.

**B2. Entre a 002 e a 003, a `main` mostraria dados reais com ações falsas.**
*Lentes: implementation-readiness (Bloqueador); zoom-out, design, structural, comprehension (Maior).*

Todas as escritas das telas só mudam o estado local:

- arrastar: `Kanban.vue:96-108`;
- criar, com `id: Date.now()`, `contact_id: 99` e "Carlos Eduardo" fixos: `Kanban.vue:115-134`;
- Ganho, Perdido, itens e atividades: `DealDetailDrawer.vue:73-138`.

Hoje a rota se declara "Prototipo Visual" (`routes/tenant.php:101`). Com dados reais, o usuário cria, arrasta e marca Ganho, e tudo some no reload. Esconder as ações é mudança visual e exige pedido explícito (P-13). O frontend fora da feature também é um afastamento das convenções §2 (`docs/convencoes_de_desenvolvimento.md:46`).

**B3. Os padrões de cargo da decisão 14 não chegam aos tenants existentes, e o mecanismo proposto conflita com a P-05.**
*Lentes: codebase-details, structural, implementation-readiness (Bloqueador); design, zoom-out, comprehension (Maior).*

- `applyRoleDefaults()` roda só no provisionamento (`app/Services/TenantPermissionService.php:108-113`; `app/Jobs/SeedTenantDatabaseJob.php:57`; convenções §9, linha 432: "nunca no sync").
- O `apply()` dá tudo só ao Administrador (`TenantPermissionService.php:103-105`).
- Nos tenants atuais, Vendedor, Gestor e Analista ficariam sem `crm.*`. Em dev acontece o mesmo: `composer tenants-migrate-fresh-seed` (`composer.json:83-87`) não chama `applyRoleDefaults`.
- **Conflito de regras.** A P-05 diz que, no tenant, permissões entram só pelo `TenantPermissionService` (`specs/constitution.md:104`), e esse service usa os models do Spatie (`TenantPermissionService.php:72-105`). A V6 (`specs/violacoes-conhecidas.md:14`) proíbe os models do Spatie em migration.
- **Precedentes.** O de conceder a um cargo por migration (`2026_10_15_100002_add_registry_protocols_and_reports_permissions.php:41-43`) está na V6. O compatível (`2026_12_04_100002_sync_services_permissions_and_remove_billable.php:40-41`) chama só o `apply()`.
- **Caminho sugerido.** Um método novo no `TenantPermissionService` que reaproveita o `intersect` de `:116,135`, para respeitar o plano. Ele seria chamado pelo `applyRoleDefaults()` e por uma migration de tenant única, declarada em "Afastamentos de convenção". Depois das gravações, `forgetCachedPermissions()`.

**B4. As regras de exclusão de etapa e de funil e o tipo das FKs não estão definidos, e a convenção leva a cascata.**
*Lentes: codebase-details, implementation-readiness, comprehension (Bloqueador); design, zoom-out, structural (Maior).*

- A convenção §3 (`docs/convencoes_de_desenvolvimento.md:72`) manda `onDelete('cascade')`. Aplicada a `crm_deals.crm_stage_id` ou `crm_pipeline_id`, excluir uma etapa apagaria as oportunidades, inclusive as fechadas, que guardam a etapa onde fecharam (decisão 3).
- A decisão 5 ("se a etapa foi excluída, vai para a primeira etapa") supõe soft delete ou FK não cascata.
- **Casos sem regra:**
  - etapa com oportunidades abertas;
  - funil padrão;
  - último funil;
  - funil sem etapas ativas;
  - unicidade de `is_default`, que o MySQL não garante (`concepts_brief_integracao_crm.md:95`);
  - coerência "a etapa pertence ao funil da oportunidade", com `crm_pipeline_id` denormalizado.
- **Precedentes:** `applicants`/`sellers` usam `restrictOnDelete` em `contact_id` (`2026_10_01_200002_create_applicants_table.php:16`). `app/Services/StageService.php:144-212` e `app/Services/CatalogService.php:16-129` já fazem ordem, travar, `moveTo`, `restore` e "Em uso".

**B5. Falta a matriz estado × ação × ator, e as decisões 5 e 6 se contradizem.**
*Lentes: design, structural (Bloqueador); comprehension, implementation-readiness, codebase-details (Maior).*

- **Transferência.** A decisão 6 diz que a oportunidade travada aceita transferência. A decisão 5 diz que a Ganha é "somente leitura, exceto atividades". A Ganha com proposta é justamente a travada.
- **Perda automática.** A transição Ganha travada → Perdida pelo sistema (`proposal_canceled`/`proposal_deleted`) é exigida pela `proposta-no-funil` (`concepts_brief_integracao_crm.md:264`). Do jeito que a decisão 6 está escrita, a trava recusaria essa transição. Também não se diz se a trava continua depois da perda.
- **Sem resposta:**
  - Perdida → Ganha direto, ou só reabrindo antes?
  - Troca de funil.
  - O Gestor ou o Admin com `view_all` edita, move, ganha ou exclui a oportunidade de outro dono?
  - Quem reabre uma Perdida?
  - A Perdida é editável?
  - Excluir Ganha ou Perdida é permitido?
  - O Admin cria oportunidade em nome de outro dono?
- **Divisão sugerida.** A Policy responde "quem", por dono, permissão e `view_all`, no padrão de `Proposal::scopeVisibleTo`/`isVisibleTo` (`app/Models/Proposal.php:120-151`) e de `app/Policies/ProposalPolicy.php:18-41`. O Service ou a Action responde "em que estado", por `isLocked()`/`isReopenable()`. Aplicar a trava "no service e na policy" cria duas fontes para a mesma regra.

**B6. "Tem orçamento", "tem proposta" e o bloqueio de exclusão dependem de colunas que não existem.**
*Lentes: structural, codebase-details (Bloqueador); design, implementation-readiness, comprehension, zoom-out (Maior).*

- `Quote` não tem `crm_deal_id` (`app/Models/Quote.php:24-33,73-102`). `Proposal` não tem `crm_deal_id` (`app/Models/Proposal.php:27-65`).
- Na 002:
  - o sinal da decisão 9 sempre devolve falso;
  - o bloqueio da decisão 10 não tem como ser testado (P-09);
  - a decisão 5 se justifica por um UNIQUE futuro.
- **Opções:**
  - (a) criar já as colunas anuláveis e UNIQUE nas tabelas de Documentações;
  - (b) publicar só um ponto de extensão (`hasQuote()`, `isDeletable()`), que a `proposta-no-funil` completa.
- **Requisito de desacoplamento** (structural). Os guardas do CRM devem depender só de estado do próprio CRM: `locked_at` e um atributo do motivo, por exemplo `reopenable = false` nos códigos de sistema. Não devem importar `Quote` nem `Proposal`.

**B7. O Vendedor, só com `crm.*`, não consegue escolher contato, produto nem serviço.**
*Lentes: comprehension (Bloqueador); design, implementation-readiness, codebase-details, structural (Maior).*

- `contact_id` é obrigatório, mas as buscas existentes exigem outras permissões:
  - `registrations.*.view`: `routes/tenant.php:114,124,134`;
  - `finance.*.view`: `:214,225`;
  - `documents.proposals.create`: `:285`;
  - `useContactLookup` aponta para `/registrations/...` (`resources/js/composables/useContactLookup.ts:102-103`).
- O catálogo exige `products.*`/`services.*`.
- São necessárias rotas de apoio sob `crm.*`, no precedente da 001 (`specs/001-servicos-unificados/design.md:253`), que devolvam o mínimo de dados pessoais (P-08).
- O modal tem "Cadastro Rápido" com CPF/CNPJ (`DealFormModal.vue:35-55,117-123,228-326`), e o conceito não diz se ele entra. Se entrar:
  - `phone` e `cell_phone` são NOT NULL (`2026_04_30_164413_create_contacts_table.php:21-22`);
  - `ContactService::store` exige endereço;
  - o unique de `cpf_cnpj` inclui excluídos;
  - reaproveitar `ContactService::getContactByCpfCnpj`/`restoreByDocument` (`app/Services/ContactService.php:84,99`);
  - um contato criado só pelo CRM não tem papel cadastral.

### Maior

**M1. A Action de Ganho e a perda pelo sistema não têm forma definida.**
*Lentes: design, codebase-details, structural, comprehension, implementation-readiness.*

- `app/Events`/`app/Listeners` não existem, e criá-los exige aprovação (P-10).
- Falta definir:
  - a assinatura;
  - o que é a "confirmação";
  - a exceção de recusa, com sufixo `Exception` (P-12);
  - como a `proposta-no-funil` se conecta: editando a Action ou por um colaborador injetado.
- O flash só tem `success/error/warning` com texto livre (convenções §7:362), então não leva um código de recusa que a tela possa usar para reenviar. Sugestão: exceção de domínio com código convertida em erro de validação de chave fixa.
- Falta a Action simétrica de perda pelo sistema. Ela é a única que aceita códigos de sistema, passa pela trava e grava `source = system`. A §6.2 (req. 4) também pede "a regra para motivo obrigatório em transições automáticas".
- **Contexto de tenant.** A Action vai chamar `ConvertQuoteToProposalAction`, que abre o próprio `$tenant->run` (`app/Actions/FeeCalculator/ConvertQuoteToProposalAction.php:36`). Decidir entre um método que "exige contexto já inicializado" (P-01) e confirmar que o `run()` aninhado é seguro. Não foi conferido na documentação do stancl.
- **Pasta:** `app/Actions/Crm/`, que segue a §4a e não é pasta-base nova.

**M2. Concorrência e idempotência das transições não estão especificadas.**
*Lentes: implementation-readiness, structural, codebase-details, design.*

- Toda transição (etapa, ganho, perda, reabrir, transferir, itens) deve seguir `$tenant->run` → `DB::transaction` → `lockForUpdate` → reconferir status e `locked_at`. É o padrão de `ConvertQuoteToProposalAction.php:36-44` e de `ProposalService.php:126`, e o brief B6 (`concepts_brief_integracao_crm.md:118-123`) pede o mesmo.
- Regras que faltam:
  - mover para a mesma etapa não faz nada;
  - a etapa de destino precisa ser do mesmo funil;
  - a segunda chamada de Ganho, Perda ou Reabrir lança exceção de domínio.
- Decidir entre "última gravação vence" e concorrência otimista (`from_stage_id`/`updated_at`).
- A posição do card na coluna não está no mock. Declarar se fica fora do escopo.

**M3. O inventário de permissões está incompleto e foge da convenção §9.**
*Lentes: todas as seis.*

- Hoje existem só `crm.deals.view` e `crm.pipelines.view` (`database/migrations/central/2026_10_28_100002_seed_crm_module_and_permissions.php:32-35`). A `crm.pipelines.view` não protege nenhuma rota, e o menu usa `crm.deals.view` (`resources/js/layouts/tenant-layout/TenantLayout.vue:62`).
- Faltam nomes para:
  - gestão de funis e etapas (`create/edit/delete` ou o `crm.pipelines.manage` de `docs/modulos/crm/overview.md:15`);
  - atividades;
  - motivos de perda;
  - reabrir.
- `view_all`, `transfer` e `manage` fogem das ações `view/create/edit/delete` (convenções §9:398), que todo o catálogo segue (`2026_10_06_173656_seed_core_permissions.php:18-173`). Opções: afastamento declarado, ou modelar como recurso (`crm.all_deals.view`, `crm.deal_owners.edit`).
- O padrão do Vendedor na decisão 14 não inclui `crm.pipelines.view`.
- Falta o mapa rota → permissão (P-07), incluindo as rotas de escrita criadas sem tela.

**M4. A fórmula e o armazenamento de `total_value` estão em aberto.**
*Lentes: todas as seis.*

- Gravado e recalculado, ou calculado na leitura? As métricas somam em SQL. Mas, quando a `proposta-no-funil` somar `quote_service.amount` (`Quote.php:78-81`), cada escrita do `UpdateQuoteAction` teria de recalcular a oportunidade, um acoplamento entre módulos.
- **Fórmula:** `(q×p)−d` ou `q×(p−d)`? O desconto é por linha?
- `quantity` é Decimal no rascunho (`overview.md:79-80`). Com quantidade decimal, falta a regra de arredondamento (P-04).
- Faltam as validações: desconto ≤ bruto da linha, `quantity > 0`, sem linha negativa.
- O item copia `name` e `unit_price` ou referencia o catálogo? `Product` e `Service` têm soft delete e `sell_value` (`Product.php:10,18`; `Service.php:14,21`).
- `item_type` + `item_id` (`overview.md:75-76`; `TenantCrmController.php:89-90`) não aceita FK. Alternativa: `product_id`/`service_id` anuláveis, com `CHECK`. O item livre usa `custom` (`Deal.ts:25`).
- `MoneyColumnsTest` (`tests/Feature/MoneyColumnsTest.php:37-52`) exige `bigint unsigned`, e as colunas novas entram no dataset.
- Risco de contar duas vezes o mesmo serviço, como item e no orçamento.

**M5. Escopo grande, com partes sem consumidor nesta feature.**
*Lentes: zoom-out, structural.*

- O §6.2.10 exige só "funil e etapa padrão por migration". Não existe tela de gestão: `resources/js/pages/tenant/crm/` tem só 4 arquivos.
- O CRUD de funis, etapas e motivos é o que cria o ramo "etapa excluída" da decisão 5.
- Na 002, a trava, o sinal de orçamento, o bloqueio de exclusão, a regra de reabrir para códigos de sistema e o parâmetro de confirmação não têm efeito observável. Seriam testados só por fixture.
- **Contra-argumento:** o §6.2 exige esses itens "antes de Aprovada", por causa da §15.5 (`convencoes_de_desenvolvimento.md:617`). A zoom-out responde que, quando a 002 estiver Concluída, a pasta vira histórico (D-01), e colunas novas podem entrar por migration nova (P-06).
- Sugestão: dividir em fases, como a 001 fez.

**M6. Os dados de referência ainda não são idempotentes de verdade.**
*Lentes: codebase-details, implementation-readiness, structural, comprehension, design.*

- Falta chave natural: `code` único nos motivos e no funil. Sem ela, renomear "Preço" e rodar de novo duplica as linhas.
- Os códigos de sistema precisam de `is_system`, ou seja, não selecionáveis e não editáveis.
- Contar os excluídos ao inserir (convenções §3:76-78), para não recriar o que o tenant apagou.
- Falta a lista das etapas padrão (nome, ordem, probabilidade, cor). Ela não pode ter "Fechado / Ganho" (`TenantCrmController.php:54`) e deve evitar "Proposta Enviada" (`:52`), que colide com o glossário (`concepts_brief_integracao_crm.md:92`).
- Declarar se o funil padrão é criado também em tenants sem o módulo CRM.

**M7. As métricas não definem fuso nem o efeito da reabertura.**
*Lentes: todas as seis.*

- `config/app.php:68` usa `'timezone' => 'UTC'`. O "mês corrente" e os "90 dias" cortam 3 horas antes em `America/Sao_Paulo`.
- Ao reabrir, `won_at`/`lost_at` são zerados? Sem isso, `won_this_month` conta a oportunidade reaberta, e a dupla contagem fica em aberto.
- A conversão sem fechamentos vem como `null` ou 0? Com qual arredondamento (o mock usa 1 casa)?
- As perdas automáticas por proposta pesam contra o vendedor na conversão (brief C1).
- Falta a definição exata das 4 métricas, em SQL ou pseudocódigo.

**M8. O payload não tem limite.**
*Lentes: design, implementation-readiness, zoom-out, structural, codebase-details.*

- O card usa só `deal.activities.length` (`Kanban.vue:340-344`), mas o formato atual levaria todas as atividades e itens.
- A lista filtra tudo no cliente (`List.vue:41,65-79`), e as fechadas se acumulam para sempre. A convenção §10.2:471-476 manda `ServerDataTable` para listas sem limite.
- Sugestões:
  - `activities_count` (`withCount`);
  - lista paginada no servidor;
  - índices `(crm_pipeline_id, status, user_id)`, `(status, won_at)`, `(status, lost_at)` e `crm_deal_histories(crm_deal_id)`.

**M9. A exclusão de oportunidade, de contato e de dono não está definida.**
*Lentes: design, codebase-details, structural.*

- Falta decidir entre soft e hard delete da oportunidade. O hard delete apaga o histórico em cascata. O padrão do projeto é soft delete (convenções §3:73).
- `User` usa `SoftDeletes` (`app/Models/User.php:16`). Leitura com `withTrashed` para o dono.
- `Contact::hasRemainingRoles()` (`app/Models/Contact.php:76-87`) só serve ao `deleteIfOrphaned()` (`:123-131`, chamado em `ClientService.php:63`, `EmployeeService.php:71` e `SupplierService.php:69`). Alternativa: um `hasCrmDeals()` no padrão de `hasFinancialEntries` (`Contact.php:95-115`).
- Falta decidir se excluir um contato com oportunidades fica bloqueado.

**M10. O histórico não tem formato definido.**
*Lentes: codebase-details, implementation-readiness, design, comprehension, structural.*

- Falta o enum de eventos: criada, etapa, ganha, perdida, reaberta, transferida, item, travada.
- Colunas a decidir: `user_id` anulável e `source` (são as duas, não "ou"), `trigger_type/trigger_id`, de/para de etapa, status e dono.
- O motivo é gravado com código e rótulo da época, sem dado pessoal (P-08).
- Não reutilizar `activity_logs`: lá `user_id` não é anulável (`2026_04_14_163955_create_activity_logs_table.php:16`).

**M11. Testes existentes quebram, e há armadilhas no ambiente de teste.**
*Lentes: todas as seis.*

- `tests/Feature/CrmPermissionsTest.php:32-33` e `:51-52` exigem exatamente as 2 permissões atuais.
- `:102-108` espera que o Gestor não tenha `crm.deals.view`. Esse teste falha, porque o tenant compartilhado aplica `applyRoleDefaults()` (`tests/Support/TenantRegistry.php:62-65`).
- `:82` perde o sentido, e `:97-100` cobre só 2 rotas.
- O `sharedTenant()` roda em transação (`TenantRegistry.php:72-80`). Por isso, concorrência real não é testável ali, e rodar de novo uma migration com DDL quebra o isolamento.
- `Product` não tem `HasFactory` (`Product.php:8-10`).
- Faltam testes de isolamento entre os tenants A e B (constituição §4) e de migration de dados rodada duas vezes.

**M12. A visibilidade cria um segundo mecanismo no sistema.**
*Lentes: structural, comprehension, codebase-details.*

A Proposta filtra por cargo (`Proposal.php:120-151`, `hasOnlyProposalRestrictedRoles`). O CRM filtra por permissão (`view_all`). O design precisa definir `CrmDeal::scopeVisibleTo(User)`, a usar na Policy e nas métricas, e justificar a diferença em "Alternativas".

**M13. Produtos e Serviços são módulos do plano.**
*Lentes: comprehension, zoom-out, structural.*

Produtos e Serviços são módulos separados (`seed_core_modules.php:20-21`), e o CRM tem `requires_modules = null` (`seed_crm_module_and_permissions.php:63`). Um tenant com CRM e sem Produtos pode escolher item do tipo produto?

**M14. Faltam a seção de Deploy e o rollback.**
*Lente: implementation-readiness.*

- Ordem: `migrate` → `tenants:migrate`.
- As tabelas seguem a ordem de FK: `crm_pipelines` → `crm_stages` → `crm_loss_reasons` → `crm_deals` → `crm_deal_items` → `crm_activities` → `crm_deal_histories`. Depois entram os dados de referência e as permissões.
- DDL com `Schema::hasTable`, porque o MySQL faz commit implícito.
- Depois: `optimize:clear`, `queue:restart` e `up`.
- O rollback apaga os dados operados. Aceitar como risco. Modelo: `specs/001-servicos-unificados/design.md:255-281`.

**M15. Afastamentos de convenção a registrar.**
*Lente: structural, com apoio de codebase-details e implementation-readiness.*

- §2 (`:46`): frontend adiado para a 003.
- §3 (`:72`): FKs sem cascata.
- §8 (`:371`): `tenant.crm.kanban`/`list` (`routes/tenant.php:102-103`) mantidos, mais ações customizadas.
- §9 (`:398`): ações `view_all`/`transfer`/`manage`.
- §9 (`:432`): se B3 conceder aos cargos existentes.

P-05, P-07 e P-08 não podem ser afastados.

### Menor

- **m1. Seeders de desenvolvimento** (codebase-details, zoom-out, comprehension, structural, implementation-readiness).
  - As oportunidades 4 e 5 do mock ficariam com R$ 0, e a 3 está numa etapa "Fechado / Ganho" que não vai existir.
  - Os IDs fixos (contatos 10 a 14, usuários 1 e 2) não podem ser copiados.
  - O script `tenants-migrate-fresh-seed` roda só o `TenantUserSeeder` (`database/seeders/TenantUserSeeder.php:18-22`).
  - Nome pela §4a: `TenantCrmDealSeeder`.
- **m2. Glossário** (todas). "Nova Proposta", "Propostas Ativas" e "Listagem de Propostas" (`Kanban.vue:156,165,215`; `List.vue:124,136`) colidem com `Proposal`. "Vendedor" (`RolesEnum.php:23,29`) colide com "vendedor do imóvel". O menu "Vendas" (`TenantLayout.vue:98-124`; `sales.*` em `seed_core_permissions.php:31-38`) não tem rotas e seria um terceiro "orçamento". As mensagens do backend devem usar "oportunidade".
- **m3. Comentários com IDs antigos.** `seed_crm_module_and_permissions.php:8-10` cita "P-14 / V-15". `2026_10_28_100009_...php:13` e `CrmPermissionsTest.php:57` citam "V-12", que hoje é outra coisa (`violacoes-conhecidas.md:20`). A P-06 proíbe editar migration aplicada. Corrigir só o teste e não repetir o erro.
- **m4. `TenantCrmController.php:10` tem um `__construct` vazio**, proibido pela convenção §7:352.
- **m5. O `overview.md` não serve de molde.** Usa subpasta `Tenant\` e nomes sem prefixo (`:98-103`, contra a P-12) e `update_stage` com underscore (`:110`). As rotas novas seguem `tenant.crm.deals.<acao>`. O comentário "Prototipo Visual" sai.
- **m6. Nomes com prefixo.** Já existem `Stage`, `StageService` e `ProposalStage`. Usar `CrmStage`, `CrmPipeline`, `CrmLossReason`, `CrmDealStatusEnum` etc.
- **m7. `contact_phone` e `contact_name`** (`TenantCrmController.php:76`). Escolher entre `phone` e `cell_phone` (`Contact.php:21-22`) e entre `name_corporatereason` e `fantasy_name`.
- **m8. Validações não ditas:** tamanho de `title`, `expected_close_date` no passado, contato inativo, nome do motivo único, motivo em uso (desativar, não excluir), nota livre na perda.
- **m9. Grupo de middleware.** As rotas novas entram no grupo `RedirectProposalRestrictedUsersMiddleware` (`routes/tenant.php:98-104`).
- **m10. Atividades.** Falta dizer quem edita ou exclui, se a Perdida aceita atividade e se `completed_at` gera histórico. O drawer só aceita nota, ligação e reunião (`DealDetailDrawer.vue:51`), e `CrmActivity` não tem `due_date`/`completed_at` (`Deal.ts:34-40`). Esses campos entram como adição.
- **m11. Transferência.** Conferir se o novo dono está ativo e se tem a permissão efetiva (cargo ou direta). Um dono sem `edit` ou desativado deixa a oportunidade visível só para quem tem `view_all`.
- **m12. Ordem dos cards na coluna.** Não há coluna de posição. Sugestão: prioridade e depois `updated_at`.
- **m13. Não-meta faltando.** A automação "anexar contrato ao Meu Drive" (`overview.md:36`) não está nas não-metas.
- **m14. Logs.** `Log::` nas escritas do CRM grava tenant, ação e `deal_id`. Para `QueryException`, só a classe e o SQLSTATE (P-08, §7). Não copiar a V8 e a V9.
- **m15. Reconciliação.** Um command opcional (brief B13) listaria: ganha sem `won_at`, perdida sem motivo, `total_value` diferente da soma dos itens, etapa de outro funil.
- **m16. A cadeia passou de 4 para 5 features** (`concepts_brief_integracao_crm.md:235-240`; `001/design.md:27-34`). Registrar em "Visão geral". Atualizar `docs/modulos/crm/overview.md` na conclusão (`:26`, `:33-36`, `:135-139`) exige pedido explícito (D-02).

## Metas × Não-metas

**Metas**

- Persistir funis, etapas, oportunidades, itens, atividades, motivos de perda e histórico no banco do tenant.
- Status Aberta, Ganha e Perdida, separado da etapa, com Ganho e Perdido como áreas fixas do quadro.
- Uma Action única de Ganho, pela qual passa todo caminho até Ganho, que pode recusar a transição.
- Motivo de perda obrigatório, de um catálogo por tenant, com códigos de sistema não selecionáveis.
- Reabertura de Perdida e de Ganha sem proposta, com as restrições da decisão 5.
- Trava como estado de primeira classe (`locked_at`, `locked_reason`).
- `total_value` como receita da empresa, calculado por uma única função, em centavos.
- Visibilidade por dono, com `view_all` para Administrador e Gestor. Transferência registrada em histórico.
- Permissões novas pelo par de migrations central + tenant, e padrões por cargo.
- As 4 métricas por funil, respeitando a visibilidade.
- Sinal "tem orçamento" exposto às features seguintes.
- `Contact::hasRemainingRoles()` passa a considerar as oportunidades.
- Funil, etapas e motivos padrão por migration idempotente. Oportunidades fictícias por seeder de desenvolvimento.
- O contrato de props para a `003-crm-funil-telas`.

**Não-metas**

- Ligar as telas (fica para a `003-crm-funil-telas`).
- Automação Ganho → contas a receber.
- Baixa de estoque no Ganho.
- Alertas e notificações de prazo das atividades.
- Criar o vínculo orçamento ↔ oportunidade e a trava em si (ficam para a `proposta-no-funil`).
- `customer_total` (valor que o cliente paga) e a soma de `quote_service.amount` (ficam para a `proposta-no-funil`).
- Visibilidade por dono em orçamentos e propostas (fica para a `proposta-no-funil`).
- Proposta a ser incluída pelo autor, apontada pela lente design: anexar o contrato ao Meu Drive (`overview.md:36`).

## Alternativas avaliadas

1. **Etapas marcadas como Ganho ou Perdido (flag `is_won`/`is_lost`).** Exigiria a invariante "no máximo uma por funil", que o MySQL não garante, e mistura status com posição. Rejeitada pelo autor: Ganho e Perdido são status, com áreas fixas fora das colunas (decisão 3).
2. **Valor estimado digitado quando não há itens.** Rejeitada pelo autor: `total_value` é sempre calculado (decisão 2). Risco registrado pela lente design: vendedores podem criar itens livres falsos para ter valor no funil.
3. **Motivo de perda como enum fixo.** Seria o mais simples. Rejeitada pelo autor: catálogo por tenant, com Administrador e Gestor podendo adicionar motivos (decisão 4). A zoom-out sugere manter o enum como alternativa caso o CRUD de motivos seja adiado.
4. **Automação Ganho → contas a receber.** Rejeitada pelo autor: não-meta, retirada do CRM (decisão 11). A baixa de estoque também (decisão 11).
5. **Backend e telas numa só feature.** Rejeitada pelo autor: telas na `003-crm-funil-telas` (decisão 1). As lentes apontam que, mesmo separadas, as duas podem precisar entrar juntas na `main` (B2).
6. **Visibilidade por cargo, como em `Proposal::scopeVisibleTo`.** Rejeitada pelo autor: visibilidade por permissão `crm.deals.view_all` (decisão 12). A diferença precisa de justificativa no design (M12).
7. **Permissões por models do Spatie em migration.** Rejeitada pelo autor por causa da V6 (decisão 14). Falta definir o mecanismo compatível com a P-05 (B3).
8. **Eventos e listeners para o gancho do Ganho.** Rejeitada pelas lentes: exige a pasta-base nova `app/Events` (P-10), e a ordem e a transação ficam implícitas. Uma Action única é mais simples.
9. **Guards plugáveis registrados no container.** Rejeitada pela design como abstração especulativa (YAGNI). A structural sugere a versão mínima disso: um colaborador opcional por interface (M1, em aberto).
10. **`item_type` + `item_id` polimórfico sem FK.** Rejeitada pela design: não aceita FK. Proposta: `product_id`/`service_id` anuláveis com `CHECK`.
11. **Derivar o funil só da etapa, sem `crm_pipeline_id` na oportunidade.** Rejeitada pela design: com a etapa excluída, as fechadas perdem o funil, e as métricas ficam caras.
12. **Conceder os padrões de cargo pelo `sync`.** Rejeitada: desfaria os ajustes do administrador (convenções §9:432).
13. **Reutilizar `activity_logs` como histórico.** Rejeitada: `user_id` não é anulável (`2026_04_14_163955_create_activity_logs_table.php:16`), e não há ator de sistema.
14. **Recalcular `total_value` por evento.** Rejeitada pela zoom-out: não há `app/Events`, e acoplaria Documentações ao CRM. A escolha entre valor gravado com uma função de recálculo e valor calculado na leitura continua em aberto (questão 14).

## Decisões e preparação para os próximos passos

### Decisões do autor (2026-12-09)

1. **Escopo.** Backend e contrato apenas. As telas não são ligadas aqui: vão para a `003-crm-funil-telas`, logo depois desta e antes da `proposta-no-funil`. O backend mantém a forma das props do mock do `TenantCrmController` (kanban e lista), para que as telas atuais continuem funcionando, agora com dados reais. As oportunidades do mock viram seeders de desenvolvimento, só com dados fictícios (exceção da P-05). O funil e as etapas padrão são dados de referência e entram por migration idempotente (P-05).
2. **Entidades.**
   - Funis (`crm_pipelines`) e etapas (`crm_stages`), geridos pelo tenant.
   - Oportunidades (`crm_deals`) com:
     - dono `user_id`;
     - `contact_id` (cadastro unificado de Contato);
     - funil e etapa;
     - título;
     - prioridade: enum `low/medium/high`, exibido como Baixa/Média/Alta; o mock usa `alta`/`media`;
     - `expected_close_date`;
     - status `open/won/lost`;
     - `won_at`/`lost_at`.
   - Itens da oportunidade: produto, serviço ou item livre.
   - `total_value` é a RECEITA da empresa. É sempre calculado, nunca digitado, por uma única função de service: soma de (quantidade × preço unitário − desconto), em centavos (P-04).
   - Depois, a `proposta-no-funil` estende a mesma função, somando só a parte de serviços do orçamento (`quote_service.amount`), nunca emolumentos ou ITBI. O "valor que o cliente paga" (`customer_total`, calculado e não gravado) também fica para a `proposta-no-funil`.
   - Atividades (ligação, reunião, e-mail, tarefa, nota), com `due_date`/`completed_at` opcionais. Sem alertas nem notificações de prazo (não-meta).
3. **Ganho e Perdido.** São status separados da etapa. No quadro, são áreas fixas de soltar, fora das colunas de etapa (não são etapas marcadas). Soltar mantém o `crm_stage_id` (a etapa em que fechou). Oportunidades Ganhas e Perdidas saem do quadro e aparecem na lista, com filtros. Perdido exige motivo.
4. **Motivos de perda.** Catálogo por tenant, com padrões por migration (Preço, Concorrente, Prazo, Desistência). Administrador e Gestor podem adicionar motivos. Os códigos de sistema `proposal_canceled` e `proposal_deleted` existem, mas o usuário nunca pode escolhê-los.
5. **Reabrir.**
   - Uma Perdida pode ser reaberta. Volta a aberta na mesma etapa; se essa etapa foi excluída, vai para a primeira etapa do funil. O motivo sai da oportunidade e fica no histórico.
   - Uma Perdida com motivo `proposal_canceled`/`proposal_deleted` NÃO pode ser reaberta (é preciso criar outra oportunidade), porque `proposals.crm_deal_id` será UNIQUE.
   - Uma Ganha sem proposta pode ser reaberta pelo dono, pelo Administrador ou pelo Gestor, com registro no histórico.
   - Uma Ganha é somente leitura, exceto atividades. Para editar, é preciso reabrir.
6. **Trava.** Estado de primeira classe (`locked_at`, `locked_reason`), aplicado no service e na policy. Uma oportunidade travada ainda aceita atividades e transferência. Não pode mudar de etapa, ser editada, excluída nem reaberta. Quem trava é a `proposta-no-funil`.
7. **Ganho por Action.** A transição para Ganho é exposta como uma Action, não presa ao controller, que aceita uma confirmação e pode recusar a transição. É o gancho que a `proposta-no-funil` vai usar. Todo caminho até Ganho passa por ela.
8. **Histórico** (`crm_deal_histories`), com ator de sistema (`user_id` anulável ou coluna `source`) e o ID de quem disparou.
9. **Sinal "tem orçamento".** O CRM expõe esse sinal às features seguintes. O vínculo em si é criado pela `proposta-no-funil`.
10. **Exclusão.** Excluir uma oportunidade fica bloqueado quando ela tem orçamento ou proposta. `Contact::hasRemainingRoles()` passa a contar as oportunidades.
11. **Não-metas.** A automação "Ganho → contas a receber" do `docs/modulos/crm/overview.md` sai do CRM. A baixa de estoque no Ganho também é não-meta.
12. **Visibilidade.** Cada usuário vê só as próprias oportunidades. Administrador e Gestor veem todas (`crm.deals.view_all`). As métricas seguem a visibilidade. A visibilidade por dono em orçamentos e propostas fica para a `proposta-no-funil`, onde o vínculo aparece. Depois do Ganho, o Analista processa a proposta, e o Vendedor só tem acesso ao CRM. Por isso o card mostra o número e o status da proposta, sem um link que o Vendedor não conseguiria abrir.
13. **Transferência.** Administrador e Gestor podem transferir uma oportunidade para outro dono (`crm.deals.transfer`). O novo dono precisa ter `crm.deals.edit`. A transferência fica no histórico.
14. **Padrões por cargo.** Os cargos existem em todo tenant pelo `RolesEnum`. Hoje Vendedor e Gestor não recebem nada em `TenantPermissionService::applyRoleDefaults`. Os padrões passam a ser:

    | Cargo | Permissões |
    | --- | --- |
    | Administrador | todo `crm.*` |
    | Gestor | todo `crm.*` (gestão de funis, `view_all`, transferência) |
    | Vendedor | `crm.deals` view/create/edit/delete (das próprias) e atividades; SÓ permissões do CRM |
    | Analista | o mesmo do Vendedor, mais os `documents.*` que já tem |

    Só o Analista vai originar oportunidades com orçamento (pela calculadora, na `proposta-no-funil`). O Vendedor pode excluir a própria oportunidade, sujeito à decisão 10. As permissões novas entram pelo par de migrations central + tenant (P-05), com query builder e não com os models do Spatie (V6 em `specs/violacoes-conhecidas.md`).
15. **Métricas** (por funil, respeitando a visibilidade):
    - `total_open_value`: soma de `total_value` das abertas;
    - `won_this_month`: soma de `total_value` das ganhas com `won_at` no mês corrente;
    - `active_deals_count`: quantidade de abertas;
    - `conversion_rate`: ganhas ÷ (ganhas + perdidas) entre as fechadas nos últimos 90 dias, sempre exibida com a contagem (ex.: "34,8% de 23").

### Decisões do autor, segunda rodada (2026-12-09)

Tomadas depois da revisão Goldfish. Onde contradizem a primeira rodada, valem estas.

- **R1. Janela entre a 002 e a 003 (B2; revê a decisão 1).** A 002 entrega o backend testado: o service de leitura que monta as props no formato do mock e as rotas de escrita. As rotas `tenant.crm.kanban` e `tenant.crm.list` **continuam com o mock** até a 003, que troca o controller para os dados reais junto com as ações de verdade. Nenhuma tela muda nesta feature (P-13).
- **R2. Padrões de cargo nos tenants existentes (B3; revê o fim da decisão 14).** Um método novo no `TenantPermissionService` (nome provisório `applyCrmRoleDefaults`) aplica os padrões da decisão 14, e a migration de tenant o chama. O método é aditivo e só concede a um cargo que ainda não tem nenhuma permissão `crm.*`, para não desfazer um ajuste do administrador. Como `applyRoleDefaults` hoje só roda no provisionamento, isso é um afastamento da §9 das convenções e vai declarado no design. As permissões de tenant passam pelo `TenantPermissionService`, como manda a P-05. "Query builder" vale só para a migration central. A V6 (models do Spatie direto na migration de tenant) não é copiada.
- **R3. Vínculo com orçamento e proposta (B6; revê as decisões 9 e 10).** A 002 não cria `quotes.crm_deal_id` nem `proposals.crm_deal_id`. Ela publica pontos de extensão no model ou no service da oportunidade (`hasQuote()`, `isDeletable()`), que nesta feature se apoiam só em `locked_at` e devolvem "sem orçamento". A `proposta-no-funil` cria as colunas e completa esses métodos. Custo aceito: o bloqueio por orçamento ou proposta só ganha teste real na feature seguinte.
- **R4. Trava e estados (B5; resolve a contradição entre as decisões 5 e 6).**
  - Transferir é trocar o dono, não o conteúdo: vale em qualquer status, travada ou não.
  - As transições feitas pelo sistema (`source = system`), como a perda por `proposal_canceled`/`proposal_deleted`, passam pela trava. As do usuário, não.
  - Depois de uma perda pelo sistema, a trava continua, porque essa oportunidade não reabre (decisão 5).
  - O design traz a matriz completa estado × ação × ator.

### Padrões propostos para as demais questões (aceitar ou corrigir no `egm-draft`)

O autor pediu que o agente propusesse um padrão para cada questão restante. Os números seguem a lista de questões da revisão. As questões 1, 4, 5 e 9 foram resolvidas por R1 a R3. Cada padrão vale até o autor corrigir.

**P2. Contrato campo a campo (B1).** Como as telas seguem no mock até a 003 (R1), o contrato é escrito para a 003 consumir:
- A prioridade vai como `priority` (`low/medium/high`) mais `priority_label` (Baixa/Média/Alta). A 003 troca o tipo TS.
- As métricas são de um funil só, escolhido por `?pipeline_id`. Sem o parâmetro, vale o funil `is_default`. Trocar de funil recarrega a página pelo Inertia (`only: ['metrics', 'deals', 'stages']`).
- A conversão vai como `conversion_rate` (número com uma casa decimal, ou `null` quando não há fechamentos) e `closed_deals_count`.
- O kanban recebe só as oportunidades abertas do funil. As etapas vêm filtradas pelo funil, em ordem de `order`. A lista de funis traz o padrão primeiro.
- "Funcionar" quer dizer estar correto, não só renderizar. Quem confere é o aceite da 003.

**P3. Paginação e payload (M8).**
- A lista sai paginada no servidor já na 002: 25 por página, com filtros de status, funil, dono, motivo de perda e busca.
- O kanban devolve as abertas do funil sem paginação. Cada card traz `items_count` e `activities_count`, sem os itens e atividades completos.
- Os itens e as atividades vêm só no detalhe da oportunidade.

**P6. Nomes das permissões (M3).** Seguem o formato `<modulo>.<recurso>.<acao>` da §9, sem afastamento:

| Permissão | Para quê |
| --- | --- |
| `crm.deals.view/create/edit/delete` | Oportunidades próprias. `edit` também cobre itens, atividades, ganhar, perder e reabrir |
| `crm.all_deals.view` | Ver as oportunidades de todos (substitui `view_all`) |
| `crm.deal_owners.edit` | Transferir e escolher outro dono ao criar (substitui `transfer`) |
| `crm.pipelines.view/create/edit/delete` | Funis e as etapas deles |
| `crm.loss_reasons.view/create/edit/delete` | Catálogo de motivos de perda |

- Não existe `crm.deals.win`: o Ganho exige `crm.deals.edit`, e a Action confere o resto.
- O Vendedor e o Analista recebem `crm.pipelines.view` e `crm.loss_reasons.view`, porque precisam escolher funil e motivo.

**P7. Matriz estado × ação × ator (B5).**
- Quem tem `crm.all_deals.view` faz, em qualquer oportunidade, tudo o que o dono faz na sua: editar, mover, ganhar, perder, reabrir e excluir.
- Uma Perdida pode ser reaberta pelo dono, pelo Administrador e pelo Gestor.
- Uma Perdida é somente leitura, como a Ganha, e aceita atividades.
- Ganha e Perdida podem ser excluídas, exceto se estiverem travadas (decisão 10 e R3).
- De Perdida não se vai direto para Ganha: é preciso reabrir primeiro.
- Uma oportunidade aberta pode trocar de funil. Ela vai para a primeira etapa do funil novo, e a troca fica no histórico.
- O Administrador e o Gestor podem criar uma oportunidade em nome de outro dono, por `crm.deal_owners.edit`. O dono escolhido precisa ter `crm.deals.edit`.

**P8. Motivo nas transições automáticas.** Toda perda tem motivo. Na perda pelo sistema, o próprio sistema preenche o código de sistema. A nota livre (P22) é opcional.

**P10. Gancho do Ganho (M1).**
- A `proposta-no-funil` edita a Action do Ganho. Um colaborador injetado seria uma abstração com um único uso (YAGNI).
- Na 002, a Action já recusa com uma exceção de domínio de código fixo (por exemplo, oportunidade travada, já fechada ou com status mudado no meio). O controller converte a exceção em erro de validação na chave `status`, em pt-BR.
- O parâmetro de confirmação entra só na `proposta-no-funil`, que é quem tem o que confirmar.
- Uma única Action de perda atende o usuário e o sistema (`source`, motivo).
- As Actions declaram no PHPDoc que exigem contexto de tenant já inicializado (P-01) e não abrem `$tenant->run` por conta própria. Assim, a `proposta-no-funil` pode chamá-las de dentro do seu contexto sem aninhar.

**P11. Exclusão de etapa e funil (B4).**
- Uma etapa não pode ser excluída se alguma oportunidade aponta para ela, em qualquer status. O usuário move as oportunidades antes.
- Um funil não pode ser excluído se tem oportunidades, se é o padrão ou se é o último funil.
- As FKs `crm_deals → crm_stages/crm_pipelines` e `crm_stages → crm_pipelines` são `restrict`.
- A coerência etapa ↔ funil é validada no service.
- Só pode haver um `is_default`: marcar um funil como padrão desmarca os outros na mesma transação, com `lockForUpdate`.
- Consequência: o caso "etapa excluída" da decisão 5 deixa de existir e sai da regra.

**P12. Gestão de funis, etapas e motivos (M5).** O CRUD no backend fica na 002. As telas de gestão entram na 003, junto com o kanban e a lista. Trava, sinal de orçamento e confirmação seguem R3 e P10: viram código na 002 como pontos de extensão com nome.

**P13. Dados de apoio para o Vendedor (B7).** Como o Vendedor só tem permissões do CRM, as buscas de que ele precisa ficam sob `crm.*`:

| Rota de busca | Permissão | Devolve |
| --- | --- | --- |
| Contatos | `crm.deals.create` | `id`, nome, tipo PF/PJ, telefone, e-mail e CPF/CNPJ mascarado (só os 4 últimos dígitos, P-08) |
| Produtos e serviços | `crm.deals.edit` | `id`, nome, `sell_value`, só os ativos |
| Usuários que podem ser donos | `crm.deal_owners.edit` | `id` e nome |

- Há um cadastro rápido de contato na 002, sob `crm.deals.create`: nome, tipo, CPF/CNPJ e telefone. Ele reusa `ContactService::getContactByCpfCnpj` e `restoreByDocument` e não usa o `ContactService::store`, que exige endereço.
- O contato criado não ganha papel de cliente, fornecedor ou funcionário. O que o mantém vivo é a oportunidade (decisão 10).

**P14. `total_value` (M4).**
- É gravado na oportunidade e recalculado por uma função única do service, na mesma transação que muda os itens, com a oportunidade travada por `lockForUpdate`.
- A `proposta-no-funil` estende essa função. Os serviços do orçamento nunca viram itens da oportunidade, então nada é contado duas vezes.

**P15. Itens (M4).**
- `quantity` é `decimal(10,2)`, porque cobre horas.
- O total da linha é `round(quantity × unit_price) − discount`, arredondado meio para cima, em centavos.
- O desconto é por linha, em centavos, e não pode passar do bruto da linha.
- O item guarda uma foto do nome e do preço unitário da época.
- `product_id` e `service_id` são FKs anuláveis separadas, junto com `item_type`. O item livre não tem nenhuma das duas.
- O `total_price` da linha é gravado.

**P16. Módulos do plano (M13).** O CRM não exige Produtos nem Serviços. O tipo de item oferecido depende dos módulos ativos do tenant, e o item livre está sempre disponível.

**P17. Exclusão de oportunidade, contato e dono (M9).**
- A oportunidade tem soft delete. Itens, atividades e histórico ficam.
- `Contact::hasRemainingRoles()` conta só as oportunidades não excluídas. Excluir um contato que tem oportunidade viva fica bloqueado.
- Um dono excluído (soft delete) ou desativado mantém o `user_id` nas oportunidades. A tela mostra o nome com "(desativado)", e o Administrador e o Gestor transferem. Nada é reatribuído automaticamente.

**P18. Concorrência (M2).**
- Vale a última gravação.
- Toda transição roda em `DB::transaction` com `lockForUpdate` na oportunidade e confere de novo o status e a trava dentro da transação.
- A posição do card dentro da coluna fica fora do escopo. A coluna ordena por `created_at`, da mais recente para a mais antiga.

**P19. Métricas (M7).**
- O mês corrente e os 90 dias são calculados no fuso `America/Sao_Paulo` e convertidos para UTC na consulta. A aplicação roda em UTC (`config/app.php:68`).
- Reabrir zera `won_at`/`lost_at`, e o valor anterior fica no histórico.
- Perdas por motivo de sistema ficam fora da conversão, no numerador e no denominador: não são perdas de venda.

**P20. Funil padrão (M6).**
- O funil "Funil padrão" é criado por migration em todos os tenants, com ou sem o módulo CRM. Assim, ativar o módulo depois não exige outra carga.
- As etapas são Prospecção (10%, `#64748b`), Qualificação (30%, `#3b82f6`), Orçamento enviado (60%, `#8b5cf6`) e Negociação (80%, `#f59e0b`).
- O mock usa "Proposta Enviada", que colide com a Proposta de documentação (glossário). "Fechado / Ganho" sai, por causa da área fixa.
- Funil e motivos têm uma chave natural `code`, para a migration ser idempotente. Os códigos dos motivos são `price`, `competitor`, `deadline`, `withdrawal`, `proposal_canceled` e `proposal_deleted`, e os dois últimos são `is_system`.

**P21. Histórico (M10).**
- Eventos: `created`, `stage_changed`, `pipeline_changed`, `won`, `lost`, `reopened`, `owner_changed`, `locked`, `unlocked` e `deleted`.
- Colunas: `crm_deal_id`, `event`, `user_id` anulável, `source` (`user/system`), `from_value` e `to_value` (texto anulável), uma foto do código e do nome do motivo, `trigger_type`/`trigger_id` anuláveis e `created_at`.
- Mudança de item e de campo comum não entra no histórico.

**P22. Motivos e atividades (m8, m10).**
- Um motivo em uso pode ser desativado (`is_active`), mas não excluído.
- Os motivos de sistema não podem ser editados.
- A perda aceita uma nota livre opcional (`lost_note`).
- Uma atividade é editada ou excluída pelo autor e por quem tem `crm.all_deals.view`.
- Oportunidades Ganhas, Perdidas e travadas aceitam atividades.

**P23. Documentação.** O design registra a cadeia de features (002 → 003 → `proposta-no-funil` → `proposta-financeiro`). **Decisão do autor (2026-12-09):** ao concluir a feature, o `docs/modulos/crm/overview.md` é reescrito para o estado real do CRM. Este registro vale como o pedido explícito da D-02. O brief foi revisado e aprovado pelo autor.
