# CRM: funil de vendas (backend) — Tarefas

> Derivado de [`design.md`](design.md) em 2026-12-11 (convenções §15.4): Plano de implementação detalhado, com cada arquivo como um item e a verificação no fim. Não editar à mão; para mudar, muda-se o `design.md` e regeram-se os derivados. Em divergência, vale o `design.md`. Única edição manual permitida: marcar `- [x]`.

* **Status:** Aprovada
* **Normas:** [constituição](../constitution.md) (princípios P-xx e D-xx) e [convenções de desenvolvimento](../../docs/convencoes_de_desenvolvimento.md) (seções §xx). Violações já existentes, que não devem ser copiadas: [violações conhecidas](../violacoes-conhecidas.md) (Vn).
* **IDs:** `Pn` sem hífen (P2 a P23) é um padrão do [`concepts_brief.md`](concepts_brief.md); `P-nn` e `D-nn`, com hífen, são princípios da constituição.

---

## Plano de implementação detalhado

A ordem abaixo é a de execução, em seis fases. Cada fase termina num ponto de checagem: os testes listados ali precisam passar antes da fase seguinte. Os comandos rodam via Sail (P-10), e os testes rodam por arquivo afetado (P-09). Nenhum arquivo em `resources/js/` muda (R1). `Pn` sem hífen é padrão do `concepts_brief.md` desta pasta; `P-nn` com hífen é princípio da constituição.

- **Migrations.** O nome usa a data de 2026-12-09 e uma sequência a partir de `100000`, depois das de `2026_12_04_*`. São 9 migrations de tenant (`100000` a `100008`) e 1 central.
- **Testes de tenant.** Usam `sharedTenant()` (o tenant compartilhado da suíte, `tests/Pest.php:69`) e `$tenant->run()`, e testam os services e as Actions diretamente, como o resto da suíte. O `sharedTenant()` abre uma transação na conexão do tenant (`TenantRegistry::beginShared`), desfeita no fim do teste.
- **Segundo tenant.** A J7 fica num arquivo próprio, sem `sharedTenant()` (item 44): criar um tenant com `createTenant()` (`tests/Pest.php:81`) troca e purga a conexão do tenant, e a transação do tenant compartilhado se perderia.
- **Módulos nos testes.** O tenant compartilhado não tem linhas em `tenant_modules`. Os testes que dependem de módulo inserem linhas ativas em `tenant_modules`, no banco central (`products` e `services` nos itens, `crm` nas permissões), como o `CrmPermissionsTest.php:65-72` e o `unificationInsertTenantModule` (`ServicesUnificationTest.php:73`).
- **Testes de rota e de Form Request.** Os testes de rota inspecionam as rotas registradas, como o `DocumentsRoutesTest`. Os Form Requests são testados por um helper local, `crmRequestErrors()`, no modelo do `RegistryProtocolRequestTest.php:22-41`: monta o request com `setContainer` e `setRedirector`, chama `validateResolved()` e devolve `$e->errors()`. O `formRequest()` de `tests/Pest.php` não serve para dados inválidos, porque não configura o redirector (`AccountBalanceServiceTest.php:101-116`).

### Fase 1: banco e modelo

- [x] 1. `database/migrations/tenant/2026_12_09_100000_create_crm_pipelines_table.php` (criar)

  * **Tipo:** migration de tenant (estrutura).
  * **Mudança:** cria `crm_pipelines` como em "Banco do tenant: estrutura", com `is_active`. `down()`: `dropIfExists`.
  * **Por quê:** os funis (decisão 2).

- [x] 2. `database/migrations/tenant/2026_12_09_100001_create_crm_stages_table.php` (criar)

  * **Tipo:** migration de tenant (estrutura).
  * **Mudança:** cria `crm_stages`, com a FK `restrict` para `crm_pipelines`, `is_active`, `probability` e `color` sem padrão, e o índice simples (`crm_pipeline_id`, `order`). `down()`: `dropIfExists`.
  * **Por quê:** as etapas e a regra P11.

- [x] 3. `database/migrations/tenant/2026_12_09_100002_create_crm_loss_reasons_table.php` (criar)

  * **Tipo:** migration de tenant (estrutura).
  * **Mudança:** cria `crm_loss_reasons`, com `code` único anulável. `down()`: `dropIfExists`.
  * **Por quê:** o catálogo de motivos (decisão 4).

- [x] 4. `database/migrations/tenant/2026_12_09_100003_create_crm_deals_table.php` (criar)

  * **Tipo:** migration de tenant (estrutura).
  * **Mudança:** cria `crm_deals` com as colunas, as FKs `restrict` e os dois índices do Plano técnico. `down()`: `dropIfExists`.
  * **Por quê:** as oportunidades, o status, a trava e o motivo (decisões 2, 3 e 6).

- [x] 5. `database/migrations/tenant/2026_12_09_100004_create_crm_deal_items_table.php` (criar)

  * **Tipo:** migration de tenant (estrutura).
  * **Mudança:** cria `crm_deal_items`, com FK `cascade` para `crm_deals`, `nullOnDelete` para `products` e `services`, e `quantity` `decimal(7,2)`. `down()`: `dropIfExists`.
  * **Por quê:** os itens com cópia de nome e preço (P15).

- [x] 6. `database/migrations/tenant/2026_12_09_100005_create_crm_activities_table.php` (criar)

  * **Tipo:** migration de tenant (estrutura).
  * **Mudança:** cria `crm_activities` com soft delete. `down()`: `dropIfExists`.
  * **Por quê:** as atividades (decisão 2).

- [x] 7. `database/migrations/tenant/2026_12_09_100006_create_crm_deal_histories_table.php` (criar)

  * **Tipo:** migration de tenant (estrutura).
  * **Mudança:** cria `crm_deal_histories`, só com `created_at` (`useCurrent`). `down()`: `dropIfExists`.
  * **Por quê:** o histórico com ator de sistema (P21).

- [x] 8. `database/migrations/tenant/2026_12_09_100007_seed_crm_defaults.php` (criar)

  * **Tipo:** migration de dados do tenant, só com query builder, idempotente (P-05, §3).
  * **Mudança:**
    * `up()` cria o "Funil padrão" e as quatro etapas, se não houver funil com `code = default`. O funil só nasce com `is_default = true` se nenhum outro for o padrão.
    * Também insere os seis motivos que faltarem, por `code`.
    * `down()` apaga o funil `default` e as etapas dele só se nenhuma oportunidade apontar para eles, e apaga os motivos com `code` que nenhuma oportunidade usa.
  * **Por quê:** os dados de referência (P20). Roda em todos os tenants.

- [x] 9. `app/Enums/CrmDealStatusEnum.php`, `CrmDealPriorityEnum.php`, `CrmDealItemTypeEnum.php`, `CrmActivityTypeEnum.php`, `CrmDealHistoryEventEnum.php`, `CrmHistorySourceEnum.php` e `CrmTransitionRefusalEnum.php` (criar)

  * **Tipo:** enums `string`, com sufixo `Enum` (P-12).
  * **Mudança:**
    * Os valores são os do Plano técnico.
    * `CrmDealPriorityEnum::label()` devolve Baixa, Média e Alta. `CrmActivityTypeEnum::label()` devolve Ligação, Reunião, E-mail, Tarefa e Anotação.
    * `CrmTransitionRefusalEnum::message(array $replace = []): string` devolve a mensagem em pt-BR de cada recusa:

      | Código | Mensagem |
      | --- | --- |
      | `locked` | Esta oportunidade está travada: :motivo. |
      | `not_open` | Só uma oportunidade em aberto pode ser alterada. |
      | `already_closed` | Esta oportunidade já foi encerrada. |
      | `not_won` | Só uma oportunidade ganha pode ser perdida pelo sistema. |
      | `reason_required` | Informe o motivo da perda. |
      | `system_reason` | Este motivo é reservado ao sistema. |
      | `inactive_reason` | Este motivo está desativado. |
      | `not_reopenable` | Esta oportunidade foi encerrada pelo cancelamento da proposta. Crie uma nova oportunidade. |
      | `not_closed` | Só uma oportunidade ganha ou perdida pode ser reaberta. |
      | `inactive_pipeline` | O funil desta oportunidade está desativado. Reative o funil antes de reabrir. |
      | `not_deletable` | Esta oportunidade não pode ser excluída. |

      O `not_deletable` não acontece na 002 (ver a matriz).

    * O enum guarda as recusas de estado e as três guardas da perda (`reason_required`, `system_reason`, `inactive_reason`), que pela rota já são barradas pelo request. As validações de entrada levam a mensagem no próprio service, como `ValidationException` no campo. Nos itens, a chave é `items.{i}.<campo>` no `store` e `<campo>` no `storeItem` e no `updateItem`:
      * `crm_stage_id`: "A etapa não pertence ao funil da oportunidade ou está desativada.";
      * `crm_pipeline_id`: "Este funil está desativado.";
      * `user_id`: "O dono escolhido precisa estar ativo e ter permissão para editar oportunidades.";
      * `item_type`: "Este tipo de item não está disponível no seu plano.";
      * `product_id`/`service_id`: "Este produto ou serviço está inativo ou foi excluído.";
      * `name`: "Informe o nome do item." (item livre);
      * `unit_price`: "O preço deste item passa do limite de R$ 1.000.000,00." (item de catálogo com `sell_value` acima do teto);
      * `discount`: "O desconto não pode ser maior que o valor do item.".
    * O `CrmDealHistoryEventEnum` tem `created`, `stage_changed`, `pipeline_changed`, `won`, `lost`, `reopened`, `owner_changed`, `locked` e `deleted`.
  * **Por quê:** os estados e as recusas com código fixo (P10).

