# Goldfish Annotated Review Report (rodada 2)

**Status:** resolved (decisões do autor aplicadas ao `design.md` em 2026-12-10). Opções escolhidas: B3 (a), A1 (a), A3 (a), A5 (a), A6 a1 + r1, A13 (a), A14 (b); A24 com os limites corrigidos (`quantity` até 99.999,99 e `unit_price`/`discount` até 99.999.999.999); nits aceitos em bloco. Os itens com sufixo foram renumerados de 1 a 53 (N15).

**Alvo:** `specs/002-crm-funil-vendas/design.md` (arquivo inteiro, 1443 linhas).

**Lista de achados:** as ações B1–B3, A1–A25 e N1–N16 de `specs/002-crm-funil-vendas/reviews/r2-consolidated_review_report.md`. Cada ação já junta os achados brutos das etapas 5 a 9. A matriz de rastreio está nesse relatório.

## Resumo das sugestões

| Categoria | Itens |
| --- | --- |
| PROPOSE FIX | B1, B2, B3*, A1*, A2, A3*, A4, A5*, A6*, A7, A8, A9, A10, A11, A12, A13*, A14*, A15, A16, A17, A18, A19, A20, A21, A22, A23, A24, A25, N1 (parte), N3, N4 (parte), N5, N6, N7, N8, N9, N10, N11, N12, N13, N14, N15, N16 |
| CONTEST | nenhum |
| ESCALATE | nenhum |
| DECLINE | N1 (parte), N2, N4 (parte) |

\* Tem mais de uma correção defensável. O autor escolhe entre as opções, que vêm sem ordem de preferência.

### O que conferi no código antes de classificar

- **B1:** `ProposalPolicy::downloadDocument(User, Proposal, ProposalDocument)` está em `app/Policies/ProposalPolicy.php:72`. O Gate resolve a policy pelo primeiro argumento.
- **B2:** `TenantRegistry::beginShared()` abre uma transação na conexão padrão do tenant (`tests/Support/TenantRegistry.php:72-80`). Já `createTenant()` cria e migra um banco real (`tests/Pest.php:81-90`).
- **B3:** `AccountService.php:751-752` faz `LIKE %{digits}%`. O `DocumentMaskHelper::mask` mostra os dígitos 4 a 9 do CPF e 3 a 8 do CNPJ.
- **A3:** `bootstrap/app.php` só tem `render` para `TokenMismatchException` e `TenantCouldNotBeIdentifiedOnDomainException`.
- **A15:** o teste das linhas 57-84 de `CrmPermissionsTest.php` apaga as `crm.%`, o que tira também as ligações com os cargos, e roda só a migration antiga, que dá as permissões só ao Administrador. Por isso o `toBeFalse()` do Analista continua certo.
- **A21:** `app/Models/ProductCategory.php` não usa `HasFactory`.
- **A23:**
  - `app/Rules/CpfRule.php` e `CnpjRule.php` existem;
  - o `PersonTypeEnum` tem `INDIVIDUAL = 'PF'` e `COMPANY = 'PJ'`.
- **N7:** a §4a manda `Tenant<Verbo><Recurso>Controller` para controller de ação única (`docs/convencoes_de_desenvolvimento.md:158`).

---

## Achados priorizados e sugestões

### [B1] [`egm-codebase-details`, `egm-implementation-readiness`, `egm-zoom-out`] - Severidade: Blocker

- **Escopo:** linhas 398, 468, 593–594, 1163 e 1364 (Matriz, Visibilidade, Rotas, itens 27 e 40).
- **Problema:** com `updateActivity(User, CrmActivity)`, o Gate procura uma `CrmActivityPolicy`, que não existe. Editar ou excluir uma atividade daria sempre 403.
- **Por quê:** a policy é escolhida pela classe do primeiro argumento.
- ***Sugestão:*** PROPOSE FIX.
- ***Justificativa:*** o defeito é real e foi introduzido pela correção A1 da r1. O projeto já tem o padrão certo.
- ***Edição proposta:***
  - **Item 27:** as abilities passam a ser `updateActivity(User, CrmDeal, CrmActivity)` e `deleteActivity(User, CrmDeal, CrmActivity)`, "como o `ProposalPolicy::downloadDocument` (`app/Policies/ProposalPolicy.php:72`)".
  - **Item 40 e Visibilidade:** "nas rotas de atividade, o controller chama `Gate::authorize('<ability>', [$activity->deal, $activity])`, como o `TenantProposalDocumentController`".
  - **Item 31:** os casos das abilities de atividade passam pela `Gate` (`Gate::forUser($user)->allows('updateActivity', [$deal, $activity])`), e não só pela chamada direta ao método.
  - **Item 43:** novo caso. O autor da atividade que não é dono da oportunidade a edita; um terceiro sem `crm.all_deals.edit` recebe `AuthorizationException`.

### [B2] [`egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Blocker

