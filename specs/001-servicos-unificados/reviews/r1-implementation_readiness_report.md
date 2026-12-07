# Relatório de revisão Goldfish — Etapa 9 (Teste de prontidão para implementação)

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/001-servicos-unificados/design.md` (linhas 250–480, Plano Detalhado de Implementação)
**Modo:** REVIEW · **Padrão:** `implementation-readiness-standard.md` (prontidão e detalhes do código); padrão próprio da persona (estilo)

## Status dos revisores

| Revisor | Status |
| --- | --- |
| `egm-implementation-readiness` | completed |
| `egm-codebase-details` | completed |
| `egm-style` | completed |

## Resumo

- **Blocker:** 0
- **Major:** 11
- **Minor:** 21 (os achados de redação parecidos estão agrupados)

**Veredito:** precisa de revisão antes do `tasks.md`. O plano está perto de executável. Todos os arquivos citados existem. As linhas citadas em `routes/tenant.php:422-428`, `ProposalCostItemService.php:45`, `ReceiptsTab.vue:48`, `FeeCalculatorTest.php:200` e nas migrations `2026_10_01_*` conferem. Os slugs `documents` e `services` e os scripts `type-check` e `build` existem. Ainda assim, quem implementar teria de tomar decisões sozinho em vários pontos. Além disso, a verificação final (linha 474) não passa do jeito que está escrita.

Nota de triagem: o `egm-codebase-details` classificou a chave de flash (item 19) como Blocker. Rebaixei para Major. O próprio texto diz "como já captura `QuoteNotOpenException`", e isso aponta para o padrão certo. A correção é de uma palavra e não muda o design.

---

## Achados priorizados

### 1. Migration central: as condições para plano e tenant não cobrem soft delete, add-on, inativo e expirado — Severidade: Major
* **Lentes:** `egm-implementation-readiness`, `egm-codebase-details`, `egm-style`
* **Escopo:** linha 259 (passos 4 e 5); item 31 (linhas 431–438)
* **Discrepância:** os passos 4 e 5 decidem só pela existência de uma linha. No código, há casos que essa regra não trata:
  - `plan_modules` tem `softDeletes()` e `unique(['plan_id','module_id'])` (`2026_03_06_173546:20,23`). Se já existir uma linha `services` apagada por soft delete, o insert quebra com violação de unique.
  - Um plano com `services` como add-on (`is_included = false`) é pulado no passo 4. Depois que `requires_modules` for gravado, `Plan::includedModules()` e `TenantService::resolveActivatableModules` passam a recusar a criação de tenant nesse plano ("Requer módulos: Serviços").
  - Um tenant com linha `services` em `is_active = false`, com `expires_at` vencido ou apagada por soft delete (`2026_03_06_173600:18-21`) fica sem o módulo. Isso contradiz a J5 ("o módulo fica ativo no tenant").
  - "`documents` ativo" não está definido. O critério de execução é o de `Tenant::activeModules()` (`app/Models/Tenant.php:71-79`): `is_active = true` e `expires_at` nulo ou futuro.
* **Recomendação:**
  - Definir "`documents` ativo" com o mesmo critério de `activeModules()`.
  - Plano: se a linha `services` existir (inclusive apagada), atualizar para `is_included = true` e `deleted_at = null`. Se não existir, inserir.
  - Tenant: se a linha existir, atualizar para `is_active = true`, `expires_at = null` e `deleted_at = null`. Se não existir, inserir.
  - Dizer que o `down()` não desfaz essas atualizações, com o mesmo motivo da linha 134.
  - Acrescentar ao item 31 os casos de plano com add-on e de tenant com linha inativa.

### 2. Migration central: "sai sem fazer nada" vem depois de um passo que já apagou dados — Severidade: Major
* **Lente:** `egm-style`
* **Escopo:** linha 259
* **Discrepância:** o passo (1) apaga as `permissions`. Só no passo (2) aparece "Se algum faltar, sai sem fazer nada". O texto não deixa claro se o delete deve vir depois da checagem. Além disso, `up()` e `down()` estão num único parágrafo de cerca de 150 palavras, com numeração no meio do texto.
* **Recomendação:** quebrar em subitens "`up()`: 1–5" e "`down()`". Escrever "Se algum dos dois faltar, encerra sem executar os passos 3 a 5". Se a intenção for não apagar nada nesse caso, mover o passo 1 para depois da checagem.

### 3. O `grep` de `billable` da verificação nunca sai vazio — Severidade: Major
* **Lentes:** as três
* **Escopo:** linha 474 (em confronto com as linhas 432, 437–438 e 455)
* **Discrepância:** o grep inclui `tests`, mas o `ServicesUnificationTest.php` (item 31) cita de propósito `documents.billable_services.*` e as tabelas `billable_services`. Além disso, a "exceção" das migrations `2026_10_01_*` fica fora das pastas do grep. Também citam `billable` as migrations novas `2026_12_04_*` e a central `2026_10_06_173656_seed_core_permissions.php:122-125`.
* **Recomendação:** `grep -rni "billable" app database/factories routes resources/js` deve sair vazio. Em `tests/`, só o `tests/Feature/ServicesUnificationTest.php` cita `billable`. Em `database/migrations/`, as migrations `2026_10_01_*`, `2026_10_06_173656_*` e `2026_12_04_*` citam `billable` e ficam como estão (P-06).

### 4. Os testes não cobrem contratos centrais, e arquivos de teste afetados ficaram fora — Severidade: Major
* **Lentes:** `egm-implementation-readiness`, `egm-codebase-details`
* **Escopo:** linhas 429–460 e 472
* **Discrepância:** faltam estes casos:
  - `ServiceCatalogService::options()`: só ativos, ordem por nome, inclusão por `$includeIds`, `is_available` correto e sem repetição.
  - `edit` enviando o serviço inativo já escolhido com `is_available = false` (J4, linha 164).
  - A conversão transformando `QuoteHasUnavailableServicesException` em flash com a mensagem da J3, sem gravar nada (rollback).
  - `ReceiptService::store` recusando uma linha do tipo `service` com `ReceiptNotAllowedException`. Hoje só o método do model é testado.
  - `MoneyColumnsTest.php:41-51` sem a linha `['quote_service', 'amount']`, embora o arquivo esteja no comando da linha 472 (P-04).

  Ficaram fora da linha 472 dois arquivos que exercitam código alterado:
  - `tests/Feature/ProposalCostItemServiceTest.php:119-163`, afetado pelos itens 6 e 14;
  - `tests/Feature/UniqueKeysTest.php:81-107`, afetado pelo item 7.
* **Recomendação:** acrescentar esses casos aos itens 31–33. Criar um passo para o dataset do `MoneyColumnsTest`. Incluir `ProposalCostItemServiceTest.php` e `UniqueKeysTest.php` no comando da linha 472.

### 5. Não há pontos de checagem entre as camadas: o código fica quebrado entre os itens 1 e 34 — Severidade: Major
* **Lente:** `egm-implementation-readiness`
* **Escopo:** linhas 252–476
* **Discrepância:** o plano segue a ordem banco central → banco do tenant → backend → frontend → testes, e só verifica no fim. Depois dos itens 1–3, as tabelas e a coluna `generates_receipt` já não existem, mas models, actions e `ProposalCostItemService` ainda usam essas tabelas. A suíte só volta a ficar verde no fim. O padrão pede que cada fase deixe o código compilável e testável.
* **Recomendação:** reagrupar em fases, cada uma com um comando de teste:
  1. factories, `Service` e `ServiceCatalogService`, com os testes deles;
  2. migration do tenant, models, actions, requests e controllers, com `QuoteFlowTest` e `FeeCalculatorTest`;
  3. migrations de permissão, com `ServicesUnificationTest`;
  4. remoções, rotas e menu, com `CatalogServiceTest`, `CatalogRequestTest` e `DocumentsRoutesTest`;
  5. frontend, com `type-check` e `build`.

### 6. `UpdateQuoteRequest`: não diz como aceitar os IDs que já estão no orçamento — Severidade: Major
* **Lentes:** as três
* **Escopo:** linha 342
* **Discrepância:** "a regra aceita também os IDs que já estão no `quote_service`" não diz como as regras se combinam (OU com `Rule::exists`) nem qual mecanismo usar. Hoje, `services.*.id` está fixo em `StoreQuoteRequest.php:42`. O `UpdateQuoteRequest.php:9-22` só sobrescreve o hook `bankRule()` (`StoreQuoteRequest.php:39,69-72`) e lê o orçamento por `$this->route('id')`.
* **Recomendação:**
  - Criar `protected function serviceRule(): Exists` no `StoreQuoteRequest`, que retorna `Rule::exists('services','id')->where('status', true)->withoutTrashed()`. O `withoutTrashed()` é o padrão já usado em `StoreQuoteRequest.php:42` e `AttachFeeEstimateRequest.php:24`.
  - Sobrescrever esse hook no `UpdateQuoteRequest`, como já é feito com `bankRule()`: o ID passa se estiver ativo e não apagado, OU se já estiver em `quote_service` para `$this->route('id')`.
  - Dizer quais arquivos ganham a mensagem nova: `StoreQuoteRequest.php:63` e `AttachFeeEstimateRequest.php:34`.

### 7. Item 19: a chave de flash está errada — Severidade: Major (Blocker na lente de origem)
* **Lentes:** `egm-codebase-details`, `egm-implementation-readiness`, `egm-style`
* **Escopo:** linha 357
* **Discrepância:** o texto diz "flash de erro". O código existente (`TenantConvertQuoteToProposalController.php:28`) usa `redirect()->back()->with('warning', $th->getMessage())`, e as convenções (linha 358) mandam `with('warning', ...)` para exceções de domínio.
* **Recomendação:** capturar `QuoteHasUnavailableServicesException` antes do `\Throwable`, junto do catch de `QuoteNotOpenException`, com `with('warning', $th->getMessage())`. Outra opção é fazer a exceção nova estender `QuoteNotOpenException`. Escolher uma das duas.

### 8. A lista de arquivos do backend deixa de fora código e documentação que ficam desatualizados — Severidade: Major
* **Lente:** `egm-codebase-details`
* **Escopo:** linhas 276–383 e 464 (item 36)
* **Discrepância:**
  - `app/Services/ReceiptService.php:44-46`: o ramo `: ReceiptTypeEnum::ADVISORY` passa a ser inalcançável depois do item 6.
  - `app/Models/ProposalCostItem.php:65-68` (PHPDoc) e `ReceiptsTab.vue:42-45` (comentário) ainda dizem "serviço marcado para gerar recibo".
  - `docs/arquitetura/project_overview.md:71` cita "serviços cobráveis" e não está no item 36.
* **Recomendação:** acrescentar `ReceiptService.php` (alterar), as mudanças de PHPDoc e de comentário nos itens 6 e 26, e o `project_overview.md` no item 36.

### 9. Controllers: `formOptions()` e o `->map->only([...])` quebram com o novo `options()` — Severidade: Major
* **Lentes:** `egm-implementation-readiness`, `egm-codebase-details`, `egm-style`
* **Escopo:** linhas 347 e 352
* **Discrepância:** `TenantQuoteController.php:119-126` monta `services` no `formOptions(?int $currentBankId = null)` privado, usado por `create()` (:45) e `edit()` (:79). O `->map->only([...])` em `:123` e em `TenantProposalFeeEstimateController.php:32` chama `only()` sobre arrays, porque o novo `options()` devolve arrays. Isso dá erro em execução. O plano não diz que essa chamada deve sair.
* **Recomendação:** mudar a assinatura para `formOptions(?int $currentBankId = null, array $serviceIds = [])`. No `edit`, passar `$quote->services->pluck('id')->all()`. Remover o `->map->only(...)` nos dois controllers. Usar o mesmo modelo de texto nos itens 17 e 18.

### 10. Mensagem para o usuário: "remova-o" parece se referir ao orçamento — Severidade: Major
* **Lente:** `egm-style`
* **Escopo:** linha 307 (o mesmo texto está na linha 73, fora do intervalo)
* **Discrepância:** em "edite o orçamento e remova-o", o pronome se liga a "orçamento", e não ao serviço. É texto visível ao usuário (P-11).
* **Recomendação:** "O orçamento tem serviço inativo ou excluído. Edite o orçamento e remova esse serviço antes de gerar a proposta." Mudar nas duas linhas.

### 11. `ServicePicker.vue`: o comportamento do item indisponível fica em aberto — Severidade: Major
* **Lentes:** `egm-style`, `egm-implementation-readiness`
* **Escopo:** linha 409 (e linha 164)
* **Discrepância:** o texto não define estes pontos:
  - se "já escolhido" quer dizer marcado agora ou salvo no orçamento;
  - se, depois de desmarcado, o item some ou fica visível e desabilitado;
  - se "Selecionar todos" e o estado marcado contam os itens indisponíveis;
  - qual texto de lista vazia mostrar quando só há inativos;
  - qual variante usar no `Badge`.

  O comentário do componente também continua dizendo "serviços cobráveis". É decisão visual (P-13).
* **Recomendação:** especificar:
  - o item indisponível aparece enquanto o `id` dele estiver no `modelValue`, com o `Badge` de `@/components/ui/badge` (dar a variante) e um checkbox que só desmarca;
  - ao desmarcar, o item sai da lista;
  - `toggleAll` e o estado marcado contam só os itens com `is_available`;
  - definir o texto de lista vazia;
  - atualizar o comentário do componente.

---

### 12. Itens 4 e 5 mandam trocar um `use` que não existe — Severidade: Minor
* **Lente:** `egm-codebase-details` · **Escopo:** linhas 280 e 285
* `Quote.php` e `Proposal.php` estão no namespace `App\Models` e citam `BillableService` sem qualificar (`Quote.php:80`, `Proposal.php:213`). Basta tirar a instrução do `use`.

### 13. Item 9: o padrão de exceção citado não tem mensagem padrão — Severidade: Minor
* **Lentes:** `egm-codebase-details`, `egm-implementation-readiness` · **Escopo:** linha 307
* `QuoteNotOpenException.php:10` é uma classe vazia. O padrão com mensagem padrão está em `ProposalAlreadyHasFeeEstimateException.php:7-13`. Citar esse arquivo ou definir `protected $message = '...'`.

### 14. Item 15 não muda nada — Severidade: Minor
* **Lentes:** `egm-codebase-details`, `egm-style` · **Escopo:** linhas 337–338
* `app/Services/QuoteService.php` não cita `BillableService`. Marcar o item como "(sem mudança)" ou retirá-lo da lista. Tirar o "se citarem".

### 15. Item 29: o título do menu e o intervalo de linhas estão errados — Severidade: Minor
* **Lente:** `egm-codebase-details` · **Escopo:** linha 419 (e linha 166)
* Em `TenantLayout.vue:244-248`, o título na `:245` é "Serviços Cobráveis", e não "Serviços cobrados". Citar as linhas 244–248.

### 16. Item 30: a lista de remoção não inclui `BillableServiceForm.vue` — Severidade: Minor
* **Lentes:** `egm-implementation-readiness`, `egm-codebase-details` · **Escopo:** linhas 422–424
* `resources/js/pages/tenant/documents/billable-services/components/BillableServiceForm.vue` existe e é importado por `create/Create.vue:8` e `edit/Edit.vue:8`. Pôr o arquivo na lista explícita.

### 17. Itens 33 e 34: as linhas citadas estão incompletas e misturam arquivos — Severidade: Minor
* **Lentes:** as três · **Escopo:** linhas 451 e 455
* Item 33: faltam `FeeCalculatorTest.php:14` (`use App\Models\BillableService`) e `:210` (`generates_receipt`). O `Service` novo precisa de `sell_value` e `description`.
* Item 34: dar as linhas por arquivo.
  - `CatalogServiceTest.php`: linhas 5 e 12 (imports) e 47–52 (dataset).
  - `CatalogRequestTest.php`: linha 4 e o teste das linhas 112–117.
* Preferir o nome do teste ou do símbolo a números de linha, que mudam com as edições. Vale também para "(linha 45)", "linha 48", "linhas 246-247" e "o caso da linha 200".

### 18. Os testes não descrevem fixtures, helpers e como chamar a migration — Severidade: Minor
* **Lentes:** `egm-implementation-readiness`, `egm-codebase-details` · **Escopo:** linhas 431–447
* Indicar como montar cada caso:
  - `makeTenant()` (`tests/Pest.php:103`) para um tenant só no banco central;
  - o padrão `require database_path(...)` com `up()` e o insert em `tenant_modules` do `CrmPermissionsTest.php:19-25,65-72`;
  - como vincular o `id` da rota no `UpdateQuoteRequest` (`catalogRequestErrors(..., ?int $routeId)` em `CatalogRequestTest.php:26`);
  - o `servicePayload()` de `UniqueKeysTest.php:81`;
  - se a migration roda uma ou duas vezes (idempotência).

### 19. Item 3: o `Permission` é ambíguo e há pseudocódigo — Severidade: Minor
* **Lentes:** `egm-codebase-details`, `egm-style` · **Escopo:** linhas 259 e 273
* A migration do tenant deve usar `Spatie\Permission\Models\Permission`, como em `2026_10_28_100009:6,44`. `App\Models\Permission` é o model central.
* `TenantPermissionService::apply(forTenant(tenant()))` não é PHP válido. Usar `app(TenantPermissionService::class)` como em `2026_10_28_100009:46-47`.
* `[...atual, idServices]` também é pseudocódigo. Escrever "acrescenta o ID de `services` ao array JSON `requires_modules`".

### 20. Item 1: a leitura e a gravação de `requires_modules` pelo query builder não estão definidas — Severidade: Minor
* **Lentes:** `egm-implementation-readiness`, `egm-codebase-details` · **Escopo:** linha 259
* A coluna é `json`, aceita nulo e foi semeada como `null`. O cast só existe no model (`Module.php:31`). Especificar: `json_decode($raw ?? '[]', true)`, comparar por `int` e gravar `json_encode(array_values(...))`, para manter coerentes o `array_diff` (`TenantService.php:93`) e o `in_array` (`Module.php:76`).

### 21. O risco da linha 184 não vira passo do plano — Severidade: Minor
* **Lente:** `egm-implementation-readiness` · **Escopo:** linhas 250–476
* Os Riscos pedem para "registrar o resultado" da busca por caminhos que desativam Serviços, mas nenhum passo faz isso. O revisor não achou, em `app/`, código que desative ou desvincule módulo. Registrar esse resultado no plano ou fechar o item.

### 22. Nota de testes atribuída à regra errada — Severidade: Minor
* **Lente:** `egm-style` · **Escopo:** linha 252
* A P-09 exige a suíte completa. Rodar só os testes afetados vem das convenções §11. Sugestão: "Cada tarefa roda só os arquivos de teste afetados (convenções §11); a suíte completa roda antes de integrar na `main` (P-09)."

### 23. `hasUnavailableServices()`: "carregado" é ambíguo — Severidade: Minor
* **Lente:** `egm-style` · **Escopo:** linha 280
* "Serviço carregado" pode querer dizer que a relação precisa já estar carregada, ou que o método carrega a relação. Isso decide se o item 10 chama `load('services')`. Sugestão: "algum item de `$this->services` (a relação é carregada se ainda não estiver)".

### 24. `down()` da migration do tenant: as listas se correspondem por posição — Severidade: Minor
* **Lente:** `egm-style` · **Escopo:** linha 267
* Acrescentar "respectivamente" e dizer qual é "o pivô atual" (sem timestamps, como `quote_billable_service`).

### 25. Factories: `trashed()` é redundante e o item 22a repete o 22 — Severidade: Minor
* **Lentes:** `egm-implementation-readiness`, `egm-style` · **Escopo:** linhas 377 e 380–383
* O `Factory::__call` do Laravel já trata `trashed()` em models com SoftDeletes. O `HasFactory` aparece nos itens 22 e 22a. Tirar a frase do item 22.

### 26. Reuso: `findAllActive()` repete a definição de ativo — Severidade: Minor
* **Lente:** `egm-codebase-details` · **Escopo:** linha 301 (item 8)
* `ServiceCatalogService.php:26-29` já consulta `where('status', true)`. Montar `options()` sobre o novo `scopeAvailable()` e apontar `findAllActive()` para ele, para que "ativo" tenha uma definição só.
* Junto, trocar "unido a" por "numa consulta, sem repetir" e declarar `Collection<int, array{...}>` em `options()` e `resolveSelection()`.

### 27. A reexportação em `@/types` já existe — Severidade: Minor
* **Lentes:** `egm-implementation-readiness`, `egm-style` · **Escopo:** linha 389
* `resources/js/types/index.ts:33-34` já tem `export * from "./documents/FeeCalculator"`. Escrever "sem mudança" e dar o nome da interface da linha de custo.

### 28. A terminologia de indisponível, inativo e excluído varia — Severidade: Minor
* **Lente:** `egm-style` · **Escopo:** linhas 295, 307, 327, 342, 377, 409, 444 e 451
* Para o serviço apagado, o texto alterna "excluídos", "removidos" e `trashed`. Um serviço excluído recebe o selo "inativo".
* A linha de custo aparece como `SERVICE`, `service` e "linhas de serviço".
* Definir "indisponível = inativo ou excluído" uma vez e usar em mensagens e selos. Por exemplo: "Serviço inválido, inativo ou excluído."
* Na primeira menção, escrever "linha do tipo `service` (`CostItemTypeEnum::SERVICE`)".

### 29. Os itens não seguem o mesmo modelo — Severidade: Minor
* **Lente:** `egm-style` · **Escopo:** linhas 365–373 e 422–460
* Os itens 21 e 30 não têm "Mudança:". Os itens 31, 32, 33 e 35 não têm "Por quê:". O item 31 usa "Casos:". O título do item 35 repete "Mudança: nenhuma".
* O `tasks.md` sai desta lista, então usar "Mudança / Por quê" em todos os itens. Nos testes, por exemplo: "Por quê: J1 a J5 (P-09)".

### 30. Outras redações e referências vagas — Severidade: Minor
* **Lente:** `egm-style`
* **Linha 259:** escrever o motivo do PHPDoc em vez de mandar o leitor para a linha 134.
* **Linha 274:** trocar "permissões removidas" por "as `documents.billable_services.*` removidas do catálogo central na migration 1".
* **Linha 286:** trocar "(só recebia gravação e nunca era lido)" por "(só era gravado, nunca lido)".
* **Linha 295:** dar verbo ao último elemento da lista ("adiciona `isAvailable(): bool`").
* **Linha 322:** trocar "continua" por "passa a gravar em `quote_service`".
* **Linhas 385, 399, 404 e 412:**
  - explicar o que é `frontend-senior` (uma skill);
  - dizer o caminho-base uma vez só;
  - escrever "convenções §15.8" em vez de "§15.8".
* **Linhas 466–467:**
  - usar o indicativo ("Remove…; inclui…"), como nos outros itens;
  - reescrever a frase sobre a D-02: "Este design é o pedido explícito exigido pela D-02…".
* **Linhas 456 e 460:**
  - citar a aprovação da remoção de testes (convenções §11: "Não apague testes sem aprovação");
  - trocar "Deve continuar passando" por "Conferir que passa".
* **Linhas 475–476:**
  - dar um critério à checagem visual: modos claro e escuro, igual ao visual atual, exceto pelo selo;
  - pôr o comando da suíte completa: `vendor/bin/sail artisan test --compact`.

---

## Próximos passos sugeridos

1. Corrigir os Majors 1 a 3 e 6 a 9. Eles mudam o que o implementador escreve.
2. Reorganizar o plano em fases verificáveis (achado 5) e completar o plano de testes (achado 4).
3. Corrigir a mensagem para o usuário (achado 10) e definir o comportamento do `ServicePicker` (achado 11).
4. Passar pelos Minors numa rodada de edição. A maioria é troca de uma linha.
