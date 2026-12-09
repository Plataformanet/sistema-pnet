# CRM: funil de vendas (backend)

* **Autor:** Eduardo Sousa
* **Status:** Rascunho
* **Data:** 2026-12-09
* **Origem:** [`concepts_brief.md`](concepts_brief.md), desta pasta: as decisões 1 a 15, as revisões R1 a R4 (que valem sobre a primeira rodada onde houver conflito) e os padrões P2 a P23. Também cumpre os requisitos da seção 6.2 de [`specs/concepts_brief_integracao_crm.md`](../concepts_brief_integracao_crm.md).
* **Normas:** [constituição](../constitution.md) (princípios P-xx e D-xx) e [convenções de desenvolvimento](../../docs/convencoes_de_desenvolvimento.md) (seções §xx). Violações já existentes, que não devem ser copiadas: [violações conhecidas](../violacoes-conhecidas.md) (Vn).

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

1. **O CRM não guarda nada.** Um tenant que contrata o módulo CRM vê um quadro com oportunidades inventadas ("Telhamar Construtora", "Logística Express"). Qualquer coisa que o usuário faz some ao recarregar a página. O módulo é cobrado no plano e não tem função.
2. **A integração CRM ↔ calculadora ↔ proposta depende disto.** A `proposta-no-funil` precisa de uma oportunidade real à qual o orçamento se ligue, de um status Ganho que dispare a proposta e de uma trava que impeça mexer na oportunidade enquanto a proposta corre. A `proposta-financeiro` também depende disso. Sem esta feature, nenhuma das duas pode começar.
3. **O rascunho do CRM tem lacunas que já foram encontradas.** O `docs/modulos/crm/overview.md` trata "Ganho" ao mesmo tempo como status e como etapa (a coluna "Fechado / Ganho" do mock). O motivo de perda é texto livre. O histórico não tem ator de sistema. E ele promete uma automação Ganho → contas a receber que entraria em conflito com a `proposta-financeiro` (brief da integração, achados A3, A8 e B13).
4. **Vendedor e Gestor não têm acesso a nada.** Os dois cargos existem em todo tenant, mas `TenantPermissionService::applyRoleDefaults` não dá permissão nenhuma a eles. Os padrões de cargo também só são aplicados no provisionamento, então um tenant que já existe não receberia as permissões novas sozinho.

O que pesa contra fazer assim:

- **Nada aparece na tela nesta feature.** Por R1, o kanban e a lista continuam no mock até a 003. O aceite da 002 é feito só por testes Pest. Até a 003 entrar, o backend existe e funciona, mas ninguém o usa pela interface.
- **O escopo é grande para uma feature:** 7 tabelas, CRUD de funis, etapas e motivos, as transições de status, as buscas de apoio, o cadastro rápido de contato, as métricas e o par de migrations de permissões. O plano de implementação é dividido em fases para que cada uma possa ser revisada sozinha.
- **Dois pontos de extensão nascem sem uso real.** `hasQuote()` e `isDeletable()` (R3) só ganham conteúdo na `proposta-no-funil`. Até lá, o bloqueio "tem orçamento ou proposta" não pode ser testado com dados reais.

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
  - Quem tem `crm.all_deals.view` (Administrador e Gestor) vê e altera todas.
  - As métricas seguem a mesma regra.
- **Transferência:** quem tem `crm.deal_owners.edit` troca o dono, desde que o novo dono tenha `crm.deals.edit`.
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
  * o histórico registra `reopened`, com o `won_at` anterior em `from_value`.

### J3: Perder com motivo e reabrir

* **Dado** uma oportunidade aberta.
* **Quando** o dono chama a Action de perda sem motivo, ou com o motivo de sistema `proposal_canceled`.
* **Então** a Action recusa: "Informe o motivo da perda.", ou "Este motivo é reservado ao sistema.". Nada é gravado.
* **Quando** ele a perde com o motivo "Preço" e a nota "Cliente achou caro".
* **Então** ela fica `lost`, com `lost_at`, o motivo e a nota gravados, e o histórico registra `lost` com a cópia do código e do nome do motivo. Reabrir a devolve à mesma etapa e limpa o motivo, a nota e o `lost_at`.

### J4: Trava e perda pelo sistema (contrato com a `proposta-no-funil`)

* **Dado** uma oportunidade ganha que foi travada pelo método de trava do service, com `locked_reason = "Gerenciada pela proposta nº 00012"`, e `trigger_type`/`trigger_id` apontando a proposta.
* **Quando** um usuário tenta editar, mover, excluir ou reabrir essa oportunidade.
* **Então** cada operação é recusada com "Esta oportunidade está travada: <motivo>.".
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
* **Quando** o Gestor tenta transferir para um usuário com cargo Cliente, que não tem `crm.deals.edit`.
* **Então** a transferência é recusada.

### J6: Tenant existente recebe as permissões e os padrões de cargo

* **Dado** um tenant já provisionado, com o módulo CRM, em que só o Administrador tem `crm.deals.view` e `crm.pipelines.view`.
* **Quando** o deploy roda `migrate` e depois `tenants:migrate`.
* **Então:**
  * o tenant recebe as 12 permissões novas;
  * o Administrador recebe todas, pelo `apply()`;
  * Gestor, Vendedor e Analista recebem os padrões da tabela "Padrões por cargo", porque não tinham nenhuma permissão `crm.*`;
  * o "Funil padrão", as quatro etapas e os seis motivos são criados;
  * rodar as migrations de novo não duplica nada.
* **E se** o Administrador já tinha dado `crm.deals.view` ao Vendedor na tela de cargos, o Vendedor não recebe nada a mais (R2).

### J7: Isolamento entre tenants

* **Dado** os tenants T1 e T2, cada um com oportunidades.
* **Quando** o service de leitura, as métricas, as buscas e as Actions rodam no contexto de T1, inclusive com o ID de uma oportunidade de T2.
* **Então** nada de T2 é lido nem alterado. O ID de T2 dá "não encontrado" em T1.

## Questões em aberto

- Nenhuma. As decisões do brief (1 a 15, R1 a R4, P2 a P23) cobrem as questões do brainstorm. As duas divergências encontradas na finalização (Actions e `$tenant->run`; cadastro rápido de contato) foram decididas pelo autor e estão no Plano técnico.

## Plano técnico

### Visão do fluxo

```text
 HTTP (rotas de escrita e buscas)          Leitura (sem rota nesta feature, R1)
          │                                              │
  Tenant*Controller ── FormRequest                CrmDealQueryService
          │   (permission:, Gate/Policy)      (quadro, lista, detalhe, métricas)
          ▼                                              │
  ┌───────────────────────────────┐                      │
  │ Services                      │◄─────────────────────┘
  │  CrmPipelineService           │
  │  CrmLossReasonService         │
  │  CrmDealService ──────────────┼──► CrmDealHistoryService (grava o histórico)
  │  CrmActivityService           │
  │  CrmLookupService             │
  │ Actions (app/Actions/Crm)     │
  │  WinCrmDealAction             │  ◄── a proposta-no-funil chama/estende
  │  LoseCrmDealAction            │  ◄── a proposta-no-funil chama com source=system
  │  ReopenCrmDealAction          │
  └───────────────┬───────────────┘
                  ▼
   banco do tenant: crm_pipelines, crm_stages, crm_loss_reasons, crm_deals,
                    crm_deal_items, crm_activities, crm_deal_histories
```

Toda escrita segue a ordem `$tenant->run(` → `DB::transaction(` (convenções §5.2). Toda escrita numa oportunidade existente a trava com `lockForUpdate` e confere de novo o status e a trava dentro da transação (P18). Nenhuma escrita desta feature envia e-mail, despacha job ou mexe em arquivo, então não há efeito para mandar para depois do commit (P-03).

### Decisões do autor

As decisões estão no [`concepts_brief.md`](concepts_brief.md). Este plano as aplica assim:

| Origem | Onde está no plano |
| --- | --- |
| Decisões 1 e R1 (só backend; as telas seguem no mock) | "Contrato com a 003" e "Rotas e permissões" |
| Decisões 2, P14 e P15 (entidades, valor e itens) | "Banco do tenant" e "Valor da oportunidade" |
| Decisões 3, 5 e 6, R4, P7 e P8 (status, reabertura e trava) | "Estados e matriz de ações" |
| Decisões 4 e P22 (motivos) | "Banco do tenant" e "Catálogos" |
| Decisões 7 e 8, P10 e P21 (Actions e histórico) | "Actions e services" e "Histórico" |
| Decisões 9 e 10, R3 e P17 (ponto de extensão e exclusão) | "Contrato com a integração" |
| Decisões 12 e 13, P6 e P13 (visibilidade, transferência e buscas) | "Visibilidade" e "Rotas e permissões" |
| Decisão 14 e R2 (padrões de cargo) | "Permissões: central e tenant" |
| Decisão 15 e P19 (métricas) | "Métricas" |
| P11 e P20 (exclusão de catálogo e funil padrão) | "Catálogos" e "Dados de referência" |

