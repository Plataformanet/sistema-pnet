# CRM: funil de vendas (backend)

* **Autor:** Eduardo Sousa
* **Status:** Em revisão
* **Data:** 2026-12-09 (revisão r1 aplicada em 2026-12-10)
* **Origem:** [`concepts_brief.md`](concepts_brief.md), desta pasta: as decisões 1 a 15, as revisões R1 a R4 (que valem sobre a primeira rodada onde houver conflito) e os padrões P2 a P23. Também cumpre os requisitos da seção 6.2 de [`specs/concepts_brief_integracao_crm.md`](../concepts_brief_integracao_crm.md). Os ajustes ao brief feitos no rascunho e na revisão estão em "Ajustes ao brief", no Plano técnico.
* **Normas:** [constituição](../constitution.md) (princípios P-xx e D-xx) e [convenções de desenvolvimento](../../docs/convencoes_de_desenvolvimento.md) (seções §xx). Violações já existentes, que não devem ser copiadas: [violações conhecidas](../violacoes-conhecidas.md) (Vn).
* **IDs:** neste documento, `Pn` sem hífen (P2 a P23) é um padrão do `concepts_brief.md`; `P-nn` com hífen é um princípio da constituição. Os dois conjuntos não têm relação.

---

## Visão geral

O módulo CRM existe hoje só como protótipo visual:

- O `TenantCrmController` devolve dados fictícios, escritos no próprio código, para duas telas: o quadro kanban (`/crm/kanban`) e a lista (`/crm/list`).
- As telas `Kanban.vue`, `List.vue`, `DealDetailDrawer.vue` e `DealFormModal.vue` fazem as ações (criar, arrastar, ganhar) só na memória do navegador. Nada é gravado.
- O banco do tenant não tem nenhuma tabela do CRM.
- Só existem duas permissões, `crm.deals.view` e `crm.pipelines.view`, que controlam o menu. O Administrador as recebe quando o plano tem o módulo CRM.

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

1. **O CRM não guarda nada.** Um tenant que contrata o módulo CRM vê um quadro com oportunidades inventadas ("Telhamar Construtora", "Logística Express"). Qualquer coisa que o usuário faz some ao recarregar a página. O módulo entra no plano, mas não grava dados. Esta feature prepara o backend; o problema só deixa de existir com a 003, que liga as telas.
2. **A integração CRM ↔ calculadora ↔ proposta depende disto.** A `proposta-no-funil` precisa de uma oportunidade real à qual o orçamento se ligue, de um status Ganho que dispare a proposta e de uma trava que impeça mexer na oportunidade enquanto a proposta corre. A `proposta-financeiro` também depende disso. Sem esta feature, nenhuma das duas pode começar.
3. **O rascunho do CRM tem lacunas que já foram encontradas.** O `docs/modulos/crm/overview.md` trata "Ganho" ao mesmo tempo como status e como etapa (a coluna "Fechado / Ganho" do mock). O motivo de perda é texto livre. O histórico não tem ator de sistema. E ele promete uma automação Ganho → contas a receber que entraria em conflito com a `proposta-financeiro` (brief da integração, achados A3, A8 e B13).
4. **Vendedor e Gestor não têm acesso a nada.** Os dois cargos existem em todo tenant, mas `TenantPermissionService::applyRoleDefaults` não dá permissão nenhuma a eles. Os padrões de cargo também só são aplicados no provisionamento, então um tenant que já existe não receberia as permissões novas sozinho.

O que pesa contra fazer assim:

- **Nada aparece na tela nesta feature.** Por R1, o kanban e a lista continuam no mock até a 003. O aceite da 002 é feito só por testes Pest. Até a 003 entrar, o backend só é exercitado pelos testes.
- **O escopo é grande para uma feature:** 7 tabelas, CRUD de funis, etapas e motivos, as transições de status, as buscas de apoio, o cadastro rápido de contato, as métricas e o par de migrations de permissões. O plano de implementação é dividido em fases para que cada uma possa ser revisada sozinha.
- **Dois pontos de extensão nascem sem uso real** (`hasQuote()` e `isDeletable()`, R3). O risco está em "Riscos".

## Metas

- **Funis e etapas.**
  - O tenant tem funis com etapas ordenadas, com nome, ordem, probabilidade (0 a 100) e cor.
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
  - A trava é um estado gravado (`locked_at`, `locked_reason`) e é aplicada no service e na policy.
  - Uma oportunidade travada aceita atividades, transferência e as transições feitas pelo sistema, e nada mais (decisão 6, R4).
- **Histórico:** toda mudança de etapa, funil, status, dono e trava fica em `crm_deal_histories`, com o usuário ou o sistema como ator, e com o registro que disparou a mudança quando houver (P21).
- **Visibilidade.**
  - Cada usuário vê e altera só as próprias oportunidades.
  - Quem tem `crm.all_deals.view` vê todas. Quem tem também `crm.all_deals.edit` altera todas. Por padrão, o Administrador e o Gestor têm as duas.
  - As métricas seguem a regra de visualização.
- **Transferência:** quem tem `crm.deal_owners.edit` troca o dono, desde que o novo dono seja um dono válido: usuário ativo, não excluído e com `crm.deals.edit`.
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
- **Relatórios do CRM além das quatro métricas** (P2, P19). Também não há filtro de perdas por motivo de sistema em tela própria: basta o filtro por motivo na lista (P3).
- **Atualizar documentos durante a implementação.** O `docs/modulos/crm/overview.md` é reescrito só na conclusão, a pedido do autor (P23).

## Jornadas críticas

Como nada desta feature aparece na tela (R1), as jornadas descrevem chamadas aos services e às Actions, que os testes Pest exercitam. Em todas, o tenant tem o módulo CRM, e o contexto de tenant é o da requisição (P-01).

### J1: Vendedor cria uma oportunidade com itens

* **Dado** um usuário com o cargo Vendedor, o "Funil padrão" com a etapa "Prospecção" e o serviço "Assessoria documental" ativo, com `sell_value` de R$ 800,00.
* **Quando** ele cria a oportunidade "Assessoria – Maria" para o contato Maria, com o item de serviço "Assessoria documental", quantidade 1 e desconto de R$ 100,00, sem informar a etapa.
* **Então:**
  * a oportunidade nasce aberta, na primeira etapa do funil escolhido, com o Vendedor como dono;
  * o item grava a cópia do nome e de `unit_price = 80000`, com `total_price = 70000`;
  * o `total_value` fica em 70000;
  * o histórico registra `created`, com o Vendedor como ator.

### J2: Mover de etapa, ganhar e reabrir

* **Dado** a oportunidade de J1, aberta e sem trava.
* **Quando** o dono a move para "Negociação" e, depois, chama a Action de Ganho.
* **Então:**
  * o histórico registra `stage_changed` (de Prospecção para Negociação) e depois `won`;
  * a oportunidade fica com `status = won`, `won_at` preenchido e `crm_stage_id` em Negociação;
  * a partir daí, editar os itens ou movê-la de etapa é recusado. Só atividades são aceitas.
* **E quando** o dono a reabre:
  * ela volta a `open`, na mesma etapa, com `won_at` nulo;
  * o histórico registra `reopened`, com o status e o `won_at` anteriores em `from_value` (formato em "Histórico").

### J3: Perder com motivo e reabrir

* **Dado** uma oportunidade aberta.
* **Quando** o dono chama a Action de perda sem motivo, ou com o motivo de sistema `proposal_canceled`.
* **Então** a Action recusa: "Informe o motivo da perda.", ou "Este motivo é reservado ao sistema.". Nada é gravado.
* **Quando** ele a perde com o motivo "Preço" e a nota "Cliente achou caro".
* **Então** ela fica `lost`, com `lost_at`, o motivo e a nota gravados, e o histórico registra `lost` com a cópia do código e do nome do motivo. Reabrir a devolve à mesma etapa e limpa o motivo, a nota e o `lost_at`.

### J4: Trava e perda pelo sistema (contrato com a `proposta-no-funil`)

* **Dado** uma oportunidade ganha que foi travada por `CrmDealService::lock`, com `locked_reason = "Gerenciada pela proposta nº 00012"`, e `trigger_type`/`trigger_id` apontando a proposta.
* **Quando** um usuário tenta editar, mover, excluir ou reabrir essa oportunidade.
* **Então** cada operação é recusada com "Esta oportunidade está travada: <motivo>.":
  * pela rota, a `CrmDealPolicy` recusa editar, mover e excluir com 403 e essa mensagem;
  * chamados direto (testes, `proposta-no-funil`), o service e as Actions recusam com o código `locked` e a mesma mensagem;
  * a reabertura passa pela Action, que recusa com `locked`.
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
  * se A tentar ver ou alterar a de B pelo ID, a policy recusa com 403;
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

## Questões em aberto

- Nenhuma. As decisões do brief (1 a 15, R1 a R4, P2 a P23) cobrem as questões do brainstorm. As divergências decididas pelo autor no rascunho e na revisão r1 estão em "Ajustes ao brief", no Plano técnico.

## Plano técnico

### Visão do fluxo

```text
 HTTP (rotas de escrita e buscas)          Leitura (sem rota nesta feature, R1)
          │                                              │
  Tenant*Controller ── FormRequest                CrmDealQueryService
          │   (permission:, throttle nas buscas)  (quadro, lista, detalhe, métricas)
          │── CrmDealPolicy (Gate::authorize)            │
          ▼                                              │
  ┌───────────────────────────────┐                      │
  │ Services                      │◄─────────────────────┘
  │  CrmPipelineService           │
  │  CrmLossReasonService         │
  │  CrmDealService ──────────────┼──► CrmDealHistoryService (grava o histórico)
  │  CrmActivityService           │
  │  CrmLookupService             │
  │  ContactService::storeQuick   │  (tabela contacts, sem mudança de schema)
  │ Actions (app/Actions/Crm)     │
  │  WinCrmDealAction             │  ◄── a proposta-no-funil chama/estende
  │  LoseCrmDealAction            │  ◄── a proposta-no-funil chama com source=system
  │  ReopenCrmDealAction          │
  └───────────────┬───────────────┘
                  ▼
   banco do tenant: crm_pipelines, crm_stages, crm_loss_reasons, crm_deals,
                    crm_deal_items, crm_activities, crm_deal_histories
```

Toda escrita segue a ordem `$tenant->run(` → `DB::transaction(` (convenções §5.2). Toda escrita numa oportunidade existente relê a linha com bloqueio de linha (`lockForUpdate`) e confere de novo o status e a trava dentro da transação (P18). Neste documento, "trava" é sempre o estado gravado em `locked_at`; o bloqueio do banco é sempre chamado de "bloqueio de linha". Nenhuma escrita desta feature envia e-mail, despacha job ou altera arquivo, então não há efeito que precise esperar o commit (P-03).

### Decisões do autor

As decisões estão no [`concepts_brief.md`](concepts_brief.md). Este plano as aplica assim:

| Origem | Onde está no plano |
| --- | --- |
| Decisões 1 e R1 (só backend; as telas seguem no mock) | "Contrato com a 003" e "Rotas e permissões (P-07, P6)" |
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

Decididos pelo autor no rascunho (2026-12-09) e na revisão r1 (2026-12-10):

- **P10, Actions e `$tenant->run`.** O brief diz que as Actions "não abrem `$tenant->run` por conta própria". Este plano segue as convenções §5.1, como já faz o `ConvertQuoteToProposalAction`: a Action recebe o `Tenant` e abre o `run`. Um `run` aninhado do mesmo tenant não reinicializa nem encerra o contexto: o `Tenancy::initialize` retorna cedo quando o tenant já está inicializado (`vendor/stancl/tenancy/src/Tenancy.php:43-45`), e o `run` restaura o tenant anterior ao terminar (`vendor/stancl/tenancy/src/Database/Concerns/TenantRun.php:21-27`). Assim, a `proposta-no-funil` pode chamar as Actions de dentro do próprio `run` e da própria transação.
- **P13, contato rápido.** O e-mail é obrigatório no formulário rápido, e o celular é opcional: quando não vem, o `storeQuick` grava o telefone no `cell_phone`, como o `ApplicantService`. A tabela `contacts` não muda (revisão r1, A2).
- **P13, máscara do documento.** O brief pedia os 4 últimos dígitos. O plano usa a máscara que o projeto já tem, `DocumentMaskHelper::mask()`, para não haver duas regras de máscara do mesmo dado (revisão r1, A16).
- **P7, alterar oportunidades de todos.** O brief dava a `crm.all_deals.view` o poder de alterar tudo. O plano separa ver (`crm.all_deals.view`) de alterar (`crm.all_deals.edit`) (revisão r1, A14). O mesmo vale para editar ou excluir a atividade de outro autor (P22).
- **Decisão 6, trava na policy.** A policy confere a trava nas abilities de alteração e exclusão, e devolve 403 com a mensagem da trava; o service e as Actions conferem de novo (revisão r1, A1).