- **Escopo:** linhas 868, 1046 e 1304 (introdução do plano, item 18, item 37).
- **Problema:** criar um segundo tenant dentro de um teste com `sharedTenant()` troca e purga a conexão do tenant, e a transação de `beginShared()` se perde. A partir daí, as gravações ficam de vez no banco compartilhado. Além disso, `provisionTenantForPermissions()` é local do `TenantPermissionServiceTest`.
- **Por quê:** isso contamina a suíte inteira, e o defeito só aparece em testes que rodam depois.
- ***Sugestão:*** PROPOSE FIX.
- ***Justificativa:*** a mecânica confere com o `TenantRegistry`, e nenhum teste atual mistura `sharedTenant()` com `createTenant()`.
- ***Edição proposta:***
  - Novo item 37a, `tests/Feature/CrmTenantIsolationTest.php` (criar): sem `sharedTenant()`. Cria T1 e T2 com `createTenant()`, roda as migrations do CRM nos dois, grava uma oportunidade em cada um e confere que `board`, `list` e `detail` em T1 só veem T1, e que um ID que só existe em T2 dá "não encontrado".
  - **Item 37:** o caso J7 sai e passa a apontar para o 37a.
  - **Intro do plano (linha 868):** "o segundo tenant da J7 fica num arquivo próprio, sem `sharedTenant()` (item 37a): criar um tenant derruba a transação do tenant compartilhado".
  - **Item 18:** sai "ou usa `provisionTenantForPermissions()`".
  - **Pontos de checagem da Fase 4 e Verificação:** incluir o `CrmTenantIsolationTest.php`.

### [B3] [`egm-design`] - Severidade: Blocker

- **Escopo:** linhas 537, 542, 716 e 852 (Buscas, Riscos, NFR).
- **Problema:** a busca por trecho de dígitos, combinada com uma máscara que mostra os 6 dígitos do meio, permite reconstruir o CPF/CNPJ completo em poucos minutos.
- **Por quê:** contradiz a P-08 e a afirmação "o CPF/CNPJ completo nunca sai na busca".
- ***Sugestão:*** PROPOSE FIX, com escolha do autor.
- ***Justificativa:*** o ataque é real com o código citado. As duas opções abaixo resolvem o problema; nenhuma depende de mecanismo novo.
- ***Edição proposta*** (escolher uma):
  - **(a) Documento só por match exato.**
    - "Buscas": o `q` com só dígitos e 11 ou 14 deles procura por `cpf_cnpj = q`. Qualquer outro `q` procura só em `name_corporatereason` e `fantasy_name`. O resultado continua mascarado.
    - Item 33: no `contacts`, tirar "nos dígitos de `cpf_cnpj`, como o `AccountService::searchContact`".
    - Item 38: novo caso. Um trecho de dígitos não acha nada; o documento completo acha.
    - Riscos: cortar "(o resultado sai mascarado e paginado)" e registrar que a busca exata revela só se um documento que o usuário já conhece está cadastrado, como o `storeQuick`.
  - **(b) Busca parcial sem dígitos na resposta.** A busca parcial continua. A resposta troca `document_masked` por `document_hint` (só `PF`/`PJ`, sem dígitos). A 003 mostra nome, nome fantasia e tipo. Item 38: o resultado não contém nenhum dígito do documento.

### [A1] [`egm-comprehension`, `egm-zoom-out`, `egm-implementation-readiness`] - Severidade: Major

- **Escopo:** linhas 391, 407, 1116 e 1336.
- **Problema:** o `crm_stage_id` do `ChangeCrmDealPipelineRequest` é ignorado pelo domínio.
- ***Sugestão:*** PROPOSE FIX, com escolha do autor.
- ***Justificativa:*** o campo foi acrescentado por mim no item 39 sem a regra da P7. Isso é um erro, não uma decisão.
- ***Edição proposta*** (escolher uma):
  - **(a)** Tirar `crm_stage_id` do `ChangeCrmDealPipelineRequest`, que passa a ter só `crm_pipeline_id`.
  - **(b)** Juntar "mover de etapa" e "trocar de funil" num só `moveToStage(int $id, int $stageId, …)`, que deduz o funil a partir da etapa e grava `pipeline_changed` e `stage_changed`. Somem a rota `tenant.crm.deals.pipeline`, o `ChangeCrmDealPipelineRequest`, o `changePipeline` e a validação "etapa de outro funil". As rotas novas caem de 31 para 30. A P7 vira ajuste ao brief.

### [A2] [`egm-zoom-out`, `egm-structural`] - Severidade: Major