**Um ajuste em relação ao brief (P10).** O brief diz que as Actions "não abrem `$tenant->run` por conta própria". Este plano segue as convenções §5.1, como já faz o `ConvertQuoteToProposalAction`: a Action recebe o `Tenant` e abre o `run`. Um `run` aninhado do mesmo tenant não faz nada (`Tenancy::initialize` retorna cedo quando o tenant já está inicializado, `vendor/stancl/tenancy/src/Tenancy.php:43-45`). Assim, a `proposta-no-funil` pode chamar as Actions de dentro do próprio `run` e da própria transação. O autor confirmou esta forma na finalização do rascunho (2026-12-09), em lugar do P10.

### Banco do tenant: estrutura

Sete tabelas novas em `database/migrations/tenant/`. O dinheiro é `unsignedBigInteger` em centavos, como o resto do tenant (`2026_10_28_100001`, `MoneyColumnsTest`; P-04).

**`crm_pipelines`**
- `id`; `name` string(100); `code` string(50) anulável e único (chave natural da migration, P20; `default` no "Funil padrão"; funis do usuário ficam com nulo); `is_default` boolean, padrão false; `timestamps`.
- Sem soft delete: um funil só pode ser excluído se não tiver nenhuma oportunidade (P11).

**`crm_stages`**
- `id`; `crm_pipeline_id`, FK `restrict`; `name` string(100); `order` unsignedSmallInteger; `probability` unsignedTinyInteger (0 a 100); `color` string(7) (`#rrggbb`); `timestamps`.
- Unique em (`crm_pipeline_id`, `order`). Sem soft delete (P11).

**`crm_loss_reasons`**
- `id`; `code` string(50) anulável e único (`price`, `competitor`, `deadline`, `withdrawal`, `proposal_canceled`, `proposal_deleted`; motivos criados pelo usuário ficam com nulo); `name` string(100); `is_system` boolean; `is_active` boolean, padrão true; `timestamps`.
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
- `loss_reason_code` e `loss_reason_name` anuláveis (cópia do motivo);
- `trigger_type` string(100) anulável e `trigger_id` unsignedBigInteger anulável;
- `created_at` (sem `updated_at`: o histórico não muda).
- Índice em (`crm_deal_id`, `created_at`).

**Enums novos** (`app/Enums/`): `CrmDealStatusEnum`, `CrmDealPriorityEnum` (com `label()` Baixa/Média/Alta), `CrmDealItemTypeEnum`, `CrmActivityTypeEnum` (com `label()`), `CrmDealHistoryEventEnum`, `CrmHistorySourceEnum` e `CrmTransitionRefusalEnum` (os códigos de recusa, com a mensagem em pt-BR).

**Models novos** (`app/Models/`, sem sufixo, P-12): `CrmPipeline`, `CrmStage`, `CrmLossReason`, `CrmDeal`, `CrmDealItem`, `CrmActivity` e `CrmDealHistory`, com casts em `casts()` e relações tipadas. O `CrmDeal` tem `scopeVisibleTo(User)`, `isLocked()`, `isOpen()`, `hasQuote()` e `isDeletable()`. O `Contact` ganha a relação `crmDeals()`. Os nomes levam o prefixo `Crm` porque o projeto já tem `Stage`, `StageService` e `CreateStageRequest`, que são das etapas da proposta.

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

`CrmDealService::recalculateTotal(CrmDeal $deal): void` é o único lugar que grava `total_value`. Ele roda na mesma transação de toda mudança de item, com a oportunidade travada. A regra:

```text
total_price do item = round(quantity × unit_price, meio para cima) − discount
                      (o desconto não pode passar do bruto da linha; validado no Form Request)
total_value          = soma de total_price dos itens
```

Na `proposta-no-funil`, esse método passa a somar também a parte de serviços do orçamento (`quote_service.amount`). Os serviços do orçamento nunca viram `crm_deal_items` (P14).

O `unit_price` padrão de um item de produto ou de serviço é o `sell_value` atual, e o usuário pode alterá-lo. O item livre exige nome e preço. Produto ou serviço inativo ou excluído não pode ser adicionado, mas um item que já existe continua com a sua cópia. Os tipos aceitos dependem dos módulos ativos: `products` para produto, `services` para serviço. O item livre é sempre aceito (P16).

### Estados e matriz de ações

Uma oportunidade tem `status` (`open`, `won`, `lost`) e, à parte, a trava (`locked_at`). A etapa não muda quando a oportunidade ganha ou perde (decisão 3).

```text
            Win (usuário)                 Lose (usuário ou sistema)
   open ───────────────────► won ───────────────────────────────┐
    │  ▲                      │ ▲                                │
    │  └──── Reopen ──────────┘ │ (só sem trava)                 ▼
    │                            └──────────────── lost ◄── Lose (usuário, de open)
    └──── Lose ─────────────────────────────────► lost
                                                   │
                     Reopen (só se o motivo não for de sistema e sem trava)
                                                   └──────► open
```

| Ação | `open` | `won` | `lost` | Travada | Quem |
| --- | --- | --- | --- | --- | --- |
| Editar campos e itens | sim | não | não | não | dono ou `all_deals` |
| Mover de etapa ou de funil | sim | não | não | não | dono ou `all_deals` |
| Ganhar | sim | — | não (reabrir antes) | não | dono ou `all_deals` |
| Perder (usuário) | sim | não | — | não | dono ou `all_deals` |
| Perder (sistema) | sim | sim | — | **sim** | só código (`source = system`) |
| Reabrir | — | sim | sim, se o motivo não for de sistema | não | dono ou `all_deals` |
| Excluir | sim | sim | sim | não (e `isDeletable()`) | dono com `crm.deals.delete`, ou `all_deals` com `crm.deals.delete` |
| Atividades | sim | sim | sim | sim | dono ou `all_deals` |
| Transferir | sim | sim | sim | sim | `crm.deal_owners.edit` |

"Dono ou `all_deals`" quer dizer: o usuário é o dono, ou tem `crm.all_deals.view`. Essa checagem fica na `CrmDealPolicy`. As regras de status e trava ficam no service e nas Actions, que recusam com `CrmDealTransitionException` (um código de `CrmTransitionRefusalEnum` e a mensagem em pt-BR). A policy também nega `update` e `delete` numa oportunidade travada (decisão 6). A trava não impede `addActivity` nem `transfer`.

Mover para uma etapa de outro funil é recusado. Trocar de funil é uma operação própria: a oportunidade vai para a primeira etapa (menor `order`) do funil novo (P7).

### Actions e services

**Actions** (`app/Actions/Crm/`). Todas recebem `Tenant` e abrem `run` + `transaction`, como o `ConvertQuoteToProposalAction`.

- `WinCrmDealAction::handle(int $dealId, User $actor, Tenant $tenant): CrmDeal`
  - Trava a oportunidade e confere que ela está aberta e sem trava.
  - Grava `won` e `won_at` e registra `won` no histórico.
  - É o gancho da `proposta-no-funil`, que vai editar esta Action para pedir a confirmação e criar a proposta (P10). Na 002, a Action não tem parâmetro de confirmação.
- `LoseCrmDealAction`:
  - `handle(int $dealId, int $lossReasonId, ?string $note, User $actor, Tenant $tenant): CrmDeal`, para o usuário. Exige um motivo ativo e que não seja de sistema.
  - `handleBySystem(int $dealId, string $systemCode, string $triggerType, int $triggerId, Tenant $tenant): CrmDeal`, para a `proposta-no-funil`. Aceita só códigos de sistema, passa pela trava, aceita `open` ou `won` e grava `source = system`, sem usuário.
- `ReopenCrmDealAction::handle(int $dealId, User $actor, Tenant $tenant): CrmDeal`
  - Recusa se a oportunidade estiver travada ou se o motivo for de sistema.
  - Zera `won_at` ou `lost_at`, o motivo e a nota, e guarda os valores anteriores no histórico (P19).

**Services** (`app/Services/`):