### Banco do tenant: estrutura

Sete tabelas novas em `database/migrations/tenant/`. O dinheiro é `unsignedBigInteger` em centavos, como o resto do tenant (`2026_10_28_100001`, `MoneyColumnsTest`; P-04).

**`crm_pipelines`**
- `id`; `name` string(100), único no tenant (validado no Form Request); `code` string(50) anulável e único (chave natural da migration, P20; `default` no "Funil padrão"; funis do usuário ficam com nulo); `is_default` boolean, padrão false; `timestamps`.
- Sem soft delete: um funil só pode ser excluído se não tiver nenhuma oportunidade (P11).

**`crm_stages`**
- `id`; `crm_pipeline_id`, FK `restrict`; `name` string(100); `order` unsignedSmallInteger; `probability` unsignedTinyInteger (0 a 100); `color` string(7) (`#rrggbb`); `timestamps`.
- Índice simples em (`crm_pipeline_id`, `order`), como nas etapas da proposta (`2026_10_19_163655_add_bank_id_to_stages_table.php:18`). Sem soft delete (P11).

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
- `status` string(10) (`open/won/lost`, padrão `open`); `won_at` e `lost_at` timestamp anuláveis;
- `crm_loss_reason_id`, FK `restrict` anulável; `lost_note` string(500) anulável;
- `locked_at` timestamp anulável; `locked_reason` string(255) anulável;
- `softDeletes`, `timestamps`.
- Índices: (`crm_pipeline_id`, `status`), (`user_id`, `status`) e `won_at`, para o quadro, a visibilidade e as métricas.

**`crm_deal_items`**
- `id`; `crm_deal_id`, FK `cascade` (o item não existe sem a oportunidade, e a oportunidade só tem soft delete);
- `item_type` string(10) (`product/service/custom`);
- `product_id` e `service_id`, FKs `nullOnDelete` anuláveis;
- `name` string(150) e `unit_price` unsignedBigInteger: a cópia da época (P15);
- `quantity` decimal(10,2), maior que 0; `discount` unsignedBigInteger, padrão 0; `total_price` unsignedBigInteger;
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

**Models novos** (`app/Models/`, sem sufixo, P-12): `CrmPipeline`, `CrmStage`, `CrmLossReason`, `CrmDeal`, `CrmDealItem`, `CrmActivity` e `CrmDealHistory`, com casts em `casts()` e relações tipadas. O `CrmDeal` tem `scopeVisibleTo(User)`, `isLocked()`, `isOpen()`, `hasQuote()` e `isDeletable()`. O `Contact` ganha a relação `crmDeals()`. O `Product` ganha `HasFactory`, `scopeAvailable()` e `isAvailable()`, com a mesma regra do `Service` (`app/Models/Service.php:51-68`). Os nomes levam o prefixo `Crm` porque o projeto já tem `Stage`, `StageService` e `CreateStageRequest`, que são das etapas da proposta.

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

`CrmDealService::recalculateTotal` é o único lugar que grava `total_value`. Ele roda na mesma transação de toda mudança de item, com a linha da oportunidade bloqueada. A regra:

```text
bruto da linha      = MoneyHelper::lineGross(quantity, unit_price)
                      (quantidade em centésimos inteiros; intdiv(centésimos × unit_price + 50, 100);
                       meio para cima, sem float: 0.29 × 50 = 15)
total_price do item = bruto da linha − discount
                      (o desconto não pode passar do bruto da linha; conferido no Form Request e no service)
total_value         = soma de total_price dos itens
```

A conta fica num único método do `App\Support\MoneyHelper`, que já reúne as contas em centavos (P-04). O service e o Form Request chamam esse método.

Na `proposta-no-funil`, esse método passa a somar também a parte de serviços do orçamento (`quote_service.amount`). Os serviços do orçamento nunca viram `crm_deal_items` (P14).

O `unit_price` padrão de um item de produto ou de serviço é o `sell_value` atual, e o usuário pode alterá-lo. O item livre exige nome e preço. Produto ou serviço indisponível (`isAvailable()` falso: inativo ou excluído) não pode ser adicionado, mas um item que já existe continua com a sua cópia. Os tipos aceitos dependem dos módulos ativos: `products` para produto, `services` para serviço. O item livre é sempre aceito (P16).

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

**Como ler a matriz.** Nas colunas de status e na coluna "Travada", "sim" quer dizer que a ação é aceita nesse estado; "não (código)" quer dizer que ela é recusada com esse código de `CrmTransitionRefusalEnum`. A coluna "Travada" vale além do status. A coluna "Quem" diz a ability da `CrmDealPolicy` e a regra dela. "Dono ou `all_deals.edit`" quer dizer: o usuário é o dono, ou tem `crm.all_deals.edit`.

| Ação | `open` | `won` | `lost` | Travada | Quem (ability) |
| --- | --- | --- | --- | --- | --- |
| Editar campos e itens | sim | não (`not_open`) | não (`not_open`) | não (`locked`) | dono ou `all_deals.edit` (`update`) |
| Mover de etapa ou de funil | sim | não (`not_open`) | não (`not_open`) | não (`locked`) | dono ou `all_deals.edit` (`update`) |
| Ganhar | sim | não (`already_closed`) | não (`already_closed`; reabrir antes) | não (`locked`) | dono ou `all_deals.edit` (`update`) |
| Perder (usuário) | sim | não (`already_closed`) | não (`already_closed`) | não (`locked`) | dono ou `all_deals.edit` (`update`) |
| Perder (sistema) | não (`not_won`) | sim | sem efeito, se o motivo já é de sistema; senão não (`already_closed`) | sim | só código (`source = system`) |
| Reabrir | não (`not_closed`) | sim | sim, se o motivo não for de sistema; senão não (`not_reopenable`) | não (`locked`) | dono ou `all_deals.edit` (`reopen`) |
| Excluir | sim | sim | sim | não (`locked`) | dono ou `all_deals.edit`, e `crm.deals.delete` (`delete`); recusa `not_deletable` se `isDeletable()` for falso |
| Incluir atividade | sim | sim | sim | sim | dono ou `all_deals.view` (`addActivity`) |
| Editar ou excluir atividade | sim | sim | sim | sim | o autor, ou `all_deals.edit`; e `view` na oportunidade (`updateActivity`, `deleteActivity`) |
| Transferir | sim | sim | sim | sim | `crm.deal_owners.edit` e `view` (`transfer`) |

**Onde cada regra fica.**

- **Policy, pela rota.** A `CrmDealPolicy` decide quem pode. Nas abilities `update` e `delete`, ela também confere a trava. Numa oportunidade travada, ela devolve `Response::deny()` com a mensagem de `locked` ("Esta oportunidade está travada: <motivo>."), e a rota responde 403 (decisão 6). As abilities `reopen`, `addActivity`, `updateActivity`, `deleteActivity` e `transfer` não olham a trava.
- **Service e Actions.** Eles conferem de novo o status e a trava dentro da transação, com a linha bloqueada, e recusam com `CrmDealTransitionException` (um código de `CrmTransitionRefusalEnum` e a mensagem em pt-BR). É essa recusa que chega a quem chama direto (testes, `proposta-no-funil`).
- **Ordem das checagens no service e nas Actions:** (1) `not_reopenable`, na reabertura; (2) `locked`; (3) o status. Assim, uma oportunidade perdida pelo sistema e travada recusa a reabertura com `not_reopenable` (J4).

Mover para uma etapa de outro funil é recusado com erro de validação em `crm_stage_id`. Trocar de funil é uma operação própria: a oportunidade vai para a primeira etapa (menor `order`) do funil novo (P7). Mover para a mesma etapa, trocar para o mesmo funil e transferir para o dono atual não fazem nada.

### Actions e services

Esta seção diz o papel de cada classe. As assinaturas ficam só no Plano de implementação detalhado (itens 21 a 27, 32 e 33).

**Actions** (`app/Actions/Crm/`). Todas recebem `Tenant` e abrem `run` + `transaction`, como o `ConvertQuoteToProposalAction`.

- `WinCrmDealAction`:
  - bloqueia a linha e confere a trava e o status, na ordem da matriz;
  - grava `won` e `won_at` e registra `won` no histórico;
  - é o gancho da `proposta-no-funil`, que vai editar esta Action para pedir a confirmação e criar a proposta (P10). Na 002, a Action não tem parâmetro de confirmação.
- `LoseCrmDealAction`:
  - `handle`, para o usuário. Exige um motivo: sem ele, recusa com `reason_required`. O motivo tem de estar ativo e não ser de sistema.
  - `handleBySystem`, para a `proposta-no-funil`. Aceita só códigos de sistema. Numa oportunidade `won`, travada ou não, perde e mantém a trava, e grava `source = system`, sem usuário. Numa oportunidade já `lost` com motivo de sistema, devolve a oportunidade sem mudar nada e sem gravar histórico: a `proposta-no-funil` pode chamar de novo (cancelar e depois excluir a proposta) sem que a recusa desfaça a transação dela. Recusa `open` (`not_won`) e `lost` por motivo do usuário (`already_closed`).
- `ReopenCrmDealAction`:
  - recusa na ordem `not_reopenable`, `locked` e `not_closed`;
  - zera `won_at` ou `lost_at`, o motivo e a nota, e guarda o status e a data anteriores no histórico. A `lost_note` é descartada (P21).

**Services** (`app/Services/`):

- `CrmDealService`: `findById`, `store` (com os itens), `update`, `delete`, `moveToStage`, `changePipeline`, `transfer`, `storeItem`, `updateItem`, `deleteItem`, `recalculateTotal` e `lock`.
  - O `lock` declara no PHPDoc que exige contexto de tenant já inicializado e transação aberta (a forma da P-01 para quem é chamado de dentro de outro `run`). Quem chama é a `proposta-no-funil`. Não há `unlock`: nenhum fluxo destrava uma oportunidade (R4).
- `CrmActivityService`: `findById`, `store`, `update` (inclui concluir e desfazer a conclusão) e `delete`. Quem pode editar ou excluir é decidido na policy (`updateActivity`, `deleteActivity`).
- `CrmPipelineService`:
  - funis: `store`, `update`, `delete` e `setDefault`;
  - etapas: `storeStage`, `updateStage`, `deleteStage` e `reorderStages`.
  - A exclusão segue a P11 e recusa com `CrmCatalogInUseException`.
- `CrmLossReasonService`: `store`, `update`, `toggleActive` e `delete`. Motivos de sistema não podem ser editados, desativados nem excluídos (P22).
- `CrmDealHistoryService::record`: chamado pelos outros services e pelas Actions, dentro da transação deles.
- `CrmLookupService`: `contacts`, `catalogItems`, `owners` e `validOwnersQuery` (P13). O `validOwnersQuery` é a única definição de dono válido: usuário ativo, não excluído e com `crm.deals.edit`. O `store`, o `transfer` e a busca de donos usam esse método.
- `CrmDealQueryService`: `board`, `list`, `detail` e `metrics`. É o contrato da 003.
- `ContactService` ganha `storeQuick` (P13), descrito em "Cadastro rápido de contato".
- `MoneyHelper` ganha `lineGross`, descrito em "Valor da oportunidade".

**Exceções novas** (`app/Exceptions/`): `CrmDealTransitionException` (recusa de estado, com o código) e `CrmCatalogInUseException` (funil, etapa ou motivo em uso, funil padrão, último funil ou motivo de sistema). As validações de entrada (etapa de outro funil, dono inválido, tipo de item indisponível, item de catálogo indisponível, desconto maior que o bruto) não são exceções de domínio: o service lança `ValidationException` no campo (`crm_stage_id`, `user_id`, `items.*.item_type`, `items.*.product_id`/`service_id`, `discount`).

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

- Os valores guardam o nome da época, como a cópia do motivo de perda. Assim, o histórico continua legível depois que uma etapa, um funil ou um usuário é excluído.
- O `trigger_type` é o `getMorphClass()` do registro que disparou a mudança, como já faz o `ProposalDocumentService.php:66`. O `trigger_id` é o ID dele.
- A `lost_note` é descartada na reabertura e não vai para o histórico.
- Mudança de item, de título, de prioridade ou de data não entra no histórico (P21).

### Visibilidade (decisão 12)