- [x] 10. `app/Models/CrmPipeline.php`, `CrmStage.php`, `CrmLossReason.php`, `CrmDeal.php`, `CrmDealItem.php`, `CrmActivity.php` e `CrmDealHistory.php` (criar)

  * **Tipo:** models Eloquent, com casts em `casts()`. Todos usam `HasFactory`, menos o `CrmDealHistory`, que não tem factory (o histórico só nasce pelo `CrmDealHistoryService` e pelo seeder do item 42).
  * **Mudança:**
    * Cada `belongsTo` declara a FK: `owner()` e `author()` → `user_id`, `pipeline()` → `crm_pipeline_id`, `stage()` → `crm_stage_id`, `lossReason()` → `crm_loss_reason_id`, `deal()` → `crm_deal_id`.
    * `CrmPipeline`: `stages()` ordenado por `order`, `deals()`, `scopeActive()`.
    * `CrmStage`: `pipeline()`, `deals()`, `scopeActive()`.
    * `CrmLossReason`: `scopeSelectable()` (ativo e não de sistema).
    * `CrmDeal`, com `SoftDeletes`:
      * relações `owner()`, `contact()`, `pipeline()`, `stage()`, `lossReason()`, `items()`, `activities()` e `histories()`;
      * casts para os enums e as datas;
      * `scopeVisibleTo(User)`, no molde do `Proposal.php:120-151`, e `isVisibleTo(User)`, com a mesma regra conferida em memória (sem consulta e sem cache), ambos conferindo as permissões com `$user->checkPermissionTo(...)` (devolve `false` quando a permissão não existe no tenant); `isOpen()`, `isLocked()`, `hasQuote()` (devolve `false`, com PHPDoc dizendo que a `proposta-no-funil` passa a consultar o orçamento) e `isDeletable()` (`! isLocked()`, com o mesmo PHPDoc).
    * `CrmDealItem`: casts `quantity` decimal:2, enum de tipo; `deal()`, `product()`, `service()`.
    * `CrmActivity`, com `SoftDeletes`: `deal()`, `author()`.
    * `CrmDealHistory`: `const UPDATED_AT = null`; `deal()`, `user()`.
  * **Por quê:** as sete tabelas de "Banco do tenant: estrutura" precisam de models para os services, as Actions e as factories.

- [x] 11. `app/Models/Product.php` e `app/Models/ProductCategory.php` (alterar)

  * **Mudança:**
    * `Product`: acrescenta `HasFactory`, `scopeAvailable()` e `isAvailable()`, com a mesma regra e o mesmo PHPDoc do `Service` (`app/Models/Service.php:51-68`): disponível é ativo (`status`) e não excluído.
    * `ProductCategory`: acrescenta `HasFactory`.
  * **Por quê:** o item de produto precisa da regra de disponibilidade (P15), e os testes precisam das factories.

- [x] 12. `app/Models/User.php` (alterar)

  * **Mudança:** acrescenta `scopeEligibleCrmOwners(Builder $query): Builder`, que filtra `status` ativo, sem soft delete e com `crm.deals.edit`, pelo cargo ou como permissão direta. A permissão é consultada por `whereHas('roles.permissions', …)` e `orWhereHas('permissions', …)` com o nome, agrupados num `where(function …)` para o `or` não anular os filtros de `status` e de soft delete, sem `User::permission()`, que lança `PermissionDoesNotExist` quando a permissão não existe no tenant. O PHPDoc diz que é a única definição de dono válido do CRM.
  * **Por quê:** o `store`, o `transfer` e a busca de donos usam a mesma regra (decisão 13).

- [x] 13. `app/Models/Contact.php` (alterar)

  * **Mudança:** acrescenta `crmDeals(): HasMany`. No `hasRemainingRoles()`, acrescenta `->orWhereHas('crmDeals')`, que já ignora as oportunidades com soft delete.
  * **Por quê:** um contato com oportunidade viva não é apagado pelo `deleteIfOrphaned()` (decisão 10, P17).

- [x] 14. `database/factories/CrmPipelineFactory.php`, `CrmStageFactory.php`, `CrmLossReasonFactory.php`, `CrmDealFactory.php`, `CrmDealItemFactory.php` e `CrmActivityFactory.php` (criar)

  * **Tipo:** factories.
  * **Mudança:**
    * O `CrmDealFactory` cria a oportunidade aberta no funil `code = default`, na primeira etapa ativa dele, com dono e contato de factory. O estado `inPipeline(CrmPipeline)` usa outro funil e a primeira etapa ativa dele.
    * Estados: `won()`, `lost()` (com um motivo do `CrmLossReasonFactory`, que não é de sistema) e `locked()`.
    * O `CrmStageFactory` gera `order` sequencial no funil, `color` `#64748b` e `probability` 50.
    * O `CrmDealItemFactory` tem os estados `custom()`, `product()` e `service()`.
  * **Por quê:** os testes precisam criar cada entidade com dados válidos.

- [x] 15. `database/factories/ProductFactory.php` e `database/factories/ProductCategoryFactory.php` (criar)

  * **Tipo:** factories, no modelo do `ServiceFactory` e do `ServiceCategoryFactory`.
  * **Mudança:**
    * O `ProductFactory` preenche as colunas obrigatórias de `products` (migration `2026_05_11_130945_create_products_table.php`): `product_category_id` (pelo `ProductCategoryFactory`), `name`, `sku` e `barcode` (únicos juntos, com `fake()->unique()`), `cost_value` e `sell_value` em centavos, `unit_of_measure` (`'un'`) e `status` true. Estado `inactive()`.
    * O `ProductCategoryFactory` preenche `name` e `status` true.
  * **Por quê:** o estado `CrmDealItemFactory::product()`, o caso de `product_id` nulo após `forceDelete` (item 17) e o caso "produto indisponível recusado ao adicionar" (item 32) dependem deles.

- [x] 16. `tests/Feature/MoneyColumnsTest.php` (alterar)

  * **Mudança:** acrescenta ao dataset `['crm_deals', 'total_value']`, `['crm_deal_items', 'unit_price']`, `['crm_deal_items', 'discount']` e `['crm_deal_items', 'total_price']`.
  * **Por quê:** P-04.

- [x] 17. `tests/Feature/CrmSchemaTest.php` (criar)

  * **Casos:**
    * as 7 tabelas existem, e `crm_pipelines` e `crm_stages` têm `is_active`;
    * a FK de `crm_deals.crm_stage_id` é `restrict` (apagar uma etapa com oportunidade lança `QueryException`);
    * `crm_deal_items.product_id` vira nulo quando o produto é excluído com `forceDelete`;
    * rodar `seed_crm_defaults` duas vezes deixa 1 funil `default`, 4 etapas e 6 motivos;
    * com outro funil já padrão, o funil novo nasce com `is_default = false`. Setup: no tenant compartilhado, apagar o funil `default` e as etapas dele, marcar outro funil como padrão e rodar a migration de novo (`require` + `->up()`). O cenário simula a reexecução depois de um rollback parcial;
    * `Contact::hasRemainingRoles()` é `true` com uma oportunidade não excluída e `false` depois do soft delete dela;
    * `User::eligibleCrmOwners()` deixa de fora o usuário inativo, o excluído e o sem `crm.deals.edit`; inclui quem tem a permissão só como direta; num tenant sem a permissão `crm.deals.edit`, devolve lista vazia, sem exceção. Setup: os casos positivos criam a permissão com `Permission::findOrCreate('crm.deals.edit', 'web')` e a concedem ao cargo ou direto; o usuário "sem a permissão" não tem cargo; o caso do tenant sem a permissão apaga a `crm.deals.edit` e chama `forgetCachedPermissions()`. Assim, o teste passa igual antes e depois da Fase 2.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmSchemaTest.php tests/Feature/MoneyColumnsTest.php tests/Feature/ClientServiceTest.php tests/Feature/EmployeeServiceTest.php tests/Feature/SupplierServiceTest.php`. Os três últimos cobrem o `deleteIfOrphaned`, que depende do `hasRemainingRoles` alterado no item 13 (`ClientService`, `EmployeeService` e `SupplierService` o chamam).

### Fase 2: permissões e padrões de cargo

- [x] 18. `database/migrations/central/2026_12_09_100000_seed_crm_write_permissions.php` (criar)

  * **Tipo:** migration central, query builder, idempotente por `name` (P-05).
  * **Mudança:**
    * `up()` lê o `id` do módulo `crm` pelo slug (se não existir, sai) e insere as 13 permissões com os rótulos do Plano técnico que ainda não existem (`module_id`, `name`, `display_name`, `created_at`, `updated_at`), no modelo da `2026_10_28_100002_seed_crm_module_and_permissions.php:71-90`.
    * `down()` apaga essas 13.
  * **Por quê:** o catálogo central (P6).

- [x] 19. `app/Services/TenantPermissionService.php` (alterar)

  * **Mudança:**
    * Acrescenta `private function crmRoleDefaults(): array`, com `@return array<string, array<int, string>>` no PHPDoc, que devolve a tabela "Padrões por cargo" por rótulo de cargo (Gestor, Vendedor, Analista).
    * Acrescenta `applyCrmRoleDefaults(): void`. Ele exige contexto de tenant inicializado, declarado no PHPDoc. Para cada cargo da tabela que existe e não tem nenhuma permissão começando por `crm.`, concede a interseção com as permissões que existem no tenant (assim o plano limita) e limpa o cache do Spatie no fim.
    * O `applyRoleDefaults()` passa a chamar `applyCrmRoleDefaults()` no fim, sem mesclar listas.
  * **Por quê:** R2 e o afastamento da §9.

- [x] 20. `database/migrations/tenant/2026_12_09_100008_sync_crm_write_permissions.php` (criar)

  * **Tipo:** migration de dados do tenant, pelo `TenantPermissionService` (P-05, R2).
  * **Mudança:**
    * `up()`: se `tenancy()->initialized` for falso, sai. Depois chama `apply(forTenant(tenant()))` e `applyCrmRoleDefaults()`.
    * `down()`: apaga as 13 permissões com `DB::table('permissions')->whereIn('name', […])->delete()` (as ligações em `role_has_permissions` saem pela FK em cascata) e chama `forgetCachedPermissions()`. O `delete()` segue o `up()` da `2026_12_04_100002_sync_services_permissions_and_remove_billable.php` (linha 38). Sem o model do Spatie (V6, P-05).
  * **Por quê:** levar as permissões e os padrões aos tenants que já existem (J6).

- [x] 21. `tests/Feature/CrmPermissionsTest.php` (alterar)

  * **Testes existentes que mudam:**
    * "o catálogo central tem o módulo CRM core com as permissões de menu" passa a esperar as 15 `crm.*` no módulo, por causa da migration central (item 18);
    * "o tenant provisionado com o plano completo recebe as permissões do CRM" passa a esperar as 15 `crm.*` no tenant, por causa do `apply()` que o `tests/Support/TenantRegistry.php:62-65` roda no tenant compartilhado;
    * "sem a permissão o usuário não passa pelo middleware do CRM" troca o Gestor (`RolesEnum::MANAGER`) pelo Financeiro (`RolesEnum::FINANCIAL`), que não tem padrão do CRM: com o item 19, o `applyRoleDefaults()` do `TenantRegistry` dá `crm.*` ao Gestor.
  * **Teste existente que não muda:** "a migration do tenant atribui as permissões do CRM ao Administrador quando o plano tem o módulo" continua esperando o Analista **sem** `crm.deals.view`. Ele apaga as `crm.*` (e com elas as ligações com os cargos) e roda só a migration antiga (`2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php`, pelo `runCrmTenantMigration()`), que dá as permissões só ao Administrador.
  * **Casos novos.** Os de tenant, menos o "sem o módulo CRM", inserem antes a linha ativa do módulo `crm` em `tenant_modules`, como o `CrmPermissionsTest.php:65-72`. Todos os de tenant apagam antes as `crm.*` do tenant (`Permission::where('name', 'like', 'crm.%')->delete()` e `forgetCachedPermissions()`, como o `CrmPermissionsTest.php:61-64`). A migration é chamada por `require` + `->up()`, como o `runCrmTenantMigration()` (`CrmPermissionsTest.php:19-25`):
    * a migration central é idempotente. Ela roda dentro de `tenancy()->central(fn () => …)`, como o `ServicesUnificationTest.php:36`, porque com o `sharedTenant()` ativo a conexão padrão é a do tenant;
    * a de tenant dá as 15 ao Administrador e ao Gestor, e as 6 da tabela ao Vendedor e ao Analista;
    * um Vendedor que já tinha `crm.deals.view` não recebe nada a mais (setup: depois da limpeza, `Permission::findOrCreate('crm.deals.view', 'web')`, concedida ao cargo Vendedor, e `forgetCachedPermissions()`);
    * um tenant sem o módulo CRM não recebe nenhuma `crm.*`;
    * rodar a migration duas vezes não duplica nada.
  * **Por quê:** J6. A §11 proíbe apagar teste sem aprovação; os testes listados acima são reescritos, não apagados.

- [x] 22. `tests/Feature/TenantPermissionServiceTest.php` (alterar)

  * **Teste existente que muda:** o teste "provisioning grants the default permissions of the operational roles" (começa na linha 85) passa a esperar, para o Analista, as `documents.*` mais as 6 do CRM.
  * **Casos novos:** o `applyRoleDefaults()` no provisionamento dá ao Gestor e ao Vendedor os padrões do CRM; o `applyCrmRoleDefaults()` não mexe num cargo que já tem alguma `crm.*`.
  * **Por quê:** R2.

**Outros testes com esses cargos:** `ProposalPolicyTest`, `ProposalServiceTest`, `RedirectProposalRestrictedUsersTest`, `ReportZipBuilderTest` e `ServicesUnificationTest` usam `RolesEnum::MANAGER`, `SELLER` ou `ANALYST`, mas não dependem de `crm.*`, e não mudam.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmPermissionsTest.php tests/Feature/TenantPermissionServiceTest.php`.

