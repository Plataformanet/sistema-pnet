# Relatório de revisão Goldfish, rodada 2 (reauditoria depois das correções)

**Alvo:** `specs/001-servicos-unificados/design.md` (linhas 318-596, "Plano de implementação detalhado" até o fim). As linhas 1-317 foram lidas só como o contrato que o plano implementa.

**Contexto entregue aos revisores:**
- `specs/constitution.md`;
- `docs/convencoes_de_desenvolvimento.md`;
- `specs/violacoes-conhecidas.md`;
- o código em `/home/eduar/projects/sistema-pnet`.

**Riscos já aceitos pelo autor (não reabertos):**
- perda de dados no rollback;
- remoção em uma versão só;
- `CatalogServiceTest` e `CatalogRequestTest` falhando entre as fases 1 e 5.

## Status dos revisores

| Revisor | Status |
| --- | --- |
| `egm-implementation-readiness` | completed |
| `egm-codebase-details` | completed |

## Resumo

| Severidade | Quantidade |
| --- | --- |
| 🔴 Blocker | 0 |
| 🟡 Major | 8 |
| 🟢 Nit | 14 |

**Veredito:** o plano está perto de executável e corrigiu a maior parte da rodada 1. Os dois revisores confirmaram no código os caminhos, as rotas, os slugs, as linhas citadas, os schemas das migrations, os scripts npm e os arquivos de `docs/`.

Ficam 8 Major de três tipos:
- um ponto de checagem que não passa;
- a montagem dos testes da migration;
- regras da migration central que divergem do código ou do próprio contrato.

**Sobre a severidade:** o `codebase-details` classificou o `codebase-details-r2-1` como Blocker, e o `implementation-readiness` o classificou como Nit. Este relatório o consolida como Major. É um caso de borda nos dados, com correção simples no texto, mas contradiz a Meta da linha 54.

---

## 🟡 Major

### implementation-readiness-r2-1: o ponto de checagem da fase 2 não passa, e a linha 322 não lista tudo o que quebra
* **Lente:** `implementation-readiness` e `codebase-details`, que acharam o mesmo problema.
* **Linhas:** 322, 464, 468-477.
* **Descrição:** a fase 1 apaga `billable_services`. Porém `StoreQuoteRequest.php:42` continua com `Rule::exists('billable_services', 'id')` até a fase 3 (item 22). O teste em `tests/Feature/QuoteFlowTest.php:148-163` roda essa validação e recebe uma `QueryException` (tabela inexistente), mas só captura `ValidationException`. Esse arquivo está no ponto de checagem da fase 2 (linha 464).

  A linha 322 também está incompleta. Entre as fases 1 e 2, `ProposalCostItemService.php:45` ainda grava `generates_receipt`, uma coluna que a fase 1 removeu. Por isso o `ProposalCostItemServiceTest` e os demais testes que criam lançamento manual também quebram.
* **Recomendação:** escolher uma das saídas:
  - levar para a fase 2 a troca das regras `services.*.id` do `StoreQuoteRequest` e do `AttachFeeEstimateRequest`;
  - ou tirar o `QuoteFlowTest.php` do ponto de checagem da fase 2.

  Em qualquer caso, reescrever a linha 322 com a lista do que falha em cada intervalo entre fases.

### implementation-readiness-r2-2: a montagem do `ServicesUnificationTest` não funciona para a migration central, e faltam as fixtures
* **Lente:** `implementation-readiness` e `codebase-details`.
* **Linhas:** 366-376.
* **Descrição:**
  1. **Contexto da migration central.** O `sharedTenant()` deixa a tenancy inicializada (`tests/Support/TenantRegistry.php:72-80`). Rodar o `up()` da migration central "como em `CrmPermissionsTest`" ou dentro de `$tenant->run()` faz o `DB::table('modules')` e o `DB::table('plan_modules')` consultarem o banco do tenant. O `CrmPermissionsTest` nunca roda uma migration central: só lê o banco central com `DB::connection($this->central)`.
  2. **Fixtures de J5.** No banco de testes, o plano 1 tem todos os módulos core, e os planos 2 e 3 não têm nenhuma linha. O texto não diz como criar:
     - um plano com `documents` e sem `services`;
     - uma linha excluída;
     - um add-on;
     - os tenants em cada estado.
  3. **Os casos de permissão passam sem testar nada.**
     - O tenant compartilhado não tem plano nem linhas em `tenant_modules`, então o `forTenant()` devolve `[]`.
     - Ele já tem todas as `services.*` (`TenantRegistry.php:59-65`).
     - Ele nunca terá as `documents.billable_services.*`, porque a migration central nova roda antes do provisionamento (`tests/TestCase.php:29`).