- **Escopo:** linhas 151, 384–405, 420, 442, 939 e 1337 (J3, Matriz, Actions, item 9, item 39).
- **Problema:** a falta do motivo, o motivo de sistema e o motivo desativado viram flash `warning`, contra a regra da linha 442. A matriz não traz os três códigos.
- ***Sugestão:*** PROPOSE FIX.
- ***Justificativa:*** a decisão A8 da r1 deixou o request anulável para que a Action recusasse. Mas a linha 442 define validação de entrada como erro no campo, e a tela precisa do erro no campo. A Action fica como guarda para quem chama fora da rota.
- ***Edição proposta:***
  - **Item 39 (`LoseCrmDealRequest`):** `crm_loss_reason_id` obrigatório, com `Rule::exists('crm_loss_reasons', 'id')->where('is_system', false)->where('is_active', true)`. Mensagens: "Informe o motivo da perda." e "Este motivo não pode ser usado."
  - **Actions:** "`handle` repete as três checagens como guarda, na ordem `locked` → `already_closed`/`not_open` → `reason_required` → `system_reason` → `inactive_reason`, para quem chama a Action fora da rota."
  - **Matriz, linha "Perder (usuário)":** os três códigos entram na célula `open`.
  - **J3:** o erro no campo `crm_loss_reason_id`.
  - **Item 43:** a perda sem motivo devolve erro de validação em `crm_loss_reason_id` (pelo `formRequest()`), e não flash `warning`.
  - **Item 29:** os três códigos continuam testados na Action.

### [A3] [`egm-design`] - Severidade: Major

- **Escopo:** linhas 160, 268, 403, 467 e 575.
- **Problema:** o 403 da trava, vindo da policy, não chega à tela. Não há handler para o Inertia.
- ***Sugestão:*** PROPOSE FIX, com escolha do autor.
- ***Justificativa:*** confirmado: `bootstrap/app.php` não trata `AuthorizationException`.
- ***Edição proposta*** (escolher uma):
  - **(a) Trava só no domínio.** A policy responde só "quem pode" (dono, `all_deals.edit`, permissão). A trava passa a ser recusada no service e nas Actions, com `locked`, e chega como flash `warning` com o motivo. Muda: a decisão 6 dos "Ajustes ao brief", a matriz ("Quem" sem a trava), "Onde cada regra fica", o item 27 (sai o `Response::deny`), os itens 24 e 28 (o `locked` volta ao service) e a J4.
  - **(b) 403 com handler.** Um `render` novo em `bootstrap/app.php`: numa requisição Inertia, uma `AuthorizationException` vira `back()->with('warning', $e->getMessage())`; fora do Inertia, 403. Entra `bootstrap/app.php` (alterar) no plano, mais um teste. Isso muda o comportamento de todas as policies do sistema (Documentações, Drive), o que mexe em telas existentes e pede cuidado com a P-13.

### [A4] [`egm-design`, `egm-zoom-out`] - Severidade: Major

- **Escopo:** linhas 262–268, 508, 543, 575 e 952.
- **Problema:** três afastamentos do brief não estão em "Ajustes ao brief": a P10 (flash em vez da chave `status`), a P21 (sem `unlocked`) e a P13 (busca sem telefone e e-mail). Também não está dito como a `proposta-no-funil` lê o código da recusa.
- ***Sugestão:*** PROPOSE FIX.
- ***Justificativa:*** são decisões do autor tomadas na r1 (A3, A4 e A15), mas o documento não as registra como ajustes ao brief.
- ***Edição proposta:*** acrescentar três linhas em "Ajustes ao brief":
  - **P10:** a recusa de estado chega à tela como flash `warning` com a mensagem (§7), e não como erro na chave `status`. O código continua na `CrmDealTransitionException::$code` para quem chama o service ou a Action por código. A `proposta-no-funil` chama a Action direto e lê o código da exceção.
  - **P21:** sem `unlocked`, porque nenhum fluxo destrava (R4).
  - **P13:** a busca de contatos não devolve telefone nem e-mail (P-08).

### [A5] [`egm-design`] - Severidade: Major

- **Escopo:** linhas 276, 280 e 489–496.
- **Problema:** uma etapa onde uma oportunidade fechou nunca mais pode ser excluída, nem escondida.
- ***Sugestão:*** PROPOSE FIX, com escolha do autor.
- ***Justificativa:*** a FK `restrict` com soft delete e a regra `not_open` tornam a P11 inviável para etapas usadas.
- ***Edição proposta*** (escolher uma):
  - **(a) `is_active` em funis e etapas, como nos motivos (P22).**
    - Coluna `is_active` boolean, padrão true.
    - Uma etapa inativa sai do quadro e das opções de mover, mas continua nas oportunidades fechadas.
    - O funil padrão não pode ser desativado.
    - Novas rotas `tenant.crm.pipelines.toggle-active` e `tenant.crm.stages.toggle-active` (`crm.pipelines.edit`), mais os métodos `togglePipelineActive`/`toggleStageActive` e os testes.
    - As rotas novas sobem de 31 para 33 (ou 32 com A1-b).
    - Mover para uma etapa inativa é recusado.
  - **(b) Risco aceito.** Em "Riscos": uma etapa ou um funil onde alguma oportunidade fechou não pode mais ser excluído; o usuário renomeia a etapa. A desativação fica para quando houver pedido. Nova Alternativa S, "`is_active` em funis e etapas", rejeitada por escopo.

### [A6] [`egm-design`] - Severidade: Major