- `CrmDealService`: `store` (com os itens), `update`, `delete`, `moveToStage`, `changePipeline`, `transfer`, `storeItem`, `updateItem`, `deleteItem`, `recalculateTotal`, `lock` e `unlock`.
  - `lock(CrmDeal, string $reason, ?string $triggerType, ?int $triggerId)` e `unlock` declaram no PHPDoc que exigem contexto de tenant já inicializado e transação aberta. Quem chama é a `proposta-no-funil` (P-01, segunda forma).
- `CrmActivityService`: `store`, `update` (inclui concluir e desfazer a conclusão) e `delete`. Só o autor ou quem tem `crm.all_deals.view` edita ou exclui (P22).
- `CrmPipelineService`:
  - funis: `store`, `update`, `delete` e `setDefault`;
  - etapas: `storeStage`, `updateStage`, `deleteStage` e `reorderStages`.
  - A exclusão segue a P11 e recusa com `CrmCatalogInUseException`.
- `CrmLossReasonService`: `store`, `update`, `toggleActive` e `delete`. Motivos de sistema não podem ser editados, desativados nem excluídos (P22).
- `CrmDealHistoryService::record(...)`: chamado pelos outros services e pelas Actions, dentro da transação deles.
- `CrmLookupService`: `contacts`, `catalogItems` e `owners` (P13).
- `CrmDealQueryService`: `board`, `list`, `detail` e `metrics`. É o contrato da 003.
- `ContactService` ganha `storeQuick(array $data, Tenant $tenant): Contact` (P13), descrito em "Cadastro rápido de contato".

**Exceções novas** (`app/Exceptions/`): `CrmDealTransitionException` (recusa de transição ou de edição, com o código) e `CrmCatalogInUseException` (funil, etapa ou motivo em uso, funil padrão ou último funil).

### Histórico (P21)

| Evento | Quando | `from_value` → `to_value` |
| --- | --- | --- |
| `created` | criação | — → ID da etapa |
| `stage_changed` | mover de etapa | ID da etapa → ID da etapa |
| `pipeline_changed` | trocar de funil | ID do funil → ID do funil |
| `won` | Ganho | — → `won_at` |
| `lost` | perda | — → `lost_at` (com a cópia do motivo) |
| `reopened` | reabertura | `won_at`/`lost_at` anterior e status → `open` |
| `owner_changed` | transferência | ID do dono → ID do dono |
| `locked` / `unlocked` | trava | — → `locked_reason` |
| `deleted` | soft delete | — → — |

Mudança de item, de título, de prioridade ou de data não entra no histórico (P21).

### Visibilidade (decisão 12)

- `CrmDeal::scopeVisibleTo(User $user)`: sem `crm.all_deals.view`, filtra `user_id = $user->id`.
- O `CrmDealQueryService` aplica o escopo em toda leitura, inclusive nas métricas. As Actions e os services carregam a oportunidade e chamam a policy no controller, antes de chamar o service (`Gate::authorize`).
- A `CrmDealPolicy` (`view`, `update`, `delete`, `transfer`) é descoberta pelo nome do model.
- Uma oportunidade de outro dono responde 403. Uma oportunidade de outro tenant não existe no banco do tenant atual e responde 404 (J7).

### Métricas (decisão 15, P19)

`CrmDealQueryService::metrics(User $user, CrmPipeline $pipeline): array`, sempre por funil e com a visibilidade aplicada:

| Campo | Regra |
| --- | --- |
| `total_open_value` | soma de `total_value` das abertas |
| `won_this_month` | soma de `total_value` das ganhas com `won_at` no mês corrente |
| `active_deals_count` | quantidade de abertas |
| `conversion_rate` | ganhas ÷ (ganhas + perdidas) entre as fechadas nos últimos 90 dias, com uma casa decimal, ou `null` sem fechamentos |
| `closed_deals_count` | o denominador acima |

- O mês e os 90 dias são calculados em `America/Sao_Paulo` e convertidos para UTC na consulta. A aplicação roda em UTC (`config/app.php:68`).
- As perdas com motivo de sistema ficam fora do numerador e do denominador (P19).

### Catálogos (P11, P22)

- **Funil.**
  - Não pode ser excluído se tem oportunidade (de qualquer status, inclusive excluída), se é o padrão ou se é o último funil.
  - `setDefault` desmarca os outros na mesma transação, com `lockForUpdate` nos funis.
  - Criar um funil exige ao menos uma etapa.
- **Etapa.**
  - Não pode ser excluída se alguma oportunidade aponta para ela, nem se é a última etapa do funil.
  - `reorderStages` recebe a lista completa de IDs do funil e regrava `order` de 1 a N numa transação. Para não bater no unique, grava primeiro valores temporários.
- **Motivo.**
  - Os de sistema não podem ser editados, desativados nem excluídos.
  - Um motivo em uso não pode ser excluído, só desativado.
  - Um motivo desativado some da escolha, mas continua nas oportunidades que já o usam.

### Contrato com a integração (R3, R4, P10)

O que a `proposta-no-funil` vai usar, e o que ela muda:

| Item | Na 002 | Na `proposta-no-funil` |
| --- | --- | --- |
| `WinCrmDealAction::handle` | ganha sem confirmação | ganha parâmetro de confirmação e cria a proposta quando `hasQuote()` |
| `LoseCrmDealAction::handleBySystem` | pronto e testado | chamada ao cancelar ou excluir a proposta |
| `CrmDealService::lock` / `unlock` | prontos e testados | chamados no Ganho com proposta |
| `CrmDeal::hasQuote()` | devolve `false` | consulta `quotes.crm_deal_id` |
| `CrmDeal::isDeletable()` | `! isLocked()` | também `! hasQuote()` e sem proposta |
| `CrmDealService::recalculateTotal` | soma os itens | soma também `quote_service.amount` |
| `Contact::hasRemainingRoles()` | conta `crmDeals` não excluídas | — |

### Cadastro rápido de contato (P13)

`ContactService::storeQuick` é usado pela rota `tenant.crm.contacts.store`:

- Se já existe um contato ativo com o CPF/CNPJ, devolve esse contato sem alterá-lo.
- Se existe um contato excluído, usa o `restoreByDocument`, que restaura sem sobrescrever.
- Senão, cria o contato sem endereço.

A tabela `contacts` tem `email`, `phone` e `cell_phone` como NOT NULL (migration `create_contacts`). Decisão do autor na finalização do rascunho (2026-12-09):

- Uma migration nova torna só `cell_phone` anulável.
- O `email` continua NOT NULL e é obrigatório também no cadastro rápido. Assim, nenhum envio de e-mail do módulo Documentações recebe nulo: `ProposalService.php:345`, `ProposalCostItemService.php:154`, `ProposalTimelineService.php:260` e `AlertOverdueProposalStagesCommand.php:35`.
- O formulário rápido pede nome, tipo (PF ou PJ), CPF/CNPJ, e-mail e telefone. O celular é opcional.
- Os cadastros completos de cliente, fornecedor e funcionário continuam exigindo o celular (`StoreContactRequest`, sem mudança).
- Quem lê o celular já usa o telefone quando ele está vazio (`cell_phone ?: phone` em `ApplicantService.php:122` e `:153`, `SellerService.php:90` e `info.blade.php:50`).

O contato criado não ganha papel de cliente, fornecedor ou funcionário (P13).

### Buscas (P13)

| Rota | Permissão | Entrada | Saída (até 20 itens) |
| --- | --- | --- | --- |
| `tenant.crm.lookups.contacts` | `crm.deals.create` | `q` (nome ou documento, mínimo 3 caracteres) | `id`, `name`, `type`, `phone`, `email`, `document_masked` (`***.***.*89-01`) |
| `tenant.crm.lookups.catalog-items` | `crm.deals.edit` | `type` (`product/service`), `q` | `id`, `name`, `sell_value`, só os ativos e de módulo ativo |
| `tenant.crm.lookups.owners` | `crm.deal_owners.edit` | — | `id`, `name` dos usuários ativos com `crm.deals.edit` |

As três respondem JSON, como o `TenantApplicantLookupController`. O CPF/CNPJ completo nunca sai na busca (P-08).

### Contrato com a 003 (R1, P2, P3)

As rotas `tenant.crm.kanban` e `tenant.crm.list` e o `TenantCrmController` **não mudam** nesta feature. O `CrmDealQueryService` monta o que a 003 vai passar à tela, e os testes conferem o formato:

- **`board(User, ?int $pipelineId, Tenant)`** devolve `pipelines`, `stages`, `metrics` e `deals`:
  - `pipelines`: `id`, `name` e `is_default`, com o padrão primeiro;
  - `stages`: só as etapas do funil, por `order`: `id`, `crm_pipeline_id`, `name`, `order`, `probability` e `color`;
  - `deals`: só as abertas do funil, de `created_at` mais recente para a mais antiga, com os campos do mock (`id`, `title`, `contact_id`, `contact_name`, `contact_phone`, `user_id`, `user_name`, `crm_pipeline_id`, `crm_stage_id`, `total_value`, `status`, `priority`, `expected_close_date`, `created_at`) mais `priority_label`, `is_locked`, `locked_reason`, `items_count` e `activities_count`. Não traz `items` nem `activities` (P3).
- **`list(User, array $filters, Tenant)`**: a mesma estrutura, com `deals` paginado (25 por página) e os filtros `status`, `pipeline_id`, `user_id`, `crm_loss_reason_id` e `q` (título ou nome do contato). Acrescenta `won_at`, `lost_at` e `loss_reason_name`.
- **`detail(User, int $dealId, Tenant)`**: a oportunidade com `items`, `activities` (das mais recentes para as mais antigas, com `user_name`) e `histories`.
- Sem `pipeline_id`, vale o funil `is_default`.
- A prioridade vai como `low/medium/high` mais `priority_label`. A 003 troca o tipo TS (P2).

O seeder de desenvolvimento `CrmDealSeeder` recria as oportunidades do mock no "Funil padrão", usando os contatos e usuários fictícios do `TenantContactSeeder` e do `TenantUserSeeder`.

### Rotas e permissões (P-07, P6)

Todas ficam em `routes/tenant.php`, no grupo `Authenticate` + `RedirectProposalRestrictedUsersMiddleware`, junto das rotas atuais do CRM. São declaradas uma a uma (§8). As escritas respondem `redirect()->back()` com flash em pt-BR. Uma recusa de domínio vira erro de validação na chave `status` (P10).

| Método e caminho | Nome | Permissão |
| --- | --- | --- |
| POST `/crm/deals/store` | `tenant.crm.deals.store` | `crm.deals.create` |
| PUT `/crm/deals/{id}` | `tenant.crm.deals.update` | `crm.deals.edit` |
| DELETE `/crm/deals/{id}` | `tenant.crm.deals.destroy` | `crm.deals.delete` |
| PATCH `/crm/deals/{id}/stage` | `tenant.crm.deals.stage` | `crm.deals.edit` |
| PATCH `/crm/deals/{id}/pipeline` | `tenant.crm.deals.pipeline` | `crm.deals.edit` |
| PATCH `/crm/deals/{id}/win` | `tenant.crm.deals.win` | `crm.deals.edit` |
| PATCH `/crm/deals/{id}/lose` | `tenant.crm.deals.lose` | `crm.deals.edit` |
| PATCH `/crm/deals/{id}/reopen` | `tenant.crm.deals.reopen` | `crm.deals.edit` |
| PATCH `/crm/deals/{id}/owner` | `tenant.crm.deals.owner` | `crm.deal_owners.edit` |
| POST `/crm/deals/{id}/items/store` | `tenant.crm.deals.items.store` | `crm.deals.edit` |
| PUT `/crm/deals/{id}/items/{itemId}` | `tenant.crm.deals.items.update` | `crm.deals.edit` |
| DELETE `/crm/deals/{id}/items/{itemId}` | `tenant.crm.deals.items.destroy` | `crm.deals.edit` |
| POST `/crm/deals/{id}/activities/store` | `tenant.crm.deals.activities.store` | `crm.deals.edit` |
| PUT `/crm/activities/{id}` | `tenant.crm.activities.update` | `crm.deals.edit` |
| DELETE `/crm/activities/{id}` | `tenant.crm.activities.destroy` | `crm.deals.edit` |
| POST `/crm/pipelines/store` | `tenant.crm.pipelines.store` | `crm.pipelines.create` |
| PUT `/crm/pipelines/{id}` | `tenant.crm.pipelines.update` | `crm.pipelines.edit` |
| DELETE `/crm/pipelines/{id}` | `tenant.crm.pipelines.destroy` | `crm.pipelines.delete` |
| PATCH `/crm/pipelines/{id}/default` | `tenant.crm.pipelines.default` | `crm.pipelines.edit` |
| POST `/crm/pipelines/{id}/stages/store` | `tenant.crm.pipelines.stages.store` | `crm.pipelines.edit` |
| PATCH `/crm/pipelines/{id}/stages/reorder` | `tenant.crm.pipelines.stages.reorder` | `crm.pipelines.edit` |
| PUT `/crm/stages/{id}` | `tenant.crm.stages.update` | `crm.pipelines.edit` |
| DELETE `/crm/stages/{id}` | `tenant.crm.stages.destroy` | `crm.pipelines.edit` |
| POST `/crm/loss-reasons/store` | `tenant.crm.loss-reasons.store` | `crm.loss_reasons.create` |
| PUT `/crm/loss-reasons/{id}` | `tenant.crm.loss-reasons.update` | `crm.loss_reasons.edit` |
| PATCH `/crm/loss-reasons/{id}/toggle-active` | `tenant.crm.loss-reasons.toggle-active` | `crm.loss_reasons.edit` |
| DELETE `/crm/loss-reasons/{id}` | `tenant.crm.loss-reasons.destroy` | `crm.loss_reasons.delete` |
| POST `/crm/contacts/store` | `tenant.crm.contacts.store` | `crm.deals.create` |
| GET `/crm/lookups/contacts` | `tenant.crm.lookups.contacts` | `crm.deals.create` |
| GET `/crm/lookups/catalog-items` | `tenant.crm.lookups.catalog-items` | `crm.deals.edit` |
| GET `/crm/lookups/owners` | `tenant.crm.lookups.owners` | `crm.deal_owners.edit` |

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
- `CrmLookupRequest`.

### Permissões: central e tenant (P-05, R2)

**Migration central** (`seed_crm_write_permissions`), com query builder, idempotente por `name`, com `module_id` resolvido pelo slug `crm`. Ela insere 12 permissões:

| Permissão | Rótulo |
| --- | --- |
| `crm.deals.create` | Oportunidades (Criar) |
| `crm.deals.edit` | Oportunidades (Editar) |
| `crm.deals.delete` | Oportunidades (Excluir) |
| `crm.all_deals.view` | Oportunidades de todos (Visualizar) |
| `crm.deal_owners.edit` | Dono da oportunidade (Editar) |
| `crm.pipelines.create` | Funis (Criar) |
| `crm.pipelines.edit` | Funis (Editar) |
| `crm.pipelines.delete` | Funis (Excluir) |
| `crm.loss_reasons.view` | Motivos de perda (Visualizar) |
| `crm.loss_reasons.create` | Motivos de perda (Criar) |
| `crm.loss_reasons.edit` | Motivos de perda (Editar) |
| `crm.loss_reasons.delete` | Motivos de perda (Excluir) |

O `down()` remove só essas 12.

**Migration de tenant** (`sync_crm_write_permissions`), no modelo das convenções §9:
- chama `apply(forTenant(tenant()))`, que cria as permissões do plano e dá todas ao Administrador;
- depois chama `applyCrmRoleDefaults()`.
- O `down()` remove as 12 permissões pelo model `Permission`, como o modelo da §9 faz.

**Padrões por cargo.** O `TenantPermissionService` ganha:
- `crmRoleDefaults(): array`, uma única fonte da tabela abaixo;
- `applyCrmRoleDefaults(): void`, que concede os padrões só ao cargo que ainda não tem nenhuma permissão `crm.*`, e só as permissões que existem no tenant (o plano limita);
- o `applyRoleDefaults()` do provisionamento passa a incluir os mesmos padrões.

| Cargo | Padrão do CRM |
| --- | --- |
| Administrador | todas (pelo `apply()`) |
| Gestor | todas as 14 `crm.*` |
| Vendedor | `crm.deals.view/create/edit/delete`, `crm.pipelines.view` e `crm.loss_reasons.view` |
| Analista | o mesmo do Vendedor (mantém o `documents.*` que já tem) |

### Afastamentos de convenção

- **§9, "permissões padrão dos cargos são aplicadas só no provisionamento".** O `applyCrmRoleDefaults()` roda também numa migration de tenant, para levar os padrões aos tenants que já existem (R2). Para não desfazer um ajuste do administrador, ele só concede a um cargo sem nenhuma permissão `crm.*`. Vale só para as permissões `crm.*` desta feature.
- **§3, "FKs com `onDelete('cascade')`".** As FKs de oportunidade para funil, etapa, contato, dono e motivo são `restrict` (P11, P17), porque a cascata apagaria oportunidades fechadas junto com a etapa. Os itens de produto e de serviço usam `nullOnDelete`, porque guardam uma cópia. O `user_id` do histórico usa `nullOnDelete`. Os itens, as atividades e o histórico mantêm `cascade` para a oportunidade.