### Fase 3: domínio

- [x] 23. `app/Exceptions/CrmDealTransitionException.php` e `app/Exceptions/CrmCatalogRefusalException.php` (criar)

  * **Tipo:** exceções de domínio.
  * **Mudança:**
    * `CrmDealTransitionException` recebe um `CrmTransitionRefusalEnum` e substituições opcionais (`array $replace`, por exemplo `['motivo' => $deal->locked_reason]`), guarda o código em `public readonly CrmTransitionRefusalEnum $refusal` e usa `message()` como mensagem.
    * `CrmCatalogRefusalException` recebe a mensagem em pt-BR. O nome é geral porque a exceção cobre todas as recusas de catálogo, e não só o "em uso"; o tratamento no controller é o mesmo (flash `warning`). As recusas de catálogo:

      | Método | Recusa | Exceção | Mensagem |
      | --- | --- | --- | --- |
      | `delete` (funil) | funil padrão | `CrmCatalogRefusalException` | O funil padrão não pode ser excluído nem desativado. |
      | `delete` (funil) | funil com oportunidade | `CrmCatalogRefusalException` | Este funil tem oportunidades: desative-o em vez de excluir. |
      | `togglePipelineActive` | funil padrão | `CrmCatalogRefusalException` | O funil padrão não pode ser excluído nem desativado. |
      | `togglePipelineActive` | funil com oportunidade aberta | `CrmCatalogRefusalException` | Este funil tem oportunidades em aberto: mova-as antes de desativá-lo. |
      | `setDefault` | funil inativo | `CrmCatalogRefusalException` | Um funil desativado não pode ser o padrão. |
      | `deleteStage` | etapa com oportunidade | `CrmCatalogRefusalException` | Esta etapa tem oportunidades: desative-a em vez de excluir. |
      | `deleteStage` e `toggleStageActive` | última etapa ativa | `CrmCatalogRefusalException` | O funil precisa ter ao menos uma etapa ativa. |
      | `toggleStageActive` | etapa com oportunidade aberta | `CrmCatalogRefusalException` | Esta etapa tem oportunidades em aberto: mova-as antes de desativá-la. |
      | `reorderStages` | lista diferente das etapas do funil | `ValidationException` em `stage_ids` | Informe todas as etapas do funil, sem repetir. |
      | `CrmLossReasonService::delete` | motivo usado | `CrmCatalogRefusalException` | Este motivo já foi usado: desative-o em vez de excluir. |
      | `CrmLossReasonService` (`update`, `toggleActive`, `delete`) | motivo de sistema | `CrmCatalogRefusalException` | Motivos de sistema não podem ser alterados. |

  * **Por quê:** as recusas de estado com código fixo (P10) seguem o formato de exceção de domínio das convenções §5.3 e §7.

- [x] 24. `app/Support/MoneyHelper.php` (alterar)

  * **Mudança:** acrescenta `public static function lineGross(string $quantity, int $unitPriceCents): int`, como os outros métodos do `MoneyHelper`, e o PHPDoc da classe passa a dizer "contas e formatação de valores em centavos".
    * Recebe a quantidade como string decimal com até duas casas. O service a normaliza antes, com `number_format((float) $quantity, 2, '.', '')`, que é exato para valores com até duas casas: o request entrega número, e o cast `decimal:2` entrega string.
    * Separa a parte inteira e a decimal pelo ponto, completa a decimal com zeros até duas casas e monta os centésimos inteiros (`"1.5"` → 150, `"2"` → 200), sem float.
    * Devolve `intdiv(centésimos × $unitPriceCents + 50, 100)`: meio para cima.
    * O PHPDoc declara os limites que garantem que o resultado cabe em `int`: quantidade até 99.999,99 e preço até 100.000.000 centavos (produto abaixo de 10^15, longe do `PHP_INT_MAX`).
  * **Por quê:** P-04. O `round(quantity × unit_price)` em float erra centavos (`0.29 × 50` daria 14). A mesma conta serve ao service e ao seeder.

- [x] 25. `app/Services/CrmDealHistoryService.php` (criar)

  * **Mudança:** `record(CrmDeal $deal, CrmDealHistoryEventEnum $event, ?User $actor, ?string $from = null, ?string $to = null, ?CrmLossReason $reason = null, ?Model $trigger = null): CrmDealHistory`.
    * O `source` é `system` quando `$actor` é nulo.
    * Grava `trigger_type = $trigger?->getMorphClass()` e `trigger_id = $trigger?->getKey()`.
    * Os valores seguem o formato da tabela "Histórico (P21)".
    * O PHPDoc declara que o método exige contexto de tenant inicializado e transação aberta (P-01).
    * Na troca de funil, quem chama grava `pipeline_changed` e `stage_changed`, nessa ordem.
  * **Por quê:** o histórico (P21).

- [x] 26. `app/Services/CrmPipelineService.php` (criar)

  * **Mudança:** métodos com `Tenant $tenant` no fim e `run` + `transaction` (§5.1 e §5.2):
    * `store(array $data, Tenant $tenant): CrmPipeline`: cria o funil com as etapas de `$data['stages']` (nome, cor e probabilidade, todos obrigatórios), com ao menos uma, em `order` de 1 a N;
    * `update(int $id, array $data, Tenant $tenant): CrmPipeline`: só o nome;
    * `delete(int $id, Tenant $tenant): void`: recusa nesta ordem: funil padrão, funil com oportunidade (contando com `withTrashed()`). Apaga as etapas do funil antes do funil, porque a FK é `restrict`;
    * `setDefault(int $id, Tenant $tenant): CrmPipeline`: desmarca os outros com `lockForUpdate` nos funis; recusa um funil inativo;
    * `togglePipelineActive(int $id, Tenant $tenant): CrmPipeline`: liga e desliga; recusa desativar o padrão e um funil com oportunidade aberta;
    * `storeStage(int $pipelineId, array $data, Tenant $tenant): CrmStage`: entra com `order = max + 1`, calculado com as etapas do funil bloqueadas;
    * `updateStage(int $id, array $data, Tenant $tenant): CrmStage`: nome, probabilidade e cor;
    * `deleteStage(int $id, Tenant $tenant): void`: recusa a etapa com oportunidade (contando com `withTrashed()`) e a última etapa ativa do funil;
    * `toggleStageActive(int $id, Tenant $tenant): CrmStage`: liga e desliga; recusa desativar a última etapa ativa do funil e uma etapa com oportunidade aberta;
    * `reorderStages(int $pipelineId, array $stageIds, Tenant $tenant): void`: exige exatamente as etapas do funil e regrava `order` de 1 a N com as etapas bloqueadas, como o bloqueio do `StageService::moveTo`.
    * As recusas, as exceções e as mensagens estão na tabela do item 23.
  * **Por quê:** o CRUD de funis e etapas (P11, P12).

- [x] 27. `app/Services/CrmLossReasonService.php` (criar)

  * **Mudança:** `store(array $data, Tenant $tenant): CrmLossReason`, `update(int $id, array $data, Tenant $tenant): CrmLossReason`, `toggleActive(int $id, Tenant $tenant): CrmLossReason` e `delete(int $id, Tenant $tenant): void`, com as regras da P22. O `delete` conta o uso com `withTrashed()`. As recusas e as mensagens estão na tabela do item 23.
  * **Por quê:** o catálogo de motivos (decisão 4).

