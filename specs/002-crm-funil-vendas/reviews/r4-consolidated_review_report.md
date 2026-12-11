# Relatório consolidado da revisão (rodada 4)

**Alvo:** `specs/002-crm-funil-vendas/design.md` (1657 linhas, commit `4ce2fe2`). A faixa da especificação (FeatureRange) vai da linha 1 à 954, e a do plano de implementação (DetailedRange) da 955 à 1657.

**Modo:** relatório consolidado, com todas as etapas.

**Contexto dado aos revisores:**
- `specs/constitution.md`
- `docs/convencoes_de_desenvolvimento.md`
- `specs/violacoes-conhecidas.md`
- `docs/modulos/crm/overview.md`
- `specs/concepts_brief_integracao_crm.md`
- `specs/002-crm-funil-vendas/concepts_brief.md`
- `specs/002-crm-funil-vendas/reviews/r1-consolidated_review_report.md`, `r2-consolidated_review_report.md` e `r3-consolidated_review_report.md` (links do próprio documento)

A Etapa 6 leu só o documento.

**Relatórios por etapa:**
- Etapa 5: [`r4-zoom_out_report.md`](r4-zoom_out_report.md): 0 Blockers, 0 Majors, 5 Nits.
- Etapa 6: [`r4-comprehension_report.md`](r4-comprehension_report.md): 0 Blockers, 2 Majors, 6 Nits.
- Etapa 7: [`r4-critic_report.md`](r4-critic_report.md): 0 Blockers, 5 Majors, 34 Nits.
- Etapa 8: [`r4-intermediate_zoom_out_report.md`](r4-intermediate_zoom_out_report.md): 0 Blockers, 2 Majors, 9 Nits.
- Etapa 9: [`r4-implementation_readiness_report.md`](r4-implementation_readiness_report.md): 1 Blocker, 6 Majors, 29 Nits.

Os três revisores da Etapa 9 foram interrompidos uma vez pelo limite de uso da API e retomados do ponto em que pararam. Nenhum relatório ficou incompleto.

**Depois de juntar os achados repetidos:** 1 🔴 Blocker, 11 🟡 Majors e 11 🟢 grupos de Nits.

**Pontos já decididos, não reabertos:** `crm_pipelines.code` só para rollback (r2), formato `status|ISO` do `reopened` (r2), comando da §8 por extenso (r2), teto de R$ 1.000.000,00 por unidade (r3), o CRM não chamar `deleteIfOrphaned` (r3, Alternativa X), `items` embutidos no `store` (r2 A14), `is_active` nos catálogos (r2 A5) e os nits de estilo da r3 N7. Nenhum revisor achou texto que contradiga essas decisões.

**Veredito:** a especificação não pode ser aprovada nesta rodada, mas está perto. O único Blocker é de mecânica de teste e se corrige com uma linha no helper. Dos 11 Majors, só dois mudam o desenho (A1, IDOR nos itens; A4, métricas). Os outros são texto que afirma mais do que o sistema faz, ou decisões de contrato com a 003 ainda em aberto.

**Leitura geral:**
- O desenho se estabilizou. As Etapas 5 e 8 não acharam nenhum Major de desenho: o zoom out inicial aprovou com ressalvas, e o intermediário só corrigiu as correções propostas.
- Os achados novos caem em três frentes:
  - **Promessas maiores que o sistema:** o telefone que a busca esconde e o quadro mostra (A2), a saída do contato órfão que não existe (A3) e a proteção das métricas que reabrir anula (A4).
  - **Mecânica dos testes e do plano:** o `Gate` sem usuário (B1), o item de outra oportunidade (A1) e a premissa errada sobre cargos (A10).
  - **Pendências da r3 que voltaram sem decisão registrada:** os caminhos do item 47 (A8), o funil inativo no `board` (A9), o `findTrashedByDocument()` (N5) e vários nits de estilo da r3 N3. Se o autor recusar algum, a recusa precisa ficar no `goldfish_review_report.md` desta rodada, para não voltar na r5.
- A Etapa 8 mostrou que quase tudo se fecha **tirando** texto ou código. Onde uma ação tem duas saídas, a saída da Etapa 8 aparece primeiro.

Os IDs abaixo (B, A, N) valem só para esta rodada.

---

## 🔴 Blockers