### Logs (P-08)

As falhas inesperadas nos controllers registram `Log::error` com a ação, o ID do tenant, o ID do registro e a classe da exceção, e nunca `getMessage()` (V8) nem o objeto da exceção (V9). As recusas de domínio não são registradas em log: elas já ficam no histórico quando mudam alguma coisa, e quando não mudam nada não há o que registrar.

### Deploy

1. `vendor/bin/sail artisan migrate`: a migration central insere as 12 permissões.
2. `vendor/bin/sail artisan tenants:migrate`: cria as 7 tabelas, o funil padrão e os motivos, e sincroniza as permissões e os padrões de cargo.
3. Rodar as duas de novo não muda nada (J6).

Não há produção. A verificação "por ambiente" roda só no Sail local.

### Riscos

- **O backend fica sem uso real até a 003.** Um erro no formato das props só aparece quando a 003 ligar a tela. Mitigação: teste de formato do `CrmDealQueryService` contra as chaves do tipo `CrmDeal` de `resources/js/types/crm/Deal.ts`, usado pelo mock.
- **Os padrões chegam parcialmente num tenant ajustado à mão (R2).** Um Vendedor com `crm.deals.view` dado na tela de cargos não recebe `create`. Risco aceito: o administrador completa na tela.
- **Concorrência.** Vale a última gravação nos campos comuns. Só as transições são protegidas pela trava de linha (P18).
- **`contacts.cell_phone` anulável.** Um contato criado pelo CRM fica sem celular. Os tipos TS que declaram `cell_phone: string` passam a receber `null` desses contatos, e as telas que o exibem mostram vazio. Quem lê o celular para contato já usa o telefone quando ele está vazio. O tipo TS é ajustado na 003.
- **A Ganha fica só leitura.** Corrigir um item depois do Ganho exige reabrir, o que mexe na métrica do mês. Risco aceito (P7).

## Alternativas avaliadas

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
* **Motivo da rejeição:** Rejeitada pelo autor. O `total_value` é sempre calculado (decisão 2, P14). Risco registrado: um vendedor pode criar um item livre fictício só para ter valor no funil.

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
* **Motivo da rejeição:** Rejeitada pelo autor: as duas são não-metas (decisão 11).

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
* **Motivo da rejeição:** Rejeitada pelo autor (P10).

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
* **Contra:** a 003 deixa de ser só frontend e passa a ter backend, com Form Requests, policy e testes. E o funil padrão continuaria sem como ser ajustado até lá.
* **Motivo da rejeição:** Rejeitada pelo autor. O CRUD fica na 002 e as telas de gestão na 003 (P12).

### Q: Rotas de leitura (quadro, lista e detalhe) já na 002

* **A favor:** o contrato da 003 seria testado também pela rota, e não só pelo service.
* **Contra:** trocar o `TenantCrmController` para os dados reais mostraria uma tela que perde o que o usuário faz, porque as ações seguem locais. Manter o mock e criar rotas paralelas duplicaria as rotas até a 003.
* **Motivo da rejeição:** Rejeitada pelo autor. As rotas de leitura entram com a 003 (R1), e o `CrmDealQueryService` é testado direto.

## Requisitos não-funcionais

- **Segurança e privacidade.**
  - Toda rota tem `permission:` (P-07), e a `CrmDealPolicy` aplica a regra do dono.
  - As buscas devolvem o CPF/CNPJ mascarado, e os logs não levam payload nem `getMessage()` (P-08).
  - O isolamento entre tenants é testado (J7, P-01).
- **Desempenho.**
  - O quadro carrega só as oportunidades abertas de um funil, sem itens nem atividades, com contagens por `withCount`.
  - A lista é paginada no servidor.
  - As métricas são quatro agregações por funil, cobertas pelos índices (`crm_pipeline_id`, `status`), (`user_id`, `status`) e `won_at`.
  - O volume esperado é de centenas a poucos milhares de oportunidades por tenant.
- **Implantação e reversão.**
  - Todas as migrations têm `down()`. O `down()` dos dados remove só o que criou e não tem uso.
  - Sem produção (só o Sail local), não há janela de deploy a coordenar.
  - Reverter as migrations de tenant apaga as tabelas do CRM com os dados de teste.

## Plano de implementação detalhado

A ordem abaixo é a de execução, em seis fases. Cada fase termina num ponto de checagem: os testes listados ali precisam passar antes da fase seguinte. Os comandos rodam via Sail (P-10), e os testes rodam por arquivo afetado (P-09). Nenhum arquivo em `resources/js/` muda (R1).

O nome das migrations usa a data de 2026-12-09 e uma sequência a partir de `100000`, depois das de `2026_12_04_*`. Os testes de tenant usam `sharedTenant()` e `$tenant->run()` e testam os services e as Actions direto, como o resto da suíte. Os testes de rota inspecionam as rotas registradas, como o `DocumentsRoutesTest`.

### Fase 1: banco e modelo

#### 1. `database/migrations/tenant/2026_12_09_100000_create_crm_pipelines_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_pipelines` como em "Banco do tenant: estrutura". `down()`: `dropIfExists`.
* **Por quê:** os funis (decisão 2).

#### 2. `database/migrations/tenant/2026_12_09_100001_create_crm_stages_table.php` (criar)

* **Tipo:** migration de tenant (estrutura).
* **Mudança:** cria `crm_stages`, com a FK `restrict` para `crm_pipelines` e o unique (`crm_pipeline_id`, `order`). `down()`: `dropIfExists`.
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
    | `reason_required` | Informe o motivo da perda. |
    | `system_reason` | Este motivo é reservado ao sistema. |
    | `inactive_reason` | Este motivo está desativado. |
    | `not_reopenable` | Esta oportunidade foi encerrada pelo cancelamento da proposta. Crie uma nova oportunidade. |
    | `not_closed` | Só uma oportunidade ganha ou perdida pode ser reaberta. |
    | `stage_mismatch` | A etapa não pertence ao funil da oportunidade. |
    | `owner_without_permission` | O novo dono não tem permissão para editar oportunidades. |
    | `not_deletable` | Esta oportunidade não pode ser excluída. |
    | `item_type_unavailable` | Este tipo de item não está disponível no seu plano. |
    | `catalog_item_unavailable` | Este produto ou serviço está inativo ou foi excluído. |

* **Por quê:** os estados e as recusas com código fixo (P10).

#### 10. `app/Models/CrmPipeline.php`, `CrmStage.php`, `CrmLossReason.php`, `CrmDeal.php`, `CrmDealItem.php`, `CrmActivity.php` e `CrmDealHistory.php` (criar)

* **Tipo:** models Eloquent, com `HasFactory` e casts em `casts()`.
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

#### 11. `app/Models/Contact.php` (alterar)

* **Mudança:** acrescenta `crmDeals(): HasMany`. No `hasRemainingRoles()`, acrescenta `->orWhereHas('crmDeals')`, que já ignora as oportunidades com soft delete.
* **Por quê:** um contato com oportunidade viva não é apagado pelo `deleteIfOrphaned()` (decisão 10, P17).

#### 12. `database/factories/CrmPipelineFactory.php`, `CrmStageFactory.php`, `CrmLossReasonFactory.php`, `CrmDealFactory.php`, `CrmDealItemFactory.php` e `CrmActivityFactory.php` (criar)

* **Tipo:** factories.
* **Mudança:**
  * O `CrmDealFactory` cria a oportunidade aberta, numa etapa do funil, com dono e contato de factory.
  * Estados: `won()`, `lost()` e `locked()`.
  * O `CrmDealItemFactory` tem os estados `custom()`, `product()` e `service()`.
* **Por quê:** os testes (convenções Laravel do projeto).

#### 13. `tests/Feature/MoneyColumnsTest.php` (alterar)

* **Mudança:** acrescenta ao dataset `['crm_deals', 'total_value']`, `['crm_deal_items', 'unit_price']`, `['crm_deal_items', 'discount']` e `['crm_deal_items', 'total_price']`.
* **Por quê:** P-04.

#### 14. `tests/Feature/CrmSchemaTest.php` (criar)