- [x] 28. `app/Services/CrmDealService.php` (criar)

  * **Mudança:** métodos com `Tenant $tenant` no fim e `run` + `transaction` (§5.1 e §5.2), salvo `recalculateTotal` e `lock`, que rodam dentro da transação de quem chama:
    * `findById(int $id, Tenant $tenant): CrmDeal`: carrega a oportunidade (sem as excluídas) para o controller autorizar; `firstOrFail`, que vira 404.
    * `store(array $data, User $actor, Tenant $tenant): CrmDeal`:
      * o dono é `$actor`, salvo se `$data['user_id']` for informado e o ator tiver `crm.deal_owners.edit` (`checkPermissionTo`). Nesse caso, o dono escolhido precisa estar em `User::eligibleCrmOwners()`; senão, `ValidationException` em `user_id`;
      * o funil precisa estar ativo (senão, erro em `crm_pipeline_id`). A etapa é a informada ou a primeira ativa do funil. Uma etapa de outro funil ou inativa gera `ValidationException` em `crm_stage_id`;
      * grava os itens opcionais de `$data['items']`, com as mesmas checagens do `storeItem` (uma rotina privada só), e as chaves de erro `items.{i}.<campo>`;
      * chama `recalculateTotal` e grava o histórico `created`.
    * `update(int $id, array $data, User $actor, Tenant $tenant): CrmDeal`: só `title`, `priority`, `expected_close_date` e `contact_id`, só em `open` e sem trava.
    * `delete(int $id, User $actor, Tenant $tenant): void`: recusa `locked` numa travada e `not_deletable` se `! isDeletable()`; grava `deleted` no histórico e faz soft delete. O contato não muda (Alternativa X).
    * `moveToStage(int $id, int $stageId, User $actor, Tenant $tenant): CrmDeal`: só `open` e sem trava, com etapa ativa do mesmo funil; grava `stage_changed`. Mover para a mesma etapa não faz nada, depois das checagens de status e de trava.
    * `changePipeline(int $id, int $pipelineId, User $actor, Tenant $tenant): CrmDeal`: não recebe etapa. O funil novo precisa estar ativo; a oportunidade vai para a primeira etapa ativa dele. Grava `pipeline_changed` e `stage_changed`. Trocar para o mesmo funil não faz nada, depois das checagens de status e de trava.
    * `transfer(int $id, int $newOwnerId, User $actor, Tenant $tenant): CrmDeal`: vale em qualquer status, com ou sem trava. O novo dono precisa estar em `User::eligibleCrmOwners()`; senão, `ValidationException` em `user_id`. Transferir para o dono atual não faz nada. Grava `owner_changed`.
    * `storeItem(int $dealId, array $data, User $actor, Tenant $tenant): CrmDealItem`, `updateItem(int $dealId, int $itemId, array $data, User $actor, Tenant $tenant): CrmDealItem` e `deleteItem(int $dealId, int $itemId, User $actor, Tenant $tenant): void`:
      * só `open` e sem trava;
      * depois das checagens de status e de trava, o `updateItem` e o `deleteItem` carregam o item por `$deal->items()->whereKey($itemId)->firstOrFail()`, com o `$deal` já relido com `lockForUpdate`. Um item de outra oportunidade dá `ModelNotFoundException` (404);
      * no `store` (itens embutidos) e no `storeItem`, conferem o tipo contra os módulos ativos com `$tenant->hasModule(['products', 'services'])` (`app/Models/Tenant.php:84`, que o `HandleInertiaRequests` já usa). O método devolve um mapa `['products' => bool, 'services' => bool]`, e o service lê a chave do tipo do item;
      * no `store` e no `storeItem`, carregam o produto ou o serviço com `withTrashed()->find()` e conferem com `isAvailable()` (`Service::isAvailable()` e o novo `Product::isAvailable()`); um registro nulo ou indisponível gera `ValidationException` no campo;
      * no `store` e no `storeItem`, sem `unit_price`, um item de catálogo usa o `sell_value` atual e copia o nome; um `sell_value` acima de 100.000.000 centavos é recusado com `ValidationException` em `unit_price` (item 9); um item livre exige `name` e `unit_price`;
      * o `updateItem` e o `deleteItem` não conferem o módulo nem recarregam o produto ou o serviço: o item mantém a cópia de nome e de preço (ver "Valor da oportunidade"), mesmo com o produto indisponível, com `product_id` nulo ou com o módulo do tipo desligado;
      * o `updateItem` é parcial: muda só `quantity`, `unit_price`, `discount` e, no item livre, `name`. O tipo e o produto ou serviço não mudam, e o `name` enviado para um item de catálogo é ignorado;
      * normalizam `quantity` como no item 24, antes da conta e da gravação, e conferem o desconto contra `MoneyHelper::lineGross`, com os valores finais da linha (os enviados mais os gravados);
      * cada recusa de entrada é `ValidationException` no campo (item 9);
      * chamam `recalculateTotal`.
    * `recalculateTotal(CrmDeal $deal): void`: a regra de "Valor da oportunidade", com `MoneyHelper::lineGross`; o PHPDoc declara que exige contexto de tenant inicializado e transação aberta.
    * `lock(CrmDeal $deal, string $reason, ?Model $trigger): void`: o PHPDoc declara que exige contexto de tenant inicializado e transação aberta (P-01), que o `$deal` chega relido com `lockForUpdate` e que o método não confere o status (quem chama decide; o único chamador previsto é a `proposta-no-funil`, numa `won`). Primeiro, um `$reason` com mais de 255 caracteres lança `InvalidArgumentException` (erro de programação de quem chama, declarado no PHPDoc); depois, uma oportunidade já travada é recusada com `locked`. Grava `locked`. Não há `unlock`.
    * Toda escrita relê a oportunidade com `lockForUpdate()` e confere o status e a trava na ordem de "Onde cada regra fica" (P18).
  * **Por quê:** as regras da matriz e de "Valor da oportunidade" ficam num só service, que a rota e a `proposta-no-funil` chamam.

- [x] 29. `app/Services/CrmActivityService.php` (criar)

  * **Mudança:** métodos com `Tenant $tenant` no fim e `run` + `transaction`:
    * `findById(int $id, Tenant $tenant): CrmActivity`: carrega a atividade com a oportunidade, para o controller autorizar. Usa `whereHas('deal')`: a atividade de uma oportunidade excluída dá `ModelNotFoundException` (404);
    * `store(int $dealId, array $data, User $actor, Tenant $tenant): CrmActivity`: vale em qualquer status, com ou sem trava; o autor é `$actor`;
    * `update(int $id, array $data, User $actor, Tenant $tenant): CrmActivity`: inclui `completed` (true grava `completed_at = now()`, false o limpa);
    * `delete(int $id, User $actor, Tenant $tenant): void`: faz soft delete.
    * Quem pode editar ou excluir é decidido na policy (`updateActivity`, `deleteActivity`), não aqui.
  * **Por quê:** as atividades (decisão 2).

- [x] 30. `app/Actions/Crm/WinCrmDealAction.php`, `app/Actions/Crm/LoseCrmDealAction.php` e `app/Actions/Crm/ReopenCrmDealAction.php` (criar)

  * **Tipo:** Actions, no modelo do `ConvertQuoteToProposalAction`. A pasta `app/Actions/Crm/` é uma subpasta de `app/Actions/`, que já existe.
  * **Assinaturas:**
    * `WinCrmDealAction::handle(int $dealId, User $actor, Tenant $tenant): CrmDeal`;
    * `LoseCrmDealAction::handle(int $dealId, ?int $lossReasonId, ?string $note, User $actor, Tenant $tenant): CrmDeal`;
    * `LoseCrmDealAction::handleBySystem(int $dealId, string $systemCode, Model $trigger, Tenant $tenant): CrmDeal`;
    * `ReopenCrmDealAction::handle(int $dealId, User $actor, Tenant $tenant): CrmDeal`.
  * **Regras:** as da matriz, de "Onde cada regra fica" e de "Actions e services", sem repeti-las aqui. Os pontos que só o plano define:
    * `LoseCrmDealAction::handle` mantém as três guardas do motivo para quem a chama fora da rota;
    * `LoseCrmDealAction::handleBySystem` busca o motivo pelo `code`; um código inexistente no tenant ou que não é `is_system` lança `InvalidArgumentException`;
    * `ReopenCrmDealAction` guarda `from_value` no formato de "Histórico" e, com a etapa inativa, leva à primeira etapa ativa do funil (`stage_changed` depois de `reopened`);
    * as datas de `won`, `lost` e `reopened` no histórico são gravadas com `->utc()->toIso8601ZuluString()` (ex.: `2026-12-09T14:30:00Z`);
    * as três gravam o histórico pelo `CrmDealHistoryService`.
  * **Por quê:** decisão 7, R4 e o contrato com a integração.

- [x] 31. `app/Policies/CrmDealPolicy.php` (criar)

  * **Mudança:** descoberta pelo nome do model. As abilities seguem a coluna "Quem" da matriz, e toda permissão é conferida com `checkPermissionTo()`, como o `ProposalPolicy.php:20-35`:
    * Nenhuma ability olha o status nem a trava (decisão 6, ajustada na r2).
    * `view(User, CrmDeal)`: `$deal->isVisibleTo($user)` (o dono, ou quem tem `crm.all_deals.view` ou `crm.all_deals.edit`).
    * `update(User, CrmDeal)`: o dono, ou quem tem `crm.all_deals.edit`.
    * `updateActivity(User, CrmDeal, CrmActivity)` e `deleteActivity(User, CrmDeal, CrmActivity)`: `view` na oportunidade, e o autor ou quem tem `crm.all_deals.edit`. Recebem a oportunidade como primeiro registro, como o `ProposalPolicy::downloadDocument(User, Proposal, ProposalDocument)` (`app/Policies/ProposalPolicy.php:72`), porque o Gate escolhe a policy pela classe do primeiro registro.
    * Não há abilities próprias para excluir, reabrir, incluir atividade e transferir: as rotas usam `update` ou `view`, e a permissão da rota completa a regra (ver a matriz).
  * **Por quê:** a visibilidade (decisão 12) e a separação entre ver e alterar (`crm.all_deals.edit`).

