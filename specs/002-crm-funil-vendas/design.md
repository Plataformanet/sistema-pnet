# CRM: funil de vendas (backend)

* **Autor:** Eduardo Sousa
* **Status:** Aprovada
* **Data:** 2026-12-09 (revisões r1 e r2 aplicadas em 2026-12-10, r3 e r4 em 2026-12-11)
* **Origem:** [`concepts_brief.md`](concepts_brief.md), desta pasta: as decisões 1 a 15, as revisões R1 a R4 (que valem sobre a primeira rodada onde houver conflito) e os padrões P2 a P23. Também cumpre os requisitos da seção 6.2 de [`specs/concepts_brief_integracao_crm.md`](../concepts_brief_integracao_crm.md). Os ajustes ao brief feitos no rascunho e na revisão estão em "Ajustes ao brief", no Plano técnico.
* **Normas:** [constituição](../constitution.md) (princípios P-xx e D-xx) e [convenções de desenvolvimento](../../docs/convencoes_de_desenvolvimento.md) (seções §xx). Violações já existentes, que não devem ser copiadas: [violações conhecidas](../violacoes-conhecidas.md) (Vn).
* **IDs:** neste documento:
  * `Pn` sem hífen (P2 a P23) é um padrão do `concepts_brief.md`. O brief não tem P4, P5 nem P9.
  * `P-nn` e `D-nn`, com hífen, são princípios da constituição. Não têm relação com os `Pn`.
  * `Vn` é uma violação conhecida.
  * "integração A8", "integração B13" e afins são achados do [`concepts_brief_integracao_crm.md`](../concepts_brief_integracao_crm.md).
  * "Alternativa <letra>" (A a X) é uma alternativa deste documento.
  * `RN-CAD-01` é a regra de Cadastros que grava o CPF/CNPJ só com dígitos (mutator do `Contact`).
  * `R1` a `R4`, em maiúscula, são as revisões do `concepts_brief.md`.
  * r1 a r4, em minúscula, são as rodadas de revisão deste documento. Os relatórios estão em [`reviews/`](reviews/): [r1](reviews/r1-consolidated_review_report.md), [r2](reviews/r2-consolidated_review_report.md), [r3](reviews/r3-consolidated_review_report.md) e [r4](reviews/r4-consolidated_review_report.md).
  * "Decisão n" é uma decisão do brief (1 a 15); `Jn` é uma jornada crítica; "item n" é um item do Plano de implementação detalhado.

---

## Visão geral

O módulo CRM existe hoje só como protótipo visual:

- O `TenantCrmController` devolve dados fictícios, escritos no próprio código, para duas telas: o quadro kanban (`/crm/kanban`) e a lista (`/crm/list`).
- As telas `Kanban.vue`, `List.vue`, `DealDetailDrawer.vue` e `DealFormModal.vue` fazem as ações (criar, arrastar, ganhar) só na memória do navegador. Nada é gravado.
- O banco do tenant não tem nenhuma tabela do CRM.
- Só existem duas permissões, `crm.deals.view` e `crm.pipelines.view`. Uma delas (`crm.deals.view`) controla o menu. O Administrador recebe as duas quando o plano tem o módulo CRM.

Esta feature constrói o **backend** do funil de vendas:

- funis e etapas configuráveis por tenant;
- oportunidades com dono, contato, prioridade, itens e valor calculado;
- atividades;
- status Ganho e Perdido separados da etapa, com motivo de perda vindo de um catálogo;
- reabertura, trava, transferência e histórico;
- métricas do funil;
- as permissões de escrita e os padrões por cargo.

Também entrega o **contrato** que a tela vai consumir. As telas continuam no mock até a feature seguinte (R1).

É a primeira feature de uma cadeia:

1. **`002-crm-funil-vendas`**: esta feature.
2. **`003-crm-funil-telas`**: liga o kanban, a lista, o detalhe e as telas de gestão (funis, etapas, motivos) ao backend desta feature, e troca o `TenantCrmController` para os dados reais.
3. **`proposta-no-funil`**: o orçamento da calculadora nasce numa oportunidade, e o Ganho de uma oportunidade com orçamento cria a proposta de documentação e trava a oportunidade.
4. **`proposta-financeiro`**: os lançamentos financeiros da proposta.

A `001-servicos-unificados`, já concluída, unificou o catálogo de serviços que os itens desta feature usam.

Esta feature expõe o que as duas features da integração vão consumir:

- a transição para Ganho como Action, capaz de recusar;
- a perda pelo sistema, com código de motivo;
- a trava;
- o histórico com ator de sistema;
- o sinal "tem orçamento", que por enquanto sempre responde "não".

## O problema

1. **O CRM não guarda nada.** Um tenant que contrata o módulo CRM vê um quadro com oportunidades inventadas ("Telhamar Construtora", "Logística Express"). Qualquer coisa que o usuário faz some ao recarregar a página. Esta feature prepara o backend; o problema só deixa de existir com a 003, que liga as telas.
2. **A integração CRM ↔ calculadora ↔ proposta depende disto.** A `proposta-no-funil` precisa de uma oportunidade real à qual o orçamento se ligue, de um status Ganho que dispare a proposta e de uma trava que impeça mexer na oportunidade enquanto a proposta corre. A `proposta-financeiro` também depende disso. Sem esta feature, nenhuma das duas pode começar.
3. **O rascunho do CRM tem lacunas.** O `docs/modulos/crm/overview.md` trata "Ganho" ao mesmo tempo como status e como etapa (a coluna "Fechado / Ganho" do mock). O motivo de perda é texto livre. O histórico não tem ator de sistema. E ele promete uma automação Ganho → contas a receber que entraria em conflito com a `proposta-financeiro` (achados integração A3, integração A8 e integração B13).
4. **Vendedor, Gestor e Analista não têm acesso a nada.** Os três cargos existem em todo tenant, mas `TenantPermissionService::applyRoleDefaults` não dá a eles nenhuma permissão do CRM. Os padrões de cargo também só são aplicados no provisionamento, então um tenant que já existe não receberia as permissões novas sozinho.

O que pesa contra fazer assim:

- **Nada aparece na tela nesta feature.** Por R1, o kanban e a lista continuam no mock até a 003. O aceite da 002 é feito só por testes Pest.
- **O escopo é grande para uma feature:** 7 tabelas, CRUD de funis, etapas e motivos, as transições de status, as buscas de apoio, o cadastro rápido de contato, as métricas e o par de migrations de permissões. O plano de implementação é dividido em fases para que cada uma possa ser revisada sozinha.
- **Dois pontos de extensão nascem sem uso real** (`hasQuote()` e `isDeletable()`, R3). O risco está em "Riscos".

## Metas

- **Funis e etapas.**
  - O tenant tem funis com etapas ordenadas, com nome, ordem, probabilidade (0 a 100) e cor.
  - Funis e etapas podem ser desativados (`is_active`): saem do quadro e das opções de mover. Um funil ou uma etapa só é desativado sem oportunidades abertas, e as fechadas continuam com o nome deles.
  - Um funil é o padrão (`is_default`), e só um.
  - O "Funil padrão" e as suas quatro etapas são criados por migration idempotente em todos os tenants (P-05, P20).
- **Oportunidades.**
  - Cada oportunidade tem dono, contato do cadastro unificado, funil, etapa, título, prioridade e data prevista de fechamento.
  - O `total_value` é a receita da empresa, em centavos (P-04). É sempre calculado a partir dos itens, nunca digitado (P14).
- **Itens:** produto, serviço ou item livre. Cada item guarda uma cópia do nome e do preço da época (P15). Os tipos oferecidos dependem dos módulos ativos do tenant (P16).
- **Atividades:** ligação, reunião, e-mail, tarefa e anotação, com vencimento e conclusão opcionais.
- **Ganho e Perdido.**
  - São status separados da etapa (decisão 3), e toda mudança de status passa por Actions.
  - Toda perda tem motivo, escolhido de um catálogo do tenant. Os códigos `proposal_canceled` e `proposal_deleted` são reservados ao sistema e o usuário não pode escolhê-los.
  - Reabrir segue as regras da decisão 5, da R4 e da P7.
- **Trava.**
  - A trava é um estado gravado (`locked_at`, `locked_reason`) e é conferida no service e nas Actions.
  - Uma oportunidade travada aceita atividades, transferência e as transições feitas pelo sistema, e nada mais (decisão 6, R4).
- **Histórico:** toda mudança de etapa, funil, status, dono e trava fica em `crm_deal_histories`, com o usuário ou o sistema como ator, e com o registro que disparou a mudança quando houver (P21).
- **Visibilidade.**
  - Cada usuário vê e altera só as próprias oportunidades.
  - Quem tem `crm.all_deals.view` vê todas. Quem tem `crm.all_deals.edit` vê e altera todas. Por padrão, o Administrador e o Gestor têm as duas.
  - As métricas seguem a regra de visualização.
- **Transferência:** quem tem `crm.deal_owners.edit` troca o dono, desde que o novo dono seja um dono válido: usuário ativo, não excluído e com `crm.deals.edit`.
- **Motivos de perda:** CRUD de motivos do tenant; os motivos de sistema não podem ser editados, desativados nem excluídos (P22).
- **Apoio ao Vendedor:** buscas de contato, de item do catálogo e de dono, e o cadastro rápido de contato, sem devolver o CPF/CNPJ, nem mascarado (P13, P-08).
- **Métricas:** cinco campos por funil (valor aberto, valor ganho no mês, quantidade de abertas, taxa de conversão e o denominador dela), sob a regra de visibilidade (decisão 15). A lista está em "Métricas".
- **Permissões.**
  - As permissões novas entram pelo par de migrations central e de tenant (P-05), com os nomes da P6.
  - Os padrões da decisão 14 chegam aos tenants novos e aos que já existem, pelo `TenantPermissionService` (R2).
  - Toda rota nova tem `permission:` compatível com a operação (P-07).
- **Contrato da 003.**
  - Um service de leitura monta as props do kanban e da lista no formato do mock, com os ajustes da P2 e a paginação da P3. Testes cobrem esse formato.
  - As rotas `tenant.crm.kanban` e `tenant.crm.list` continuam servindo o mock (R1).
  - As oportunidades do mock viram um seeder de desenvolvimento.
- **Contrato da integração.** Ficam publicados e testados:
  - a Action de Ganho, que recusa com uma exceção de domínio;
  - a Action de perda, para o usuário e para o sistema;
  - a trava;
  - `hasQuote()` e `isDeletable()`;
  - `Contact::hasRemainingRoles()`, que passa a contar as oportunidades.
- **Testes:** testes novos de service, Action, policy, permissão e migration passam (P-09), inclusive o isolamento entre dois tenants no CRM.

## Não-metas

- **Ligar as telas.** O kanban, a lista, o detalhe, os formulários e as telas de gestão ficam para a `003-crm-funil-telas`. Nenhum arquivo em `resources/js/` muda (R1, P-13).
- **Orçamento e proposta no funil.**
  - Criar `quotes.crm_deal_id` ou `proposals.crm_deal_id`.
  - Criar a proposta no Ganho, travar a oportunidade por causa de uma proposta ou perder a oportunidade quando a proposta é cancelada.
  - O parâmetro de confirmação do Ganho e o `customer_total`.
  - Restringir orçamentos e propostas pelo dono da oportunidade.

  Tudo isso é da `proposta-no-funil` (R3, P10, decisão 12).
- **Financeiro.** A automação Ganho → contas a receber do `overview.md` sai do CRM (decisão 11). Os lançamentos da proposta são da `proposta-financeiro`.
- **Estoque.** O Ganho não baixa o estoque de produto (decisão 11).
- **Alertas.** Nenhum e-mail, job agendado ou notificação de vencimento de tarefa (decisão 2).
- **Ordem manual dos cards dentro da coluna.** A coluna ordena por `created_at`, da mais recente para a mais antiga (P18).
- **Anexos no Drive pela oportunidade,** previstos no `overview.md`.
- **Relatórios do CRM além dos cinco campos de "Métricas"** (P2, P19). Também não há filtro de perdas por motivo de sistema em tela própria: basta o filtro por motivo na lista (P3).
- **Atualizar documentos durante a implementação.** O `docs/modulos/crm/overview.md` é reescrito só na conclusão, a pedido do autor (P23).

## Jornadas críticas

Como nada desta feature aparece na tela (R1), as jornadas descrevem chamadas aos services e às Actions, que os testes Pest exercitam. Em todas, o tenant tem o módulo CRM, e as chamadas rodam com o contexto do tenant inicializado (P-01).

### J1: Vendedor cria uma oportunidade com itens

* **Dado** um usuário com o cargo Vendedor, o "Funil padrão" com a etapa "Prospecção" e o serviço "Assessoria documental" ativo, com `sell_value` de R$ 800,00.
* **Quando** ele cria a oportunidade "Assessoria – Maria" para o contato Maria, com o item de serviço "Assessoria documental", quantidade 1 e desconto de R$ 100,00, sem informar a etapa.
* **Então:**
  * a oportunidade nasce aberta, na primeira etapa ativa do "Funil padrão" (Prospecção), com o Vendedor como dono;
  * o item grava a cópia do nome e de `unit_price = 80000`, com `total_price = 70000`;
  * o `total_value` fica em 70000;
  * o histórico registra `created`, com o Vendedor como ator.

### J2: Mover de etapa, ganhar e reabrir

* **Dado** a oportunidade de J1, aberta e sem trava.
* **Quando** o dono a move para "Negociação" e, depois, chama a Action de Ganho.
* **Então:**
  * o histórico registra `stage_changed` (de Prospecção para Negociação) e depois `won`;
  * a oportunidade fica com `status = won`, `won_at` preenchido e `crm_stage_id` em Negociação;
  * a partir daí, editar os itens ou movê-la de etapa é recusado com `not_open`. As demais ações seguem a matriz.
* **E quando** o dono a reabre:
  * ela volta a `open`, na mesma etapa se ela estiver ativa, ou na primeira etapa ativa do funil (com `stage_changed` no histórico), com `won_at` nulo;
  * o histórico registra `reopened`, com o status e o `won_at` anteriores em `from_value` (formato em "Histórico").

### J3: Perder com motivo e reabrir

* **Dado** uma oportunidade aberta.
* **Quando** o dono pede a perda pela rota sem motivo, ou com o motivo de sistema `proposal_canceled`.
* **Então** o `LoseCrmDealRequest` recusa com erro no campo `crm_loss_reason_id`: "Informe o motivo da perda." ou "Este motivo não pode ser usado.". Nada é gravado. Chamada direto, a Action recusa os mesmos casos com os códigos `reason_required` e `system_reason`.
* **Quando** ele a perde com o motivo "Preço" e a nota "Cliente achou caro".
* **Então** ela fica `lost`, com `lost_at`, o motivo e a nota gravados, e o histórico registra `lost` com a cópia do código e do nome do motivo. Reabrir a devolve à mesma etapa (ou à primeira ativa, se ela foi desativada) e limpa o motivo, a nota e o `lost_at`.

### J4: Trava e perda pelo sistema (contrato com a `proposta-no-funil`)

* **Dado** uma oportunidade ganha que foi travada por `CrmDealService::lock`, com `locked_reason = "Gerenciada pela proposta nº 00012"`, e o evento `locked` do histórico com `trigger_type`/`trigger_id` apontando a proposta.
* **Quando** um usuário tenta editar, mover, excluir ou reabrir essa oportunidade.
* **Então** o service ou a Action recusa cada operação com o código `locked` e a mensagem "Esta oportunidade está travada: <`locked_reason`>.". Pela rota, a recusa chega como flash `warning` com essa mensagem.
* **Quando** um usuário registra uma atividade ou o Gestor a transfere.
* **Então** as duas operações são aceitas.
* **Quando** o sistema chama a Action de perda com `source = system` e o código `proposal_canceled`.
* **Então:**
  * a oportunidade fica `lost`, com a trava mantida;
  * o histórico registra `lost` com `source = system`, `user_id` nulo e o `trigger` da proposta;
  * reabrir essa oportunidade é recusado: "Esta oportunidade foi encerrada pelo cancelamento da proposta. Crie uma nova oportunidade.".

### J5: Visibilidade e transferência

* **Dado** dois vendedores, A e B, cada um com uma oportunidade, e um Gestor.
* **Quando** A lista o quadro, a lista e as métricas.
* **Então:**
  * A vê só a própria oportunidade, e as métricas somam só a dele;
  * se A tentar ver ou alterar a de B pelo ID, a policy recusa (403 pela rota);
  * o Gestor vê as duas.
* **Quando** o Gestor transfere a oportunidade de A para B.
* **Então** B passa a vê-la e A deixa de ver, e o histórico registra `owner_changed`.
* **Quando** o Gestor tenta transferir para um usuário com cargo Cliente, que não tem `crm.deals.edit`, ou para um usuário inativo.
* **Então** a transferência é recusada.
* **Quando** um usuário tem `crm.all_deals.view` sem `crm.all_deals.edit`.
* **Então** ele vê a oportunidade de A, mas não a altera (403).

### J6: Tenant existente recebe as permissões e os padrões de cargo