* **Casos:**
  * as sete tabelas existem;
  * a FK de `crm_deals.crm_stage_id` é `restrict` (apagar uma etapa com oportunidade lança `QueryException`);
  * `crm_deal_items.product_id` vira nulo quando o produto é apagado de vez;
  * rodar `seed_crm_defaults` duas vezes deixa um funil `default`, quatro etapas e seis motivos;
  * com outro funil já padrão, o funil novo nasce com `is_default = false`;
  * `Contact::hasRemainingRoles()` é `true` com uma oportunidade viva e `false` depois do soft delete dela.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmSchemaTest.php tests/Feature/MoneyColumnsTest.php`.

### Fase 2: permissões e padrões de cargo

#### 15. `database/migrations/central/2026_12_09_100000_seed_crm_write_permissions.php` (criar)

* **Tipo:** migration central, query builder, idempotente por `name` (P-05).
* **Mudança:**
  * `up()` lê o `id` do módulo `crm` pelo slug (se não existir, sai) e insere as 12 permissões com os rótulos do Plano técnico que ainda não existem.
  * `down()` apaga essas 12.
  * O PHPDoc corrige a referência antiga "P-14 / V-15" da migration `2026_10_28_100002`: o CRM passa a ter backend.
* **Por quê:** o catálogo central (P6).

#### 16. `app/Services/TenantPermissionService.php` (alterar)

* **Mudança:**
  * Acrescenta `crmRoleDefaults(): array<string, array<int, string>>`, que devolve a tabela "Padrões por cargo" por rótulo de cargo (Gestor, Vendedor, Analista).
  * Acrescenta `applyCrmRoleDefaults(): void`. Ele exige contexto de tenant, declarado no PHPDoc. Para cada cargo da tabela que existe e não tem nenhuma permissão começando por `crm.`, concede a interseção com as permissões existentes no tenant e limpa o cache do Spatie no fim.
  * O `applyRoleDefaults()` passa a mesclar `crmRoleDefaults()` nos padrões. A interseção com `$existing` já respeita o plano.
* **Por quê:** R2 e o afastamento da §9.

#### 17. `database/migrations/tenant/2026_12_09_100008_sync_crm_write_permissions.php` (criar)

* **Tipo:** migration de dados do tenant, pelo `TenantPermissionService` (P-05, R2).
* **Mudança:**
  * `up()`: se `tenancy()->initialized` for falso, sai. Depois chama `apply(forTenant(tenant()))` e `applyCrmRoleDefaults()`.
  * `down()`: apaga as 12 permissões com `Permission::whereIn('name', …)->delete()` e limpa o cache, como o modelo da §9.
* **Por quê:** levar as permissões e os padrões aos tenants que já existem (J6).

#### 18. `tests/Feature/CrmPermissionsTest.php` (alterar)

* **Mudança:**
  * Os dois testes que hoje esperam exatamente `['crm.deals.view', 'crm.pipelines.view']` passam a esperar as 14 permissões.
  * Novos casos:
    * a migration central é idempotente;
    * a de tenant dá todas as 14 ao Administrador e ao Gestor, e as seis da tabela ao Vendedor e ao Analista;
    * um Vendedor que já tinha `crm.deals.view` não recebe nada a mais;
    * um tenant sem o módulo CRM não recebe nenhuma `crm.*`;
    * rodar a migration duas vezes não duplica nada.
* **Por quê:** J6.

#### 19. `tests/Feature/TenantPermissionServiceTest.php` (alterar)

* **Mudança:** casos para `applyRoleDefaults()` no provisionamento (o Gestor e o Vendedor recebem os padrões do CRM) e para `applyCrmRoleDefaults()` com cargo já ajustado.
* **Por quê:** R2.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmPermissionsTest.php tests/Feature/TenantPermissionServiceTest.php`.

### Fase 3: domínio

#### 20. `app/Exceptions/CrmDealTransitionException.php` e `app/Exceptions/CrmCatalogInUseException.php` (criar)

* **Tipo:** exceções de domínio.
* **Mudança:**
  * `CrmDealTransitionException` recebe um `CrmTransitionRefusalEnum` e substituições opcionais, guarda o código em `public readonly CrmTransitionRefusalEnum $refusal` e usa `message()` como mensagem.
  * `CrmCatalogInUseException` recebe a mensagem em pt-BR: "Este funil tem oportunidades.", "O funil padrão não pode ser excluído.", "O tenant precisa ter ao menos um funil.", "Esta etapa tem oportunidades.", "O funil precisa ter ao menos uma etapa.", "Este motivo já foi usado: desative-o em vez de excluir." e "Motivos do sistema não podem ser alterados.".
* **Por quê:** as recusas com código fixo (P10, §5.3).

#### 21. `app/Services/CrmDealHistoryService.php` (criar)

* **Mudança:** `record(CrmDeal $deal, CrmDealHistoryEventEnum $event, ?User $actor, ?string $from = null, ?string $to = null, ?CrmLossReason $reason = null, ?string $triggerType = null, ?int $triggerId = null): CrmDealHistory`. O `source` é `system` quando `$actor` é nulo. Exige contexto de tenant e transação abertos, declarado no PHPDoc.
* **Por quê:** o histórico (P21).

#### 22. `app/Services/CrmPipelineService.php` (criar)

* **Mudança:** métodos com `Tenant $tenant` no fim e `run` + `transaction` (§5.1 e §5.2):
  * `store(array $data, Tenant): CrmPipeline`: cria o funil com as etapas de `$data['stages']`, com ao menos uma;
  * `update(int $id, array $data, Tenant)`: só o nome;
  * `delete(int $id, Tenant)`: regras da P11, contando as oportunidades com `withTrashed`;
  * `setDefault(int $id, Tenant)`;
  * `storeStage(int $pipelineId, array $data, Tenant)`: entra com `order = max + 1`;
  * `updateStage(int $id, array $data, Tenant)`: nome, probabilidade e cor;
  * `deleteStage(int $id, Tenant)`;
  * `reorderStages(int $pipelineId, array $stageIds, Tenant)`: exige exatamente as etapas do funil.
* **Por quê:** o CRUD de funis e etapas (P11, P12).

#### 23. `app/Services/CrmLossReasonService.php` (criar)

* **Mudança:** `store`, `update`, `toggleActive` e `delete`, com as regras da P22. Os motivos com `is_system` recusam com `CrmCatalogInUseException`.
* **Por quê:** o catálogo de motivos (decisão 4).

#### 24. `app/Services/CrmDealService.php` (criar)

* **Mudança:**
  * `store(array $data, User $actor, Tenant): CrmDeal`:
    * o dono é `$actor`, salvo se `$data['user_id']` vier e o ator tiver `crm.deal_owners.edit`; nesse caso o dono escolhido precisa ter `crm.deals.edit`;
    * a etapa é a informada (validada contra o funil) ou a primeira do funil;
    * os itens e o `recalculateTotal`, e o histórico `created`.
  * `update(int $id, array $data, User $actor, Tenant)`: título, prioridade, data e contato, só em `open` e sem trava.
  * `delete(int $id, User $actor, Tenant)`: recusa se `! isDeletable()`; grava `deleted` no histórico e faz soft delete.
  * `moveToStage(int $id, int $stageId, User $actor, Tenant)`: só `open` e sem trava, com etapa do mesmo funil; grava `stage_changed`. Mover para a mesma etapa não faz nada.
  * `changePipeline(int $id, int $pipelineId, User $actor, Tenant)`: vai para a primeira etapa do funil novo; grava `pipeline_changed` e `stage_changed`.
  * `transfer(int $id, int $newOwnerId, User $actor, Tenant)`: aceita qualquer status e trava; recusa `owner_without_permission`; grava `owner_changed`.
  * `storeItem`, `updateItem` e `deleteItem`: só `open` e sem trava. Validam o tipo contra os módulos ativos (`$tenant->hasModule(['products', 'services'])`, `app/Models/Tenant.php:84`, que o `HandleInertiaRequests` já usa) e o produto ou serviço contra `status` e soft delete. Chamam `recalculateTotal`.
  * `recalculateTotal(CrmDeal $deal): void`: a regra da P14 e da P15; exige transação aberta (PHPDoc).
  * `lock(CrmDeal $deal, string $reason, ?string $triggerType, ?int $triggerId): void` e `unlock(CrmDeal $deal, ?string $triggerType, ?int $triggerId): void`: exigem contexto e transação abertos (PHPDoc, P-01) e gravam `locked`/`unlocked`.
  * Toda escrita carrega a oportunidade com `lockForUpdate()` e confere de novo o status e a trava (P18).
* **Por quê:** o núcleo da oportunidade.