### B1. O helper do `CrmHttpTest` não autentica o usuário, e o `Gate` nega tudo
- **Origem:** Etapa 9: `egm-codebase-details-4-B1` e `egm-implementation-readiness-4-M2`.
- **Linhas:** 1569, 1601–1610.
- **Problema:**
  - O `crmControllerRequest()` só faz `setUserResolver(fn () => $user)` no request montado à mão.
  - O `Gate::authorize` não lê o usuário do request: usa o resolver do `AuthManager` (`auth()->user()`). Sem usuário autenticado, recebe `null`, e as abilities da `CrmDealPolicy` (com `User $user` não anulável) negam tudo.
  - Consequências:
    - "editar uma oportunidade travada pelo próprio dono passa pela policy" lança `AuthorizationException` em vez do flash `warning`;
    - o caso da J9 (autor edita a atividade) falha;
    - "a oportunidade de outro dono lança `AuthorizationException`" passa pelo motivo errado e não prova nada.
- **Correção:**
  - O helper chama também `test()->actingAs($user)` (modelo: `tests/Feature/TenantDriveControllerTest.php:15`) e mantém o `setUserResolver`, que alimenta o `$request->user()` passado ao service.
  - Na linha 1602, dizer que o `Gate` lê o usuário autenticado, e não o do request.

---

## 🟡 Majors

### A1. O item de outra oportunidade pode ser alterado ou apagado (IDOR)
- **Origem:** Etapa 9: `egm-implementation-readiness-4-M1`.
- **Linhas:** 651–652, 1252–1260 (item 28) e 1301–1320 (item 32).
- **Problema:** a rota autoriza `update` sobre `{id}`, mas o plano não diz que `{itemId}` pertence a essa oportunidade. Com `CrmDealItem::findOrFail($itemId)`, o dono da oportunidade A altera um item da B, de outro dono, e o `recalculateTotal` vai para a oportunidade errada.
- **Correção:**
  - Item 28: "o item é carregado por `$deal->items()->whereKey($itemId)->firstOrFail()`, com o `$deal` já relido com `lockForUpdate`; um item de outra oportunidade dá `ModelNotFoundException` (404)".
  - Item 32: caso "`updateItem`/`deleteItem` com o `itemId` de outra oportunidade lança `ModelNotFoundException`, e o item continua intacto".

### A2. A busca esconde o telefone, mas o quadro devolve o telefone de qualquer contato ligado
- **Origem:**
  - Etapa 6: achado 2;
  - Etapa 7: `egm-design-4-M1`, `egm-style-4-N12` e parte de `egm-style-4-N20` ("nem mascarado" repetido);
  - Etapa 8: Z1.
- **Linhas:** 98, 601, 611, 619–620, 759 e 944. No plano: 1247 e 1500–1501.
- **Problema:**
  - Pela r1, a busca de contatos não devolve telefone nem e-mail, para o Vendedor não ver os dados de todo o tenant.
  - O `store` e o `update` aceitam qualquer `contact_id` existente (1500), e o `board`, a `list` e o `detail` devolvem `contact_phone` (611, 620). Um Vendedor só com as permissões padrão liga a própria oportunidade a `contact_id = 1, 2, 3…` e lê o telefone de qualquer contato, inclusive de funcionários e fornecedores. Um acerto na busca exata ou no cadastro rápido devolve o `id`, que leva ao mesmo resultado.
  - As linhas 601, 759 e 944 prometem uma barreira que não existe, e a 601 ("só o nome") também contradiz a saída da busca (595: `fantasy_name` e `type`).
- **Opções:**
  - **(a) Assumir que é minimização (Etapa 8, recomendada).** Só texto.
    - A 601 diz que a busca não devolve telefone nem e-mail para reduzir a exposição em massa, e que o telefone aparece só nas oportunidades que o usuário vê.
    - Uma entrada em "Riscos" aceita que quem tem `crm.deals.create` lê o telefone de um contato ao ligá-lo a uma oportunidade.
    - A 944 deixa de prometer "nem telefone ou e-mail"; "nem mascarado" fica só em 302 e 600.
    - Opcional: tirar `contact_phone` do `board` e da `list` e deixá-lo só no `detail` (o único consumidor é o `DealDetailDrawer.vue:187`, e o campo é opcional em `Deal.ts:47`). O custo é uma linha a mais nas diferenças aceitas do item 43 (1440).
  - **(b) Fechar o caminho (Etapa 7).** O `contact_phone` sai do contrato para quem não tem permissão de Cadastros. A Etapa 8 rejeita esta saída: ela cria serialização condicionada a permissão e testes novos, e o vendedor precisa do telefone para ligar.

### A3. O texto afirma uma saída para o contato órfão que o sistema não tem
- **Origem:**
  - Etapa 7: `egm-design-4-M2` e parte de `egm-style-4-N20` (589);
  - Etapa 8: Z6.