- `CrmDeal::scopeVisibleTo(User $user)`: sem `crm.all_deals.view`, filtra `user_id = $user->id`.
- O `CrmDealQueryService` aplica o escopo em toda leitura, inclusive nas métricas.
- O controller obtém a oportunidade por `CrmDealService::findById`, chama `Gate::authorize` e só então chama o service ou a Action, que relê a oportunidade com bloqueio de linha dentro da transação. Nenhum service nem Action chama a policy.
- A `CrmDealPolicy` (`view`, `update`, `delete`, `reopen`, `addActivity`, `updateActivity`, `deleteActivity` e `transfer`) é descoberta pelo nome do model. A regra de cada ability está na matriz.
- Uma oportunidade de outro dono responde 403. Uma oportunidade de outro tenant está em outro banco: o ID consultado em T1 só encontra registros de T1 (J7).

### Métricas (decisão 15, P19)

`CrmDealQueryService::metrics` devolve cinco campos, sempre por funil e com a visibilidade aplicada:

| Campo | Regra |
| --- | --- |
| `total_open_value` | soma de `total_value` das abertas |
| `won_this_month` | soma de `total_value` das ganhas com `won_at` no mês corrente |
| `active_deals_count` | quantidade de abertas |
| `conversion_rate` | ganhas ÷ (ganhas + perdidas) entre as fechadas nos últimos 90 dias, como percentual de 0 a 100 com uma casa decimal (ex.: `34.8`), ou `null` sem fechamentos |
| `closed_deals_count` | o denominador acima |

- O mês e os 90 dias são calculados em `America/Sao_Paulo` e convertidos para UTC na consulta. A aplicação roda em UTC (`config/app.php:68`).
- As perdas com motivo de sistema ficam fora do numerador e do denominador (P19).
- As oportunidades excluídas (soft delete) contam nas métricas de fechamento (`won_this_month`, `conversion_rate` e `closed_deals_count`): excluir uma perda não melhora a conversão. As métricas de abertas (`total_open_value` e `active_deals_count`) ignoram as excluídas.

### Catálogos (P11, P22)

- **Funil.**
  - Não pode ser excluído se tem oportunidade (de qualquer status, inclusive excluída), se é o padrão ou se é o último funil.
  - `setDefault` desmarca os outros na mesma transação, com `lockForUpdate` nos funis.
  - Criar um funil exige ao menos uma etapa.
- **Etapa.**
  - Não pode ser excluída se alguma oportunidade aponta para ela, nem se é a última etapa do funil.
  - `storeStage` entra com `order = max + 1`, calculado com as etapas do funil bloqueadas (`lockForUpdate`).
  - `reorderStages` recebe a lista completa de IDs do funil e regrava `order` de 1 a N numa transação, com as etapas do funil bloqueadas, como o `StageService::moveTo` (`app/Services/StageService.php:177-199`).
- **Motivo.**
  - Os de sistema não podem ser editados, desativados nem excluídos.
  - Um motivo em uso não pode ser excluído, só desativado.
  - Um motivo desativado some da escolha, mas continua nas oportunidades que já o usam.

### Contrato com a integração (R3, R4, P10)

O que a `proposta-no-funil` vai usar, e o que ela muda:

| Item | Na 002 | Na `proposta-no-funil` |
| --- | --- | --- |
| `WinCrmDealAction::handle` | ganha sem confirmação | ganha parâmetro de confirmação e cria a proposta quando `hasQuote()` |
| `LoseCrmDealAction::handleBySystem` | pronto, testado e sem efeito numa segunda chamada | chamada ao cancelar e ao excluir a proposta |
| `CrmDealService::lock` | pronto e testado | chamado no Ganho com proposta |
| `CrmDeal::hasQuote()` | devolve `false` | consulta `quotes.crm_deal_id` |
| `CrmDeal::isDeletable()` | `! isLocked()` | também `! hasQuote()` e sem proposta |
| `CrmDealService::recalculateTotal` | soma os itens | soma também `quote_service.amount` |
| `Contact::hasRemainingRoles()` | conta `crmDeals` não excluídas | — |

### Cadastro rápido de contato (P13)

`ContactService::storeQuick` é usado pela rota `tenant.crm.contacts.store`. Ele roda dentro de `$tenant->run` → `DB::transaction`, como pede o PHPDoc do `restoreByDocument`:

- Se já existe um contato ativo com o CPF/CNPJ (`getContactByCpfCnpj`, `app/Services/ContactService.php:84-91`), devolve esse contato sem alterá-lo.
- Se existe um contato excluído, usa o `restoreByDocument`, que restaura sem sobrescrever.
- Senão, cria o contato sem endereço.

A tabela `contacts` tem `email`, `phone` e `cell_phone` como NOT NULL (migration `create_contacts`), e **não muda** nesta feature:

- O formulário rápido pede nome, tipo (PF ou PJ), CPF/CNPJ, e-mail e telefone, como o "Cadastro Rápido" do mock (`DealFormModal.vue:36-41`). O celular é opcional.
- Quando o celular não vem, o `storeQuick` grava o telefone no `cell_phone` (`cell_phone ?? phone`), como já fazem o `ApplicantService.php:56-63` e o `SellerService.php:43-50`.
- O `email` é obrigatório também no cadastro rápido. Assim, nenhum envio de e-mail do módulo Documentações recebe vazio (`ProposalService.php:345`, `ProposalCostItemService.php:154`, `ProposalTimelineService.php:260` e `AlertOverdueProposalStagesCommand.php:35`).
- O nome vai para `name_corporatereason`, que é a coluna de nome da tabela.

O contato criado não ganha papel de cliente, fornecedor ou funcionário (P13). O `storeQuick` é a terceira cópia de "buscar, restaurar ou criar por documento" (a mesma sequência do `ApplicantService`). O PHPDoc dele diz que é o ponto de reuso da `proposta-no-funil`; migrar o `ApplicantService` para ele não entra nesta feature (convenções §13).

### Buscas (P13)

| Rota | Permissão | Entrada | Saída (até 20 itens) |
| --- | --- | --- | --- |
| `tenant.crm.lookups.contacts` | `crm.deals.create` | `q` (mínimo 3 caracteres), procurado em `name_corporatereason`, `fantasy_name` e nos dígitos de `cpf_cnpj`, como o `AccountService::searchContact` (`app/Services/AccountService.php:736-755`) | `id`, `name` (de `name_corporatereason`), `type` e `document_masked` |
| `tenant.crm.lookups.catalog-items` | `crm.deals.edit` | `type` (`product/service`), `q` | `id`, `name`, `sell_value`, só os disponíveis (`isAvailable()`) e de módulo ativo |
| `tenant.crm.lookups.owners` | `crm.deal_owners.edit` | — | `id`, `name` dos donos válidos (`validOwnersQuery`) |

- As três respondem JSON, como o `TenantApplicantLookupController`.
- O `document_masked` é gerado por `DocumentMaskHelper::mask()` (`app/Support/DocumentMaskHelper.php:12-21`): `***.456.789-**` para CPF e `**.345.678/****-**` para CNPJ. O CPF/CNPJ completo nunca sai na busca (P-08).
- A busca de contatos não devolve telefone nem e-mail: o campo de contato da tela é só o nome.
- As três buscas e o `tenant.crm.contacts.store` têm o limite `throttle:crm-lookup`: 30 requisições por minuto por usuário e tenant, como o `documents-lookup` (`app/Providers/AppServiceProvider.php:39`).

### Contrato com a 003 (R1, P2, P3)

As rotas `tenant.crm.kanban` e `tenant.crm.list` e o `TenantCrmController` **não mudam** nesta feature. O `CrmDealQueryService` monta o que a 003 vai passar à tela, e os testes conferem o formato:

- **`board(User, ?int $pipelineId, Tenant)`** devolve `pipelines`, `stages`, `metrics` e `deals`:
  - `pipelines`: `id`, `name` e `is_default`, com o padrão primeiro;
  - `stages`: só as etapas do funil, por `order`: `id`, `crm_pipeline_id`, `name`, `order`, `probability` e `color`;
  - `deals`: só as abertas do funil, de `created_at` mais recente para a mais antiga, com os campos do mock (`id`, `title`, `contact_id`, `contact_name`, `contact_phone`, `user_id`, `user_name`, `crm_pipeline_id`, `crm_stage_id`, `total_value`, `status`, `priority`, `expected_close_date`, `created_at`) mais `priority_label`, `user_is_active`, `is_locked`, `locked_reason`, `items_count` e `activities_count`. Não traz `items` nem `activities` (P3).
- **`list(User, array $filters, Tenant)`**: devolve `pipelines`, `stages` e `metrics`, como o `board`, e `deals` paginado (25 por página), com os filtros `status`, `pipeline_id`, `user_id`, `crm_loss_reason_id` e `q` (título ou nome do contato). Cada oportunidade traz os campos do `board` mais `won_at`, `lost_at` e `loss_reason_name`.
- **`detail(User, int $dealId, Tenant)`**: a oportunidade com os campos da `list`, mais:
  - `items`: `id`, `item_type`, `product_id`, `service_id`, `name`, `quantity`, `unit_price`, `discount` e `total_price`;
  - `activities`, das mais recentes para as mais antigas: `id`, `type`, `type_label`, `description`, `due_date`, `completed_at`, `user_id` e `user_name`;
  - `histories`: `event`, `source`, `user_name`, `from_value`, `to_value`, `loss_reason_name` e `created_at`.
- **Origem das chaves:**
  - `contact_name` ← `contacts.name_corporatereason`;
  - `contact_phone` ← `contacts.phone`;
  - `user_name` ← `users.name`, com o dono carregado por `withTrashed()`;
  - `user_is_active` é falso quando o dono foi excluído ou está inativo (`users.status`), para a 003 mostrar "(desativado)" (P17).
- Sem `pipeline_id`, vale o funil `is_default`. Se nenhum funil for o padrão, vale o de menor `id`.
- A prioridade vai como `low/medium/high` mais `priority_label`. A 003 troca o tipo TS (P2).
- O `detail` não chama a policy: quem autoriza é o controller da 003, como nas rotas de escrita.

O seeder de desenvolvimento `CrmDealSeeder` está descrito no item 36 do Plano de implementação detalhado.

### Rotas e permissões (P-07, P6)

Todas ficam em `routes/tenant.php`, no grupo `Authenticate` + `RedirectProposalRestrictedUsersMiddleware`, junto das rotas atuais do CRM. São declaradas uma a uma (§8).

- **Middleware do grupo.** O `RedirectProposalRestrictedUsersMiddleware` manda para Documentações os usuários de cargo externo (Parceiro, Cliente e Vendedor do imóvel). O Vendedor do CRM é o `RolesEnum::SELLER`, de cargo interno, e passa por ele.
- **Respostas.** As escritas respondem `redirect()->back()` com flash em pt-BR. Uma recusa de domínio (`CrmDealTransitionException`, `CrmCatalogInUseException`) vira `back()->with('warning', $e->getMessage())`, como mandam as convenções §7. As validações de entrada voltam como erro de validação no campo.
- **Ability.** A coluna "Ability" diz qual ability da `CrmDealPolicy` o controller confere com `Gate::authorize`, antes de chamar o service. "—" quer dizer que a rota não opera uma oportunidade existente.

