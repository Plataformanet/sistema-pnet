# Relatório anotado da revisão (rodada 3)

Status: resolved

**Resolução (2026-12-11):** o autor aceitou todas as correções propostas, com as opções marcadas na tabela abaixo. Na A10, o autor escolheu um teto menor: **100.000.000 centavos (R$ 1.000.000,00 por unidade)** para `unit_price` e `discount`, em vez de R$ 10 milhões. Com ele, cada linha fica abaixo de 10^13 centavos, e a soma só passaria do `PHP_INT_MAX` com mais de 900 mil linhas. Os Nits marcados como DECLINE não foram aplicados.

**Alvo:** `specs/002-crm-funil-vendas/design.md` (arquivo inteiro: linhas 1 a 931 da especificação e 932 a 1616 do plano).

**Entrada:** as ações de [`r3-consolidated_review_report.md`](r3-consolidated_review_report.md). Cada item abaixo é uma ação consolidada (B, A, N), com os achados brutos que ela junta.

**Categorias:**
- **PROPOSE FIX:** a crítica vale, e a edição está proposta.
- **CONTEST:** a crítica está errada, com evidência que o revisor podia ler.
- **ESCALATE:** a crítica está errada, mas a evidência está fora dos arquivos do revisor.
- **DECLINE:** é Nit e fica registrado, sem edição.

**Resumo:**

| Categoria | Itens |
| --- | --- |
| PROPOSE FIX | B1, B2, B3, A1 a A19; dos Nits, parte de N4, N5 e N8 |
| CONTEST | nenhum |
| ESCALATE | nenhum |
| DECLINE | N1, N2, N3, N6 e N7, e o resto de N4, N5 e N8 |

**Itens com escolha do autor.** Nestes, o relatório consolidado trouxe mais de uma saída. A proposta abaixo marca uma, mas a escolha é sua:

| Item | Proposta | Outra saída |
| --- | --- | --- |
| B1 | (a) tirar o `document_masked` do CRM | (b) máscara só na busca exata |
| A1 | (a) recusar desativar funil com aberta; reabrir realoca a etapa; funil inativo recusa a reabertura com código novo | (b) a (a) com bloqueios; (c) recusar a reabertura em etapa inativa |
| A3 | (a) o CRM deixa de chamar o `deleteIfOrphaned()` (reverte a r2 A6) | (b) limpeza dentro da transação e na troca de contato; (c) registrar em "Riscos" |
| A5 | (b) registrar a Alternativa W | (a) adotar soft delete |
| A7 | (a) simplificar a policy para 4 abilities | (b) manter as 8 e explicar |
| A10 | (a) baixar o teto de `unit_price` e `discount` para R$ 10 milhões | (b) manter o teto e acrescentar defesas |
| A13 (donos) | (b) busca de donos sem limite, por nome | (a) `q` com request próprio |
| A15 | (b) registrar em "Riscos" e ajustar a Verificação | (a) o `down()` apaga as concessões |

---

## 🔴 Blockers

### [B1] [`egm-design`, `egm-style`, `egm-zoom-out`] - Severidade: Blocker
*   **Escopo:** linhas 96, 238, 300–301, 577, 592, 597, 753, 908–914, 920, 1347, 1350, 1431, 1535 e 1570–1571 ("Buscas (P13)", "Cadastro rápido", Alternativa V, NFR, itens 39, 45, 47 e 50).
*   **Discrepância:** a busca por nome devolve o `document_masked` (dígitos 4 a 9 do CPF). Os 2 dígitos verificadores saem por cálculo, então sobram 1.000 candidatos, e a busca exata confirma o certo. O documento afirma que a máscara não permite reconstruir o documento.
*   **Motivo:** P-08. A correção B3 da r2 fechou só a busca por trecho de dígitos.
*   ***Sugestão:*** PROPOSE FIX, opção (a).
*   ***Justificativa:***
    *   A conta do revisor confere com o `DocumentMaskHelper.php:17-18`.
    *   O campo não tem consumidor: a tela mostra só o nome (linha 598), e o `DealFormModal.vue` usa texto livre.
    *   A opção (b) devolveria a máscara só a quem já digitou o documento inteiro, então a máscara não informaria nada. Na prática, ela é a (a) com mais código.
    *   **Custo da (a):** dois homônimos aparecem iguais na busca por nome, diferenciados só pelo tipo (PF ou PJ). O nome fantasia (`fantasy_name`) entra na saída para ajudar no caso PJ, porque não é dado pessoal.
