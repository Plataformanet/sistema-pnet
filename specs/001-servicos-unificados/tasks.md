# Serviços unificados: remoção do `BillableService` — Tarefas

> Derivado de [`design.md`](design.md) em 2026-12-07 (convenções §15.4): Plano de implementação detalhado, com cada arquivo como um item e a verificação no fim. Não editar à mão; para mudar, muda-se o `design.md` e regeram-se os derivados. Em divergência, vale o `design.md`. Única edição manual permitida: marcar `- [x]`.

* **Status:** Aprovada
* **Normas:** [constituição](../constitution.md) (princípios P-xx e D-xx) e [convenções de desenvolvimento](../../docs/convencoes_de_desenvolvimento.md) (seções §xx). Violações já existentes, que não devem ser copiadas: [violações conhecidas](../violacoes-conhecidas.md) (Vn).

---

## Plano de implementação detalhado

A ordem abaixo é a de execução, em cinco fases. Cada fase termina com um ponto de checagem: os testes listados ali precisam passar antes da fase seguinte. Comandos via Sail (P-10). Os testes da P-09 rodam por arquivo afetado. O backend não edita `resources/js/`: a fase 4 é feita pela `frontend-senior` (a skill de frontend do projeto), a partir do contrato do Plano técnico.

**O que fica quebrado entre as fases.** Só os testes do ponto de checagem de cada fase precisam passar. `CatalogServiceTest.php` e `CatalogRequestTest.php` falham da fase 1 até a fase 5, porque a fase 1 apaga a tabela `billable_services` e os casos de `BillableService` só saem na fase 5. Nas fases 1 a 3, as telas de orçamento e o cadastro antigo também quebram no navegador, até os controllers e o frontend serem trocados.

### Fase 1: banco

- [x] 1. `database/migrations/central/2026_12_04_100000_make_documents_require_services.php` (criar)

  * **Tipo:** migration central, query builder, idempotente (P-05).
  * **Mudança:** `up()`, nesta ordem:
    1. apaga de `permissions` os `name` em `documents.billable_services.{view,create,edit,delete}`;
    2. lê `id` de `modules` com `slug = 'documents'` e `slug = 'services'`. Se algum faltar, sai;
    3. lê `requires_modules` de `documents` com `json_decode` (nulo vira `[]`), acrescenta o ID de `services` se ainda não estiver lá e grava com `json_encode`;
    4. planos, pelas regras do passo 4 do Plano técnico (banco central). Toda linha inserida em `plan_modules` leva `is_included`, `additional_price`, `created_at` e `updated_at`; toda linha alterada atualiza `updated_at`;
    5. tenants, pelas regras do passo 5 do Plano técnico. "Ativo" é `is_active = true` e `expires_at` nulo ou maior que `now()`, sem filtrar `deleted_at`. A linha reativada é a de maior `id`.

    `down()`: tira o ID de `services` do `requires_modules` de `documents` (`null` se ficar vazio) e insere só as permissões que faltarem, no módulo `documents`, com os `display_name` de `2026_10_06_173656_seed_core_permissions.php`, como faz o `down()` de `2026_10_28_100002_seed_crm_module_and_permissions.php:108-130` (`permissions.name` é único). Não muda `plan_modules` nem `tenant_modules`. O PHPDoc explica o motivo.
  * **Por quê:** a dependência Documentações → Serviços e a correção dos planos e tenants que já existem (J5).

- [x] 2. `database/migrations/tenant/2026_12_04_100001_replace_billable_services_with_services.php` (criar)

  * **Tipo:** migration de tenant (schema), que pode rodar de novo.
  * **Mudança:** `up()`:
    1. se `! Schema::hasTable('quote_service')`, cria `quote_service` (`id`; `quote_id` `foreignId` → `quotes`, `cascadeOnDelete`; `service_id` `foreignId` → `services`, `restrictOnDelete`; `amount` `unsignedBigInteger`; `unique(['quote_id', 'service_id'])`), sem timestamps, como o pivô atual;
    2. `dropIfExists` de `proposal_billable_service`, `quote_billable_service` e `billable_services`, nessa ordem;
    3. se `Schema::hasColumn('proposal_cost_items', 'generates_receipt')`, remove a coluna.

    `down()`, um bloco por tabela, nesta ordem:
    1. recria `billable_services` com o schema de `2026_10_01_100008`;
    2. recria `quote_billable_service` com o schema de `2026_10_01_300006`;
    3. recria `proposal_billable_service` com o schema de `2026_10_01_200014`;
    4. recria `proposal_cost_items.generates_receipt` (`boolean default(false)`) depois de `service_description`;
    5. apaga `quote_service`.
  * **Por quê:** catálogo único por referência (D1, D3), sem recibo por serviço, e um deploy que pode ser retomado depois de uma falha (seção Deploy).