* **Recomendação:** dizer como a migration central roda fora do contexto do tenant (`tenancy()->end()`, `tenancy()->central(...)` ou um teste sem `sharedTenant()` que use `makeTenant()`). Listar a fixture de cada caso, como em `CrmPermissionsTest.php:57-84`:
  - apagar as `services.*` do tenant;
  - criar as quatro permissões `billable` e ligá-las a um cargo;
  - inserir linhas em `tenant_modules` pela conexão central;
  - criar planos e linhas em `plan_modules` e usar `makeTenant(['plan_id' => ...])`.

### implementation-readiness-r2-3: com Serviços como add-on, o plano não cria mais tenant novo
* **Lente:** `implementation-readiness` e `codebase-details`. A rodada 1 já tinha apontado este caso, e ele continua sem tratamento.
* **Linhas:** 333 (passo 4); vem da linha 169.
* **Descrição:** depois da migration, `documents.requires_modules` contém o ID de `services`. O `TenantService::resolveActivatableModules` (`app/Services/TenantService.php:87-101`) compara as dependências só com o `Plan::includedModules()`, que filtra `is_included = true` (`app/Models/Plan.php:53-56`). Num plano com `services` como add-on, criar um tenant lança "Requer módulos: Serviços". O passo 5 cobre só os tenants que já existem.
* **Recomendação:** promover a linha para `is_included = true` com `additional_price = 0`, ou registrar o caso na tabela de Riscos, citando o `resolveActivatableModules()`.

### implementation-readiness-r2-4: `ServicePicker.vue`: o "Selecionar todos" com serviço indisponível marcado não está definido
* **Lente:** `implementation-readiness`, que o classificou como Major. O `codebase-details` levantou o mesmo ponto como Nit.
* **Linha:** 533 (contrato na linha 100, J4).
* **Descrição:** "marca só os disponíveis" não diz se o indisponível que já estava marcado continua no `modelValue`. Hoje o `toggleAll` refaz a seleção a partir de `props.services` (`ServicePicker.vue:39-41`).
  - Se o implementador trocar por "só os disponíveis", o indisponível sai da seleção sem ser desmarcado, e o orçamento o perde ao salvar. Isso contradiz J4.
  - O `toggleAll(false)` emite `[]` e também tira o indisponível.
  - A regra do estado marcado (`modelValue.length === services.length`) também fica sem definição.
* **Recomendação:** escrever as três regras:
  - `toggleAll(true)` = disponíveis + indisponíveis já marcados;
  - `toggleAll(false)` = limpa tudo, inclusive os indisponíveis, e isso é aceito;
  - estado marcado = todos os disponíveis estão marcados.

### codebase-details-r2-1: o critério de "documents ativo" não é o do `Tenant::activeModules()`
* **Lente:** `codebase-details`, que o classificou como Blocker. O `implementation-readiness` o classificou como Nit.
* **Linhas:** 334, em conflito com as linhas 144 e 170.
* **Descrição:** a linha 170 manda usar "o critério de `Tenant::activeModules()`". A linha 334 detalha esse critério com `deleted_at` nulo, e a linha 144 afirma que o `activeModules()` ignora o que tem soft delete.

  No código, `Tenant::modules()` é um `belongsToMany` sem filtro de `tenant_modules.deleted_at`, e o `activeModules()` filtra só `is_active` e `expires_at` (`app/Models/Tenant.php:61-79`, conferido). O `hasModule()` e o `TenantPermissionService::forTenant()` usam o mesmo critério.

  Efeito: um tenant com a linha de `documents` em soft delete, mas com `is_active = true`, mantém o acesso a Documentações e não ganha Serviços. Isso contraria a Meta da linha 54. O mesmo vale para o `Plan::includedModules()`, que não filtra `plan_modules.deleted_at`.
* **Recomendação:**
  - na linha 334, reproduzir o critério real (`is_active = true` e `expires_at` nulo ou futuro, sem `deleted_at`);
  - corrigir a frase da linha 144;
  - incluir esse caso no dataset do item 6.