*   ***Edição proposta:***
    *   **96 (Metas):** "sem devolver o CPF/CNPJ, nem mascarado (P13, P-08)".
    *   **238 (J10):** "Com o documento completo, o contato é achado, e a resposta não traz o documento."
    *   **300 (Ajustes ao brief):** trocar o item "máscara do documento" por: "O brief pedia os 4 últimos dígitos. O CRM não devolve o documento, nem mascarado: qualquer máscara, somada à busca por documento exato, permite descobrir o documento por tentativa (r3). Ver a Alternativa V."
    *   **301:** tirar "porque com a máscara permitiriam reconstruir o documento" e deixar "porque permitiriam enumerar documentos (r2)".
    *   **577, 1535 e 1570:** a resposta do `contacts.store` passa a ser `{contact: {id, name, type}}`.
    *   **592 (tabela de buscas):** a saída de contatos passa a ser `id`, `name` (de `name_corporatereason`), `fantasy_name` e `type`.
    *   **597:** substituir por: "A busca não devolve o CPF/CNPJ, nem mascarado. Com o documento exato, ela confirma que um documento está cadastrado e devolve o nome (ver "Riscos")."
    *   **753 (Riscos):** a mitigação passa a ser: "os limites de 30 buscas e 10 cadastros por minuto por usuário (cerca de 43 mil e 14 mil por dia) deixam lenta a enumeração dos 10^9 CPFs possíveis. A resposta não traz o documento, então um acerto confirma só o documento que a pessoa já digitou."
    *   **908–914 (Alternativa V):** o título passa a ser "Documento mascarado na busca e e-mail opcional no cadastro rápido". O "Contra" ganha: "a máscara do `DocumentMaskHelper` mostra 6 dígitos do CPF; somada à busca exata, sobram 1.000 candidatos por CPF, que a busca confirma um a um (r3)". O motivo passa a ser: "Rejeitada pelo autor nas revisões r1 (e-mail) e r3 (máscara)."
    *   **920 (NFR):** "A busca de contatos acha o documento só por igualdade exata e não o devolve, nem mascarado, nem telefone ou e-mail."
    *   **1347 e 1350 (item 39):** a saída do `contacts` fica `id`, `name`, `fantasy_name` e `type`, sem o `DocumentMaskHelper`; o "Por quê" passa a "sem devolver o documento (P-08)".
    *   **1431 (item 45):** "a busca acha por nome e por nome fantasia e não devolve documento (nem mascarado), telefone nem e-mail".
    *   **1571 (item 50):** "a busca de contatos responde JSON sem documento, telefone nem e-mail".

### [B2] [`egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Blocker
*   **Escopo:** linhas 940 e 1560–1576 (convenções de teste e item 50).
*   **Discrepância:** o `formRequest()` de `tests/Pest.php:166-173` não configura o redirector nem o user resolver. Numa validação que falha, ele dá `Error`, e não `ValidationException`. O `$request->user()` volta nulo, e o service recebe `null` em `User $actor`.
*   **Motivo:** os casos de Form Request do item 50 são todos de dados inválidos, e os de controller dependem do usuário.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Justificativa:*** confirmado no código. O `AccountBalanceServiceTest.php:101-116` registra o defeito e cria o `validateRequest()` local com `setRedirector`. O `RegistryProtocolRequestTest.php:22-41` faz o mesmo e devolve os erros. Um helper local no arquivo de teste segue esses dois precedentes e não muda o `tests/Pest.php`, que outros testes usam.
*   ***Edição proposta:***
    *   **940:** "Os Form Requests são testados por um helper local, `crmRequestErrors()`, no modelo do `RegistryProtocolRequestTest.php:22-41`: monta o request com `setContainer` e `setRedirector`, chama `validateResolved()` e devolve `$e->errors()`. O `formRequest()` de `tests/Pest.php` não serve para dados inválidos, porque não configura o redirector (`AccountBalanceServiceTest.php:101-116`)."
    *   **1560–1564 (Mecânica do item 50):**
        *   o modelo citado passa a ser o `AuthTenantLoginRedirectTest.php:19-30`, que chama o controller direto;
        *   um helper local, `crmControllerRequest(string $class, array $data, User $user, ?int $routeId)`, monta o request com `setContainer`, `setRedirector`, `setUserResolver(fn () => $user)`, `setLaravelSession(app('session.store'))` e, quando há ID, o `setRouteResolver`. Depois chama `validateResolved()`;
        *   nas rotas sem request (`win`, `reopen`, `destroy`), o helper usa `Request::create(...)`, com os mesmos resolvers.
    *   **1572:** "Casos de Form Request, com o `crmRequestErrors()`".

### [B3] [`egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Blocker
*   **Escopo:** linha 1403 (item 43).
*   **Discrepância:** o `CrmActivity` de `Deal.ts:34-40` já tem `user_name` e `created_at`. As chaves a mais do `detail` são `type_label`, `due_date`, `completed_at` e `user_id`.
*   **Motivo:** um teste escrito pela lista atual falha.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Justificativa:*** confirmado em `resources/js/types/crm/Deal.ts:34-40`.
*   ***Edição proposta:***
    *   **1403:** "e as atividades ganham `type_label`, `due_date`, `completed_at` e `user_id`".
    *   **1339:** tirar "as atividades do `detail` trazem `created_at`", porque é chave do TS.

---

## 🟡 Majors