- [x] 3. `database/migrations/tenant/2026_12_04_100002_sync_services_permissions_and_remove_billable.php` (criar)

  * **Tipo:** migration de tenant (permissões). Faz o mesmo que `2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php`, **sem** os models do Spatie (V6).
  * **Mudança:** `up()`:
    1. sai se `! tenancy()->initialized`;
    2. apaga com `DB::table('permissions')->whereIn('name', [...])` as quatro `documents.billable_services.*`. As linhas de `role_has_permissions` saem pela FK em cascata;
    3. `$service = app(TenantPermissionService::class); $service->apply($service->forTenant(tenant()));`, como nas linhas 46-47 da migration do CRM;
    4. `app(PermissionRegistrar::class)->forgetCachedPermissions()`.

    `down()`: só limpa o cache. O PHPDoc diz que as permissões voltam por `tenants:sync-permissions` depois de reverter a central.
  * **Por quê:** levar `services.*` ao tenant que ganhou o módulo e tirar as permissões removidas (J5, P-05), sem copiar a V6 (D-01).

- [x] 4. `app/Models/Service.php` (alterar)

  * **Mudança:** adiciona `HasFactory`; `scopeAvailable(Builder $query)` (`status = true`; o soft delete já exclui os removidos); `scopeOrdered(Builder $query)` (`orderBy('name')`); `isAvailable(): bool` (`$this->status && ! $this->trashed()`).
  * **Por quê:** a regra de disponibilidade num lugar só (J3, J4). A factory é usada pelos testes.

- [x] 5. `database/factories/ServiceFactory.php`, `database/factories/ServiceCategoryFactory.php` (criar) e `app/Models/ServiceCategory.php` (alterar)

  * **Mudança:** factory de `Service` com `service_category_id` de `ServiceCategory::factory()`, `name`, `sku` único, `cost_value`, `sell_value`, `fees` em centavos e `status = true`, mais o estado `inactive()`. O serviço excluído é criado nos testes com `delete()` e conferido com `->trashed()`. Factory de `ServiceCategory` com `name` e `status = true`. `ServiceCategory` ganha `HasFactory`.
  * **Por quê:** os testes de J1 a J5 precisam criar serviços.

- [x] 6. `app/Services/ProposalCostItemService.php` (alterar)

  * **Mudança:** remove `'generates_receipt' => false` da criação da linha manual em `storeManual()` (linha 45).
  * **Por quê:** a coluna sai na migration do item 2. Fica na fase 1 para que a linha manual continue sendo gravada depois do ponto de checagem.

- [x] 7. `tests/Feature/ServicesUnificationTest.php` (criar)

  * **Montagem da migration central:**
    * roda fora do contexto do tenant: `tenancy()->central(fn () => (require $path)->up())`;
    * as fixtures centrais usam `DB::connection(config('tenancy.database.central_connection'))`: planos novos com as linhas de `plan_modules` de cada caso, e tenants criados com `makeTenant(['plan_id' => ...])`, que gera só a linha central, mais as linhas de `tenant_modules` de cada caso;
    * tudo roda dentro da transação do teste, que é revertida.
  * **Montagem da migration de tenant**, com o `sharedTenant()` (o helper de testes que cria um tenant compartilhado), como em `CrmPermissionsTest.php:57-84`:
    * antes: apagar as `services.*` do tenant, criar as quatro `documents.billable_services.*` e ligá-las ao Analista, e inserir na conexão central linhas ativas de `documents` e `services` em `tenant_modules` para o tenant compartilhado, para que o `forTenant()` devolva `services.*`;
    * depois: rodar `$tenant->run(fn () => (require $path)->up())` e conferir.
  * **Casos da migration central:**
    * o catálogo central não tem `documents.billable_services.*`;
    * `documents.requires_modules` contém o ID de `services` e mantém as dependências que já existiam;
    * rodar a migration duas vezes não duplica linhas nem IDs em `requires_modules`;
    * dataset de planos: Documentações incluído e sem `services` (insere incluído); Documentações incluído e `services` excluído (restaura incluído); Documentações incluído e `services` como add-on (promove, e o `TenantService::resolveActivatableModules()` aceita o plano); Documentações como add-on e sem `services` (insere como add-on com preço 0);
    * dataset de tenants: sem linha de `services` (insere ativa); com a linha de `services` inativa, vencida ou excluída (reativa); com `services` ativo e validade futura (não muda); com duas linhas de `services` inativas (só a de maior `id` reativa); com a linha de `documents` em soft delete e ativa (ganha Serviços).
  * **Casos da migration de tenant:**
    * leva as permissões `services.*` ao Administrador;
    * apaga as `documents.billable_services.*` e as ligações delas em `role_has_permissions`;
    * o Analista não tem `services.services.create` depois da migration.
  * **Casos de schema:** as tabelas `billable_services`, `quote_billable_service` e `proposal_billable_service` e a coluna `proposal_cost_items.generates_receipt` não existem no tenant.