- **Linhas:** 589 e 936. Correção também em "Riscos" (744–763).
- **Problema:**
  - A 589 diz que "um contato sem papel e sem oportunidade só sai pelo Cadastros". Não existe rota de exclusão de contato, e o `ContactService` não tem `delete`. Hoje um contato só sai por `deleteIfOrphaned()`, chamado na exclusão de cliente, fornecedor ou funcionário (`ClientService.php:63`, `EmployeeService.php:71`, `SupplierService.php:69`).
  - O contato do cadastro rápido, e o contato cujo papel foi excluído enquanto havia oportunidade, ficam sem caminho direto de remoção, com dados pessoais retidos.
  - A Etapa 8 mostra que essa lacuna é anterior à 002: os contatos de requerente e de vendedor do imóvel também não chegam ao `deleteIfOrphaned()`.
- **Correção (Etapa 8):**
  - Apagar a frase da 589 e remeter à Alternativa X. A 936 já descreve a única saída real (cadastrar como cliente e excluir o cliente). Com isso a 589 fica curta e não precisa ser dividida.
  - Uma entrada curta em "Riscos" diz que contatos sem papel ficam retidos e que a lacuna é anterior e do Cadastros.
  - Não prometer uma feature futura de exclusão de contato, porque esse compromisso de escopo fica fora da 002.

### A4. Contar as excluídas nas métricas não impede melhorar a conversão
- **Origem:** Etapa 7: `egm-design-4-M3`; Etapa 8: Z4.
- **Linhas:** 537 e 1455. Relacionadas: 442, 475, 532 e 719.
- **Problema:**
  - A 537 usa `withTrashed` em `won_this_month`, `conversion_rate` e `closed_deals_count` porque "excluir uma perda não melhora a conversão". O custo declarado é as métricas não baterem com a lista.
  - O Vendedor, com `crm.deals.edit` e `crm.deals.delete` por padrão (719), reabre a própria perda (442). A reabertura zera `lost_at` (475), e ele então exclui a oportunidade, já aberta. A regra não entrega a proteção que a justifica.
  - Efeito colateral: um Ganho excluído por engano fica para sempre em `won_this_month`.
- **Opções:**
  - **(a) Simplificar (Etapa 8, recomendada).** As métricas ignoram as excluídas, como a lista. Saem o `withTrashed`, a frase sobre a divergência e o caso de teste "excluir uma perdida não muda a `conversion_rate`". Uma frase em "Riscos" aceita que reabrir ou excluir altera a conversão. A decisão anterior não é reaberta, porque a r2 N13 só pediu que o comportamento fosse declarado.
  - **(b) Proteção de verdade.** Calcular a conversão pelos eventos `won`/`lost` do histórico. Isso cria uma segunda fonte para as métricas.

### A5. O risco "Desativação simultânea" tem uma mitigação que não vale e deixa o funil de fora
- **Origem:**
  - Etapa 7: `egm-style-4-M1`, `egm-design-4-N2`, `egm-structural-4-N5` e `egm-style-4-N18`;
  - Etapa 8: Z2.
- **Linhas:** 545, 746, 753, 759, 763 e 911.
- **Problema:**
  - A 753 trata de uma oportunidade **aberta** numa etapa inativa, mas a mitigação citada é a reabertura, que só vale para oportunidades fechadas. O texto não diz como achar a oportunidade, que sumiu do quadro.
  - "O volume torna a coincidência rara" (753, 911) não foi medido (763).
  - O `togglePipelineActive` também conta as abertas sem bloquear a linha, e esse caso não aparece em "Riscos".
  - As entradas 759 e 763 fogem do formato que a 746 declara: em uma falta *Impacto:*, e a outra usa o rótulo "Premissa do autor:".
  - Aplicadas como estão, as reescritas da Etapa 7 se contradizem: uma acrescenta o rótulo "Premissa do autor" na 753, e a outra pede que ele saia da 763.
- **Correção (Etapa 8):**
  - Uma só entrada, "Desativação simultânea de etapa ou funil":
    - *Impacto:* a oportunidade aberta some do quadro, mas continua na lista e nas métricas.
    - *Risco aceito:* o usuário a move de etapa ou de funil pela lista ou pelo detalhe.
    - A entrada remete a "Premissa de volume" em vez de repetir o rótulo. A 911 também passa a dizer "ver 'Premissa de volume'".
  - Na 759, acrescentar *Impacto:* e usar a ordem das outras entradas. Na 763, levar a premissa para o *Impacto:*.
  - A Etapa 8 descarta fechar a corrida no código com o bloqueio da etapa ou do funil. Fica como opção do autor.