### [A1] [`egm-comprehension`, `egm-design`, `egm-zoom-out`, `egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** linhas 74, 155, 164, 218, 439, 452, 469–471, 542, 547, 1182, 1186 e 1233–1245.
*   **Discrepância:** reabrir devolve a oportunidade "à mesma etapa", que pode estar inativa. Desativar um funil com oportunidades abertas é permitido. Nos dois casos, a aberta some do quadro, mas continua nas métricas e na lista.
*   **Motivo:** a invariante da linha 547 ("a etapa com aberta não é desativada") deixa de valer.
*   ***Sugestão:*** PROPOSE FIX, opção (a), com um ajuste: o funil inativo recusa a reabertura com um código novo, e não com o erro de validação em `crm_pipeline_id`.
*   ***Justificativa:***
    *   A rota de reabertura não tem request nem campo `crm_pipeline_id`. Um erro de validação nessa chave não aparece em formulário nenhum.
    *   Uma recusa de domínio chega como flash `warning`, como as outras recusas de estado.
    *   A corrida (desativar a etapa enquanto alguém move uma oportunidade para ela) exige duas ações simultâneas sobre o mesmo catálogo. Fica em "Riscos", como a concorrência nos campos comuns (linha 748).
*   ***Edição proposta:***
    *   **74 (Metas):** "saem do quadro e das opções de mover. Um funil ou uma etapa só é desativado sem oportunidades abertas, e as fechadas continuam com o nome deles".
    *   **155 e 164 (J2, J3):** "ela volta a `open`, na mesma etapa se ela estiver ativa, ou na primeira etapa ativa do funil, com `stage_changed` no histórico".
    *   **439 (matriz, Reabrir):** a coluna `lost`/`won` ganha "senão não (`inactive_pipeline`), se o funil estiver desativado".
    *   **452 (ordem das checagens):** acrescentar "(5) na reabertura, `inactive_pipeline`".
    *   **469–471 (`ReopenCrmDealAction`):** "recusa na ordem `not_reopenable`, `locked`, `not_closed` e `inactive_pipeline`. Se a etapa estiver inativa, leva a oportunidade à primeira etapa ativa do funil e grava `stage_changed` depois de `reopened`".
    *   **542 (Catálogos, funil):** "Um funil com oportunidade aberta não pode ser desativado: o usuário move ou fecha as abertas antes."
    *   **1009 (tabela do item 9):** nova linha `inactive_pipeline` | "O funil desta oportunidade está desativado. Reative o funil antes de reabrir.".
    *   **1182 (`togglePipelineActive`):** "recusa desativar o padrão e um funil com oportunidade aberta".
    *   **1154 (item 23):** a mensagem nova "Este funil tem oportunidades em aberto: mova-as antes de desativá-lo." (ver A14).
    *   **Riscos:** nova entrada "Desativação simultânea. *Impacto:* desativar uma etapa enquanto outra pessoa move uma oportunidade para ela pode deixar uma aberta numa etapa inativa. *Risco aceito:* a reabertura e o próximo movimento corrigem a etapa; o volume torna a coincidência rara (P18)."
    *   **Testes:** no item 33, "reabrir com a etapa desativada leva à primeira etapa ativa e grava `stage_changed`" e "reabrir com o funil desativado recusa `inactive_pipeline`". No item 34, "`togglePipelineActive` recusa o funil com oportunidade aberta".

### [A2] [`egm-comprehension`, `egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** linhas 546–547, 1185 e 1201.
*   **Discrepância:** o `deleteStage` recusa só "a última etapa do funil". Excluir a única etapa ativa deixa o funil sem etapa ativa.
*   ***Sugestão:*** PROPOSE FIX, sem as guardas novas no `store` e no `changePipeline`.
*   ***Justificativa:*** com o `deleteStage` corrigido, a regra "todo funil tem ao menos uma etapa ativa" fica garantida em todas as escritas: o `store` do funil exige uma etapa, e o `toggleStageActive` já recusa a última ativa. Escrita como invariante, ela dispensa guardas que nunca disparam.
*   ***Edição proposta:***
    *   **546:** "Não pode ser excluída se alguma oportunidade aponta para ela, nem se é a última etapa ativa do funil."
    *   **547:** acrescentar "Assim, todo funil tem ao menos uma etapa ativa, e o `store` e a troca de funil sempre acham a primeira."
    *   **1185:** "recusa a etapa com oportunidade (contando com `withTrashed()`) e a última etapa ativa do funil".
    *   **Item 34:** "excluir a única etapa ativa é recusado, mesmo com etapas inativas no funil".

### [A3] [`egm-comprehension`, `egm-design`, `egm-style`, `egm-zoom-out`, `egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** linhas 111, 477, 574, 586, 921, 1205, 1279 e 1438.
*   **Discrepância:** a decisão da r2 A6 (o `delete` chama o `deleteIfOrphaned()` depois do commit):
    *   tem um caminho de saída difícil: o `storeQuick` recusa o contato excluído e manda pedir ao Cadastros;
    *   roda fora da transação, ao contrário dos precedentes;
    *   não cobre a troca de contato no `update`;
    *   não apaga dado nenhum, porque é soft delete.