- [x] 8. `tests/Feature/MoneyColumnsTest.php` (alterar)

  * **Mudança:** inclui `quote_service.amount` no dataset das colunas de dinheiro em `unsignedBigInteger`.

**Ponto de checagem da fase 1:** `ServicesUnificationTest.php`, `MoneyColumnsTest.php`, `UniqueKeysTest.php` (cria `Service` sem factory, e precisa continuar passando), `TenantPermissionServiceTest.php` e `CrmPermissionsTest.php`.

### Fase 2: domínio e validação

- [x] 9. `app/Models/Quote.php` (alterar)

  * **Mudança:** `services()` passa a ser `belongsToMany(Service::class, 'quote_service')->withPivot('amount')->withTrashed()`. Novo método `hasUnavailableServices(): bool`: carrega `services` (com os excluídos) se ainda não estiverem carregados e verifica `isAvailable()` em cada um.
  * **Por quê:** o pivô novo (D1) e a regra de J3 num lugar só.

- [x] 10. `app/Models/Proposal.php` (alterar)

  * **Mudança:** remove o método `billableServices()` (linhas 211-214).
  * **Por quê:** o pivô `proposal_billable_service` sai sem substituto (só recebia gravação e nunca era lido).

- [x] 11. `app/Models/ProposalCostItem.php` (alterar)

  * **Mudança:** remove `generates_receipt` de `$fillable` (linha 22), de `casts()` (linha 49) e do PHPDoc. `canGenerateReceipt()` passa a devolver `$this->type === CostItemTypeEnum::MANUAL && (bool) $this->costType?->generatesReceipt()`, e o docblock dele (linhas 65-68) deixa de citar o recibo por serviço.
  * **Por quê:** fim do recibo por serviço. A coluna sai na migration do item 2.

- [x] 12. `app/Services/ServiceCatalogService.php` (alterar)

  * **Mudança:** novos métodos, com PHPDoc de array shape:
    * `options(Tenant $tenant, array $includeIds = []): Collection`, com itens `array{id: int, name: string, description: ?string, price: int, is_available: bool}`. Lista `Service::available()` unido a `Service::withTrashed()->whereKey($includeIds)`, ordenado por nome, sem repetir.
    * `resolveSelection(array $selection, Tenant $tenant, array $currentAmounts = []): Collection<int, array{service: Service, amount: int}>`. Mesma lógica do `BillableServiceService::resolveSelection` (descarta ID inexistente, remove repetidos), com `Service::withTrashed()`. Valor padrão: o `amount` de `$currentAmounts` (mapa `service_id => amount` do orçamento em edição), se o serviço estiver indisponível e tiver valor gravado; senão, o `sell_value`.
  * **Por quê:** substitui o `BillableServiceService` nas telas e nas Actions (J1, J4).

- [x] 13. `app/Exceptions/QuoteHasUnavailableServicesException.php` (criar)

  * **Mudança:** exceção de domínio que estende `Exception`, no modelo de `ProposalAlreadyHasFeeEstimateException`, com a mensagem padrão no construtor: `__construct(string $message = 'O orçamento tem serviço inativo ou excluído. Remova esse serviço do orçamento antes de gerar a proposta.')`.
  * **Por quê:** J3, com o sufixo de tipo (P-12) e a mensagem em pt-BR (P-11).

