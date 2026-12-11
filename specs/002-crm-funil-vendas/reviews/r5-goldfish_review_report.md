Status: resolved (auto accept: 23 PROPOSE FIX aplicados em 2026-12-11)

# Goldfish Annotated Review Report (r5)

**Target:** `specs/002-crm-funil-vendas/design.md` (linhas 947–1658, "## Plano de implementação detalhado")
**Fonte:** [r5-implementation_readiness_report.md](r5-implementation_readiness_report.md) (achados C1 a C23).

**Resumo da classificação:** 23 PROPOSE FIX, 0 CONTEST, 0 ESCALATE, 0 DECLINE. Todos os achados conferem com o texto atual e com o código: `app/Models/User.php:16` (`SoftDeletes`) e `app/Http/Controllers/TenantApplicantLookupController.php:27,29` (o envelope e o `getMessage()` no log). Nenhum reabre uma decisão da lista de decisões fechadas. A única decisão nova é o envelope JSON das buscas (C2). A proposta segue o padrão do cadastro rápido (`{contact: …}`) e do molde (`{applicant: …}`).

## Prioritized Findings & AI Suggestions

### [Issue 1] [`egm-codebase-details`, `egm-style`] - Severity: Major (C1)
*   **Affected Scope:** [Lines 1246-1255](../design.md#L1246-L1255) (item 28); relacionadas 1309 e 400.
*   **Discrepancy Description:** As checagens de módulo, de disponibilidade e de `sell_value` têm como sujeito os três métodos de item. Lidas ao pé da letra, elas impedem alterar ou remover um item cujo produto ficou indisponível, cujo `product_id` está nulo ou cujo módulo foi desligado.
*   **Rationale:** A 400 diz que o item existente "continua com a sua cópia". Os casos do item 32 só cobrem o "adicionar".
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** O texto admite duas leituras, e uma delas contradiz a especificação. A correção é só de texto e não muda a regra.
*   ***Proposed Edit:***
    *   Location: item 28, bullets 1249–1251, e item 32, linha 1309.
    *   Change: os bullets 1249–1251 passam a começar com "no `store` (itens embutidos) e no `storeItem`, …"; entra o bullet novo "o `updateItem` e o `deleteItem` não conferem o módulo nem recarregam o produto ou o serviço: o item mantém a cópia de nome e de preço, mesmo com o produto indisponível, com `product_id` nulo ou com o módulo desligado". A 1309 passa a ser: "produto indisponível recusado no `storeItem`; o `updateItem` e o `deleteItem` funcionam num item cujo produto ficou indisponível ou tem `product_id` nulo, e num item de serviço com o módulo `services` desligado".

### [Issue 2] [`egm-implementation-readiness`, `egm-codebase-details`] - Severity: Major (C2)
*   **Affected Scope:** [Line 1576](../design.md#L1576) (item 47); relacionadas 1571–1574 e 1613.
*   **Discrepancy Description:** As buscas não têm o envelope JSON nem o tratamento de erro definidos, e o molde citado registra `getMessage()` no log (V8).
*   **Rationale:** O envelope faz parte do contrato com a 003. A ordem de `catch` termina em `back()`, que não serve para JSON.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** Deixar o envelope em aberto faz quem implementa escolher o contrato. Copiar o molde traz a V8 para o CRM.
*   ***Proposed Edit:***
    *   Location: item 47, linha 1576; item 50, linha 1613.
    *   Change: a 1576 passa a dizer que o `TenantCrmLookupController` devolve `response()->json(['contacts' => [...]])`, `['items' => [...]]` e `['owners' => [...]]`, com as chaves de "Buscas (P13)". A `ValidationException` é relançada (422). Uma falha inesperada faz o mesmo `Log::error` da ordem dos `catch` (sem `getMessage()`; a V8 do `TenantApplicantLookupController` não é copiada) e devolve status 500 com `{message: '<mensagem em pt-BR>'}`. A 1613 passa a ser: "a busca de contatos responde `{contacts: [...]}`, sem documento, telefone nem e-mail".

### [Issue 3] [`egm-implementation-readiness`] - Severity: Major (C3)
*   **Affected Scope:** [Line 1376](../design.md#L1376) (item 38); relacionadas 605–606 e 499.
*   **Discrepancy Description:** O `user_name` do autor de uma atividade e do ator do histórico sai nulo quando o usuário foi excluído, porque o `User` tem `SoftDeletes` e só o dono é carregado com `withTrashed()`.
*   **Rationale:** O `detail` quebra ou mostra o nome vazio, contra a promessa da 499.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** Confirmado em `app/Models/User.php:16`.
*   ***Proposed Edit:***
    *   Location: item 38, linha 1376; item 43, depois da linha 1446.
    *   Change: na 1376, "o dono, o autor das atividades e o ator do histórico (todos com `withTrashed()`) e o contato vêm com `with` de colunas; no histórico, `user_name` é nulo só quando `source = system`". Caso novo no item 43: "uma atividade e um evento de histórico de um usuário excluído trazem o `user_name` dele no `detail`".

### [Issue 4] [`egm-style`, `egm-implementation-readiness`] - Severity: Major (C4)
*   **Affected Scope:** [Line 1442](../design.md#L1442) (item 43).
*   **Discrepancy Description:** Sem `status`, a `list` filtra `open`, e um funil desativado não tem abertas. Por isso, o caso "traz as fechadas dele" fica ambíguo.
*   **Rationale:** Há duas leituras (o teste manda o status, ou o funil inativo anula o padrão), e só a primeira está escrita na especificação.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** A 601 e a 613 sustentam a primeira leitura; basta escrevê-la no caso.
*   ***Proposed Edit:***
    *   Location: linha 1442.
    *   Change: "a `list` com o `pipeline_id` de um funil desativado e `status = won` (e depois `status = lost`) traz as fechadas dele, com `stages` e `metrics` do padrão; sem `status`, vale o padrão `open`, e `deals` vem vazio".

### [Issue 5] [`egm-style`] - Severity: Major (C5)
*   **Affected Scope:** [Line 1593](../design.md#L1593) (item 49).
*   **Discrepancy Description:** "Uma só `permission:crm.*`" é ambíguo para as duas buscas com `crm.deals.create|crm.deals.edit`.
*   **Rationale:** Um teste que valide o valor contra o padrão de uma permissão só falha nessas duas rotas.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** Só texto.
*   ***Proposed Edit:***
    *   Location: linha 1593.
    *   Change: "toda rota `tenant.crm.*` tem `Authenticate` e um só middleware `permission:`, cujo valor lista só permissões `crm.*`; as buscas de itens e de contatos levam duas, separadas por `|` (item 48)".

### [Issue 6] [`egm-style`] - Severity: Major (C6)
*   **Affected Scope:** [Line 1611](../design.md#L1611) (item 50) e [Line 1357](../design.md#L1357) (item 37).
*   **Discrepancy Description:** O "terceiro" da J9 não tem setup. Se ele não vê a oportunidade, a negação vem do `view`, e o ramo "autor ou `crm.all_deals.edit`" fica sem teste.
*   **Rationale:** É o mesmo defeito da r4 B1.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** Só texto.
*   ***Proposed Edit:***
    *   Location: linhas 1357 e 1611.
    *   Change: "um terceiro que vê a oportunidade por `crm.all_deals.view`, sem `crm.all_deals.edit` e que não é o autor" nas duas linhas.

### [Issue 7] [`egm-codebase-details`, `egm-implementation-readiness`] - Severity: Nit (C7)
*   **Affected Scope:** [Lines 1461-1465](../design.md#L1461-L1465) (item 44).
*   **Discrepancy Description:** Os dois tenants começam o auto-increment em 1, e o caso pede um ID que exista só em T2.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** Sem o setup, o caso J7 não tem como ser montado.
*   ***Proposed Edit:*** na 1461, acrescentar "T2 ganha uma segunda oportunidade, e o último caso usa o ID dela".

### [Issue 8] [`egm-codebase-details`] - Severity: Nit (C8)
*   **Affected Scope:** [Line 1313](../design.md#L1313) e [Lines 1324-1326](../design.md#L1324-L1326).
*   **Discrepancy Description:** Os testes não dizem qual model passar de gatilho.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** O `createProposal()` já existe em `tests/Pest.php`.
*   ***Proposed Edit:*** na 1313, "`lock` grava o histórico com o gatilho (uma proposta de `createProposal()`; `trigger_type = (new Proposal)->getMorphClass()` e `trigger_id = $proposal->id`)"; no item 33, um caso que diz que o gatilho do `handleBySystem` é uma proposta de `createProposal()`, com as mesmas asserções.

### [Issue 9] [`egm-style`] - Severity: Nit (C9)
*   **Affected Scope:** [Line 1373](../design.md#L1373).
*   **Discrepancy Description:** `findOrFail($pipelineId)` aparece sem "quando informado".
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** "com `pipeline_id` informado, o `board()` e o `metrics()` carregam o funil com `CrmPipeline::active()->findOrFail($pipelineId)`; sem ele, o `board()` usa o funil padrão. A `list()` usa `CrmPipeline::findOrFail` no filtro, e as chaves `stages` e `metrics` vêm do funil padrão quando o filtrado está inativo".

### [Issue 10] [`egm-style`] - Severity: Nit (C10)
*   **Affected Scope:** [Line 1336](../design.md#L1336).
*   **Discrepancy Description:** "Todos os casos da P11" ainda inclui o "último funil", que a r4 A6 retirou.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** "as recusas de exclusão do item 26, na ordem dele: …".

### [Issue 11] [`egm-style`] - Severity: Nit (C11)
*   **Affected Scope:** linhas [1519](../design.md#L1519), [1567](../design.md#L1567) e [1604](../design.md#L1604).
*   **Discrepancy Description:** Três listas diferentes de "rotas sem request".
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** na 1519, "As rotas sem corpo não têm request (lista no item 47)."; na 1604, "nas rotas sem request (lista no item 47), o helper usa …".

### [Issue 12] [`egm-style`] - Severity: Nit (C12)
*   **Affected Scope:** [Line 1384](../design.md#L1384).
*   **Discrepancy Description:** A permissão da rota aparece no item do service, e só numa das duas buscas.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** remover "A rota aceita `crm.deals.create` ou `crm.deals.edit`, porque a busca serve à criação e à edição;" (a regra está na 584 e no item 48).

### [Issue 13] [`egm-style`] - Severity: Nit (C13)
*   **Affected Scope:** [Line 1400](../design.md#L1400).
*   **Discrepancy Description:** "Se só existe um contato excluído" tem duas leituras.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** "se não há contato ativo, mas há um excluído com o documento (…)".

### [Issue 14] [`egm-style`] - Severity: Nit (C14)
*   **Affected Scope:** [Line 1568](../design.md#L1568).
*   **Discrepancy Description:** Não está claro se "quando o recurso é uma oportunidade" vale para as rotas de item e para `activities.store`.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** "Nas rotas em que `{id}` é uma oportunidade (inclusive as de item e `activities.store`), …".

### [Issue 15] [`egm-style`] - Severity: Nit (C15)
*   **Affected Scope:** [Line 1248](../design.md#L1248).
*   **Discrepancy Description:** Falta a ordem entre o carregamento do item e as checagens de status e de trava.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** "depois das checagens de status e de trava, o `updateItem` e o `deleteItem` carregam o item por …".

### [Issue 16] [`egm-style`] - Severity: Nit (C16)
*   **Affected Scope:** [Line 1257](../design.md#L1257).
*   **Discrepancy Description:** O `lock` não diz qual recusa vem primeiro.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** "Primeiro, um `$reason` com mais de 255 caracteres lança `InvalidArgumentException` (…); depois, uma oportunidade já travada é recusada com `locked`."

### [Issue 17] [`egm-style`] - Severity: Nit (C17)
*   **Affected Scope:** [Line 1306](../design.md#L1306).
*   **Discrepancy Description:** O objeto de "editar, mover, incluir, alterar ou excluir item" é ambíguo.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** "editar a oportunidade, movê-la de etapa, ou incluir, alterar ou excluir um item numa oportunidade ganha (`not_open`) ou travada (`locked`) é recusado pelo service".

### [Issue 18] [`egm-style`] - Severity: Nit (C18)
*   **Affected Scope:** [Line 1650](../design.md#L1650).
*   **Discrepancy Description:** A Verificação repete, com "mais", arquivos que já estão nos pontos de checagem.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** "**Testes da feature:** todos os arquivos dos pontos de checagem das Fases 1 a 5 (a Fase 1 inclui `ClientServiceTest`, `EmployeeServiceTest` e `SupplierServiceTest`, por causa do `hasRemainingRoles`)".

### [Issue 19] [`egm-implementation-readiness`] - Severity: Nit (C19)
*   **Affected Scope:** [Line 1443](../design.md#L1443).
*   **Discrepancy Description:** O caso não diz como simular a query string, já que o service é chamado direto.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** acrescentar "(o teste troca o request do container por `Request::create('/?status=open&q=x')` antes da chamada e confere que `$deals->url(2)` traz os parâmetros)". O texto não diz qual chave da resposta guarda o paginador, porque o contrato já fixa `deals`.

### [Issue 20] [`egm-implementation-readiness`] - Severity: Nit (C20)
*   **Affected Scope:** [Line 1016](../design.md#L1016) e [Line 1173](../design.md#L1173).
*   **Discrepancy Description:** A substituição de `:motivo` não tem a assinatura de `message()`.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** na 1016, "`CrmTransitionRefusalEnum::message(array $replace = []): string` …"; na 1173, "substituições opcionais (`array $replace`, por exemplo `['motivo' => $deal->locked_reason]`)".

### [Issue 21] [`egm-implementation-readiness`] - Severity: Nit (C21)
*   **Affected Scope:** [Line 1282](../design.md#L1282).
*   **Discrepancy Description:** O método do Carbon que gera o ISO-8601 com `Z` não está fixado.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Justification:*** Não reabre o formato `status|ISO`, só nomeia o método que o cumpre.
*   ***Proposed Edit:*** no item 30, "as datas de `won`, `lost` e `reopened` são gravadas com `->utc()->toIso8601ZuluString()`".

### [Issue 22] [`egm-implementation-readiness`] - Severity: Nit (C22)
*   **Affected Scope:** [Line 1383](../design.md#L1383).
*   **Discrepancy Description:** "Tira a máscara" não define quais caracteres são máscara.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** "remove de `q` os `.`, `-`, `/` e espaços; se o resto tem só dígitos (`ctype_digit`), 11 ou 14 deles, …".

### [Issue 23] [`egm-implementation-readiness`] - Severity: Nit (C23)
*   **Affected Scope:** [Line 1585](../design.md#L1585) e [Lines 1592-1598](../design.md#L1592-L1598).
*   **Discrepancy Description:** O `whereNumber` do item 48 não tem teste.
*   ***AI Suggestion:*** PROPOSE FIX
*   ***Proposed Edit:*** caso novo no item 49: "toda rota `tenant.crm.*` com `{id}` ou `{itemId}` restringe o parâmetro a dígitos (`$route->wheres['id'] === '[0-9]+'`)".

**Fora da faixa (aplicado depois da resolução):** a especificação, na linha 355, listava os métodos do `CrmDeal` sem o `isVisibleTo()`, que os itens 10 e 31 usam. A pedido do autor, a linha passou a listar `isVisibleTo(User)` (commit `87940cc`), depois do commit que marcou a feature como Aprovada (`af83ac2`). O autor decidiu, em 2026-12-11, tratar essa correção como parte da resolução da r5, e não como mudança pós-aprovação (convenções §15.5). Motivo: o ajuste veio de uma observação deste relatório, só alinha a especificação ao plano já revisado e não muda nenhuma regra. O status continua Aprovada, sem `egm-review-loop`.
