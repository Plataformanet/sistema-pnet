# Relatório anotado da revisão (rodada 4)

Status: resolved

**Resolução (2026-12-11):** o autor respondeu "auto accept". Todas as edições PROPOSE FIX foram aplicadas, com as opções da coluna "Proposta" da tabela de escolhas. Os itens e trechos marcados como DECLINE não foram aplicados e ficam registrados aqui como recusa, para não voltarem na próxima rodada.

**Alvo:** `specs/002-crm-funil-vendas/design.md` (arquivo inteiro: linhas 1 a 954 da especificação e 955 a 1657 do plano).

**Entrada:** as ações de [`r4-consolidated_review_report.md`](r4-consolidated_review_report.md). Cada item abaixo é uma ação consolidada (B, A, N), com os achados brutos que ela junta.

**Categorias:**
- **PROPOSE FIX:** a crítica vale, e a edição está proposta.
- **CONTEST:** a crítica está errada, com evidência que o revisor podia ler.
- **ESCALATE:** a crítica está errada, mas a evidência está fora dos arquivos do revisor.
- **DECLINE:** é Nit e fica registrado, sem edição.

**Resumo:**

| Categoria | Itens |
| --- | --- |
| PROPOSE FIX | B1, A1 a A11; dos Nits, N1 a N6 e parte de N7 a N11 |
| CONTEST | nenhum |
| ESCALATE | nenhum |
| DECLINE | o resto de N7 a N11 (lista em cada item) |

**Recusas anteriores revistas.** Os revisores da r4 leram só os consolidados, e não o `r3-goldfish_review_report.md`. Por isso, alguns achados repetem Nits que a r3 recusou. Esta rodada revê três dessas recusas, porque o motivo registrado na r3 não se sustenta:
- **`findTrashedByDocument()` (N5).** A r3 recusou o reuso porque o método é privado. Mas o `storeQuick` fica na mesma classe (`ContactService`), então o método privado pode ser chamado.
- **`whereNumber` (N9).** A r3 recusou. Com as assinaturas `int $id` que A8 fixa, `/crm/deals/abc` vira `TypeError` (500), e por isso a restrição passa a ser necessária.
- **Funil inexistente ou inativo no `board` (A9).** A r3 tratou como decisão da 003. Mas o `CrmDealQueryService`, que monta o contrato, é da 002, e o item 43 já testa o `board`.

As outras recusas da r3 continuam valendo (r3 N1, N2 e N3, e o seeder que grava direto, da r3 N7), e os itens que as repetem ficam em DECLINE.

**Itens com escolha do autor.** Nestes, o relatório consolidado trouxe mais de uma saída. A proposta marca uma, mas a escolha é sua:

| Item | Proposta | Outra saída |
| --- | --- | --- |
| A2 | (a) só texto: a restrição da busca é minimização, e o risco é aceito | (a) e também tirar `contact_phone` do `board` e da `list`; (b) mostrar o telefone só a quem tem permissão de Cadastros |
| A4 | (a) as métricas ignoram as excluídas | (b) conversão calculada pelo histórico |
| A5 | uma entrada de risco aceito para etapa e funil | fechar a corrida com bloqueio de linha no `toggle*` |
| A9 | `board` e `metrics` com funil inativo ou inexistente: 404 | o funil padrão no lugar do pedido |
| N1 | (b) restringir as frases de "lugar único" ao que não é o seeder | (a) o seeder passa a usar os services (reabre a r3 N7) |
| N4 | (b) as opções do modal de perda são uma leitura da 003 | (a) `loss_reasons` no `detail` |

---

## 🔴 Blockers