| Método e caminho | Nome | Permissão | Ability |
| --- | --- | --- | --- |
| POST `/crm/deals/store` | `tenant.crm.deals.store` | `crm.deals.create` | — |
| PUT `/crm/deals/{id}` | `tenant.crm.deals.update` | `crm.deals.edit` | `update` |
| DELETE `/crm/deals/{id}` | `tenant.crm.deals.destroy` | `crm.deals.delete` | `delete` |
| PATCH `/crm/deals/{id}/stage` | `tenant.crm.deals.stage` | `crm.deals.edit` | `update` |
| PATCH `/crm/deals/{id}/pipeline` | `tenant.crm.deals.pipeline` | `crm.deals.edit` | `update` |
| PATCH `/crm/deals/{id}/win` | `tenant.crm.deals.win` | `crm.deals.edit` | `update` |
| PATCH `/crm/deals/{id}/lose` | `tenant.crm.deals.lose` | `crm.deals.edit` | `update` |
| PATCH `/crm/deals/{id}/reopen` | `tenant.crm.deals.reopen` | `crm.deals.edit` | `reopen` |
| PATCH `/crm/deals/{id}/owner` | `tenant.crm.deals.owner` | `crm.deal_owners.edit` | `transfer` |
| POST `/crm/deals/{id}/items/store` | `tenant.crm.deals.items.store` | `crm.deals.edit` | `update` |
| PUT `/crm/deals/{id}/items/{itemId}` | `tenant.crm.deals.items.update` | `crm.deals.edit` | `update` |
| DELETE `/crm/deals/{id}/items/{itemId}` | `tenant.crm.deals.items.destroy` | `crm.deals.edit` | `update` |
| POST `/crm/deals/{id}/activities/store` | `tenant.crm.deals.activities.store` | `crm.deals.edit` | `addActivity` |
| PUT `/crm/activities/{id}` | `tenant.crm.activities.update` | `crm.deals.edit` | `updateActivity` |
| DELETE `/crm/activities/{id}` | `tenant.crm.activities.destroy` | `crm.deals.edit` | `deleteActivity` |
| POST `/crm/pipelines/store` | `tenant.crm.pipelines.store` | `crm.pipelines.create` | — |
| PUT `/crm/pipelines/{id}` | `tenant.crm.pipelines.update` | `crm.pipelines.edit` | — |
| DELETE `/crm/pipelines/{id}` | `tenant.crm.pipelines.destroy` | `crm.pipelines.delete` | — |
| PATCH `/crm/pipelines/{id}/default` | `tenant.crm.pipelines.default` | `crm.pipelines.edit` | — |
| POST `/crm/pipelines/{id}/stages/store` | `tenant.crm.pipelines.stages.store` | `crm.pipelines.edit` | — |
| PATCH `/crm/pipelines/{id}/stages/reorder` | `tenant.crm.pipelines.stages.reorder` | `crm.pipelines.edit` | — |
| PUT `/crm/stages/{id}` | `tenant.crm.stages.update` | `crm.pipelines.edit` | — |
| DELETE `/crm/stages/{id}` | `tenant.crm.stages.destroy` | `crm.pipelines.edit` | — |
| POST `/crm/loss-reasons/store` | `tenant.crm.loss-reasons.store` | `crm.loss_reasons.create` | — |
| PUT `/crm/loss-reasons/{id}` | `tenant.crm.loss-reasons.update` | `crm.loss_reasons.edit` | — |
| PATCH `/crm/loss-reasons/{id}/toggle-active` | `tenant.crm.loss-reasons.toggle-active` | `crm.loss_reasons.edit` | — |
| DELETE `/crm/loss-reasons/{id}` | `tenant.crm.loss-reasons.destroy` | `crm.loss_reasons.delete` | — |
| POST `/crm/contacts/store` | `tenant.crm.contacts.store` | `crm.deals.create` | — (`throttle:crm-lookup`) |
| GET `/crm/lookups/contacts` | `tenant.crm.lookups.contacts` | `crm.deals.create` | — (`throttle:crm-lookup`) |
| GET `/crm/lookups/catalog-items` | `tenant.crm.lookups.catalog-items` | `crm.deals.edit` | — (`throttle:crm-lookup`) |
| GET `/crm/lookups/owners` | `tenant.crm.lookups.owners` | `crm.deal_owners.edit` | — (`throttle:crm-lookup`) |

As etapas ficam sob `crm.pipelines.*`, porque fazem parte do funil (P6). As listas das telas de gestão (funis, etapas e motivos) são leitura da 003 e entram com ela, sob `crm.pipelines.view` e `crm.loss_reasons.view`.

**Controllers novos**, com o prefixo `Tenant` (P-12):
- `TenantCrmDealController` (store, update, destroy);
- `TenantCrmDealStageController` (stage, pipeline);
- `TenantCrmDealStatusController` (win, lose, reopen);
- `TenantCrmDealOwnerController`;
- `TenantCrmDealItemController`;
- `TenantCrmActivityController` (store, update, destroy);
- `TenantCrmPipelineController` (funis e o padrão);
- `TenantCrmStageController` (store, reorder, update, destroy);
- `TenantCrmLossReasonController`;
- `TenantCrmContactController`;
- `TenantCrmLookupController` (contacts, catalogItems, owners).

**Form Requests novos**, com `messages()` em pt-BR (P-11):
- `StoreCrmDealRequest`, `UpdateCrmDealRequest`;
- `MoveCrmDealStageRequest`, `ChangeCrmDealPipelineRequest`;
- `LoseCrmDealRequest`, `TransferCrmDealRequest`;
- `StoreCrmDealItemRequest`, `UpdateCrmDealItemRequest`;
- `StoreCrmActivityRequest`, `UpdateCrmActivityRequest`;
- `StoreCrmPipelineRequest`, `UpdateCrmPipelineRequest`;
- `StoreCrmStageRequest`, `UpdateCrmStageRequest`, `ReorderCrmStagesRequest`;
- `StoreCrmLossReasonRequest`, `UpdateCrmLossReasonRequest`;
- `StoreCrmQuickContactRequest`;
- `CrmContactLookupRequest`, `CrmCatalogItemLookupRequest` (a busca de donos não recebe entrada e não tem request).

As regras de cada request estão no item 39.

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

A `crm.loss_reasons.view` nasce já, embora só proteja uma rota na 003 (a lista de motivos): assim, a 003 não precisa de outro par de migrations de permissões.

**Migration de tenant** (`sync_crm_write_permissions`), no modelo das convenções §9:
- chama `apply(forTenant(tenant()))`. O `forTenant` devolve as permissões dos módulos do plano do tenant, e o `apply` as cria e dá todas ao Administrador;
- depois chama `applyCrmRoleDefaults()`.
- O `down()` remove as 13 permissões com `DB::table('permissions')->whereIn('name', …)->delete()` (as ligações em `role_has_permissions` saem pela FK em cascata) e chama `forgetCachedPermissions()`, como a `2026_12_04_100002_sync_services_permissions_and_remove_billable.php`. Não usa o model do Spatie (V6, P-05).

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

As falhas inesperadas nos controllers registram `Log::error` com a ação, o ID do tenant, o ID do registro e a classe da exceção, e nunca `getMessage()` (V8) nem o objeto da exceção (V9). As recusas de domínio não vão para o log, porque não alteram dados.

### Deploy

1. `vendor/bin/sail artisan migrate --path=database/migrations/central`: a migration central insere as 13 permissões.
2. `vendor/bin/sail artisan tenants:migrate`: cria as 7 tabelas, o funil padrão e os motivos, e sincroniza as permissões e os padrões de cargo.
3. Rodar as duas de novo não muda nada (J6).

Não há produção: o deploy e a verificação rodam só no Sail local.

### Riscos

Cada entrada diz o risco, o impacto e a mitigação ou o aceite.

- **O backend fica sem uso real até a 003.** Um erro no formato das props só aparece quando a 003 ligar a tela. *Mitigação:* o teste do `CrmDealQueryService` fixa no próprio arquivo PHP as chaves esperadas, tiradas do tipo `CrmDeal` de `resources/js/types/crm/Deal.ts`. As diferenças em relação ao mock (prioridade `low/medium/high`, `user_is_active`, contagens) ficam listadas para a 003.
- **Dois pontos de extensão nascem sem uso real.** `hasQuote()` devolve `false` e `isDeletable()` só olha a trava até a `proposta-no-funil` (R3). O bloqueio "tem orçamento ou proposta" só pode ser testado com dados reais nela. *Risco aceito.*
- **Os padrões chegam parcialmente num tenant ajustado à mão (R2).** Um Vendedor com `crm.deals.view` dado na tela de cargos não recebe `create`. *Risco aceito:* o administrador completa na tela.
- **Um tenant que liga o CRM depois do deploy, por troca de plano, não recebe os padrões por cargo.** Só o Administrador tem acesso até alguém conceder. *Risco aceito:* o administrador concede na tela de cargos. Hoje o módulo só é ligado na criação do tenant (`app/Services/TenantService.php:62`), que já aplica os padrões.
- **Concorrência nos campos comuns.** Vale a última gravação nos campos comuns. Só as transições são protegidas pelo bloqueio de linha (P18). *Risco aceito.*
- **Janela entre a policy e o bloqueio de linha.** A posse e a trava são conferidas pela policy antes de a transação bloquear a linha. Uma transferência simultânea pode deixar passar uma alteração do dono anterior. O service confere de novo o status e a trava, mas não a posse. *Risco aceito* (P18).
- **Uma oportunidade ganha fica só leitura.** Corrigir um item depois do Ganho exige reabrir. Reabrir zera `won_at` e tira a oportunidade de `won_this_month`. *Risco aceito* (P7).
- **Item livre fictício.** Sem valor digitado (Alternativa B), um vendedor pode criar um item livre fictício só para ter valor no funil. *Risco aceito.*
- **Rotas de catálogo sem tela.** As respostas das rotas de funis, etapas e motivos (flash, `warning`) ficam fixadas sem tela que as use e podem mudar na 003. *Risco aceito.*
- **O cadastro rápido revela se um documento está cadastrado.** Um CPF/CNPJ completo no `storeQuick` devolve o contato existente e o nome dele. *Risco aceito:* é o que evita contato duplicado (P13). *Mitigação:* o limite `throttle:crm-lookup` torna a enumeração lenta.
- **`crm.all_deals.edit` dá poder sobre as oportunidades de todos.** Somada a `crm.deals.edit`/`delete`, ela deixa alterar e excluir qualquer oportunidade. *Mitigação:* fica separada de `crm.all_deals.view`, e só o Administrador e o Gestor a recebem por padrão.
- **Premissa de volume.** O quadro não é paginado (P3), e as métricas não têm índice próprio. Premissa do autor: de centenas a poucos milhares de oportunidades por tenant. *Mitigação:* acima de 2000 abertas num funil, rever a paginação do quadro e os índices.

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
  * O vendedor não tem os dados que o Financeiro exige (achado A7 do brief da integração).
  * A automação lançaria em dobro com a `proposta-financeiro` (achado A8).
  * A baixa de estoque é outro módulo e outra regra.
* **Motivo da rejeição:** Rejeitada pelo autor: o vendedor não tem os dados do Financeiro, e a automação lançaria em dobro com a `proposta-financeiro`; a baixa de estoque é regra de outro módulo (decisão 11).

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
  * O `run` aninhado do mesmo tenant não faz nada (`vendor/stancl/tenancy/src/Tenancy.php:43-45`), então não há ganho.
* **Motivo da rejeição:** Rejeitada pelo autor na finalização do rascunho, em lugar do P10 do brief. As Actions seguem a forma das convenções §5.1.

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

* **A favor:** a 002 encolhe em 12 rotas, 3 controllers e 7 Form Requests.
* **Contra:** a 003 cresce, com o backend de escrita dos catálogos somado às telas e às leituras que ela já terá.
* **Motivo da rejeição:** Rejeitada pelo autor para manter a 003 só com telas e leituras: o CRUD fica na 002, e as telas de gestão na 003 (P12). O custo, rotas sem tela até a 003, está em "Riscos".

### Q: Rotas de leitura (quadro, lista e detalhe) já na 002

* **A favor:** o contrato da 003 seria testado também pela rota, e não só pelo service.
* **Contra:** trocar o `TenantCrmController` para os dados reais mostraria uma tela que perde o que o usuário faz, porque as ações seguem locais. Manter o mock e criar rotas paralelas duplicaria as rotas até a 003.
* **Motivo da rejeição:** Rejeitada pelo autor. As rotas de leitura entram com a 003 (R1), e o `CrmDealQueryService` é testado direto.

### R: Tornar `contacts.cell_phone` anulável para o cadastro rápido

* **A favor:** o contato criado pelo CRM fica sem celular, em vez de repetir o telefone.
* **Contra:** muda o schema de uma tabela de outro módulo (Cadastros) por um campo de formulário. Os tipos TS que declaram `cell_phone: string` passariam a receber `null`, e o `down()` teria de reescrever dados para voltar ao NOT NULL.
* **Motivo da rejeição:** Rejeitada pelo autor na revisão r1, em lugar da decisão do rascunho. O `storeQuick` copia o telefone para o celular, como o `ApplicantService` e o `SellerService` já fazem.

## Requisitos não-funcionais

- **Segurança e privacidade.**
  - Toda rota tem `permission:` (P-07), e a `CrmDealPolicy` aplica a regra do dono e a trava.
  - As buscas devolvem o CPF/CNPJ mascarado pelo `DocumentMaskHelper`, sem telefone nem e-mail, e têm o limite `throttle:crm-lookup`. Os logs não levam payload nem `getMessage()` (P-08).
  - O isolamento entre tenants tem teste (J7, P-01).
- **Desempenho.**
  - O quadro carrega só as oportunidades abertas de um funil, sem itens nem atividades, com contagens por `withCount`.
  - A lista é paginada no servidor.
  - As métricas são cinco agregações por funil, aceitáveis para o volume esperado com os índices (`crm_pipeline_id`, `status`), (`user_id`, `status`) e `won_at`. A premissa de volume e o gatilho de revisão estão em "Riscos".
- **Implantação e reversão.**
  - Todas as migrations têm `down()`. O `down()` dos dados remove só o que criou e não tem uso.
  - Não há janela de deploy a coordenar (ver "Deploy").
  - Reverter as migrations de tenant apaga as tabelas do CRM com os dados de teste.

## Plano de implementação detalhado

A ordem abaixo é a de execução, em seis fases. Cada fase termina num ponto de checagem: os testes listados ali precisam passar antes da fase seguinte. Os comandos rodam via Sail (P-10), e os testes rodam por arquivo afetado (P-09). Nenhum arquivo em `resources/js/` muda (R1). Como no resto do documento, `Pn` sem hífen é padrão do `concepts_brief.md`, e `P-nn` é princípio da constituição.