- **Escopo:** linhas 514, 516–531 e 716.
- **Problema:** um contato criado pelo cadastro rápido fica órfão depois que a oportunidade é excluída. Além disso, quem só tem `crm.deals.create` restaura um contato excluído pelo módulo Cadastros.
- ***Sugestão:*** PROPOSE FIX, com escolha do autor.
- ***Justificativa:*** as duas lacunas são reais. A regra de retenção (LGPD) e a de restauração são decisões de produto.
- ***Edição proposta*** (escolher uma combinação):
  - **Órfão:**
    - **(a1)** o `CrmDealService::delete` chama `Contact::deleteIfOrphaned()` depois do commit da exclusão. O método confere os papéis e as oportunidades restantes (item 11).
    - **(a2)** risco aceito: o contato fica, sem tela, até que a `proposta-no-funil` ou uma tela de contatos trate a retenção.
  - **Restaurar:**
    - **(r1)** o `storeQuick` não restaura: um documento de contato excluído é recusado com erro em `cpf_cnpj` ("Este documento pertence a um contato excluído. Peça ao responsável pelos Cadastros para restaurá-lo.");
    - **(r2)** mantém a restauração e registra o risco.

### [A7] [`egm-design`, `egm-implementation-readiness`] - Severidade: Major

- **Escopo:** linhas 518–531, 541, 575 e 716.
- **Problema:** o Plano técnico não define a resposta do `tenant.crm.contacts.store`, e a linha 575 diz que toda escrita é redirect.
- ***Sugestão:*** PROPOSE FIX.
- ***Justificativa:*** o item 40 já fala em JSON. Falta levar isso ao Plano técnico e fixar o formato.
- ***Edição proposta:***
  - **"Cadastro rápido" no Plano técnico:** "Responde JSON `{contact: {id, name, type, document_masked}}`, com 201 quando cria e 200 quando devolve um existente ou restaurado. O erro de validação é o 422 padrão do Laravel (`{message, errors}`)."
  - **Linha 575:** "toda escrita, exceto o `contacts.store` (JSON), responde com redirect…".
  - **Item 43:** novo caso, com o status e as chaves.

### [A8] [`egm-design`] - Severidade: Major

- **Escopo:** linhas 260–268 e 720–846.
- **Problema:** faltam alternativas avaliadas para quatro decisões que mudaram o brief.
- ***Sugestão:*** PROPOSE FIX.
- ***Justificativa:*** cada ajuste ao brief tem um caminho rejeitado, e o leitor precisa do motivo.
- ***Edição proposta:*** quatro alternativas novas, no formato fixo (A favor, Contra, Motivo da rejeição):
  - **S, "Trava só no domínio":** depende do A3; se o autor escolher (a), a alternativa rejeitada passa a ser "trava na policy".
  - **T, "Uma só permissão `crm.all_deals.view` para ver e alterar":** a P7 original. Rejeitada porque um Analista precisa ver todas sem alterar.
  - **U, "Concorrência otimista (`updated_at` no formulário)":** rejeitada pelo volume e por exigir mudança na 003.
  - **V, "Máscara com os 4 últimos dígitos e e-mail opcional":** a P13 original. Rejeitada para reusar o `DocumentMaskHelper` e porque o e-mail vazio quebra os envios de Documentações.

### [A9] [`egm-design`] - Severidade: Major

- **Escopo:** linhas 293, 394, 421 e 478.
- **Problema:** depois da perda pelo sistema, o `won_at` fica indefinido, e a métrica `won_this_month` pode contar uma oportunidade `lost`.
- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **Schema de `crm_deals`:** "invariante: `won_at` só é preenchido com `status = won`, e `lost_at` só com `status = lost`".
  - **Actions (`handleBySystem`):** "zera `won_at`, grava `lost_at`; o `won_at` anterior fica no evento `won` do histórico".
  - **Métricas:** `won_this_month` filtra `status = won`.
  - **Item 29:** novo caso, ganho → perda pelo sistema: `won_at` nulo e fora de `won_this_month`.

### [A10] [`egm-structural`] - Severidade: Major

- **Escopo:** linhas 63–101 e 121–202.
- **Problema:** as Metas e as Jornadas não cobrem as buscas, o cadastro rápido, as métricas, os motivos de perda, a gestão do catálogo e as atividades de outro autor.
- ***Sugestão:*** PROPOSE FIX.
- ***Justificativa:*** o `spec.md` deriva das Metas e das Jornadas (§15.4). Sem elas, essas regras ficam sem critério de aceite. Faço curto, seguindo a orientação da Etapa 8 de não inchar o texto.
- ***Edição proposta:***
  - **Metas, três itens de uma linha cada:**
    - Apoio ao Vendedor (buscas de contato, de item e de dono, e cadastro rápido);
    - Métricas (cinco campos por funil);
    - Motivos de perda (CRUD, motivos de sistema protegidos).
  - **J8, catálogo:** "Dado um funil padrão com uma oportunidade numa etapa; quando o Gestor tenta excluir essa etapa, o funil padrão e o último funil; então recebe `warning` com o motivo em cada caso. Quando tenta editar um motivo de sistema, também."
  - **J9, atividades:** "Dado uma atividade de A numa oportunidade de B; quando C, sem `all_deals.edit`, tenta editá-la, recebe 403; A edita."
  - **J10, cadastro rápido e buscas:** "Dado um contato já cadastrado; quando o Vendedor informa o mesmo documento, recebe o existente; quando busca, vê o documento sem dígitos completos (conforme B3)."

