# Relatório de revisão Goldfish: Zoom Out (rodada 2)

**Alvo:** `specs/002-crm-funil-vendas/design.md` (linhas 1–1443)
**Etapa:** 5 (Zoom Out inicial) do `egm-review`, rodada 2
**Norma:** `resources/document_standards/zoom-out-standard.md` (plugin EGM)

## Status dos revisores

| Revisor | Status |
| --- | --- |
| `egm-zoom-out` (instância A) | completed |
| `egm-zoom-out` (instância B) | completed |

Observação: as duas instâncias registraram que o caminho de persona `agents/zoom-out.md` não existe e usaram `agents/zoom_out.md`.

**Veredito consolidado:** aprovado com ressalvas. 0 🔴 Blocker, 3 🟡 Major, 13 🟢 Nit.

As duas instâncias conferiram o reuso no código e o confirmaram: `MoneyHelper` (sem `lineGross`, então o método é novo), `DocumentMaskHelper::mask`, `Tenant::hasModule`, `Service::scopeAvailable/isAvailable`, `StageService::moveTo`, `ContactService::getContactByCpfCnpj/restoreByDocument`, `AccountService::searchContact`, o rate limiter `documents-lookup`, `TenantPermissionService` e `HasRoles` no `User`. As tensões de escopo que o autor já decidiu não foram reabertas: R1, R3, P12, as Alternativas J, P e Q e os riscos das linhas 707–718.

---

## Achados priorizados (Blocker → Major → Nit)

### 1. As abilities de atividade da `CrmDealPolicy` não são resolvidas pelo Gate. Severidade: Major
* **Lente:** `egm-zoom-out` (A)
* **Escopo afetado:** linhas 398, 403, 430, 468, 593–594, 1137, 1163, 1364
* **Descrição da lacuna:**
  - A linha 1163 define `updateActivity(User, CrmActivity)` e `deleteActivity(User, CrmActivity)` na `CrmDealPolicy`, "descoberta pelo nome do model" (l. 468).
  - O Gate escolhe a policy pela classe do primeiro argumento. Assim, `Gate::authorize('updateActivity', $activity)` procura uma `CrmActivityPolicy`, que não existe, e o acesso é negado.
  - Um teste que chame o método da policy direto passaria mesmo assim (item 31). O `CrmHttpTest` (item 43) não cobre as rotas de atividade, então o defeito só apareceria na 003.
  - A linha 1163 foi conferida no documento e diz exatamente isso.
* **Justificativa e recomendação:**
  - Seguir o precedente de `ProposalPolicy::downloadDocument(User, Proposal, ProposalDocument)` (`app/Policies/ProposalPolicy.php:72`): usar a assinatura `updateActivity(User, CrmDeal, CrmActivity)` e, no controller, chamar `Gate::authorize('updateActivity', [$activity->deal, $activity])`.
  - Ajustar as linhas 398, 1163 e 1364.
  - Acrescentar ao item 43 um caso HTTP de atividade: um autor que não é o dono, e um usuário sem `crm.all_deals.edit` recebendo 403.

### 2. O motivo de perda é validado como erro de domínio, e não como erro de campo. Severidade: Major
* **Lente:** `egm-zoom-out` (A)
* **Escopo afetado:** linhas 151, 420, 442, 575, 939, 1149, 1188, 1337, 1396
* **Descrição da lacuna:**
  - A linha 442 diz que validação de entrada é `ValidationException` no campo.
  - Mesmo assim, "sem motivo", "motivo de sistema" e "motivo desativado" viram códigos de domínio (`reason_required`, `system_reason`, `inactive_reason`).
  - O `LoseCrmDealRequest` aceita o motivo nulo de propósito (l. 1337). Por isso o erro chega à 003 como um flash `warning` (l. 575, 1396), não como erro no campo `crm_loss_reason_id`.
  - O único outro consumidor, a `proposta-no-funil`, usa `handleBySystem`, não `handle`.