### A6. As jornadas J8 e J9 têm o "Dado" incompleto, e a recusa "último funil" nunca dispara
- **Origem:**
  - Etapa 6: achado 3;
  - Etapa 7: `egm-style-4-M2`;
  - Etapa 8: Z3.
- **Linhas:** 77, 217, 226, 494, 544–545, 624, 1184–1186, 1222 e 1340.
- **Problema:**
  - **J8:** o "Dado" não diz o status da oportunidade. Desativar uma etapa com oportunidade aberta é recusado (550), e a factory cria a oportunidade aberta. Por isso o passo "desativa a etapa, ela sai do quadro" falharia.
  - **J9:** `updateActivity` e `deleteActivity` exigem `view` na oportunidade (445). Se A não é o dono e não tem `crm.all_deals.view`, "a mudança é aceita" falha.
  - **"Último funil":** o funil padrão não pode ser excluído (545), então o último funil que resta é sempre o padrão e a checagem nunca dispara. O único cenário sem padrão é um rollback parcial no ambiente local, e nesse cenário a 624 já quebra de qualquer forma.
- **Correção:**
  - Retirar a recusa "último funil" (Etapa 8): a linha da tabela do item 23, o caso do item 26, o teste do item 34 e o trecho da J8. Registrar em "Ajustes ao brief": "P11, último funil: coberto pela regra do funil padrão".
  - Na J8, escrever "**Dado** o 'Funil padrão', único funil do tenant, com uma oportunidade **ganha** numa etapa".
  - Na J9, escrever "**Dado** uma atividade criada pelo usuário A, que tem `crm.all_deals.view`, na oportunidade do Vendedor B".

### A7. "Só as transições reconferem o estado" é falso, e "campos comuns" não tem definição
- **Origem:**
  - Etapa 6: achado 1;
  - Etapa 7: `egm-style-4-N20` ("campos comuns");
  - Etapa 8: Z5.
- **Linhas:** 273, 752, 908, 910, 912 e 1263.
- **Problema:** pelo item 28 (1247, 1263), o `update` também relê a linha com bloqueio e confere o status e a trava. Então a 752 ("só as transições reconferem o estado") contradiz a 273 e a 1263. Além disso, nenhum trecho diz quais são os "campos comuns".
- **Correção (Etapa 8), apagando em vez de definir mais termos:**
  - Na 273, apagar "As transições de status reconferem também o estado da matriz".
  - Na 752, escrever "nenhuma escrita compara com o que o usuário leu; vale a última gravação no título, na prioridade, na data, no contato e nos itens".
  - Na 912, aplicar a mesma ideia. O termo "campos comuns" sai do resto do texto.

### A8. O item 47 não tem os caminhos dos controllers nem as assinaturas
- **Origem:** Etapa 9: `egm-implementation-readiness-4-M3` e a nota final do `egm-codebase-details`. Já tinha vindo na r3 (N5) e não foi aplicado.
- **Linhas:** 1525–1577.
- **Problema:**
  - É o único item do plano sem caminho de arquivo, e a allowlist da Fase 5 precisa da lista exata.
  - Faltam as assinaturas: o tipo do request, o tipo dos IDs e o retorno. Isso pesa nas rotas com dois parâmetros e nas rotas sem request (`win`, `reopen`, `destroy`, `toggleActive`, `setDefault`).
- **Correção:**
  - No título, listar os caminhos em `app/Http/Controllers/`: `TenantCrmDealController.php`, `TenantCrmDealStageController.php`, `TenantCrmDealStatusController.php`, `TenantTransferCrmDealController.php`, `TenantCrmDealItemController.php`, `TenantCrmActivityController.php`, `TenantCrmPipelineController.php`, `TenantCrmStageController.php`, `TenantCrmLossReasonController.php`, `TenantStoreCrmQuickContactController.php` e `TenantCrmLookupController.php`. Antes, conferir a lista contra a tabela do próprio item.
  - Na tabela, acrescentar uma coluna "Assinatura", por exemplo `update(UpdateCrmDealRequest $request, int $id): RedirectResponse`.
  - Junto, fechar o tipo do `{id}` (N9: `whereNumber` nas rotas).

### A9. O contrato não diz o que acontece com um funil inexistente ou desativado
- **Origem:**
  - Etapa 7: `egm-design-4-N4`;
  - Etapa 8: Z11;
  - Etapa 9: `egm-implementation-readiness-4-M4`.
