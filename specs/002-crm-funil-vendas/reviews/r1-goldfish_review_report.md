# Goldfish Annotated Review Report (rodada 1)

**Status:** resolved (decisões do autor aplicadas ao `design.md` em 2026-12-10).

**Alvo:** `specs/002-crm-funil-vendas/design.md` (arquivo inteiro, 1231 linhas).
**Lista de achados:** as ações B1–B2, A1–A27 e N1–N12 de `specs/002-crm-funil-vendas/reviews/r1-consolidated_review_report.md`. Cada ação já junta os achados brutos das Etapas 5 a 9; a matriz de rastreio está nesse relatório.

**Resumo das sugestões:**

| Categoria | Quantidade | Itens |
| --- | --- | --- |
| PROPOSE FIX (uma resposta) | 27 | B1, B2, A4, A6–A11, A13, A16–A27 (exceto o trecho de A27 marcado como ESCALATE), N1–N7, N9, N11 |
| PROPOSE FIX (decisão do autor entre opções) | 7 | A1, A2, A3, A5, A12, A14, A15 |
| ESCALATE | 1 | A27.f (duração da suíte) |
| CONTEST | 0 | — |
| DECLINE | 3 | N8, N10, N12 |

As 7 decisões do autor têm opções sem ranking. As edições de vários itens dependem delas; onde isso acontece, a edição diz "se A1(a)" ou "se A2(b)".

---

## 🔴 Blockers