*   ***Sugestão:*** PROPOSE FIX, opção (a). Ela reverte a decisão da r2 A6.
*   ***Justificativa:***
    *   **Correção parcial ao revisor.** O caminho de saída existe: cadastrar a pessoa como cliente, fornecedor ou funcionário restaura o contato (`ContactService::store`, linhas 16-20, chama o `restore` quando acha o documento excluído). Mas o contato restaurado ganha um papel que não tinha. Quem pediu foi o CRM, e o Cadastros nem lista o contato.
    *   **Ganho nulo.** O soft delete deixa o CPF, o e-mail e o telefone no banco. O ganho de P-08 que a r2 esperava não existe.
    *   A (b) acrescenta código para manter esse ganho nulo. A (a) tira código.
    *   O `orWhereHas('crmDeals')` do `hasRemainingRoles()` continua. Sem ele, o Cadastros apagaria um contato que tem oportunidade viva.
*   ***Edição proposta:***
    *   **477:** tirar o subitem "O `delete` chama `Contact::deleteIfOrphaned()`…".
    *   **586:** substituir as duas frases sobre a exclusão por: "O CRM não exclui contatos: quando a oportunidade é excluída, o contato fica. Um contato sem papel e sem oportunidade só sai pelo Cadastros (r3: o soft delete deixaria os dados no banco, sem ganho de P-08)."
    *   **574:** a mensagem fica, porque o contato excluído agora só pode ter vindo do Cadastros.
    *   **921 (NFR):** tirar o item.
    *   **1205 (`delete`):** tirar "Depois do commit, chama `Contact::deleteIfOrphaned()`…".
    *   **1279 (item 32):** o caso passa a ser "excluir a única oportunidade de um contato sem papel mantém o contato".
    *   **1438 (item 45):** "o contato criado não tem papel e não é apagado pelo `deleteIfOrphaned()` do Cadastros enquanto tiver oportunidade".
    *   **Alternativas:** nova "Alternativa X: o CRM exclui o contato órfão (`deleteIfOrphaned`)", com o motivo acima ("Rejeitada pelo autor na revisão r3").

### [A4] [`egm-design`] - Severidade: Major
*   **Escopo:** linhas 218 e 606–614.
*   **Discrepância:** a J8 promete que as fechadas mostram o nome de uma etapa desativada, mas o contrato só traz o `crm_stage_id`, e `stages` traz só as ativas.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Justificativa:*** sem o nome no contrato, a 003 não consegue cumprir a J8.
*   ***Edição proposta:***
    *   **609 (`list`):** "Cada oportunidade traz os campos do `board` mais `stage_name`, `pipeline_name`, `won_at`, `lost_at` e `loss_reason_name`. O `stage_name` e o `pipeline_name` são lidos sem o filtro de `is_active`."
    *   **Item 43:** "uma oportunidade fechada numa etapa desativada traz o `stage_name` dela na `list` e no `detail`".

### [A5] [`egm-zoom-out`] - Severidade: Major
*   **Escopo:** linhas 305, 313–323 e 536–553.
*   **Discrepância:** o design cria um ciclo próprio para os catálogos (`is_active` e exclusão física) sem citar o `CatalogService` nem dizer por que não o segue.
*   ***Sugestão:*** PROPOSE FIX, opção (b).
*   ***Justificativa:***
    *   O `app/Services/CatalogService.php` trabalha com soft delete, `restore` e `options()`, sem transação, sem `is_default` e sem ordem.
    *   Uma etapa com soft delete e uma oportunidade apontando para ela é o mesmo problema da A1.
    *   A decisão P11 e a r2 A5 ficam valendo. Falta só o registro.
*   ***Edição proposta:***
    *   **Alternativas:** nova "Alternativa W: catálogos no modelo do `CatalogService` (soft delete e `restore`)".
        *   A favor: é o padrão dos catálogos de Documentações, e o brief o citava.
        *   Contra:
            *   uma etapa ou um funil com soft delete continuaria referenciado por oportunidades, abertas ou fechadas, e a etapa sumiria das leituras que usam o escopo padrão;
            *   o `CatalogService` não tem transação, padrão (`is_default`) nem ordem com bloqueio, que o funil e as etapas exigem.
        *   Motivo da rejeição: "Rejeitada pelo autor na revisão r3. Funis, etapas e motivos usam `is_active` e exclusão só sem uso (P11, P22)."
    *   **305 (Ajustes ao brief):** acrescentar "(Alternativa W)".

### [A6] [`egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** linhas 1038, 1200, 1250–1258 e 1419–1426.
*   **Discrepância:** o `hasPermissionTo()` lança `PermissionDoesNotExist` quando a permissão não existe no tenant. Os tenants do `CrmTenantIsolationTest` nascem sem cargos nem permissões.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Justificativa:*** o `ProposalPolicy.php:20-35` já usa o `checkPermissionTo()`, que devolve `false`. O `Proposal.php:148` tem o `isVisibleTo(User)`, que é o molde.
*   ***Edição proposta:***
    *   **1038 (item 10):** "`scopeVisibleTo(User)` e `isVisibleTo(User)`, no molde do `Proposal.php:120-151`. As duas conferem as permissões com `$user->checkPermissionTo(...)`, que devolve `false` quando a permissão não existe no tenant."
    *   **1200 (`store`):** "o ator tiver `crm.deal_owners.edit` (`checkPermissionTo`)".
    *   **1250 (item 31):** "Toda ability confere permissão com `checkPermissionTo()`, como o `ProposalPolicy.php:20-35`."
    *   **1424 (item 44):** "cria em cada tenant um usuário com a permissão `crm.all_deals.view` (ou o dono das oportunidades) e roda as leituras e a Action com ele"; e o caso novo "um usuário sem nenhuma permissão `crm.*` vê só as próprias, sem exceção".