- **Já tinha vindo na r3:** N5.
- **Linhas:** 608–613, 624, 1370–1380 (item 38) e 1443–1445 (item 43).
- **Problema:**
  - O contrato só diz o que acontece sem `pipeline_id`. Com o ID de um funil desativado ou que não existe, a resposta pode ser 404, o funil padrão ou `stages` vazio.
  - Na `list`, filtrar por um funil desativado faz sentido, porque mostra as oportunidades fechadas dele (J8). Mas `stages` traz só as etapas ativas.
- **Correção (Etapas 8 e 9):**
  - `board` e `metrics` usam `CrmPipeline::active()->findOrFail($pipelineId)` e respondem 404, como o `detail` (1376), sem cair no funil padrão em silêncio.
  - A `list` aceita o `pipeline_id` de um funil desativado em `deals`, usa o funil padrão em `stages` e `metrics`, e responde 404 a um ID inexistente.
  - No item 43, um caso para cada decisão.

### A10. A premissa do item 44 sobre cargos contradiz o código
- **Origem:** Etapa 9: `egm-codebase-details-4-M1` e `egm-implementation-readiness-4-N2`.
- **Linha:** 1463.
- **Problema:** a 1463 diz que os tenants do `createTenant()` "nascem sem cargos nem permissões". Mas as migrations de tenant criam todos os cargos: `2026_10_01_200015_add_proposal_roles.php:44` e o `apply()` chamado em `2026_10_15_100002`, `2026_10_28_100009:47`, `2026_12_04_100002:41` e na nova `100008` (`TenantPermissionService.php:72-83`). O resultado do teste não muda, porque o caso usa um usuário sem cargo.
- **Correção:** "os tenants do `createTenant()` têm os cargos criados pelas migrations, mas nenhuma permissão, porque não têm linhas em `tenant_modules` e o `SeedTenantDatabaseJob` não roda sem payload (`:45-49`)".

### A11. A Verificação espera que todos os cargos fiquem com 2 permissões
- **Origem:** Etapa 9: `egm-style-4-PM1`.
- **Linha:** 1648. Relacionadas: 754, 1144 e 1157.
- **Problema:** depois da reaplicação, o Administrador recebe as 15 `crm.*` pelo `apply()`. Quem rodar a Verificação como está escrita vai ver uma falha que não existe.
- **Correção:** "Depois da reaplicação, o Gestor, o Vendedor e o Analista ficam só com `crm.deals.view` e `crm.pipelines.view`, e o Administrador fica com as 15 `crm.*` (ver "Riscos")."

---

## 🟢 Nits

### N1. O seeder quebra as regras de "lugar único"
- **Origem:** Etapa 5: N1; Etapa 9: `egm-style-4-PN6`.
- **Linhas:** 397, 407, 1054, 1206 e 1414.
- **Problema:** as linhas citadas dizem que `total_value`, `lineGross` e o histórico só nascem pelo service. O item 42 grava tudo direto.
- **Ressalva:** a r3 N7 registrou como não adotado o "seeder pelos services". Por isso, a saída que respeita essa decisão é só ajustar o texto.
- **Opções:**
  - **(a)** O seeder passa a usar os services. Isso reabriria a escolha da r3.
  - **(b)** Restringir as frases com "fora do seeder de desenvolvimento (item 42)". Na 1206, escrever "A mesma conta serve ao service e ao seeder".

### N2. O `isVisibleTo` não tem consumidor e copia uma consulta e um cache sem necessidade
- **Origem:** Etapa 5: N2.
- **Linhas:** 517, 1063 e 1295.
- **Correção:**
  - A `view` da policy passa a ser `$deal->isVisibleTo($user)`.
  - O `isVisibleTo` confere em memória, sem a consulta e sem o cache do `Proposal.php:69-74`.

### N3. O gatilho do histórico vai como `?string` + `?int`, quando o projeto já passa o model
- **Origem:** Etapa 5: N3.
- **Linhas:** 511, 1210, 1262 e 1282.
- **Correção:**
  - As três assinaturas recebem `?Model $trigger`.
  - Só o `CrmDealHistoryService::record` grava `getMorphClass()` e `getKey()`, como faz o `ProposalDocumentService.php:66`.

### N4. O contrato com a 003 não diz de onde vêm os motivos do modal de perda
- **Origem:** Etapa 5: N4.
- **Linhas:** 604–626, 675, 701, 719 e 1059.
- **Opções:**
  - **(a)** Incluir `loss_reasons` (`id`, `name`, por `CrmLossReason::selectable()`) no `detail` ou no `board`.
  - **(b)** Na 675, dizer que essa leitura fica para a 003, feita pelo `scopeSelectable`, e corrigir o motivo da 701.