### codebase-details-r2-2: trocar `exists` por `Rule::in` perde a mensagem em pt-BR e foge do padrão `bankRule()`
* **Lente:** `codebase-details`. O `implementation-readiness` registrou a parte da mensagem como Nit.
* **Linhas:** 471-474.
* **Descrição:** as mensagens estão na chave `services.*.id.exists` (`StoreQuoteRequest.php:63` e `AttachFeeEstimateRequest.php:34`). Com `Rule::in`, a regra que falha passa a ser `in`. Se o implementador só trocar o texto, como pede a linha 474, aparece a mensagem padrão do framework (P-11).

  Há também um conflito: a linha 472 manda seguir "o modelo do `bankRule()`", mas esse método devolve um `Exists`, não um `In` (`StoreQuoteRequest.php:69-72` e `UpdateQuoteRequest.php:14-21`).
* **Recomendação:** usar `Rule::exists('services', 'id')->where('status', true)->withoutTrashed()`. No `UpdateQuoteRequest`, aceitar também os IDs já gravados, como faz o `bankRule()`. Assim a chave `.exists` se mantém. Se o autor ficar com `Rule::in`, a linha 474 precisa citar a chave `services.*.id.in`.

### codebase-details-r2-3: o passo 5 sobrescreve linhas ativas de `services` e não trata linhas repetidas
* **Lente:** `codebase-details`. O `implementation-readiness` registrou a divergência como Nit.
* **Linhas:** 334, em conflito com a linha 172.
* **Descrição:**
  - **Linhas ativas.** A linha 172 manda reativar só a linha "inativa, vencida ou excluída". Já a linha 334 manda atualizar "a que existe", sem filtro. Um add-on de Serviços ativo com `expires_at` futuro passaria a valer para sempre.
  - **Linhas repetidas.** `tenant_modules` não tem `unique(tenant_id, module_id)` (`database/migrations/central/2026_03_06_173600_create_tenant_modules_table.php:14-23`). Por isso "a que existe" é ambíguo.
* **Recomendação:**
  - atualizar só quando nenhuma linha de `services` do tenant está ativa pelo critério do `activeModules()`;
  - definir qual linha é reativada (por exemplo, a de maior `id`);
  - incluir no dataset o caso "linha ativa com validade futura não muda".

### codebase-details-r2-4: o item 38 trata como dois casos o que é um teste só no `CatalogRequestTest`
* **Lente:** `codebase-details` e `implementation-readiness`.
* **Linhas:** 570-573.
* **Descrição:** as linhas 115-116 de `tests/Feature/CatalogRequestTest.php` são duas asserções do mesmo teste, `'o valor do serviço é aceito só em centavos inteiros'` (linhas 112-117). Apagar só essas duas linhas deixa um teste sem asserção e um `$payload` sem uso.

  O correto é apagar o teste inteiro. Isso contradiz a frase "Nenhum outro teste é apagado", e a remoção de teste exige aprovação (convenções §11).
* **Recomendação:** dizer que o teste das linhas 112-117 sai inteiro e registrar o aceite do usuário.

---

## 🟢 Nit

### implementation-readiness-r2-5: valores da linha inserida no passo 4
* **Linha:** 333.
* **Descrição:** o passo 4 não diz os valores da linha de plano inserida (`is_included = true`, `additional_price = 0`, timestamps). Eles só aparecem para a linha restaurada.
* **Recomendação:** escrever os valores também para a inserção.

### implementation-readiness-r2-6: o `down()` não é idempotente, e o `json_decode` de nulo não está tratado
* **Lentes:** as duas.
* **Linhas:** 332 e 336.
* **Descrição:** `permissions.name` é único (`2026_10_28_100001_make_permissions_name_unique.php`). Por isso o `down()` precisa inserir só as permissões que faltam, como faz o `down()` de `2026_10_28_100002_seed_crm_module_and_permissions.php:108-130`. Além disso, o `json_decode` de um `requires_modules` nulo deve virar `[]`.
* **Recomendação:** escrever as duas regras no item 1.

### codebase-details-r2-5: `forTenant` não é função global
* **Linha:** 353.
* **Descrição:** `apply(forTenant(tenant()))` chama uma função que não existe.
* **Recomendação:** usar o padrão `$service->apply($service->forTenant(tenant()))`, como em `database/migrations/tenant/2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php:46-47`.

### implementation-readiness-r2-7: faixas de linha incompletas
* **Lentes:** as duas.
* **Linhas:** 393, 543 e 567.
* **Descrição:**
  - `Proposal::billableServices()` ocupa as linhas 211-214, e não só a 213.
  - O item de menu é o objeto das linhas 244-248 de `TenantLayout.vue`. Apagar só as linhas 245-247 deixa `{}` sobrando.
  - A entrada do dataset em `CatalogServiceTest.php` vai da linha 47 à 52.