### B1. A Fase 2 quebra testes existentes que o plano não lista [`egm-codebase-details`, `egm-implementation-readiness`] - Severity: Blocker
*   **Affected Scope:** [Lines 927-960](specs/002-crm-funil-vendas/design.md#L927-L960) (Fase 2, itens 16, 18 e 19)
*   **Discrepancy Description:** `tests/Support/TenantRegistry.php:62-65` chama `applyRoleDefaults()` no tenant compartilhado. Com o item 16, Gestor e Analista recebem `crm.*` no boot da suíte e quebram `CrmPermissionsTest.php:82` (Analista sem `crm.deals.view`), o teste "sem a permissão" do Gestor (`CrmPermissionsTest.php` perto da linha 102) e `TenantPermissionServiceTest.php:94` (Analista com exatamente `documents.*`). Os casos novos passam sem testar nada, porque o cargo já tem `crm.*`.
*   **Rationale:** a §11 proíbe apagar teste sem aprovação. Quem implementa precisa saber, pelo plano, o que reescrever.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** confirmado em `TenantRegistry.php:62-65`, `CrmPermissionsTest.php:76-82, 99-105` e `TenantPermissionServiceTest.php:85-96`.
*   ***Proposed Edit:***
    *   Location: item 18 e item 19.
    *   Change: no item 18, acrescentar a subseção "Testes existentes que mudam", com:
        *   o teste da linha 82 passa a esperar o Analista com `crm.deals.view` (padrão novo);
        *   o teste "sem a permissão o usuário não passa" troca o Gestor pelo Financeiro, que não tem padrão do CRM;
        *   os dois testes de lista exata passam a esperar as 14.
    *   No item 19:
        *   o teste da linha 94 passa a esperar `documents.*` mais as 6 do CRM do Analista;
        *   os casos novos de padrão por cargo usam `provisionTenantForPermissions()` ou removem as `crm.*` antes, como em `CrmPermissionsTest.php:61-64`;
        *   a migration é chamada por `require` + `->up()`, como o `runCrmTenantMigration()` (`CrmPermissionsTest.php:19-25`).
    *   No ponto de checagem da Fase 2: rodar também `tests/Feature/TenantPermissionServiceTest.php` (já está) e qualquer teste que use `userWithRole(..., MANAGER)` para negar `crm.*` (busca por `MANAGER` em `tests/`).

### B2. Itens de produto e serviço não têm como ser testados [`egm-codebase-details`, `egm-implementation-readiness`] - Severity: Blocker
*   **Affected Scope:** [Lines 890-912](specs/002-crm-funil-vendas/design.md#L890-L912), 1007, 1042-1055 e 1130
*   **Discrepancy Description:** `Product` não usa `HasFactory`; não existem `ProductFactory` nem `ProductCategoryFactory`; `products.product_category_id` é FK obrigatória. O tenant compartilhado não tem linhas em `tenant_modules`, então `hasModule(['products','services'])` recusa todo item de catálogo.
*   **Rationale:** J1, "`product_id` vira nulo", "produto inativo recusado" e os lookups dependem disso.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** confirmado em `app/Models/Product.php:10` e em `database/factories/`, onde há `ServiceFactory` e `ServiceCategoryFactory`, mas nenhuma de produto.
*   ***Proposed Edit:***
    *   Location: item 12 e um item novo na Fase 1.
    *   Change: item novo "`app/Models/Product.php` (alterar): acrescenta `HasFactory`" e item novo "`database/factories/ProductFactory.php` e `ProductCategoryFactory.php` (criar), no modelo do `ServiceFactory`/`ServiceCategoryFactory`". No parágrafo de abertura do Plano detalhado (linha 788): "Os testes com item de produto ou serviço inserem linhas ativas de `products` e `services` em `tenant_modules` do banco central, como `CrmPermissionsTest.php:66-73`."

---

## 🟡 Major

### A1. Trava conferida em duas camadas; a policy devolve 403 antes da mensagem da J4 [`egm-zoom-out`, `egm-comprehension`, `egm-design`, `egm-implementation-readiness`] - Severity: Major
*   **Affected Scope:** J4 ([154-165](specs/002-crm-funil-vendas/design.md#L154-L165)), linhas 375, 429-432, item 27 (1031-1040), item 32 (1085), item 40 (1164)
*   **Discrepancy Description:** a policy nega `update`/`delete` numa travada e roda antes do service, e por isso a rota responde 403, não "Esta oportunidade está travada: <motivo>.". O `delete` recusa com `not_deletable`. Falta dizer qual ability cada rota usa. A autoria das atividades fica no service. O `detail` chama a policy por dentro.
*   **Rationale:** são duas fontes para a mesma regra, o risco B5 que o brief já apontava.
*   ***AI Suggestion:*** PROPOSE FIX — **decisão do autor**
*   ***Justification:*** o achado procede: a linha 375 e a linha 1164 produzem o 403. A decisão 6 do brief pede "trava no service e na policy", e as duas saídas abaixo a cumprem de formas diferentes.
*   ***Proposed Edit (comum às duas opções):***
    *   linha 430 reescrita: "O controller obtém a oportunidade por `CrmDealService::findById`, chama `Gate::authorize` e só então chama o service ou a Action, que relê a oportunidade com `lockForUpdate` dentro da transação.";
    *   a tabela de rotas ganha a coluna "Ability" nas rotas `tenant.crm.deals.*` e `tenant.crm.activities.*`;
    *   a `CrmDealPolicy` ganha `updateActivity` e `deleteActivity` (autor ou `all_deals`, e `view` na oportunidade); a checagem sai do `CrmActivityService` (item 25), e o teste fica no `CrmDealPolicyTest`;
    *   o `detail` deixa de chamar a policy (item 32): o controller da 003 autoriza;
    *   em Riscos, como risco aceito (P18): a posse é conferida antes do bloqueio de linha, e uma transferência simultânea pode passar.
*   ***Opções:***
    *   **(a) A policy responde só "quem".** As abilities `update`, `delete`, `changeStatus`, `addActivity`... conferem dono ou `all_deals` e a permissão, sem olhar a trava. Toda recusa por status ou trava vem do service ou da Action, com o código do enum. A linha 375 passa a dizer: "A decisão 6 é cumprida assim: a policy decide quem; o service e as Actions decidem em que estado". O `delete` recusa `locked` quando a oportunidade está travada e `not_deletable` nos demais casos de `! isDeletable()`. A J4 continua valendo pela rota.
    *   **(b) A policy também confere a trava.** `update`/`delete` devolvem `Response::deny(CrmTransitionRefusalEnum::locked->message(...))`. A J4 passa a dizer que, pela rota, a recusa é um 403 com essa mensagem, e que pelo service é `CrmDealTransitionException(locked)`. O `CrmHttpTest` ganha o caso da travada pela rota.

### A2. Migration de `contacts.cell_phone` [`egm-zoom-out`, `egm-design`, `egm-structural`, `egm-style`] - Severity: Major
*   **Affected Scope:** [Lines 485-491](specs/002-crm-funil-vendas/design.md#L485-L491), 645, item 34 (1093-1099), 1132, 1223
*   **Discrepancy Description:** a migration muda o schema de outro módulo por um campo de formulário e fica fora das Metas, do inventário e do Deploy. O `down()` não restaura o NOT NULL de forma limpa. Falta a alternativa "copiar o telefone", que `ApplicantService.php:56-63` e `SellerService.php:43-50` já usam. O mock (`DealFormModal.vue:36-41`) pede nome, tipo, CPF/CNPJ, telefone e e-mail, sem celular.
*   **Rationale:** é uma mudança estrutural de outro módulo sem alternativa registrada.
*   ***AI Suggestion:*** PROPOSE FIX — **decisão do autor** (reabre a "Leitura 2" do draft)
*   ***Justification:*** o achado procede. A alternativa não foi apresentada no draft: lá as opções eram tornar `email`/`cell_phone` anuláveis, e não copiar o telefone.
*   ***Opções:***
    *   **(a) Copiar o telefone.** O `storeQuick` grava `cell_phone = cell_phone ?? phone`, como o `ApplicantService`. Edições:
        *   sai o item 34;
        *   sai o risco da linha 645;
        *   sai o "(`cell_phone` nulo)" da linha 1132, que passa a dizer "com `cell_phone` igual ao telefone quando não for informado";
        *   saem `StoreContactRequestTest` e `ContactDocumentTest` da linha 1223;
        *   a linha 487 passa a dizer "Nenhuma migration em `contacts`: o `storeQuick` copia o telefone para o celular, como `ApplicantService.php:56-63`";
        *   a linha 491 sai;
        *   entra a Alternativa R, "Tornar `contacts.cell_phone` anulável", rejeitada pelo autor: muda o schema de outro módulo e os tipos TS por um campo de formulário.
    *   **(b) Manter a migration.** Edições:
        *   a subseção "Alterações em tabelas existentes" em "Banco do tenant", com a migration;
        *   a migration nas Metas e no passo 2 do Deploy;
        *   na linha 780, a ressalva de que o `down()` preenche `cell_phone = phone` antes de voltar a NOT NULL (o item 34 já diz isso);
        *   a Alternativa R, "Copiar o telefone para o celular", rejeitada pelo autor, com o motivo dele;
        *   a linha 491 restrita a "nos leitores conferidos: ...";
        *   a linha 645 só com o ponteiro para a 491.

### A3. Dois formatos de recusa; afastamento da §7 sem registro [`egm-zoom-out`, `egm-structural`, `egm-design`] - Severity: Major
*   **Affected Scope:** linhas 302, 409, 522, item 9 (843-867), item 40 (1166-1170)
*   **Discrepancy Description:** a `CrmDealTransitionException` vira erro de validação na chave `status`, e a `CrmCatalogInUseException` vira flash `warning`. O enum mistura recusas de estado com validação de entrada (`stage_mismatch`, `owner_without_permission`, `item_type_unavailable`, `catalog_item_unavailable`). Os endpoints JSON não seguem o `['message'=>…], 500` da §7.
*   **Rationale:** a 003 receberia dois formatos, e o afastamento da §7 não está declarado (§15.6).
*   ***AI Suggestion:*** PROPOSE FIX — **decisão do autor**
*   ***Justification:*** procede. A §7 manda `back()->with('warning', $th->getMessage())` para exceção de domínio.
*   ***Proposed Edit (comum):***
    *   as quatro recusas de entrada saem do enum e viram erro de validação no campo (`crm_stage_id`, `user_id`, `items.*.item_type`, `items.*.product_id`/`service_id`): o service lança `ValidationException::withMessages([campo => mensagem])`;
    *   os endpoints JSON (lookups e contato rápido) respondem `['message' => 'Erro ao …'], 500` na falha inesperada (§7).
*   ***Opções:***
    *   **(a) Seguir a §7:** as duas exceções viram `back()->with('warning', $e->getMessage())`. Sai a frase "Uma recusa de domínio vira erro de validação na chave `status` (P10)" da linha 522, e o item 43 espera o flash `warning`. Sem afastamento.
    *   **(b) Manter a chave `status`:** entra em "Afastamentos de convenção" a linha "§7, `with('warning', …)` para exceção de domínio. A `CrmDealTransitionException` vira erro de validação na chave `status`, para o formulário da 003 mostrar a recusa junto do campo (P10)". A `CrmCatalogInUseException` passa a usar o mesmo formato.

### A4. `unlock` e `unlocked` não têm consumidor [`egm-zoom-out`, `egm-comprehension`] - Severity: Major
*   **Affected Scope:** linhas 396-397, 422, 471, 1009, 1054
*   **Discrepancy Description:** nenhum fluxo da 002 nem da `proposta-no-funil` destrava uma oportunidade. A R4 mantém a trava depois da perda pelo sistema, e cancelar ou excluir a proposta é definitivo. As assinaturas divergem entre as linhas 397 e 1009.
*   **Rationale:** é uma interface especulativa que sugere um fluxo que não existe.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** confirmado pelo brief da integração (§6.3.4) e pela R4.
*   ***Proposed Edit:***
    *   linha 396: tirar "e `unlock`";
    *   linha 397: só `lock`;
    *   linha 422: `locked` | trava | — → `locked_reason`;
    *   linha 471: "`CrmDealService::lock`";
    *   linha 1009: só `lock`; acrescentar "`lock` numa oportunidade já travada recusa com `locked`";
    *   linha 1054: "`lock` grava o histórico com o gatilho, e `lock` numa travada é recusado";
    *   linha 80: "trava" no lugar de "trava e destrava", se houver.

### A5. O CRUD de funis, etapas e motivos não tem consumidor na 002 [`egm-zoom-out`, `egm-design`] - Severity: Major
*   **Affected Scope:** linhas 51-59, 558, Alternativas C e P (666-670, 756-760), rotas (541-552), itens 22, 23, 30 e partes de 39-40
*   **Discrepancy Description:** são 12 rotas, 3 controllers e 7 Form Requests que só são chamados na 003. Os dois motivos que rejeitam a Alternativa P não se sustentam: na 002 o funil padrão também não pode ser ajustado pela tela, e a 003 já terá backend de leitura dos catálogos.
*   **Rationale:** o registro da decisão usa um motivo que não procede.
*   ***AI Suggestion:*** PROPOSE FIX — **decisão do autor** (a decisão P12 é dele)
*   ***Justification:*** procede quanto ao motivo registrado. Manter ou mover continua sendo uma escolha válida.
*   ***Opções:***
    *   **(a) Levar os catálogos para a 003.** Saem:
        *   as 12 rotas `pipelines.*`, `stages.*` e `loss-reasons.*`;
        *   os controllers `TenantCrmPipelineController`, `TenantCrmStageController` e `TenantCrmLossReasonController`;
        *   os 7 Form Requests de catálogo;
        *   os itens 22 e 23 (ficam só as consultas de que a 002 precisa);
        *   o item 30;
        *   a `CrmCatalogInUseException`.

      As permissões `crm.pipelines.create/edit/delete` e `crm.loss_reasons.*` continuam na migration da 002, para não precisar de outro par de migrations. Entra uma linha em Riscos: nascem sem proteger rota. A Alternativa P passa a "escolhida", e a 002 fica com 19 rotas. "O que pesa contra" é atualizado.
    *   **(b) Manter na 002.** Reescrever o "Contra" e o "Motivo da rejeição" da P: "Rejeitada pelo autor para manter a 003 só com telas e leituras." Sai o argumento do funil padrão. Entra em Riscos: "As respostas das rotas de catálogo (flash, `warning`) são fixadas sem tela que as use; podem mudar na 003."

### A6. `handleBySystem` não é idempotente e aceita `open` [`egm-design`, `egm-zoom-out`] - Severity: Major
*   **Affected Scope:** linhas 369, 389, 470 e item 29 (1063)
*   **Discrepancy Description:** se a proposta for cancelada e depois excluída, a segunda chamada é recusada e desfaz a transação de quem chamou. O estado `open` não tem consumidor.
*   **Rationale:** quebraria a `proposta-no-funil`.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** a sequência cancelar → excluir está no brief da integração, §6.3.4.
*   ***Proposed Edit:***
    *   linha 389: "Aceita só códigos de sistema. Numa oportunidade `won` (travada ou não), perde e mantém a trava. Numa oportunidade já `lost` com motivo de sistema, devolve a oportunidade sem mudar nada e sem gravar histórico. Recusa `open` e `lost` por motivo do usuário (`not_closed`/`already_closed`, ver A7)";
    *   matriz, linha "Perder (sistema)": `open` → não, `won` → sim, `lost` → "sem efeito, se por sistema";
    *   linha 470: "pronto e testado, idempotente";
    *   item 29: caso novo "a segunda chamada com `proposal_deleted` não muda nada e não lança".

### A7. Os códigos de recusa por ação e estado e a ordem das checagens não estão definidos [`egm-implementation-readiness`, `egm-comprehension`, `egm-design`] - Severity: Major
*   **Affected Scope:** matriz (363-375), item 9 (849-866), item 26 (1022-1029)
*   **Discrepancy Description:** faltam os códigos para estes casos:
    *   ganhar `lost` ou `won`;
    *   perder (usuário) `won`;
    *   `changePipeline` para o mesmo funil;
    *   `transfer` para o dono atual ou para um usuário inativo;
    *   `lock` numa travada.

    Falta também a ordem `locked` × `not_open` × `not_reopenable`.
*   **Rationale:** os testes pedem "o código certo".
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** procede.
*   ***Proposed Edit:***
    *   cada célula "não" da matriz recebe o código: `not_open` para editar, mover ou ganhar fora de `open`; `already_closed` para ganhar ou perder uma fechada; `not_closed` para reabrir uma aberta; `not_reopenable`; `locked`;
    *   nota abaixo da matriz: "Ordem das checagens: (1) `not_reopenable` na reabertura; (2) `locked`; (3) status. Assim, uma perdida pelo sistema e travada recusa a reabertura com `not_reopenable` (J4).";
    *   `changePipeline` para o mesmo funil não faz nada (como mover para a mesma etapa);
    *   `transfer` para o dono atual não faz nada; para um usuário inativo, recusa como dono inválido (ver A11).

### A8. "Perder sem motivo" se contradiz [`egm-implementation-readiness`] - Severity: Major
*   **Affected Scope:** linhas 150, 388, 1062, 1151 e 1192
*   **Discrepancy Description:** `int $lossReasonId` não aceita nulo, o request exige o campo e o item 43 espera o erro em `status`.
*   **Rationale:** os testes não passam do jeito que estão escritos.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** a saída que preserva a J3 ("a Action recusa: Informe o motivo da perda.") é a Action aceitar nulo.
*   ***Proposed Edit:***
    *   linha 388: `?int $lossReasonId`, e a Action recusa `reason_required` quando ele for nulo;
    *   item 39: `crm_loss_reason_id` `nullable|integer` no `LoseCrmDealRequest`, com a obrigatoriedade na Action;
    *   item 43: o erro de "perder sem motivo" sai no formato decidido em A3.

### A9. Conta de dinheiro em float [`egm-design`, `egm-implementation-readiness`, `egm-codebase-details`] - Severity: Major
*   **Affected Scope:** linhas 335-341, item 24 (1008), item 28 (1046), item 39 (1150)
*   **Discrepancy Description:** `round(quantity × unit_price)` com `decimal:2` (string) vira float: `0.29 × 50` dá 14, e não 15. A conta está em dois lugares.
*   **Rationale:** P-04.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** confirmado: o `MoneyHelper` já existe (`format`, `percentOf`, `fromReais`), e não há bcmath no projeto.
*   ***Proposed Edit:***
    *   novo item "`app/Support/MoneyHelper.php` (alterar): acrescenta `lineGross(string $quantity, int $unitPriceCents): int`". O método converte a quantidade para centésimos inteiros e devolve `intdiv(centésimos × unit_price + 50, 100)`, com arredondamento meio para cima, sem float;
    *   linha 338: `total_price = MoneyHelper::lineGross(quantity, unit_price) − discount`;
    *   `recalculateTotal` e o `after()` do request usam o helper;
    *   item 28: caso novo com `0.29 × 50 = 15`, e `1,5` → `1.5`;
    *   o `MoneyHelper` ganha teste no arquivo de teste dele, se existir, ou no `CrmDealServiceTest`.

### A10. "Desconto maior que o bruto" é conferido numa camada e testado em outra [`egm-implementation-readiness`, `egm-codebase-details`] - Severity: Major
*   **Affected Scope:** linhas 339, 1047, 1150 e 1194-1196
*   **Discrepancy Description:** a regra está só no Form Request, mas o teste é de service. O `moneyRequestValidator` não roda o `after()`. Num item de catálogo, `unit_price` pode faltar.
*   **Rationale:** o caso nunca falharia.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** confirmado: o `formRequest()` está em `tests/Pest.php:166`.
*   ***Proposed Edit:***
    *   a regra fica no Form Request e também no service (o service é chamado direto pela `proposta-no-funil` e pelos testes): o `storeItem` e o `updateItem` recusam com erro de validação em `discount`;
    *   no item 39, `unit_price` é opcional nos itens de produto e serviço, e o padrão é o `sell_value`; o `after()` usa o `sell_value` quando `unit_price` falta;
    *   o item 43 e a linha 1196 trocam `moneyRequestValidator`/`Validator` por `formRequest()` (`tests/Pest.php:166`) e esperam `ValidationException`.

### A11. Campos aceitos por request e quem escolhe o dono [`egm-design`, `egm-implementation-readiness`, `egm-codebase-details`, `egm-style`] - Severity: Major
*   **Affected Scope:** linhas 85, 501, 999-1006, item 39 (1139-1156), 583
*   **Discrepancy Description:** falta dizer o que cada request aceita, e o update poderia trocar o dono ou a etapa. As regras estão incompletas: data, `user_id`, `contact_id`, atividade, `stages.*`, os requests de mover, trocar de funil e transferir, e a unicidade dos nomes. "Até 150" não diz a unidade. Um só `CrmLookupRequest` não serve aos três endpoints. O dono válido tem três definições.
*   **Rationale:** a Zero-Decision Rule.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** procede. O item 24 já limita o `update` (linha 1002), mas o request não diz o mesmo.
*   ***Proposed Edit:*** o item 39 vira uma tabela por request, com campo, regra e mensagem. Pontos fixados:
    *   `StoreCrmDealRequest`:
        *   `title` obrigatório, até 150 caracteres;
        *   `priority` com `Rule::enum`, opcional, padrão `medium`;
        *   `expected_close_date` `nullable|date`;
        *   `contact_id` `exists` com `whereNull('deleted_at')`;
        *   `crm_pipeline_id` `exists`;
        *   `crm_stage_id` `nullable|exists`;
        *   `user_id` `nullable|exists`, aceito só com `crm.deal_owners.edit`;
        *   `items` opcional.
    *   `UpdateCrmDealRequest`: só `title`, `priority`, `expected_close_date` e `contact_id`, e qualquer outro campo é ignorado.
    *   `MoveCrmDealStageRequest`: `crm_stage_id` obrigatório.
    *   `ChangeCrmDealPipelineRequest`: `crm_pipeline_id` obrigatório.
    *   `TransferCrmDealRequest`: `user_id` obrigatório.
    *   Atividade:
        *   `type` com `Rule::enum`;
        *   `description` obrigatória, até 5000 caracteres;
        *   `due_date` `nullable|date`;
        *   `completed` `boolean`, só no update.
    *   Catálogos (se A5(b)):
        *   `name` até 100, único por tenant para funil e motivo;
        *   `stages.*.name`, `probability` e `color`;
        *   o `order` é calculado pelo service.
    *   Busca:
        *   `CrmContactLookupRequest` (`q` com pelo menos 3 caracteres);
        *   `CrmCatalogItemLookupRequest` (`type` com `Rule::enum` só `product/service`, e `q`);
        *   `owners` sem request.
    *   "Dono válido" vira um único método, `CrmLookupService::validOwnersQuery()`: usuário com `status` ativo, sem soft delete e com `crm.deals.edit`. O `store`, o `transfer` e o lookup usam esse método. A recusa é erro de validação em `user_id` (ver A3).

### A12. Os padrões por cargo não chegam ao tenant que ativa o CRM depois [`egm-design`, `egm-zoom-out`] - Severity: Major
*   **Affected Scope:** linhas 54, 185-190, 611-614 e 643
*   **Discrepancy Description:** o `applyCrmRoleDefaults` roda uma vez, na migration. Um tenant sem o módulo naquele momento não recebe os padrões quando o módulo é ativado depois.
*   **Rationale:** é a mesma falha que o problema 4 quer resolver.
*   ***AI Suggestion:*** PROPOSE FIX — **decisão do autor**
*   ***Justification:*** confirmado: hoje o módulo só é ligado na criação (`TenantService.php:62`), e a troca de plano passa pelo `sync`.
*   ***Opções:***
    *   **(a) Risco aceito.** Entra em Riscos: "Tenant que ativa o CRM depois do deploy não recebe os padrões por cargo. Risco aceito: o administrador concede na tela de cargos. Hoje o módulo só é ligado na criação do tenant (`TenantService.php:62`), que já aplica os padrões."
    *   **(b) Gancho na ativação.** Quando um módulo for ligado a um tenant existente, chamar `applyCrmRoleDefaults()` depois do `apply()`. Fica um arquivo a mais no plano (o ponto da troca de plano) e um teste.

### A13. O `down()` da migration de tenant usa o model `Permission` do Spatie [`egm-design`, `egm-zoom-out`, `egm-codebase-details`] - Severity: Major
*   **Affected Scope:** linhas 609 e 940, item 44 (1202-1204)
*   **Discrepancy Description:** contradiz a Alternativa G, a V6 e a P-05, e põe um quarto arquivo no grep da V6.
*   **Rationale:** D-01: a constituição vence o exemplo das convenções.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** confirmado: `2026_12_04_100002_sync_services_permissions_and_remove_billable.php:37` usa `DB::table('permissions')->whereIn('name', …)->delete()`, e as ligações saem pela FK em cascata.
*   ***Proposed Edit:*** linhas 609 e 940: "`down()`: `DB::table('permissions')->whereIn('name', [as 12])->delete()` (as ligações em `role_has_permissions` saem pela FK em cascata) e `forgetCachedPermissions()`, como `2026_12_04_100002_sync_services_permissions_and_remove_billable.php`. Sem o model do Spatie (V6, P-05)."

### A14. `crm.all_deals.view` dá escrita sem dizer [`egm-design`, `egm-zoom-out`] - Severity: Major
*   **Affected Scope:** linhas 82-85, 594 e 687-694
*   **Discrepancy Description:** com `crm.deals.edit` e `crm.deals.delete`, a permissão deixa alterar e excluir as oportunidades de todos.
*   **Rationale:** quem concede "ver todas" não sabe que concede escrita.
*   ***AI Suggestion:*** PROPOSE FIX — **decisão do autor**
*   ***Justification:*** a P7 do brief decidiu que `all_deals` faz tudo o que o dono faz. O que falta é dizer isso.
*   ***Opções:***
    *   **(a) Rótulo e risco.** O rótulo vira "Oportunidades de todos (Visualizar e alterar)". Riscos: "Quem tem `crm.all_deals.view` e `crm.deals.edit`/`delete` altera e exclui as oportunidades de todos. Separar ver de alterar fica para quando houver o caso de uso."
    *   **(b) Permissão nova.** Entra `crm.all_deals.edit`, a 13ª, e a policy separa ver de alterar. Isso muda os padrões por cargo, a migration, os testes e as contagens (13 novas, 15 no total).

### A15. Dados pessoais na busca de contatos [`egm-design`, `egm-zoom-out`, `egm-codebase-details`] - Severity: Major
*   **Affected Scope:** linhas 497-503, 640-646, 770-773, item 33 e item 41
*   **Discrepancy Description:** com só `crm.*`, o Vendedor vê o telefone e o e-mail de todo o tenant. O lookup não tem rate limit, ao contrário de `throttle:documents-lookup` (`routes/tenant.php:285`, `AppServiceProvider.php:39`). O `storeQuick` revela se um CPF está cadastrado e a quem pertence.
*   **Rationale:** P-08.
*   ***AI Suggestion:*** PROPOSE FIX (a saída de dados tem uma resposta só; o rate limit é **decisão do autor**)
*   ***Justification:*** o campo de contato do mock é só o nome. Nenhum consumidor usa telefone nem e-mail da busca.
*   ***Proposed Edit (comum):***
    *   a saída de `tenant.crm.lookups.contacts` passa a ser `id`, `name`, `type` e `document_masked`;
    *   Riscos: "Um CPF/CNPJ completo no `storeQuick` revela se o contato existe e o nome dele. Risco aceito: é o que evita contato duplicado (P13)."
*   ***Opções do rate limit:***
    *   **(a) Com limite:** um limiter `crm-lookup` no `AppServiceProvider` (30 por minuto por usuário, como `documents-lookup`), aplicado aos lookups e ao `tenant.crm.contacts.store`. Entra `app/Providers/AppServiceProvider.php` na lista de arquivos, e o `CrmRoutesTest` confere o `throttle:crm-lookup`.
    *   **(b) Sem limite:** uma linha em Riscos dizendo que a busca não tem limite e por quê.

### A16. A máscara de CPF/CNPJ duplica o `DocumentMaskHelper` [`egm-zoom-out`, `egm-codebase-details`] - Severity: Major
*   **Affected Scope:** linha 499 e item 33 (1090)
*   **Discrepancy Description:** o design inventa a máscara "4 últimos dígitos". O projeto já tem `DocumentMaskHelper::mask()`.
*   **Rationale:** duas regras de máscara para o mesmo dado deixam montar o documento inteiro cruzando as telas.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** confirmado em `app/Support/DocumentMaskHelper.php:12-21`.
*   ***Proposed Edit:***
    *   linha 499: `document_masked` (`DocumentMaskHelper::mask()`: `***.456.789-**` ou `**.345.678/****-**`);
    *   item 33: "A máscara é a do `DocumentMaskHelper::mask()`.";
    *   em "Decisões do autor", ajuste ao brief: "a P13 pedia os 4 últimos dígitos; o plano usa a máscara que o projeto já tem."

### A17. O histórico fica com IDs apagáveis e sem formato definido [`egm-design`, `egm-comprehension`, `egm-zoom-out`, `egm-implementation-readiness`] - Severity: Major
*   **Affected Scope:** linhas 296-298, 413-425 e item 29 (1065)
*   **Discrepancy Description:** etapas e funis podem ser apagados. O `reopened` junta dois valores num campo só. O formato das datas e do `trigger_type` não está definido. A `lost_note` some na reabertura.
*   **Rationale:** o `detail()` precisa mostrar "de X para Y", e a integração depende do `trigger_type`.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** procede. O `getMorphClass()` já é usado em `ProposalDocumentService.php:66`.
*   ***Proposed Edit:*** a tabela do histórico passa a dizer:
    *   `created`: — → nome da etapa;
    *   `stage_changed`: nome → nome;
    *   `pipeline_changed`: nome → nome;
    *   `owner_changed`: nome do dono → nome do dono;
    *   `won` / `lost`: — → data e hora em ISO-8601 UTC;
    *   `reopened`: `from_value` = `"<status anterior>|<ISO-8601 de won_at ou lost_at>"`, `to_value` = `open`;
    *   `locked`: — → `locked_reason`.

    A tabela ganha duas notas:
    *   "Os valores guardam o nome da época, como a cópia do motivo, para o histórico sobreviver à exclusão de etapa, funil ou usuário. `trigger_type` é o `getMorphClass()` do registro (`ProposalDocumentService.php:66`)."
    *   "A `lost_note` é descartada na reabertura (P21)."

### A18. As métricas estão ambíguas [`egm-comprehension`, `egm-design`] - Severity: Major
*   **Affected Scope:** linhas 443-447 e 371
*   **Discrepancy Description:** a escala de `conversion_rate` não está definida, nem se as fechadas excluídas entram na conta.
*   **Rationale:** é parte do contrato da 003, e o Vendedor poderia excluir as próprias perdas para melhorar a taxa.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** o brief mostra "34,8%".
*   ***Proposed Edit:***
    *   linha 443: "percentual de 0 a 100 com uma casa decimal (ex.: `34.8`), ou `null` sem fechamentos";
    *   nova linha abaixo da tabela: "As oportunidades excluídas (soft delete) contam nas métricas de fechamento: excluir uma perda não melhora a conversão. As métricas de abertas ignoram as excluídas."

### A19. O read model deixa lacunas [`egm-implementation-readiness`, `egm-codebase-details`, `egm-style`] - Severity: Major
*   **Affected Scope:** linhas 509-516, itens 32, 33, 35 e 40 (1169)
*   **Discrepancy Description:**
    *   `contacts` não tem `name`, e não está dito de qual coluna sai cada chave de saída;
    *   o dono excluído sai nulo;
    *   o que o `list` devolve não está definido;
    *   as chaves de `items`, `activities` e `histories` no `detail` não estão definidas.
*   **Rationale:** a Zero-Decision Rule.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** confirmado: `Contact` tem `name_corporatereason` e `fantasy_name` (`app/Models/Contact.php:15-23`).
*   ***Proposed Edit:*** em "Contrato com a 003", um parágrafo de origem das chaves:
    *   `contact_name` ← `name_corporatereason`;
    *   `contact_phone` ← `phone`;
    *   `user_name` ← `users.name`, carregado com `withTrashed()`, mais `user_is_active` (falso se excluído ou inativo, P17).

    Também entram:
    *   `list` devolve `pipelines`, `stages` e `metrics` como o `board`, e o funil padrão vale quando falta `pipeline_id`;
    *   chaves de `items`: `id`, `item_type`, `product_id`, `service_id`, `name`, `quantity`, `unit_price`, `discount` e `total_price`;
    *   chaves de `activities`: `id`, `type`, `type_label`, `description`, `due_date`, `completed_at`, `user_id` e `user_name`;
    *   chaves de `histories`: `event`, `source`, `user_name`, `from_value`, `to_value`, `loss_reason_name` e `created_at`;
    *   a busca e o `storeQuick` usam `name_corporatereason`; a busca procura em `name_corporatereason`, `fantasy_name` e nos dígitos de `cpf_cnpj`, como `AccountService::searchContact`;
    *   o formulário rápido grava o nome em `name_corporatereason`.

### A20. O teste de isolamento da J7 supõe 404 para o ID do outro tenant [`egm-design`, `egm-implementation-readiness`] - Severity: Major
*   **Affected Scope:** linhas 192-196, 432 e 1124
*   **Discrepancy Description:** cada banco tem o próprio auto-increment, e o ID 1 existe em T1 e em T2.
*   **Rationale:** o teste passaria pelo motivo errado.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** procede. O `createTenant()` está em `tests/Pest.php:81`.
*   ***Proposed Edit:***
    *   J7: "**Quando** o service de leitura, as buscas e as Actions rodam em T1. **Então** só os títulos de T1 aparecem, e um ID maior que o maior ID de T1 (que existe em T2) dá 'não encontrado'.";
    *   linha 432: "Uma oportunidade de outro tenant está em outro banco: o ID consultado em T1 só encontra registros de T1.";
    *   item 37: "J7, com `createTenant()` para o segundo tenant."

### A21. O `try/catch (\Throwable)` engole 403 e 404, e falta o finder [`egm-implementation-readiness`, `egm-codebase-details`] - Severity: Major
*   **Affected Scope:** item 40 (1158-1171) e item 25
*   **Discrepancy Description:** não está dito quem carrega a oportunidade, e a §5 proíbe Eloquent no controller. A `AuthorizationException` e a `ModelNotFoundException` virariam `Log::error`.
*   **Rationale:** a J5 e a J7 dependem do 403 e do 404.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** o padrão do projeto é `Gate::authorize` fora do `try`, como em `TenantProposalApplicantController.php:23`.
*   ***Proposed Edit:***
    *   item 24 ganha `findById(int $id, Tenant): CrmDeal`; o `CrmActivityService` ganha `findById(int $id, Tenant): CrmActivity`;
    *   item 40: "O controller chama `findById` e `Gate::authorize` antes do `try`. Dentro do `try`, a ordem dos `catch` é: as exceções de domínio (A3); depois `\Throwable` com log."

### A22. Há funcionalidade sem teste [`egm-implementation-readiness`, `egm-style`] - Severity: Major
*   **Affected Scope:** itens 28-31 e o ponto de checagem da Fase 3
*   **Discrepancy Description:** faltam testes para:
    *   o `CrmActivityService`;
    *   a criação com outro dono;
    *   o `storeStage`;
    *   o `toggleActive`;
    *   o lookup de donos inativos.

    Os motivos de perda estão dentro do `CrmPipelineServiceTest`.
*   **Rationale:** P-09.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** procede.
*   ***Proposed Edit:***
    *   novo item `tests/Feature/CrmActivityServiceTest.php` (store em qualquer status e com trava; `completed` liga e limpa `completed_at`; soft delete);
    *   no item 28, "criar com `user_id` de outro dono, com e sem `crm.deal_owners.edit`, e com dono inativo";
    *   novo `tests/Feature/CrmLossReasonServiceTest.php` (se A5(b)), com os casos de motivo que hoje estão no item 30 e o `toggleActive`;
    *   no item 30, `storeStage` com `order = max + 1`;
    *   no item 38, "donos inativos ou excluídos ficam fora";
    *   os arquivos novos entram no ponto de checagem da Fase 3.

### A23. A verificação usa comandos errados [`egm-codebase-details`, `egm-implementation-readiness`, `egm-comprehension`] - Severity: Major
*   **Affected Scope:** linhas 634, 1198, 1222 e 1225
*   **Discrepancy Description:** o `migrate` sem `--path` não roda a migration central, e `tenants:migrate-rollback` não existe. O comando de rotas sem permissão da §8 não está escrito.
*   **Rationale:** a verificação enganaria.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** confirmado: o comando é `tenants:rollback` (`vendor/stancl/tenancy/src/Commands/Rollback.php:21`), e a convenção §12 manda `--path=database/migrations/central`.
*   ***Proposed Edit:***
    *   linhas 634 e 1222: `vendor/bin/sail artisan migrate --path=database/migrations/central`;
    *   linha 1222: `vendor/bin/sail artisan tenants:rollback --step=N` (N = número de migrations de tenant desta feature), e depois `tenants:migrate`. A migration central também é revertida, com `migrate:rollback --path=database/migrations/central --step=1`, e reaplicada;
    *   linhas 1198 e 1225: trocar "o comando de rotas sem permissão da §8" pela citação exata da §8 (`docs/convencoes_de_desenvolvimento.md`, a linha com `route:list --json`).

### A24. O seeder está subespecificado e se contradiz [`egm-zoom-out`, `egm-comprehension`, `egm-codebase-details`] - Severity: Major
*   **Affected Scope:** linha 518, item 36 (1106-1114) e linha 1226
*   **Discrepancy Description:** a linha 518 diz que o seeder usa os seeders existentes, e o item 36 diz que cria os próprios dados. O mock tem etapas e prioridades que não existem no funil novo. O plano não diz se o seeder pode rodar de novo. O `board` não devolve a ganha.
*   **Rationale:** D-01: uma fonte só.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** confirmado: o `TenantUserSeeder` cria só um Administrador, e o `TenantContactSeeder` cria 1000 contatos aleatórios, sem os nomes do mock.
*   ***Proposed Edit:***
    *   a linha 518 passa a remeter ao item 36;
    *   no item 36:
        *   os contatos são criados com `firstOrCreate` por `cpf_cnpj`, e os dois Vendedores com `firstOrCreate` por `email`;
        *   a tabela deal a deal, com etapa (Prospecção → Negociação), prioridade (`alta` → `high`), status e itens livres que dão o `total_value` do mock;
        *   as atividades têm o dono da oportunidade como autor;
        *   a "Fechado / Ganho" do mock vira `status = won` em Negociação;
    *   linha 1226: "o `board` devolve as oportunidades abertas criadas pelo seeder, conferidas por um teste do seeder ou por `tinker`".

### A25. O plano não reusa o que já existe [`egm-codebase-details`, `egm-zoom-out`] - Severity: Major
*   **Affected Scope:** item 24 (1007), item 35 (1101-1104) e linha 407
*   **Discrepancy Description:** o plano não cita `Service::available()`/`isAvailable()` nem `ContactService::getContactByCpfCnpj`, e não diz que `restoreByDocument` exige `run` + `transaction`.
*   **Rationale:** é reuso, e a P-01.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** confirmado em `app/Models/Service.php:51-68` e `ContactService.php:84-91`.
*   ***Proposed Edit:***
    *   item 24: "Serviço disponível = `Service::isAvailable()`. O `Product` ganha `scopeAvailable()` e `isAvailable()` com a mesma regra (`status` e soft delete)", e o `Product.php` entra na lista de arquivos (já entra por B2);
    *   item 35: "usa `getContactByCpfCnpj` e `restoreByDocument`, dentro de `$tenant->run` → `DB::transaction`, como pede o PHPDoc de `restoreByDocument`";
    *   o PHPDoc do `storeQuick` diz que ele é o ponto de reuso da `proposta-no-funil`.

### A26. "Afastamentos de convenção" e "Riscos" incompletos [`egm-structural`, `egm-design`, `egm-zoom-out`] - Severity: Major
*   **Affected Scope:** linhas 56-60, 623-626, 640-646 e 664
*   **Discrepancy Description:** faltam os afastamentos da §2 (o frontend fica para a 003), da §7 (depende de A3) e da §8 (ações fora da lista). Há riscos fora da seção Riscos, sem formato.
*   **Rationale:** §15.5 e §15.6: só vale o que está nessas seções.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** procede, e o M15 do brief já pedia.
*   ***Proposed Edit:***
    *   em Afastamentos:
        *   "**§2, ponto 8 (frontend no mesmo ciclo).** As telas ficam para a 003 (R1, decisão 1).";
        *   "**§8, lista de ações.** As rotas usam ações de domínio (`stage`, `pipeline`, `win`, `lose`, `reopen`, `owner`, `default`, `reorder`, `toggle-active`, `lookups.*`) além de `store/update/destroy`, porque são operações próprias com regra e permissão.";
        *   §7 conforme A3(b), se for a opção escolhida;
    *   Riscos: cada entrada no formato "**Risco.** Impacto. *Mitigação:* … / *Risco aceito:* …". Entram o item livre fictício (Alternativa B) e o `hasQuote()` só testável na próxima feature (linha 60). Nas seções de origem fica só o ponteiro.

### A27. Ambiguidades de termo, ID e texto [`egm-style`, `egm-comprehension`, `egm-structural`, `egm-design`] - Severity: Major
*   **Affected Scope:** o documento todo; trechos abaixo
*   ***AI Suggestion:*** PROPOSE FIX (exceto A27.f, que é ESCALATE)
*   ***Proposed Edit:***
    *   **A27.a. "Trava":** a palavra fica reservada a `locked_at`. Nas linhas 229, 335, 384 e 644 e no item 24, o bloqueio do banco passa a se chamar "bloqueio de linha (`lockForUpdate`)". Linha 384: "Bloqueia a linha e confere que a oportunidade está aberta e sem trava."
    *   **A27.b. IDs:** a linha 7 ganha "Neste documento, `Pn` sem hífen é um padrão do `concepts_brief.md` (P2 a P23); `P-nn` com hífen é princípio da constituição". A mesma frase entra no início do Plano detalhado (linha 786). Os IDs não são renomeados.
    *   **A27.c. Linhas 1006 e 1016:** "vale em qualquer status, com ou sem trava".
    *   **A27.d. Linha 924:** "O PHPDoc desta migration registra que o comentário 'P-14 / V-15' da `2026_10_28_100002` está desatualizado. Aquela migration já foi aplicada e não é editada (P-06)."
    *   **A27.e. Item 46:** título "(alterar na conclusão, só se o autor pedir)". Corpo: "Na conclusão, pedir ao autor autorização para atualizar (D-02). Sem o pedido, nada muda." Se A2(b), o `cell_phone` entra no escopo.
    *   **A27.f.** Ver ESCALATE abaixo.
    *   **A27.g. Diagrama de estados (351-361):** fica só com as setas de status, sem condições. A nota passa a dizer: "As condições de trava e de motivo estão na matriz, que prevalece."
    *   **A27.h. Tabela "Decisões do autor":** corrigir o P13, que fica em "Cadastro rápido de contato" e "Buscas". Usar os títulos exatos ("Banco do tenant: estrutura"). Uma linha diz: "Os demais padrões (P2, P3, P12, P16, P18, P23) estão citados no texto onde se aplicam."
    *   **A27.i. Alternativas D e J:** D: "Rejeitada pelo autor: o vendedor não tem os dados do Financeiro, e a automação lançaria em dobro com a `proposta-financeiro` (decisão 11)." J: "Rejeitada pelo autor: com um único uso previsto, a Action editada pela `proposta-no-funil` é mais simples que um registro no container (P10)." O link para as decisões do brief entra uma vez, no início da seção.
    *   **A27.j. Cargos e middleware (linha 522):** "`RedirectProposalRestrictedUsersMiddleware` manda para Documentações os usuários de cargo externo (Parceiro, Cliente, Vendedor do imóvel). O Vendedor do CRM é o `RolesEnum::SELLER`, de cargo interno, e passa por ele." A linha 616 ganha o valor do enum de cada cargo (Gestor = `MANAGER`, Vendedor = `SELLER`, Analista = `ANALYST`).
    *   **A27.k. Volume e índices (777-778):** "As métricas são cinco agregações por funil, aceitáveis para o volume esperado. Premissa do autor: de centenas a poucos milhares de oportunidades por tenant. Acima de 2000 abertas num funil, rever a paginação do quadro e os índices."

---

## Item ESCALATE

### A27.f. "Leva horas neste ambiente" contradiz os ~9 min da §11 [`egm-style`] - Severity: Major
*   **Affected Scope:** [Line 1224](specs/002-crm-funil-vendas/design.md#L1224)
*   **Discrepancy Description:** as convenções §11 falam em cerca de 9 minutos.
*   ***AI Suggestion:*** ESCALATE
*   ***Justification:*** o revisor não tinha como saber, porque a evidência está fora de qualquer arquivo que ele podia ler: neste ambiente local (WSL2 em disco rígido), a suíte completa leva horas. Isso é conhecimento seu, registrado na memória do agente, não no repositório.
*   ***Proposed Edit:*** se você confirmar: "Roda em segundo plano, porque neste ambiente local (WSL2 em disco rígido) leva horas; a §11 registra cerca de 9 min num ambiente comum."

---

## 🟢 Nits

| Item | Sugestão | Edição |
| --- | --- | --- |
| N1. Assinaturas duplicadas e divergentes | PROPOSE FIX | "Actions e services" fica com os papéis; as assinaturas ficam só nos itens 21-27, com tipo de retorno; `metrics(User, CrmPipeline, Tenant)`; PHPDoc da P-01 no `record` |
| N2. Unique em (`crm_pipeline_id`, `order`) | PROPOSE FIX | índice simples; o `reorderStages` regrava em transação com `lockForUpdate` nas etapas do funil, como `StageService::moveTo`; sai a frase dos valores temporários (só se A5(b)) |
| N3. Padrões por cargo por dois caminhos | PROPOSE FIX | o `applyRoleDefaults()` chama o `applyCrmRoleDefaults()`; o `crmRoleDefaults()` fica privado |
| N4. Permissões e contagens | PROPOSE FIX | "12 novas, que com as 2 existentes somam 14"; "cinco campos de métrica"; uma linha sobre por que `crm.loss_reasons.view` nasce já (evita outro par de migrations na 003) |
| N5. Problema 1 e tempo verbal | PROPOSE FIX | problema 1: "O módulo entra no plano, mas não grava dados. Esta feature prepara o backend; o problema só deixa de existir com a 003."; linha 58: "é exercitado só pelos testes"; linha 773: "tem teste (J7, P-01)" |
| N6. Identificadores sem definição | PROPOSE FIX | meia frase para `sharedTenant()` (o tenant compartilhado da suíte, `tests/Pest.php:69`), `RN-CAD-01` (documento só com dígitos, `app/Models/Contact.php`), `forTenant` (permissões dos módulos do plano) e o retorno de `hasModule` (`['products' => bool, 'services' => bool]`) |
| N7. Seed do funil padrão | PROPOSE FIX | caso "outro funil já padrão": o funil `default` é removido, outro é marcado como padrão e a migration roda de novo (simula reexecução depois de rollback); `board()` sem funil padrão usa o funil de menor `id` |
| N8. Matriz e jornadas (legenda, Então) | DECLINE | a legenda entra junto com A7 e A27.g; separar os "Então" é cosmético |
| N9. Diagrama, links e títulos | PROPOSE FIX | "Padrões por cargo" vira H4; o diagrama de fluxo ganha `ContactService::storeQuick` e `CrmDealPolicy` |
| N10. Colunas e factories | DECLINE, exceto: `loss_reason_code` string(50) e `loss_reason_name` string(100); sai o `HasFactory` do `CrmDealHistory` (não tem factory) | — |
| N11. Plano e pontos de checagem | PROPOSE FIX | o ponto de checagem da Fase 1 roda o `ClientServiceTest` (por causa do `hasRemainingRoles`); o caso das 23h30 diz "conta no mês de São Paulo, não no mês UTC"; o item 43 diz "item de produto sem `product_id`, ou item livre com `product_id`"; o autor de uma atividade precisa ver a oportunidade (`view`) para editá-la (ver A1) |
| N12. Estilo pt-BR | DECLINE | coloquialismos e números por extenso; corrigidos de passagem só nos trechos que outras edições já reescrevem |