### N5. O `storeQuick` reescreve o `findTrashedByDocument()`
- **Origem:** Etapa 5: N5; Etapa 9: `egm-codebase-details-4-N1`.
- **Já tinha vindo na r3:** N4.
- **Linhas:** 576–577 e 1403.
- **Correção:** usar `$this->findTrashedByDocument($data['cpf_cnpj'])` (`ContactService.php:113-118`).

### N6. Ajustes pequenos em permissões e riscos da especificação
- **Origem:** Etapa 7: `egm-design-4-N1`, `egm-design-4-N3` e `egm-design-4-N5`; Etapa 8: Z11.
- **Correções:**
  - **`quantity` (345):** a coluna usa `decimal(7,2)` e a P15 pedia `decimal(10,2)`. Registrar em "Ajustes ao brief", com o motivo: o limite da conta em `int`.
  - **Busca de contatos (595, 671):** usar `crm.deals.create|crm.deals.edit`, como a busca de itens, porque o `update` também troca o contato.
  - **Risco da 751:** uma frase dizendo que, quando a ativação de módulo num tenant existente for implementada (`TenantService::canActivateModule`, `TenantService.php:112`, ou `Subscription::swapPlan`, `Subscription.php:153`), ela precisa chamar `applyCrmRoleDefaults()`. Sem gancho agora.

### N7. Estrutura da especificação
- **Origem:** Etapa 7: `egm-structural-4-N1` a `N4` e `N6` a `N9`; Etapa 8: Z8, Z9 e Z10.
- **Correções:**
  - **Legenda (13):** "Alternativa X" como exemplo genérico colide com a Alternativa X real. Trocar por "Alternativa <letra>".
  - **Matriz (429–446):**
    - Acrescentar à legenda os símbolos "—" (não se aplica) e "idem" (mesma regra da coluna `open`).
    - Na coluna "Quem", deixar só a ability e apagar os trechos "a rota exige …". É a saída (a) que a Etapa 8 apoia; a (b) repetiria a tabela de rotas.
  - **Diagrama (250–271):** encolher em vez de redesenhar (Etapa 8, Z9).
    - Tirar a coluna da direita e deixar o `CrmDealQueryService` só na seta de leitura.
    - Outra saída: trocar o diagrama por uma lista de camadas de 5 linhas.
  - **Referências a seções (281):** usar o título completo ou um link com âncora, no mínimo na 281.
  - **J3 e conectivos (156, 166, 206):**
    - Na J3, partir o "Então:" em bullets e dar à reabertura um "**E quando**" próprio.
    - Usar um só conectivo em todas as jornadas.
  - **Pendências da r3 N1 (66–70, 744, marcadores):**
    - Apagar o bullet da linha 70, que repete a entrada da 749.
    - Subir "Riscos" para H2 e trocar `*` por `-` é cosmético. Se o autor recusar, registrar a recusa.
  - **Alternativas (777–938):** basta o link do commit na K. Se o autor recusar a forma única para todas as rejeições, registrar a recusa.
  - **Faixa de itens (461):** escrever "itens 24 a 31 e 41".

### N8. Pontos de compreensão
- **Origem:** Etapa 6: achados 4 a 8; Etapa 8: Z7, Z10 e Z11.
- **Correções:**
  - **Códigos sem conteúdo** (P17 em 1084, "P-05, exceção" em 1412, entre outros): acrescentar uma oração curta com a regra onde o motivo fica opaco.
  - **Ordem do rollback (740):** trocar "A ordem importa: …" por "na ordem inversa da aplicação". O `down()` de tenant não lê a central.
  - **Migration antiga (1154):** nomear o arquivo, `2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php`.
  - **`handleBySystem` (455):** acrescentar "o `handleBySystem` não confere a trava; a ordem dele está na 471". Isso dispensa dividir a 471.
  - **`laravel-code-reviewer` (1653):** apagar a linha, porque descreve um passo de processo, não do desenho.

### N9. Precisão do plano
- **Origem:** Etapa 9: `egm-implementation-readiness-4-N1` e `N3` a `N8`, e `egm-codebase-details-4-N2` a `N7`.
- **Exceções e tipos:**
  - **`ModelNotFoundException` (1569–1575):** relançar a exceção junto com a `ValidationException`, para dar 404 em vez de flash `error` com `Log::error`.
  - **`{id}` (1241, 1569):** usar `whereNumber('id')`, `whereNumber('itemId')` e `whereNumber('pipelineId')` nas rotas, para que `/crm/deals/abc` dê 404 em vez de `TypeError`. Já vinha da r3 N4.
  - **`lineGross` (1201):** declarar como `public static`.
  - **`lock` (1262):** lançar `InvalidArgumentException` quando `mb_strlen($reason) > 255`.
  - **Mesmo destino (1249–1250, 1263):** as checagens de trava e status vêm antes do "não faz nada". Acrescentar um caso no item 32.
  - **Produto ou serviço excluído (1255, 1490–1491):** carregar com `withTrashed()->find()`. Registro nulo ou indisponível gera `ValidationException`.