### [A7] [`egm-zoom-out`, `egm-comprehension`] - Severidade: Major
*   **Escopo:** linhas 429, 431–445, 517, 632, 638–651, 1250–1258 e 1317–1321.
*   **Discrepância:** a regra efetiva é a permissão da rota somada à ability, e isso não está escrito. O `delete` repete `crm.deals.delete` e o `transfer` repete `crm.deal_owners.edit`, que as rotas já exigem. O `reopen` é igual ao `update`. A linha 445 diz que incluir atividade "exige só ver", mas a rota exige `crm.deals.edit`.
*   ***Sugestão:*** PROPOSE FIX, opção (a).
*   ***Justificativa:***
    *   Com a rota já exigindo a permissão, a ability só precisa decidir a posse. Quatro abilities cobrem todas as rotas.
    *   Na integração, as Actions são chamadas direto, sem policy, então nada da `proposta-no-funil` depende das abilities extras.
*   ***Edição proposta:***
    *   **429:** acrescentar: "A regra efetiva de cada ação é a permissão da rota (tabela de rotas) somada à ability."
    *   **Matriz, coluna "Quem":**
        *   Excluir: "dono ou `crm.all_deals.edit` (`update`); a rota exige `crm.deals.delete`";
        *   Reabrir: `(update)`;
        *   Incluir atividade: "quem vê (`view`); a rota exige `crm.deals.edit`";
        *   Transferir: "quem vê (`view`); a rota exige `crm.deal_owners.edit`".
    *   **445:** "Incluir atividade exige `crm.deals.edit` na rota e só ver a oportunidade na policy: quem vê a oportunidade de outro dono registra um contato com o cliente sem poder alterá-la."
    *   **517:** "A `CrmDealPolicy` (`view`, `update`, `updateActivity` e `deleteActivity`)…".
    *   **Tabela de rotas:** `destroy` e `reopen` com `update`; `owner` e `activities.store` com `view`.
    *   **1250–1258 (item 31):** só as quatro abilities.
    *   **1317–1321 (item 37):** sai "`delete` sem `crm.deals.delete` negado" (é coberto pelo `CrmRoutesTest`), e o `transfer` vira "a transferência usa `view`".

### [A8] [`egm-comprehension`, `egm-style`, `egm-structural`] - Severidade: Major
*   **Escopo:** linhas 97 e 129.
*   **Discrepância:** as Metas citam "ganhas no mês" (uma contagem), que não existe na tabela de Métricas, e as Não-metas falam em "quatro métricas".
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta:***
    *   **97:** "cinco campos por funil (valor aberto, valor ganho no mês, quantidade de abertas, taxa de conversão e o denominador dela), sob a regra de visibilidade (decisão 15). A lista está em 'Métricas'."
    *   **129:** "Relatórios do CRM além dos cinco campos de 'Métricas'".

### [A9] [`egm-structural`, `egm-style`] - Severidade: Major
*   **Escopo:** linhas 6–15.
*   **Discrepância:** `R1` a `R4` e r1/r2 diferem só pela caixa, e a legenda não define nenhum dos dois.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta:*** a legenda de IDs ganha:
    *   "`R1` a `R4`, em maiúscula, são as revisões do `concepts_brief.md`.";
    *   "r1, r2 e r3, em minúscula, são as rodadas de revisão deste documento; os relatórios estão em [`reviews/`](reviews/).";
    *   "'decisão n' é uma decisão do brief (1 a 15); `Jn` é uma jornada crítica; 'item n' é um item do Plano de implementação detalhado.".
    *   A linha 15 sai, porque passa para a entrada de r1 a r3.

### [A10] [`egm-comprehension`, `egm-style`, `egm-zoom-out`, `egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** linhas 343–344, 405, 1163, 1213, 1453–1454.
*   **Discrepância:** sem `unit_price`, o service usa o `sell_value`, que não tem teto. O `total_value` soma linhas sem limite, e cerca de 10 linhas no teto atual passam do `PHP_INT_MAX`.
*   ***Sugestão:*** PROPOSE FIX, opção (a).
*   ***Justificativa:***
    *   Com o teto em 10^9 centavos (R$ 10 milhões por unidade), a linha fica abaixo de 10^14 centavos. A soma só passa do `PHP_INT_MAX` com mais de 90 mil linhas.
    *   A (b) exige duas defesas novas (teto do `sell_value` e limite de itens).
    *   **Decisão de negócio:** R$ 10 milhões por unidade cobre os produtos e serviços do tenant? Se não cobrir, a saída é a (b).