#### 25. `app/Services/CrmActivityService.php` (criar)

* **Mudança:**
  * `store(int $dealId, array $data, User $actor, Tenant)` aceita qualquer status e trava.
  * `update(int $id, array $data, User $actor, Tenant)` inclui `completed` (true grava `completed_at = now()`, false o limpa).
  * `delete(int $id, User $actor, Tenant)` faz soft delete.
  * Editar e excluir exigem ser o autor ou ter `crm.all_deals.view`. Caso contrário, lança `AuthorizationException`.
* **Por quê:** as atividades (P22).

#### 26. `app/Actions/Crm/WinCrmDealAction.php`, `app/Actions/Crm/LoseCrmDealAction.php` e `app/Actions/Crm/ReopenCrmDealAction.php` (criar)

* **Tipo:** Actions, no modelo do `ConvertQuoteToProposalAction`. A pasta `app/Actions/Crm/` é uma subpasta de uma pasta-base que já existe.
* **Mudança:** as assinaturas e as regras de "Actions e services" e da matriz de ações.
  * `LoseCrmDealAction::handleBySystem` busca o motivo pelo `code` e recusa um código que não seja `is_system`.
  * `ReopenCrmDealAction` recusa `not_closed`, `locked` e `not_reopenable`.
  * As três gravam o histórico pelo `CrmDealHistoryService`.
* **Por quê:** decisão 7, R4 e o contrato com a integração.

#### 27. `app/Policies/CrmDealPolicy.php` (criar)

* **Mudança:**
  * `view(User, CrmDeal)`: o dono, ou quem tem `crm.all_deals.view`.
  * `update`: `view` e não travada.
  * `delete`: `view`, não travada e `crm.deals.delete`.
  * `addActivity`: `view`.
  * `transfer`: `crm.deal_owners.edit`.
  * Descoberta pelo nome do model.
* **Por quê:** a visibilidade (decisão 12) e a trava na policy (decisão 6).

#### 28. `tests/Feature/CrmDealServiceTest.php` (criar)

* **Casos:**
  * J1 (criação, primeira etapa, cópia do item, total);
  * arredondamento com `quantity = 1,5` e `unit_price = 333`, que dá `total_price` 500;
  * desconto maior que o bruto recusado;
  * mover para etapa de outro funil recusado;
  * trocar de funil leva à primeira etapa;
  * editar, mover ou trocar item numa Ganha ou numa travada recusado com o código certo;
  * produto inativo recusado ao adicionar, e o item já existente mantido;
  * item de serviço recusado sem o módulo `services`;
  * a transferência para um usuário sem `crm.deals.edit` é recusada, e para um Vendedor é aceita, inclusive numa travada;
  * `lock` e `unlock` gravam o histórico com o gatilho;
  * excluir travada recusado, e excluir aberta grava `deleted`.

#### 29. `tests/Feature/CrmDealStatusActionsTest.php` (criar)

* **Casos:**
  * J2, J3 e J4;
  * a segunda chamada de Ganho lança `already_closed` e grava só um `won` no histórico;
  * perder sem motivo, com motivo de sistema ou com motivo desativado é recusado;
  * `handleBySystem` numa Ganha travada perde e mantém a trava, com `source = system`;
  * reabrir uma perdida por sistema é recusado;
  * reabrir zera `won_at` e guarda o anterior em `from_value`;
  * a Action chamada de dentro de `$tenant->run` e `DB::transaction` externos funciona, e o rollback externo desfaz o Ganho. Isso prova que ela pode ser usada pela `proposta-no-funil`.

#### 30. `tests/Feature/CrmPipelineServiceTest.php` (criar)

* **Casos:** P11 inteira (funil com oportunidade, funil padrão, último funil, etapa com oportunidade e última etapa); `setDefault` deixa um só padrão; `reorderStages` com lista incompleta recusado e com lista completa regravando 1 a N; motivos de sistema imutáveis; motivo usado só desativa.

#### 31. `tests/Feature/CrmDealPolicyTest.php` (criar)

* **Casos:** J5 na policy (dono, outro vendedor, Gestor); `update` negado em travada; `delete` sem `crm.deals.delete`; e atividade editada só pelo autor ou por quem tem `crm.all_deals.view`.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmDealServiceTest.php tests/Feature/CrmDealStatusActionsTest.php tests/Feature/CrmPipelineServiceTest.php tests/Feature/CrmDealPolicyTest.php`.

### Fase 4: leitura, buscas e contato rápido

#### 32. `app/Services/CrmDealQueryService.php` (criar)

* **Mudança:** `board`, `list`, `detail` e `metrics`, com as assinaturas e os formatos de "Contrato com a 003" e de "Métricas".
  * Todas aplicam `visibleTo`.
  * As contagens usam `withCount(['items', 'activities'])`, e o dono e o contato vêm com `with` de colunas.
  * O `detail` chama a policy `view` e lança `AuthorizationException` para uma oportunidade de outro dono.
* **Por quê:** o contrato da 003 (R1).

#### 33. `app/Services/CrmLookupService.php` (criar)

* **Mudança:** `contacts(string $q, Tenant)`, `catalogItems(CrmDealItemTypeEnum $type, string $q, Tenant)` e `owners(Tenant)`, com as saídas e o limite de 20 da seção "Buscas". A máscara do documento mostra só os quatro últimos dígitos.
* **Por quê:** os dados de apoio do Vendedor (P13).

#### 34. `database/migrations/tenant/2026_12_09_100009_make_contacts_cell_phone_nullable.php` (criar)

* **Tipo:** migration de tenant (estrutura) numa tabela de outro módulo (Cadastros).
* **Mudança:**
  * `up()` altera `contacts.cell_phone` para `string()->nullable()`, repetindo os outros atributos da coluna (§3).
  * `down()` preenche com `phone` os `cell_phone` nulos e volta a coluna para NOT NULL.
* **Por quê:** o cadastro rápido sem celular (P13, com a decisão do autor). O `email` não muda.

#### 35. `app/Services/ContactService.php` (alterar)

* **Mudança:** acrescenta `storeQuick(array $data, Tenant $tenant): Contact`, com a regra de "Cadastro rápido de contato". O documento é gravado só com dígitos (RN-CAD-01) e a criação é sem endereço. O método não muda `store` nem `update`.
* **Por quê:** P13.

#### 36. `database/seeders/CrmDealSeeder.php` (criar)

* **Tipo:** seeder de desenvolvimento (P-05, exceção).
* **Mudança:**
  * Cria os contatos fictícios do mock (Telhamar Construtora Ltda, Logística Express S.A. e os demais do `TenantCrmController`), por `ContactFactory` com esses nomes.
  * Cria dois usuários com o cargo Vendedor (Carlos Eduardo, Mariana Silva).
  * Cria as oportunidades do mock no "Funil padrão", com os itens livres e as atividades. Os itens de produto e serviço do mock viram itens livres, porque os IDs do mock não existem.
  * Roda com `vendor/bin/sail artisan tenants:seed --class=CrmDealSeeder` e depende da `seed_crm_defaults`.
* **Por quê:** decisão 1 (as oportunidades do mock viram seeder).

#### 37. `tests/Feature/CrmDealQueryServiceTest.php` (criar)

* **Casos:**
  * As chaves de `board` e `list` contêm todas as do tipo `CrmDeal` de `resources/js/types/crm/Deal.ts`, exceto `items` e `activities` (P3), mais `priority_label`, `is_locked`, `locked_reason`, `items_count` e `activities_count`. A lista de chaves esperadas fica escrita no teste.
  * O quadro traz só as abertas do funil, em ordem de `created_at` decrescente.
  * Sem `pipeline_id`, vale o padrão.
  * A lista pagina 25 e filtra por status, dono, motivo e busca.
  * Métricas: J5 (só as do dono); `won_this_month` na virada do mês às 23h30 de São Paulo (02h30 UTC do dia seguinte); conversão com perda de sistema excluída; `conversion_rate` nulo sem fechamentos.
  * J7: com dois tenants, `board`, `list` e `detail` em T1 não enxergam T2.

#### 38. `tests/Feature/CrmLookupServiceTest.php` (criar)

* **Casos:**
  * a busca de contatos mascara o documento e não devolve o CPF inteiro;
  * a busca de itens não traz inativos, excluídos nem itens de módulo inativo;
  * a de donos traz só quem tem `crm.deals.edit`;
  * `storeQuick` devolve o existente sem alterar, restaura o excluído sem sobrescrever e cria o novo sem endereço e sem celular (`cell_phone` nulo);
  * o contato criado não tem papel e não é apagado enquanto tiver oportunidade.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmDealQueryServiceTest.php tests/Feature/CrmLookupServiceTest.php`.