### [A11] [`egm-structural`, `egm-style`, `egm-comprehension`, `egm-zoom-out`] - Severidade: Major

- **Escopo:** linhas 6–8, 54, 105, 256, 265–268, 738, 750, 804, 846, 865 e 1261.
- **Problema:** as letras A e B são usadas por três séries ao mesmo tempo, os IDs da r1 não têm fonte, e as decisões citadas não têm link.
- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **Legenda da linha 8, estendida:**
    - `Pn` = padrão do brief da 002;
    - `P-nn`/`D-nn` = constituição;
    - "integração A8/B13" = achado do brief da integração;
    - "Alternativa X" = alternativa deste documento;
    - `RN-CAD-01` = regra de Cadastros (documento só com dígitos).
  - **Texto:** aplicar os prefixos onde aparecem (linhas 54, 738, 750–751).
  - **IDs da r1:** tirar A1/A2/A14/A16 e citar "revisão r1 ([relatório](reviews/r1-consolidated_review_report.md))".
  - **"Rejeitada pelo autor na finalização do rascunho" (Alternativa K):** citar o commit `215a4b0`.
  - **Linha 865:** apagar a legenda repetida.

### [A12] [`egm-style`, `egm-design`, `egm-comprehension`, `egm-codebase-details`] - Severidade: Major

- **Escopo:** linhas 142, 237, 264, 386, 421, 668, 711, 803 e 859.
- **Problema:** cinco contradições internas.
- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **142 (J2):** "Editar os itens ou mover de etapa é recusado com `not_open`; as demais ações seguem a matriz."
  - **386 (Travada):** "A ação é aceita só se a coluna do status disser 'sim' e, com a oportunidade travada, a coluna 'Travada' também disser 'sim'. Se mais de uma recusa se aplica, vale a primeira na ordem de checagem."
  - **668 e 859 (`down()`):**
    - Na 668, citar o precedente só pelo `up()` (`2026_12_04_100002…:37-38`).
    - Na 859, separar as duas regras: "a `seed_crm_defaults` remove só os registros semeados e sem uso; os `down()` de permissões removem as 13 permissões e, por cascata, as concessões feitas à mão".
  - **711 (concorrência):** "Toda escrita bloqueia a linha, mas só as transições reconferem o estado. Nos campos comuns vale a última gravação, e a edição anterior se perde sem aviso."
  - **264, 421 e 803 (aninhamento):**
    - Na 264, restringir a frase ao `run` aninhado (`Tenancy.php:43-45`) e acrescentar: "o `DB::transaction` aninhado vira savepoint no MySQL (comportamento do Laravel)".
    - Na 421: "a segunda chamada não lança exceção, então não desfaz a transação de quem chama".
    - Na 803: alinhar com a 264, porque o `run` do mesmo tenant restaura o mesmo tenant e, na prática, não muda o contexto.

### [A13] [`egm-zoom-out`, `egm-implementation-readiness`, `egm-comprehension`] - Severidade: Major

- **Escopo:** linhas 279, 492, 1090 e 1343–1346.
- **Problema:** o `StoreCrmPipelineRequest` não valida as `stages`. Além disso, `color` e `probability` são NOT NULL e não têm padrão.
- ***Sugestão:*** PROPOSE FIX, com escolha do autor para os padrões.
- ***Edição proposta:***
  - **Item 39 (`StoreCrmPipelineRequest`):** `stages` array obrigatório com `min:1`, mais `stages.*.name`, `stages.*.color` e `stages.*.probability`, com as regras do `StoreCrmStageRequest`.
  - **Item 43:** caso de `formRequest()` para um funil sem etapas.
  - **Padrões** (escolher um):
    - **(a)** `color` e `probability` obrigatórios nos requests; a coluna continua sem padrão;
    - **(b)** padrão na coluna: `probability` 0 e `color` `#64748b`; os dois ficam opcionais nos requests.

### [A14] [`egm-zoom-out`, `egm-implementation-readiness`] - Severidade: Major

- **Escopo:** linhas 128–133, 362, 442, 946–951, 1109–1124, 1322–1340 e 1401.
- **Problema:**
  - Os `items.*` no `store` duplicam o `storeItem`, e a tela não os usa.
  - As chaves de erro de cada caminho não estão definidas.
  - O update de item depende de `item_type`, que não vem no corpo.
  - O desconto é conferido em dois lugares.