- [x] 14. `app/Actions/FeeCalculator/ConvertQuoteToProposalAction.php` (alterar)

  * **Mudança:** depois do `match` de status, `if ($quote->hasUnavailableServices()) { throw new QuoteHasUnavailableServicesException; }`, antes de gravar qualquer coisa. Remove `$proposal->billableServices()->sync(...)`. O PHPDoc do `handle()` (linhas 29-31) ganha `@throws QuoteHasUnavailableServicesException`.
  * **Por quê:** J2 e J3.

- [x] 15. `app/Actions/FeeCalculator/AttachFeeEstimateToProposalAction.php` (alterar)

  * **Mudança:** injeta `ServiceCatalogService` no lugar do `BillableServiceService` e usa `resolveSelection()`. Remove o `syncWithoutDetaching`. O docblock da classe (linha 17) deixa de citar o pivô de serviços cobráveis.
  * **Por quê:** catálogo único. O bloqueio de serviço indisponível fica na validação (item 19).

- [x] 16. `app/Actions/FeeCalculator/CreateQuoteAction.php` e `app/Actions/FeeCalculator/UpdateQuoteAction.php` (alterar)

  * **Mudança:** injetam `ServiceCatalogService` no lugar do `BillableServiceService`. O `UpdateQuoteAction` lê os valores gravados **antes** do `sync()` (`$quote->services->pluck('pivot.amount', 'id')->all()`, carregando a relação, porque hoje ele só carrega `feeEstimate`) e os passa ao `resolveSelection()`. O `sync` no `quote_service` continua com o mesmo formato `[service_id => ['amount' => ...]]`.
  * **Por quê:** J1 e J4.

- [x] 17. `app/Services/FeeCalculator/CostItemsBuilder.php` (alterar)

  * **Mudança:** o PHPDoc de `$services` passa a ser `iterable<int, array{service: Service, amount: int}>`. Sai a chave `generates_receipt` da linha `SERVICE`. `service_description` recebe `$item['service']->description`, que agora pode ser nulo. A coluna `proposal_cost_items.service_description` já é `nullable` (migration `2026_10_01_200012`).
  * **Por quê:** catálogo único, sem recibo por serviço.

- [x] 18. `app/Services/ReceiptService.php` (alterar)

  * **Mudança:** nas linhas 44-46, o `$type` passa a ser sempre `$costItem->costType->receipt_type`. Sai o ramo `ReceiptTypeEnum::ADVISORY` para as linhas não manuais, que deixa de ser alcançável, porque o `canGenerateReceipt()` só aceita a linha manual. O PHPDoc de `store()` (linhas 16-20) é ajustado, e o `use App\Enums\CostItemTypeEnum` sai se ficar sem uso.
  * **Por quê:** fim do recibo por serviço, sem código morto.

- [x] 19. `app/Http/Requests/StoreQuoteRequest.php`, `app/Http/Requests/UpdateQuoteRequest.php` e `app/Http/Requests/AttachFeeEstimateRequest.php` (alterar)

  * **Mudança:**
    * o `StoreQuoteRequest` ganha `serviceRule(): Exists`, que devolve `Rule::exists('services', 'id')->where('status', true)->withoutTrashed()`, e usa essa regra em `services.*.id`;
    * o `UpdateQuoteRequest` sobrescreve `serviceRule()`, no modelo do `bankRule()`, para aceitar também os `service_id` já gravados no `quote_service` do orçamento da rota: `Rule::exists('services', 'id')->where(fn ($query) => $query->where(fn ($query) => $query->where('status', true)->whereNull('deleted_at'))->orWhereIn('id', $currentIds))`;
    * o `AttachFeeEstimateRequest` usa `Rule::exists('services', 'id')->where('status', true)->withoutTrashed()`;
    * a mensagem continua na chave `services.*.id.exists` e passa a ser "Serviço inválido ou inativo." (P-11).

    As consultas rodam no contexto do tenant inicializado pelo HTTP (P-01). Fica na fase 2 porque a regra atual consulta `billable_services`, que a fase 1 apaga.
  * **Por quê:** J1, J4 e o bloqueio de J3 no "Vincular à proposta".