* **Justificativa e recomendação:**
  - O `LoseCrmDealRequest` passa a exigir `crm_loss_reason_id`, com `Rule::exists('crm_loss_reasons','id')->where('is_system', false)->where('is_active', true)`.
  - A Action fica só como guarda defensiva. Os três códigos podem sair do enum ou ficar documentados como guarda, e não como o caminho da tela.
  - Atualizar J3 e os itens 29 e 43.

### 3. O `ChangeCrmDealPipelineRequest` aceita um `crm_stage_id` que o domínio ignora. Severidade: Major
* **Lente:** `egm-zoom-out` (A como Nit, B como Major; prevalece Major)
* **Escopo afetado:** linha 1336, em conflito com as linhas 407 e 1116
* **Descrição da lacuna:**
  - A linha 407 (P7) diz que trocar de funil leva sempre à primeira etapa do funil novo.
  - A assinatura `changePipeline(int $id, int $pipelineId, User $actor, Tenant $tenant)` não recebe etapa.
  - Mesmo assim, o request declara "`crm_stage_id` opcional e existente".
  - Quem implementar terá de escolher entre honrar o campo, o que contraria a P7, e descartá-lo em silêncio. Para a 003, o contrato sugere uma escolha de etapa que não existe.
* **Justificativa e recomendação:**
  - Remover `crm_stage_id` do request.
  - Se o autor quiser permitir escolher a etapa, mudar também a linha 407, a assinatura do item 24 e acrescentar um teste ao item 28. Isso aumenta o escopo e não é recomendado agora.

### 4. A regra "dono válido" está no service errado e reimplementa o escopo do Spatie. Severidade: Nit
* **Lente:** `egm-zoom-out` (A e B)
* **Escopo afetado:** linhas 437, 1110, 1117, 1242, 1247
* **Descrição da lacuna:**
  - `validOwnersQuery` é regra de domínio usada pelo `store` e pelo `transfer` do `CrmDealService`, mas está no `CrmLookupService`, que é a camada de busca.
  - Por causa disso, a linha 1242 faz uma exceção de ordem: o `CrmLookupService` nasce no início da Fase 3 só com esse método.
  - O texto "com `crm.deals.edit`" também não diz como a permissão é consultada.
* **Justificativa e recomendação:**
  - Criar um escopo no `User` (ex.: `scopeEligibleCrmOwners`) ou pôr a regra no `CrmDealService`.
  - Montar a consulta sobre `User::permission('crm.deals.edit')->where('status', true)`, que o `HasRoles` (`app/Models/User.php`) já oferece e que cobre permissão por cargo e permissão direta.
  - O `CrmLookupService::owners` passa a só consumir o escopo, e a exceção da linha 1242 deixa de existir.
  - Registrar no PHPDoc que o escopo do Spatie lança `PermissionDoesNotExist` num tenant sem a permissão. Isso é aceitável aqui, porque as rotas já exigem `crm.*`.

### 5. O código `not_deletable` não pode acontecer na 002. Severidade: Nit
* **Lente:** `egm-zoom-out` (A e B)
* **Escopo afetado:** linhas 396, 512, 944, 965, 1114
* **Descrição da lacuna:**
  - `isDeletable()` é só `! isLocked()`, e a policy e o `delete` já recusam com `locked` antes de chegar a esse ponto.
  - Assim, o ramo, a mensagem do enum e a entrada na matriz são caminho morto, que nenhum teste dispara.
  - `hasQuote()` também não tem chamador na 002.
* **Justificativa e recomendação:** escolher uma das duas saídas.
  - (a) Deixar o código `not_deletable` para a `proposta-no-funil`, que cria a condição.
  - (b) Mantê-lo e declarar, na linha 396 e em "Riscos", que ele é inalcançável e não testável nesta feature.