* **Dado** um tenant já provisionado, com o módulo CRM, em que só o Administrador tem `crm.deals.view` e `crm.pipelines.view`.
* **Quando** o deploy roda `migrate --path=database/migrations/central` e depois `tenants:migrate`.
* **Então:**
  * o tenant recebe as 13 permissões novas;
  * o Administrador recebe todas, pelo `apply()`;
  * Gestor, Vendedor e Analista recebem os padrões da tabela [Padrões por cargo](#padrões-por-cargo), porque não tinham nenhuma permissão `crm.*`;
  * o "Funil padrão", as quatro etapas e os seis motivos são criados;
  * rodar as migrations de novo não duplica nada.
* **E se** o Administrador já tinha dado `crm.deals.view` ao Vendedor na tela de cargos, o Vendedor não recebe nada a mais (R2).

### J7: Isolamento entre tenants

* **Dado** os tenants T1 e T2, cada um com oportunidades de títulos diferentes. Cada tenant tem o próprio banco e o próprio auto-increment, então o mesmo ID pode existir nos dois.
* **Quando** o service de leitura, as métricas, as buscas e as Actions rodam no contexto de T1.
* **Então** só os títulos de T1 aparecem, e nada de T2 é alterado. Um ID maior que o maior ID de T1, que existe só em T2, dá "não encontrado" em T1.

### J8: Gestão de funis, etapas e motivos

* **Dado** o "Funil padrão", único funil do tenant, com uma oportunidade ganha numa etapa.
* **Quando** o Gestor tenta excluir essa etapa ou o funil.
* **Então** cada exclusão é recusada com `warning` e a mensagem da recusa. A etapa e o funil continuam.
* **Quando** ele desativa a etapa.
* **Então** ela sai do quadro e das opções de mover, e as oportunidades fechadas nela continuam com o nome da etapa.
* **Quando** ele tenta editar, desativar ou excluir o motivo de sistema `proposal_canceled`.
* **Então** a operação é recusada.

### J9: Atividade de outro autor

* **Dado** uma atividade criada pelo usuário A, que tem `crm.all_deals.view`, na oportunidade do Vendedor B.
* **Quando** o usuário C, sem `crm.all_deals.edit`, tenta editá-la ou excluí-la.
* **Então** a policy recusa.
* **Quando** A a edita ou a conclui.
* **Então** a mudança é aceita.

### J10: Cadastro rápido e buscas

* **Dado** um contato já cadastrado e outro excluído.
* **Quando** o Vendedor informa no cadastro rápido o documento do contato cadastrado.
* **Então** recebe esse contato, sem alteração (200).
* **Quando** informa o documento do contato excluído.
* **Então** recebe erro em `cpf_cnpj`, e o contato continua excluído.
* **Quando** busca contatos por um trecho de dígitos.
* **Então** nenhum contato é achado pelo documento. Com o documento completo, o contato é achado, e a resposta não traz o documento.

## Questões em aberto

- Nenhuma. As decisões do brief (1 a 15, R1 a R4, P2 a P23) cobrem as questões do brainstorm. As divergências decididas pelo autor no rascunho e nas revisões r1 a r3 estão em "Ajustes ao brief", no Plano técnico.

## Plano técnico

### Visão do fluxo

```text
Escrita:     rota (permission:, throttle:) → Tenant*Controller + FormRequest
             → Gate::authorize (CrmDealPolicy) → Service ou Action (app/Actions/Crm)
             → CrmDealHistoryService → banco do tenant
Leitura:     CrmDealQueryService → banco do tenant (só leitura; sem rota nesta feature, R1)
Integração:  a proposta-no-funil chama WinCrmDealAction, LoseCrmDealAction::handleBySystem e CrmDealService::lock
```

Tabelas: `crm_pipelines`, `crm_stages`, `crm_loss_reasons`, `crm_deals`, `crm_deal_items`, `crm_activities` e `crm_deal_histories`; `contacts` sem mudança de schema. Os services são `CrmPipelineService`, `CrmLossReasonService`, `CrmDealService`, `CrmActivityService`, `CrmLookupService` e `ContactService::storeQuick`; as Actions, `WinCrmDealAction`, `LoseCrmDealAction` e `ReopenCrmDealAction` (ver "Actions e services").

Toda escrita segue a ordem `$tenant->run(` → `DB::transaction(` (convenções §5.2). Toda escrita numa oportunidade existente relê a linha com bloqueio de linha (`lockForUpdate`) e confere o status e a trava dentro da transação (P18). Neste documento, "trava" é sempre o estado gravado em `locked_at`; o bloqueio do banco é sempre chamado de "bloqueio de linha". Nenhuma escrita desta feature envia e-mail, despacha job ou altera arquivo, então não há efeito que precise esperar o commit (P-03).

### Decisões do autor

As decisões estão no [`concepts_brief.md`](concepts_brief.md). Este plano as aplica assim:

| Origem | Onde está no plano |
| --- | --- |
| Decisões 1 e R1 (só backend; as telas seguem no mock) | "Contrato com a 003 (R1, P2, P3)" e "Rotas e permissões (P-07, P6)" |
| Decisões 2, P14 e P15 (entidades, valor e itens) | "Banco do tenant: estrutura" e "Valor da oportunidade (P14, P15)" |
| Decisões 3, 5 e 6, R4, P7 e P8 (status, reabertura e trava) | "Estados e matriz de ações" |
| Decisões 4 e P22 (motivos) | "Banco do tenant: estrutura" e "Catálogos (P11, P22)" |
| Decisões 7 e 8, P10 e P21 (Actions e histórico) | "Actions e services" e "Histórico (P21)" |
| Decisões 9 e 10, R3 e P17 (ponto de extensão e exclusão) | "Contrato com a integração (R3, R4, P10)" |
| Decisões 12 e 13 e P6 (visibilidade e transferência) | "Visibilidade (decisão 12)" e "Rotas e permissões (P-07, P6)" |
| P13 (contato rápido e buscas) | "Cadastro rápido de contato (P13)" e "Buscas (P13)" |
| Decisão 14 e R2 (padrões de cargo) | "Permissões: central e tenant (P-05, R2)" |
| Decisão 15 e P19 (métricas) | "Métricas (decisão 15, P19)" |
| P11 e P20 (exclusão de catálogo e funil padrão) | "Catálogos (P11, P22)" e "Dados de referência (P-05, P20)" |
| Decisão 11 (sem financeiro e sem estoque) | "Não-metas" e Alternativa D |

P2, P3, P12, P16, P18 e P23 estão citados no texto onde se aplicam.

#### Ajustes ao brief

Decididos pelo autor no rascunho (2026-12-09, commit `215a4b0`) e nas revisões [r1](reviews/r1-consolidated_review_report.md), [r2](reviews/r2-consolidated_review_report.md) (2026-12-10) [r3](reviews/r3-consolidated_review_report.md) e [r4](reviews/r4-consolidated_review_report.md) (2026-12-11):

- **P10, Actions e `$tenant->run`.** O brief diz que as Actions "não abrem `$tenant->run` por conta própria". Este plano segue as convenções §5.1, como já faz o `ConvertQuoteToProposalAction`: a Action recebe o `Tenant` e abre o `run`. Um `run` aninhado do mesmo tenant não muda o contexto (ver Alternativa K). O `DB::transaction` aninhado vira um savepoint (`ManagesTransactions::createSavepoint`, em `vendor/laravel/framework/src/Illuminate/Database/Concerns/ManagesTransactions.php:170`), então uma falha na Action desfaz só o trabalho dela se quem chama capturar a exceção, ou a transação inteira se não capturar. Assim, a `proposta-no-funil` pode chamar as Actions de dentro do próprio `run` e da própria transação.
- **P13, contato rápido.** O e-mail é obrigatório no formulário rápido, e o celular é opcional: quando não vem, o `storeQuick` grava o telefone no `cell_phone`, como o `ApplicantService`. A tabela `contacts` não muda (r1). O cadastro rápido não restaura um contato excluído: recusa com erro em `cpf_cnpj` (r2). O CRM não exclui o contato quando a oportunidade é excluída (r3, Alternativa X).
- **P13, documento na busca.** O brief pedia os 4 últimos dígitos. O CRM não devolve o documento, nem mascarado: qualquer máscara, somada à busca por documento exato, permite descobrir o documento por tentativa (r3, Alternativa V).
- **P13, buscas.** A busca de contatos não devolve telefone nem e-mail (P-08, r1). O documento só é achado por igualdade exata, com 11 ou 14 dígitos; trechos de dígitos não acham nada, porque permitiriam enumerar documentos (r2).
- **P7, alterar oportunidades de todos.** O brief dava a `crm.all_deals.view` o poder de alterar tudo. O plano separa ver (`crm.all_deals.view`) de alterar (`crm.all_deals.edit`), e quem altera também vê (r1). O mesmo vale para editar ou excluir a atividade de outro autor.
- **P7, troca de funil.** O `ChangeCrmDealPipelineRequest` não recebe etapa: a troca leva sempre à primeira etapa ativa do funil novo (r2).
- **P10, recusa pela rota.** A recusa de estado chega à tela como flash `warning` com a mensagem (§7), e não como erro de validação na chave `status`. O código continua na `CrmDealTransitionException` para quem chama o service ou a Action em código: a `proposta-no-funil` chama a `WinCrmDealAction` direto e lê o código da exceção, sem passar pela rota (r1). O motivo de perda, que é entrada, é validado no campo `crm_loss_reason_id` pelo request (r2).
- **P11, desativar funis e etapas.** Funis e etapas ganham `is_active`, como os motivos (P22), porque uma etapa em que alguma oportunidade fechou não pode mais ser excluída (r2). Os catálogos não seguem o `CatalogService` (r3, Alternativa W).
- **P11, último funil.** O brief recusa excluir o último funil. A regra do funil padrão já cobre esse caso, porque o padrão não pode ser excluído e sempre existe (r4).
- **P15, `quantity`.** O brief fixa `decimal(10,2)`. O plano usa `decimal(7,2)`, até 99.999,99, que mantém a conta do valor em `int` (ver "Banco do tenant: estrutura") (r4).
- **P21, sem `unlocked`.** O histórico não tem o evento `unlocked`, porque nenhum fluxo destrava uma oportunidade (R4, r1).
- **Decisão 6, trava no domínio.** A policy decide só quem pode agir na oportunidade. A trava é conferida no service e nas Actions, com o código `locked`, e chega à tela como flash `warning` (r2).

### Banco do tenant: estrutura

Sete tabelas novas em `database/migrations/tenant/`. O dinheiro é `unsignedBigInteger` em centavos, como o resto do tenant (`2026_10_28_100001`, `MoneyColumnsTest`; P-04).

**`crm_pipelines`**
- `id`; `name` string(100), único no tenant (validado no Form Request; ver "Riscos"); `code` string(50) anulável e único (chave natural da migration, P20; `default` no "Funil padrão"; funis do usuário ficam com nulo); `is_default` boolean, padrão false; `is_active` boolean, padrão true; `timestamps`.
- Sem soft delete: um funil só pode ser excluído se não tiver nenhuma oportunidade, inclusive excluída (P11). Um funil usado é desativado.

**`crm_stages`**
- `id`; `crm_pipeline_id`, FK `restrict`; `name` string(100); `order` unsignedSmallInteger; `probability` unsignedTinyInteger (0 a 100, sem padrão: obrigatória nos requests); `color` string(7) (`#rrggbb`, sem padrão: obrigatória nos requests); `is_active` boolean, padrão true; `timestamps`.
- Índice simples em (`crm_pipeline_id`, `order`), como nas etapas da proposta. Sem soft delete (P11): uma etapa usada é desativada.

**`crm_loss_reasons`**
- `id`; `code` string(50) anulável e único (`price`, `competitor`, `deadline`, `withdrawal`, `proposal_canceled`, `proposal_deleted`; motivos criados pelo usuário ficam com nulo); `name` string(100), único no tenant (validado no Form Request); `is_system` boolean; `is_active` boolean, padrão true; `timestamps`.
- Sem soft delete: um motivo sem uso é excluído, e um motivo em uso só é desativado (P22).

**`crm_deals`**
- `id`;
- `user_id` (dono), FK `restrict`;
- `contact_id`, FK `restrict`;
- `crm_pipeline_id` e `crm_stage_id`, FKs `restrict`;
- `title` string(150); `priority` string(10) (`low/medium/high`, padrão `medium`); `expected_close_date` date anulável;
- `total_value` unsignedBigInteger, padrão 0;
- `status` string(10) (`open/won/lost`, padrão `open`); `won_at` e `lost_at` timestamp anuláveis. Invariante: `won_at` só é preenchido com `status = won`, e `lost_at` só com `status = lost`;
- `crm_loss_reason_id`, FK `restrict` anulável; `lost_note` string(500) anulável;
- `locked_at` timestamp anulável; `locked_reason` string(255) anulável;
- `softDeletes`, `timestamps`.
- Índices: (`crm_pipeline_id`, `status`) e (`user_id`, `status`), para o quadro, a visibilidade e as métricas.

**`crm_deal_items`**
- `id`; `crm_deal_id`, FK `cascade` (o item não existe sem a oportunidade, e a oportunidade só tem soft delete);
- `item_type` string(10) (`product/service/custom`);
- `product_id` e `service_id`, FKs `nullOnDelete` anuláveis;
- `name` string(150) e `unit_price` unsignedBigInteger: a cópia da época (P15);
- `quantity` decimal(7,2), de 0,01 a 99.999,99; `discount` unsignedBigInteger, padrão 0; `total_price` unsignedBigInteger;
- `unit_price` e `discount` vão até 100.000.000 centavos (R$ 1.000.000,00 por unidade, r3). Com a quantidade até 99.999,99, a conta intermediária fica abaixo de 10^15 e cada linha abaixo de 10^13 centavos; a soma só passaria do `PHP_INT_MAX` com mais de 900 mil linhas;
- `timestamps`.

**`crm_activities`**
- `id`; `crm_deal_id`, FK `cascade`; `user_id` (autor), FK `restrict`;
- `type` string(10) (`call/meeting/email/task/note`); `description` text;
- `due_date` dateTime anulável; `completed_at` timestamp anulável;
- `softDeletes`, `timestamps`.

**`crm_deal_histories`**
- `id`; `crm_deal_id`, FK `cascade`;
- `event` string(30); `source` string(10) (`user/system`); `user_id`, FK `nullOnDelete` anulável;
- `from_value` e `to_value` string(255) anuláveis;
- `loss_reason_code` string(50) e `loss_reason_name` string(100), anuláveis (cópia do motivo);
- `trigger_type` string(100) anulável e `trigger_id` unsignedBigInteger anulável;
- `created_at` (sem `updated_at`: o histórico não muda).
- Índice em (`crm_deal_id`, `created_at`).

**Enums novos** (`app/Enums/`): `CrmDealStatusEnum`, `CrmDealPriorityEnum` (com `label()` Baixa/Média/Alta), `CrmDealItemTypeEnum`, `CrmActivityTypeEnum` (com `label()`), `CrmDealHistoryEventEnum`, `CrmHistorySourceEnum` e `CrmTransitionRefusalEnum` (os códigos de recusa, com a mensagem em pt-BR).

**Models novos** (`app/Models/`, sem sufixo, P-12): `CrmPipeline`, `CrmStage`, `CrmLossReason`, `CrmDeal`, `CrmDealItem`, `CrmActivity` e `CrmDealHistory`, com casts em `casts()` e relações tipadas, cada `belongsTo` com a FK explícita. `CrmActivity`, `CrmDealItem` e `CrmDealHistory` têm a relação `deal()`. O `CrmDeal` tem `scopeVisibleTo(User)`, `isVisibleTo(User)` (a mesma regra, conferida em memória, para a policy), `isLocked()`, `isOpen()`, `hasQuote()` e `isDeletable()`. O `Contact` ganha a relação `crmDeals()`. O `Product` ganha `HasFactory`, `scopeAvailable()` e `isAvailable()`, com a mesma regra do `Service`; o `ProductCategory` ganha `HasFactory`. O `User` ganha `scopeEligibleCrmOwners()`, a única definição de dono válido. Os nomes levam o prefixo `Crm` porque o projeto já tem `Stage`, `StageService` e `CreateStageRequest`, que são das etapas da proposta.

### Dados de referência (P-05, P20)

A migration de tenant `seed_crm_defaults` usa só `DB::table` e é idempotente:

- **"Funil padrão"** (`code = default`, `is_default = true`), criado só se não existir funil com esse `code`. Se o tenant já tiver outro funil marcado como padrão, o novo nasce com `is_default = false`. As quatro etapas são criadas junto com o funil, e só nesse momento:

  | Etapa | Ordem | Probabilidade | Cor |
  | --- | --- | --- | --- |
  | Prospecção | 1 | 10% | `#64748b` |
  | Qualificação | 2 | 30% | `#3b82f6` |
  | Orçamento enviado | 3 | 60% | `#8b5cf6` |
  | Negociação | 4 | 80% | `#f59e0b` |

- **Seis motivos de perda**, inseridos por `code` só quando faltam:

  | Código | Nome | De sistema |
  | --- | --- | --- |
  | `price` | Preço | não |
  | `competitor` | Concorrente | não |
  | `deadline` | Prazo | não |
  | `withdrawal` | Desistência | não |
  | `proposal_canceled` | Proposta cancelada | sim |
  | `proposal_deleted` | Proposta excluída | sim |

- Roda em todos os tenants, com ou sem o módulo CRM (P20).
- O `down()` remove só o funil `default` (e as etapas dele) quando não há oportunidade nele, e só os motivos sem uso.

### Valor da oportunidade (P14, P15)

`CrmDealService::recalculateTotal` é o único lugar que grava `total_value`, fora o seeder de desenvolvimento (item 42). Ele roda na mesma transação de toda mudança de item, com a linha da oportunidade bloqueada. A regra:

```text
bruto da linha      = MoneyHelper::lineGross(quantity, unit_price)
                      (quantidade × preço, arredondado meio para cima, sem float; detalhe no item 24)
total_price do item = bruto da linha − discount
                      (o desconto não pode passar do bruto da linha; conferido no service, com os valores finais)
total_value         = soma de total_price dos itens
```

A conta fica num único método do `App\Support\MoneyHelper`, que já reúne as contas em centavos (P-04). Só o service e o seeder (item 42) chamam esse método. Os limites de `quantity`, `unit_price` e `discount` garantem que a conta cabe em `int` (a conta está em "Banco do tenant: estrutura").

O brief da integração (§6.2) prevê que o total passe a incluir a parte de serviços do orçamento; a forma final é decidida na `proposta-no-funil`. Os serviços do orçamento nunca viram `crm_deal_items` (P14).

O `unit_price` padrão de um item de produto ou de serviço é o `sell_value` atual, e o usuário pode alterá-lo; um `sell_value` acima de 100.000.000 centavos é recusado em `unit_price`. O item livre exige nome e preço. Produto ou serviço indisponível (`isAvailable()` falso: inativo ou excluído) não pode ser adicionado, mas um item que já existe continua com a sua cópia. Os tipos aceitos dependem dos módulos ativos: `products` para produto, `services` para serviço. O item livre é sempre aceito (P16).

### Estados e matriz de ações

Uma oportunidade tem `status` (`open`, `won`, `lost`) e, à parte, a trava (`locked_at`). A etapa não muda quando a oportunidade ganha ou perde (decisão 3).

```text
   open ──── Win ────► won
   open ──── Lose ───► lost
   won  ──── Lose ───► lost      (só o sistema)
   won  ──── Reopen ─► open
   lost ──── Reopen ─► open
```

O diagrama mostra só as transições de status. As condições de trava e de motivo estão na matriz abaixo, que prevalece.

**Como ler a matriz.**

- Nas colunas de status e na coluna "Travada", "sim" quer dizer que a ação é aceita; "não (código)" quer dizer que é recusada com esse código de `CrmTransitionRefusalEnum`; "sim, se …; senão não (código)" é uma condição. "—" quer dizer que não se aplica (não há registro); "idem" repete a regra da coluna `open`.
- A ação é aceita só se a coluna do status disser "sim" e, quando a oportunidade estiver travada, a coluna "Travada" também disser "sim". Se mais de uma recusa se aplica, vale a primeira na ordem de checagem (abaixo).
- A coluna "Quem" diz a ability da `CrmDealPolicy` e a regra dela. "Dono ou `crm.all_deals.edit`" quer dizer: o usuário é o dono, ou tem essa permissão. A policy não olha o status nem a trava.
- A regra efetiva de cada ação é a permissão da rota (tabela de "Rotas e permissões") somada à ability.

| Ação | `open` | `won` | `lost` | Travada | Quem (ability) |
| --- | --- | --- | --- | --- | --- |
| Criar | — | — | — | — | `crm.deals.create`; outro dono só com `crm.deal_owners.edit` (sem ability: não há registro) |
| Editar campos e itens | sim | não (`not_open`) | não (`not_open`) | não (`locked`) | dono ou `crm.all_deals.edit` (`update`) |
| Mover de etapa ou de funil | sim | não (`not_open`) | não (`not_open`) | não (`locked`) | dono ou `crm.all_deals.edit` (`update`) |
| Ganhar | sim | não (`already_closed`) | não (`already_closed`; reabrir antes) | não (`locked`) | dono ou `crm.all_deals.edit` (`update`) |
| Perder (usuário) | sim, com motivo ativo e não de sistema; senão não (`reason_required`, `system_reason`, `inactive_reason`) | não (`already_closed`) | não (`already_closed`) | não (`locked`) | dono ou `crm.all_deals.edit` (`update`) |
| Perder (sistema) | não (`not_won`) | sim | sim, sem efeito, se o motivo já é de sistema; senão não (`already_closed`) | sim | nenhuma: só código (`handleBySystem`) |
| Reabrir | não (`not_closed`) | sim, se o funil estiver ativo; senão não (`inactive_pipeline`) | sim, se o motivo não for de sistema e o funil estiver ativo; senão não (`not_reopenable`, `inactive_pipeline`) | não (`locked`) | dono ou `crm.all_deals.edit` (`update`) |
| Excluir | sim, se `isDeletable()`; senão não (`not_deletable`) | idem | idem | não (`locked`) | dono ou `crm.all_deals.edit` (`update`) |
| Incluir atividade | sim | sim | sim | sim | quem vê a oportunidade (`view`) |
| Editar ou excluir atividade | sim | sim | sim | sim | o autor, ou `crm.all_deals.edit`; e `view` na oportunidade (`updateActivity`, `deleteActivity`) |
| Transferir | sim | sim | sim | sim | quem vê a oportunidade (`view`) |

Na 002, o `not_deletable` não pode acontecer: o `isDeletable()` é `! isLocked()`, e a trava é recusada antes. O código existe para a `proposta-no-funil`, que acrescenta a condição de orçamento ou proposta. Quem tem `crm.all_deals.edit` também vê todas (a policy trata `edit` como incluindo `view`). Incluir atividade exige `crm.deals.edit` na rota e só ver a oportunidade na policy: quem vê a oportunidade de outro dono registra uma atividade (uma interação com o cliente) sem poder alterar a oportunidade.

**Onde cada regra fica.**

- **Policy, pela rota.** A `CrmDealPolicy` decide só quem pode (coluna "Quem"). Ela não olha o status nem a trava.
- **Request, pela rota.** O `LoseCrmDealRequest` exige um motivo ativo e não de sistema (erro no campo `crm_loss_reason_id`).
- **Service e Actions.** Conferem o status e a trava dentro da transação, com a linha bloqueada, e recusam com `CrmDealTransitionException` (um código de `CrmTransitionRefusalEnum` e a mensagem em pt-BR). Pela rota, a recusa chega como flash `warning` com a mensagem; quem chama direto (testes, `proposta-no-funil`) lê o código.
- **Ordem das checagens no service e nas Actions:** (1) `not_reopenable`, na reabertura; (2) `locked`; (3) o status; (4) na perda pelo usuário, `reason_required`, `system_reason` e `inactive_reason`, como guarda para quem chama a Action fora da rota; (5) na reabertura, `inactive_pipeline`. Assim, uma oportunidade perdida pelo sistema e travada recusa a reabertura com `not_reopenable` (J4). O `handleBySystem` não confere a trava; a ordem dele está em "Actions e services".

Mover para uma etapa de outro funil ou para uma etapa inativa é recusado com erro de validação em `crm_stage_id`. Trocar de funil é uma operação própria, que não recebe etapa: a oportunidade vai para a primeira etapa ativa (menor `order`) do funil novo (P7). Trocar para um funil inativo é recusado com erro em `crm_pipeline_id`. Mover para a mesma etapa, trocar para o mesmo funil e transferir para o dono atual não fazem nada. Antes disso, as checagens de status e de trava valem como em qualquer escrita.

### Actions e services

Esta seção diz o papel de cada classe. As assinaturas dos services de escrita e das Actions ficam só no Plano de implementação detalhado (itens 24 a 31 e 41); as de leitura estão em "Contrato com a 003".

**Actions** (`app/Actions/Crm/`). Todas recebem `Tenant` e abrem `run` + `transaction`, como o `ConvertQuoteToProposalAction`.

- `WinCrmDealAction`:
  - bloqueia a linha e confere a trava e o status, na ordem de "Onde cada regra fica";
  - grava `won` e `won_at` e registra `won` no histórico;
  - é o gancho da `proposta-no-funil` (P10). Na 002, a Action não tem parâmetro de confirmação.
- `LoseCrmDealAction`:
  - `handle`, para o usuário. O request já exige um motivo ativo e não de sistema; a Action repete as três checagens como guarda (`reason_required`, `system_reason`, `inactive_reason`), na ordem de "Onde cada regra fica".
  - `handleBySystem`, para a `proposta-no-funil`. Um código inexistente no tenant ou que não é de sistema lança `InvalidArgumentException` (erro de programação de quem chama). Numa oportunidade `won`, travada ou não, perde: zera `won_at`, grava `lost_at`, mantém a trava e grava `source = system`, sem usuário. O `won_at` anterior fica no evento `won` do histórico. Numa oportunidade já `lost` com motivo de sistema, devolve a oportunidade sem mudar nada e sem gravar histórico: a segunda chamada não lança exceção, então não desfaz a transação de quem chama. Recusa `open` (`not_won`) e `lost` por motivo do usuário (`already_closed`).
- `ReopenCrmDealAction`:
  - recusa na ordem `not_reopenable`, `locked`, `not_closed` e `inactive_pipeline`;
  - se a etapa estiver inativa, leva a oportunidade à primeira etapa ativa do funil e grava `stage_changed` depois de `reopened`;
  - zera `won_at` ou `lost_at`, o motivo e a nota, e guarda o status e a data anteriores no histórico (ver "Histórico").

**Services** (`app/Services/`):

- `CrmDealService`: `findById`, `store` (com os itens opcionais), `update`, `delete`, `moveToStage`, `changePipeline`, `transfer`, `storeItem`, `updateItem`, `deleteItem`, `recalculateTotal` e `lock`.
  - O `lock` e o `recalculateTotal` declaram no PHPDoc que exigem contexto de tenant já inicializado e transação aberta (a forma da P-01 para quem é chamado de dentro de outro `run`). O `lock` não confere o status: quem chama decide (o único chamador previsto é a `proposta-no-funil`, numa `won`). Não há `unlock`: nenhum fluxo destrava uma oportunidade (R4).
- `CrmActivityService`: `findById`, `store`, `update` (inclui concluir e desfazer a conclusão) e `delete`. Quem pode editar ou excluir é decidido na policy (`updateActivity`, `deleteActivity`).
- `CrmPipelineService`:
  - funis: `store`, `update`, `delete`, `setDefault` e `togglePipelineActive`;
  - etapas: `storeStage`, `updateStage`, `deleteStage`, `reorderStages` e `toggleStageActive`.
  - A exclusão e a desativação seguem a P11 e recusam com `CrmCatalogRefusalException`.
- `CrmLossReasonService`: `store`, `update`, `toggleActive` e `delete`. Motivos de sistema não podem ser editados, desativados nem excluídos (P22).
- `CrmDealHistoryService::record`: chamado pelos outros services e pelas Actions, dentro da transação deles. O PHPDoc declara que exige contexto de tenant já inicializado.
- `CrmLookupService`: `contacts`, `catalogItems` e `owners` (P13).
- `User::scopeEligibleCrmOwners()`: a única definição de dono válido (usuário ativo, não excluído e com `crm.deals.edit`, pelo cargo ou direta). O `store`, o `transfer` e a busca de donos usam esse escopo.
- `CrmDealQueryService`: `board`, `list`, `detail` e `metrics`. É o contrato da 003.
- `ContactService` ganha `storeQuick` (P13), descrito em "Cadastro rápido de contato".
- `MoneyHelper` ganha `lineGross`, descrito em "Valor da oportunidade".

**Exceções novas** (`app/Exceptions/`): `CrmDealTransitionException` (recusa de estado, com o código) e `CrmCatalogRefusalException` (funil, etapa ou motivo em uso, funil padrão, última etapa ativa ou motivo de sistema). As validações de entrada (etapa de outro funil ou inativa, funil inativo, dono inválido, tipo de item indisponível, item de catálogo indisponível, desconto maior que o bruto) não são exceções de domínio: o service lança `ValidationException` no campo. As chaves são `crm_stage_id`, `crm_pipeline_id` e `user_id`; nos itens, `items.{i}.<campo>` no `store` e `<campo>` no `storeItem` e no `updateItem`.

### Histórico (P21)

| Evento | Quando | `from_value` → `to_value` |
| --- | --- | --- |
| `created` | criação | — → nome da etapa |
| `stage_changed` | mover de etapa | nome da etapa → nome da etapa |
| `pipeline_changed` | trocar de funil | nome do funil → nome do funil |
| `won` | Ganho | — → `won_at` em ISO-8601 UTC |
| `lost` | perda | — → `lost_at` em ISO-8601 UTC (com a cópia do motivo) |
| `reopened` | reabertura | `"<status anterior>\|<won_at ou lost_at anterior em ISO-8601 UTC>"` (ex.: `won\|2026-12-09T14:30:00Z`) → `open` |
| `owner_changed` | transferência | nome do dono → nome do dono |
| `locked` | trava | — → `locked_reason` |
| `deleted` | soft delete | — → — |

- Os valores guardam o nome da época, como a cópia do motivo de perda. Assim, o histórico continua legível depois que uma etapa ou um funil é renomeado, ou que um usuário é renomeado ou excluído.
- O `trigger_type` é o `getMorphClass()` do registro que disparou a mudança, e o `trigger_id` é o ID dele. Só o `CrmDealHistoryService::record` os grava, a partir do model recebido, como já faz o `ProposalDocumentService.php:66`.
- A `lost_note` é descartada na reabertura e não vai para o histórico.
- Mudança de item, de título, de prioridade ou de data não entra no histórico (P21).

### Visibilidade (decisão 12)

- `CrmDeal::scopeVisibleTo(User $user)`: sem `crm.all_deals.view` nem `crm.all_deals.edit`, filtra `user_id = $user->id`. As permissões são conferidas com `checkPermissionTo()`, que devolve `false` quando a permissão não existe no tenant.
- O `CrmDealQueryService` aplica o escopo em toda leitura, inclusive nas métricas.
- O controller obtém a oportunidade por `CrmDealService::findById`, chama `Gate::authorize` e só então chama o service ou a Action, que relê a oportunidade com bloqueio de linha dentro da transação. Nenhum service nem Action chama a policy.
- A `CrmDealPolicy` (`view`, `update`, `updateActivity` e `deleteActivity`) é descoberta pelo nome do model. A regra de cada ability está na matriz. Nas abilities de atividade, o controller passa os dois registros, `Gate::authorize('updateActivity', [$activity->deal, $activity])`, como o `ProposalPolicy::downloadDocument`: o Gate escolhe a policy pelo primeiro registro.
- Para quem não tem `crm.all_deals.view`, uma oportunidade de outro dono responde 403 pela rota. O `visibleTo` no `detail` é defesa em profundidade: pela rota, o controller autoriza antes. Uma oportunidade de outro tenant está em outro banco: o ID consultado em T1 só encontra registros de T1 (J7).

### Métricas (decisão 15, P19)

`CrmDealQueryService::metrics` devolve cinco campos, sempre por funil e com a visibilidade aplicada:

| Campo | Regra |
| --- | --- |
| `total_open_value` | soma de `total_value` das abertas |
| `won_this_month` | soma de `total_value` das ganhas (`status = won`) com `won_at` no mês corrente |
| `active_deals_count` | quantidade de abertas |
| `conversion_rate` | ganhas ÷ (ganhas + perdidas) entre as fechadas nos últimos 90 dias, como percentual de 0 a 100 com uma casa decimal (ex.: `34.8`), ou `null` sem fechamentos |
| `closed_deals_count` | o denominador acima |

- O mês e os 90 dias são calculados em `America/Sao_Paulo` e convertidos para UTC na consulta. A aplicação roda em UTC (`config/app.php:68`).
- As perdas com motivo de sistema ficam fora do numerador e do denominador (P19).
- As métricas ignoram as oportunidades excluídas (soft delete), como a lista. Reabrir ou excluir uma oportunidade fechada muda a conversão (ver "Riscos").

### Catálogos (P11, P22)

As contagens de uso incluem as oportunidades excluídas (`withTrashed()`), porque as FKs `restrict` também valem para elas.

- **Funil.**
  - A exclusão é recusada nesta ordem: se é o padrão, se tem oportunidade (de qualquer status, inclusive excluída).
  - Um funil usado é desativado (`is_active = false`): sai do seletor e da troca de funil. O padrão não pode ser desativado. Um funil com oportunidade aberta também não: o usuário move ou fecha as abertas antes.
  - `setDefault` desmarca os outros na mesma transação, com `lockForUpdate` nos funis. Um funil inativo não pode virar padrão.
  - Criar um funil exige ao menos uma etapa.
- **Etapa.**
  - Não pode ser excluída se alguma oportunidade aponta para ela, nem se é a última etapa ativa do funil.
  - Uma etapa usada é desativada: sai do quadro e das opções de mover, mas continua nas oportunidades que já estão nela. A última etapa ativa do funil não pode ser desativada. Uma etapa com oportunidade aberta também não: o usuário move as abertas antes. Assim, todo funil tem ao menos uma etapa ativa, e a criação e a troca de funil sempre acham a primeira.
  - `storeStage` entra com `order = max + 1`, calculado com as etapas do funil bloqueadas (`lockForUpdate`).
  - `reorderStages` recebe a lista completa de IDs do funil e regrava `order` de 1 a N numa transação, com as etapas do funil bloqueadas, como o bloqueio do `StageService::moveTo`.
- **Motivo.**
  - Os de sistema não podem ser editados, desativados nem excluídos.
  - Um motivo em uso não pode ser excluído, só desativado.
  - Um motivo desativado some da escolha, mas continua nas oportunidades que já o usam.

### Contrato com a integração (R3, R4, P10)

O que a `proposta-no-funil` vai usar. A coluna da direita repete o que o brief da integração (§6.2) prevê; a forma final é decidida na `proposta-no-funil`.

| Item | Na 002 | Previsto para a `proposta-no-funil` |
| --- | --- | --- |
| `WinCrmDealAction::handle` | ganha sem confirmação | ganha parâmetro de confirmação e cria a proposta quando `hasQuote()` |
| `LoseCrmDealAction::handleBySystem` | entregue com testes, sem efeito numa segunda chamada | chamada ao cancelar e ao excluir a proposta |
| `CrmDealService::lock` | entregue com testes | chamado no Ganho com proposta |
| `CrmDeal::hasQuote()` | devolve `false` | consulta `quotes.crm_deal_id` |
| `CrmDeal::isDeletable()` | `! isLocked()` | também `! hasQuote()` e sem proposta |
| `CrmDealService::recalculateTotal` | soma os itens | soma também `quote_service.amount` |
| `Contact::hasRemainingRoles()` | conta `crmDeals` não excluídas | — |

### Cadastro rápido de contato (P13)

`ContactService::storeQuick` é usado pela rota `tenant.crm.contacts.store`. Ele roda dentro de `$tenant->run` → `DB::transaction`:

- Se já existe um contato ativo com o CPF/CNPJ (`getContactByCpfCnpj`), devolve esse contato sem alterá-lo.
- Se existe só um contato excluído com o documento, recusa com erro de validação em `cpf_cnpj`: "Este documento pertence a um contato excluído. Peça ao responsável pelos Cadastros para restaurá-lo." O cadastro rápido não restaura: quem excluiu foi o módulo Cadastros.
- Senão, cria o contato sem endereço.

A rota responde JSON `{contact: {id, name, type}}`: 201 quando cria, 200 quando devolve um existente. O erro de validação é o 422 padrão do Laravel (`{message, errors}`).

A tabela `contacts` tem `email`, `phone` e `cell_phone` como NOT NULL (migration `create_contacts`), e **não muda** nesta feature:

- O formulário rápido pede nome, tipo (PF ou PJ), CPF/CNPJ, e-mail e telefone, como o "Cadastro Rápido" do mock. O celular é opcional. O documento é validado pelo `CpfRule` ou pelo `CnpjRule`, conforme o tipo.
- Quando o celular não vem, o `storeQuick` grava o telefone no `cell_phone` (`cell_phone ?? phone`). O `ApplicantService` e o `SellerService` gravam sempre o telefone no celular (`ApplicantService.php:56-63`, `SellerService.php:49`).
- O `email` é obrigatório também no cadastro rápido. Assim, nenhum envio de e-mail do módulo Documentações recebe endereço vazio (são quatro pontos que enviam e-mail ao contato; ver item 41).
- O nome vai para `name_corporatereason`, que é a coluna de nome da tabela.

O contato criado não ganha papel de cliente, fornecedor ou funcionário (P13). O CRM não exclui contatos: quando a oportunidade é excluída, o contato fica. A única saída para um contato sem papel está na Alternativa X. O `storeQuick` é a terceira variação de "buscar ou criar por documento", depois do `ApplicantService` e do `SellerService`. O PHPDoc dele diz que é o ponto de reuso da `proposta-no-funil`; migrar o `ApplicantService` para ele não entra nesta feature (convenções §13).

### Buscas (P13)

| Rota | Permissão | Entrada | Saída |
| --- | --- | --- | --- |
| `tenant.crm.lookups.contacts` | `crm.deals.create` ou `crm.deals.edit` | `q` (de 3 a 100 caracteres). Se `q` tem só dígitos (depois de tirar a máscara), com 11 ou 14 deles, procura por `cpf_cnpj = q`. Senão, procura só em `name_corporatereason` e `fantasy_name` | `id`, `name` (de `name_corporatereason`), `fantasy_name` e `type`; até 20, por `name_corporatereason` |
| `tenant.crm.lookups.catalog-items` | `crm.deals.create` ou `crm.deals.edit` | `type` (`product/service`), `q` (procura por `name LIKE %q%`) | `id`, `name`, `sell_value`, só os disponíveis (`isAvailable()`); até 20, por `name`; lista vazia quando o módulo do tipo está inativo |
| `tenant.crm.lookups.owners` | `crm.deal_owners.edit` | — | `id`, `name` dos donos válidos (`User::eligibleCrmOwners()`); todos, por `name` |

- As três respondem JSON, como o `TenantApplicantLookupController`.
- A busca não devolve o CPF/CNPJ, nem mascarado (P-08). Com o documento exato, ela confirma que um documento está cadastrado e devolve o nome (ver "Riscos").
- A busca de contatos não devolve telefone nem e-mail, para não expor em massa os dados de todo o tenant. O telefone aparece só nas oportunidades que o usuário vê (`contact_phone`; ver "Riscos").
- As três buscas têm o limite `throttle:crm-lookup`: 30 requisições por minuto por usuário e tenant, como o `documents-lookup`. O `tenant.crm.contacts.store` tem um limite próprio, `throttle:crm-quick-contact`, de 10 por minuto, para que o autocomplete não esgote o cadastro.

### Contrato com a 003 (R1, P2, P3)

As rotas `tenant.crm.kanban` e `tenant.crm.list` e o `TenantCrmController` **não mudam** nesta feature. O `CrmDealQueryService` monta o que a 003 vai passar à tela, e os testes conferem o formato:

- **`board(User, ?int $pipelineId, Tenant)`** devolve `pipelines`, `stages`, `metrics` e `deals`:
  - `pipelines`: só os ativos, com `id`, `name` e `is_default`, e o padrão primeiro;
  - `stages`: só as etapas ativas do funil, por `order`: `id`, `crm_pipeline_id`, `name`, `order`, `probability` e `color`;
  - `deals`: só as abertas do funil, de `created_at` mais recente para a mais antiga, com os campos do mock (`id`, `title`, `contact_id`, `contact_name`, `contact_phone`, `user_id`, `user_name`, `crm_pipeline_id`, `crm_stage_id`, `total_value`, `status`, `priority`, `expected_close_date`, `created_at`) mais `priority_label`, `user_is_active`, `is_locked`, `locked_reason`, `items_count` e `activities_count`. Não traz `items` nem `activities` (P3).
- **`list(User, array $filters, Tenant)`**: devolve `pipelines`, `stages` e `metrics`, como o `board`, e `deals` de `created_at` mais recente para a mais antiga, como `paginate(25)->withQueryString()` (§10.2), com os filtros `status` (padrão `open`), `pipeline_id`, `user_id`, `crm_loss_reason_id` e `q` (título ou nome do contato). Sem `pipeline_id`, `stages` e `metrics` vêm do funil padrão, e `deals` traz as oportunidades de todos os funis. Cada oportunidade traz os campos do `board` mais `stage_name`, `pipeline_name`, `won_at`, `lost_at` e `loss_reason_name`. O `stage_name` e o `pipeline_name` são lidos sem o filtro de `is_active`, para a etapa e o funil desativados aparecerem nas fechadas (J8).
- **`metrics(User, int $pipelineId, Tenant)`**: os cinco campos de "Métricas".
- **`detail(User, int $dealId, Tenant)`**: a oportunidade com os campos da `list`, mais:
  - `items`: `id`, `item_type`, `product_id`, `service_id`, `name`, `quantity`, `unit_price`, `discount` e `total_price` (`quantity` como número, `(float)`, como o TS declara);
  - `activities`, das mais recentes para as mais antigas: `id`, `type`, `type_label`, `description`, `due_date`, `completed_at`, `user_id`, `user_name` e `created_at`;
  - `histories`, em ordem crescente de `created_at` e `id`: `event`, `source`, `user_name`, `from_value`, `to_value`, `loss_reason_name` e `created_at`.
- **Origem das chaves:**
  - `contact_name` ← `contacts.name_corporatereason`;
  - `contact_phone` ← `contacts.phone`;
  - `user_name` ← `users.name`, com o dono carregado por `withTrashed()`;
  - `user_is_active` é falso quando o dono foi excluído ou está inativo (`users.status`), para a 003 mostrar "(desativado)" (P17);
  - as datas: `expected_close_date` em `Y-m-d`; `due_date`, `completed_at`, `won_at`, `lost_at` e `created_at` em ISO-8601.
- Sem `pipeline_id`, vale o funil `is_default`. Sempre há um, porque o padrão não pode ser excluído nem desativado. No `board` e no `metrics`, um `pipeline_id` de funil inexistente ou desativado dá `ModelNotFoundException` (404). Na `list`, o filtro aceita um funil desativado, para mostrar as fechadas dele: `deals` é filtrado por ele, e `stages` e `metrics` vêm do funil padrão. Um funil inexistente dá 404.
- A prioridade vai como `low/medium/high` mais `priority_label`. A 003 troca o tipo TS (P2).
- O `detail` não chama a policy: quem autoriza é o controller da 003, como nas rotas de escrita (ver "Visibilidade").

O seeder de desenvolvimento `CrmDealSeeder` está descrito no item 42 do Plano de implementação detalhado.

### Rotas e permissões (P-07, P6)

Todas ficam em `routes/tenant.php`, no grupo `Authenticate` + `RedirectProposalRestrictedUsersMiddleware`, junto das rotas atuais do CRM. São declaradas uma a uma (§8).

- **Middleware do grupo.** O `RedirectProposalRestrictedUsersMiddleware` manda para Documentações os usuários de cargo externo (Parceiro, Cliente e Vendedor do imóvel). O Vendedor do CRM é o `RolesEnum::SELLER`, de cargo interno, e passa por ele.
- **Respostas.** Toda escrita, exceto o `contacts.store` (JSON, ver "Cadastro rápido"), responde `redirect()->back()` com flash em pt-BR. Uma recusa de domínio (`CrmDealTransitionException`, `CrmCatalogRefusalException`) vira `back()->with('warning', $e->getMessage())`, como mandam as convenções §7. As validações de entrada voltam como erro de validação no campo. A 003 pode ajustar o formato das respostas quando ligar as telas, sem que isso conte como quebra de contrato (ver "Riscos").
- **Ability.** A coluna "Ability" diz qual ability da `CrmDealPolicy` o controller confere com `Gate::authorize`, antes de chamar o service. "—" quer dizer que a rota não opera uma oportunidade existente.
- **Middleware extra.** Além de `permission:`, só as buscas e o cadastro rápido têm `throttle:`.

| Método e caminho | Nome | Permissão | Ability | Middleware extra |
| --- | --- | --- | --- | --- |
| POST `/crm/deals/store` | `tenant.crm.deals.store` | `crm.deals.create` | — | — |
| PUT `/crm/deals/{id}` | `tenant.crm.deals.update` | `crm.deals.edit` | `update` | — |
| DELETE `/crm/deals/{id}` | `tenant.crm.deals.destroy` | `crm.deals.delete` | `update` | — |
| PATCH `/crm/deals/{id}/stage` | `tenant.crm.deals.stage` | `crm.deals.edit` | `update` | — |
| PATCH `/crm/deals/{id}/pipeline` | `tenant.crm.deals.pipeline` | `crm.deals.edit` | `update` | — |
| PATCH `/crm/deals/{id}/win` | `tenant.crm.deals.win` | `crm.deals.edit` | `update` | — |
| PATCH `/crm/deals/{id}/lose` | `tenant.crm.deals.lose` | `crm.deals.edit` | `update` | — |
| PATCH `/crm/deals/{id}/reopen` | `tenant.crm.deals.reopen` | `crm.deals.edit` | `update` | — |
| PATCH `/crm/deals/{id}/owner` | `tenant.crm.deals.owner` | `crm.deal_owners.edit` | `view` | — |
| POST `/crm/deals/{id}/items/store` | `tenant.crm.deals.items.store` | `crm.deals.edit` | `update` | — |
| PUT `/crm/deals/{id}/items/{itemId}` | `tenant.crm.deals.items.update` | `crm.deals.edit` | `update` | — |
| DELETE `/crm/deals/{id}/items/{itemId}` | `tenant.crm.deals.items.destroy` | `crm.deals.edit` | `update` | — |
| POST `/crm/deals/{id}/activities/store` | `tenant.crm.deals.activities.store` | `crm.deals.edit` | `view` | — |
| PUT `/crm/activities/{id}` | `tenant.crm.activities.update` | `crm.deals.edit` | `updateActivity` | — |
| DELETE `/crm/activities/{id}` | `tenant.crm.activities.destroy` | `crm.deals.edit` | `deleteActivity` | — |
| POST `/crm/pipelines/store` | `tenant.crm.pipelines.store` | `crm.pipelines.create` | — | — |
| PUT `/crm/pipelines/{id}` | `tenant.crm.pipelines.update` | `crm.pipelines.edit` | — | — |
| DELETE `/crm/pipelines/{id}` | `tenant.crm.pipelines.destroy` | `crm.pipelines.delete` | — | — |
| PATCH `/crm/pipelines/{id}/default` | `tenant.crm.pipelines.default` | `crm.pipelines.edit` | — | — |
| PATCH `/crm/pipelines/{id}/toggle-active` | `tenant.crm.pipelines.toggle-active` | `crm.pipelines.edit` | — | — |
| POST `/crm/pipelines/{id}/stages/store` | `tenant.crm.pipelines.stages.store` | `crm.pipelines.edit` | — | — |
| PATCH `/crm/pipelines/{id}/stages/reorder` | `tenant.crm.pipelines.stages.reorder` | `crm.pipelines.edit` | — | — |
| PUT `/crm/stages/{id}` | `tenant.crm.stages.update` | `crm.pipelines.edit` | — | — |
| PATCH `/crm/stages/{id}/toggle-active` | `tenant.crm.stages.toggle-active` | `crm.pipelines.edit` | — | — |
| DELETE `/crm/stages/{id}` | `tenant.crm.stages.destroy` | `crm.pipelines.edit` | — | — |
| POST `/crm/loss-reasons/store` | `tenant.crm.loss-reasons.store` | `crm.loss_reasons.create` | — | — |
| PUT `/crm/loss-reasons/{id}` | `tenant.crm.loss-reasons.update` | `crm.loss_reasons.edit` | — | — |
| PATCH `/crm/loss-reasons/{id}/toggle-active` | `tenant.crm.loss-reasons.toggle-active` | `crm.loss_reasons.edit` | — | — |
| DELETE `/crm/loss-reasons/{id}` | `tenant.crm.loss-reasons.destroy` | `crm.loss_reasons.delete` | — | — |
| POST `/crm/contacts/store` | `tenant.crm.contacts.store` | `crm.deals.create` | — | `throttle:crm-quick-contact` |
| GET `/crm/lookups/contacts` | `tenant.crm.lookups.contacts` | `crm.deals.create\|crm.deals.edit` | — | `throttle:crm-lookup` |
| GET `/crm/lookups/catalog-items` | `tenant.crm.lookups.catalog-items` | `crm.deals.create\|crm.deals.edit` | — | `throttle:crm-lookup` |
| GET `/crm/lookups/owners` | `tenant.crm.lookups.owners` | `crm.deal_owners.edit` | — | `throttle:crm-lookup` |

As buscas de itens e de contatos aceitam qualquer uma das duas permissões (`permission:crm.deals.create|crm.deals.edit`), porque são usadas ao criar e ao editar (o `update` troca o contato). As etapas ficam sob `crm.pipelines.*`, porque fazem parte do funil (P6). As listas das telas de gestão (funis, etapas e motivos) são leitura da 003 e entram com ela, sob `crm.pipelines.view` e `crm.loss_reasons.view`. As opções do modal de perda também são leitura da 003, pelo `CrmLossReason::scopeSelectable()`.

Os controllers (com o prefixo `Tenant`, P-12) e os Form Requests (com `messages()` em pt-BR, P-11) estão nos itens 46 e 47 do Plano de implementação detalhado, com as regras de cada request.

### Permissões: central e tenant (P-05, R2)

**Migration central** (`seed_crm_write_permissions`), com query builder, idempotente por `name`, com `module_id` resolvido pelo slug `crm`. Ela insere 13 permissões, que com as 2 que já existem (`crm.deals.view` e `crm.pipelines.view`) somam 15 `crm.*`:

| Permissão | Rótulo |
| --- | --- |
| `crm.deals.create` | Oportunidades (Criar) |
| `crm.deals.edit` | Oportunidades (Editar) |
| `crm.deals.delete` | Oportunidades (Excluir) |
| `crm.all_deals.view` | Oportunidades de todos (Visualizar) |
| `crm.all_deals.edit` | Oportunidades de todos (Editar) |
| `crm.deal_owners.edit` | Dono da oportunidade (Editar) |
| `crm.pipelines.create` | Funis (Criar) |
| `crm.pipelines.edit` | Funis (Editar) |
| `crm.pipelines.delete` | Funis (Excluir) |
| `crm.loss_reasons.view` | Motivos de perda (Visualizar) |
| `crm.loss_reasons.create` | Motivos de perda (Criar) |
| `crm.loss_reasons.edit` | Motivos de perda (Editar) |
| `crm.loss_reasons.delete` | Motivos de perda (Excluir) |

O `down()` remove só essas 13.

A `crm.loss_reasons.view` é criada nesta feature, embora só proteja leituras da 003: a lista de gestão dos motivos e as opções do modal de perda (pelo `CrmLossReason::scopeSelectable()`). Assim, a 003 não precisa de outro par de migrations de permissões.

**Migration de tenant** (`sync_crm_write_permissions`), no modelo das convenções §9:
- chama `apply(forTenant(tenant()))`. O `forTenant` devolve as permissões dos módulos do plano do tenant, e o `apply` as cria e dá todas ao Administrador;
- depois chama `applyCrmRoleDefaults()`.
- O `down()` remove as 13 permissões com `DB::table('permissions')->whereIn('name', …)->delete()` (as ligações em `role_has_permissions` saem pela FK em cascata) e chama `forgetCachedPermissions()`. A forma do `delete()` é a do `up()` da `2026_12_04_100002_sync_services_permissions_and_remove_billable.php`. Não usa o model do Spatie (V6, P-05).

#### Padrões por cargo

O `TenantPermissionService` ganha:
- `crmRoleDefaults(): array`, privado, a única fonte da tabela abaixo;
- `applyCrmRoleDefaults(): void`, que concede os padrões só ao cargo que ainda não tem nenhuma permissão `crm.*`, e só as permissões que existem no tenant (o plano limita);
- o `applyRoleDefaults()` do provisionamento passa a chamar o `applyCrmRoleDefaults()` no fim, sem mesclar listas.

| Cargo (`RolesEnum`) | Padrão do CRM |
| --- | --- |
| Administrador (`ADMIN`) | todas (pelo `apply()`) |
| Gestor (`MANAGER`) | todas as 15 `crm.*` |
| Vendedor (`SELLER`) | `crm.deals.view/create/edit/delete`, `crm.pipelines.view` e `crm.loss_reasons.view` |
| Analista (`ANALYST`) | o mesmo do Vendedor (mantém o `documents.*` que já tem) |

### Afastamentos de convenção

- **§9, "permissões padrão dos cargos são aplicadas só no provisionamento".** O `applyCrmRoleDefaults()` roda também numa migration de tenant, para levar os padrões aos tenants que já existem (R2). Para não desfazer um ajuste do administrador, ele só concede a um cargo sem nenhuma permissão `crm.*`. Vale só para as permissões `crm.*` desta feature.
- **§3, "FKs com `onDelete('cascade')`".** As FKs de oportunidade para funil, etapa, contato, dono e motivo são `restrict` (P11, P17), porque a cascata apagaria oportunidades fechadas junto com a etapa. Os itens de produto e de serviço usam `nullOnDelete`, porque guardam uma cópia. O `user_id` do histórico usa `nullOnDelete`. Os itens, as atividades e o histórico mantêm `cascade` para a oportunidade.
- **§2, ponto 8 (frontend no mesmo ciclo).** As telas ficam para a `003-crm-funil-telas` (R1, decisão 1). Esta feature entrega só o backend e o contrato.
- **§8, lista de ações nos nomes de rota.** As rotas usam ações de domínio (`stage`, `pipeline`, `win`, `lose`, `reopen`, `owner`, `default`, `reorder` e `lookups.*`) além de `store`, `update`, `destroy` e `toggle-active`, porque são operações próprias, com regra e permissão próprias.

### Logs (P-08)

As falhas inesperadas nos controllers registram `Log::error` com a ação, o ID do tenant, o ID do registro (quando houver) e a classe da exceção; numa `QueryException`, também o SQLSTATE (`getCode()`). Nunca registram `getMessage()` (V8) nem o objeto da exceção (V9). As recusas de domínio não vão para o log, porque não alteram dados.

### Deploy

1. `vendor/bin/sail artisan migrate --path=database/migrations/central`: a migration central insere as 13 permissões.
2. `vendor/bin/sail artisan tenants:migrate`: cria as 7 tabelas, o funil padrão e os motivos, e sincroniza as permissões e os padrões de cargo.
3. `vendor/bin/sail artisan optimize:clear`, para o cache de permissões e de config não esconder as permissões novas.
4. Rodar as migrations de novo não muda nada (J6).

**Rollback:** primeiro `vendor/bin/sail artisan tenants:rollback --step=9`, depois `vendor/bin/sail artisan migrate:rollback --path=database/migrations/central --step=1`. É a ordem inversa da aplicação.

Não há produção: o deploy e a verificação rodam só no Sail local.

### Riscos

Cada entrada diz o risco, o impacto e a mitigação ou o aceite.

- **O backend fica sem uso real até a 003.** *Impacto:* um erro no formato das props só aparece quando a 003 ligar a tela. *Mitigação:* o teste do `CrmDealQueryService` fixa no próprio arquivo PHP as chaves esperadas, tiradas dos tipos de `resources/js/types/crm/Deal.ts` (oportunidade, itens e atividades). As diferenças em relação ao mock (prioridade `low/medium/high`, `user_is_active`, contagens) ficam listadas para a 003.
- **Dois pontos de extensão nascem sem uso real.** `hasQuote()` devolve `false` e `isDeletable()` só olha a trava até a `proposta-no-funil` (R3). *Impacto:* a recusa de exclusão por orçamento ou proposta, e o código `not_deletable`, só podem ser testados com dados reais nela. *Risco aceito.*
- **Os padrões chegam parcialmente num tenant ajustado à mão (R2).** *Impacto:* um Vendedor com `crm.deals.view` dado na tela de cargos não recebe `create`. *Risco aceito:* o administrador completa na tela.
- **Um tenant que liga o CRM depois do deploy, por troca de plano, não recebe os padrões por cargo.** *Impacto:* só o Administrador tem acesso até alguém conceder. *Risco aceito:* o administrador concede na tela de cargos. Hoje o módulo só é ligado na criação do tenant (`TenantService`), que já aplica os padrões. Quando a ativação de módulo num tenant existente for implementada (`TenantService::canActivateModule` ou `Subscription::swapPlan`), ela precisa chamar o `applyCrmRoleDefaults()`.
- **Última gravação vence.** Nenhuma escrita compara com o que o usuário leu. *Impacto:* no título, na prioridade, na data, no contato e nos itens, vale a última gravação, e a edição anterior se perde sem aviso. *Risco aceito* (P18; Alternativa U).
- **Desativação simultânea de etapa ou funil.** O `toggleStageActive` e o `togglePipelineActive` contam as abertas sem bloquear a linha das oportunidades. *Impacto:* uma oportunidade movida ao mesmo tempo para a etapa ou o funil que está sendo desativado fica aberta neles. Ela some do quadro, mas continua na lista e nas métricas. *Risco aceito:* o usuário a move de etapa ou de funil pela lista ou pelo detalhe, ou reativa a etapa ou o funil. O volume esperado está em "Premissa de volume" (P18).
- **Reverter e reaplicar a migration de tenant não refaz os padrões de cargo.** O `down()` remove só as 13 permissões novas; as concessões de `crm.deals.view` e `crm.pipelines.view` ficam. *Impacto:* ao reaplicar, o Gestor, o Vendedor e o Analista já têm uma `crm.*` e ficam só com essas duas. *Risco aceito:* o rollback só roda no ambiente local, e o administrador completa na tela de cargos. Apagar as concessões no `down()` desfaria ajustes feitos à mão (J6).
- **Janela entre a policy e o bloqueio de linha.** A posse é conferida pela policy antes de a transação bloquear a linha. *Impacto:* uma transferência simultânea pode deixar passar uma alteração do dono anterior. O service confere o status e a trava com a linha bloqueada, mas não a posse. *Risco aceito* (P18).
- **Uma oportunidade ganha não aceita edição de campos nem de itens.** *Impacto:* corrigir um item depois do Ganho exige reabrir, e reabrir zera `won_at` e tira a oportunidade de `won_this_month`. *Risco aceito* (P7).
- **Item livre fictício.** *Impacto:* sem valor digitado (Alternativa B), um vendedor pode criar um item livre fictício só para ter valor no funil. *Risco aceito.*
- **Rotas sem tela.** As respostas das rotas de oportunidade e de catálogo (redirect com flash) ficam fixadas sem tela que as use. *Impacto:* o arrastar no kanban, por exemplo, pode precisar de recarga parcial. *Risco aceito:* a 003 pode ajustar o formato das respostas sem que isso conte como quebra de contrato.
- **O cadastro rápido e a busca por documento revelam se um documento está cadastrado.** *Impacto:* um CPF/CNPJ completo devolve o contato existente e o nome dele. *Mitigação:* os limites de 30 buscas e 10 cadastros por minuto por usuário (cerca de 43 mil e 14 mil por dia) deixam lenta a enumeração dos 10^9 CPFs possíveis. A resposta não traz o documento. *Risco aceito:* é o que evita contato duplicado (P13).
- **Telefone pelo vínculo.** *Impacto:* quem tem `crm.deals.create` pode ligar a própria oportunidade a qualquer contato do tenant (o `contact_id` aceita qualquer contato não excluído) e ler o telefone dele no quadro. *Risco aceito:* a restrição da busca é minimização, e não barreira. O vendedor precisa do telefone do contato da oportunidade (P-08).
- **Contatos sem papel ficam retidos.** *Impacto:* o contato do cadastro rápido, depois de excluída a oportunidade, não tem rota direta de exclusão. Seus dados pessoais ficam no banco, e um pedido de eliminação não tem atendimento simples. *Risco aceito:* a lacuna é anterior a esta feature e é do Cadastros. Os contatos de requerente e de vendedor do imóvel também não chegam ao `deleteIfOrphaned()`.
- **A conversão depende do estado atual.** *Impacto:* reabrir ou excluir uma oportunidade fechada a tira de `won_this_month` e da `conversion_rate`. *Risco aceito:* as métricas mostram o estado atual do funil, e o histórico guarda os eventos (P19).
- **A semente recria o que o tenant apagou.** A `seed_crm_defaults` insere por `code` o que falta. *Impacto:* depois de um rollback e de uma nova execução, um motivo padrão que o tenant excluiu volta. *Risco aceito:* só acontece em rollback, que não é rotina (§3).
- **Nome único só no request.** A unicidade do nome de funil e de motivo é conferida no Form Request, sem índice no banco. *Impacto:* duas gravações simultâneas com o mesmo nome podem duplicá-lo. *Risco aceito:* o nome não é chave de nada.
- **`crm.all_deals.edit` dá poder sobre as oportunidades de todos.** *Impacto:* somada a `crm.deals.edit`/`delete`, ela deixa alterar e excluir qualquer oportunidade. *Mitigação:* fica separada de `crm.all_deals.view`, e só o Administrador e o Gestor a recebem por padrão.
- **Premissa de volume.** O quadro não é paginado (P3), e as métricas não têm índice próprio. *Impacto:* com volume alto, o quadro e as métricas ficam lentos. A premissa do autor é de centenas a poucos milhares de oportunidades por tenant, e o desempenho não foi medido. *Mitigação:* quem implementar a 003 confere o gatilho; acima de 2000 abertas num funil, rever a paginação do quadro e os índices.

## Alternativas avaliadas

As decisões citadas nos motivos estão no [`concepts_brief.md`](concepts_brief.md#decisões-e-preparação-para-os-próximos-passos).

### A: Etapas marcadas como Ganho ou Perdido (`is_won`/`is_lost`)

* **A favor:** o quadro mostra os ganhos como coluna, e não precisa de área nova na tela.
* **Contra:**
  * Exige a regra "no máximo uma etapa de cada tipo por funil", que o MySQL não garante sem gatilho.
  * Um funil pode ficar sem saída para Ganho.
  * Excluir ou reordenar a etapa marcada mexe em oportunidades fechadas.
  * Mistura status com posição.
* **Motivo da rejeição:** Rejeitada pelo autor. Ganho e Perdido são status, com áreas fixas fora das colunas, e a etapa em que a oportunidade fechou fica gravada (decisão 3).

### B: Valor estimado digitado quando não há itens

* **A favor:** o vendedor põe valor no funil sem cadastrar item.
* **Contra:** cria duas fontes para o `total_value`, que é o que o requisito 8 da seção 6.2 do brief da integração proíbe. Também não diz qual valor vale quando há itens.
* **Motivo da rejeição:** Rejeitada pelo autor. O `total_value` é sempre calculado (decisão 2, P14). O item livre fictício está em "Riscos".

### C: Motivo de perda como enum fixo

* **A favor:** é o mais simples, sem tabela, sem CRUD e sem 4 rotas e 4 permissões.
* **Contra:** o tenant não consegue acrescentar os próprios motivos.
* **Motivo da rejeição:** Rejeitada pelo autor. Os motivos ficam num catálogo por tenant, e o Administrador e o Gestor podem acrescentar motivos (decisão 4). Esta alternativa volta a valer se o CRUD de motivos for cortado da feature.

### D: Automação Ganho → contas a receber, e baixa de estoque no Ganho

* **A favor:** era a promessa do `overview.md`, com menos trabalho manual para quem fatura.
* **Contra:**
  * O vendedor não tem os dados que o Financeiro exige (achado integração A7).
  * A automação lançaria em dobro com a `proposta-financeiro` (achado integração A8).
  * A baixa de estoque é outro módulo e outra regra.
* **Motivo da rejeição:** Rejeitada pelo autor pelos três pontos acima (decisão 11).

### E: Backend e telas numa só feature

* **A favor:** uma única aprovação, e o aceite pode ser feito na tela.
* **Contra:** a feature dobra de tamanho e passa a mexer em PHP e em Vue ao mesmo tempo.
* **Motivo da rejeição:** Rejeitada pelo autor. As telas ficam na `003-crm-funil-telas` (decisão 1), e as rotas atuais seguem no mock até lá (R1).

### F: Visibilidade por cargo, como em `Proposal::scopeVisibleTo`

* **A favor:** repete um padrão que já existe no projeto.
* **Contra:**
  * O `Proposal::scopeVisibleTo` (`app/Models/Proposal.php`) separa quem é de fora (Parceiro, Cliente, Vendedor do imóvel) de quem é da equipe. No CRM, a separação é dentro da própria equipe: um vendedor não vê o do lado.
  * Por cargo, um "líder de equipe" que precisasse ver tudo exigiria um cargo novo no `RolesEnum`.
  * Por permissão, o administrador dá `crm.all_deals.view` a quem quiser na tela de cargos.
* **Motivo da rejeição:** Rejeitada pelo autor. A visibilidade é pela permissão `crm.all_deals.view` (decisão 12, P6).

### G: Permissões e padrões de cargo com os models do Spatie na migration de tenant

* **A favor:** é o que a migration `2026_10_28_100009` já faz.
* **Contra:** é a violação V6. A P-05 manda a permissão de tenant passar pelo `TenantPermissionService`.
* **Motivo da rejeição:** Rejeitada pelo autor. A migration chama o `TenantPermissionService` (`apply` e `applyCrmRoleDefaults`), e a V6 não é copiada (R2).

### H: Conceder os padrões de cargo pelo `sync` (`tenants:sync-permissions`)

* **A favor:** não precisa de método novo, e o mesmo comando atenderia os tenants existentes.
* **Contra:** o `sync` roda sempre que um plano muda. Concedendo padrões, ele desfaria os ajustes que o administrador fez na tela de cargos (convenções §9).
* **Motivo da rejeição:** Rejeitada pelo autor. A concessão roda uma vez, pela migration, e só para o cargo sem nenhuma permissão `crm.*` (R2).

### I: Eventos e listeners para o gancho do Ganho e para o histórico

* **A favor:** o CRM não precisaria conhecer a `proposta-no-funil`.
* **Contra:**
  * `app/Events` e `app/Listeners` não existem, e criá-los é uma pasta-base nova (P-10).
  * A ordem dos efeitos e a transação ficam implícitas: um listener que falha depois do Ganho deixa a oportunidade ganha sem proposta.
  * Observers de model teriam o mesmo problema e também exigiriam pasta nova (`app/Observers`).
* **Motivo da rejeição:** Rejeitada no brainstorm. A Action é explícita, o histórico é gravado pelos services e pelas Actions dentro da transação, e a `proposta-no-funil` edita a Action (P10).

### J: Colaborador injetado ou "guards" plugáveis na Action de Ganho

* **A favor:** a `proposta-no-funil` acrescentaria comportamento sem editar a Action do CRM.
* **Contra:** é uma abstração com um único uso previsto (YAGNI). E esconde, num registro do container, o que roda no Ganho.
* **Motivo da rejeição:** Rejeitada pelo autor: com um único uso previsto, a `proposta-no-funil` editar a Action é mais simples e mais visível que um registro no container (P10).

### K: Actions que não abrem `$tenant->run` (exigem contexto já inicializado)

* **A favor:** deixa explícito que a `proposta-no-funil` chama a Action de dentro do próprio contexto.
* **Contra:**
  * Vai contra a forma padrão das convenções §5.1 e o `ConvertQuoteToProposalAction`.
  * A forma alternativa da P-01 é reservada a quem só é chamado de dentro de outro `run`, e as Actions desta feature também são chamadas pelos controllers.
  * O `run` aninhado do mesmo tenant não muda o contexto: o `Tenancy::initialize` retorna cedo (`vendor/stancl/tenancy/src/Tenancy.php:43-45`), e o `run` restaura o mesmo tenant ao terminar (`vendor/stancl/tenancy/src/Database/Concerns/TenantRun.php:21-27`). Então não há ganho.
* **Motivo da rejeição:** Rejeitada pelo autor na finalização do rascunho (commit `215a4b0`). O brief (P10) pedia Actions sem `run`; o plano adotou a forma das convenções §5.1.

### L: Itens com `item_type` + `item_id` polimórfico, sem FK

* **A favor:** uma coluna só, como no rascunho do `overview.md`.
* **Contra:** não aceita FK, e o banco não impede apontar para um produto que não existe.
* **Motivo da rejeição:** Rejeitada no brainstorm. A tabela tem `product_id` e `service_id` anuláveis, com FK, e `item_type`. A coerência entre o tipo e a coluna preenchida é validada no Form Request e no service (P15).

### M: Derivar o funil só da etapa, sem `crm_pipeline_id` na oportunidade

* **A favor:** uma coluna a menos, e etapa e funil não podem divergir.
* **Contra:** as métricas por funil precisariam de um join a mais em toda consulta. A regra "trocar de funil" ficaria implícita.
* **Motivo da rejeição:** Rejeitada no brainstorm. A coerência entre etapa e funil é validada no service (P11). Com as FKs `restrict`, a etapa de uma oportunidade nunca some.

### N: Reutilizar `activity_logs` como histórico

* **A favor:** a tabela já existe.
* **Contra:** o `user_id` dela não é anulável (`database/migrations/tenant/2026_04_14_163955_create_activity_logs_table.php:16`), então não aceita ator de sistema. Também não tem gatilho nem cópia do motivo.
* **Motivo da rejeição:** Rejeitada no brainstorm. O histórico vai para uma tabela própria, `crm_deal_histories` (P21).

### O: `total_value` calculado na leitura, sem coluna

* **A favor:** nunca fica desatualizado.
* **Contra:** a lista, o quadro e as métricas somariam os itens em toda consulta. A soma da parte do orçamento, na `proposta-no-funil`, entraria em todas as consultas.
* **Motivo da rejeição:** Rejeitada pelo autor. O valor é gravado e recalculado por uma função única, na transação dos itens (P14).

### P: CRUD de funis, etapas e motivos na 003, junto com as telas de gestão

* **A favor:** a 002 encolhe em 14 rotas, 3 controllers e 7 Form Requests.
* **Contra:** a 003 cresce, com o backend de escrita dos catálogos somado às telas e às leituras que ela já terá.
* **Motivo da rejeição:** Rejeitada pelo autor para manter a 003 só com telas e leituras: o CRUD fica na 002, e as telas de gestão na 003 (P12). O custo, rotas sem tela até a 003, está em "Riscos".

### Q: Rotas de leitura (quadro, lista e detalhe) já na 002

* **A favor:** o contrato da 003 seria testado também pela rota, e não só pelo service.
* **Contra:** trocar o `TenantCrmController` para os dados reais mostraria uma tela que perde o que o usuário faz, porque as ações seguem locais. Manter o mock e criar rotas paralelas duplicaria as rotas até a 003.
* **Motivo da rejeição:** Rejeitada pelo autor. As rotas de leitura entram com a 003 (R1), e o `CrmDealQueryService` é testado direto.

### R: Tornar `contacts.cell_phone` anulável para o cadastro rápido

* **A favor:** o contato criado pelo CRM fica sem celular, em vez de repetir o telefone.
* **Contra:** muda o schema de uma tabela de outro módulo (Cadastros) por um campo de formulário. Os tipos TS que declaram `cell_phone: string` passariam a receber `null`, e o `down()` teria de reescrever dados para voltar ao NOT NULL.
* **Motivo da rejeição:** Rejeitada pelo autor na revisão r1. O rascunho previa tornar a coluna anulável; o plano passou a copiar o telefone para o celular, como o `ApplicantService` e o `SellerService` já fazem.

### S: Trava conferida na policy, com 403

* **A favor:** a rota recusa antes de abrir a transação, e a mesma regra aparece na policy junto com a posse.
* **Contra:**
  * O projeto não trata `AuthorizationException` no Inertia (`bootstrap/app.php`), então a mensagem "Esta oportunidade está travada" não chega à tela.
  * Um handler global mudaria a resposta de todas as policies do sistema, inclusive em telas existentes (P-13).
  * A mesma regra ("não pode editar") sairia por dois canais: 403 quando travada e `warning` quando ganha.
* **Motivo da rejeição:** Rejeitada pelo autor na revisão r2. A trava é conferida no service e nas Actions, como as outras recusas de estado (decisão 6, ajustada).

### T: Uma só permissão, `crm.all_deals.view`, para ver e alterar as oportunidades de todos

* **A favor:** uma permissão a menos, como a P7 original do brief.
* **Contra:** não há como dar a um cargo, como o Analista, a visão de todas as oportunidades sem o poder de alterá-las.
* **Motivo da rejeição:** Rejeitada pelo autor na revisão r1. Ver e alterar ficam separados (`crm.all_deals.edit`).

### U: Concorrência otimista nas edições

* **A favor:** uma edição não sobrescreve outra sem aviso: o formulário envia o `updated_at` lido, e o service recusa se a linha mudou.
* **Contra:** o contrato com a 003 ganha um campo em toda escrita, e a tela precisa tratar o conflito. Com o volume de "Premissa de volume" (em "Riscos"), o conflito deve ser raro.
* **Motivo da rejeição:** Rejeitada pelo autor. Vale a última gravação (ver "Riscos"); o status e a trava continuam conferidos com a linha bloqueada (P18).

### V: Documento mascarado na busca e e-mail opcional no cadastro rápido

* **A favor:** é a P13 original do brief, e o vendedor cadastra um contato sem e-mail.
* **Contra:**
  * O projeto já tem o `DocumentMaskHelper`; uma segunda máscara do mesmo dado divergiria dela.
  * A máscara do `DocumentMaskHelper` mostra 6 dígitos do CPF. Os 2 verificadores saem por cálculo, e sobram 1.000 candidatos, que a busca por documento exato confirma um a um (r3). Os 4 últimos dígitos do brief têm o mesmo problema, com cerca de 100 mil candidatos (dias, e não minutos, no limite de 30 por minuto).
  * E-mail vazio quebra os envios de e-mail ao contato em Documentações, porque a coluna é NOT NULL e os envios não conferem o endereço.
* **Motivo da rejeição:** Rejeitada pelo autor nas revisões r1 (e-mail) e r3 (máscara). A busca devolve só o nome, o nome fantasia e o tipo.

### W: Catálogos no modelo do `CatalogService` (soft delete e `restore`)

* **A favor:** é o padrão dos catálogos de Documentações (`app/Services/CatalogService.php`), e o brief o citava.
* **Contra:**
  * Uma etapa ou um funil com soft delete continuaria referenciado por oportunidades, abertas ou fechadas, e sumiria das leituras que usam o escopo padrão.
  * O `CatalogService` não tem transação, funil padrão (`is_default`) nem ordem com bloqueio, que o funil e as etapas exigem.
* **Motivo da rejeição:** Rejeitada pelo autor na revisão r3. Funis, etapas e motivos usam `is_active` e só são excluídos sem uso (P11, P22).

### X: O CRM exclui o contato órfão (`deleteIfOrphaned`) ao excluir a oportunidade

* **A favor:** um contato criado só para uma oportunidade não fica no cadastro depois dela.
* **Contra:**
  * O `deleteIfOrphaned()` faz soft delete: o CPF, o e-mail e o telefone continuam no banco, então não há ganho de P-08.
  * O `storeQuick` recusa um contato excluído, e o Cadastros não lista contato sem papel. A única saída é cadastrar a pessoa como cliente, fornecedor ou funcionário (o `ContactService::store` restaura o contato), o que dá a ela um papel que não tinha.
  * A troca de contato no `update` deixaria o contato anterior sem a mesma limpeza.
* **Motivo da rejeição:** Rejeitada pelo autor na revisão r3, revertendo a decisão da r2. O contato fica, e o CRM não o exclui.

## Requisitos não-funcionais

- **Segurança e privacidade.**
  - Toda rota tem `permission:` (P-07), e a `CrmDealPolicy` aplica a regra do dono.
  - A busca de contatos acha o documento só por igualdade exata e não devolve o documento, o telefone nem o e-mail. As buscas e o cadastro rápido têm limites `throttle:`. Os logs não levam payload nem `getMessage()` (P-08).
  - O isolamento entre tenants tem teste (J7, P-01).
- **Desempenho.**
  - O quadro carrega só as oportunidades abertas de um funil, sem itens nem atividades, com contagens por `withCount`.
  - A lista é paginada no servidor.
  - As métricas são cinco agregações por funil, com os índices (`crm_pipeline_id`, `status`) e (`user_id`, `status`). O desempenho não foi medido; a premissa de volume e o gatilho de revisão estão em "Riscos".
- **Implantação e reversão.**
  - Todas as migrations têm `down()`. O `down()` da `seed_crm_defaults` remove só os registros semeados e sem uso. Os `down()` de permissões removem as 13 permissões e, pela FK em cascata, as concessões feitas à mão.
  - Não há janela de deploy a coordenar (ver "Deploy").
  - Reverter as migrations de tenant apaga as tabelas do CRM com os dados de teste.

## Plano de implementação detalhado

A ordem abaixo é a de execução, em seis fases. Cada fase termina num ponto de checagem: os testes listados ali precisam passar antes da fase seguinte. Os comandos rodam via Sail (P-10), e os testes rodam por arquivo afetado (P-09). Nenhum arquivo em `resources/js/` muda (R1). `Pn` sem hífen é padrão do `concepts_brief.md` desta pasta; `P-nn` com hífen é princípio da constituição.

- **Migrations.** O nome usa a data de 2026-12-09 e uma sequência a partir de `100000`, depois das de `2026_12_04_*`. São 9 migrations de tenant (`100000` a `100008`) e 1 central.
- **Testes de tenant.** Usam `sharedTenant()` (o tenant compartilhado da suíte, `tests/Pest.php:69`) e `$tenant->run()`, e testam os services e as Actions diretamente, como o resto da suíte. O `sharedTenant()` abre uma transação na conexão do tenant (`TenantRegistry::beginShared`), desfeita no fim do teste.
- **Segundo tenant.** A J7 fica num arquivo próprio, sem `sharedTenant()` (item 44): criar um tenant com `createTenant()` (`tests/Pest.php:81`) troca e purga a conexão do tenant, e a transação do tenant compartilhado se perderia.
- **Módulos nos testes.** O tenant compartilhado não tem linhas em `tenant_modules`. Os testes que dependem de módulo inserem linhas ativas em `tenant_modules`, no banco central (`products` e `services` nos itens, `crm` nas permissões), como o `CrmPermissionsTest.php:65-72` e o `unificationInsertTenantModule` (`ServicesUnificationTest.php:73`).
- **Testes de rota e de Form Request.** Os testes de rota inspecionam as rotas registradas, como o `DocumentsRoutesTest`. Os Form Requests são testados por um helper local, `crmRequestErrors()`, no modelo do `RegistryProtocolRequestTest.php:22-41`: monta o request com `setContainer` e `setRedirector`, chama `validateResolved()` e devolve `$e->errors()`. O `formRequest()` de `tests/Pest.php` não serve para dados inválidos, porque não configura o redirector (`AccountBalanceServiceTest.php:101-116`).

### Fase 1: banco e modelo

#### 1. `database/migrations/tenant/2026_12_09_100000_create_crm_pipelines_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_pipelines` como em "Banco do tenant: estrutura", com `is_active`. `down()`: `dropIfExists`.
* **Por quê:** os funis (decisão 2).

#### 2. `database/migrations/tenant/2026_12_09_100001_create_crm_stages_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_stages`, com a FK `restrict` para `crm_pipelines`, `is_active`, `probability` e `color` sem padrão, e o índice simples (`crm_pipeline_id`, `order`). `down()`: `dropIfExists`.
* **Por quê:** as etapas e a regra P11.

#### 3. `database/migrations/tenant/2026_12_09_100002_create_crm_loss_reasons_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_loss_reasons`, com `code` único anulável. `down()`: `dropIfExists`.
* **Por quê:** o catálogo de motivos (decisão 4).

#### 4. `database/migrations/tenant/2026_12_09_100003_create_crm_deals_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_deals` com as colunas, as FKs `restrict` e os dois índices do Plano técnico. `down()`: `dropIfExists`.
* **Por quê:** as oportunidades, o status, a trava e o motivo (decisões 2, 3 e 6).

#### 5. `database/migrations/tenant/2026_12_09_100004_create_crm_deal_items_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_deal_items`, com FK `cascade` para `crm_deals`, `nullOnDelete` para `products` e `services`, e `quantity` `decimal(7,2)`. `down()`: `dropIfExists`.
* **Por quê:** os itens com cópia de nome e preço (P15).

#### 6. `database/migrations/tenant/2026_12_09_100005_create_crm_activities_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_activities` com soft delete. `down()`: `dropIfExists`.
* **Por quê:** as atividades (decisão 2).

#### 7. `database/migrations/tenant/2026_12_09_100006_create_crm_deal_histories_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_deal_histories`, só com `created_at` (`useCurrent`). `down()`: `dropIfExists`.
* **Por quê:** o histórico com ator de sistema (P21).

#### 8. `database/migrations/tenant/2026_12_09_100007_seed_crm_defaults.php` (criar)

* **Tipo:** migration de dados do tenant, só com query builder, idempotente (P-05, §3).
* **Mudança:**
  * `up()` cria o "Funil padrão" e as quatro etapas, se não houver funil com `code = default`. O funil só nasce com `is_default = true` se nenhum outro for o padrão.
  * Também insere os seis motivos que faltarem, por `code`.
  * `down()` apaga o funil `default` e as etapas dele só se nenhuma oportunidade apontar para eles, e apaga os motivos com `code` que nenhuma oportunidade usa.
* **Por quê:** os dados de referência (P20). Roda em todos os tenants.

#### 9. `app/Enums/CrmDealStatusEnum.php`, `CrmDealPriorityEnum.php`, `CrmDealItemTypeEnum.php`, `CrmActivityTypeEnum.php`, `CrmDealHistoryEventEnum.php`, `CrmHistorySourceEnum.php` e `CrmTransitionRefusalEnum.php` (criar)

* **Tipo:** enums `string`, com sufixo `Enum` (P-12).
* **Mudança:**
  * Os valores são os do Plano técnico.
  * `CrmDealPriorityEnum::label()` devolve Baixa, Média e Alta. `CrmActivityTypeEnum::label()` devolve Ligação, Reunião, E-mail, Tarefa e Anotação.
  * `CrmTransitionRefusalEnum::message(array $replace = []): string` devolve a mensagem em pt-BR de cada recusa:

    | Código | Mensagem |
    | --- | --- |
    | `locked` | Esta oportunidade está travada: :motivo. |
    | `not_open` | Só uma oportunidade em aberto pode ser alterada. |
    | `already_closed` | Esta oportunidade já foi encerrada. |
    | `not_won` | Só uma oportunidade ganha pode ser perdida pelo sistema. |
    | `reason_required` | Informe o motivo da perda. |
    | `system_reason` | Este motivo é reservado ao sistema. |
    | `inactive_reason` | Este motivo está desativado. |
    | `not_reopenable` | Esta oportunidade foi encerrada pelo cancelamento da proposta. Crie uma nova oportunidade. |
    | `not_closed` | Só uma oportunidade ganha ou perdida pode ser reaberta. |
    | `inactive_pipeline` | O funil desta oportunidade está desativado. Reative o funil antes de reabrir. |
    | `not_deletable` | Esta oportunidade não pode ser excluída. |

    O `not_deletable` não acontece na 002 (ver a matriz).

  * O enum guarda as recusas de estado e as três guardas da perda (`reason_required`, `system_reason`, `inactive_reason`), que pela rota já são barradas pelo request. As validações de entrada levam a mensagem no próprio service, como `ValidationException` no campo. Nos itens, a chave é `items.{i}.<campo>` no `store` e `<campo>` no `storeItem` e no `updateItem`:
    * `crm_stage_id`: "A etapa não pertence ao funil da oportunidade ou está desativada.";
    * `crm_pipeline_id`: "Este funil está desativado.";
    * `user_id`: "O dono escolhido precisa estar ativo e ter permissão para editar oportunidades.";
    * `item_type`: "Este tipo de item não está disponível no seu plano.";
    * `product_id`/`service_id`: "Este produto ou serviço está inativo ou foi excluído.";
    * `name`: "Informe o nome do item." (item livre);
    * `unit_price`: "O preço deste item passa do limite de R$ 1.000.000,00." (item de catálogo com `sell_value` acima do teto);
    * `discount`: "O desconto não pode ser maior que o valor do item.".
  * O `CrmDealHistoryEventEnum` tem `created`, `stage_changed`, `pipeline_changed`, `won`, `lost`, `reopened`, `owner_changed`, `locked` e `deleted`.
* **Por quê:** os estados e as recusas com código fixo (P10).

#### 10. `app/Models/CrmPipeline.php`, `CrmStage.php`, `CrmLossReason.php`, `CrmDeal.php`, `CrmDealItem.php`, `CrmActivity.php` e `CrmDealHistory.php` (criar)

* **Tipo:** models Eloquent, com casts em `casts()`. Todos usam `HasFactory`, menos o `CrmDealHistory`, que não tem factory (o histórico só nasce pelo `CrmDealHistoryService` e pelo seeder do item 42).
* **Mudança:**
  * Cada `belongsTo` declara a FK: `owner()` e `author()` → `user_id`, `pipeline()` → `crm_pipeline_id`, `stage()` → `crm_stage_id`, `lossReason()` → `crm_loss_reason_id`, `deal()` → `crm_deal_id`.
  * `CrmPipeline`: `stages()` ordenado por `order`, `deals()`, `scopeActive()`.
  * `CrmStage`: `pipeline()`, `deals()`, `scopeActive()`.
  * `CrmLossReason`: `scopeSelectable()` (ativo e não de sistema).
  * `CrmDeal`, com `SoftDeletes`:
    * relações `owner()`, `contact()`, `pipeline()`, `stage()`, `lossReason()`, `items()`, `activities()` e `histories()`;
    * casts para os enums e as datas;
    * `scopeVisibleTo(User)`, no molde do `Proposal.php:120-151`, e `isVisibleTo(User)`, com a mesma regra conferida em memória (sem consulta e sem cache), ambos conferindo as permissões com `$user->checkPermissionTo(...)` (devolve `false` quando a permissão não existe no tenant); `isOpen()`, `isLocked()`, `hasQuote()` (devolve `false`, com PHPDoc dizendo que a `proposta-no-funil` passa a consultar o orçamento) e `isDeletable()` (`! isLocked()`, com o mesmo PHPDoc).
  * `CrmDealItem`: casts `quantity` decimal:2, enum de tipo; `deal()`, `product()`, `service()`.
  * `CrmActivity`, com `SoftDeletes`: `deal()`, `author()`.
  * `CrmDealHistory`: `const UPDATED_AT = null`; `deal()`, `user()`.
* **Por quê:** as sete tabelas de "Banco do tenant: estrutura" precisam de models para os services, as Actions e as factories.

#### 11. `app/Models/Product.php` e `app/Models/ProductCategory.php` (alterar)

* **Mudança:**
  * `Product`: acrescenta `HasFactory`, `scopeAvailable()` e `isAvailable()`, com a mesma regra e o mesmo PHPDoc do `Service` (`app/Models/Service.php:51-68`): disponível é ativo (`status`) e não excluído.
  * `ProductCategory`: acrescenta `HasFactory`.
* **Por quê:** o item de produto precisa da regra de disponibilidade (P15), e os testes precisam das factories.

#### 12. `app/Models/User.php` (alterar)

* **Mudança:** acrescenta `scopeEligibleCrmOwners(Builder $query): Builder`, que filtra `status` ativo, sem soft delete e com `crm.deals.edit`, pelo cargo ou como permissão direta. A permissão é consultada por `whereHas('roles.permissions', …)` e `orWhereHas('permissions', …)` com o nome, agrupados num `where(function …)` para o `or` não anular os filtros de `status` e de soft delete, sem `User::permission()`, que lança `PermissionDoesNotExist` quando a permissão não existe no tenant. O PHPDoc diz que é a única definição de dono válido do CRM.
* **Por quê:** o `store`, o `transfer` e a busca de donos usam a mesma regra (decisão 13).

#### 13. `app/Models/Contact.php` (alterar)

* **Mudança:** acrescenta `crmDeals(): HasMany`. No `hasRemainingRoles()`, acrescenta `->orWhereHas('crmDeals')`, que já ignora as oportunidades com soft delete.
* **Por quê:** um contato com oportunidade viva não é apagado pelo `deleteIfOrphaned()` (decisão 10, P17).

#### 14. `database/factories/CrmPipelineFactory.php`, `CrmStageFactory.php`, `CrmLossReasonFactory.php`, `CrmDealFactory.php`, `CrmDealItemFactory.php` e `CrmActivityFactory.php` (criar)

* **Tipo:** factories.
* **Mudança:**
  * O `CrmDealFactory` cria a oportunidade aberta no funil `code = default`, na primeira etapa ativa dele, com dono e contato de factory. O estado `inPipeline(CrmPipeline)` usa outro funil e a primeira etapa ativa dele.
  * Estados: `won()`, `lost()` (com um motivo do `CrmLossReasonFactory`, que não é de sistema) e `locked()`.
  * O `CrmStageFactory` gera `order` sequencial no funil, `color` `#64748b` e `probability` 50.
  * O `CrmDealItemFactory` tem os estados `custom()`, `product()` e `service()`.
* **Por quê:** os testes precisam criar cada entidade com dados válidos.

#### 15. `database/factories/ProductFactory.php` e `database/factories/ProductCategoryFactory.php` (criar)

* **Tipo:** factories, no modelo do `ServiceFactory` e do `ServiceCategoryFactory`.
* **Mudança:**
  * O `ProductFactory` preenche as colunas obrigatórias de `products` (migration `2026_05_11_130945_create_products_table.php`): `product_category_id` (pelo `ProductCategoryFactory`), `name`, `sku` e `barcode` (únicos juntos, com `fake()->unique()`), `cost_value` e `sell_value` em centavos, `unit_of_measure` (`'un'`) e `status` true. Estado `inactive()`.
  * O `ProductCategoryFactory` preenche `name` e `status` true.
* **Por quê:** o estado `CrmDealItemFactory::product()`, o caso de `product_id` nulo após `forceDelete` (item 17) e o caso "produto indisponível recusado ao adicionar" (item 32) dependem deles.

#### 16. `tests/Feature/MoneyColumnsTest.php` (alterar)

* **Mudança:** acrescenta ao dataset `['crm_deals', 'total_value']`, `['crm_deal_items', 'unit_price']`, `['crm_deal_items', 'discount']` e `['crm_deal_items', 'total_price']`.
* **Por quê:** P-04.

#### 17. `tests/Feature/CrmSchemaTest.php` (criar)

* **Casos:**
  * as 7 tabelas existem, e `crm_pipelines` e `crm_stages` têm `is_active`;
  * a FK de `crm_deals.crm_stage_id` é `restrict` (apagar uma etapa com oportunidade lança `QueryException`);
  * `crm_deal_items.product_id` vira nulo quando o produto é excluído com `forceDelete`;
  * rodar `seed_crm_defaults` duas vezes deixa 1 funil `default`, 4 etapas e 6 motivos;
  * com outro funil já padrão, o funil novo nasce com `is_default = false`. Setup: no tenant compartilhado, apagar o funil `default` e as etapas dele, marcar outro funil como padrão e rodar a migration de novo (`require` + `->up()`). O cenário simula a reexecução depois de um rollback parcial;
  * `Contact::hasRemainingRoles()` é `true` com uma oportunidade não excluída e `false` depois do soft delete dela;
  * `User::eligibleCrmOwners()` deixa de fora o usuário inativo, o excluído e o sem `crm.deals.edit`; inclui quem tem a permissão só como direta; num tenant sem a permissão `crm.deals.edit`, devolve lista vazia, sem exceção. Setup: os casos positivos criam a permissão com `Permission::findOrCreate('crm.deals.edit', 'web')` e a concedem ao cargo ou direto; o usuário "sem a permissão" não tem cargo; o caso do tenant sem a permissão apaga a `crm.deals.edit` e chama `forgetCachedPermissions()`. Assim, o teste passa igual antes e depois da Fase 2.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmSchemaTest.php tests/Feature/MoneyColumnsTest.php tests/Feature/ClientServiceTest.php tests/Feature/EmployeeServiceTest.php tests/Feature/SupplierServiceTest.php`. Os três últimos cobrem o `deleteIfOrphaned`, que depende do `hasRemainingRoles` alterado no item 13 (`ClientService`, `EmployeeService` e `SupplierService` o chamam).

### Fase 2: permissões e padrões de cargo

#### 18. `database/migrations/central/2026_12_09_100000_seed_crm_write_permissions.php` (criar)

* **Tipo:** migration central, query builder, idempotente por `name` (P-05).
* **Mudança:**
  * `up()` lê o `id` do módulo `crm` pelo slug (se não existir, sai) e insere as 13 permissões com os rótulos do Plano técnico que ainda não existem (`module_id`, `name`, `display_name`, `created_at`, `updated_at`), no modelo da `2026_10_28_100002_seed_crm_module_and_permissions.php:71-90`.
  * `down()` apaga essas 13.
* **Por quê:** o catálogo central (P6).

#### 19. `app/Services/TenantPermissionService.php` (alterar)

* **Mudança:**
  * Acrescenta `private function crmRoleDefaults(): array`, com `@return array<string, array<int, string>>` no PHPDoc, que devolve a tabela "Padrões por cargo" por rótulo de cargo (Gestor, Vendedor, Analista).
  * Acrescenta `applyCrmRoleDefaults(): void`. Ele exige contexto de tenant inicializado, declarado no PHPDoc. Para cada cargo da tabela que existe e não tem nenhuma permissão começando por `crm.`, concede a interseção com as permissões que existem no tenant (assim o plano limita) e limpa o cache do Spatie no fim.
  * O `applyRoleDefaults()` passa a chamar `applyCrmRoleDefaults()` no fim, sem mesclar listas.
* **Por quê:** R2 e o afastamento da §9.

#### 20. `database/migrations/tenant/2026_12_09_100008_sync_crm_write_permissions.php` (criar)

* **Tipo:** migration de dados do tenant, pelo `TenantPermissionService` (P-05, R2).
* **Mudança:**
  * `up()`: se `tenancy()->initialized` for falso, sai. Depois chama `apply(forTenant(tenant()))` e `applyCrmRoleDefaults()`.
  * `down()`: apaga as 13 permissões com `DB::table('permissions')->whereIn('name', […])->delete()` (as ligações em `role_has_permissions` saem pela FK em cascata) e chama `forgetCachedPermissions()`. O `delete()` segue o `up()` da `2026_12_04_100002_sync_services_permissions_and_remove_billable.php` (linha 38). Sem o model do Spatie (V6, P-05).
* **Por quê:** levar as permissões e os padrões aos tenants que já existem (J6).

#### 21. `tests/Feature/CrmPermissionsTest.php` (alterar)

* **Testes existentes que mudam:**
  * "o catálogo central tem o módulo CRM core com as permissões de menu" passa a esperar as 15 `crm.*` no módulo, por causa da migration central (item 18);
  * "o tenant provisionado com o plano completo recebe as permissões do CRM" passa a esperar as 15 `crm.*` no tenant, por causa do `apply()` que o `tests/Support/TenantRegistry.php:62-65` roda no tenant compartilhado;
  * "sem a permissão o usuário não passa pelo middleware do CRM" troca o Gestor (`RolesEnum::MANAGER`) pelo Financeiro (`RolesEnum::FINANCIAL`), que não tem padrão do CRM: com o item 19, o `applyRoleDefaults()` do `TenantRegistry` dá `crm.*` ao Gestor.
* **Teste existente que não muda:** "a migration do tenant atribui as permissões do CRM ao Administrador quando o plano tem o módulo" continua esperando o Analista **sem** `crm.deals.view`. Ele apaga as `crm.*` (e com elas as ligações com os cargos) e roda só a migration antiga (`2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php`, pelo `runCrmTenantMigration()`), que dá as permissões só ao Administrador.
* **Casos novos.** Os de tenant, menos o "sem o módulo CRM", inserem antes a linha ativa do módulo `crm` em `tenant_modules`, como o `CrmPermissionsTest.php:65-72`. Todos os de tenant apagam antes as `crm.*` do tenant (`Permission::where('name', 'like', 'crm.%')->delete()` e `forgetCachedPermissions()`, como o `CrmPermissionsTest.php:61-64`). A migration é chamada por `require` + `->up()`, como o `runCrmTenantMigration()` (`CrmPermissionsTest.php:19-25`):
  * a migration central é idempotente. Ela roda dentro de `tenancy()->central(fn () => …)`, como o `ServicesUnificationTest.php:36`, porque com o `sharedTenant()` ativo a conexão padrão é a do tenant;
  * a de tenant dá as 15 ao Administrador e ao Gestor, e as 6 da tabela ao Vendedor e ao Analista;
  * um Vendedor que já tinha `crm.deals.view` não recebe nada a mais (setup: depois da limpeza, `Permission::findOrCreate('crm.deals.view', 'web')`, concedida ao cargo Vendedor, e `forgetCachedPermissions()`);
  * um tenant sem o módulo CRM não recebe nenhuma `crm.*`;
  * rodar a migration duas vezes não duplica nada.
* **Por quê:** J6. A §11 proíbe apagar teste sem aprovação; os testes listados acima são reescritos, não apagados.

#### 22. `tests/Feature/TenantPermissionServiceTest.php` (alterar)

* **Teste existente que muda:** o teste "provisioning grants the default permissions of the operational roles" (começa na linha 85) passa a esperar, para o Analista, as `documents.*` mais as 6 do CRM.
* **Casos novos:** o `applyRoleDefaults()` no provisionamento dá ao Gestor e ao Vendedor os padrões do CRM; o `applyCrmRoleDefaults()` não mexe num cargo que já tem alguma `crm.*`.
* **Por quê:** R2.

**Outros testes com esses cargos:** `ProposalPolicyTest`, `ProposalServiceTest`, `RedirectProposalRestrictedUsersTest`, `ReportZipBuilderTest` e `ServicesUnificationTest` usam `RolesEnum::MANAGER`, `SELLER` ou `ANALYST`, mas não dependem de `crm.*`, e não mudam.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmPermissionsTest.php tests/Feature/TenantPermissionServiceTest.php`.

### Fase 3: domínio

#### 23. `app/Exceptions/CrmDealTransitionException.php` e `app/Exceptions/CrmCatalogRefusalException.php` (criar)

* **Tipo:** exceções de domínio.
* **Mudança:**
  * `CrmDealTransitionException` recebe um `CrmTransitionRefusalEnum` e substituições opcionais (`array $replace`, por exemplo `['motivo' => $deal->locked_reason]`), guarda o código em `public readonly CrmTransitionRefusalEnum $refusal` e usa `message()` como mensagem.
  * `CrmCatalogRefusalException` recebe a mensagem em pt-BR. O nome é geral porque a exceção cobre todas as recusas de catálogo, e não só o "em uso"; o tratamento no controller é o mesmo (flash `warning`). As recusas de catálogo:

    | Método | Recusa | Exceção | Mensagem |
    | --- | --- | --- | --- |
    | `delete` (funil) | funil padrão | `CrmCatalogRefusalException` | O funil padrão não pode ser excluído nem desativado. |
    | `delete` (funil) | funil com oportunidade | `CrmCatalogRefusalException` | Este funil tem oportunidades: desative-o em vez de excluir. |
    | `togglePipelineActive` | funil padrão | `CrmCatalogRefusalException` | O funil padrão não pode ser excluído nem desativado. |
    | `togglePipelineActive` | funil com oportunidade aberta | `CrmCatalogRefusalException` | Este funil tem oportunidades em aberto: mova-as antes de desativá-lo. |
    | `setDefault` | funil inativo | `CrmCatalogRefusalException` | Um funil desativado não pode ser o padrão. |
    | `deleteStage` | etapa com oportunidade | `CrmCatalogRefusalException` | Esta etapa tem oportunidades: desative-a em vez de excluir. |
    | `deleteStage` e `toggleStageActive` | última etapa ativa | `CrmCatalogRefusalException` | O funil precisa ter ao menos uma etapa ativa. |
    | `toggleStageActive` | etapa com oportunidade aberta | `CrmCatalogRefusalException` | Esta etapa tem oportunidades em aberto: mova-as antes de desativá-la. |
    | `reorderStages` | lista diferente das etapas do funil | `ValidationException` em `stage_ids` | Informe todas as etapas do funil, sem repetir. |
    | `CrmLossReasonService::delete` | motivo usado | `CrmCatalogRefusalException` | Este motivo já foi usado: desative-o em vez de excluir. |
    | `CrmLossReasonService` (`update`, `toggleActive`, `delete`) | motivo de sistema | `CrmCatalogRefusalException` | Motivos de sistema não podem ser alterados. |

* **Por quê:** as recusas de estado com código fixo (P10) seguem o formato de exceção de domínio das convenções §5.3 e §7.

#### 24. `app/Support/MoneyHelper.php` (alterar)

* **Mudança:** acrescenta `public static function lineGross(string $quantity, int $unitPriceCents): int`, como os outros métodos do `MoneyHelper`, e o PHPDoc da classe passa a dizer "contas e formatação de valores em centavos".
  * Recebe a quantidade como string decimal com até duas casas. O service a normaliza antes, com `number_format((float) $quantity, 2, '.', '')`, que é exato para valores com até duas casas: o request entrega número, e o cast `decimal:2` entrega string.
  * Separa a parte inteira e a decimal pelo ponto, completa a decimal com zeros até duas casas e monta os centésimos inteiros (`"1.5"` → 150, `"2"` → 200), sem float.
  * Devolve `intdiv(centésimos × $unitPriceCents + 50, 100)`: meio para cima.
  * O PHPDoc declara os limites que garantem que o resultado cabe em `int`: quantidade até 99.999,99 e preço até 100.000.000 centavos (produto abaixo de 10^15, longe do `PHP_INT_MAX`).
* **Por quê:** P-04. O `round(quantity × unit_price)` em float erra centavos (`0.29 × 50` daria 14). A mesma conta serve ao service e ao seeder.

#### 25. `app/Services/CrmDealHistoryService.php` (criar)

* **Mudança:** `record(CrmDeal $deal, CrmDealHistoryEventEnum $event, ?User $actor, ?string $from = null, ?string $to = null, ?CrmLossReason $reason = null, ?Model $trigger = null): CrmDealHistory`.
  * O `source` é `system` quando `$actor` é nulo.
  * Grava `trigger_type = $trigger?->getMorphClass()` e `trigger_id = $trigger?->getKey()`.
  * Os valores seguem o formato da tabela "Histórico (P21)".
  * O PHPDoc declara que o método exige contexto de tenant inicializado e transação aberta (P-01).
  * Na troca de funil, quem chama grava `pipeline_changed` e `stage_changed`, nessa ordem.
* **Por quê:** o histórico (P21).

#### 26. `app/Services/CrmPipelineService.php` (criar)

* **Mudança:** métodos com `Tenant $tenant` no fim e `run` + `transaction` (§5.1 e §5.2):
  * `store(array $data, Tenant $tenant): CrmPipeline`: cria o funil com as etapas de `$data['stages']` (nome, cor e probabilidade, todos obrigatórios), com ao menos uma, em `order` de 1 a N;
  * `update(int $id, array $data, Tenant $tenant): CrmPipeline`: só o nome;
  * `delete(int $id, Tenant $tenant): void`: recusa nesta ordem: funil padrão, funil com oportunidade (contando com `withTrashed()`). Apaga as etapas do funil antes do funil, porque a FK é `restrict`;
  * `setDefault(int $id, Tenant $tenant): CrmPipeline`: desmarca os outros com `lockForUpdate` nos funis; recusa um funil inativo;
  * `togglePipelineActive(int $id, Tenant $tenant): CrmPipeline`: liga e desliga; recusa desativar o padrão e um funil com oportunidade aberta;
  * `storeStage(int $pipelineId, array $data, Tenant $tenant): CrmStage`: entra com `order = max + 1`, calculado com as etapas do funil bloqueadas;
  * `updateStage(int $id, array $data, Tenant $tenant): CrmStage`: nome, probabilidade e cor;
  * `deleteStage(int $id, Tenant $tenant): void`: recusa a etapa com oportunidade (contando com `withTrashed()`) e a última etapa ativa do funil;
  * `toggleStageActive(int $id, Tenant $tenant): CrmStage`: liga e desliga; recusa desativar a última etapa ativa do funil e uma etapa com oportunidade aberta;
  * `reorderStages(int $pipelineId, array $stageIds, Tenant $tenant): void`: exige exatamente as etapas do funil e regrava `order` de 1 a N com as etapas bloqueadas, como o bloqueio do `StageService::moveTo`.
  * As recusas, as exceções e as mensagens estão na tabela do item 23.
* **Por quê:** o CRUD de funis e etapas (P11, P12).

#### 27. `app/Services/CrmLossReasonService.php` (criar)

* **Mudança:** `store(array $data, Tenant $tenant): CrmLossReason`, `update(int $id, array $data, Tenant $tenant): CrmLossReason`, `toggleActive(int $id, Tenant $tenant): CrmLossReason` e `delete(int $id, Tenant $tenant): void`, com as regras da P22. O `delete` conta o uso com `withTrashed()`. As recusas e as mensagens estão na tabela do item 23.
* **Por quê:** o catálogo de motivos (decisão 4).

#### 28. `app/Services/CrmDealService.php` (criar)

* **Mudança:** métodos com `Tenant $tenant` no fim e `run` + `transaction` (§5.1 e §5.2), salvo `recalculateTotal` e `lock`, que rodam dentro da transação de quem chama:
  * `findById(int $id, Tenant $tenant): CrmDeal`: carrega a oportunidade (sem as excluídas) para o controller autorizar; `firstOrFail`, que vira 404.
  * `store(array $data, User $actor, Tenant $tenant): CrmDeal`:
    * o dono é `$actor`, salvo se `$data['user_id']` for informado e o ator tiver `crm.deal_owners.edit` (`checkPermissionTo`). Nesse caso, o dono escolhido precisa estar em `User::eligibleCrmOwners()`; senão, `ValidationException` em `user_id`;
    * o funil precisa estar ativo (senão, erro em `crm_pipeline_id`). A etapa é a informada ou a primeira ativa do funil. Uma etapa de outro funil ou inativa gera `ValidationException` em `crm_stage_id`;
    * grava os itens opcionais de `$data['items']`, com as mesmas checagens do `storeItem` (uma rotina privada só), e as chaves de erro `items.{i}.<campo>`;
    * chama `recalculateTotal` e grava o histórico `created`.
  * `update(int $id, array $data, User $actor, Tenant $tenant): CrmDeal`: só `title`, `priority`, `expected_close_date` e `contact_id`, só em `open` e sem trava.
  * `delete(int $id, User $actor, Tenant $tenant): void`: recusa `locked` numa travada e `not_deletable` se `! isDeletable()`; grava `deleted` no histórico e faz soft delete. O contato não muda (Alternativa X).
  * `moveToStage(int $id, int $stageId, User $actor, Tenant $tenant): CrmDeal`: só `open` e sem trava, com etapa ativa do mesmo funil; grava `stage_changed`. Mover para a mesma etapa não faz nada, depois das checagens de status e de trava.
  * `changePipeline(int $id, int $pipelineId, User $actor, Tenant $tenant): CrmDeal`: não recebe etapa. O funil novo precisa estar ativo; a oportunidade vai para a primeira etapa ativa dele. Grava `pipeline_changed` e `stage_changed`. Trocar para o mesmo funil não faz nada, depois das checagens de status e de trava.
  * `transfer(int $id, int $newOwnerId, User $actor, Tenant $tenant): CrmDeal`: vale em qualquer status, com ou sem trava. O novo dono precisa estar em `User::eligibleCrmOwners()`; senão, `ValidationException` em `user_id`. Transferir para o dono atual não faz nada. Grava `owner_changed`.
  * `storeItem(int $dealId, array $data, User $actor, Tenant $tenant): CrmDealItem`, `updateItem(int $dealId, int $itemId, array $data, User $actor, Tenant $tenant): CrmDealItem` e `deleteItem(int $dealId, int $itemId, User $actor, Tenant $tenant): void`:
    * só `open` e sem trava;
    * depois das checagens de status e de trava, o `updateItem` e o `deleteItem` carregam o item por `$deal->items()->whereKey($itemId)->firstOrFail()`, com o `$deal` já relido com `lockForUpdate`. Um item de outra oportunidade dá `ModelNotFoundException` (404);
    * no `store` (itens embutidos) e no `storeItem`, conferem o tipo contra os módulos ativos com `$tenant->hasModule(['products', 'services'])` (`app/Models/Tenant.php:84`, que o `HandleInertiaRequests` já usa). O método devolve um mapa `['products' => bool, 'services' => bool]`, e o service lê a chave do tipo do item;
    * no `store` e no `storeItem`, carregam o produto ou o serviço com `withTrashed()->find()` e conferem com `isAvailable()` (`Service::isAvailable()` e o novo `Product::isAvailable()`); um registro nulo ou indisponível gera `ValidationException` no campo;
    * no `store` e no `storeItem`, sem `unit_price`, um item de catálogo usa o `sell_value` atual e copia o nome; um `sell_value` acima de 100.000.000 centavos é recusado com `ValidationException` em `unit_price` (item 9); um item livre exige `name` e `unit_price`;
    * o `updateItem` e o `deleteItem` não conferem o módulo nem recarregam o produto ou o serviço: o item mantém a cópia de nome e de preço (ver "Valor da oportunidade"), mesmo com o produto indisponível, com `product_id` nulo ou com o módulo do tipo desligado;
    * o `updateItem` é parcial: muda só `quantity`, `unit_price`, `discount` e, no item livre, `name`. O tipo e o produto ou serviço não mudam, e o `name` enviado para um item de catálogo é ignorado;
    * normalizam `quantity` como no item 24, antes da conta e da gravação, e conferem o desconto contra `MoneyHelper::lineGross`, com os valores finais da linha (os enviados mais os gravados);
    * cada recusa de entrada é `ValidationException` no campo (item 9);
    * chamam `recalculateTotal`.
  * `recalculateTotal(CrmDeal $deal): void`: a regra de "Valor da oportunidade", com `MoneyHelper::lineGross`; o PHPDoc declara que exige contexto de tenant inicializado e transação aberta.
  * `lock(CrmDeal $deal, string $reason, ?Model $trigger): void`: o PHPDoc declara que exige contexto de tenant inicializado e transação aberta (P-01), que o `$deal` chega relido com `lockForUpdate` e que o método não confere o status (quem chama decide; o único chamador previsto é a `proposta-no-funil`, numa `won`). Primeiro, um `$reason` com mais de 255 caracteres lança `InvalidArgumentException` (erro de programação de quem chama, declarado no PHPDoc); depois, uma oportunidade já travada é recusada com `locked`. Grava `locked`. Não há `unlock`.
  * Toda escrita relê a oportunidade com `lockForUpdate()` e confere o status e a trava na ordem de "Onde cada regra fica" (P18).
* **Por quê:** as regras da matriz e de "Valor da oportunidade" ficam num só service, que a rota e a `proposta-no-funil` chamam.

#### 29. `app/Services/CrmActivityService.php` (criar)

* **Mudança:** métodos com `Tenant $tenant` no fim e `run` + `transaction`:
  * `findById(int $id, Tenant $tenant): CrmActivity`: carrega a atividade com a oportunidade, para o controller autorizar. Usa `whereHas('deal')`: a atividade de uma oportunidade excluída dá `ModelNotFoundException` (404);
  * `store(int $dealId, array $data, User $actor, Tenant $tenant): CrmActivity`: vale em qualquer status, com ou sem trava; o autor é `$actor`;
  * `update(int $id, array $data, User $actor, Tenant $tenant): CrmActivity`: inclui `completed` (true grava `completed_at = now()`, false o limpa);
  * `delete(int $id, User $actor, Tenant $tenant): void`: faz soft delete.
  * Quem pode editar ou excluir é decidido na policy (`updateActivity`, `deleteActivity`), não aqui.
* **Por quê:** as atividades (decisão 2).

#### 30. `app/Actions/Crm/WinCrmDealAction.php`, `app/Actions/Crm/LoseCrmDealAction.php` e `app/Actions/Crm/ReopenCrmDealAction.php` (criar)

* **Tipo:** Actions, no modelo do `ConvertQuoteToProposalAction`. A pasta `app/Actions/Crm/` é uma subpasta de `app/Actions/`, que já existe.
* **Assinaturas:**
  * `WinCrmDealAction::handle(int $dealId, User $actor, Tenant $tenant): CrmDeal`;
  * `LoseCrmDealAction::handle(int $dealId, ?int $lossReasonId, ?string $note, User $actor, Tenant $tenant): CrmDeal`;
  * `LoseCrmDealAction::handleBySystem(int $dealId, string $systemCode, Model $trigger, Tenant $tenant): CrmDeal`;
  * `ReopenCrmDealAction::handle(int $dealId, User $actor, Tenant $tenant): CrmDeal`.
* **Regras:** as da matriz, de "Onde cada regra fica" e de "Actions e services", sem repeti-las aqui. Os pontos que só o plano define:
  * `LoseCrmDealAction::handle` mantém as três guardas do motivo para quem a chama fora da rota;
  * `LoseCrmDealAction::handleBySystem` busca o motivo pelo `code`; um código inexistente no tenant ou que não é `is_system` lança `InvalidArgumentException`;
  * `ReopenCrmDealAction` guarda `from_value` no formato de "Histórico" e, com a etapa inativa, leva à primeira etapa ativa do funil (`stage_changed` depois de `reopened`);
  * as datas de `won`, `lost` e `reopened` no histórico são gravadas com `->utc()->toIso8601ZuluString()` (ex.: `2026-12-09T14:30:00Z`);
  * as três gravam o histórico pelo `CrmDealHistoryService`.
* **Por quê:** decisão 7, R4 e o contrato com a integração.

#### 31. `app/Policies/CrmDealPolicy.php` (criar)

* **Mudança:** descoberta pelo nome do model. As abilities seguem a coluna "Quem" da matriz, e toda permissão é conferida com `checkPermissionTo()`, como o `ProposalPolicy.php:20-35`:
  * Nenhuma ability olha o status nem a trava (decisão 6, ajustada na r2).
  * `view(User, CrmDeal)`: `$deal->isVisibleTo($user)` (o dono, ou quem tem `crm.all_deals.view` ou `crm.all_deals.edit`).
  * `update(User, CrmDeal)`: o dono, ou quem tem `crm.all_deals.edit`.
  * `updateActivity(User, CrmDeal, CrmActivity)` e `deleteActivity(User, CrmDeal, CrmActivity)`: `view` na oportunidade, e o autor ou quem tem `crm.all_deals.edit`. Recebem a oportunidade como primeiro registro, como o `ProposalPolicy::downloadDocument(User, Proposal, ProposalDocument)` (`app/Policies/ProposalPolicy.php:72`), porque o Gate escolhe a policy pela classe do primeiro registro.
  * Não há abilities próprias para excluir, reabrir, incluir atividade e transferir: as rotas usam `update` ou `view`, e a permissão da rota completa a regra (ver a matriz).
* **Por quê:** a visibilidade (decisão 12) e a separação entre ver e alterar (`crm.all_deals.edit`).

#### 32. `tests/Feature/CrmDealServiceTest.php` (criar)

* **Casos:**
  * J1 (criação, primeira etapa, cópia do item, total);
  * arredondamento: `quantity = 1.5` e `unit_price = 333` dão `total_price` 500; `quantity = 0.29` e `unit_price = 50` dão 15;
  * desconto maior que o bruto recusado com erro em `discount` no `storeItem` e em `items.0.discount` no `store`; no `updateItem`, a conta usa os valores finais (só `quantity` enviada, com o `unit_price` gravado);
  * `updateItem` parcial: muda só os campos enviados; `name` é ignorado num item de catálogo e recusado vazio num item livre;
  * mover para etapa de outro funil ou inativa recusado com erro em `crm_stage_id`;
  * trocar de funil leva à primeira etapa ativa, trocar para funil inativo é recusado, e trocar para o mesmo funil não faz nada;
  * mover para a mesma etapa e transferir para o dono atual não fazem nada e não gravam histórico; mover para a mesma etapa numa oportunidade ganha recusa `not_open`;
  * editar a oportunidade, movê-la de etapa, ou incluir, alterar ou excluir um item numa oportunidade ganha (`not_open`) ou travada (`locked`) é recusado pelo service;
  * `updateItem` e `deleteItem` recalculam o `total_value`;
  * `updateItem` e `deleteItem` com o `itemId` de outra oportunidade lançam `ModelNotFoundException`, e o item continua intacto;
  * produto indisponível recusado no `storeItem`; o `updateItem` e o `deleteItem` funcionam num item cujo produto ficou indisponível ou tem `product_id` nulo, e num item de serviço com o módulo `services` desligado;
  * item de serviço recusado sem o módulo `services`;
  * criar com `user_id` de outro dono: aceito com `crm.deal_owners.edit`, ignorado sem ela, recusado para dono inativo;
  * a transferência para um usuário sem `crm.deals.edit` ou inativo é recusada, e para um Vendedor ativo é aceita, inclusive numa travada;
  * `lock` grava o histórico com o gatilho, e `lock` numa travada é recusado com `locked`. O gatilho é uma proposta criada por `createProposal($this->tenant)`, e o teste confere `trigger_type = (new Proposal)->getMorphClass()` e `trigger_id = $proposal->id`;
  * excluir travada recusado com `locked`, e excluir aberta grava `deleted`;
  * excluir a única oportunidade de um contato sem papel mantém o contato;
  * um serviço com `sell_value` acima de 100.000.000 centavos, sem `unit_price`, é recusado em `unit_price`.

#### 33. `tests/Feature/CrmDealStatusActionsTest.php` (criar)

* **Casos:**
  * J2, J3 e J4;
  * a segunda chamada de Ganho lança `already_closed` e grava só um `won` no histórico;
  * perder sem motivo (`reason_required`), com motivo de sistema (`system_reason`) ou com motivo desativado (`inactive_reason`) é recusado pela Action;
  * `handleBySystem` numa ganha travada perde e mantém a trava, com `source = system`; o `won_at` fica nulo, e a oportunidade sai do `won_this_month`. Nos casos de `handleBySystem`, o gatilho é uma proposta criada por `createProposal($this->tenant)`, e o histórico traz `trigger_type = (new Proposal)->getMorphClass()` e `trigger_id = $proposal->id`;
  * `handleBySystem` com código inexistente ou que não é de sistema lança `InvalidArgumentException`;
  * `handleBySystem` chamado de novo com `proposal_deleted` não muda nada e não lança exceção;
  * `handleBySystem` numa `open` recusa `not_won`;
  * reabrir uma perdida pelo sistema e travada é recusado com `not_reopenable`;
  * reabrir zera `won_at` e guarda `won|<ISO-8601>` em `from_value`;
  * reabrir com a etapa desativada leva à primeira etapa ativa e grava `stage_changed`; reabrir com o funil desativado recusa `inactive_pipeline`;
  * a Action chamada de dentro de `$tenant->run` e `DB::transaction` externos funciona, e o rollback externo desfaz o Ganho. Isso mostra que ela funciona dentro do `run` e da transação de quem a chama, como a `proposta-no-funil` vai fazer.

#### 34. `tests/Feature/CrmPipelineServiceTest.php` (criar)

* **Casos:**
  * as recusas de exclusão do item 26, na ordem dele: funil padrão e funil com oportunidade; etapa com oportunidade e última etapa ativa (inclusive a única ativa num funil com etapas inativas);
  * uma oportunidade excluída (soft delete) também impede excluir o funil e a etapa: a recusa é `CrmCatalogRefusalException`, e não `QueryException`;
  * `togglePipelineActive` recusa o padrão e o funil com oportunidade aberta; `toggleStageActive` recusa a última etapa ativa e a etapa com oportunidade aberta;
  * `setDefault` deixa um só padrão e recusa um funil inativo;
  * `storeStage` entra com `order = max + 1`;
  * `reorderStages` com lista incompleta é recusado, e com lista completa regrava 1 a N.

#### 35. `tests/Feature/CrmLossReasonServiceTest.php` (criar)

* **Casos:** motivos de sistema não podem ser editados, desativados nem excluídos; motivo usado, inclusive por oportunidade excluída, só desativa; `toggleActive` liga e desliga; motivo desativado sai do `scopeSelectable`.

#### 36. `tests/Feature/CrmActivityServiceTest.php` (criar)

* **Casos:** `store` em oportunidade aberta, ganha, perdida e travada; `update` com `completed = true` grava `completed_at`, e com `false` o limpa; `delete` faz soft delete; `findById` da atividade de uma oportunidade excluída lança `ModelNotFoundException`.

#### 37. `tests/Feature/CrmDealPolicyTest.php` (criar)

* **Casos:**
  * J5 na policy: dono, outro vendedor, Gestor;
  * `crm.all_deals.view` sem `crm.all_deals.edit`: `view` permitido, `update` negado; `crm.all_deals.edit` sem `view`: `view` permitido;
  * a policy não olha a trava: `update` numa travada é permitido ao dono (o service recusa);
  * J9 pela `Gate`: `Gate::forUser($user)->allows('updateActivity', [$deal, $activity])` é verdadeiro para o autor e para quem tem `crm.all_deals.edit`, e falso para um terceiro que vê a oportunidade por `crm.all_deals.view`, sem `crm.all_deals.edit` e que não é o autor. O teste passa pela `Gate`, e não só pelo método, para provar que a policy é encontrada.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmDealServiceTest.php tests/Feature/CrmDealStatusActionsTest.php tests/Feature/CrmPipelineServiceTest.php tests/Feature/CrmLossReasonServiceTest.php tests/Feature/CrmActivityServiceTest.php tests/Feature/CrmDealPolicyTest.php`.

### Fase 4: leitura, buscas e contato rápido

#### 38. `app/Services/CrmDealQueryService.php` (criar)

* **Mudança:** métodos com `Tenant $tenant` no fim, dentro de `$tenant->run`, sem transação (só leitura):
  * `board(User $user, ?int $pipelineId, Tenant $tenant): array`;
  * `list(User $user, array $filters, Tenant $tenant): array`;
  * `detail(User $user, int $dealId, Tenant $tenant): array`;
  * `metrics(User $user, int $pipelineId, Tenant $tenant): array`.

  Os formatos são os de "Contrato com a 003" e de "Métricas":
  * todos aplicam `visibleTo`, e o `detail` de uma oportunidade fora da visibilidade dá `ModelNotFoundException` (`firstOrFail`);
  * com `pipeline_id` informado, o `board()` e o `metrics()` carregam o funil com `CrmPipeline::active()->findOrFail($pipelineId)`; sem ele, o `board()` usa o funil padrão. A `list()` usa `CrmPipeline::findOrFail` no filtro, e as chaves `stages` e `metrics` da resposta vêm do funil padrão quando o filtrado está inativo;
  * `pipelines` e `stages` trazem só os funis e as etapas ativos;
  * a `list` sem `pipeline_id` usa o funil padrão para `stages` e `metrics`, traz em `deals` as oportunidades de todos os funis, filtra `status = open` quando o filtro não vem e pagina com `paginate(25)->withQueryString()`;
  * as contagens usam `withCount(['items', 'activities'])`; o dono, o autor das atividades e o ator do histórico (todos com `withTrashed()`) e o contato vêm com `with` de colunas; no histórico, `user_name` é nulo só quando `source = system`;
  * o `detail` não chama a policy.
* **Por quê:** o contrato da 003 (R1).

#### 39. `app/Services/CrmLookupService.php` (criar)

* **Mudança:** métodos com `Tenant $tenant` no fim, dentro de `$tenant->run`, com os limites e as ordens da tabela de "Buscas (P13)":
  * `contacts(string $q, Tenant $tenant): array`: remove de `q` os `.`, `-`, `/` e espaços; se o resto tem só dígitos (`ctype_digit`), 11 ou 14 deles, procura por `cpf_cnpj = q` (igualdade, nunca `LIKE`). Senão, procura só em `name_corporatereason` e `fantasy_name`. Devolve `id`, `name` (de `name_corporatereason`), `fantasy_name` e `type`, sem o documento (nem mascarado), telefone ou e-mail; até 20, por `name_corporatereason`;
  * `catalogItems(CrmDealItemTypeEnum $type, string $q, Tenant $tenant): array`: procura por `name LIKE %q%`, só entre os disponíveis (`Product::available()`/`Service::available()`), até 20, por `name`; com o módulo do tipo inativo, devolve lista vazia;
  * `owners(Tenant $tenant): array`: `id` e `name` de `User::eligibleCrmOwners()` (item 12), todos, por `name`.
* **Por quê:** os dados de apoio do Vendedor (P13), sem devolver o documento (P-08).

#### 40. `app/Providers/AppServiceProvider.php` (alterar)

* **Mudança:** no `configureTenantRateLimiters()`, acrescenta dois limitadores, com a mesma chave do `documents-lookup` (`$byTenantUser`: host e usuário):
  * `RateLimiter::for('crm-lookup', …)`, de 30 por minuto, para as três buscas;
  * `RateLimiter::for('crm-quick-contact', …)`, de 10 por minuto, para o cadastro rápido.
* **Por quê:** a busca exata confirma se um CPF/CNPJ existe, e o cadastro rápido grava dados pessoais (P-08). O limite de 30 por minuto, por host e usuário, restringe essa confirmação, como em Documentações. O limite separado de 10 por minuto impede que o autocomplete consuma a cota do cadastro rápido.

#### 41. `app/Services/ContactService.php` (alterar)

* **Mudança:** acrescenta `storeQuick(array $data, Tenant $tenant): array{contact: Contact, created: bool}`, com a regra de "Cadastro rápido de contato":
  * roda dentro de `$tenant->run` → `DB::transaction`;
  * procura o contato ativo pelo `getContactByCpfCnpj` (`app/Services/ContactService.php:84-91`). Se acha, devolve-o sem alterar, com `created = false`;
  * se não há contato ativo, mas há um excluído com o documento (`$this->findTrashedByDocument()`, `ContactService.php:113-118`, privado na mesma classe), lança `ValidationException` em `cpf_cnpj` com a mensagem de "Cadastro rápido de contato". Não chama o `restoreByDocument`;
  * senão, cria o contato sem endereço e sem papel, com `created = true`. Grava o nome em `name_corporatereason` e o documento só com dígitos (o mutator do `Contact`, regra RN-CAD-01, garante isso);
  * grava `cell_phone = cell_phone ?? phone`. O `ApplicantService.php:56-63` grava sempre o telefone no celular; o `storeQuick` só o faz quando o celular não vem;
  * o PHPDoc diz que o método é o ponto de reuso da `proposta-no-funil` e que é a terceira variação de "buscar ou criar por documento", depois do `ApplicantService` e do `SellerService`;
  * não muda `store` nem `update`.
* **Por quê:** P13. O e-mail é obrigatório porque quatro pontos enviam e-mail ao contato em Documentações: o `ProposalService`, o `ProposalCostItemService`, o `ProposalTimelineService` e o `AlertOverdueProposalStagesCommand`. Como o cadastro rápido exige e-mail, nenhum contato criado por ele chega a esses envios sem endereço.

#### 42. `database/seeders/CrmDealSeeder.php` (criar)

* **Tipo:** seeder de desenvolvimento (P-05, exceção).
* **Mudança:**
  * Grava direto nos models, sem os services: calcula o `total_price` de cada item com `MoneyHelper::lineGross` e o `total_value` como a soma, e grava o histórico `created`. Os valores estão em centavos.
  * Pode rodar de novo:
    * os usuários são criados com `firstOrCreate` por `email`;
    * os contatos são procurados por `cpf_cnpj` com `withTrashed()`: um excluído é restaurado, e um que falta é criado;
    * as oportunidades são criadas com `firstOrCreate` por `title`, e os itens e as atividades só quando a oportunidade acabou de ser criada (`wasRecentlyCreated`).
  * **Usuários** (cargo Vendedor, `RolesEnum::SELLER`, `status` ativo, senha `password`): Carlos Eduardo (`carlos.eduardo@crm.test`) e Mariana Silva (`mariana.silva@crm.test`).
  * **Contatos** (todos PJ, com CNPJ fictício fixo no seeder, e-mail `contato@<nome>.test`, e o telefone do mock em `phone` e em `cell_phone`): os cinco da tabela abaixo.
  * Cria as oportunidades do mock (`TenantCrmController`) no "Funil padrão", com itens livres que somam o `total_value` do mock e o `expected_close_date` do mock. A prioridade do mock (`alta`, `media`, `baixa`) vira `high`, `medium` e `low`. As atividades têm o dono da oportunidade como autor.

    | # | Título | Contato | Dono | Etapa | Status | Prioridade | Itens livres (`unit_price` em centavos × quantidade) |
    | --- | --- | --- | --- | --- | --- | --- | --- |
    | 1 | Implantação de ERP + Licenças Telhamar | Telhamar Construtora Ltda | Carlos Eduardo | Negociação | `open` | `high` | Consultoria de Implantação e Treinamento, 5000000 × 1; Licença Anual Sistema PNET Enterprise, 3500000 × 1 |
    | 2 | Contrato Anual de Suporte TI & Infra | Logística Express S.A. | Mariana Silva | Orçamento enviado | `open` | `medium` | Suporte Técnico Nivel 3 (SLA 2h), 350000 × 12 |
    | 3 | Fornecimento de Licenças adicionais (50 usuários) | Soluções Agrícolas Vale Verde | Carlos Eduardo | Negociação | `won` (`won_at` = agora) | `high` | Pacote 50 Usuários PNET SaaS, 6000000 × 1 |
    | 4 | Consultoria de Segurança e LGPD | Farmácia Central Distribuição | Mariana Silva | Qualificação | `open` | `low` | Consultoria de Segurança e LGPD, 2800000 × 1 |
    | 5 | Atualização de Servidores e Backup em Nuvem | Auto Peças Global Sp | Carlos Eduardo | Prospecção | `open` | `medium` | Atualização de Servidores e Backup em Nuvem, 7000000 × 1 |

  * Os nomes dos itens são copiados do mock, inclusive "Nivel" sem acento.
  * A etapa "Proposta Enviada" do mock vira "Orçamento enviado", e a "Fechado / Ganho" vira `status = won` na etapa Negociação (decisão 3).
  * As atividades do mock (oportunidades 1, 2 e 3) são copiadas com o tipo e a descrição do mock.
  * Roda com `vendor/bin/sail artisan tenants:run db:seed --option="class=CrmDealSeeder"`, como o `TenantUserSeeder` no `composer.json:86`, e depende da `seed_crm_defaults`.
* **Por quê:** decisão 1 (as oportunidades do mock viram seeder).

#### 43. `tests/Feature/CrmDealQueryServiceTest.php` (criar)

* **Casos:**
  * as chaves de cada item de `deals` no `board` e na `list` contêm todas as do tipo `CrmDeal` de `resources/js/types/crm/Deal.ts`, exceto `items` e `activities` (P3), mais `priority_label`, `user_is_active`, `is_locked`, `locked_reason`, `items_count` e `activities_count`. A lista de chaves esperadas fica escrita no próprio teste;
  * as chaves de `items` e de `activities` no `detail` são comparadas com os tipos TS. As diferenças aceitas ficam listadas no teste: o `item_id` do TS vira `product_id` e `service_id`, e as atividades ganham `type_label`, `due_date`, `completed_at` e `user_id`;
  * as chaves de `histories` no `detail` são as de "Contrato com a 003";
  * o quadro traz só as abertas do funil, em ordem de `created_at` decrescente, e só funis e etapas ativos;
  * sem `pipeline_id`, o `board` usa o padrão;
  * o `board` e o `metrics` com um funil desativado ou inexistente lançam `ModelNotFoundException`; a `list` com o `pipeline_id` de um funil desativado e `status = won` (e depois `status = lost`) traz as fechadas dele, com `stages` e `metrics` do padrão; sem `status`, vale o padrão `open`, e `deals` vem vazio;
  * a lista sem filtro nenhum traz `stages` e `metrics` do funil padrão, as abertas de todos os funis, e pagina 25 com a query string mantida (o teste troca o request do container por `Request::create('/?status=open&q=x')` antes da chamada e confere que `$deals->url(2)` traz os parâmetros);
  * a lista filtra por status, funil, dono, motivo e busca;
  * uma oportunidade fechada numa etapa desativada traz o `stage_name` dela na `list` e no `detail`;
  * o dono excluído aparece com `user_name` e `user_is_active = false`;
  * uma atividade e um evento de histórico de um usuário excluído trazem o `user_name` dele no `detail`;
  * métricas (as datas fixadas com `travelTo`):
    * J5 (só as do dono);
    * uma oportunidade ganha às 23h30 do último dia do mês em São Paulo (02h30 UTC do dia seguinte) conta no mês de São Paulo, e não no mês UTC;
    * conversão com perda de sistema excluída;
    * `conversion_rate` como percentual (`34.8`) e nulo sem fechamentos;
    * um fechamento há 89 dias conta na `conversion_rate`, e um há 91 dias não conta;
    * uma perdida excluída sai da `conversion_rate`, e uma ganha excluída sai do `won_this_month`;
    * uma ganha que foi perdida pelo sistema não conta em `won_this_month`.
  * O isolamento entre tenants (J7) fica no item 44.

#### 44. `tests/Feature/CrmTenantIsolationTest.php` (criar)

* **Casos:** sem `sharedTenant()`, porque o `TenantRegistry::beginShared()` abre uma transação na conexão do tenant, e criar outro tenant dentro dela quebra o isolamento do teste:
  * cria T1 e T2 com `createTenant()` (`tests/Pest.php:81`), que rodam as migrations de tenant, inclusive as do CRM;
  * em cada tenant, cria um usuário sem cargo e grava uma oportunidade dele, com títulos diferentes; T2 ganha uma segunda oportunidade, e o último caso usa o ID dela; as leituras e a Action rodam com esse usuário (os tenants do `createTenant()` têm os cargos criados pelas migrations, mas nenhuma permissão, porque não têm linhas em `tenant_modules` e o `SeedTenantDatabaseJob` não roda sem payload, `SeedTenantDatabaseJob.php:45-49`);
  * esse usuário, sem nenhuma permissão `crm.*`, vê só as próprias, sem exceção;
  * `board`, `list`, `detail` e `metrics` em T1 trazem só o título e os valores de T1;
  * a busca de contatos em T1 não acha o contato de T2;
  * um ID que existe só em T2 lança `ModelNotFoundException` em T1, no `detail` e na `WinCrmDealAction`, e a oportunidade de T2 continua `open` (J7).

#### 45. `tests/Feature/CrmLookupServiceTest.php` (criar)

* **Casos:**
  * a busca de contatos acha por nome e por nome fantasia e não devolve documento (nem mascarado), telefone nem e-mail;
  * o documento completo (com ou sem máscara) acha o contato; um trecho de dígitos (ex.: `456789`) não acha nada;
  * a busca de itens não traz indisponíveis nem itens de módulo inativo;
  * a de donos traz só quem tem `crm.deals.edit` (pelo cargo ou direta), e deixa de fora os usuários inativos e os excluídos;
  * `storeQuick` devolve o existente sem alterar, com `created = false`;
  * `storeQuick` recusa o documento de um contato excluído com `ValidationException` em `cpf_cnpj`, sem restaurá-lo;
  * `storeQuick` cria o novo sem endereço, com `created = true` e `cell_phone` igual ao telefone quando o celular não é informado;
  * o contato criado não tem papel e não é apagado pelo `deleteIfOrphaned()` do Cadastros enquanto tiver oportunidade.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmDealQueryServiceTest.php tests/Feature/CrmTenantIsolationTest.php tests/Feature/CrmLookupServiceTest.php`.

### Fase 5: HTTP

#### 46. `app/Http/Requests/StoreCrmDealRequest.php`, `UpdateCrmDealRequest.php`, `MoveCrmDealStageRequest.php`, `ChangeCrmDealPipelineRequest.php`, `LoseCrmDealRequest.php`, `TransferCrmDealRequest.php`, `StoreCrmDealItemRequest.php`, `UpdateCrmDealItemRequest.php`, `StoreCrmActivityRequest.php`, `UpdateCrmActivityRequest.php`, `StoreCrmPipelineRequest.php`, `UpdateCrmPipelineRequest.php`, `StoreCrmStageRequest.php`, `UpdateCrmStageRequest.php`, `ReorderCrmStagesRequest.php`, `StoreCrmLossReasonRequest.php`, `UpdateCrmLossReasonRequest.php`, `StoreCrmQuickContactRequest.php`, `CrmContactLookupRequest.php` e `CrmCatalogItemLookupRequest.php` (criar)

* **Tipo:** Form Requests, com `rules()` e `messages()` em pt-BR (P-11, §6).
* **Regras de item.** Ficam num só lugar: `StoreCrmDealItemRequest::itemRules(string $prefix): array`, estático. O `StoreCrmDealItemRequest` usa o prefixo vazio, e o `StoreCrmDealRequest` usa `items.*.`. As regras:
  * `item_type` obrigatório, com `Rule::enum(CrmDealItemTypeEnum::class)`;
  * `product_id` obrigatório e existente em `products` se o tipo for `product`, e proibido nos outros tipos;
  * `service_id` obrigatório e existente em `services` se o tipo for `service`, e proibido nos outros tipos;
  * `name` obrigatório no item livre (`custom`), até 150 caracteres; nos itens de catálogo, o service ignora o valor e copia o nome do produto ou serviço;
  * `quantity` obrigatório, numérico entre 0,01 e 99.999,99, com até duas casas (`decimal(7,2)`);
  * `unit_price` inteiro de 0 a 100.000.000 (`max:100000000`), obrigatório no item livre e opcional nos itens de catálogo (sem ele, o service usa o `sell_value`);
  * `discount` inteiro de 0 a 100.000.000, opcional (padrão 0).
  * O desconto maior que o bruto da linha é conferido só no service, com os valores finais (o `unit_price` pode vir do catálogo, que o request não lê). Não há `after()`.

  | Request | Regras |
  | --- | --- |
  | `StoreCrmDealRequest` | `title` obrigatório, até 150 caracteres; `contact_id` obrigatório e existente em `contacts` sem soft delete; `crm_pipeline_id` obrigatório e existente; `crm_stage_id` opcional e existente; `priority` obrigatório, com `Rule::enum`; `expected_close_date` data opcional; `user_id` opcional e existente (o service confere o dono válido); `items` array opcional, com `itemRules('items.*.')` |
  | `UpdateCrmDealRequest` | `title`, `contact_id`, `priority` e `expected_close_date` com as regras do store; não recebe funil, etapa, dono nem itens |
  | `MoveCrmDealStageRequest` | `crm_stage_id` obrigatório e existente |
  | `ChangeCrmDealPipelineRequest` | `crm_pipeline_id` obrigatório e existente. Não recebe etapa: a oportunidade vai para a primeira etapa ativa do funil novo (P7) |
  | `LoseCrmDealRequest` | `crm_loss_reason_id` obrigatório, com `Rule::exists('crm_loss_reasons', 'id')->where('is_system', false)->where('is_active', true)`; mensagens "Informe o motivo da perda." (falta) e "Este motivo não pode ser usado." (inexistente, de sistema ou desativado); `lost_note` até 500 caracteres, anulável |
  | `TransferCrmDealRequest` | `user_id` obrigatório e existente |
  | `StoreCrmDealItemRequest` | `itemRules('')` |
  | `UpdateCrmDealItemRequest` | `quantity`, `unit_price`, `discount` e `name` com `sometimes` e os limites das regras de item: só os campos enviados mudam; não muda o tipo nem o produto ou serviço |
  | `StoreCrmActivityRequest` | `type` obrigatório, com `Rule::enum(CrmActivityTypeEnum::class)`; `description` obrigatória, até 5000 caracteres; `due_date` data e hora opcional |
  | `UpdateCrmActivityRequest` | as regras do store, mais `completed` booleano opcional |
  | `StoreCrmPipelineRequest` | `name` obrigatório, até 100 caracteres, único em `crm_pipelines`; `stages` array obrigatório com `min:1` (mensagem "Informe ao menos uma etapa."); `stages.*.name`, `stages.*.color` e `stages.*.probability` com as regras do `StoreCrmStageRequest` |
  | `UpdateCrmPipelineRequest` | `name` como no store, ignorando o próprio ID |
  | `StoreCrmStageRequest` | `name` obrigatório, até 100 caracteres; `color` obrigatória, no formato `#rrggbb`; `probability` obrigatória, inteiro de 0 a 100 |
  | `UpdateCrmStageRequest` | `name`, `color` e `probability` com as regras do store |
  | `ReorderCrmStagesRequest` | `stage_ids` array obrigatório de inteiros distintos e existentes em `crm_stages` (o service confere que são todas as etapas do funil) |
  | `StoreCrmLossReasonRequest` | `name` obrigatório, até 100 caracteres, único em `crm_loss_reasons` |
  | `UpdateCrmLossReasonRequest` | `name` como no store, ignorando o próprio ID |
  | `StoreCrmQuickContactRequest` | `prepareForValidation()` tira a máscara de `cpf_cnpj`, como o `StoreContactRequest`; `name` obrigatório, até 255 caracteres; `type` obrigatório, com `Rule::enum(PersonTypeEnum::class)` (`PF` ou `PJ`); `cpf_cnpj` obrigatório, com `CpfRule` quando `type = PF` e `CnpjRule` quando `type = PJ`; `email` obrigatório, formato de e-mail, até 255 caracteres; `phone` obrigatório, até 20 caracteres; `cell_phone` opcional, até 20 caracteres |
  | `CrmContactLookupRequest` | `q` obrigatório, de 3 a 100 caracteres |
  | `CrmCatalogItemLookupRequest` | `type` obrigatório, só `product` ou `service`; `q` obrigatório, de 3 a 100 caracteres |

  O funil das etapas vem do `{id}` da rota, não do corpo. As rotas sem corpo não têm request (lista no item 47).

* **Por quê:** a validação na entrada (§6). As regras de item ficam num só método para o `store` com itens e o `storeItem` não divergirem.

#### 47. `app/Http/Controllers/TenantCrmDealController.php`, `TenantCrmDealStageController.php`, `TenantCrmDealStatusController.php`, `TenantTransferCrmDealController.php`, `TenantCrmDealItemController.php`, `TenantCrmActivityController.php`, `TenantCrmPipelineController.php`, `TenantCrmStageController.php`, `TenantCrmLossReasonController.php`, `TenantStoreCrmQuickContactController.php` e `TenantCrmLookupController.php` (criar)

* **Tipo:** controllers finos, com os services e as Actions por injeção (§5.3). Os de uma ação só seguem o nome `Tenant<Verbo><Recurso>Controller` e usam `__invoke` (§4a).
* **Controllers, métodos e mensagens de sucesso:**

  | Controller | Método | Rota | Mensagem de sucesso |
  | --- | --- | --- | --- |
  | `TenantCrmDealController` | `store` | `tenant.crm.deals.store` | Oportunidade criada com sucesso! |
  | | `update` | `tenant.crm.deals.update` | Oportunidade atualizada com sucesso! |
  | | `destroy` | `tenant.crm.deals.destroy` | Oportunidade excluída com sucesso! |
  | `TenantCrmDealStageController` | `stage` | `tenant.crm.deals.stage` | Etapa alterada com sucesso! |
  | | `pipeline` | `tenant.crm.deals.pipeline` | Funil alterado com sucesso! |
  | `TenantCrmDealStatusController` | `win` | `tenant.crm.deals.win` | Oportunidade marcada como ganha! |
  | | `lose` | `tenant.crm.deals.lose` | Oportunidade marcada como perdida! |
  | | `reopen` | `tenant.crm.deals.reopen` | Oportunidade reaberta! |
  | `TenantTransferCrmDealController` | `__invoke` | `tenant.crm.deals.owner` | Dono da oportunidade alterado com sucesso! |
  | `TenantCrmDealItemController` | `store` | `tenant.crm.deals.items.store` | Item adicionado com sucesso! |
  | | `update` | `tenant.crm.deals.items.update` | Item atualizado com sucesso! |
  | | `destroy` | `tenant.crm.deals.items.destroy` | Item removido com sucesso! |
  | `TenantCrmActivityController` | `store` | `tenant.crm.deals.activities.store` | Atividade registrada com sucesso! |
  | | `update` | `tenant.crm.activities.update` | Atividade atualizada com sucesso! |
  | | `destroy` | `tenant.crm.activities.destroy` | Atividade excluída com sucesso! |
  | `TenantCrmPipelineController` | `store` | `tenant.crm.pipelines.store` | Funil criado com sucesso! |
  | | `update` | `tenant.crm.pipelines.update` | Funil atualizado com sucesso! |
  | | `destroy` | `tenant.crm.pipelines.destroy` | Funil excluído com sucesso! |
  | | `setDefault` | `tenant.crm.pipelines.default` | Funil padrão alterado com sucesso! |
  | | `toggleActive` | `tenant.crm.pipelines.toggle-active` | Funil ativado com sucesso! / Funil desativado com sucesso! |
  | `TenantCrmStageController` | `store` | `tenant.crm.pipelines.stages.store` | Etapa criada com sucesso! |
  | | `reorder` | `tenant.crm.pipelines.stages.reorder` | Ordem das etapas atualizada com sucesso! |
  | | `update` | `tenant.crm.stages.update` | Etapa atualizada com sucesso! |
  | | `toggleActive` | `tenant.crm.stages.toggle-active` | Etapa ativada com sucesso! / Etapa desativada com sucesso! |
  | | `destroy` | `tenant.crm.stages.destroy` | Etapa excluída com sucesso! |
  | `TenantCrmLossReasonController` | `store` | `tenant.crm.loss-reasons.store` | Motivo criado com sucesso! |
  | | `update` | `tenant.crm.loss-reasons.update` | Motivo atualizado com sucesso! |
  | | `toggleActive` | `tenant.crm.loss-reasons.toggle-active` | Motivo ativado com sucesso! / Motivo desativado com sucesso! |
  | | `destroy` | `tenant.crm.loss-reasons.destroy` | Motivo excluído com sucesso! |
  | `TenantStoreCrmQuickContactController` | `__invoke` | `tenant.crm.contacts.store` | — (JSON) |
  | `TenantCrmLookupController` | `contacts` | `tenant.crm.lookups.contacts` | — (JSON) |
  | | `catalogItems` | `tenant.crm.lookups.catalog-items` | — (JSON) |
  | | `owners` | `tenant.crm.lookups.owners` | — (JSON) |

  Nos `toggleActive`, a mensagem segue o estado novo.

* **Mudança:**
  * **Assinaturas.** Cada método recebe o Form Request da operação (item 46), ou `Illuminate\Http\Request` nas rotas sem request (`win`, `reopen`, `destroy`, `setDefault`, `toggleActive` e `owners`), seguido dos IDs da rota como `int` (`int $id`, `int $itemId`). Devolve `RedirectResponse`, ou `JsonResponse` no cadastro rápido e nas buscas.
  * **Autorização.** Nas rotas em que `{id}` é uma oportunidade (inclusive as de item e `activities.store`), o método obtém o registro por `CrmDealService::findById` e chama `Gate::authorize` com a ability da coluna "Ability" da tabela de rotas. Nas rotas de atividade existente, obtém a atividade por `CrmActivityService::findById` e chama `Gate::authorize('<ability>', [$activity->deal, $activity])`, como o `TenantProposalDocumentController`. A autorização fica **antes** do `try`, para a `AuthorizationException` não cair no `catch` genérico.
  * Depois chama o service ou a Action, com `tenant()` e `$request->user()`, dentro do `try`.
  * **Sucesso:** devolve `redirect()->back()->with('success', '<mensagem da tabela>')`.
  * **Ordem dos `catch`:**
    1. `ValidationException` e `ModelNotFoundException`: relançadas, para o Laravel devolver os erros por campo ou o 404;
    2. `CrmDealTransitionException` e `CrmCatalogRefusalException`: `back()->with('warning', $e->getMessage())`, como pede a §7 para recusa de regra de negócio;
    3. `Throwable`: `Log::error('Erro ao <ação> no CRM', [...])` e `back()->with('error', '<mensagem em pt-BR>')`. O contexto traz `'tenant' => tenant()->getTenantKey()`, `'id' => $id` só quando a rota tem um ID, `'exception' => $th::class` e, numa `QueryException`, `'sqlstate' => $th->getCode()` (P-08; sem V8 e V9).
  * O `TenantStoreCrmQuickContactController` chama o `ContactService::storeQuick` e devolve `response()->json(['contact' => [...]], $created ? 201 : 200)`, com as chaves `id`, `name` e `type`. A `ValidationException` (inclusive a do contato excluído) vira o 422 padrão do Laravel. Uma falha inesperada devolve status 500 com `{message: '<mensagem em pt-BR>'}`, depois do mesmo `Log::error`.
  * O `TenantCrmLookupController` devolve `response()->json(['contacts' => [...]])`, `response()->json(['items' => [...]])` e `response()->json(['owners' => [...]])`, com as chaves de "Buscas (P13)". A `ValidationException` é relançada (422 padrão do Laravel). Uma falha inesperada faz o mesmo `Log::error` da ordem dos `catch` (sem `getMessage()`; a V8 do `TenantApplicantLookupController:29` não é copiada) e devolve status 500 com `{message: '<mensagem em pt-BR>'}`.
* **Por quê:** as rotas de escrita e de busca (P-07), com as recusas tratadas no formato da §7.

#### 48. `routes/tenant.php` (alterar)

* **Mudança:**
  * Acrescenta as 33 rotas novas da tabela "Rotas e permissões", no grupo das rotas atuais do CRM, com os `use` dos controllers novos.
  * As três buscas ganham também `->middleware('throttle:crm-lookup')`, e o `tenant.crm.contacts.store` ganha `->middleware('throttle:crm-quick-contact')`.
  * As buscas de itens e de contatos usam `permission:crm.deals.create|crm.deals.edit`.
  * As rotas com ID restringem os parâmetros a números (`->whereNumber('id')`; nas de item, também `->whereNumber('itemId')`), para que um ID não numérico dê 404, e não `TypeError`.
  * Troca o comentário "CRM (Prototipo Visual)" por "CRM: as telas seguem no mock até a 003-crm-funil-telas".
  * As duas rotas atuais não mudam.
* **Por quê:** P-07, R1, e o limite das buscas e do cadastro rápido (P-08).

#### 49. `tests/Feature/CrmRoutesTest.php` (criar)

* **Casos:** no modelo do `DocumentsRoutesTest`:
  * toda rota `tenant.crm.*` tem `Authenticate` e um só middleware `permission:`, cujo valor lista só permissões `crm.*`; as buscas de itens e de contatos levam duas, separadas por `|` (item 48);
  * toda rota `tenant.crm.*` com `{id}` ou `{itemId}` restringe o parâmetro a dígitos (`$route->wheres['id'] === '[0-9]+'`, e o mesmo para `itemId`);
  * as escritas (POST, PUT, PATCH, DELETE) não usam `.view`;
  * a tabela de rotas e permissões do Plano técnico bate, nome a nome, com o que está registrado, inclusive a coluna "Middleware extra" (o teste guarda a lista);
  * as três buscas têm `throttle:crm-lookup`, e o `tenant.crm.contacts.store` tem `throttle:crm-quick-contact`;
  * toda rota `tenant.crm.*` tem o `RedirectProposalRestrictedUsersMiddleware`;
  * a chave dos dois limitadores separa tenants: o mesmo ID de usuário em dois hosts gera chaves diferentes, como no `DocumentsRoutesTest.php:55-67`.

#### 50. `tests/Feature/CrmHttpTest.php` (criar)

* **Mecânica:** o controller é chamado direto, como no `AuthTenantLoginRedirectTest.php:19-30` (o projeto não usa testes HTTP pelo domínio):
  * um helper local, `crmControllerRequest(string $class, array $data, User $user, ?int $routeId = null)`, monta o request com `setContainer`, `setRedirector`, `setUserResolver(fn () => $user)` e `setLaravelSession(app('session.store'))` e, quando há ID, com o `setRouteResolver`, e chama `validateResolved()`. Antes de chamar o controller, o helper autentica o usuário com `test()->actingAs($user)`: o `Gate` lê o usuário do guard, e não o do request. O `setUserResolver` continua, porque alimenta o `$request->user()` que o controller passa ao service. O `formRequest()` de `tests/Pest.php` não serve, porque não configura o redirector nem o usuário;
  * nas rotas sem request (lista no item 47), o helper usa `Request::create(...)`, com os mesmos resolvers;
  * o flash é conferido com `session('success')` e `session('warning')`;
  * a recusa da policy é conferida com `expect(fn () => …)->toThrow(AuthorizationException::class)`.
* **Casos de controller:**
  * um Vendedor cria uma oportunidade e recebe o redirect com o flash `success`;
  * a oportunidade de outro dono lança `AuthorizationException`;
  * editar uma oportunidade travada pelo próprio dono passa pela policy, e o service recusa: flash `warning` com a mensagem `locked`;
  * J9: o autor de uma atividade, que não é o dono da oportunidade mas a vê por `crm.all_deals.view`, edita a atividade; um terceiro que vê a oportunidade por `crm.all_deals.view`, sem `crm.all_deals.edit` e que não é o autor, recebe `AuthorizationException`;
  * `contacts.store` responde 201 com `{contact: {id, name, type}}` ao criar, e 200 com as mesmas chaves para um documento já cadastrado;
  * a busca de contatos responde `{contacts: [...]}`, sem documento, telefone nem e-mail.
* **Casos de Form Request**, com o `crmRequestErrors()`:
  * o `LoseCrmDealRequest` sem `crm_loss_reason_id` dá erro de validação nesse campo, com "Informe o motivo da perda."; com um motivo de sistema ou desativado, "Este motivo não pode ser usado.";
  * o `StoreCrmDealItemRequest` recusa item de produto sem `product_id`, ou item livre com `product_id`;
  * o `StoreCrmQuickContactRequest` recusa um CPF com dígito verificador errado;
  * o `StoreCrmPipelineRequest` recusa um funil sem etapas, com "Informe ao menos uma etapa.".
* **Por quê:** cobre a ligação entre a policy e o tratamento das exceções no controller, que os testes de service não cobrem. O `permission:` das rotas é coberto pelo `CrmRoutesTest`.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmRoutesTest.php tests/Feature/CrmHttpTest.php`, e o comando de rotas sem permissão da §8, que não pode listar nenhuma `tenant.crm.*`:

```bash
vendor/bin/sail php -r 'foreach (json_decode(shell_exec("php artisan route:list --json"), true) as $r) { $m = implode(" ", $r["middleware"] ?? []); if (str_starts_with($r["name"] ?? "", "tenant.") && str_contains($m, "Authenticate") && ! str_contains($m, "PermissionMiddleware")) echo $r["name"], PHP_EOL; }'
```

### Fase 6: fechamento

#### 51. `specs/violacoes-conhecidas.md` (sem mudança prevista)

* **Mudança:** nenhuma. A feature não corrige nem cria violação. Se a revisão encontrar uma, ela entra aqui no mesmo commit (D-02, exceção a).

#### 52. `docs/modulos/crm/overview.md` (alterar, na conclusão)

* **Mudança:** reescrito para o estado real, por pedido do autor (P23):
  * modelo de dados, estados, matriz de ações, permissões e padrões de cargo;
  * o que ainda é mock (as telas, até a 003);
  * sai a automação Ganho → contas a receber, a baixa de estoque e o termo "itens da proposta comercial".
* **Por quê:** D-02, a pedido do autor.

#### 53. `docs/arquitetura/database_dictionary.md` e `docs/arquitetura/system_routes.md` (alterar na conclusão, só com autorização do autor)

* **Mudança:** as sete tabelas e as 33 rotas novas. Na conclusão, pedir ao autor autorização para atualizar (D-02). Sem a autorização, nada muda.
* **Por quê:** os documentos descritivos acompanham o código (D-01).

### Verificação

* **Formatação:** `vendor/bin/sail bin pint --dirty --format agent`.
* **Migrations:** `vendor/bin/sail artisan migrate --path=database/migrations/central` e `vendor/bin/sail artisan tenants:migrate` rodados duas vezes, sem erro e sem duplicar dados. Depois, `vendor/bin/sail artisan tenants:rollback --step=9` (as nove migrations de tenant desta feature) e `vendor/bin/sail artisan migrate:rollback --path=database/migrations/central --step=1`, e as duas aplicadas de novo. Depois da reaplicação, o Gestor, o Vendedor e o Analista ficam só com `crm.deals.view` e `crm.pipelines.view`, e o Administrador fica com as 15 `crm.*` (ver "Riscos").
* **Testes da feature:** todos os arquivos dos pontos de checagem das Fases 1 a 5 (a Fase 1 inclui `ClientServiceTest`, `EmployeeServiceTest` e `SupplierServiceTest`, por causa do `hasRemainingRoles`).
* **Suíte completa:** antes de integrar na `dev` e na `main` (P-09). Roda em segundo plano, porque neste ambiente local (WSL2 em disco rígido) leva horas; a §11 registra cerca de 9 min num ambiente comum.
* **Rotas:** `vendor/bin/sail artisan route:list --name=tenant.crm` mostra as 35 rotas (33 novas e 2 antigas), e o comando da §8 (no ponto de checagem da Fase 5) não lista nenhuma `tenant.crm.*`.
* **Seeder:** `vendor/bin/sail artisan tenants:run db:seed --option="class=CrmDealSeeder"` num tenant local, rodado duas vezes sem duplicar dados, e o `board` devolve as oportunidades abertas criadas pelo seeder, conferidas por `tinker`.
* **Revisão:** cada fase passa pelo subagente `laravel-code-reviewer` antes de ser fechada.

---

*Rascunhado com o EGM.*
