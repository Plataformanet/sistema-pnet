# Relatório de drift — 002-crm-funil-vendas

Gerado em 2026-12-15 pelo `egm-drift-report`, sobre `design.md`, `spec.md`, `plan.md` e `tasks.md` (a subpasta `reviews/` e o `concepts_brief.md` ficaram de fora, por pedido). Base: o código do `HEAD` da branch `feature/002-crm-funil-vendas` (commits `bb0e9b3` a `5a9ab15`). Em divergência entre o `design.md` e um derivado, vale o `design.md` (D-01). Os itens já registrados em "Afastamentos de convenção" e em "Riscos" não contam como drift.

## design.md

- **`sharedLock()` não previsto (Fase 3).** O `CrmDealService` lê o funil e a etapa com bloqueio compartilhado: `sharedLockPipeline()` em `store` e `changePipeline` (`app/Services/CrmDealService.php:58`, `:189`, `:462-465`), `activeStageOf()` (`:436-447`) e `firstActiveStage()` (`:453-456`). O `ReopenCrmDealAction` também lê o funil e as etapas com `sharedLock()` (`app/Actions/Crm/ReopenCrmDealAction.php:47`, `:68`, `:71`). O objetivo é esperar uma desativação em curso (`togglePipelineActive`/`toggleStageActive`). O design não fala desse bloqueio: "Visão do fluxo" e o item 28 citam só o `lockForUpdate` da oportunidade, e o item 30 não fala de bloqueio no funil nem na etapa. O risco "Desativação simultânea de etapa ou funil" continua descrevendo a contagem sem bloqueio.
- **Bloqueio das etapas em `deleteStage` e `toggleStageActive`.** Os dois métodos bloqueiam todas as etapas do funil com `lockForUpdate` (`lockStages()`, `app/Services/CrmPipelineService.php:189-191`, `:213-215`, `:269-272`). O item 26 só prevê esse bloqueio no `storeStage` e no `reorderStages`. É a outra metade do `sharedLock()` acima.
- **Escape de `LIKE` não previsto (Fase 4).** As buscas escapam `%`, `_` e `\` antes do `LIKE`: `CrmLookupService::containsTerm()` (`app/Services/CrmLookupService.php:113-116`), usado nas buscas de contatos e de itens, e o filtro `q` da `list` (`app/Services/CrmDealQueryService.php:98`). O design diz só `name LIKE %q%` ("Buscas (P13)", item 39) e "`q` (título ou nome do contato)" ("Contrato com a 003", item 38).
- **Mensagem de preço do item livre fora da lista do item 9.** Um item livre sem `unit_price` recusa com `ValidationException` em `<prefixo>unit_price`, com "Informe o preço do item." (`app/Services/CrmDealService.php:489-491`). O item 9 lista as mensagens de entrada do service, e essa não está entre elas. O design diz que "um item livre exige `name` e `unit_price`" (item 28), mas não dá a mensagem.
- **`CrmPipelineService::store` não confere "ao menos uma etapa".** O item 26 diz que o `store` cria o funil "com ao menos uma" etapa. O service não confere (`app/Services/CrmPipelineService.php:34-56`): a regra fica só no `StoreCrmPipelineRequest` (`stages` com `min:1`). Quem chama o service direto cria um funil sem etapas, o que quebra a invariante "todo funil tem ao menos uma etapa ativa" ("Catálogos").
- **Fábrica estática `CrmDealTransitionException::locked()` não prevista.** A exceção ganhou `locked(CrmDeal $deal): self` (`app/Exceptions/CrmDealTransitionException.php`), usada pelo service e pelas Actions. O item 23 descreve só o construtor com `$replace`.
- **Conta em float na `CrmDealItemFactory`.** O `total_price` padrão é `(int) round($unit_price * (float) $quantity) - $discount` (`database/factories/CrmDealItemFactory.php:35`). O design proíbe essa conta (item 24: "O `round(quantity × unit_price)` em float erra centavos") e diz que a conta "fica num único método do `App\Support\MoneyHelper`" ("Valor da oportunidade"). É código de teste, mas é a regra P-04.
- **`tests/Pest.php` alterado fora do plano.** A Fase 2 acrescentou o helper global `crmOperationalPermissionNames()` (`tests/Pest.php:175-191`), usado pelo `CrmPermissionsTest` e pelo `TenantPermissionServiceTest`. O arquivo não está em nenhum item do Plano de implementação detalhado.
- **Afastamento da §7 não registrado.** Os controllers seguem o item 47: sucesso com `redirect()->back()` e `Log::error` sem `getMessage()` para qualquer exceção. As convenções §7 mandam (a) redirecionar o sucesso para a rota da lista e (b) registrar a mensagem nas exceções que não são `QueryException`. O plano faz diferente nos dois pontos e não registra isso em "Afastamentos de convenção", o único lugar que pode afastar uma regra das convenções (D-01). O código está conforme o design; a lacuna é do design.
- **Janela da conversão começa no início do dia.** O `computeMetrics` usa `now()->subDays(90)->startOfDay()` em `America/Sao_Paulo` (`app/Services/CrmDealQueryService.php:210`). O design diz "fechadas nos últimos 90 dias" ("Métricas"). Com o `startOfDay()`, a janela ganha até um dia a mais. Impacto pequeno, mas a regra não está escrita.

## spec.md

- Nenhuma divergência própria. O `spec.md` é idêntico às seções "Visão geral" a "Questões em aberto" do `design.md`, e as jornadas J1 a J10 estão implementadas e cobertas pelos testes da feature (suíte completa verde em 2026-12-15: 761 testes). Nenhum item do `design.md` acima muda o comportamento descrito nas jornadas.

## plan.md

- O `plan.md` é idêntico ao "Plano técnico" do `design.md`. As divergências da seção `design.md` que tocam o Plano técnico valem aqui: o `sharedLock()` e o bloqueio das etapas ("Visão do fluxo", "Actions e services", risco "Desativação simultânea"), o escape de `LIKE` ("Buscas (P13)", "Contrato com a 003"), a janela da conversão ("Métricas") e o afastamento da §7 não registrado ("Afastamentos de convenção").

## tasks.md

- O `tasks.md` é idêntico ao "Plano de implementação detalhado" do `design.md` (só mudam o recuo e os checkboxes). As divergências da seção `design.md` que tocam os itens valem aqui: itens 9 (mensagem do preço do item livre), 14 (conta em float na `CrmDealItemFactory`), 23 (`locked()`), 26 (`store` sem a checagem de etapas; bloqueio no `deleteStage` e no `toggleStageActive`), 28 e 30 (`sharedLock()`), 38 e 39 (escape de `LIKE`; janela da conversão) e 47 (§7). O `tests/Pest.php` não aparece em nenhum item.
- Todos os itens (1 a 53) e a Verificação estão marcados, e cada arquivo listado existe com o conteúdo previsto, salvo os pontos acima.

---

Segunda execução, em 2026-12-15, sobre `docs/modulos/crm/` (só o `overview.md`), contra o código do CRM em `app/Models/Crm*`, `app/Services/Crm*`, `app/Actions/Crm/`, `app/Policies/CrmDealPolicy.php`, `app/Http/Controllers/Tenant*Crm*`, `app/Http/Requests/*Crm*`, `routes/tenant.php` e `database/migrations/*/2026_12_09_*`. As telas em `resources/js/pages/tenant/crm/`, que ainda usam dados demonstrativos, não contam como drift.

## overview.md

- **Dono informado sem permissão (2.2, regra 2).** O texto diz que criar uma oportunidade para outro dono "exige `crm.deal_owners.edit`", o que sugere uma recusa. O código não recusa: sem a permissão, o `user_id` enviado é ignorado sem aviso, e o dono passa a ser quem cria (`CrmDealService::resolveOwnerId`, `app/Services/CrmDealService.php:408-412`). Só a transferência (`tenant.crm.deals.owner`) é barrada pela permissão da rota.
- **Coluna "Quem" da matriz (2.3) sem a permissão da rota.** A coluna traz só a regra da `CrmDealPolicy`. Na rota, também valem as permissões: excluir exige `crm.deals.delete` (`routes/tenant.php:119`) e transferir exige `crm.deal_owners.edit`, além de ver a oportunidade (`TenantTransferCrmDealController.php:26`). A linha "Incluir atividade, transferir: quem vê a oportunidade" fica incompleta para a transferência, e o `overview.md` não cita `crm.deals.delete` fora da tabela de cargos.
- **Janela da conversão (2.8, regra 1).** "Taxa de conversão dos últimos 90 dias": o código conta a partir do início do dia de 90 dias atrás, em `America/Sao_Paulo` (`app/Services/CrmDealQueryService.php:210`), então a janela pode ter até um dia a mais. É a mesma divergência registrada para o `design.md`.
- **Regras do código que o `overview.md` não cita.**
  - Limites de item: `unit_price` e `discount` de 0 a R$ 1.000.000,00, e `quantity` de 0,01 a 99.999,99 com duas casas (`StoreCrmDealItemRequest::itemRules`); um `sell_value` de catálogo acima do teto é recusado em `unit_price` (`CrmDealService.php:517-519`).
  - Nome único de funil e de motivo, conferido só no Form Request (`StoreCrmPipelineRequest`, `StoreCrmLossReasonRequest`).
  - Mover para a mesma etapa, trocar para o mesmo funil e transferir para o dono atual não fazem nada (`CrmDealService.php:156-158`, `:185-187`, `:223-225`).
  - Filtros da lista (`status`, padrão `open`; `pipeline_id`; `user_id`; `crm_loss_reason_id`; `q`) e paginação de 25 (`CrmDealQueryService::list`).