*   ***Edição proposta:***
    *   **344:** "`unit_price` e `discount` vão até 1.000.000.000 centavos (R$ 10.000.000,00). Com a quantidade até 9.999.999 centésimos, cada linha fica abaixo de 10^14 centavos, e a soma só passaria do `PHP_INT_MAX` com mais de 90 mil linhas."
    *   **405:** "Os limites de `quantity`, `unit_price` e `discount` garantem que a conta cabe em `int` (a conta está em 'Banco do tenant: estrutura')."
    *   **1163 (item 24):** "preço até 1.000.000.000 centavos (produto até cerca de 10^16, abaixo do `PHP_INT_MAX`)".
    *   **1213 (item 28):** "sem `unit_price`, um item de catálogo usa o `sell_value` atual; um `sell_value` acima de 1.000.000.000 é recusado com `ValidationException` em `unit_price`: 'O preço deste item passa do limite. Informe o preço.'".
    *   **1453–1454 (item 46):** `max:1000000000`.
    *   **Item 32:** "um serviço com `sell_value` acima do teto, sem `unit_price`, é recusado em `unit_price`".

### [A11] [`egm-codebase-details`] - Severidade: Major
*   **Escopo:** linhas 939 e 1129–1134.
*   **Discrepância:** sem uma linha ativa do módulo `crm` em `tenant_modules`, o `forTenant(tenant())` devolve `[]`, e os casos novos falham.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Justificativa:*** a linha 939 diz que o tenant compartilhado não tem linhas em `tenant_modules`, e o `CrmPermissionsTest.php:65-72` já insere a do CRM.
*   ***Edição proposta:***
    *   **939:** "Os testes que dependem de módulo inserem linhas ativas em `tenant_modules`, no banco central: `products` e `services` nos itens, e `crm` nas permissões."
    *   **1129:** "Os casos de tenant, menos o 'sem o módulo CRM', inserem antes a linha ativa do módulo `crm`, como o `CrmPermissionsTest.php:65-72`."

### [A12] [`egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** linhas 1092 e 1094 (item 17).
*   **Discrepância:** na Fase 1, a `crm.deals.edit` ainda não existe. Depois da Fase 2, ela existe, e os cargos padrão já a têm.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta (item 17):*** o caso do `eligibleCrmOwners()` ganha o setup:
    *   casos positivos: `Permission::findOrCreate('crm.deals.edit', 'web')`, concedida ao cargo ou direto;
    *   "sem a permissão": usuário sem cargo, ou com o cargo Financeiro;
    *   "tenant sem a permissão": apagar a permissão e chamar `forgetCachedPermissions()`. O teste passa igual antes e depois da Fase 2.

### [A13] [`egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** linhas 590–594, 1335–1349 e 1478.
*   **Discrepância:** a busca de itens não define a coluna, o `LIKE`, a ordem nem o caso de módulo inativo. A busca de donos corta em 20, sem filtro e sem ordem. Faltam as ordens de `histories` e da `list`.
*   ***Sugestão:*** PROPOSE FIX; nos donos, opção (b).
*   ***Justificativa:*** os donos são os usuários do tenant com `crm.deals.edit`, uma lista curta. Sem limite e por nome, a busca dispensa um request novo.
*   ***Edição proposta:***
    *   **Tabela de buscas (590–594):** o cabeçalho "Saída" deixa de dizer "até 20 itens"; cada linha diz o próprio limite e a ordem:
        *   contatos: até 20, por `name_corporatereason`;
        *   itens: `name LIKE %q%`, até 20, por `name`; lista vazia quando o módulo do tipo está inativo;
        *   donos: todos, por `name`.
    *   **1349 (item 39):** `owners` "sem limite, ordenado por `name`"; `catalogItems` com a regra acima.
    *   **609 (`list`):** "de `created_at` mais recente para a mais antiga".
    *   **614 (`histories`):** "em ordem crescente de `created_at` e `id`".