- ***Sugestão:*** PROPOSE FIX, com escolha do autor.
- ***Justificativa:*** confirmado que o mock cria a oportunidade com `items: []`.
- ***Edição proposta*** (escolher uma):
  - **(a) Tirar os itens do `store`.**
    - A J1 passa a ser `store` seguido de `storeItem`.
    - O `StoreCrmDealRequest` perde `items`.
    - O `CrmDealService::store` não recebe itens.
    - As chaves de erro ficam simples: `item_type`, `product_id`, `service_id`, `quantity`, `unit_price` e `discount`.
    - O update de item é parcial (`sometimes`), e o `name` é conferido no service conforme o tipo gravado.
    - O desconto é conferido só no service, com os valores finais, e sai do `after()` do request.
    - Ajustar os itens 9, 24, 28, 39 e 43.
  - **(b) Manter os itens embutidos.**
    - As regras de item ficam num só método estático (`StoreCrmDealItemRequest::itemRules(string $prefix)`), reusado pelo `StoreCrmDealRequest`.
    - As chaves de erro ficam `items.{i}.<campo>` no `store` e `<campo>` no `storeItem`/`updateItem`.
    - O update e o desconto seguem o (a).

### [A15] [`egm-implementation-readiness`, `egm-codebase-details`] - Severidade: Major

- **Escopo:** linhas 1042–1047 (item 18).
- **Problema:**
  - O plano manda mudar uma asserção que continua certa.
  - O teste de idempotência da migration central rodaria no banco do tenant.
- ***Sugestão:*** PROPOSE FIX.
- ***Justificativa:*** conferido em `CrmPermissionsTest.php:57-84`.
- ***Edição proposta:***
  - **Primeiro bullet:**
    - "o teste do catálogo central passa a esperar as 15, por causa da migration central (item 15)";
    - "o teste do tenant provisionado passa a esperar as 15, por causa do `apply()` do `TenantRegistry`".
  - **Bullet do Analista:** sai, com a nota "o teste da linha 57 continua igual: ele apaga as `crm.*` e roda só a migration antiga".
  - **Caso "a migration central é idempotente":** "roda dentro de `tenancy()->central(fn () => …)`, como o `ServicesUnificationTest.php:36`".

### [A16] [`egm-implementation-readiness`, `egm-style`] - Severidade: Major

- **Escopo:** linhas 1146 e 1150.
- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **Item 29 (`handleBySystem`):** "um código inexistente no tenant ou que não é de sistema lança `InvalidArgumentException` (erro de programação de quem chama, não recusa de estado)".
  - Mais os dois casos no teste.

### [A17] [`egm-implementation-readiness`, `egm-codebase-details`] - Severidade: Major

- **Escopo:** linhas 494, 499, 1092, 1096, 1102, 1199 e 1206.
- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **`deleteStage` e delete de motivo:** "contando com `withTrashed()`".
  - **Plano técnico (Catálogos):** "a contagem inclui oportunidades excluídas, por causa da FK `restrict`".
  - **Itens 30 e 31:** um caso com uma oportunidade excluída que aponta para a etapa ou para o motivo.

### [A18] [`egm-implementation-readiness`, `egm-zoom-out`] - Severidade: Major

- **Escopo:** linhas 554, 1230–1232 e 1296.
- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **`list`:**
    - Sem `pipeline_id`, `stages` e `metrics` vêm do funil padrão, e `deals` traz todos os funis.
    - O `status` padrão é `open`.
    - `deals` é `paginate(25)->withQueryString()` (§10.2).
  - **`metrics`:** a assinatura passa a ser `metrics(User $user, int $pipelineId, Tenant $tenant): array`.
  - **Item 37:** caso sem filtro.

### [A19] [`egm-implementation-readiness`, `egm-codebase-details`] - Severidade: Major

- **Escopo:** linhas 1394–1399.
- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **Item 43, mecânica:**
    - o request é montado com `formRequest(<Request>::class, [...])`;
    - a sessão com `$request->setLaravelSession(app('session.store'))`;
    - o flash é conferido com `session('success')`/`session('warning')`;
    - a recusa da policy com `expect(fn () => …)->toThrow(AuthorizationException::class, '<mensagem>')`.
  - **Texto:** trocar "responde 403" e "pela rota" por "lança `AuthorizationException`".

### [A20] [`egm-implementation-readiness`] - Severidade: Major

- **Escopo:** linhas 557 e 1292–1293.
- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **"Contrato com a 003":** as atividades ganham `created_at`.
  - **Item 37:** compara também as chaves de `items` e de `activities` com o tipo TS, listando as diferenças aceitas (`item_id` do TS, contra `product_id`/`service_id`).

### [A21] [`egm-implementation-readiness`, `egm-codebase-details`] - Severidade: Major

- **Escopo:** linhas 990–994 (item 12a).
- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **Item 10a:** passa a cobrir `app/Models/Product.php` e `app/Models/ProductCategory.php`, que ganha `HasFactory`.
  - **Item 12a:** o `ProductFactory` preenche `name`, `product_category_id`, `sku` e `barcode` (únicos juntos, com `fake()->unique()`), `cost_value`, `sell_value`, `unit_of_measure` e `status` ativo. Os nomes das colunas são conferidos na migration `2026_05_11_130945_create_products_table.php`.

### [A22] [`egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Major

- **Escopo:** linhas 967, 1133 e 1163.
- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **Item 10:**
    - `deal()` em `CrmActivity`, `CrmDealItem` e `CrmDealHistory`;
    - cada `belongsTo` com a FK explícita (`owner()` → `user_id`, `author()` → `user_id`, `pipeline()` → `crm_pipeline_id`, `stage()` → `crm_stage_id`, `lossReason()` → `crm_loss_reason_id`).
  - **Item 25:** o `findById` da atividade usa `whereHas('deal')` e dá "não encontrado" quando a oportunidade foi excluída.