- **Documentação no código:**
  - **Catálogo central (1128):** o item 18 nomeia as colunas e cita o modelo `2026_10_28_100002_seed_crm_module_and_permissions.php:71-90`.
  - **`MoneyHelper` (1199):** atualizar o PHPDoc da classe.
- **Testes e dados:**
  - **Vendedor com `crm.deals.view` (1155, 1158):** escrever o setup, com `findOrCreate`, `givePermissionTo` e `forgetCachedPermissions`.
  - **Seeder (1420):** dizer o CNPJ e o e-mail exatos de cada contato.
  - **Middleware (1592–1597):** acrescentar ao `CrmRoutesTest` um caso que confere o `RedirectProposalRestrictedUsersMiddleware` em todas as rotas `tenant.crm.*`. Já vinha da r3 N5.
- **Corrida no `storeQuick` (1400–1407):** como o `cpf_cnpj` é único, o segundo cadastro simultâneo dá 500. Duas saídas: (a) capturar `UniqueConstraintViolationException` e reler o contato, devolvendo `created = false`; (b) aceitar o risco em "Riscos".

### N10. Redação da especificação
- **Origem:** Etapa 7: `egm-style-4-N1` a `N11`, `N13` a `N17`, `N19` e o resto de `N20`.
- **Contradições e afirmações:**
  - **Volume do caso N19 (919):** "o mesmo problema" vem sem a escala. Sobram cerca de 10^5 candidatos de CPF, e não 1.000.
  - **Nome copiado (510):** a cópia do nome serve à renomeação, não à exclusão, porque as FKs são `restrict`.
  - **Teto (345–346, 411):** dizer o teto do `sell_value` e usar uma só unidade para a quantidade.
  - **"Não fazem nada" (457):** escrever "não alteram a oportunidade nem gravam histórico".
  - **"Fica só leitura" (756):** trocar por "não aceita edição de campos nem de itens".
- **Termos:**
  - **"contato" (448):** aqui quer dizer interação, e no resto do texto é o cadastro.
  - **"na ordem da matriz" (466, 470):** a ordem está em "Onde cada regra fica".
  - **"§6.2" (409, 560):** é a seção 6.2 do brief, e a notação "§" fica para as convenções.
  - **"ele" (63):** o antecedente é ambíguo; nomear o `overview.md`.
  - **"`trigger_*`" (170):** esses campos ficam em `crm_deal_histories`.
  - **"funil escolhido" (143):** trocar por "Funil padrão".
  - **"publicados" (108):** trocar por "implementados, com testes".
  - **"esgote o cadastro" (602):** dizer o que se esgota.
  - **"(o plano limita)" (712):** dizer o que o plano limita.
- **Jornadas e contexto:**
  - **J10 (240):** separar os dois casos.
  - **Contexto do tenant (136):** vem de `$tenant->run()`, e não da requisição (P-01).
- **Correções miúdas:**
  - concordância na 76;
  - "nas revisões r1 a r3" na 6;
  - "diretamente" no lugar de "direto" em 164, 306, 454 e 885;
  - texto da Alternativa J (840);
  - redação das linhas 782, 810, 944 e 951.

### N11. Redação do plano
- **Origem:** Etapa 9: `egm-style-4-PN1` a `PN5` e `PN7` a `PN14`, e `egm-implementation-readiness-4-N4`.
- **Pendências da r3 N3:**
  - a nota "(Inalcançável…)" fora da célula da mensagem (1038);
  - o nome do caso no item 15 (1102);
  - "olha" → "consulta" (1294, 1360);
  - "pelo `Gate`" (1361);
  - "sem V8 e V9", com o motivo (1575);
  - mensagens de sucesso com "." contra o "!" da §7: seguir a §7 ou declarar o desvio (1532–1560).
- **Outras:**
  - **Linha 957:** apagar a frase que repete a legenda.
  - **Linha 1040:** trocar "guarda … guardas".
  - **Linha 1136:** dizer o que o "plano limita".
  - **Linhas 1269, 1353 e 1467:** "não encontrado" → `ModelNotFoundException` (404).
  - **Linha 1335:** tirar a frase repetida.
  - **Linha 1396:** corrigir a justificativa dos limitadores.
  - **Linha 1408:** tirar a frase circular.
  - **Linhas 961 e 1461–1463:** separar "Setup" de "Casos".
  - **Linha 1630:** "não prevê corrigir nem criar violação".
  - **Linhas 1634 e 1638:** tirar "a pedido do autor" repetido.