- [x] 32. `tests/Feature/CrmDealServiceTest.php` (criar)

  * **Casos:**
    * J1 (criação, primeira etapa, cópia do item, total);
    * arredondamento: `quantity = 1.5` e `unit_price = 333` dão `total_price` 500; `quantity = 0.29` e `unit_price = 50` dão 15;
    * desconto maior que o bruto recusado com erro em `discount` no `storeItem` e em `items.0.discount` no `store`; no `updateItem`, a conta usa os valores finais (só `quantity` enviada, com o `unit_price` gravado);
    * `updateItem` parcial: muda só os campos enviados; `name` é ignorado num item de catálogo e recusado vazio num item livre;
    * mover para etapa de outro funil ou inativa recusado com erro em `crm_stage_id`;
    * trocar de funil leva à primeira etapa ativa, trocar para funil inativo é recusado, e trocar para o mesmo funil não faz nada;
    * mover para a mesma etapa e transferir para o dono atual não fazem nada e não gravam histórico; mover para a mesma etapa numa oportunidade ganha recusa `not_open`;
    * editar a oportunidade, movê-la de etapa, ou incluir, alterar ou excluir um item numa oportunidade ganha (`not_open`) ou travada (`locked`) é recusado pelo service;
    * `updateItem` e `deleteItem` recalculam o `total_value`;
    * `updateItem` e `deleteItem` com o `itemId` de outra oportunidade lançam `ModelNotFoundException`, e o item continua intacto;
    * produto indisponível recusado no `storeItem`; o `updateItem` e o `deleteItem` funcionam num item cujo produto ficou indisponível ou tem `product_id` nulo, e num item de serviço com o módulo `services` desligado;
    * item de serviço recusado sem o módulo `services`;
    * criar com `user_id` de outro dono: aceito com `crm.deal_owners.edit`, ignorado sem ela, recusado para dono inativo;
    * a transferência para um usuário sem `crm.deals.edit` ou inativo é recusada, e para um Vendedor ativo é aceita, inclusive numa travada;
    * `lock` grava o histórico com o gatilho, e `lock` numa travada é recusado com `locked`. O gatilho é uma proposta criada por `createProposal($this->tenant)`, e o teste confere `trigger_type = (new Proposal)->getMorphClass()` e `trigger_id = $proposal->id`;
    * excluir travada recusado com `locked`, e excluir aberta grava `deleted`;
    * excluir a única oportunidade de um contato sem papel mantém o contato;
    * um serviço com `sell_value` acima de 100.000.000 centavos, sem `unit_price`, é recusado em `unit_price`.

- [x] 33. `tests/Feature/CrmDealStatusActionsTest.php` (criar)

  * **Casos:**
    * J2, J3 e J4;
    * a segunda chamada de Ganho lança `already_closed` e grava só um `won` no histórico;
    * perder sem motivo (`reason_required`), com motivo de sistema (`system_reason`) ou com motivo desativado (`inactive_reason`) é recusado pela Action;
    * `handleBySystem` numa ganha travada perde e mantém a trava, com `source = system`; o `won_at` fica nulo, e a oportunidade sai do `won_this_month`. Nos casos de `handleBySystem`, o gatilho é uma proposta criada por `createProposal($this->tenant)`, e o histórico traz `trigger_type = (new Proposal)->getMorphClass()` e `trigger_id = $proposal->id`;
    * `handleBySystem` com código inexistente ou que não é de sistema lança `InvalidArgumentException`;
    * `handleBySystem` chamado de novo com `proposal_deleted` não muda nada e não lança exceção;
    * `handleBySystem` numa `open` recusa `not_won`;
    * reabrir uma perdida pelo sistema e travada é recusado com `not_reopenable`;
    * reabrir zera `won_at` e guarda `won|<ISO-8601>` em `from_value`;
    * reabrir com a etapa desativada leva à primeira etapa ativa e grava `stage_changed`; reabrir com o funil desativado recusa `inactive_pipeline`;
    * a Action chamada de dentro de `$tenant->run` e `DB::transaction` externos funciona, e o rollback externo desfaz o Ganho. Isso mostra que ela funciona dentro do `run` e da transação de quem a chama, como a `proposta-no-funil` vai fazer.

- [x] 34. `tests/Feature/CrmPipelineServiceTest.php` (criar)

  * **Casos:**
    * as recusas de exclusão do item 26, na ordem dele: funil padrão e funil com oportunidade; etapa com oportunidade e última etapa ativa (inclusive a única ativa num funil com etapas inativas);
    * uma oportunidade excluída (soft delete) também impede excluir o funil e a etapa: a recusa é `CrmCatalogRefusalException`, e não `QueryException`;
    * `togglePipelineActive` recusa o padrão e o funil com oportunidade aberta; `toggleStageActive` recusa a última etapa ativa e a etapa com oportunidade aberta;
    * `setDefault` deixa um só padrão e recusa um funil inativo;
    * `storeStage` entra com `order = max + 1`;
    * `reorderStages` com lista incompleta é recusado, e com lista completa regrava 1 a N.

- [x] 35. `tests/Feature/CrmLossReasonServiceTest.php` (criar)

  * **Casos:** motivos de sistema não podem ser editados, desativados nem excluídos; motivo usado, inclusive por oportunidade excluída, só desativa; `toggleActive` liga e desliga; motivo desativado sai do `scopeSelectable`.

- [x] 36. `tests/Feature/CrmActivityServiceTest.php` (criar)

  * **Casos:** `store` em oportunidade aberta, ganha, perdida e travada; `update` com `completed = true` grava `completed_at`, e com `false` o limpa; `delete` faz soft delete; `findById` da atividade de uma oportunidade excluída lança `ModelNotFoundException`.