### 6. A chave `crm_pipelines.code` e o ramo "outro funil já padrão" tratam um caso que quase não acontece. Severidade: Nit
* **Lente:** `egm-zoom-out` (A e B)
* **Escopo afetado:** linhas 275, 330, 920, 1008
* **Descrição da lacuna:**
  - A tabela nasce vazia no mesmo lote de migrations, então a semente sempre encontra zero funis.
  - O cenário tratado só surge num rollback parcial, só da `seed_crm_defaults`.
  - Esse caso custa uma coluna única, a regra "nasce sem padrão" e um teste com montagem artificial (apagar o `default`, marcar outro, `require` + `->up()`).
* **Justificativa e recomendação:**
  - Opção mínima (B): manter a guarda e cortar o teste da linha 1008, ou reduzi-lo à idempotência que já está coberta.
  - Opção mais enxuta (A): criar o "Funil padrão" só se `crm_pipelines` estiver vazia, tirar `crm_pipelines.code` (o `code` continua em `crm_loss_reasons`) e remover o caso da linha 1008.

### 7. O `from_value` composto do evento `reopened` duplica um dado que já está gravado. Severidade: Nit
* **Lente:** `egm-zoom-out` (B)
* **Escopo afetado:** linhas 424, 451–453, 1151, 1193
* **Descrição da lacuna:**
  - O formato `"<status>|<ISO-8601>"` cria um mini formato serializado numa coluna string, que a 003 terá de interpretar.
  - A data é redundante: o evento `won`/`lost` anterior já guarda `won_at`/`lost_at` em `to_value`. A P19 já é cumprida por esse evento.
* **Justificativa e recomendação:**
  - Gravar só o status anterior em `from_value`.
  - Na tabela "Histórico", dizer que a data vem do evento `won`/`lost` anterior.
  - Ajustar o teste da linha 1193.

### 8. A regra do desconto tem duas fontes, e a do request é parcial. Severidade: Nit
* **Lente:** `egm-zoom-out` (A)
* **Escopo afetado:** linhas 362, 1329, 1356, 1401
* **Descrição da lacuna:** o `after()` do request só confere quando o `unit_price` vem no corpo. O service precisa conferir sempre, por causa do preço do catálogo. São duas fontes para a mesma regra, com cobertura diferente.
* **Justificativa e recomendação:** deixar a regra só no service, com `ValidationException` em `discount`, que tem o mesmo efeito para a tela. Retirar o `after()` e o caso de Form Request da linha 1401.

### 9. A visibilidade no `detail` é conferida duas vezes, com códigos de resposta diferentes. Severidade: Nit
* **Lente:** `egm-zoom-out` (B)
* **Escopo afetado:** linhas 177, 469, 566, 1235
* **Descrição da lacuna:** o `detail` aplica `visibleTo` e responde 404, enquanto a J5 e a policy `view` dão 403. Na 003, ficam duas fontes para a mesma regra, com códigos distintos.
* **Justificativa e recomendação:** escolher uma das duas saídas.
  - Declarar que o `visibleTo` no `detail` é defesa em profundidade e que o código que vale para a rota é o 403 da policy.
  - Fazer o `detail` receber o `CrmDeal` já autorizado, como as escritas fazem com `findById` + `Gate::authorize`.

### 10. A mesma regra está escrita em vários lugares do documento. Severidade: Nit
* **Lente:** `egm-zoom-out` (B)
* **Escopo afetado:** linhas 405 / 423 / 1148–1151; 386–399 / 1157–1164; 442 / 946–951
* **Descrição da lacuna:** a ordem das checagens, a regra de cada ability e as mensagens de validação aparecem duas ou três vezes, entre o Plano técnico e o Plano de implementação. As cópias podem divergir numa próxima revisão, o que vai contra o espírito da D-03.
* **Justificativa e recomendação:** nos itens 9, 26 e 27, citar a matriz e a seção "Onde cada regra fica" em vez de repetir o texto. A linha 411 já anuncia essa intenção para as assinaturas.