### [B1] [`egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Blocker
*   **Escopo:** [linhas 1601-1610](../design.md#L1601-L1610) (item 50).
*   **Discrepância:** o helper `crmControllerRequest()` só faz `setUserResolver`. O `Gate::authorize` lê o usuário do guard (`auth()->user()`), que fica vazio, e nega tudo.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Justificativa:*** o `Gate` resolve o usuário pelo `AuthManager`, e não pelo request. O `TenantDriveControllerTest.php:15` usa `actingAs`.
*   ***Edição proposta:*** na 1602, depois de "…e chama `validateResolved()`.", acrescentar: "Antes de chamar o controller, o helper autentica o usuário com `test()->actingAs($user)`: o `Gate` lê o usuário do guard, e não o do request. O `setUserResolver` continua, porque alimenta o `$request->user()` que o controller passa ao service."

---

## 🟡 Majors

### [A1] [`egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** [linhas 1252-1260](../design.md#L1252-L1260) (item 28) e item 32.
*   **Discrepância:** nada garante que `{itemId}` pertence à oportunidade `{id}` (IDOR).
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta:***
    *   Item 28: novo bullet depois de "só `open` e sem trava;": "o `updateItem` e o `deleteItem` carregam o item por `$deal->items()->whereKey($itemId)->firstOrFail()`, com o `$deal` já relido com `lockForUpdate`. Um item de outra oportunidade dá `ModelNotFoundException` (404);".
    *   Item 32: caso "`updateItem` e `deleteItem` com o `itemId` de outra oportunidade lançam `ModelNotFoundException`, e o item continua intacto".

### [A2] [`egm-comprehension`, `egm-design`, `egm-style`, `egm-zoom-out`] - Severidade: Major
*   **Escopo:** linhas 601, 759, 944 e "Riscos".
*   **Discrepância:** a busca não devolve o telefone, mas o vínculo por `contact_id` revela o telefone de qualquer contato.
*   ***Sugestão:*** PROPOSE FIX, opção (a).
*   ***Justificativa:*** o vendedor precisa do telefone do contato da oportunidade. Uma barreira por campo custa mecanismo e testes, e protege pouco. O que precisa mudar é o texto, que hoje promete uma barreira que não existe.
*   ***Edição proposta:***
    *   **601:** "A busca de contatos não devolve telefone nem e-mail, para não expor em massa os dados de todo o tenant. O telefone aparece só nas oportunidades que o usuário vê (`contact_phone`; ver "Riscos")."
    *   **759, última frase:** trocar "A resposta não traz o documento, então um acerto confirma só o documento que a pessoa já digitou." por "A resposta não traz o documento."
    *   **Nova entrada em "Riscos", depois da 759:** "**Telefone pelo vínculo.** *Impacto:* quem tem `crm.deals.create` pode ligar a própria oportunidade a qualquer contato do tenant (o `contact_id` aceita qualquer contato não excluído) e ler o telefone dele no quadro. *Risco aceito:* a restrição da busca é minimização, e não barreira. O vendedor precisa do telefone do contato da oportunidade (P-08)."
    *   **944:** "A busca de contatos acha o documento só por igualdade exata e não devolve o documento, o telefone nem o e-mail."

### [A3] [`egm-design`, `egm-zoom-out`] - Severidade: Major
*   **Escopo:** linhas 589 e 938, e "Riscos".
*   **Discrepância:** o texto afirma uma saída para o contato órfão que o sistema não tem.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Justificativa:*** não existe rota nem método de exclusão de contato. Só `ClientService`, `EmployeeService` e `SupplierService` chamam o `deleteIfOrphaned()`.
*   ***Edição proposta:***
    *   **589:** trocar "Um contato sem papel e sem oportunidade só sai pelo Cadastros (r3, Alternativa X)." por "A única saída para um contato sem papel está na Alternativa X."
    *   **938:** trocar "O contato fica, e só o Cadastros o exclui." por "O contato fica, e o CRM não o exclui."
    *   **Nova entrada em "Riscos":** "**Contatos sem papel ficam retidos.** *Impacto:* o contato do cadastro rápido, depois de excluída a oportunidade, não tem rota direta de exclusão. Seus dados pessoais ficam no banco, e um pedido de eliminação não tem atendimento simples. *Risco aceito:* a lacuna é anterior a esta feature e é do Cadastros. Os contatos de requerente e de vendedor do imóvel também não chegam ao `deleteIfOrphaned()`."

### [A4] [`egm-design`, `egm-zoom-out`] - Severidade: Major
*   **Escopo:** linhas 537 e 1455.
*   **Discrepância:** contar as excluídas não protege a conversão, porque basta reabrir e depois excluir.
*   ***Sugestão:*** PROPOSE FIX, opção (a).
*   ***Edição proposta:***
    *   **537:** "As métricas ignoram as oportunidades excluídas (soft delete), como a lista. Reabrir ou excluir uma oportunidade fechada muda a conversão (ver "Riscos")."
    *   **Nova entrada em "Riscos":** "**A conversão depende do estado atual.** *Impacto:* reabrir ou excluir uma oportunidade fechada a tira de `won_this_month` e da `conversion_rate`. *Risco aceito:* as métricas mostram o estado atual do funil, e o histórico guarda os eventos (P19)."
    *   **1455:** "uma perdida excluída sai da `conversion_rate`, e uma ganha excluída sai do `won_this_month`;".

### [A5] [`egm-style`, `egm-design`, `egm-structural`, `egm-zoom-out`] - Severidade: Major
*   **Escopo:** linhas 753, 759, 763 e 911.
*   **Discrepância:** a mitigação do risco não vale para o caso descrito, o funil ficou de fora, e duas entradas fogem do formato declarado.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta:***
    *   **753:** "**Desativação simultânea de etapa ou funil.** O `toggleStageActive` e o `togglePipelineActive` contam as abertas sem bloquear a linha das oportunidades. *Impacto:* uma oportunidade movida ao mesmo tempo para a etapa ou o funil que está sendo desativado fica aberta neles. Ela some do quadro, mas continua na lista e nas métricas. *Risco aceito:* o usuário a move de etapa ou de funil pela lista ou pelo detalhe, ou reativa a etapa ou o funil. O volume esperado está em "Premissa de volume" (P18)."
    *   **759:** reordenar para "…revelam se um documento está cadastrado. *Impacto:* um CPF/CNPJ completo devolve o contato existente e o nome dele. *Mitigação:* … (texto atual). *Risco aceito:* é o que evita contato duplicado (P13)."
    *   **763:** "…*Impacto:* com volume alto, o quadro e as métricas ficam lentos. A premissa do autor é de centenas a poucos milhares de oportunidades por tenant, e o desempenho não foi medido. *Mitigação:* …".
    *   **911:** "…e a tela precisa tratar o conflito. Com o volume de "Premissa de volume" (em "Riscos"), o conflito deve ser raro."

### [A6] [`egm-comprehension`, `egm-style`, `egm-zoom-out`] - Severidade: Major
*   **Escopo:** J8 e J9, e as linhas 494, 544, 1185, 1222 e 1340.
*   **Discrepância:** a J8 e a J9 têm o "Dado" incompleto, e a recusa "último funil" nunca dispara.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Justificativa:*** o padrão não pode ser excluído (545). Como sempre existe um padrão, o último funil que resta é sempre ele.
*   ***Edição proposta:***
    *   **J8:** "**Dado** o "Funil padrão", único funil do tenant, com uma oportunidade ganha numa etapa." / "**Quando** o Gestor tenta excluir essa etapa ou o funil." / "**Então** cada exclusão é recusada com `warning` e a mensagem da recusa. A etapa e o funil continuam."
    *   **J9:** "**Dado** uma atividade criada pelo usuário A, que tem `crm.all_deals.view`, na oportunidade do Vendedor B."
    *   **Apagar "último funil"** em 494, 544, 1222 e 1340, e a linha correspondente da tabela do item 23 (1185).
    *   **"Ajustes ao brief", novo bullet:** "**P11, último funil.** O brief recusa excluir o último funil. A regra do funil padrão já cobre esse caso, porque o padrão não pode ser excluído e sempre existe (r4)."

### [A7] [`egm-comprehension`, `egm-style`, `egm-zoom-out`] - Severidade: Major
*   **Escopo:** linhas 273, 752 e 912.
*   **Discrepância:** "só as transições reconferem o estado" é falso, e "campos comuns" não tem definição.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta:***
    *   **273:** apagar "As transições de status reconferem também o estado da matriz; nos campos comuns vale a última gravação (ver "Riscos")."
    *   **752:** "**Última gravação vence.** Nenhuma escrita compara com o que o usuário leu. *Impacto:* no título, na prioridade, na data, no contato e nos itens, vale a última gravação, e a edição anterior se perde sem aviso. *Risco aceito* (P18; Alternativa U)."
    *   **908 (título da U):** "### U: Concorrência otimista nas edições".
    *   **912:** "Rejeitada pelo autor. Vale a última gravação (ver "Riscos"); o status e a trava continuam conferidos com a linha bloqueada (P18)."

### [A8] [`egm-implementation-readiness`, `egm-codebase-details`] - Severidade: Major
*   **Escopo:** [linhas 1525-1577](../design.md#L1525-L1577) (item 47) e o item 48.
*   **Discrepância:** o item 47 não traz os caminhos dos arquivos nem as assinaturas.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta:***
    *   **Título:** "#### 47. `app/Http/Controllers/TenantCrmDealController.php`, `TenantCrmDealStageController.php`, `TenantCrmDealStatusController.php`, `TenantTransferCrmDealController.php`, `TenantCrmDealItemController.php`, `TenantCrmActivityController.php`, `TenantCrmPipelineController.php`, `TenantCrmStageController.php`, `TenantCrmLossReasonController.php`, `TenantStoreCrmQuickContactController.php` e `TenantCrmLookupController.php` (criar)".
    *   **Novo bullet em "Mudança", antes de "Autorização":** "**Assinaturas.** Cada método recebe o Form Request da operação (item 46), ou `Illuminate\Http\Request` nas rotas sem request (`win`, `reopen`, `destroy`, `setDefault`, `toggleActive` e `owners`), seguido dos IDs da rota como `int` (`int $id`, `int $itemId`). Devolve `RedirectResponse`, ou `JsonResponse` no cadastro rápido e nas buscas."
    *   **Item 48, novo bullet:** "As rotas com ID restringem os parâmetros a números (`->whereNumber('id')`; nas de item, também `->whereNumber('itemId')`), para que um ID não numérico dê 404, e não `TypeError`."

### [A9] [`egm-design`, `egm-zoom-out`, `egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** linha 624, item 38 e item 43.
*   **Discrepância:** o contrato não diz o que acontece com um funil inexistente ou desativado.
*   ***Sugestão:*** PROPOSE FIX. A r3 tinha recusado este ponto (N5); ver "Recusas anteriores revistas".
*   ***Edição proposta:***
    *   **624:** "Sem `pipeline_id`, vale o funil `is_default`. Sempre há um, porque o padrão não pode ser excluído nem desativado. No `board` e no `metrics`, um `pipeline_id` de funil inexistente ou desativado dá `ModelNotFoundException` (404). Na `list`, o filtro aceita um funil desativado, para mostrar as fechadas dele: `deals` é filtrado por ele, e `stages` e `metrics` vêm do funil padrão. Um funil inexistente dá 404."
    *   **Item 38, novo bullet:** "o `board` e o `metrics` carregam o funil com `CrmPipeline::active()->findOrFail($pipelineId)`; a `list` usa `CrmPipeline::findOrFail` no filtro e o funil padrão em `stages` e `metrics` quando o filtrado está inativo;".
    *   **Item 43, novos casos:** "o `board` e o `metrics` com um funil desativado ou inexistente lançam `ModelNotFoundException`; a `list` filtrada por um funil desativado traz as fechadas dele, com `stages` e `metrics` do padrão".

### [A10] [`egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** [linha 1463](../design.md#L1463).
*   **Discrepância:** a premissa de que os tenants de teste "nascem sem cargos" contradiz o código.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta:*** trocar o parêntese por "(os tenants do `createTenant()` têm os cargos criados pelas migrations, mas nenhuma permissão, porque não têm linhas em `tenant_modules` e o `SeedTenantDatabaseJob` não roda sem payload, `SeedTenantDatabaseJob.php:45-49`)".

### [A11] [`egm-style`] - Severidade: Major
*   **Escopo:** [linha 1648](../design.md#L1648).
*   **Discrepância:** a Verificação espera que o Administrador fique com só 2 permissões, mas o `apply()` dá a ele as 15.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta:*** "Depois da reaplicação, o Gestor, o Vendedor e o Analista ficam só com `crm.deals.view` e `crm.pipelines.view`, e o Administrador fica com as 15 `crm.*` (ver "Riscos")."

---

## 🟢 Nits

### [N1] [`egm-zoom-out`, `egm-style`] - Severidade: Nit
*   ***Sugestão:*** PROPOSE FIX, opção (b). A recusa da r3 (o seeder grava direto) continua valendo; o que muda é só o texto, que hoje contradiz o item 42.
*   ***Edição proposta:*** **397:** "…é o único lugar que grava `total_value`, fora o seeder de desenvolvimento (item 42)."; **407:** "Só o service e o seeder (item 42) chamam esse método."; **1054:** "(o histórico só nasce pelo `CrmDealHistoryService` e pelo seeder do item 42)"; **1206:** "A mesma conta serve ao service e ao seeder."

### [N2] [`egm-zoom-out`] - Severidade: Nit
*   ***Sugestão:*** PROPOSE FIX. A edição tira código: uma consulta e um cache que não fazem falta.
*   ***Edição proposta:*** **1063:** "`scopeVisibleTo(User)`, no molde do `Proposal.php:120-151`, e `isVisibleTo(User)`, com a mesma regra conferida em memória (sem consulta e sem cache), ambos com `$user->checkPermissionTo(...)` (…)". **1295:** "`view(User, CrmDeal)`: `$deal->isVisibleTo($user)`."

### [N3] [`egm-zoom-out`] - Severidade: Nit
*   ***Sugestão:*** PROPOSE FIX. O contrato com a `proposta-no-funil` fica mais difícil de usar errado, e a regra da linha 511 passa a ser garantida pelo código.
*   ***Edição proposta:***
    *   **1210:** o `record` recebe `?Model $trigger = null` no lugar de `?string $triggerType = null, ?int $triggerId = null`, e grava `$trigger?->getMorphClass()` e `$trigger?->getKey()`.
    *   **1262:** `lock(CrmDeal $deal, string $reason, ?Model $trigger): void`.
    *   **1282:** `handleBySystem(int $dealId, string $systemCode, Model $trigger, Tenant $tenant): CrmDeal`.
    *   **511:** "…é o `getMorphClass()` do registro que disparou a mudança, gravado só pelo `CrmDealHistoryService::record`, que recebe o model, como o `ProposalDocumentService.php:66`."

### [N4] [`egm-zoom-out`] - Severidade: Nit
*   ***Sugestão:*** PROPOSE FIX, opção (b).
*   ***Edição proposta:*** **701:** "A `crm.loss_reasons.view` é criada nesta feature, embora só proteja leituras da 003: a lista de gestão dos motivos e as opções do modal de perda (pelo `CrmLossReason::scopeSelectable()`). Assim, a 003 não precisa de outro par de migrations de permissões." **675, no fim:** "As opções do modal de perda também são leitura da 003, pelo `scopeSelectable()`."

### [N5] [`egm-zoom-out`, `egm-codebase-details`] - Severidade: Nit
*   ***Sugestão:*** PROPOSE FIX. A r3 tinha recusado (ver "Recusas anteriores revistas").
*   ***Edição proposta:*** **1403:** "se só existe um contato excluído com o documento (`$this->findTrashedByDocument()`, `ContactService.php:113-118`, privado na mesma classe), lança…".

### [N6] [`egm-design`, `egm-zoom-out`] - Severidade: Nit
*   ***Sugestão:*** PROPOSE FIX nas três partes.
*   ***Edição proposta:***
    *   **"Ajustes ao brief", novo bullet:** "**P15, `quantity`.** O brief fixa `decimal(10,2)`. O plano usa `decimal(7,2)`, até 99.999,99, que mantém a conta do valor em `int` (ver "Banco do tenant: estrutura") (r4)."
    *   **595 e 671:** permissão `crm.deals.create\|crm.deals.edit`. **675:** "As buscas de itens e de contatos aceitam qualquer uma das duas permissões (…), porque são usadas ao criar e ao editar (o `update` troca o contato)." **1585 (item 48):** "As buscas de itens e de contatos usam `permission:crm.deals.create|crm.deals.edit`."
    *   **751, no fim:** "Quando a ativação de módulo num tenant existente for implementada (`TenantService::canActivateModule` ou `Subscription::swapPlan`), ela precisa chamar o `applyCrmRoleDefaults()`."

### [N7] [`egm-structural`, `egm-zoom-out`] - Severidade: Nit
*   ***Sugestão:*** PROPOSE FIX nas partes abaixo. DECLINE no resto: "Riscos" como H2, o marcador único, os bullets de "O que pesa contra", a divisão da J3, o conectivo das jornadas e a forma única nas alternativas. A r3 (N1) já tinha recusado esses pontos, porque são forma sem efeito no que se implementa, e o motivo continua valendo.
*   ***Edição proposta:***
    *   **13:** "\"Alternativa <letra>\" (A a X) é uma alternativa deste documento."
    *   **429, no fim:** "\"—\" quer dizer que não se aplica (não há registro); \"idem\" repete a regra da coluna `open`."
    *   **443, 444 e 446:** apagar os trechos "; a rota exige …" da coluna "Quem". A linha 432 já diz que a regra efetiva soma a permissão da rota.
    *   **Diagrama (250-271):** trocar pelo diagrama abaixo, sem as caixas ASCII que desalinham:
        ```text
        Escrita:  rota (permission:, throttle:) → Tenant*Controller + FormRequest
                  → Gate::authorize (CrmDealPolicy) → Service ou Action (app/Actions/Crm)
                  → CrmDealHistoryService → banco do tenant
        Leitura:  CrmDealQueryService → banco do tenant (só leitura; sem rota nesta feature, R1)
        Integração: a proposta-no-funil chama WinCrmDealAction, LoseCrmDealAction::handleBySystem e CrmDealService::lock
        ```
        Depois do bloco, a lista das tabelas: "Tabelas: `crm_pipelines`, `crm_stages`, `crm_loss_reasons`, `crm_deals`, `crm_deal_items`, `crm_activities` e `crm_deal_histories`; `contacts` sem mudança de schema."
    *   **281:** "\"Contrato com a 003 (R1, P2, P3)\" e \"Rotas e permissões (P-07, P6)\"".
    *   **461:** "(itens 24 a 31 e 41)".

### [N8] [`egm-comprehension`, `egm-zoom-out`] - Severidade: Nit
*   ***Sugestão:*** PROPOSE FIX em 740, 1154 e 455. DECLINE nos códigos sem conteúdo (o cabeçalho tem os links, e a r3 N8 recusou o glossário) e no `laravel-code-reviewer` (é o passo de revisão do projeto, definido no `CLAUDE.md` do repositório).
*   ***Edição proposta:***
    *   **740:** trocar "A ordem importa: a migration de tenant lê as permissões que a central criou." por "É a ordem inversa da aplicação."
    *   **1154:** "…e roda só a migration antiga (`2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php`, pelo `runCrmTenantMigration()`), que dá as permissões só ao Administrador."
    *   **455, no fim:** "O `handleBySystem` não confere a trava; a ordem dele está em "Actions e services"."

### [N9] [`egm-implementation-readiness`, `egm-codebase-details`] - Severidade: Nit
*   ***Sugestão:*** PROPOSE FIX nos pontos abaixo. O `whereNumber` entra pela A8. DECLINE em duas partes:
    *   **CNPJ e e-mail exatos do seeder:** quem implementa escolhe um CNPJ fixo válido. O texto já exige que seja fixo.
    *   **Corrida no `storeQuick`:** dois cadastros rápidos simultâneos do mesmo documento, no mesmo tenant, são raros. O resultado é um 500 com log, sem dado errado.
*   ***Edição proposta:***
    *   **1573, nova linha 1:** "`ValidationException` e `ModelNotFoundException`: relançadas, para o Laravel devolver os erros por campo ou o 404". Renumerar os outros itens.
    *   **1201:** "`public static function lineGross(string $quantity, int $unitPriceCents): int`", como os outros métodos do `MoneyHelper`. No mesmo item: "e o PHPDoc da classe passa a dizer "contas e formatação de valores em centavos"".
    *   **1262 (`lock`), novo trecho:** "Um `$reason` com mais de 255 caracteres lança `InvalidArgumentException` (erro de programação de quem chama, declarado no PHPDoc)."
    *   **457 e 1249-1251:** "…não fazem nada. Antes disso, as checagens de status e de trava valem como em qualquer escrita." Item 32: caso "mover para a mesma etapa numa oportunidade ganha recusa `not_open`".
    *   **1255:** "carregam o produto ou o serviço com `withTrashed()->find()`; um registro nulo ou com `isAvailable()` falso gera `ValidationException` no campo".
    *   **1128:** "…insere as 13 permissões (`module_id`, `name`, `display_name`, `created_at`, `updated_at`), no modelo da `2026_10_28_100002_seed_crm_module_and_permissions.php:71-90`…".
    *   **1158:** "um Vendedor que já tinha `crm.deals.view` não recebe nada a mais (setup: depois da limpeza, `Permission::findOrCreate('crm.deals.view', 'web')`, concedida ao cargo Vendedor, e `forgetCachedPermissions()`);".
    *   **Item 49, novo caso:** "toda rota `tenant.crm.*` tem o `RedirectProposalRestrictedUsersMiddleware`".

### [N10] [`egm-style`] - Severidade: Nit
*   ***Sugestão:*** PROPOSE FIX só onde o texto afirma algo errado ou impreciso. O resto (63, 76, 108, 409/560, 602, 712, J10, "direto", 471, 589, 782, 810, 840, 951 e 6) fica em DECLINE, como a redação na r3 (N2).
*   ***Edição proposta:***
    *   **919:** "Os 4 últimos dígitos do brief têm o mesmo problema, com cerca de 100 mil candidatos (dias, e não minutos, no limite de 30 por minuto)."
    *   **510:** "…depois que uma etapa ou um funil é renomeado, ou que um usuário é renomeado ou excluído."
    *   **346:** "Com a quantidade até 99.999,99, …".
    *   **411:** "…é o `sell_value` atual, e o usuário pode alterá-lo; um `sell_value` acima de 100.000.000 centavos é recusado em `unit_price`."
    *   **756:** "**Uma oportunidade ganha não aceita edição de campos nem de itens.**"
    *   **136:** "…e as chamadas rodam com o contexto do tenant inicializado (P-01)."
    *   **170:** "…`locked_reason = "Gerenciada pela proposta nº 00012"`, e o evento `locked` do histórico com `trigger_type`/`trigger_id` apontando a proposta."
    *   **143:** "na primeira etapa ativa do "Funil padrão" (Prospecção)".
    *   **448:** "…registra uma atividade (uma interação com o cliente) sem poder alterar a oportunidade."
    *   **466 e 470:** "na ordem de "Onde cada regra fica"".

### [N11] [`egm-style`, `egm-implementation-readiness`] - Severidade: Nit
*   ***Sugestão:*** PROPOSE FIX nos pontos abaixo. O resto (957, 1040, 1136, 1294/1360, 1361, 1335, 1408, 1461, 1575, 1630 e 1634/1638) fica em DECLINE, como a redação na r3 (N3).
*   ***Edição proposta:***
    *   **1038:** a célula fica só com "Esta oportunidade não pode ser excluída."; abaixo da tabela: "O `not_deletable` não acontece na 002 (ver a matriz)."
    *   **1102:** "…o caso de `product_id` nulo após `forceDelete` (item 17) e o caso "produto indisponível recusado ao adicionar" (item 32) dependem deles."
    *   **1269, 1353 e 1467:** "não encontrado" → "`ModelNotFoundException` (404)".
    *   **1396:** "**Por quê:** a busca exata confirma se um CPF/CNPJ existe, e o cadastro rápido grava dados pessoais (P-08). O limite de 30 por minuto, por host e usuário, restringe essa confirmação, como em Documentações. O limite separado de 10 por minuto impede que o autocomplete consuma a cota do cadastro rápido."
    *   **1532-1560:** as mensagens de sucesso terminam em "!", como manda a §7 ("com sucesso!", "marcada como ganha!", e assim por diante).