- [x] 20. `tests/Feature/QuoteFlowTest.php` (alterar)

  * **Mudança:** troca `BillableService::factory()` por `Service::factory()` (com `sell_value`). Para os casos de request, cria um helper com nome único, `quoteRequestErrors(string $class, array $data, ?int $routeId = null): array`, no modelo do `catalogRequestErrors()` (`CatalogRequestTest.php:26`). O helper de lá não é reaproveitado, porque só existe quando aquele arquivo é carregado. Casos novos:
    * J1: o valor padrão é o `sell_value`, e o valor negociado é gravado em `quote_service`;
    * J1: mudar o `sell_value` depois não altera o `amount` do orçamento;
    * J2: a linha `service` da proposta não permite recibo (`canGenerateReceipt()` falso);
    * J3: a conversão com serviço inativo e com serviço excluído lança `QuoteHasUnavailableServicesException` e não grava a proposta, nem as linhas de custo, nem o `proposal_id` na estimativa;
    * J4: editar com um serviço indisponível e valor vazio mantém o `amount` gravado;
    * o `StoreQuoteRequest` recusa um serviço inativo e um excluído, com a mensagem "Serviço inválido ou inativo.". Isso confirma que a regra do request e o `scopeAvailable()` concordam;
    * J4: o `UpdateQuoteRequest` aceita o serviço indisponível que já estava no orçamento e recusa um serviço indisponível novo.

- [x] 21. `tests/Feature/FeeCalculatorTest.php` (alterar)

  * **Mudança:** o caso da linha 200 passa a montar um `Service` e confere que a linha `SERVICE` do `CostItemsBuilder` não tem `generates_receipt`. Caso novo: o `AttachFeeEstimateRequest` recusa um serviço indisponível.

- [x] 22. `tests/Feature/ProposalCostItemServiceTest.php` (alterar)

  * **Mudança:** casos novos:
    * `ReceiptService::store` recusa uma linha `service` com `ReceiptNotAllowedException`;
    * um recibo já emitido para uma linha `service` continua listado: o recibo é criado direto com `$proposal->receipts()->create([...])`, com o `proposal_cost_item_id` da linha `service`, e conferido em `$proposal->receipts`.

- [x] 23. `tests/Feature/ServiceCatalogServiceTest.php` (criar)

  * **Casos:**
    * `options()` devolve só os disponíveis, ordenados por nome, com `is_available = true`;
    * `options()` com `$includeIds` inclui o serviço inativo e o excluído já escolhidos, com `is_available = false`, sem repetir. É o que a tela de edição recebe na prop `services`;
    * `resolveSelection()` usa `sell_value` como valor padrão, descarta ID inexistente e remove repetidos;
    * `resolveSelection()` com `$currentAmounts` usa o valor gravado para o serviço indisponível.

**Ponto de checagem da fase 2:** os testes da fase 1 mais `QuoteFlowTest.php`, `FeeCalculatorTest.php`, `ProposalCostItemServiceTest.php` e `ServiceCatalogServiceTest.php`.

### Fase 3: controllers e rotas

- [x] 24. `app/Http/Controllers/TenantQuoteController.php` (alterar)

  * **Mudança:** injeta `ServiceCatalogService` no lugar do `BillableServiceService`. O método privado `formOptions()` (linha 119) passa a ser `formOptions(?int $currentBankId = null, array $serviceIds = [])`, e só a chave `services` muda: `options(tenant(), $serviceIds)`. O `create` chama sem IDs; o `edit` passa `$quote->services->pluck('id')->all()`. O `->map->only([...])` sai da prop `services`, porque `options()` já devolve arrays no formato do contrato.
  * **Por quê:** contrato do frontend (J1, J4).

- [x] 25. `app/Http/Controllers/TenantProposalFeeEstimateController.php` (alterar)

  * **Mudança:** injeta `ServiceCatalogService`; `services` passa a ser `options(tenant())`, sem `->map->only([...])`.
  * **Por quê:** "Vincular à proposta" com o catálogo único.

- [x] 26. `app/Http/Controllers/TenantConvertQuoteToProposalController.php` (alterar)

  * **Mudança:** captura `QuoteHasUnavailableServicesException` como já captura `QuoteNotOpenException` (linha 28): `back()` com flash `warning` e a mensagem da exceção.
  * **Por quê:** J3.