### 11. A tabela de contrato com a integração prescreve a implementação da feature seguinte. Severidade: Nit
* **Lente:** `egm-zoom-out` (A)
* **Escopo afetado:** linhas 421, 506–514
* **Descrição da lacuna:**
  - A coluna "Na `proposta-no-funil`" já fixa que `hasQuote` consulta `quotes.crm_deal_id`, que `isDeletable` olha a proposta e que `recalculateTotal` soma `quote_service.amount`.
  - Isso põe o CRM consultando tabelas de Documentações, o acoplamento que o brief (B6, M4) pediu para evitar.
  - A idempotência de `handleBySystem` também supõe um fluxo (cancelar e depois excluir) que ainda não foi desenhado.
* **Justificativa e recomendação:** deixar na coluna só "ponto de extensão: decide a `proposta-no-funil`". Manter a idempotência, justificada como robustez geral.

### 12. Há afastamentos do brief que não estão em "Ajustes ao brief". Severidade: Nit
* **Lente:** `egm-zoom-out` (A)
* **Escopo afetado:** linhas 262–268 (com 543, 575 e 952)
* **Descrição da lacuna:** faltam na lista três afastamentos.
  - **P10:** o brief convertia a exceção em erro de validação na chave `status`, e o design devolve um flash `warning` (l. 575).
  - **P21:** o evento `unlocked` saiu (l. 952).
  - **P13:** a busca de contatos não devolve mais telefone e e-mail (l. 543).
* **Justificativa e recomendação:** registrar os três afastamentos ali, para que o `plan.md` derivado não esconda essas decisões.

### 13. O risco "Rotas sem tela" cobre só os catálogos. Severidade: Nit
* **Lente:** `egm-zoom-out` (A)
* **Escopo afetado:** linhas 575, 715
* **Descrição da lacuna:** as 15 rotas de escrita da oportunidade também fixam um formato de resposta (`back()` com flash) que nenhuma tela usa ainda. O arrastar no kanban, por exemplo, pode precisar de recarga parcial.
* **Justificativa e recomendação:** estender o risco às rotas de oportunidade, ou declarar que a 003 pode ajustar as respostas sem que isso conte como quebra de contrato.

### 14. Os nomes de controllers de ação única fogem da §4a. Severidade: Nit
* **Lente:** `egm-zoom-out` (B)
* **Escopo afetado:** linhas 618, 624
* **Descrição da lacuna:** as convenções §4a pedem `Tenant<Verbo><Recurso>Controller` para controller de ação única. O `TenantCrmDealOwnerController` (só `transfer`) e o `TenantCrmContactController` (só `store`) não seguem o padrão.
* **Justificativa e recomendação:** renomear, por exemplo, para `TenantTransferCrmDealController` e `TenantStoreCrmQuickContactController`, ou registrar o motivo do desvio.

### 15. O Plano técnico desce a detalhe de implementação. Severidade: Nit
* **Lente:** `egm-zoom-out` (A; B considerou a pseudoconta da linha 358 justificável pela P-04)
* **Escopo afetado:** linhas 264, 357–364
* **Descrição da lacuna:** a conta com `intdiv(centésimos × unit_price + 50, 100)` já está no item 20a. As referências `vendor/...:43-45` pesam na seção de arquitetura.
* **Justificativa e recomendação:** no Plano técnico, deixar só "quantidade × preço, arredondado meio para cima sem float, por `MoneyHelper::lineGross`". Levar o detalhe para o item 20a e as referências ao vendor para a Alternativa K.

---

## Itens verificados sem achado
- O reuso de helpers e services existentes foi conferido no código. O `lineGross` estende o `MoneyHelper` em vez de criar um helper novo.
- Não há otimização prematura: nada de cache, fila ou job. A premissa de volume tem gatilho de revisão (l. 718).
- O `storeQuick` como "terceira cópia" está declarado (l. 531), e o refactor do `ApplicantService` está corretamente fora do escopo.
- O contrato com a integração (l. 506–514) é o mínimo da §6.2 do brief da integração. As Alternativas I, J e K evitam abstrações especulativas.
- O nível de código do Plano de implementação é esperado, porque ele vira o `tasks.md` (convenções §15.4).
