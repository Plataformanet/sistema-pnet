# CRM: funil de vendas (backend) — Especificação

> Derivado de [`design.md`](design.md) em 2026-12-11 (convenções §15.4): Visão geral, O problema, Metas, Não-metas, Jornadas críticas e Questões em aberto. Não editar à mão; para mudar, muda-se o `design.md` e regeram-se os derivados. Em divergência, vale o `design.md`.

* **Status:** Aprovada
* **Normas:** [constituição](../constitution.md) (princípios P-xx e D-xx) e [convenções de desenvolvimento](../../docs/convencoes_de_desenvolvimento.md) (seções §xx). Violações já existentes, que não devem ser copiadas: [violações conhecidas](../violacoes-conhecidas.md) (Vn).
* **IDs:** `Pn` sem hífen (P2 a P23) é um padrão do [`concepts_brief.md`](concepts_brief.md); `P-nn` e `D-nn`, com hífen, são princípios da constituição.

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