- [x] 37. `tests/Feature/CrmDealPolicyTest.php` (criar)

  * **Casos:**
    * J5 na policy: dono, outro vendedor, Gestor;
    * `crm.all_deals.view` sem `crm.all_deals.edit`: `view` permitido, `update` negado; `crm.all_deals.edit` sem `view`: `view` permitido;
    * a policy não olha a trava: `update` numa travada é permitido ao dono (o service recusa);
    * J9 pela `Gate`: `Gate::forUser($user)->allows('updateActivity', [$deal, $activity])` é verdadeiro para o autor e para quem tem `crm.all_deals.edit`, e falso para um terceiro que vê a oportunidade por `crm.all_deals.view`, sem `crm.all_deals.edit` e que não é o autor. O teste passa pela `Gate`, e não só pelo método, para provar que a policy é encontrada.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmDealServiceTest.php tests/Feature/CrmDealStatusActionsTest.php tests/Feature/CrmPipelineServiceTest.php tests/Feature/CrmLossReasonServiceTest.php tests/Feature/CrmActivityServiceTest.php tests/Feature/CrmDealPolicyTest.php`.

### Fase 4: leitura, buscas e contato rápido

- [x] 38. `app/Services/CrmDealQueryService.php` (criar)

  * **Mudança:** métodos com `Tenant $tenant` no fim, dentro de `$tenant->run`, sem transação (só leitura):
    * `board(User $user, ?int $pipelineId, Tenant $tenant): array`;
    * `list(User $user, array $filters, Tenant $tenant): array`;
    * `detail(User $user, int $dealId, Tenant $tenant): array`;
    * `metrics(User $user, int $pipelineId, Tenant $tenant): array`.

    Os formatos são os de "Contrato com a 003" e de "Métricas":
    * todos aplicam `visibleTo`, e o `detail` de uma oportunidade fora da visibilidade dá `ModelNotFoundException` (`firstOrFail`);
    * com `pipeline_id` informado, o `board()` e o `metrics()` carregam o funil com `CrmPipeline::active()->findOrFail($pipelineId)`; sem ele, o `board()` usa o funil padrão. A `list()` usa `CrmPipeline::findOrFail` no filtro, e as chaves `stages` e `metrics` da resposta vêm do funil padrão quando o filtrado está inativo;
    * `pipelines` e `stages` trazem só os funis e as etapas ativos;
    * a `list` sem `pipeline_id` usa o funil padrão para `stages` e `metrics`, traz em `deals` as oportunidades de todos os funis, filtra `status = open` quando o filtro não vem e pagina com `paginate(25)->withQueryString()`;
    * as contagens usam `withCount(['items', 'activities'])`; o dono, o autor das atividades e o ator do histórico (todos com `withTrashed()`) e o contato vêm com `with` de colunas; no histórico, `user_name` é nulo só quando `source = system`;
    * o `detail` não chama a policy.
  * **Por quê:** o contrato da 003 (R1).

- [x] 39. `app/Services/CrmLookupService.php` (criar)

  * **Mudança:** métodos com `Tenant $tenant` no fim, dentro de `$tenant->run`, com os limites e as ordens da tabela de "Buscas (P13)":
    * `contacts(string $q, Tenant $tenant): array`: remove de `q` os `.`, `-`, `/` e espaços; se o resto tem só dígitos (`ctype_digit`), 11 ou 14 deles, procura por `cpf_cnpj = q` (igualdade, nunca `LIKE`). Senão, procura só em `name_corporatereason` e `fantasy_name`. Devolve `id`, `name` (de `name_corporatereason`), `fantasy_name` e `type`, sem o documento (nem mascarado), telefone ou e-mail; até 20, por `name_corporatereason`;
    * `catalogItems(CrmDealItemTypeEnum $type, string $q, Tenant $tenant): array`: procura por `name LIKE %q%`, só entre os disponíveis (`Product::available()`/`Service::available()`), até 20, por `name`; com o módulo do tipo inativo, devolve lista vazia;
    * `owners(Tenant $tenant): array`: `id` e `name` de `User::eligibleCrmOwners()` (item 12), todos, por `name`.
  * **Por quê:** os dados de apoio do Vendedor (P13), sem devolver o documento (P-08).

- [x] 40. `app/Providers/AppServiceProvider.php` (alterar)

  * **Mudança:** no `configureTenantRateLimiters()`, acrescenta dois limitadores, com a mesma chave do `documents-lookup` (`$byTenantUser`: host e usuário):
    * `RateLimiter::for('crm-lookup', …)`, de 30 por minuto, para as três buscas;
    * `RateLimiter::for('crm-quick-contact', …)`, de 10 por minuto, para o cadastro rápido.
  * **Por quê:** a busca exata confirma se um CPF/CNPJ existe, e o cadastro rápido grava dados pessoais (P-08). O limite de 30 por minuto, por host e usuário, restringe essa confirmação, como em Documentações. O limite separado de 10 por minuto impede que o autocomplete consuma a cota do cadastro rápido.

- [x] 41. `app/Services/ContactService.php` (alterar)

  * **Mudança:** acrescenta `storeQuick(array $data, Tenant $tenant): array{contact: Contact, created: bool}`, com a regra de "Cadastro rápido de contato":
    * roda dentro de `$tenant->run` → `DB::transaction`;
    * procura o contato ativo pelo `getContactByCpfCnpj` (`app/Services/ContactService.php:84-91`). Se acha, devolve-o sem alterar, com `created = false`;
    * se não há contato ativo, mas há um excluído com o documento (`$this->findTrashedByDocument()`, `ContactService.php:113-118`, privado na mesma classe), lança `ValidationException` em `cpf_cnpj` com a mensagem de "Cadastro rápido de contato". Não chama o `restoreByDocument`;
    * senão, cria o contato sem endereço e sem papel, com `created = true`. Grava o nome em `name_corporatereason` e o documento só com dígitos (o mutator do `Contact`, regra RN-CAD-01, garante isso);
    * grava `cell_phone = cell_phone ?? phone`. O `ApplicantService.php:56-63` grava sempre o telefone no celular; o `storeQuick` só o faz quando o celular não vem;
    * o PHPDoc diz que o método é o ponto de reuso da `proposta-no-funil` e que é a terceira variação de "buscar ou criar por documento", depois do `ApplicantService` e do `SellerService`;
    * não muda `store` nem `update`.
  * **Por quê:** P13. O e-mail é obrigatório porque quatro pontos enviam e-mail ao contato em Documentações: o `ProposalService`, o `ProposalCostItemService`, o `ProposalTimelineService` e o `AlertOverdueProposalStagesCommand`. Como o cadastro rápido exige e-mail, nenhum contato criado por ele chega a esses envios sem endereço.

- [x] 42. `database/seeders/CrmDealSeeder.php` (criar)

  * **Tipo:** seeder de desenvolvimento (P-05, exceção).
  * **Mudança:**
    * Grava direto nos models, sem os services: calcula o `total_price` de cada item com `MoneyHelper::lineGross` e o `total_value` como a soma, e grava o histórico `created`. Os valores estão em centavos.
    * Pode rodar de novo:
      * os usuários são criados com `firstOrCreate` por `email`;
      * os contatos são procurados por `cpf_cnpj` com `withTrashed()`: um excluído é restaurado, e um que falta é criado;
      * as oportunidades são criadas com `firstOrCreate` por `title`, e os itens e as atividades só quando a oportunidade acabou de ser criada (`wasRecentlyCreated`).
    * **Usuários** (cargo Vendedor, `RolesEnum::SELLER`, `status` ativo, senha `password`): Carlos Eduardo (`carlos.eduardo@crm.test`) e Mariana Silva (`mariana.silva@crm.test`).
    * **Contatos** (todos PJ, com CNPJ fictício fixo no seeder, e-mail `contato@<nome>.test`, e o telefone do mock em `phone` e em `cell_phone`): os cinco da tabela abaixo.
    * Cria as oportunidades do mock (`TenantCrmController`) no "Funil padrão", com itens livres que somam o `total_value` do mock e o `expected_close_date` do mock. A prioridade do mock (`alta`, `media`, `baixa`) vira `high`, `medium` e `low`. As atividades têm o dono da oportunidade como autor.

      | # | Título | Contato | Dono | Etapa | Status | Prioridade | Itens livres (`unit_price` em centavos × quantidade) |
      | --- | --- | --- | --- | --- | --- | --- | --- |
      | 1 | Implantação de ERP + Licenças Telhamar | Telhamar Construtora Ltda | Carlos Eduardo | Negociação | `open` | `high` | Consultoria de Implantação e Treinamento, 5000000 × 1; Licença Anual Sistema PNET Enterprise, 3500000 × 1 |
      | 2 | Contrato Anual de Suporte TI & Infra | Logística Express S.A. | Mariana Silva | Orçamento enviado | `open` | `medium` | Suporte Técnico Nivel 3 (SLA 2h), 350000 × 12 |
      | 3 | Fornecimento de Licenças adicionais (50 usuários) | Soluções Agrícolas Vale Verde | Carlos Eduardo | Negociação | `won` (`won_at` = agora) | `high` | Pacote 50 Usuários PNET SaaS, 6000000 × 1 |
      | 4 | Consultoria de Segurança e LGPD | Farmácia Central Distribuição | Mariana Silva | Qualificação | `open` | `low` | Consultoria de Segurança e LGPD, 2800000 × 1 |
      | 5 | Atualização de Servidores e Backup em Nuvem | Auto Peças Global Sp | Carlos Eduardo | Prospecção | `open` | `medium` | Atualização de Servidores e Backup em Nuvem, 7000000 × 1 |

    * Os nomes dos itens são copiados do mock, inclusive "Nivel" sem acento.
    * A etapa "Proposta Enviada" do mock vira "Orçamento enviado", e a "Fechado / Ganho" vira `status = won` na etapa Negociação (decisão 3).
    * As atividades do mock (oportunidades 1, 2 e 3) são copiadas com o tipo e a descrição do mock.
    * Roda com `vendor/bin/sail artisan tenants:run db:seed --option="class=CrmDealSeeder"`, como o `TenantUserSeeder` no `composer.json:86`, e depende da `seed_crm_defaults`.
  * **Por quê:** decisão 1 (as oportunidades do mock viram seeder).

- [x] 43. `tests/Feature/CrmDealQueryServiceTest.php` (criar)

  * **Casos:**
    * as chaves de cada item de `deals` no `board` e na `list` contêm todas as do tipo `CrmDeal` de `resources/js/types/crm/Deal.ts`, exceto `items` e `activities` (P3), mais `priority_label`, `user_is_active`, `is_locked`, `locked_reason`, `items_count` e `activities_count`. A lista de chaves esperadas fica escrita no próprio teste;
    * as chaves de `items` e de `activities` no `detail` são comparadas com os tipos TS. As diferenças aceitas ficam listadas no teste: o `item_id` do TS vira `product_id` e `service_id`, e as atividades ganham `type_label`, `due_date`, `completed_at` e `user_id`;
    * as chaves de `histories` no `detail` são as de "Contrato com a 003";
    * o quadro traz só as abertas do funil, em ordem de `created_at` decrescente, e só funis e etapas ativos;
    * sem `pipeline_id`, o `board` usa o padrão;
    * o `board` e o `metrics` com um funil desativado ou inexistente lançam `ModelNotFoundException`; a `list` com o `pipeline_id` de um funil desativado e `status = won` (e depois `status = lost`) traz as fechadas dele, com `stages` e `metrics` do padrão; sem `status`, vale o padrão `open`, e `deals` vem vazio;
    * a lista sem filtro nenhum traz `stages` e `metrics` do funil padrão, as abertas de todos os funis, e pagina 25 com a query string mantida (o teste troca o request do container por `Request::create('/?status=open&q=x')` antes da chamada e confere que `$deals->url(2)` traz os parâmetros);
    * a lista filtra por status, funil, dono, motivo e busca;
    * uma oportunidade fechada numa etapa desativada traz o `stage_name` dela na `list` e no `detail`;
    * o dono excluído aparece com `user_name` e `user_is_active = false`;
    * uma atividade e um evento de histórico de um usuário excluído trazem o `user_name` dele no `detail`;
    * métricas (as datas fixadas com `travelTo`):
      * J5 (só as do dono);
      * uma oportunidade ganha às 23h30 do último dia do mês em São Paulo (02h30 UTC do dia seguinte) conta no mês de São Paulo, e não no mês UTC;
      * conversão com perda de sistema excluída;
      * `conversion_rate` como percentual (`34.8`) e nulo sem fechamentos;
      * um fechamento há 89 dias conta na `conversion_rate`, e um há 91 dias não conta;
      * uma perdida excluída sai da `conversion_rate`, e uma ganha excluída sai do `won_this_month`;
      * uma ganha que foi perdida pelo sistema não conta em `won_this_month`.
    * O isolamento entre tenants (J7) fica no item 44.

- [x] 44. `tests/Feature/CrmTenantIsolationTest.php` (criar)

  * **Casos:** sem `sharedTenant()`, porque o `TenantRegistry::beginShared()` abre uma transação na conexão do tenant, e criar outro tenant dentro dela quebra o isolamento do teste:
    * cria T1 e T2 com `createTenant()` (`tests/Pest.php:81`), que rodam as migrations de tenant, inclusive as do CRM;
    * em cada tenant, cria um usuário sem cargo e grava uma oportunidade dele, com títulos diferentes; T2 ganha uma segunda oportunidade, e o último caso usa o ID dela; as leituras e a Action rodam com esse usuário (os tenants do `createTenant()` têm os cargos criados pelas migrations, mas nenhuma permissão, porque não têm linhas em `tenant_modules` e o `SeedTenantDatabaseJob` não roda sem payload, `SeedTenantDatabaseJob.php:45-49`);
    * esse usuário, sem nenhuma permissão `crm.*`, vê só as próprias, sem exceção;
    * `board`, `list`, `detail` e `metrics` em T1 trazem só o título e os valores de T1;
    * a busca de contatos em T1 não acha o contato de T2;
    * um ID que existe só em T2 lança `ModelNotFoundException` em T1, no `detail` e na `WinCrmDealAction`, e a oportunidade de T2 continua `open` (J7).

- [x] 45. `tests/Feature/CrmLookupServiceTest.php` (criar)

  * **Casos:**
    * a busca de contatos acha por nome e por nome fantasia e não devolve documento (nem mascarado), telefone nem e-mail;
    * o documento completo (com ou sem máscara) acha o contato; um trecho de dígitos (ex.: `456789`) não acha nada;
    * a busca de itens não traz indisponíveis nem itens de módulo inativo;
    * a de donos traz só quem tem `crm.deals.edit` (pelo cargo ou direta), e deixa de fora os usuários inativos e os excluídos;
    * `storeQuick` devolve o existente sem alterar, com `created = false`;
    * `storeQuick` recusa o documento de um contato excluído com `ValidationException` em `cpf_cnpj`, sem restaurá-lo;
    * `storeQuick` cria o novo sem endereço, com `created = true` e `cell_phone` igual ao telefone quando o celular não é informado;
    * o contato criado não tem papel e não é apagado pelo `deleteIfOrphaned()` do Cadastros enquanto tiver oportunidade.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmDealQueryServiceTest.php tests/Feature/CrmTenantIsolationTest.php tests/Feature/CrmLookupServiceTest.php`.

### Fase 5: HTTP

