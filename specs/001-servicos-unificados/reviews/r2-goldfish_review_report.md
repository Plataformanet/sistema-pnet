# Relatório anotado da revisão Goldfish (rodada 2, reauditoria)

**Status:** resolved (2026-12-07). Auto accept do autor: as 18 correções foram aplicadas ao `design.md`, com a opção (a) em R2-1 e a remoção do teste aprovada em R2-9. N-3 foi recusado (Riscos fica como H3).

**Alvo:** `specs/001-servicos-unificados/design.md` (arquivo inteiro)
**Achados de entrada:** [r2-critic_report.md](r2-critic_report.md) (linhas 1-317) e [r2-implementation_readiness_report.md](r2-implementation_readiness_report.md) (linhas 318-596). No total: 12 Major e 25 Nit, que se agrupam em 9 Major e 9 grupos de Nit.
**Classificação:** 18 PROPOSE FIX · 0 CONTEST · 0 ESCALATE · 1 DECLINE parcial (structural-r2-2). Dois itens dependem de você: R2-1 (escolha de produto) e R2-9 (apagar um teste exige aprovação, convenções §11).

Conferi no código os fatos que as correções usam:

- `TenantService::store()` → `resolveActivatableModules()` (`app/Services/TenantService.php:87-101`) compara `requires_modules` só com `Plan::includedModules` (`is_included = true`). O `canActivateModule()` não tem chamador.
- `Tenant::activeModules()` (`app/Models/Tenant.php:71-79`) filtra só `is_active` e `expires_at`, e não filtra `tenant_modules.deleted_at`.
- `tenant_modules` não tem `unique(tenant_id, module_id)`.
- `UpdateQuoteRequest::bankRule()` devolve `Exists` com `orWhere('id', $current)`. A mensagem do request fica na chave `services.*.id.exists`.
- O `Tenancy` do stancl tem `central(callable)` (`vendor/stancl/tenancy/src/Tenancy.php:113`). O `tests/Pest.php:103` tem `makeTenant()`, que cria só a linha central.

Rodada não limpa: há Majors abertos. É a única reauditoria do estágio (egm-review, limite de 1). Depois desta rodada, o que sobrar fica registrado como aceite.

---

## Major

### [R2-1] Plano com Serviços como add-on deixa de criar tenant novo (design-r2-1, implementation-readiness-r2-3) — escolha do autor
* **Escopo:** módulos, planos e tenants (146); banco central, passo 4 (166-169); item 1.
* **Sugestão:** PROPOSE FIX, com escolha.
* **Justificativa:** depois da migration, um plano com Documentações incluído e Serviços como add-on lança "Requer módulos: Serviços" no cadastro. A linha 146 também está errada: o código confere a dependência na criação do tenant, não na ativação.
* **Edição proposta:**
  * **Linha 146:** "O `TenantService::store()` confere essa dependência quando cria o tenant (`resolveActivatableModules()`): todo módulo exigido por um módulo incluído no plano também precisa estar incluído (`is_included = true`). Hoje nenhum caminho do sistema ativa ou desativa um módulo avulso (`canActivateModule()` não tem chamador)."
  * **Passo 4, a escolher:**
    * **(a) Promover.** Quando Documentações é incluído no plano, a linha de Serviços como add-on passa a incluída, com `is_included = true` e `additional_price = 0`. Quando Documentações é add-on, Serviços entra como add-on com `additional_price = 0`, se ainda não houver linha. Assim, quem não compra Documentações não ganha Serviços. Isso combina com "sem custo adicional", na linha 45.
    * **(b) Bloquear.** A migration não muda add-ons: registra o plano em warning e deixa o caso para o Administrador central. Entra um risco: "plano com Serviços add-on não cria tenant até o ajuste manual".
  * **Teste:** o caso "plano com Serviços add-on: depois da migration, o `resolveActivatableModules()` aceita o plano", em (a), ou "continua recusando", em (b).