- **Migrations.** O nome usa a data de 2026-12-09 e uma sequência a partir de `100000`, depois das de `2026_12_04_*`. São 9 migrations de tenant (`100000` a `100008`) e 1 central.
- **Testes de tenant.** Usam `sharedTenant()` (o tenant compartilhado da suíte, `tests/Pest.php:69`) e `$tenant->run()`, e testam os services e as Actions diretamente, como o resto da suíte. O segundo tenant da J7 é criado com `createTenant()` (`tests/Pest.php:81`).
- **Módulos nos testes.** O tenant compartilhado não tem linhas em `tenant_modules`. Os testes com item de produto ou de serviço inserem linhas ativas de `products` e `services` em `tenant_modules`, no banco central, como o `CrmPermissionsTest.php:66-73`.
- **Testes de rota e de Form Request.** Os testes de rota inspecionam as rotas registradas, como o `DocumentsRoutesTest`. Os Form Requests são testados pelo helper `formRequest()` (`tests/Pest.php:166`), que roda o `after()`, esperando `ValidationException` (convenções §11).

### Fase 1: banco e modelo

#### 1. `database/migrations/tenant/2026_12_09_100000_create_crm_pipelines_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_pipelines` como em "Banco do tenant: estrutura". `down()`: `dropIfExists`.
* **Por quê:** os funis (decisão 2).

#### 2. `database/migrations/tenant/2026_12_09_100001_create_crm_stages_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_stages`, com a FK `restrict` para `crm_pipelines` e o índice simples (`crm_pipeline_id`, `order`). `down()`: `dropIfExists`.
* **Por quê:** as etapas e a regra P11.

#### 3. `database/migrations/tenant/2026_12_09_100002_create_crm_loss_reasons_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_loss_reasons`, com `code` único anulável. `down()`: `dropIfExists`.
* **Por quê:** o catálogo de motivos (decisão 4).

#### 4. `database/migrations/tenant/2026_12_09_100003_create_crm_deals_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_deals` com as colunas, as FKs `restrict` e os três índices do Plano técnico. `down()`: `dropIfExists`.
* **Por quê:** as oportunidades, o status, a trava e o motivo (decisões 2, 3 e 6).

#### 5. `database/migrations/tenant/2026_12_09_100004_create_crm_deal_items_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_deal_items`, com FK `cascade` para `crm_deals` e `nullOnDelete` para `products` e `services`. `down()`: `dropIfExists`.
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
  * `CrmDealPriorityEnum::label()` e `CrmActivityTypeEnum::label()` devolvem o rótulo em pt-BR.
  * `CrmTransitionRefusalEnum::message()` devolve a mensagem em pt-BR de cada recusa:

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
    | `not_deletable` | Esta oportunidade não pode ser excluída. |

  * O enum guarda só recusas de estado. As validações de entrada levam a mensagem no próprio service, como `ValidationException` no campo:
    * `crm_stage_id`: "A etapa não pertence ao funil da oportunidade.";
    * `user_id`: "O dono escolhido precisa estar ativo e ter permissão para editar oportunidades.";
    * `items.*.item_type`: "Este tipo de item não está disponível no seu plano.";
    * `items.*.product_id`/`service_id`: "Este produto ou serviço está inativo ou foi excluído.";
    * `discount`: "O desconto não pode ser maior que o valor do item.".
  * O `CrmDealHistoryEventEnum` tem `created`, `stage_changed`, `pipeline_changed`, `won`, `lost`, `reopened`, `owner_changed`, `locked` e `deleted`.
* **Por quê:** os estados e as recusas com código fixo (P10).

#### 10. `app/Models/CrmPipeline.php`, `CrmStage.php`, `CrmLossReason.php`, `CrmDeal.php`, `CrmDealItem.php`, `CrmActivity.php` e `CrmDealHistory.php` (criar)

* **Tipo:** models Eloquent, com casts em `casts()`. Todos usam `HasFactory`, menos o `CrmDealHistory`, que não tem factory (o histórico só nasce pelo `CrmDealHistoryService`).
* **Mudança:**
  * `CrmPipeline`: `stages()` ordenado por `order`, `deals()`.
  * `CrmStage`: `pipeline()`, `deals()`.
  * `CrmLossReason`: `scopeSelectable()` (ativo e não de sistema).
  * `CrmDeal`, com `SoftDeletes`:
    * relações `owner()`, `contact()`, `pipeline()`, `stage()`, `lossReason()`, `items()`, `activities()` e `histories()`;
    * casts para os enums e as datas;
    * `scopeVisibleTo(User)`, `isOpen()`, `isLocked()`, `hasQuote()` (devolve `false`, com PHPDoc dizendo que a `proposta-no-funil` passa a consultar o orçamento) e `isDeletable()` (`! isLocked()`, com o mesmo PHPDoc).
  * `CrmDealItem`: casts `quantity` decimal:2, enum de tipo; `product()`, `service()`.
  * `CrmActivity`, com `SoftDeletes`: `author()`.
  * `CrmDealHistory`: `const UPDATED_AT = null`; `user()`.
* **Por quê:** o modelo de dados.

#### 10a. `app/Models/Product.php` (alterar)

* **Mudança:** acrescenta `HasFactory`, `scopeAvailable()` e `isAvailable()`, com a mesma regra e o mesmo PHPDoc do `Service` (`app/Models/Service.php:51-68`): disponível é ativo (`status`) e não excluído.
* **Por quê:** o item de produto precisa da regra de disponibilidade (P15), e os testes precisam da factory.

#### 11. `app/Models/Contact.php` (alterar)

* **Mudança:** acrescenta `crmDeals(): HasMany`. No `hasRemainingRoles()`, acrescenta `->orWhereHas('crmDeals')`, que já ignora as oportunidades com soft delete.
* **Por quê:** um contato com oportunidade viva não é apagado pelo `deleteIfOrphaned()` (decisão 10, P17).

#### 12. `database/factories/CrmPipelineFactory.php`, `CrmStageFactory.php`, `CrmLossReasonFactory.php`, `CrmDealFactory.php`, `CrmDealItemFactory.php` e `CrmActivityFactory.php` (criar)

* **Tipo:** factories.
* **Mudança:**
  * O `CrmDealFactory` cria a oportunidade aberta, numa etapa do funil, com dono e contato de factory.
  * Estados: `won()`, `lost()` e `locked()`.
  * O `CrmDealItemFactory` tem os estados `custom()`, `product()` e `service()`.
* **Por quê:** os testes precisam criar cada entidade com dados válidos.

#### 12a. `database/factories/ProductFactory.php` e `database/factories/ProductCategoryFactory.php` (criar)

* **Tipo:** factories, no modelo do `ServiceFactory` e do `ServiceCategoryFactory`.
* **Mudança:** o `ProductFactory` cria um produto ativo, com `sell_value` em centavos e uma categoria do `ProductCategoryFactory` (a FK `products.product_category_id` é obrigatória). Estado `inactive()`.
* **Por quê:** os estados `CrmDealItemFactory::product()`, o caso "`product_id` vira nulo" e "produto inativo recusado" dependem deles.

#### 13. `tests/Feature/MoneyColumnsTest.php` (alterar)

* **Mudança:** acrescenta ao dataset `['crm_deals', 'total_value']`, `['crm_deal_items', 'unit_price']`, `['crm_deal_items', 'discount']` e `['crm_deal_items', 'total_price']`.
* **Por quê:** P-04.

#### 14. `tests/Feature/CrmSchemaTest.php` (criar)

* **Casos:**
  * as 7 tabelas existem;
  * a FK de `crm_deals.crm_stage_id` é `restrict` (apagar uma etapa com oportunidade lança `QueryException`);
  * `crm_deal_items.product_id` vira nulo quando o produto é excluído com `forceDelete`;
  * rodar `seed_crm_defaults` duas vezes deixa 1 funil `default`, 4 etapas e 6 motivos;
  * com outro funil já padrão, o funil novo nasce com `is_default = false`. Setup: no tenant compartilhado, apagar o funil `default` e as etapas dele, marcar outro funil como padrão e rodar a migration de novo (`require` + `->up()`). O cenário simula a reexecução depois de um rollback parcial;
  * `Contact::hasRemainingRoles()` é `true` com uma oportunidade não excluída e `false` depois do soft delete dela.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmSchemaTest.php tests/Feature/MoneyColumnsTest.php tests/Feature/ClientServiceTest.php` (o `ClientServiceTest` cobre o `hasRemainingRoles`, que o item 11 altera).

### Fase 2: permissões e padrões de cargo

#### 15. `database/migrations/central/2026_12_09_100000_seed_crm_write_permissions.php` (criar)

* **Tipo:** migration central, query builder, idempotente por `name` (P-05).
* **Mudança:**
  * `up()` lê o `id` do módulo `crm` pelo slug (se não existir, sai) e insere as 13 permissões com os rótulos do Plano técnico que ainda não existem.
  * `down()` apaga essas 13.
  * O PHPDoc desta migration registra que o comentário "P-14 / V-15" da `2026_10_28_100002` está desatualizado e que, a partir desta feature, o CRM tem rotas de escrita. Aquela migration já foi aplicada e não é editada (P-06).
* **Por quê:** o catálogo central (P6).

#### 16. `app/Services/TenantPermissionService.php` (alterar)

* **Mudança:**
  * Acrescenta `private function crmRoleDefaults(): array<string, array<int, string>>`, que devolve a tabela "Padrões por cargo" por rótulo de cargo (Gestor, Vendedor, Analista).
  * Acrescenta `applyCrmRoleDefaults(): void`. Ele exige contexto de tenant inicializado, declarado no PHPDoc. Para cada cargo da tabela que existe e não tem nenhuma permissão começando por `crm.`, concede a interseção com as permissões que existem no tenant (assim o plano limita) e limpa o cache do Spatie no fim.
  * O `applyRoleDefaults()` passa a chamar `applyCrmRoleDefaults()` no fim, sem mesclar listas.
* **Por quê:** R2 e o afastamento da §9.

#### 17. `database/migrations/tenant/2026_12_09_100008_sync_crm_write_permissions.php` (criar)

* **Tipo:** migration de dados do tenant, pelo `TenantPermissionService` (P-05, R2).
* **Mudança:**
  * `up()`: se `tenancy()->initialized` for falso, sai. Depois chama `apply(forTenant(tenant()))` e `applyCrmRoleDefaults()`.
  * `down()`: apaga as 13 permissões com `DB::table('permissions')->whereIn('name', […])->delete()` (as ligações em `role_has_permissions` saem pela FK em cascata) e chama `forgetCachedPermissions()`, como a `2026_12_04_100002_sync_services_permissions_and_remove_billable.php`. Sem o model do Spatie (V6, P-05).
* **Por quê:** levar as permissões e os padrões aos tenants que já existem (J6).

#### 18. `tests/Feature/CrmPermissionsTest.php` (alterar)

* **Testes existentes que mudam.** O `tests/Support/TenantRegistry.php:62-65` roda `applyRoleDefaults()` no tenant compartilhado. Com o item 16, o Gestor, o Vendedor e o Analista passam a ter `crm.*` desde o início da suíte:
  * os dois testes que hoje esperam exatamente `['crm.deals.view', 'crm.pipelines.view']` passam a esperar as 15 permissões;
  * o teste da linha 82 (Analista sem `crm.deals.view`) passa a esperar o Analista **com** `crm.deals.view`;
  * o teste "sem a permissão o usuário não passa pelo middleware do CRM" troca o Gestor (`RolesEnum::MANAGER`) pelo Financeiro (`RolesEnum::FINANCIAL`), que não tem padrão do CRM.
* **Casos novos.** Cada um apaga antes as `crm.*` do tenant (`Permission::where('name', 'like', 'crm.%')->delete()` e `forgetCachedPermissions()`, como o `CrmPermissionsTest.php:61-64`) ou usa `provisionTenantForPermissions()`. A migration é chamada por `require` + `->up()`, como o `runCrmTenantMigration()` (`CrmPermissionsTest.php:19-25`):
  * a migration central é idempotente;
  * a de tenant dá as 15 ao Administrador e ao Gestor, e as 6 da tabela ao Vendedor e ao Analista;
  * um Vendedor que já tinha `crm.deals.view` não recebe nada a mais;
  * um tenant sem o módulo CRM não recebe nenhuma `crm.*`;
  * rodar a migration duas vezes não duplica nada.
* **Por quê:** J6, e a §11 proíbe apagar teste sem aprovação: a reescrita fica escrita aqui.

#### 19. `tests/Feature/TenantPermissionServiceTest.php` (alterar)

* **Teste existente que muda:** o teste "provisioning grants the default permissions of the operational roles" (linha 94) passa a esperar, para o Analista, as `documents.*` mais as 6 do CRM.
* **Casos novos:** o `applyRoleDefaults()` no provisionamento dá ao Gestor e ao Vendedor os padrões do CRM; o `applyCrmRoleDefaults()` não mexe num cargo que já tem alguma `crm.*`.
* **Por quê:** R2.

**Antes do ponto de checagem:** buscar em `tests/` os outros usos de `userWithRole(..., RolesEnum::MANAGER)`, `SELLER` ou `ANALYST` que esperam o cargo sem `crm.*`, e ajustá-los do mesmo jeito.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmPermissionsTest.php tests/Feature/TenantPermissionServiceTest.php`, mais os arquivos encontrados na busca acima.