### [A23] [`egm-codebase-details`, `egm-implementation-readiness`] - Severidade: Major

- **Escopo:** linha 1350.
- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **`StoreCrmQuickContactRequest`:**
    - `type` obrigatório com `Rule::enum(PersonTypeEnum::class)`;
    - `prepareForValidation()` tira a máscara de `cpf_cnpj`;
    - `CpfRule` para `PF` e `CnpjRule` para `PJ`, como o `StoreContactRequest`.

### [A24] [`egm-codebase-details`, `egm-implementation-readiness`, `egm-design`] - Severidade: Major

- **Escopo:** linhas 355–366, 1076 e 1327–1329.
- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **Item 39:** `unit_price` e `discount` com `max:99999999999` (R$ 999.999.999,99).
  - **Item 20a:**
    - Com `quantity` até 9.999.999.999 centésimos, o produto fica abaixo de `PHP_INT_MAX`, e o PHPDoc declara os limites.
    - O `lineGross` recebe `quantity` como string decimal com até duas casas, já validada.
    - Ele separa a parte inteira da parte decimal pelo ponto e completa a parte decimal com zeros até duas casas.
    - Não usa float.

### [A25] [`egm-style`, `egm-implementation-readiness`, `egm-zoom-out`] - Severidade: Major

- **Escopo:** linhas 437, 865, 1110, 1117 e 1240–1247.
- ***Sugestão:*** PROPOSE FIX.
- ***Justificativa:*** a regra do dono válido é de domínio. No `User`, ela some da questão de ordem e é reusada pela busca.
- ***Edição proposta:***
  - **`User` (alterar), novo item 10b:** `scopeEligibleCrmOwners(Builder $query)`, que filtra `status` ativo, sem soft delete e com `crm.deals.edit`.
    - A permissão é consultada por `whereHas` em `roles.permissions` e em `permissions`, e não por `User::permission()`, que lança `PermissionDoesNotExist` quando a permissão falta no tenant.
  - **Onde o escopo é usado:** o `CrmDealService` (`store`, `transfer`) e o `CrmLookupService::owners`.
  - **Item 33:** perde "Ordem" e `validOwnersQuery`.
  - **Plano técnico, linha 437:** a mesma mudança.
  - **Testes:** um caso no item 14 (ou 37).

### [N1] Código morto e casos raros - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX em parte e DECLINE em parte.
- ***Edição proposta:***
  - **`not_deletable`:** declarar na matriz e no item 9 que é inalcançável na 002 e que existe para a `proposta-no-funil`.
  - **Índice `won_at`:** sai, com o gatilho de revisão mantido.
- ***DECLINE:*** `crm_pipelines.code`. Ele é a chave natural da semente (P20), decidida no brief. Mantenho.

### [N2] Formato do evento `reopened` - Severidade: Nit

- ***Sugestão:*** DECLINE.
- ***Justificativa:*** o formato `status|ISO` foi decidido pelo autor na r1 (A17). A redundância custa pouco e deixa o evento legível sozinho.

### [N3] 404 contra 403 no `detail` - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:*** uma frase em Visibilidade: "o `visibleTo` no `detail` é defesa em profundidade; pela rota, o controller autoriza antes, e a resposta é 403".

### [N4] Duplicação e altitude - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX em parte e DECLINE em parte.
- ***Edição proposta:***
  - Os itens 9, 26 e 27 citam a matriz e "Onde cada regra fica" em vez de repetir a ordem das checagens.
  - O Plano técnico perde os `arquivo:linha` das linhas 280, 496, 520, 527–528, 537 e 542, que ficam nos itens.
  - A conta do `lineGross` fica só no item 20a.
  - As listas de controllers e de requests do Plano técnico viram "ver itens 39 e 40".
  - Sai o PHPDoc sobre a migration antiga no item 15.
- ***DECLINE:*** o comando da §8 escrito por extenso foi pedido pelo autor na r1 (A23). Fica.

### [N5] O contrato com a `proposta-no-funil` prescreve a implementação dela - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:*** a coluna "Na `proposta-no-funil`" vira "previsto no brief da integração (§6.2); a forma final é decidida na `proposta-no-funil`".

### [N6] Riscos - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:*** cinco ajustes em Riscos.
  - "Rotas sem tela" passa a cobrir as rotas de oportunidade (a 003 pode ajustar a resposta sem quebra de contrato).
  - Novo risco: a seed recria o que foi apagado depois de um rollback.
  - Novo risco: a unicidade de nome existe só no request, então duas gravações simultâneas podem duplicar o nome.
  - "O desempenho não foi medido; quem implementar a 003 confere o gatilho de 2000 abertas".
  - O throttle ganha o número: 30 por minuto, cerca de 43 mil por dia por usuário.