### [A14] [`egm-implementation-readiness`, `egm-style`] - Severidade: Major
*   **Escopo:** linhas 1154, 1181, 1185, 1187 e 1303.
*   **Discrepância:** faltam a exceção e a mensagem do `setDefault` de um funil inativo, da lista errada no `reorderStages` e da última etapa no `deleteStage`. As oito mensagens estão numa frase só.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta (item 23):*** trocar a frase por uma tabela "Método | Recusa | Exceção | Mensagem":

    | Método | Recusa | Exceção | Mensagem |
    | --- | --- | --- | --- |
    | `delete` (funil) | funil padrão | `CrmCatalogRefusalException` | O funil padrão não pode ser excluído nem desativado. |
    | `delete` (funil) | último funil | `CrmCatalogRefusalException` | O tenant precisa ter ao menos um funil. |
    | `delete` (funil) | funil com oportunidade | `CrmCatalogRefusalException` | Este funil tem oportunidades: desative-o em vez de excluir. |
    | `togglePipelineActive` | funil padrão | `CrmCatalogRefusalException` | O funil padrão não pode ser excluído nem desativado. |
    | `togglePipelineActive` | funil com aberta (A1) | `CrmCatalogRefusalException` | Este funil tem oportunidades em aberto: mova-as antes de desativá-lo. |
    | `setDefault` | funil inativo | `CrmCatalogRefusalException` | Um funil desativado não pode ser o padrão. |
    | `deleteStage` | etapa com oportunidade | `CrmCatalogRefusalException` | Esta etapa tem oportunidades: desative-a em vez de excluir. |
    | `deleteStage` e `toggleStageActive` | última etapa ativa (A2) | `CrmCatalogRefusalException` | O funil precisa ter ao menos uma etapa ativa. |
    | `toggleStageActive` | etapa com aberta | `CrmCatalogRefusalException` | Esta etapa tem oportunidades em aberto: mova-as antes de desativá-la. |
    | `reorderStages` | lista diferente das etapas do funil | `ValidationException` em `stage_ids` | Informe todas as etapas do funil, sem repetir. |
    | `CrmLossReasonService::delete` | motivo usado | `CrmCatalogRefusalException` | Este motivo já foi usado: desative-o em vez de excluir. |
    | `CrmLossReasonService` (`update`, `toggleActive`, `delete`) | motivo de sistema | `CrmCatalogRefusalException` | Motivos de sistema não podem ser alterados. |

    Os itens 26 e 27 citam a tabela em vez de repetir as recusas.

### [A15] [`egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** linhas 1119, 1607 e "Riscos".
*   **Discrepância:** o `down()` não tira as concessões de `crm.deals.view` e `crm.pipelines.view` que o `applyCrmRoleDefaults` deu. Ao reaplicar, os cargos já têm uma `crm.*` e não recebem nada.
*   ***Sugestão:*** PROPOSE FIX, opção (b).
*   ***Justificativa:*** o `down()` não sabe se a concessão veio da migration ou do administrador (J6). Apagar as concessões desfaria um ajuste feito à mão, que é o que o afastamento da §9 promete não fazer. Não há produção (linha 738), e o rollback não é rotina.
*   ***Edição proposta:***
    *   **Riscos:** nova entrada "Reverter e reaplicar a migration de tenant não refaz os padrões de cargo. *Impacto:* o Gestor, o Vendedor e o Analista ficam só com `crm.deals.view` e `crm.pipelines.view`, porque já têm uma `crm.*`. *Risco aceito:* o rollback só roda no ambiente local; o administrador completa na tela de cargos."
    *   **1607 (Verificação):** "…e as duas aplicadas de novo. Depois da reaplicação, os cargos ficam só com as duas permissões antigas (ver 'Riscos')."

### [A16] [`egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** linhas 1061–1068.
*   **Discrepância:** se a factory criar um funil novo, o `board(User, null)` usa o padrão e não mostra nada, e os casos do quadro passam sem testar.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta (item 14):***
    *   O `CrmDealFactory` usa o funil `code = default` e a primeira etapa ativa dele, e tem o estado `inPipeline(CrmPipeline)`.
    *   O `CrmStageFactory` gera `order` sequencial, `color` `#64748b` e `probability` 50.
    *   O estado `lost()` usa um motivo do `CrmLossReasonFactory`, que não é de sistema.

### [A17] [`egm-implementation-readiness`] - Severidade: Major
*   **Escopo:** linhas 612, 1159–1163, 1213–1215 e 1452.
*   **Discrepância:** o `lineGross` espera string, mas o request entrega número. O cast `decimal:2` devolve `"1.50"`, e o TS declara `quantity: number`. O formato das datas não está fixado.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta:***
    *   **1159–1160 (item 24):** "Recebe a quantidade como string. O service a normaliza antes, com `number_format((float) $quantity, 2, '.', '')`, que é exato para valores com até duas casas."
    *   **1215 (item 28):** "normaliza `quantity` como acima antes da conta e da gravação".
    *   **612 (contrato):** "`quantity` como número (`(float)`), como o TS declara".
    *   **Contrato com a 003, "Origem das chaves":** "`expected_close_date` em `Y-m-d`; `due_date`, `completed_at`, `won_at`, `lost_at` e `created_at` em ISO-8601".

### [A18] [`egm-style`] - Severidade: Major
*   **Escopo:** linhas 476, 562–563, 1042, 1219, 1221, 1299, 1369, 1535, 1537, 1599 e 1601.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta:***
    *   **476 e 1219:** "o único chamador previsto é a `proposta-no-funil`, numa `won`", no lugar de "hoje".
    *   **562 e 563:** "entregue com testes", no lugar de "pronto e testado".
    *   **1369:** o bloco "E-mail obrigatório" vai para o "Por quê" e diz "Como o cadastro rápido exige e-mail, nenhum contato criado por ele chega a esses envios sem endereço".
    *   **1299:** "a recusa é `CrmCatalogRefusalException`, e não `QueryException`; o controller a converte em `warning`".
    *   **1535:** "devolve `response()->json(['contact' => [...]])` com as chaves `id`, `name` e `type`" (ver B1).
    *   **1042:** "Por quê: as sete tabelas de 'Banco do tenant: estrutura' precisam de models para os services, as Actions e as factories."
    *   **1221:** "Por quê: as regras da matriz e de 'Valor da oportunidade' ficam num só service, que a rota e a `proposta-no-funil` chamam."
    *   **1537:** "Por quê: as rotas de escrita e de busca (P-07), com as recusas tratadas no formato da §7."
    *   **1599 e 1601:** "só com autorização do autor".