---

## Saídas que a Etapa 8 rejeita por acrescentarem complexidade

- **A2 (b):** mostrar o telefone conforme a permissão de Cadastros.
- **A4 (b):** calcular a conversão pelo histórico.
- **A3:** prometer uma feature futura de exclusão de contato.
- **N7, matriz (b):** anotar a permissão em todas as linhas.
- **N7, alternativas:** usar uma forma única de rejeição nas 25 alternativas.
- **A5:** bloquear a etapa ou o funil para fechar a corrida. Fica como opção, sem recomendação.

---

## Matriz de rastreabilidade

| Achado original | Etapa | Ação consolidada |
| --- | --- | --- |
| N1 | 5 | N1 |
| N2 | 5 | N2 |
| N3 | 5 | N3 |
| N4 | 5 | N4 |
| N5 | 5 | N5 |
| 1 (Major) | 6 | A7 |
| 2 (Major) | 6 | A2 |
| 3 | 6 | A6 |
| 4 | 6 | N8 |
| 5 | 6 | N8 |
| 6 | 6 | N8 |
| 7 | 6 | N8 |
| 8 | 6 | N8 |
| `egm-design-4-M1` | 7 | A2 |
| `egm-design-4-M2` | 7 | A3 |
| `egm-design-4-M3` | 7 | A4 |
| `egm-design-4-N1` | 7 | N6 |
| `egm-design-4-N2` | 7 | A5 |
| `egm-design-4-N3` | 7 | N6 |
| `egm-design-4-N4` | 7 | A9 |
| `egm-design-4-N5` | 7 | N6 |
| `egm-structural-4-N1` | 7 | N7 |
| `egm-structural-4-N2` | 7 | N7 |
| `egm-structural-4-N3` | 7 | N7 |
| `egm-structural-4-N4` | 7 | N7 |
| `egm-structural-4-N5` | 7 | A5 |
| `egm-structural-4-N6` | 7 | N7 |
| `egm-structural-4-N7` | 7 | N7 |
| `egm-structural-4-N8` | 7 | N7 |
| `egm-structural-4-N9` | 7 | N7 |
| `egm-style-4-M1` | 7 | A5 |
| `egm-style-4-M2` | 7 | A6 |
| `egm-style-4-N1` a `N11`, `N13` a `N17`, `N19` | 7 | N10 |
| `egm-style-4-N12` | 7 | A2 |
| `egm-style-4-N18` | 7 | A5 |
| `egm-style-4-N20` ("campos comuns") | 7 | A7 |
| `egm-style-4-N20` (589) | 7 | A3 |
| `egm-style-4-N20` ("nem mascarado", 944) | 7 | A2 |
| `egm-style-4-N20` (resto) | 7 | N10 |
| Z1 | 8 | A2 |
| Z2 | 8 | A5 |
| Z3 | 8 | A6 |
| Z4 | 8 | A4 |
| Z5 | 8 | A7 |
| Z6 | 8 | A3 |
| Z7 | 8 | N8 |
| Z8 | 8 | N7 |
| Z9 | 8 | N7 |
| Z10 | 8 | N7 e N8 |
| Z11 | 8 | A9, N6 e N8 |
| `egm-codebase-details-4-B1` | 9 | B1 |
| `egm-implementation-readiness-4-M2` | 9 | B1 |
| `egm-implementation-readiness-4-M1` | 9 | A1 |
| `egm-implementation-readiness-4-M3` | 9 | A8 |
| `egm-implementation-readiness-4-M4` | 9 | A9 |
| `egm-codebase-details-4-M1` | 9 | A10 |
| `egm-implementation-readiness-4-N2` | 9 | A10 |
| `egm-style-4-PM1` | 9 | A11 |
| `egm-implementation-readiness-4-N1` | 9 | N9 |
| `egm-implementation-readiness-4-N3` | 9 | N9 |
| `egm-implementation-readiness-4-N5` a `N8` | 9 | N9 |
| `egm-implementation-readiness-4-N4` | 9 | N11 |
| `egm-codebase-details-4-N1` | 9 | N5 |
| `egm-codebase-details-4-N2` a `N7` | 9 | N9 |
| `egm-style-4-PN6` | 9 | N1 |
| `egm-style-4-PN1` a `PN5` | 9 | N11 |
| `egm-style-4-PN7` a `PN14` | 9 | N11 |
| Nota final do `egm-codebase-details` (item 47) | 9 | A8 |