### [R2-2] Critério de "ativo" diverge do código, e há linhas repetidas (design-r2-2, codebase-details-r2-1, codebase-details-r2-3)
* **Escopo:** 144, 166, 170-172, item 1 passos 4 e 5 (333-334), item 6.
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:**
  * **Linha 144:** "considera ativo o módulo com `is_active = true` e `expires_at` nulo ou futuro. O soft delete da linha **não** é filtrado (`belongsToMany` não aplica `deleted_at` no pivô), e o mesmo vale para `Plan::includedModules()`."
  * **Passos 4 e 5:** usar o critério do código, sem `deleted_at`. Documentações ativo no tenant é `is_active = true` e `expires_at` nulo ou futuro. No plano, Documentações vale como presente quando existe a linha, com ou sem soft delete.
  * **Passo 5:** só mexe no tenant quando **nenhuma** linha de `services` dele está ativa por esse critério. Sem linha, insere uma. Com linhas, reativa a de maior `id`, com `is_active = true`, `expires_at = null` e `deleted_at = null`. Uma linha ativa com validade futura não muda.
  * **Dataset do item 6:** entram "tenant com `services` ativo e validade futura (não muda)", "tenant com duas linhas de `services` inativas (só a de maior `id` reativa)" e "tenant com a linha de `documents` em soft delete e ativa (ganha Serviços)".

### [R2-3] O deploy não reinicia os workers nem renova os caches, e o rollback não tem passos (design-r2-3)
* **Escopo:** seção Deploy (305-316).
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:** o deploy passa a ser `artisan down` → publicar o código → `migrate` → `tenants:migrate` → `artisan optimize:clear` (e `artisan optimize`, se o ambiente usa caches) → `queue:restart` → `artisan up`. O rollback, em passos: `artisan down` → voltar o código → `tenants:rollback` (só as duas migrations de tenant) → `migrate:rollback` (só a central) → `tenants:sync-permissions` → `optimize:clear` → `queue:restart` → `artisan up`.

### [R2-4] Uma falha parcial do `tenants:migrate` não tem como rodar de novo (design-r2-4)
* **Escopo:** banco do tenant: estrutura (150-155); Deploy; item 2.
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:**
  * a migration estrutural pode rodar de novo: cria `quote_service` só se `! Schema::hasTable`, apaga com `dropIfExists` e remove a coluna só se `Schema::hasColumn`;
  * o Deploy diz que o `artisan up` só roda depois de o `tenants:migrate` terminar sem erro em todos os tenants. Se falhar, corrige e roda de novo, ainda em manutenção;
  * o tenant com provisionamento pendente ou com falha é migrado pelo próprio provisionamento, já com o código novo.

### [R2-5] O ponto de checagem da fase 2 não passa (implementation-readiness-r2-1)
* **Escopo:** 322; fases 1 a 3 (itens 17 e 22).
* **Sugestão:** PROPOSE FIX.
* **Justificativa:** o `StoreQuoteRequest` continua com `exists` em `billable_services` até a fase 3, e o `QuoteFlowTest` roda essa validação. O `ProposalCostItemService` grava a coluna removida até a fase 2.
* **Edição proposta:**
  * as regras de serviço dos três requests (item 22) vão para a fase 2, e a fase 3 fica com controllers, rotas e os casos de prop e request;
  * o item 17 (`ProposalCostItemService`) vai para a fase 1;
  * a nota da linha 322 passa a listar o que fica quebrado entre as fases: `CatalogServiceTest` e `CatalogRequestTest` até a fase 5. Fica dito que só os testes do ponto de checagem de cada fase precisam passar.