### Fase 5: HTTP

#### 39. `app/Http/Requests/StoreCrmDealRequest.php`, `UpdateCrmDealRequest.php`, `MoveCrmDealStageRequest.php`, `ChangeCrmDealPipelineRequest.php`, `LoseCrmDealRequest.php`, `TransferCrmDealRequest.php`, `StoreCrmDealItemRequest.php`, `UpdateCrmDealItemRequest.php`, `StoreCrmActivityRequest.php`, `UpdateCrmActivityRequest.php`, `StoreCrmPipelineRequest.php`, `UpdateCrmPipelineRequest.php`, `StoreCrmStageRequest.php`, `UpdateCrmStageRequest.php`, `ReorderCrmStagesRequest.php`, `StoreCrmLossReasonRequest.php`, `UpdateCrmLossReasonRequest.php`, `StoreCrmQuickContactRequest.php` e `CrmLookupRequest.php` (criar)

* **Tipo:** Form Requests, com `rules()` e `messages()` em pt-BR (P-11, §6).
* **Mudança:** as regras principais:
  * `title` obrigatório, até 150;
  * `priority` com `Rule::enum`;
  * `contact_id` e `crm_pipeline_id` existentes;
  * `crm_stage_id` opcional;
  * `items.*.item_type` com `Rule::enum`;
  * `product_id` obrigatório se o tipo for produto, `service_id` obrigatório se for serviço, os dois proibidos no item livre;
  * `quantity` numérico entre 0,01 e 99.999.999,99, com até duas casas;
  * `unit_price` e `discount` inteiros ≥ 0, com `discount` ≤ `round(quantity × unit_price)`, por `after()`;
  * `crm_loss_reason_id` obrigatório na perda, e `lost_note` até 500;
  * `color` no formato `#rrggbb`;
  * `probability` de 0 a 100;
  * o contato rápido com `type` em PF/PJ, `cpf_cnpj` com 11 ou 14 dígitos depois de tirar a máscara, `email` e `phone` obrigatórios e `cell_phone` opcional;
  * a busca com `q` de pelo menos 3 caracteres.
* **Por quê:** a validação na entrada (§6).

#### 40. Controllers novos (criar)

`app/Http/Controllers/TenantCrmDealController.php`, `TenantCrmDealStageController.php`, `TenantCrmDealStatusController.php`, `TenantCrmDealOwnerController.php`, `TenantCrmDealItemController.php`, `TenantCrmActivityController.php`, `TenantCrmPipelineController.php`, `TenantCrmStageController.php`, `TenantCrmLossReasonController.php`, `TenantCrmContactController.php` e `TenantCrmLookupController.php`.

* **Tipo:** controllers finos, com os services e as Actions por injeção (§5.3).
* **Mudança:**
  * Cada método carrega a oportunidade e chama `Gate::authorize` com a ability da policy, quando o recurso é uma oportunidade.
  * Depois chama o service ou a Action, com `tenant()` e `$request->user()`.
  * **Sucesso:** devolve `redirect()->back()->with('success', '<mensagem em pt-BR>')`.
  * **Recusa de domínio:** `CrmDealTransitionException` vira `ValidationException::withMessages(['status' => $e->getMessage()])`. `CrmCatalogInUseException` vira `back()->with('warning', …)`.
  * **Falha inesperada:** `Log::error('Erro ao <ação> no CRM', ['tenant' => tenant()->getTenantKey(), 'id' => $id, 'exception' => $th::class])` e `back()->with('error', …)` (P-08; sem V8 e V9).
  * O `TenantCrmContactController` devolve JSON `{contact: {id, name}}`, porque a 003 vai usá-lo dentro do formulário da oportunidade.
  * O `TenantCrmLookupController` devolve JSON, como o `TenantApplicantLookupController`.
* **Por quê:** as rotas de escrita e de busca.

#### 41. `routes/tenant.php` (alterar)

* **Mudança:**
  * Acrescenta as 31 rotas da tabela "Rotas e permissões", no grupo das rotas atuais do CRM, com os `use` dos controllers novos.
  * Troca o comentário "CRM (Prototipo Visual)" por "CRM: as telas seguem no mock até a 003-crm-funil-telas".
  * As duas rotas atuais não mudam.
* **Por quê:** P-07, R1.

#### 42. `tests/Feature/CrmRoutesTest.php` (criar)

* **Casos:** no modelo do `DocumentsRoutesTest`:
  * toda rota `tenant.crm.*` tem `Authenticate` e uma só `permission:crm.*`;
  * as escritas (POST, PUT, PATCH, DELETE) não usam `.view`;
  * a tabela de rotas e permissões do Plano técnico bate, nome a nome, com o que está registrado (o teste guarda a lista).

#### 43. `tests/Feature/CrmHttpTest.php` (criar)

* **Casos:** o controller é chamado direto, com um `Request` montado e `actingAs`, como no `TenantDriveControllerTest` (o projeto não usa testes HTTP pelo domínio):
  * um Vendedor cria uma oportunidade e recebe o redirect com flash;
  * perder sem motivo devolve erro em `status`, com a mensagem em pt-BR;
  * a oportunidade de outro dono responde 403;
  * as regras do `StoreCrmDealRequest` e do `StoreCrmDealItemRequest` (desconto maior que o bruto, tipo sem a coluna) recusam com a mensagem em pt-BR;
  * a busca de contatos responde JSON com o documento mascarado.
* **Por quê:** cobre a ligação entre a policy e o tratamento das exceções no controller, que os testes de service não cobrem. As regras dos Form Requests são testadas pelo `Validator`, como no `MoneyColumnsTest` (`moneyRequestValidator`). O `permission:` das rotas é coberto pelo `CrmRoutesTest`.

**Ponto de checagem:** `vendor/bin/sail artisan test --compact tests/Feature/CrmRoutesTest.php tests/Feature/CrmHttpTest.php`, e o comando de rotas sem permissão da §8, que não pode listar nenhuma `tenant.crm.*`.

### Fase 6: fechamento

#### 44. `specs/violacoes-conhecidas.md` (sem mudança prevista)

* **Mudança:** nenhuma. A feature não corrige nem cria violação. Se a revisão encontrar uma, ela entra aqui no mesmo commit (D-02, exceção a).

#### 45. `docs/modulos/crm/overview.md` (alterar, na conclusão)

* **Mudança:** reescrito para o estado real, por pedido do autor (P23):
  * modelo de dados, estados, matriz de ações, permissões e padrões de cargo;
  * o que ainda é mock (as telas, até a 003);
  * sai a automação Ganho → contas a receber, a baixa de estoque e o termo "itens da proposta comercial".
* **Por quê:** D-02, a pedido do autor.

#### 46. `docs/arquitetura/database_dictionary.md` e `docs/arquitetura/system_routes.md` (alterar, na conclusão, com pedido explícito)

* **Mudança:** as sete tabelas e as 31 rotas.
* **Por quê:** os documentos descritivos acompanham o código (D-01). Precisa de pedido explícito, que será feito ao autor na conclusão (D-02).

### Verificação

* **Formatação:** `vendor/bin/sail bin pint --dirty --format agent`.
* **Migrations:** `vendor/bin/sail artisan migrate` e `vendor/bin/sail artisan tenants:migrate` rodados duas vezes, sem erro e sem duplicar dados. Depois, `tenants:migrate-rollback` das migrations de tenant desta feature e `tenants:migrate` de novo.
* **Testes da feature:** os arquivos dos pontos de checagem, mais `CrmPermissionsTest`, `TenantPermissionServiceTest`, `MoneyColumnsTest`, `ClientServiceTest` (por causa de `hasRemainingRoles`), `StoreContactRequestTest` e `ContactDocumentTest` (por causa de `cell_phone`).
* **Suíte completa:** antes de integrar na `dev` e na `main` (P-09). Roda em segundo plano, porque leva horas neste ambiente.
* **Rotas:** `vendor/bin/sail artisan route:list --name=tenant.crm` mostra as 33 rotas (31 novas e 2 antigas), e o comando da §8 não lista nenhuma `tenant.crm.*`.
* **Seeder:** `vendor/bin/sail artisan tenants:seed --class=CrmDealSeeder` num tenant local, e o `CrmDealQueryService::board` devolve as oportunidades do mock.
* **Revisão:** cada fase passa pelo subagente `laravel-code-reviewer` antes de ser fechada.

---

*Rascunhado com o EGM.*