### [A19] [`egm-style`] - Severidade: Major
*   **Escopo:** linhas 170, 216, 298 e 842.
*   ***Sugestão:*** PROPOSE FIX.
*   ***Edição proposta:***
    *   **298:** reduzir a "o `run` aninhado do mesmo tenant não muda o contexto (ver Alternativa K), e o `DB::transaction` aninhado vira um savepoint (`ManagesTransactions::createSavepoint`, `vendor/laravel/framework/src/Illuminate/Database/Concerns/ManagesTransactions.php:170`)…". A explicação do `Tenancy::initialize` fica só na Alternativa K.
    *   **170:** "Esta oportunidade está travada: <`locked_reason`>.".
    *   **216:** "com `warning` e a mensagem da recusa".

---

## 🟢 Nits

### [N1] [`egm-structural`] - Severidade: Nit
*   **Escopo:** estrutura (Riscos, legenda da matriz, diagrama, títulos das alternativas, jornadas, listas).
*   ***Sugestão:*** DECLINE.
*   ***Justificativa:*** forma, sem efeito no que se implementa. Mudar os títulos e a hierarquia agora cria diffs grandes sem ganho para quem lê.

### [N2] [`egm-style`] - Severidade: Nit
*   **Escopo:** escrita da especificação.
*   ***Sugestão:*** DECLINE.

### [N3] [`egm-style`, `egm-codebase-details`] - Severidade: Nit
*   **Escopo:** escrita do plano.
*   ***Sugestão:*** DECLINE. A frase "sem V8 e V9" (1534) já está explicada em "Logs (P-08)".

### [N4] [`egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Nit
*   **Escopo:** precisão das referências ao código.
*   ***Sugestão:*** PROPOSE FIX nos quatro pontos abaixo. DECLINE no resto (o reuso do `findTrashedByDocument()`, que é privado; os nomes dos helpers; o `whereNumber`).
*   ***Justificativa:***
    *   o agrupamento do `whereHas`/`orWhereHas` no item 12 evita um defeito real;
    *   os outros três são referências erradas, de correção barata.
*   ***Edição proposta:***
    *   **1053 (item 12):** o escopo devolve `Builder` e agrupa o `whereHas('roles.permissions', …)` e o `orWhereHas('permissions', …)` num `where(function …)`. Sem o agrupamento, o `or` anula os filtros de `status` e de soft delete.
    *   **1119:** "(linha 38)".
    *   **582 e 1366:** o `ApplicantService` grava o telefone no celular sempre (`ApplicantService.php:56-63`); o `storeQuick` grava `cell_phone ?? phone`.
    *   **549 e 1187:** "com as etapas bloqueadas, como o bloqueio do `StageService::moveTo`".

### [N5] [`egm-implementation-readiness`] - Severidade: Nit
*   **Escopo:** lacunas menores de prontidão.
*   ***Sugestão:*** PROPOSE FIX só no `travelTo`. DECLINE no resto.
*   ***Justificativa:***
    *   Um teste de "ganhas no mês" sem data fixa falha perto da virada do mês.
    *   A `ModelNotFoundException` de corrida cai no `Throwable` com flash de erro, o que é aceitável.
    *   O `board` com funil inexistente é decisão da 003, que liga a rota.
*   ***Edição proposta:*** no item 43, os casos de métrica fixam a data com `travelTo`, e a borda dos 90 dias tem um caso no dia 90 e outro no 91.

### [N6] [`egm-design`, `egm-zoom-out`] - Severidade: Nit
*   ***Sugestão:*** DECLINE. A recusa `locked` do `lock` já está no item 28.

### [N7] [`egm-zoom-out`] - Severidade: Nit
*   ***Sugestão:*** DECLINE.
*   ***Justificativa:***
    *   O `toggleActive` repete o dos motivos.
    *   Os asserts do `CrmHttpTest` já podem mudar na 003 (linha 631).
    *   O seeder grava direto para não depender do ator nem do throttle; a conta usa o mesmo `lineGross`.

### [N8] [`egm-comprehension`] - Severidade: Nit
*   **Escopo:** compreensão para quem não leu o brief.
*   ***Sugestão:*** PROPOSE FIX em quatro contradições baratas. DECLINE no resto (o glossário do brief, a definição de proposta e orçamento, o risco da linha 747 contra a Alternativa H, que não se contradizem).
*   ***Edição proposta:***
    *   **92:** "Quem tem `crm.all_deals.edit` vê e altera todas."
    *   **620:** "Sem `pipeline_id`, vale o funil `is_default`. Sempre há um, porque o padrão não pode ser excluído nem desativado."
    *   **1231 (item 29):** o "Por quê" passa a "as atividades (decisão 2)".
    *   **1298 (item 34):** "funil padrão, último funil e funil com oportunidade, na ordem do item 26".