- [x] 27. `routes/tenant.php` (alterar)

  * **Mudança:** remove as sete rotas `tenant.documents.billable-services.*` (linhas 422-428) e o `use` do controller.
  * **Por quê:** remoção do cadastro.

  O projeto não testa controllers por HTTP. A prop `services` da edição é coberta pelo caso de `options()` com `$includeIds` (item 23), que é o que o controller chama.

**Ponto de checagem da fase 3:** os testes da fase 2 mais `DocumentsRoutesTest.php` (sem mudança esperada: ele percorre as rotas que existem).

### Fase 4: frontend (pela `frontend-senior`)

- [x] 28. `resources/js/types/documents/FeeCalculator.ts` (alterar)

  * **Mudança:** `BillableServiceOption` passa a se chamar `ServiceOption`, com `description: string | null` e `is_available: boolean`, e sem `generates_receipt`. O barrel `resources/js/types/index.ts` não muda, porque usa `export * from "./documents/FeeCalculator"`.
  * **Por quê:** contrato novo.

- [x] 29. `resources/js/types/documents/Catalog.ts` (alterar)

  * **Mudança:** remove a interface `BillableService`.
  * **Por quê:** remoção do cadastro.

- [x] 30. `resources/js/types/documents/Proposal.ts` (alterar)

  * **Mudança:** remove `generates_receipt` do tipo da linha de custo.
  * **Por quê:** a coluna sai.

- [x] 31. `resources/js/pages/tenant/documents/proposals/components/ReceiptsTab.vue` (alterar)

  * **Mudança:** a condição da linha 48 passa a ser `item.type === "manual" && !!item.cost_type?.receipt_type`. O comentário das linhas 42-45, que cita o recibo por serviço, é ajustado.
  * **Por quê:** fim do recibo por serviço. O botão some das linhas de serviço, e os recibos já emitidos continuam listados.

- [x] 32. `resources/js/pages/tenant/documents/fee-calculator/components/ServicePicker.vue` (alterar)

  * **Mudança:** usa `ServiceOption`. Segue as regras de J4:
    * um serviço com `is_available = false` aparece só enquanto estiver marcado, com o `Badge` "inativo", e some da lista se for desmarcado;
    * o `toggleAll(true)` marca os disponíveis e mantém os indisponíveis já marcados;
    * o `toggleAll(false)` limpa tudo;
    * a caixa "todos" fica marcada quando todos os disponíveis estão marcados.

    O valor do serviço indisponível continua sendo reenviado como está no formulário. O comentário "serviços cobráveis" da linha 11 é ajustado.
  * **Por quê:** J4, com os componentes que já existem (P-13).

- [x] 33. `resources/js/pages/tenant/documents/quotes/components/QuoteForm.vue`, `quotes/create/Create.vue`, `quotes/edit/Edit.vue` e `fee-calculator/attach/AttachToProposal.vue` (alterar)

  * **Mudança:** trocam `BillableServiceOption` por `ServiceOption` nas props.
  * **Por quê:** contrato novo.

- [x] 34. `resources/js/layouts/tenant-layout/TenantLayout.vue` (alterar)

  * **Mudança:** remove o objeto do item de menu "Serviços Cobráveis" (`documents.billable_services.view`, linhas 244-248).
  * **Por quê:** remoção do cadastro.

- [x] 35. `resources/js/pages/tenant/documents/billable-services/**` (apagar)

  * `create/Create.vue`, `edit/Edit.vue`, `list/List.vue`, `list/ActionDropdown.vue`, `list/columns.ts` e `components/BillableServiceForm.vue`.
  * **Por quê:** remoção do cadastro.

**Ponto de checagem da fase 4:** `vendor/bin/sail npm run type-check` e `vendor/bin/sail npm run build`.

### Fase 5: remoções e varredura

- [ ] 36. Remoções de backend (apagar)

  * `app/Models/BillableService.php`
  * `app/Services/BillableServiceService.php`
  * `app/Http/Controllers/TenantBillableServiceController.php`
  * `app/Http/Requests/StoreBillableServiceRequest.php`
  * `app/Http/Requests/UpdateBillableServiceRequest.php`
  * `database/factories/BillableServiceFactory.php`
  * **Por quê:** a meta "nenhuma classe de aplicação com `billable` sobra". As migrations antigas ficam (P-06).