- [ ] 46. `app/Http/Requests/StoreCrmDealRequest.php`, `UpdateCrmDealRequest.php`, `MoveCrmDealStageRequest.php`, `ChangeCrmDealPipelineRequest.php`, `LoseCrmDealRequest.php`, `TransferCrmDealRequest.php`, `StoreCrmDealItemRequest.php`, `UpdateCrmDealItemRequest.php`, `StoreCrmActivityRequest.php`, `UpdateCrmActivityRequest.php`, `StoreCrmPipelineRequest.php`, `UpdateCrmPipelineRequest.php`, `StoreCrmStageRequest.php`, `UpdateCrmStageRequest.php`, `ReorderCrmStagesRequest.php`, `StoreCrmLossReasonRequest.php`, `UpdateCrmLossReasonRequest.php`, `StoreCrmQuickContactRequest.php`, `CrmContactLookupRequest.php` e `CrmCatalogItemLookupRequest.php` (criar)

  * **Tipo:** Form Requests, com `rules()` e `messages()` em pt-BR (P-11, §6).
  * **Regras de item.** Ficam num só lugar: `StoreCrmDealItemRequest::itemRules(string $prefix): array`, estático. O `StoreCrmDealItemRequest` usa o prefixo vazio, e o `StoreCrmDealRequest` usa `items.*.`. As regras:
    * `item_type` obrigatório, com `Rule::enum(CrmDealItemTypeEnum::class)`;
    * `product_id` obrigatório e existente em `products` se o tipo for `product`, e proibido nos outros tipos;
    * `service_id` obrigatório e existente em `services` se o tipo for `service`, e proibido nos outros tipos;
    * `name` obrigatório no item livre (`custom`), até 150 caracteres; nos itens de catálogo, o service ignora o valor e copia o nome do produto ou serviço;
    * `quantity` obrigatório, numérico entre 0,01 e 99.999,99, com até duas casas (`decimal(7,2)`);
    * `unit_price` inteiro de 0 a 100.000.000 (`max:100000000`), obrigatório no item livre e opcional nos itens de catálogo (sem ele, o service usa o `sell_value`);
    * `discount` inteiro de 0 a 100.000.000, opcional (padrão 0).
    * O desconto maior que o bruto da linha é conferido só no service, com os valores finais (o `unit_price` pode vir do catálogo, que o request não lê). Não há `after()`.

    | Request | Regras |
    | --- | --- |
    | `StoreCrmDealRequest` | `title` obrigatório, até 150 caracteres; `contact_id` obrigatório e existente em `contacts` sem soft delete; `crm_pipeline_id` obrigatório e existente; `crm_stage_id` opcional e existente; `priority` obrigatório, com `Rule::enum`; `expected_close_date` data opcional; `user_id` opcional e existente (o service confere o dono válido); `items` array opcional, com `itemRules('items.*.')` |
    | `UpdateCrmDealRequest` | `title`, `contact_id`, `priority` e `expected_close_date` com as regras do store; não recebe funil, etapa, dono nem itens |
    | `MoveCrmDealStageRequest` | `crm_stage_id` obrigatório e existente |
    | `ChangeCrmDealPipelineRequest` | `crm_pipeline_id` obrigatório e existente. Não recebe etapa: a oportunidade vai para a primeira etapa ativa do funil novo (P7) |
    | `LoseCrmDealRequest` | `crm_loss_reason_id` obrigatório, com `Rule::exists('crm_loss_reasons', 'id')->where('is_system', false)->where('is_active', true)`; mensagens "Informe o motivo da perda." (falta) e "Este motivo não pode ser usado." (inexistente, de sistema ou desativado); `lost_note` até 500 caracteres, anulável |
    | `TransferCrmDealRequest` | `user_id` obrigatório e existente |
    | `StoreCrmDealItemRequest` | `itemRules('')` |
    | `UpdateCrmDealItemRequest` | `quantity`, `unit_price`, `discount` e `name` com `sometimes` e os limites das regras de item: só os campos enviados mudam; não muda o tipo nem o produto ou serviço |
    | `StoreCrmActivityRequest` | `type` obrigatório, com `Rule::enum(CrmActivityTypeEnum::class)`; `description` obrigatória, até 5000 caracteres; `due_date` data e hora opcional |
    | `UpdateCrmActivityRequest` | as regras do store, mais `completed` booleano opcional |
    | `StoreCrmPipelineRequest` | `name` obrigatório, até 100 caracteres, único em `crm_pipelines`; `stages` array obrigatório com `min:1` (mensagem "Informe ao menos uma etapa."); `stages.*.name`, `stages.*.color` e `stages.*.probability` com as regras do `StoreCrmStageRequest` |
    | `UpdateCrmPipelineRequest` | `name` como no store, ignorando o próprio ID |
    | `StoreCrmStageRequest` | `name` obrigatório, até 100 caracteres; `color` obrigatória, no formato `#rrggbb`; `probability` obrigatória, inteiro de 0 a 100 |
    | `UpdateCrmStageRequest` | `name`, `color` e `probability` com as regras do store |
    | `ReorderCrmStagesRequest` | `stage_ids` array obrigatório de inteiros distintos e existentes em `crm_stages` (o service confere que são todas as etapas do funil) |
    | `StoreCrmLossReasonRequest` | `name` obrigatório, até 100 caracteres, único em `crm_loss_reasons` |
    | `UpdateCrmLossReasonRequest` | `name` como no store, ignorando o próprio ID |
    | `StoreCrmQuickContactRequest` | `prepareForValidation()` tira a máscara de `cpf_cnpj`, como o `StoreContactRequest`; `name` obrigatório, até 255 caracteres; `type` obrigatório, com `Rule::enum(PersonTypeEnum::class)` (`PF` ou `PJ`); `cpf_cnpj` obrigatório, com `CpfRule` quando `type = PF` e `CnpjRule` quando `type = PJ`; `email` obrigatório, formato de e-mail, até 255 caracteres; `phone` obrigatório, até 20 caracteres; `cell_phone` opcional, até 20 caracteres |
    | `CrmContactLookupRequest` | `q` obrigatório, de 3 a 100 caracteres |
    | `CrmCatalogItemLookupRequest` | `type` obrigatório, só `product` ou `service`; `q` obrigatório, de 3 a 100 caracteres |

    O funil das etapas vem do `{id}` da rota, não do corpo. As rotas sem corpo não têm request (lista no item 47).

  * **Por quê:** a validação na entrada (§6). As regras de item ficam num só método para o `store` com itens e o `storeItem` não divergirem.

- [ ] 47. `app/Http/Controllers/TenantCrmDealController.php`, `TenantCrmDealStageController.php`, `TenantCrmDealStatusController.php`, `TenantTransferCrmDealController.php`, `TenantCrmDealItemController.php`, `TenantCrmActivityController.php`, `TenantCrmPipelineController.php`, `TenantCrmStageController.php`, `TenantCrmLossReasonController.php`, `TenantStoreCrmQuickContactController.php` e `TenantCrmLookupController.php` (criar)

  * **Tipo:** controllers finos, com os services e as Actions por injeção (§5.3). Os de uma ação só seguem o nome `Tenant<Verbo><Recurso>Controller` e usam `__invoke` (§4a).
  * **Controllers, métodos e mensagens de sucesso:**

    | Controller | Método | Rota | Mensagem de sucesso |
    | --- | --- | --- | --- |
    | `TenantCrmDealController` | `store` | `tenant.crm.deals.store` | Oportunidade criada com sucesso! |
    | | `update` | `tenant.crm.deals.update` | Oportunidade atualizada com sucesso! |
    | | `destroy` | `tenant.crm.deals.destroy` | Oportunidade excluída com sucesso! |
    | `TenantCrmDealStageController` | `stage` | `tenant.crm.deals.stage` | Etapa alterada com sucesso! |
    | | `pipeline` | `tenant.crm.deals.pipeline` | Funil alterado com sucesso! |
    | `TenantCrmDealStatusController` | `win` | `tenant.crm.deals.win` | Oportunidade marcada como ganha! |
    | | `lose` | `tenant.crm.deals.lose` | Oportunidade marcada como perdida! |
    | | `reopen` | `tenant.crm.deals.reopen` | Oportunidade reaberta! |
    | `TenantTransferCrmDealController` | `__invoke` | `tenant.crm.deals.owner` | Dono da oportunidade alterado com sucesso! |
    | `TenantCrmDealItemController` | `store` | `tenant.crm.deals.items.store` | Item adicionado com sucesso! |
    | | `update` | `tenant.crm.deals.items.update` | Item atualizado com sucesso! |
    | | `destroy` | `tenant.crm.deals.items.destroy` | Item removido com sucesso! |
    | `TenantCrmActivityController` | `store` | `tenant.crm.deals.activities.store` | Atividade registrada com sucesso! |
    | | `update` | `tenant.crm.activities.update` | Atividade atualizada com sucesso! |
    | | `destroy` | `tenant.crm.activities.destroy` | Atividade excluída com sucesso! |
    | `TenantCrmPipelineController` | `store` | `tenant.crm.pipelines.store` | Funil criado com sucesso! |
    | | `update` | `tenant.crm.pipelines.update` | Funil atualizado com sucesso! |
    | | `destroy` | `tenant.crm.pipelines.destroy` | Funil excluído com sucesso! |
    | | `setDefault` | `tenant.crm.pipelines.default` | Funil padrão alterado com sucesso! |
    | | `toggleActive` | `tenant.crm.pipelines.toggle-active` | Funil ativado com sucesso! / Funil desativado com sucesso! |
    | `TenantCrmStageController` | `store` | `tenant.crm.pipelines.stages.store` | Etapa criada com sucesso! |
    | | `reorder` | `tenant.crm.pipelines.stages.reorder` | Ordem das etapas atualizada com sucesso! |
    | | `update` | `tenant.crm.stages.update` | Etapa atualizada com sucesso! |
    | | `toggleActive` | `tenant.crm.stages.toggle-active` | Etapa ativada com sucesso! / Etapa desativada com sucesso! |
    | | `destroy` | `tenant.crm.stages.destroy` | Etapa excluída com sucesso! |
    | `TenantCrmLossReasonController` | `store` | `tenant.crm.loss-reasons.store` | Motivo criado com sucesso! |
    | | `update` | `tenant.crm.loss-reasons.update` | Motivo atualizado com sucesso! |
    | | `toggleActive` | `tenant.crm.loss-reasons.toggle-active` | Motivo ativado com sucesso! / Motivo desativado com sucesso! |
    | | `destroy` | `tenant.crm.loss-reasons.destroy` | Motivo excluído com sucesso! |
    | `TenantStoreCrmQuickContactController` | `__invoke` | `tenant.crm.contacts.store` | — (JSON) |
    | `TenantCrmLookupController` | `contacts` | `tenant.crm.lookups.contacts` | — (JSON) |
    | | `catalogItems` | `tenant.crm.lookups.catalog-items` | — (JSON) |
    | | `owners` | `tenant.crm.lookups.owners` | — (JSON) |

    Nos `toggleActive`, a mensagem segue o estado novo.

  * **Mudança:**
    * **Assinaturas.** Cada método recebe o Form Request da operação (item 46), ou `Illuminate\Http\Request` nas rotas sem request (`win`, `reopen`, `destroy`, `setDefault`, `toggleActive` e `owners`), seguido dos IDs da rota como `int` (`int $id`, `int $itemId`). Devolve `RedirectResponse`, ou `JsonResponse` no cadastro rápido e nas buscas.
    * **Autorização.** Nas rotas em que `{id}` é uma oportunidade (inclusive as de item e `activities.store`), o método obtém o registro por `CrmDealService::findById` e chama `Gate::authorize` com a ability da coluna "Ability" da tabela de rotas. Nas rotas de atividade existente, obtém a atividade por `CrmActivityService::findById` e chama `Gate::authorize('<ability>', [$activity->deal, $activity])`, como o `TenantProposalDocumentController`. A autorização fica **antes** do `try`, para a `AuthorizationException` não cair no `catch` genérico.
    * Depois chama o service ou a Action, com `tenant()` e `$request->user()`, dentro do `try`.
    * **Sucesso:** devolve `redirect()->back()->with('success', '<mensagem da tabela>')`.
    * **Ordem dos `catch`:**
      1. `ValidationException` e `ModelNotFoundException`: relançadas, para o Laravel devolver os erros por campo ou o 404;
      2. `CrmDealTransitionException` e `CrmCatalogRefusalException`: `back()->with('warning', $e->getMessage())`, como pede a §7 para recusa de regra de negócio;
      3. `Throwable`: `Log::error('Erro ao <ação> no CRM', [...])` e `back()->with('error', '<mensagem em pt-BR>')`. O contexto traz `'tenant' => tenant()->getTenantKey()`, `'id' => $id` só quando a rota tem um ID, `'exception' => $th::class` e, numa `QueryException`, `'sqlstate' => $th->getCode()` (P-08; sem V8 e V9).
    * O `TenantStoreCrmQuickContactController` chama o `ContactService::storeQuick` e devolve `response()->json(['contact' => [...]], $created ? 201 : 200)`, com as chaves `id`, `name` e `type`. A `ValidationException` (inclusive a do contato excluído) vira o 422 padrão do Laravel. Uma falha inesperada devolve status 500 com `{message: '<mensagem em pt-BR>'}`, depois do mesmo `Log::error`.
    * O `TenantCrmLookupController` devolve `response()->json(['contacts' => [...]])`, `response()->json(['items' => [...]])` e `response()->json(['owners' => [...]])`, com as chaves de "Buscas (P13)". A `ValidationException` é relançada (422 padrão do Laravel). Uma falha inesperada faz o mesmo `Log::error` da ordem dos `catch` (sem `getMessage()`; a V8 do `TenantApplicantLookupController:29` não é copiada) e devolve status 500 com `{message: '<mensagem em pt-BR>'}`.
  * **Por quê:** as rotas de escrita e de busca (P-07), com as recusas tratadas no formato da §7.