### [N7] Nomes - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **Controllers (§4a):** `TenantCrmDealOwnerController` vira `TenantTransferCrmDealController`, e `TenantCrmContactController` vira `TenantStoreCrmQuickContactController`.
  - **Exceção:** `CrmCatalogInUseException` vira `CrmCatalogRefusalException`.
  - **Linha 708:** "bloqueio" vira "recusa de exclusão".

### [N8] Frases curtas - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **PHPDoc do `lock`:** "não confere o status; quem chama decide".
  - **Linha 55:** "e Analista".
  - **Linha 19:** "uma delas (`crm.deals.view`) controla o menu".

### [N9] Item 19 - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:*** trocar a busca em aberto por uma lista fechada: "`ProposalPolicyTest`, `ProposalServiceTest`, `RedirectProposalRestrictedUsersTest`, `ReportZipBuilderTest` e `ServicesUnificationTest` usam esses cargos sem depender de `crm.*`, e não mudam".

### [N10] Permissões e limites - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **Matriz:** nova linha "Criar": `crm.deals.create`, e outro dono só com `crm.deal_owners.edit`.
  - **Policy:** `all_deals.edit` implica `all_deals.view`.
  - **Justificativa do `addActivity`:** quem vê pode registrar contato.
  - **Throttles:** `crm-quick-contact`, de 10 por minuto, separado do `crm-lookup`.
  - **Busca de itens:** aceita `crm.deals.create` ou `crm.deals.edit`.
  - **`CrmRoutesTest`:** confere que a chave do limitador separa tenants, como o `DocumentsRoutesTest.php:55-67`.

### [N11] Logs e P-01 - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - O log da `QueryException` traz o `getCode()` (SQLSTATE).
  - `record` e `recalculateTotal` declaram no PHPDoc que exigem contexto.
  - No `Log::error`, `'id'` só quando houver.

### [N12] Deploy e verificação - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - Deploy: rollback em ordem (`tenants:rollback` antes do central), mais `optimize:clear`.
  - Ponto de checagem da Fase 1: incluir `EmployeeServiceTest` e `SupplierServiceTest`.

### [N13] Métricas, lista e atividade de oportunidade excluída - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:*** uma frase em Métricas: "as métricas de fechamento contam as excluídas; a lista não as mostra". A atividade de uma oportunidade excluída fica coberta pelo A22.

### [N14] Estrutura do documento - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **Matriz:**
    - a legenda cobre os valores condicionais;
    - o `not_deletable` vai para as células de status;
    - os nomes de permissão aparecem completos.
  - **Tabela de rotas:** ganha a coluna "Middleware extra".
  - **Controllers:** todos listam as ações.
  - **Linha 411:** a regra das assinaturas vale só para services de escrita e Actions.
  - **Diagrama do fluxo:**
    - Services e Actions em caixas separadas, ligadas ao `CrmDealHistoryService`;
    - o `CrmDealQueryService` vai direto ao banco;
    - o `lock` aparece como entrada da `proposta-no-funil`.
  - **Alternativas e Riscos:** formato único (título "Alternativas avaliadas"; "Motivo da rejeição" com uma abertura só; *Impacto:* e *Mitigação:*/*Risco aceito:* em cada risco).
  - **Legenda dos padrões:** avisar que o brief não tem P4, P5 nem P9.

### [N15] Estilo - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:*** aplicar as reescritas pontuais dos relatórios r2 (Etapa 7 N23, N24 e N26–N28; Etapa 9 N1–N5, N7–N12, N14, N15 e N17):
  - cortar repetições;
  - nomear `ApplicantService` e `SellerService`;
  - "até N caracteres";
  - "salvo `recalculateTotal` e `lock`";
  - listar os campos do `update`.
  - A renumeração dos itens com sufixo (10a, 12a…) fica para depois de todas as edições.

### [N16] Detalhes do plano - Severidade: Nit

- ***Sugestão:*** PROPOSE FIX.
- ***Edição proposta:***
  - **Rótulos do `CrmActivityTypeEnum`:** Ligação, Reunião, E-mail, Tarefa e Anotação.
  - **Item 40:** tabela rota → método → mensagem de sucesso.
  - **Ordem das recusas no delete de funil:** `default` → `last` → `in_use`.
  - **Casos que faltam:**
    - item 31: `transfer` e `addActivity`;
    - item 28: as operações sem efeito e o recálculo no `updateItem`/`deleteItem`.
  - **Seeder:**
    - dados de usuário e de contato (e-mail, senha `password`, status ativo, tipo, documento, celular);
    - itens e atividades criados só com `wasRecentlyCreated`;
    - contato procurado com `withTrashed()` e restaurado;
    - gravação direta, sem services, com o `total_value` calculado;
    - unidade em centavos;
    - "Nivel" como no mock;
    - comando `tenants:run db:seed --option="class=CrmDealSeeder"`, como no `composer.json:86`.
  - **Referências imprecisas:** `CrmPermissionsTest.php:65-72`; `TenantPermissionServiceTest.php:85`.
  - **Item 16:** retorno `: array` com `@return`.
  - **Item 27:** o `delete` usa `$this->update(...)->allowed()`.