- [ ] 37. `tests/Feature/CatalogServiceTest.php` (alterar)

  * **Mudança:** remove os `use` de `BillableService` e de `BillableServiceService` (linhas 5 e 12) e a entrada "serviços cobráveis" do dataset de catálogos (linhas 47-52). Os outros catálogos ficam iguais.
  * **Por quê:** a classe deixa de existir. Os casos saem junto com o código que testavam.

- [ ] 38. `tests/Feature/CatalogRequestTest.php` (alterar)

  * **Mudança:** remove o `use` de `StoreBillableServiceRequest` (linha 4) e o teste inteiro "o valor do serviço é aceito só em centavos inteiros" (linhas 112-117). Esse teste só valida o `StoreBillableServiceRequest`. A regra de centavos do `StoreServiceRequest` já é coberta pelo `MoneyColumnsTest`. Apagar o teste foi aprovado pelo autor na revisão r2 (convenções §11). Os outros catálogos ficam iguais.
  * **Por quê:** a classe deixa de existir.

**Ponto de checagem da fase 5:** a varredura e os testes afetados da seção Verificação.

### Documentação (na conclusão, §15.8)

- [ ] 39. `docs/arquitetura/database_dictionary.md`, `docs/arquitetura/system_routes.md`, `docs/arquitetura/project_overview.md`, `docs/prd/00-visao-geral.md`, `docs/prd/01-cadastros.md`, `docs/prd/02-propostas.md`, `docs/prd/03-calculadora-emolumentos.md` e `docs/modulos/cadastros/catalogo.md` (alterar)

  * **Mudança:** tirar `billable_services` e os dois pivôs, as rotas `/documents/billable-services/*`, os "serviços cobráveis" dos cadastros auxiliares (`project_overview.md:71`) e o recibo por serviço. Incluir `quote_service` e a dependência Documentações → Serviços. Em `catalogo.md`, que não cita serviços cobráveis, a mudança é só acrescentar que o catálogo de Serviços é usado pelo orçamento.
  * **Por quê:** os documentos descritivos acompanham o código (D-01). A mudança é feita no commit `specs/001-servicos-unificados: Concluída` (formato de commit de status das convenções §15), depois do `egm-drift-report`, a conferência do documento contra o código feita na conclusão. Esse commit é o pedido explícito da D-02 para esta feature.

### Verificação

- [ ] **Antes do deploy:** em cada ambiente com tenants reais, contar as linhas de `billable_services`, `quote_billable_service` e `proposal_billable_service` em cada banco de tenant, com uma consulta só de leitura por `tenants:run` ou pela ferramenta de consulta do Boost. Se algum tenant tiver linhas, o deploy para e a decisão 12 do brief volta para o autor.
- [ ] **Formatação:** `vendor/bin/sail bin pint --dirty --format agent`.
- [ ] **Testes afetados:** `vendor/bin/sail artisan test --compact tests/Feature/ServicesUnificationTest.php tests/Feature/ServiceCatalogServiceTest.php tests/Feature/QuoteFlowTest.php tests/Feature/FeeCalculatorTest.php tests/Feature/ProposalCostItemServiceTest.php tests/Feature/CatalogServiceTest.php tests/Feature/CatalogRequestTest.php tests/Feature/DocumentsRoutesTest.php tests/Feature/CrmPermissionsTest.php tests/Feature/TenantPermissionServiceTest.php tests/Feature/MoneyColumnsTest.php tests/Feature/UniqueKeysTest.php`.
- [ ] **Frontend:** `vendor/bin/sail npm run type-check` e `vendor/bin/sail npm run build`.
- [ ] **Varredura:** `grep -rni "billable" app routes resources/js database/factories` deve sair vazio. A ausência das tabelas e das permissões é conferida pelo `ServicesUnificationTest`. Testes e migrations ficam fora da varredura: os testes citam os nomes antigos para afirmar que eles não existem, e as migrations são histórico (P-06).
- [ ] **Visual (P-13):** orçamento novo, edição com serviço inativo (selo "inativo"), "Selecionar todos" e "desmarcar todos" com serviço inativo marcado, e aba Recibos da proposta, nos modos claro e escuro.
- [ ] **Suíte completa:** antes de integrar na `main` (P-09).