- [ ] 48. `routes/tenant.php` (alterar)

  * **Mudança:**
    * Acrescenta as 33 rotas novas da tabela "Rotas e permissões", no grupo das rotas atuais do CRM, com os `use` dos controllers novos.
    * As três buscas ganham também `->middleware('throttle:crm-lookup')`, e o `tenant.crm.contacts.store` ganha `->middleware('throttle:crm-quick-contact')`.
    * As buscas de itens e de contatos usam `permission:crm.deals.create|crm.deals.edit`.
    * As rotas com ID restringem os parâmetros a números (`->whereNumber('id')`; nas de item, também `->whereNumber('itemId')`), para que um ID não numérico dê 404, e não `TypeError`.
    * Troca o comentário "CRM (Prototipo Visual)" por "CRM: as telas seguem no mock até a 003-crm-funil-telas".
    * As duas rotas atuais não mudam.
  * **Por quê:** P-07, R1, e o limite das buscas e do cadastro rápido (P-08).

- [ ] 49. `tests/Feature/CrmRoutesTest.php` (criar)

  * **Casos:** no modelo do `DocumentsRoutesTest`:
    * toda rota `tenant.crm.*` tem `Authenticate` e um só middleware `permission:`, cujo valor lista só permissões `crm.*`; as buscas de itens e de contatos levam duas, separadas por `|` (item 48);
    * toda rota `tenant.crm.*` com `{id}` ou `{itemId}` restringe o parâmetro a dígitos (`$route->wheres['id'] === '[0-9]+'`, e o mesmo para `itemId`);
    * as escritas (POST, PUT, PATCH, DELETE) não usam `.view`;
    * a tabela de rotas e permissões do Plano técnico bate, nome a nome, com o que está registrado, inclusive a coluna "Middleware extra" (o teste guarda a lista);
    * as três buscas têm `throttle:crm-lookup`, e o `tenant.crm.contacts.store` tem `throttle:crm-quick-contact`;
    * toda rota `tenant.crm.*` tem o `RedirectProposalRestrictedUsersMiddleware`;
    * a chave dos dois limitadores separa tenants: o mesmo ID de usuário em dois hosts gera chaves diferentes, como no `DocumentsRoutesTest.php:55-67`.

- [ ] 50. `tests/Feature/CrmHttpTest.php` (criar)

  * **Mecânica:** o controller é chamado direto, como no `AuthTenantLoginRedirectTest.php:19-30` (o projeto não usa testes HTTP pelo domínio):
    * um helper local, `crmControllerRequest(string $class, array $data, User $user, ?int $routeId = null)`, monta o request com `setContainer`, `setRedirector`, `setUserResolver(fn () => $user)` e `setLaravelSession(app('session.store'))` e, quando há ID, com o `setRouteResolver`, e chama `validateResolved()`. Antes de chamar o controller, o helper autentica o usuário com `test()->actingAs($user)`: o `Gate` lê o usuário do guard, e não o do request. O `setUserResolver` continua, porque alimenta o `$request->user()` que o controller passa ao service. O `formRequest()` de `tests/Pest.php` não serve, porque não configura o redirector nem o usuário;
    * nas rotas sem request (lista no item 47), o helper usa `Request::create(...)`, com os mesmos resolvers;
    * o flash é conferido com `session('success')` e `session('warning')`;
    * a recusa da policy é conferida com `expect(fn () => …)->toThrow(AuthorizationException::class)`.
  * **Casos de controller:**
    * um Vendedor cria uma oportunidade e recebe o redirect com o flash `success`;
    * a oportunidade de outro dono lança `AuthorizationException`;
    * editar uma oportunidade travada pelo próprio dono passa pela policy, e o service recusa: flash `warning` com a mensagem `locked`;
    * J9: o autor de uma atividade, que não é o dono da oportunidade mas a vê por `crm.all_deals.view`, edita a atividade; um terceiro que vê a oportunidade por `crm.all_deals.view`, sem `crm.all_deals.edit` e que não é o autor, recebe `AuthorizationException`;
    * `contacts.store` responde 201 com `{contact: {id, name, type}}` ao criar, e 200 com as mesmas chaves para um documento já cadastrado;
    * a busca de contatos responde `{contacts: [...]}`, sem documento, telefone nem e-mail.
  * **Casos de Form Request**, com o `crmRequestErrors()`:
    * o `LoseCrmDealRequest` sem `crm_loss_reason_id` dá erro de validação nesse campo, com "Informe o motivo da perda."; com um motivo de sistema ou desativado, "Este motivo não pode ser usado.";
    * o `StoreCrmDealItemRequest` recusa item de produto sem `product_id`, ou item livre com `product_id`;
    * o `StoreCrmQuickContactRequest` recusa um CPF com dígito verificador errado;
    * o `StoreCrmPipelineRequest` recusa um funil sem etapas, com "Informe ao menos uma etapa.".
  * **Por quê:** cobre a ligação entre a policy e o tratamento das exceções no controller, que os testes de service não cobrem. O `permission:` das rotas é coberto pelo `CrmRoutesTest`.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmRoutesTest.php tests/Feature/CrmHttpTest.php`, e o comando de rotas sem permissão da §8, que não pode listar nenhuma `tenant.crm.*`:

```bash
vendor/bin/sail php -r 'foreach (json_decode(shell_exec("php artisan route:list --json"), true) as $r) { $m = implode(" ", $r["middleware"] ?? []); if (str_starts_with($r["name"] ?? "", "tenant.") && str_contains($m, "Authenticate") && ! str_contains($m, "PermissionMiddleware")) echo $r["name"], PHP_EOL; }'
```

### Fase 6: fechamento

- [ ] 51. `specs/violacoes-conhecidas.md` (sem mudança prevista)

  * **Mudança:** nenhuma. A feature não corrige nem cria violação. Se a revisão encontrar uma, ela entra aqui no mesmo commit (D-02, exceção a).

- [ ] 52. `docs/modulos/crm/overview.md` (alterar, na conclusão)

  * **Mudança:** reescrito para o estado real, por pedido do autor (P23):
    * modelo de dados, estados, matriz de ações, permissões e padrões de cargo;
    * o que ainda é mock (as telas, até a 003);
    * sai a automação Ganho → contas a receber, a baixa de estoque e o termo "itens da proposta comercial".
  * **Por quê:** D-02, a pedido do autor.

- [ ] 53. `docs/arquitetura/database_dictionary.md` e `docs/arquitetura/system_routes.md` (alterar na conclusão, só com autorização do autor)

  * **Mudança:** as sete tabelas e as 33 rotas novas. Na conclusão, pedir ao autor autorização para atualizar (D-02). Sem a autorização, nada muda.
  * **Por quê:** os documentos descritivos acompanham o código (D-01).

### Verificação

- [ ] **Formatação:** `vendor/bin/sail bin pint --dirty --format agent`.
- [ ] **Migrations:** `vendor/bin/sail artisan migrate --path=database/migrations/central` e `vendor/bin/sail artisan tenants:migrate` rodados duas vezes, sem erro e sem duplicar dados. Depois, `vendor/bin/sail artisan tenants:rollback --step=9` (as nove migrations de tenant desta feature) e `vendor/bin/sail artisan migrate:rollback --path=database/migrations/central --step=1`, e as duas aplicadas de novo. Depois da reaplicação, o Gestor, o Vendedor e o Analista ficam só com `crm.deals.view` e `crm.pipelines.view`, e o Administrador fica com as 15 `crm.*` (ver "Riscos").
- [ ] **Testes da feature:** todos os arquivos dos pontos de checagem das Fases 1 a 5 (a Fase 1 inclui `ClientServiceTest`, `EmployeeServiceTest` e `SupplierServiceTest`, por causa do `hasRemainingRoles`).
- [ ] **Suíte completa:** antes de integrar na `dev` e na `main` (P-09). Roda em segundo plano, porque neste ambiente local (WSL2 em disco rígido) leva horas; a §11 registra cerca de 9 min num ambiente comum.
- [ ] **Rotas:** `vendor/bin/sail artisan route:list --name=tenant.crm` mostra as 35 rotas (33 novas e 2 antigas), e o comando da §8 (no ponto de checagem da Fase 5) não lista nenhuma `tenant.crm.*`.
- [ ] **Seeder:** `vendor/bin/sail artisan tenants:run db:seed --option="class=CrmDealSeeder"` num tenant local, rodado duas vezes sem duplicar dados, e o `board` devolve as oportunidades abertas criadas pelo seeder, conferidas por `tinker`.
- [ ] **Revisão:** cada fase passa pelo subagente `laravel-code-reviewer` antes de ser fechada.