### Fase 3: domínio

#### 20. `app/Exceptions/CrmDealTransitionException.php` e `app/Exceptions/CrmCatalogInUseException.php` (criar)

* **Tipo:** exceções de domínio.
* **Mudança:**
  * `CrmDealTransitionException` recebe um `CrmTransitionRefusalEnum` e substituições opcionais, guarda o código em `public readonly CrmTransitionRefusalEnum $refusal` e usa `message()` como mensagem.
  * `CrmCatalogInUseException` recebe a mensagem em pt-BR: "Este funil tem oportunidades.", "O funil padrão não pode ser excluído.", "O tenant precisa ter ao menos um funil.", "Esta etapa tem oportunidades.", "O funil precisa ter ao menos uma etapa.", "Este motivo já foi usado: desative-o em vez de excluir." e "Motivos de sistema não podem ser alterados.". A mesma exceção cobre o motivo de sistema, porque o tratamento no controller é o mesmo (flash `warning`).
* **Por quê:** as recusas de estado com código fixo (P10) seguem o formato de exceção de domínio das convenções §5.3 e §7.

#### 20a. `app/Support/MoneyHelper.php` (alterar)

* **Mudança:** acrescenta `lineGross(string $quantity, int $unitPriceCents): int`. Converte a quantidade (string com até 2 casas, como o cast `decimal:2` devolve) para centésimos inteiros e devolve `intdiv(centésimos × $unitPriceCents + 50, 100)`: meio para cima, sem float.
* **Por quê:** P-04. O `round(quantity × unit_price)` em float erra centavos (`0.29 × 50` daria 14). Uma conta só, usada pelo service e pelo Form Request.

#### 21. `app/Services/CrmDealHistoryService.php` (criar)

* **Mudança:** `record(CrmDeal $deal, CrmDealHistoryEventEnum $event, ?User $actor, ?string $from = null, ?string $to = null, ?CrmLossReason $reason = null, ?string $triggerType = null, ?int $triggerId = null): CrmDealHistory`.
  * O `source` é `system` quando `$actor` é nulo.
  * Os valores seguem o formato da tabela "Histórico (P21)".
  * O PHPDoc declara que o método exige contexto de tenant inicializado e transação aberta (P-01).
* **Por quê:** o histórico (P21).

#### 22. `app/Services/CrmPipelineService.php` (criar)

* **Mudança:** métodos com `Tenant $tenant` no fim e `run` + `transaction` (§5.1 e §5.2):
  * `store(array $data, Tenant $tenant): CrmPipeline`: cria o funil com as etapas de `$data['stages']`, com ao menos uma, em `order` de 1 a N;
  * `update(int $id, array $data, Tenant $tenant): CrmPipeline`: só o nome;
  * `delete(int $id, Tenant $tenant): void`: regras da P11, contando as oportunidades com `withTrashed`. Apaga as etapas do funil antes do funil, porque a FK é `restrict`;
  * `setDefault(int $id, Tenant $tenant): CrmPipeline`: desmarca os outros com `lockForUpdate` nos funis;
  * `storeStage(int $pipelineId, array $data, Tenant $tenant): CrmStage`: entra com `order = max + 1`, calculado com as etapas do funil bloqueadas;
  * `updateStage(int $id, array $data, Tenant $tenant): CrmStage`: nome, probabilidade e cor;
  * `deleteStage(int $id, Tenant $tenant): void`;
  * `reorderStages(int $pipelineId, array $stageIds, Tenant $tenant): void`: exige exatamente as etapas do funil e regrava `order` de 1 a N com as etapas bloqueadas, como o `StageService::moveTo`.
* **Por quê:** o CRUD de funis e etapas (P11, P12).

#### 23. `app/Services/CrmLossReasonService.php` (criar)

* **Mudança:** `store(array $data, Tenant $tenant): CrmLossReason`, `update(int $id, array $data, Tenant $tenant): CrmLossReason`, `toggleActive(int $id, Tenant $tenant): CrmLossReason` e `delete(int $id, Tenant $tenant): void`, com as regras da P22. Os motivos com `is_system` recusam com `CrmCatalogInUseException`.
* **Por quê:** o catálogo de motivos (decisão 4).

#### 24. `app/Services/CrmDealService.php` (criar)

* **Mudança:** métodos com `Tenant $tenant` no fim e `run` + `transaction` (§5.1 e §5.2), salvo onde dito:
  * `findById(int $id, Tenant $tenant): CrmDeal`: carrega a oportunidade (sem as excluídas) para o controller autorizar; `firstOrFail`, que vira 404.
  * `store(array $data, User $actor, Tenant $tenant): CrmDeal`:
    * o dono é `$actor`, salvo se `$data['user_id']` for informado e o ator tiver `crm.deal_owners.edit`. Nesse caso, o dono escolhido precisa estar em `CrmLookupService::validOwnersQuery()`; senão, `ValidationException` em `user_id`;
    * a etapa é a informada ou a primeira do funil. Uma etapa de outro funil gera `ValidationException` em `crm_stage_id`;
    * grava os itens, chama `recalculateTotal` e grava o histórico `created`.
  * `update(int $id, array $data, User $actor, Tenant $tenant): CrmDeal`: só título, prioridade, data e contato, só em `open` e sem trava.
  * `delete(int $id, User $actor, Tenant $tenant): void`: recusa `locked` numa travada e `not_deletable` se `! isDeletable()` por outro motivo; grava `deleted` no histórico e faz soft delete.
  * `moveToStage(int $id, int $stageId, User $actor, Tenant $tenant): CrmDeal`: só `open` e sem trava, com etapa do mesmo funil; grava `stage_changed`. Mover para a mesma etapa não faz nada.
  * `changePipeline(int $id, int $pipelineId, User $actor, Tenant $tenant): CrmDeal`: vai para a primeira etapa do funil novo; grava `pipeline_changed` e `stage_changed`. Trocar para o mesmo funil não faz nada.
  * `transfer(int $id, int $newOwnerId, User $actor, Tenant $tenant): CrmDeal`: vale em qualquer status, com ou sem trava. O novo dono precisa estar em `validOwnersQuery()`; senão, `ValidationException` em `user_id`. Transferir para o dono atual não faz nada. Grava `owner_changed`.
  * `storeItem(int $dealId, array $data, User $actor, Tenant $tenant): CrmDealItem`, `updateItem(int $dealId, int $itemId, array $data, User $actor, Tenant $tenant): CrmDealItem` e `deleteItem(int $dealId, int $itemId, User $actor, Tenant $tenant): void`:
    * só `open` e sem trava;
    * conferem o tipo contra os módulos ativos com `$tenant->hasModule(['products', 'services'])` (`app/Models/Tenant.php:84`, que o `HandleInertiaRequests` já usa). O método devolve um mapa `['products' => bool, 'services' => bool]`, e o service lê a chave do tipo do item;
    * conferem o produto ou o serviço com `isAvailable()` (`Service::isAvailable()` e o novo `Product::isAvailable()`);
    * conferem o desconto contra `MoneyHelper::lineGross`;
    * cada recusa de entrada é `ValidationException` no campo (item 9);
    * chamam `recalculateTotal`.
  * `recalculateTotal(CrmDeal $deal): void`: a regra de "Valor da oportunidade", com `MoneyHelper::lineGross`; o PHPDoc declara que exige transação aberta.
  * `lock(CrmDeal $deal, string $reason, ?string $triggerType, ?int $triggerId): void`: o PHPDoc declara que exige contexto de tenant inicializado e transação aberta (P-01), e que o `$deal` chega relido com `lockForUpdate`. Recusa `locked` numa oportunidade já travada. Grava `locked`. Não há `unlock`.
  * Toda escrita relê a oportunidade com `lockForUpdate()` e confere de novo o status e a trava, na ordem da matriz (P18).
* **Por quê:** o núcleo da oportunidade.

#### 25. `app/Services/CrmActivityService.php` (criar)

* **Mudança:** métodos com `Tenant $tenant` no fim e `run` + `transaction`:
  * `findById(int $id, Tenant $tenant): CrmActivity`: carrega a atividade com a oportunidade, para o controller autorizar;
  * `store(int $dealId, array $data, User $actor, Tenant $tenant): CrmActivity`: vale em qualquer status, com ou sem trava; o autor é `$actor`;
  * `update(int $id, array $data, User $actor, Tenant $tenant): CrmActivity`: inclui `completed` (true grava `completed_at = now()`, false o limpa);
  * `delete(int $id, User $actor, Tenant $tenant): void`: faz soft delete.
  * Quem pode editar ou excluir é decidido na policy (`updateActivity`, `deleteActivity`), não aqui.
* **Por quê:** as atividades (P22).

#### 26. `app/Actions/Crm/WinCrmDealAction.php`, `app/Actions/Crm/LoseCrmDealAction.php` e `app/Actions/Crm/ReopenCrmDealAction.php` (criar)

* **Tipo:** Actions, no modelo do `ConvertQuoteToProposalAction`. A pasta `app/Actions/Crm/` é uma subpasta de `app/Actions/`, que já existe.
* **Assinaturas:**
  * `WinCrmDealAction::handle(int $dealId, User $actor, Tenant $tenant): CrmDeal`;
  * `LoseCrmDealAction::handle(int $dealId, ?int $lossReasonId, ?string $note, User $actor, Tenant $tenant): CrmDeal`;
  * `LoseCrmDealAction::handleBySystem(int $dealId, string $systemCode, string $triggerType, int $triggerId, Tenant $tenant): CrmDeal`;
  * `ReopenCrmDealAction::handle(int $dealId, User $actor, Tenant $tenant): CrmDeal`.
* **Regras:** as de "Actions e services" e da matriz de ações, com a ordem de checagem da matriz:
  * `LoseCrmDealAction::handle` recusa `reason_required` com motivo nulo, `system_reason` com motivo de sistema e `inactive_reason` com motivo desativado;
  * `LoseCrmDealAction::handleBySystem` busca o motivo pelo `code` e recusa um código que não seja `is_system`. Numa `won`, perde e mantém a trava. Numa já `lost` com motivo de sistema, devolve a oportunidade sem mudar nada. Recusa `not_won` numa `open` e `already_closed` numa `lost` por motivo do usuário;
  * `ReopenCrmDealAction` recusa, nessa ordem, `not_reopenable`, `locked` e `not_closed`. Guarda `from_value` no formato de "Histórico" e descarta a `lost_note`;
  * as três gravam o histórico pelo `CrmDealHistoryService`.
* **Por quê:** decisão 7, R4 e o contrato com a integração.

#### 27. `app/Policies/CrmDealPolicy.php` (criar)

* **Mudança:** descoberta pelo nome do model. As abilities seguem a coluna "Quem" da matriz:
  * `view(User, CrmDeal)`: o dono, ou quem tem `crm.all_deals.view`.
  * `update(User, CrmDeal)`: o dono, ou quem tem `crm.all_deals.edit`. Numa oportunidade travada, devolve `Response::deny()` com a mensagem de `CrmTransitionRefusalEnum::locked` (com o `locked_reason`).
  * `delete(User, CrmDeal)`: a regra de `update` e `crm.deals.delete`.
  * `reopen(User, CrmDeal)`: o dono, ou quem tem `crm.all_deals.edit`. Não olha a trava: a Action recusa na ordem da matriz.
  * `addActivity(User, CrmDeal)`: `view`.
  * `updateActivity(User, CrmActivity)` e `deleteActivity(User, CrmActivity)`: o autor, ou quem tem `crm.all_deals.edit`, e `view` na oportunidade da atividade.
  * `transfer(User, CrmDeal)`: `crm.deal_owners.edit` e `view`.
* **Por quê:** a visibilidade (decisão 12), a separação entre ver e alterar (`crm.all_deals.edit`) e a trava na policy (decisão 6).

#### 28. `tests/Feature/CrmDealServiceTest.php` (criar)