### [R2-6] A montagem do `ServicesUnificationTest` não funciona (implementation-readiness-r2-2)
* **Escopo:** item 6 (366-376).
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:** o item 6 passa a descrever a montagem em três partes.
  * **Migration central:** roda fora do contexto do tenant, com `tenancy()->central(fn () => (require $path)->up())`. As fixtures centrais usam `DB::connection(config('tenancy.database.central_connection'))`: planos novos com linhas em `plan_modules` para cada caso, e tenants criados com `makeTenant(['plan_id' => ...])`, que gera só a linha central, mais as linhas em `tenant_modules`.
  * **Migration de tenant:** usa o `sharedTenant()`, como em `CrmPermissionsTest.php:57-84`.
    - Antes: apagar as `services.*` do tenant, criar as quatro `documents.billable_services.*` e ligá-las ao Analista, e inserir na conexão central as linhas de `documents` e `services` ativas para o tenant compartilhado, para que o `forTenant()` devolva `services.*`.
    - Depois: rodar a migration com `$tenant->run(...)` e conferir.
  * **Transação:** todo o teste roda dentro da transação do `sharedTenant()`, que é revertida.

### [R2-7] "Selecionar todos" com serviço indisponível já marcado (implementation-readiness-r2-4)
* **Escopo:** J4 (91-95), contrato (100), item 32.
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:** três regras em J4 e no item 32:
  * marcar todos = todos os disponíveis mais os indisponíveis que já estavam marcados;
  * desmarcar todos = limpa tudo, inclusive os indisponíveis, que somem da lista. Isso é aceito, porque é uma ação explícita do usuário;
  * a caixa "todos" aparece marcada quando todos os disponíveis estão marcados.

### [R2-8] `Rule::in` perde a mensagem em pt-BR e foge do `bankRule()` (codebase-details-r2-2)
* **Escopo:** backend, validação (194); item 22.
* **Sugestão:** PROPOSE FIX. Isso desfaz o meu ajuste da rodada 1: volta para `Exists`.
* **Edição proposta:**
  * **Store e Attach:** `serviceRule(): Exists` devolve `Rule::exists('services', 'id')->where('status', true)->withoutTrashed()`.
  * **Update:** sobrescreve, como o `bankRule()`: `Rule::exists('services', 'id')->where(fn ($q) => $q->where(fn ($q) => $q->where('status', true)->whereNull('deleted_at'))->orWhereIn('id', $currentIds))`.
  * A chave da mensagem continua `services.*.id.exists`, com "Serviço inválido ou inativo.".
  * A seção Disponibilidade diz que a regra do request repete as duas condições de `scopeAvailable()`, porque `Exists` não aceita um scope do Eloquent. Um teste no item 27 confirma que as duas regras concordam: o serviço inativo e o excluído são recusados.

### [R2-9] O item 38 apaga duas linhas de um teste que precisa sair inteiro (codebase-details-r2-4) — precisa de aprovação
* **Escopo:** item 38 (570-573).
* **Sugestão:** PROPOSE FIX, que depende da sua aprovação para apagar um teste (convenções §11).
* **Edição proposta:** "remove o `use` (linha 4) e o teste 'o valor do serviço é aceito só em centavos inteiros' inteiro (linhas 112-117). Esse teste só valida o `StoreBillableServiceRequest`, e a regra equivalente do `StoreServiceRequest` já é coberta pelo `MoneyColumnsTest`. Apagar o teste foi aprovado pelo autor na revisão r2." Sai a frase "Nenhum outro teste é apagado".

---

## Nit (agrupados)

### [N-1] Plano técnico, textos que divergem do plano (design-r2-5, design-r2-6, design-r2-7, design-r2-8)
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:**
  * **Linha 154:** citar também o `ProposalCostItemService::storeManual`, que grava `false`.
  * **Linha 193:** "mantém o tipo de retorno e ganha o parâmetro dos valores já gravados".
  * **Migration central:** o passo que apaga as permissões vem antes da checagem dos slugs e não depende dela.
  * **Desempenho:** "uma consulta na criação; na edição, uma consulta a mais para os serviços já escolhidos".