* **Recomendação:** corrigir as faixas.

### codebase-details-r2-6: o item 13 cita um PHPDoc que não existe
* **Linha:** 415.
* **Descrição:** `ConvertQuoteToProposalAction` não tem PHPDoc de `$selection`. O que falta é o `@throws QuoteHasUnavailableServicesException` no PHPDoc do `handle()` (linhas 29-31).
* **Recomendação:** trocar a instrução pelo `@throws`.

### codebase-details-r2-7: espelho errado para a exceção
* **Linha:** 410.
* **Descrição:** `QuoteNotOpenException` não tem mensagem padrão.
* **Recomendação:** usar como espelho a `ProposalAlreadyHasFeeEstimateException.php:9-12`.

### implementation-readiness-r2-8: assinatura de `formOptions()`
* **Lentes:** as duas.
* **Linha:** 481.
* **Descrição:** o método privado `formOptions(?int $currentBankId = null)` é usado pelo `create` e pelo `edit` (`TenantQuoteController.php:45, 79, 119-126`). O plano não diz que ele ganha um parâmetro com os IDs dos serviços.
* **Recomendação:** dar a assinatura nova, por exemplo `formOptions(?int $currentBankId = null, array $serviceIds = [])`.

### codebase-details-r2-8: ler os serviços antes do `sync()` no `UpdateQuoteAction`
* **Linha:** 425.
* **Descrição:** o `UpdateQuoteAction` carrega só `feeEstimate` (linha 31). O `$quote->services->pluck(...)` precisa ser lido antes do `sync()`.
* **Recomendação:** deixar isso explícito no item 15.

### implementation-readiness-r2-9: comentários e imports desatualizados que o plano não cita
* **Lentes:** as duas.
* **Linhas:** 398 e 440 (itens 10, 14, 18, 31 e 32).
* **Descrição:** ficam sem atualizar:
  - o docblock de `ProposalCostItem::canGenerateReceipt` (linhas 65-68);
  - o PHPDoc de `ReceiptService::store` (linhas 16-20);
  - o `use App\Enums\CostItemTypeEnum` do `ReceiptService`, que fica sem uso;
  - o docblock de `AttachFeeEstimateToProposalAction` (linha 17);
  - o comentário de `ReceiptsTab.vue` (linhas 42-45);
  - o comentário "serviços cobráveis" de `ServicePicker.vue:11`.
* **Recomendação:** listar esses pontos nos itens correspondentes.

### codebase-details-r2-9: o barrel de tipos não muda
* **Linha:** 513.
* **Descrição:** `resources/js/types/index.ts:34` usa `export * from "./documents/FeeCalculator"`. Não há exportação a mudar.
* **Recomendação:** simplificar o item 28.

### implementation-readiness-r2-10: arquivo dos testes do `ServiceCatalogService` e fixture do recibo
* **Lentes:** as duas.
* **Linhas:** 459-462.
* **Descrição:**
  - Pelas convenções §11 (`<Recurso>ServiceTest`), os casos de `options()` e `resolveSelection()` ficam num `ServiceCatalogServiceTest.php` novo, não no `ProposalCostItemServiceTest`.
  - O caso "recibo já emitido para linha `service` continua listado" não diz como criar o recibo (o `store` agora recusa) nem onde conferir a listagem.
* **Recomendação:** mover os casos para o arquivo novo e descrever a fixture do recibo.

### implementation-readiness-r2-11: helper de validação
* **Linhas:** 499-505.
* **Descrição:** os casos precisam de um helper com o `id` da rota, como o `catalogRequestErrors(..., ?int $routeId)` de `CatalogRequestTest.php:26`. As funções do Pest são globais, então um helper novo com nome repetido dá erro fatal.
* **Recomendação:** dizer qual helper usar ou o nome do helper novo.

### codebase-details-r2-10: a não-meta "Busca no seletor" contradiz o código
* **Linha:** 66, fora da faixa, mas incoerente com o item 32.
* **Descrição:** o `ServicePicker.vue` já tem busca (linhas 24-31 e 51).
* **Recomendação:** ajustar a não-meta para não dar a entender que a busca ainda não existe.

### codebase-details-r2-11: a mudança em `catalogo.md` é só um acréscimo
* **Linha:** 579.
* **Descrição:** `docs/modulos/cadastros/catalogo.md` não cita serviços cobráveis nem recibo.
* **Recomendação:** dizer que a mudança é só acrescentar que o catálogo de Serviços é usado pelo orçamento.