* **Casos:**
  * J1 (criação, primeira etapa, cópia do item, total);
  * arredondamento: `quantity = 1.5` e `unit_price = 333` dão `total_price` 500; `quantity = 0.29` e `unit_price = 50` dão 15;
  * desconto maior que o bruto recusado com erro em `discount`;
  * mover para etapa de outro funil recusado com erro em `crm_stage_id`;
  * trocar de funil leva à primeira etapa, e trocar para o mesmo funil não faz nada;
  * editar, mover ou trocar item numa oportunidade ganha ou travada recusado com o código da matriz;
  * produto indisponível recusado ao adicionar, e o item já existente mantido;
  * item de serviço recusado sem o módulo `services`;
  * criar com `user_id` de outro dono: aceito com `crm.deal_owners.edit`, ignorado sem ela, recusado para dono inativo;
  * a transferência para um usuário sem `crm.deals.edit` ou inativo é recusada, e para um Vendedor ativo é aceita, inclusive numa travada;
  * `lock` grava o histórico com o gatilho, e `lock` numa travada é recusado com `locked`;
  * excluir travada recusado com `locked`, e excluir aberta grava `deleted`.

#### 29. `tests/Feature/CrmDealStatusActionsTest.php` (criar)

* **Casos:**
  * J2, J3 e J4;
  * a segunda chamada de Ganho lança `already_closed` e grava só um `won` no histórico;
  * perder sem motivo (`reason_required`), com motivo de sistema (`system_reason`) ou com motivo desativado (`inactive_reason`) é recusado;
  * `handleBySystem` numa ganha travada perde e mantém a trava, com `source = system`;
  * `handleBySystem` chamado de novo com `proposal_deleted` não muda nada e não lança exceção;
  * `handleBySystem` numa `open` recusa `not_won`;
  * reabrir uma perdida pelo sistema e travada é recusado com `not_reopenable`;
  * reabrir zera `won_at` e guarda `won|<ISO-8601>` em `from_value`;
  * a Action chamada de dentro de `$tenant->run` e `DB::transaction` externos funciona, e o rollback externo desfaz o Ganho. Isso mostra que ela funciona dentro do `run` e da transação de quem a chama, como a `proposta-no-funil` vai fazer.

#### 30. `tests/Feature/CrmPipelineServiceTest.php` (criar)

* **Casos:**
  * todos os casos da P11: funil com oportunidade, funil padrão, último funil, etapa com oportunidade e última etapa;
  * `setDefault` deixa um só padrão;
  * `storeStage` entra com `order = max + 1`;
  * `reorderStages` com lista incompleta é recusado, e com lista completa regrava 1 a N.

#### 30a. `tests/Feature/CrmLossReasonServiceTest.php` (criar)

* **Casos:** motivos de sistema não podem ser editados, desativados nem excluídos; motivo usado só desativa; `toggleActive` liga e desliga; motivo desativado sai do `scopeSelectable`.

#### 30b. `tests/Feature/CrmActivityServiceTest.php` (criar)

* **Casos:** `store` em oportunidade aberta, ganha, perdida e travada; `update` com `completed = true` grava `completed_at`, e com `false` o limpa; `delete` faz soft delete.

#### 31. `tests/Feature/CrmDealPolicyTest.php` (criar)

* **Casos:**
  * J5 na policy: dono, outro vendedor, Gestor;
  * `crm.all_deals.view` sem `crm.all_deals.edit`: `view` permitido, `update` e `delete` negados;
  * `update` numa travada negado, com a mensagem da trava;
  * `reopen` numa travada permitido pela policy (a Action decide);
  * `delete` sem `crm.deals.delete` negado;
  * atividade editada ou excluída só pelo autor ou por quem tem `crm.all_deals.edit`.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmDealServiceTest.php tests/Feature/CrmDealStatusActionsTest.php tests/Feature/CrmPipelineServiceTest.php tests/Feature/CrmLossReasonServiceTest.php tests/Feature/CrmActivityServiceTest.php tests/Feature/CrmDealPolicyTest.php`.

### Fase 4: leitura, buscas e contato rápido

#### 32. `app/Services/CrmDealQueryService.php` (criar)

* **Mudança:** métodos com `Tenant $tenant` no fim, dentro de `$tenant->run`, sem transação (só leitura):
  * `board(User $user, ?int $pipelineId, Tenant $tenant): array`;
  * `list(User $user, array $filters, Tenant $tenant): array`;
  * `detail(User $user, int $dealId, Tenant $tenant): array`;
  * `metrics(User $user, CrmPipeline $pipeline, Tenant $tenant): array`.

  Os formatos são os de "Contrato com a 003" e de "Métricas":
  * todos aplicam `visibleTo`, e o `detail` de uma oportunidade fora da visibilidade dá "não encontrado" (`firstOrFail`);
  * as contagens usam `withCount(['items', 'activities'])`, e o dono (com `withTrashed()`) e o contato vêm com `with` de colunas;
  * o `detail` não chama a policy.
* **Por quê:** o contrato da 003 (R1).

#### 33. `app/Services/CrmLookupService.php` (criar)

* **Ordem:** é criado no início da Fase 3, só com o `validOwnersQuery`, que o `CrmDealService` usa. Os outros métodos entram nesta fase.
* **Mudança:** métodos com `Tenant $tenant` no fim, dentro de `$tenant->run`:
  * `contacts(string $q, Tenant $tenant): array`: procura em `name_corporatereason`, `fantasy_name` e nos dígitos de `cpf_cnpj`, como o `AccountService::searchContact`. Devolve `id`, `name` (de `name_corporatereason`), `type` e `document_masked` (`DocumentMaskHelper::mask()`), sem telefone nem e-mail;
  * `catalogItems(CrmDealItemTypeEnum $type, string $q, Tenant $tenant): array`: só os disponíveis (`Product::available()`/`Service::available()`) e de módulo ativo;
  * `owners(Tenant $tenant): array`: `id` e `name` de `validOwnersQuery()`;
  * `validOwnersQuery(): Builder`: usuários com `status` ativo, sem soft delete e com `crm.deals.edit`. O PHPDoc declara que exige contexto de tenant inicializado. É a única definição de dono válido.
  * O limite é de 20 itens.
* **Por quê:** os dados de apoio do Vendedor (P13) e uma regra só para dono válido.

#### 34. `app/Providers/AppServiceProvider.php` (alterar)

* **Mudança:** no `configureTenantRateLimiters()`, acrescenta `RateLimiter::for('crm-lookup', …)`, de 30 por minuto, com a mesma chave do `documents-lookup` (host e usuário).
* **Por quê:** as buscas e o cadastro rápido expõem dados pessoais (P-08). O limite torna a enumeração lenta, como em Documentações.

#### 35. `app/Services/ContactService.php` (alterar)

* **Mudança:** acrescenta `storeQuick(array $data, Tenant $tenant): Contact`, com a regra de "Cadastro rápido de contato":
  * roda dentro de `$tenant->run` → `DB::transaction`, como pede o PHPDoc do `restoreByDocument`;
  * usa o `getContactByCpfCnpj` (`app/Services/ContactService.php:84-91`) e o `restoreByDocument`;
  * grava o nome em `name_corporatereason` e o documento só com dígitos. A regra RN-CAD-01, aplicada pelo mutator do `Contact`, guarda o documento só com dígitos;
  * grava `cell_phone = cell_phone ?? phone`, como o `ApplicantService.php:56-63`;
  * cria sem endereço e sem papel;
  * o PHPDoc diz que o método é o ponto de reuso da `proposta-no-funil`;
  * não muda `store` nem `update`.
* **Por quê:** P13.

#### 36. `database/seeders/CrmDealSeeder.php` (criar)

* **Tipo:** seeder de desenvolvimento (P-05, exceção).
* **Mudança:**
  * Pode rodar de novo: os contatos são criados com `firstOrCreate` por `cpf_cnpj` (documentos fictícios fixos no seeder), os dois usuários com `firstOrCreate` por `email`, e as oportunidades com `firstOrCreate` por `title`.
  * Cria os usuários Carlos Eduardo e Mariana Silva, com o cargo Vendedor (`RolesEnum::SELLER`).
  * Cria as oportunidades do mock (`TenantCrmController`) no "Funil padrão", com itens livres que somam o `total_value` do mock. A prioridade do mock (`alta`, `media`, `baixa`) vira `high`, `medium` e `low`. As atividades têm o dono da oportunidade como autor.

    | # | Título | Contato | Dono | Etapa | Status | Prioridade | Itens livres (`unit_price` × quantidade) |
    | --- | --- | --- | --- | --- | --- | --- | --- |
    | 1 | Implantação de ERP + Licenças Telhamar | Telhamar Construtora Ltda | Carlos Eduardo | Negociação | `open` | `high` | Consultoria de Implantação e Treinamento, 5000000 × 1; Licença Anual Sistema PNET Enterprise, 3500000 × 1 |
    | 2 | Contrato Anual de Suporte TI & Infra | Logística Express S.A. | Mariana Silva | Orçamento enviado | `open` | `medium` | Suporte Técnico Nível 3 (SLA 2h), 350000 × 12 |
    | 3 | Fornecimento de Licenças adicionais (50 usuários) | Soluções Agrícolas Vale Verde | Carlos Eduardo | Negociação | `won` (`won_at` = agora) | `high` | Pacote 50 Usuários PNET SaaS, 6000000 × 1 |
    | 4 | Consultoria de Segurança e LGPD | Farmácia Central Distribuição | Mariana Silva | Qualificação | `open` | `low` | Consultoria de Segurança e LGPD, 2800000 × 1 |
    | 5 | Atualização de Servidores e Backup em Nuvem | Auto Peças Global Sp | Carlos Eduardo | Prospecção | `open` | `medium` | Atualização de Servidores e Backup em Nuvem, 7000000 × 1 |

  * A etapa "Proposta Enviada" do mock vira "Orçamento enviado", e a "Fechado / Ganho" vira `status = won` na etapa Negociação (decisão 3).
  * As atividades do mock (oportunidades 1, 2 e 3) são copiadas com o tipo e a descrição do mock.
  * Roda com `vendor/bin/sail artisan tenants:seed --class=CrmDealSeeder` e depende da `seed_crm_defaults`.
* **Por quê:** decisão 1 (as oportunidades do mock viram seeder).

#### 37. `tests/Feature/CrmDealQueryServiceTest.php` (criar)

* **Casos:**
  * as chaves de cada item de `deals` no `board` e na `list` contêm todas as do tipo `CrmDeal` de `resources/js/types/crm/Deal.ts`, exceto `items` e `activities` (P3), mais `priority_label`, `user_is_active`, `is_locked`, `locked_reason`, `items_count` e `activities_count`. A lista de chaves esperadas fica escrita no próprio teste;
  * as chaves de `items`, `activities` e `histories` no `detail` são as de "Contrato com a 003";
  * o quadro traz só as abertas do funil, em ordem de `created_at` decrescente;
  * sem `pipeline_id`, vale o padrão;
  * a lista devolve `pipelines`, `stages` e `metrics`, pagina 25 e filtra por status, dono, motivo e busca;
  * o dono excluído aparece com `user_name` e `user_is_active = false`;
  * métricas:
    * J5 (só as do dono);
    * uma oportunidade ganha às 23h30 do último dia do mês em São Paulo (02h30 UTC do dia seguinte) conta no mês de São Paulo, e não no mês UTC;
    * conversão com perda de sistema excluída;
    * `conversion_rate` como percentual (`34.8`) e nulo sem fechamentos;
    * excluir uma perdida não muda a `conversion_rate`;
  * J7: com `createTenant()` para o segundo tenant, `board`, `list` e `detail` em T1 trazem só os títulos de T1, e um ID que existe só em T2 dá "não encontrado".

#### 38. `tests/Feature/CrmLookupServiceTest.php` (criar)

* **Casos:**
  * a busca de contatos acha por nome e por documento, mascara o documento com o `DocumentMaskHelper` e não devolve CPF inteiro, telefone nem e-mail;
  * a busca de itens não traz indisponíveis nem itens de módulo inativo;
  * a de donos traz só quem tem `crm.deals.edit`, e deixa de fora os usuários inativos e os excluídos;
  * `storeQuick` devolve o existente sem alterar, restaura o excluído sem sobrescrever e cria o novo sem endereço, com `cell_phone` igual ao telefone quando o celular não é informado;
  * o contato criado não tem papel e não é apagado enquanto tiver oportunidade.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmDealQueryServiceTest.php tests/Feature/CrmLookupServiceTest.php`.

### Fase 5: HTTP

