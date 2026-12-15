# CRM: funil de vendas (backend) — Plano técnico

> Derivado de [`design.md`](design.md) em 2026-12-11 (convenções §15.4): Plano técnico (com Riscos e Afastamentos de convenção), Alternativas avaliadas e Requisitos não-funcionais. Não editar à mão; para mudar, muda-se o `design.md` e regeram-se os derivados. Em divergência, vale o `design.md`.

* **Status:** Aprovada
* **Normas:** [constituição](../constitution.md) (princípios P-xx e D-xx) e [convenções de desenvolvimento](../../docs/convencoes_de_desenvolvimento.md) (seções §xx). Violações já existentes, que não devem ser copiadas: [violações conhecidas](../violacoes-conhecidas.md) (Vn).
* **IDs:** `Pn` sem hífen (P2 a P23) é um padrão do [`concepts_brief.md`](concepts_brief.md); `P-nn` e `D-nn`, com hífen, são princípios da constituição.

---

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