### [N-2] Estrutura (structural-r2-1, structural-r2-3, structural-r2-5, structural-r2-6)
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:**
  * Deploy passa a ser uma H3 do Plano técnico, antes de Riscos;
  * Jornadas críticas vem antes de Questões em aberto;
  * a legenda passa para "Vn";
  * "Alternativa H, abaixo".

### [N-3] Riscos como H2 (structural-r2-2)
* **Sugestão:** DECLINE. O próprio revisor diz que pode ficar como está: a derivação para `plan.md` e `spec.md` funciona, e Riscos fica junto do Plano técnico que o justifica.

### [N-4] Diagrama (structural-r2-4)
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:** alinhar as barras e, no lado ANTES, mostrar a conversão saindo do `Quote` para `proposal_billable_service` e para o `CostItemsBuilder`.

### [N-5] Repetições (structural-r2-7)
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:**
  * a Meta de permissões vira "Nenhuma rota muda de permissão (ver Permissões, P-07)", e os nomes ficam só na seção Permissões;
  * a não-meta do Analista remete a J5;
  * o rollback na tabela de Riscos remete à seção Deploy.

### [N-6] Migration central, detalhes (implementation-readiness-r2-5, implementation-readiness-r2-6, codebase-details-r2-5)
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:**
  * a linha inserida no passo 4 leva `is_included`, `additional_price` e timestamps;
  * o `down()` insere só as permissões que faltam, como em `2026_10_28_100002:108-130`;
  * `json_decode` de nulo vira `[]`;
  * a migration de tenant chama `$service->apply($service->forTenant(tenant()))`, como em `2026_10_28_100009:46-47`.

### [N-7] Referências de código (implementation-readiness-r2-7, codebase-details-r2-6, codebase-details-r2-7, implementation-readiness-r2-8, codebase-details-r2-8, codebase-details-r2-9)
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:**
  * faixas: `Proposal.php:211-214`, `TenantLayout.vue:244-248`, `CatalogServiceTest.php:47-52`;
  * item 13: `@throws QuoteHasUnavailableServicesException` no PHPDoc do `handle()`;
  * item 12: o espelho é a `ProposalAlreadyHasFeeEstimateException`;
  * item 23: `formOptions(?int $currentBankId = null, array $serviceIds = [])`;
  * item 15: ler `$quote->services` antes do `sync()`;
  * item 28: sem mudança no barrel, porque `index.ts` usa `export *`.

### [N-8] Comentários e imports desatualizados (implementation-readiness-r2-9)
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:** incluir nos itens 10, 14, 18, 31 e 32:
  * o docblock de `canGenerateReceipt` (65-68);
  * o PHPDoc de `ReceiptService::store` (16-20) e o `use CostItemTypeEnum` sem uso;
  * o docblock do `AttachFeeEstimateToProposalAction` (17);
  * o comentário de `ReceiptsTab.vue` (42-45);
  * o comentário de `ServicePicker.vue:11`.

### [N-9] Testes e documentação (implementation-readiness-r2-10, implementation-readiness-r2-11, codebase-details-r2-10, codebase-details-r2-11)
* **Sugestão:** PROPOSE FIX.
* **Edição proposta:**
  * os casos de `options()` e `resolveSelection()` vão para um `tests/Feature/ServiceCatalogServiceTest.php` novo;
  * o recibo já emitido de uma linha `service` é criado direto com `$proposal->receipts()->create([...])` e conferido em `$proposal->receipts`;
  * os casos de request usam um helper novo com nome único, `quoteRequestErrors(string $class, array $data, ?int $routeId = null)`, em `QuoteFlowTest.php`, no modelo do `catalogRequestErrors()` (`CatalogRequestTest.php:26`). O helper não é reaproveitado porque só existe quando aquele arquivo é carregado;
  * a não-meta passa a ser "mudar a busca que o seletor já tem";
  * em `catalogo.md`, a mudança é só um acréscimo.