#### 39. `app/Http/Requests/StoreCrmDealRequest.php`, `UpdateCrmDealRequest.php`, `MoveCrmDealStageRequest.php`, `ChangeCrmDealPipelineRequest.php`, `LoseCrmDealRequest.php`, `TransferCrmDealRequest.php`, `StoreCrmDealItemRequest.php`, `UpdateCrmDealItemRequest.php`, `StoreCrmActivityRequest.php`, `UpdateCrmActivityRequest.php`, `StoreCrmPipelineRequest.php`, `UpdateCrmPipelineRequest.php`, `StoreCrmStageRequest.php`, `UpdateCrmStageRequest.php`, `ReorderCrmStagesRequest.php`, `StoreCrmLossReasonRequest.php`, `UpdateCrmLossReasonRequest.php`, `StoreCrmQuickContactRequest.php`, `CrmContactLookupRequest.php` e `CrmCatalogItemLookupRequest.php` (criar)

* **Tipo:** Form Requests, com `rules()` e `messages()` em pt-BR (P-11, §6).
* **Mudança:** as regras de cada request. "Item" abaixo são as regras de um item de oportunidade, repetidas em `items.*` no `StoreCrmDealRequest`:
  * `item_type` obrigatório, com `Rule::enum(CrmDealItemTypeEnum::class)`;
  * `product_id` obrigatório e existente em `products` se o tipo for `product`, e proibido nos outros tipos;
  * `service_id` obrigatório e existente em `services` se o tipo for `service`, e proibido nos outros tipos;
  * `name` obrigatório no item livre, até 150, e ignorado nos itens de catálogo (o service copia o nome do produto ou serviço);
  * `quantity` numérico entre 0,01 e 99.999.999,99, com até duas casas;
  * `unit_price` inteiro ≥ 0, opcional nos itens de catálogo (sem ele, o service usa o `sell_value`) e obrigatório no item livre;
  * `discount` inteiro ≥ 0, opcional (padrão 0), e no `after()` não pode passar de `MoneyHelper::lineGross(quantity, unit_price)` quando o `unit_price` vem no request. Quando o `unit_price` vem do catálogo, a mesma conta é feita no service.

  | Request | Regras |
  | --- | --- |
  | `StoreCrmDealRequest` | `title` obrigatório, até 150; `contact_id` obrigatório e existente em `contacts` sem soft delete; `crm_pipeline_id` obrigatório e existente; `crm_stage_id` opcional e existente; `priority` obrigatório, com `Rule::enum`; `expected_close_date` data opcional; `user_id` opcional e existente (o service confere o dono válido); `items` array opcional, com as regras de item |
  | `UpdateCrmDealRequest` | `title`, `contact_id`, `priority` e `expected_close_date` com as regras do store; não recebe funil, etapa, dono nem itens |
  | `MoveCrmDealStageRequest` | `crm_stage_id` obrigatório e existente |
  | `ChangeCrmDealPipelineRequest` | `crm_pipeline_id` obrigatório e existente; `crm_stage_id` opcional e existente |
  | `LoseCrmDealRequest` | `crm_loss_reason_id` anulável e existente; `lost_note` até 500, anulável. A falta do motivo é recusada pela Action (`reason_required`), não pelo request |
  | `TransferCrmDealRequest` | `user_id` obrigatório e existente |
  | `StoreCrmDealItemRequest` | as regras de item |
  | `UpdateCrmDealItemRequest` | `quantity`, `unit_price`, `discount` e `name` com as regras de item; não muda o tipo nem o produto ou serviço |
  | `StoreCrmActivityRequest` | `type` obrigatório, com `Rule::enum(CrmActivityTypeEnum::class)`; `description` obrigatória, até 5000; `due_date` data e hora opcional |
  | `UpdateCrmActivityRequest` | as regras do store, mais `completed` booleano opcional |
  | `StoreCrmPipelineRequest` | `name` obrigatório, até 100, único em `crm_pipelines` |
  | `UpdateCrmPipelineRequest` | `name` como no store, ignorando o próprio ID |
  | `StoreCrmStageRequest` | `name` obrigatório, até 100; `color` no formato `#rrggbb`; `probability` inteiro de 0 a 100, opcional |
  | `UpdateCrmStageRequest` | `name`, `color` e `probability` com as regras do store |
  | `ReorderCrmStagesRequest` | `stage_ids` array obrigatório de inteiros distintos e existentes em `crm_stages` (o service confere que são todas as etapas do funil) |
  | `StoreCrmLossReasonRequest` | `name` obrigatório, até 100, único em `crm_loss_reasons` |
  | `UpdateCrmLossReasonRequest` | `name` como no store, ignorando o próprio ID |
  | `StoreCrmQuickContactRequest` | `name` obrigatório, até 255; `type` com `Rule::enum` do tipo de pessoa (PF/PJ); `cpf_cnpj` obrigatório, com 11 ou 14 dígitos depois de tirar a máscara; `email` obrigatório, formato de e-mail; `phone` obrigatório, até 20; `cell_phone` opcional, até 20 |
  | `CrmContactLookupRequest` | `q` obrigatório, de 3 a 100 caracteres |
  | `CrmCatalogItemLookupRequest` | `type` obrigatório, só `product` ou `service`; `q` obrigatório, de 3 a 100 caracteres |

  O funil das etapas vem do `{id}` da rota, não do corpo.

* **Por quê:** a validação na entrada (§6). A regra do desconto fica no request e no service porque o `unit_price` pode vir do catálogo, que o request não lê.

#### 40. Controllers novos (criar)

`app/Http/Controllers/TenantCrmDealController.php`, `TenantCrmDealStageController.php`, `TenantCrmDealStatusController.php`, `TenantCrmDealOwnerController.php`, `TenantCrmDealItemController.php`, `TenantCrmActivityController.php`, `TenantCrmPipelineController.php`, `TenantCrmStageController.php`, `TenantCrmLossReasonController.php`, `TenantCrmContactController.php` e `TenantCrmLookupController.php`.

* **Tipo:** controllers finos, com os services e as Actions por injeção (§5.3).
* **Mudança:**
  * Quando o recurso é uma oportunidade (ou uma atividade dela), o método obtém o registro por `findById` e chama `Gate::authorize` com a ability da coluna "Ability" da tabela de rotas, **antes** do `try`. Assim, o 403 da policy não cai no `catch` genérico.
  * Depois chama o service ou a Action, com `tenant()` e `$request->user()`, dentro do `try`.
  * **Sucesso:** devolve `redirect()->back()->with('success', '<mensagem em pt-BR>')`.
  * **Ordem dos `catch`:**
    1. `ValidationException`: relançada, para o Laravel devolver os erros por campo;
    2. `CrmDealTransitionException` e `CrmCatalogInUseException`: `back()->with('warning', $e->getMessage())`, como pede a §7 para recusa de regra de negócio;
    3. `Throwable`: `Log::error('Erro ao <ação> no CRM', ['tenant' => tenant()->getTenantKey(), 'id' => $id, 'exception' => $th::class])` e `back()->with('error', '<mensagem em pt-BR>')` (P-08; sem V8 e V9).
  * O `TenantCrmContactController` devolve JSON `{contact: {id, name, type, document_masked}}`, porque a 003 vai usá-lo dentro do formulário da oportunidade. Nos endpoints JSON, uma falha inesperada devolve status 500 com `{message: '<mensagem em pt-BR>'}`, depois do mesmo `Log::error`.
  * O `TenantCrmLookupController` devolve JSON, como o `TenantApplicantLookupController`.
* **Por quê:** as rotas de escrita e de busca.

#### 41. `routes/tenant.php` (alterar)

* **Mudança:**
  * Acrescenta as 31 rotas da tabela "Rotas e permissões", no grupo das rotas atuais do CRM, com os `use` dos controllers novos.
  * As três buscas e o `tenant.crm.contacts.store` ganham também `->middleware('throttle:crm-lookup')`.
  * Troca o comentário "CRM (Prototipo Visual)" por "CRM: as telas seguem no mock até a 003-crm-funil-telas".
  * As duas rotas atuais não mudam.
* **Por quê:** P-07, R1, e o limite das buscas (P-08).

#### 42. `tests/Feature/CrmRoutesTest.php` (criar)

* **Casos:** no modelo do `DocumentsRoutesTest`:
  * toda rota `tenant.crm.*` tem `Authenticate` e uma só `permission:crm.*`;
  * as escritas (POST, PUT, PATCH, DELETE) não usam `.view`;
  * a tabela de rotas e permissões do Plano técnico bate, nome a nome, com o que está registrado (o teste guarda a lista);
  * as três buscas e o `tenant.crm.contacts.store` têm `throttle:crm-lookup`.

#### 43. `tests/Feature/CrmHttpTest.php` (criar)

* **Casos:** o controller é chamado direto, com um `Request` montado e `actingAs`, como no `TenantDriveControllerTest` (o projeto não usa testes HTTP pelo domínio):
  * um Vendedor cria uma oportunidade e recebe o redirect com o flash `success`;
  * perder sem motivo devolve o flash `warning` com "Informe o motivo da perda.";
  * a oportunidade de outro dono responde 403;
  * editar uma oportunidade travada pela rota responde 403, com a mensagem `locked` da policy;
  * a busca de contatos responde JSON com o documento mascarado, sem telefone nem e-mail.
* **Casos de Form Request**, com o helper `formRequest()` de `tests/Pest.php`:
  * o `StoreCrmDealItemRequest` recusa desconto maior que o bruto, com a mensagem em pt-BR;
  * recusa item de produto sem `product_id`, ou item livre com `product_id`;
  * o `LoseCrmDealRequest` aceita `crm_loss_reason_id` nulo.
* **Por quê:** cobre a ligação entre a policy e o tratamento das exceções no controller, que os testes de service não cobrem. O `permission:` das rotas é coberto pelo `CrmRoutesTest`.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmRoutesTest.php tests/Feature/CrmHttpTest.php`, e o comando de rotas sem permissão da §8, que não pode listar nenhuma `tenant.crm.*`:

```bash
vendor/bin/sail php -r 'foreach (json_decode(shell_exec("php artisan route:list --json"), true) as $r) { $m = implode(" ", $r["middleware"] ?? []); if (str_starts_with($r["name"] ?? "", "tenant.") && str_contains($m, "Authenticate") && ! str_contains($m, "PermissionMiddleware")) echo $r["name"], PHP_EOL; }'
```

### Fase 6: fechamento

#### 44. `specs/violacoes-conhecidas.md` (sem mudança prevista)

* **Mudança:** nenhuma. A feature não corrige nem cria violação. Se a revisão encontrar uma, ela entra aqui no mesmo commit (D-02, exceção a).

#### 45. `docs/modulos/crm/overview.md` (alterar, na conclusão)

* **Mudança:** reescrito para o estado real, por pedido do autor (P23):
  * modelo de dados, estados, matriz de ações, permissões e padrões de cargo;
  * o que ainda é mock (as telas, até a 003);
  * sai a automação Ganho → contas a receber, a baixa de estoque e o termo "itens da proposta comercial".
* **Por quê:** D-02, a pedido do autor.

#### 46. `docs/arquitetura/database_dictionary.md` e `docs/arquitetura/system_routes.md` (alterar na conclusão, só se o autor pedir)

* **Mudança:** as sete tabelas e as 31 rotas. Na conclusão, pedir ao autor autorização para atualizar (D-02). Sem o pedido, nada muda.
* **Por quê:** os documentos descritivos acompanham o código (D-01).

### Verificação

* **Formatação:** `vendor/bin/sail bin pint --dirty --format agent`.
* **Migrations:** `vendor/bin/sail artisan migrate --path=database/migrations/central` e `vendor/bin/sail artisan tenants:migrate` rodados duas vezes, sem erro e sem duplicar dados. Depois, `vendor/bin/sail artisan tenants:rollback --step=9` (as nove migrations de tenant desta feature) e `vendor/bin/sail artisan migrate:rollback --path=database/migrations/central --step=1`, e as duas aplicadas de novo.
* **Testes da feature:** os arquivos dos pontos de checagem, mais `CrmPermissionsTest`, `TenantPermissionServiceTest`, `MoneyColumnsTest`, `ClientServiceTest` (por causa de `hasRemainingRoles`).
* **Suíte completa:** antes de integrar na `dev` e na `main` (P-09). Roda em segundo plano, porque neste ambiente local (WSL2 em disco rígido) leva horas; a §11 registra cerca de 9 min num ambiente comum.
* **Rotas:** `vendor/bin/sail artisan route:list --name=tenant.crm` mostra as 33 rotas (31 novas e 2 antigas), e o comando da §8 (no ponto de checagem da Fase 5) não lista nenhuma `tenant.crm.*`.
* **Seeder:** `vendor/bin/sail artisan tenants:seed --class=CrmDealSeeder` num tenant local, e o `board` devolve as oportunidades abertas criadas pelo seeder, conferidas por `tinker`.
* **Revisão:** cada fase passa pelo subagente `laravel-code-reviewer` antes de ser fechada.

---

*Rascunhado com o EGM.*
