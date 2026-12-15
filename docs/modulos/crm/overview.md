# Épico: Módulo de CRM (Funil de Vendas e Oportunidades)

---

## 1. Visão Geral do Recurso
*   **Nome do Épico:** Módulo de CRM: funil de vendas, oportunidades, itens e atividades
*   **Status:** backend implementado pela [`specs/002-crm-funil-vendas`](../../../specs/002-crm-funil-vendas/); as telas continuam com dados demonstrativos até a `003-crm-funil-telas`
*   **Módulo Associado:** CRM (slug `crm`), contratado pelo plano do tenant

### 1.1. Contexto de Negócio (Por que estamos fazendo isso?)
O CRM permite que cada empresa (tenant) acompanhe as oportunidades de venda num funil de etapas, do primeiro contato ao Ganho ou à Perda. Cada oportunidade é ligada a um contato do cadastro unificado (`contacts`), tem um dono (o vendedor responsável), itens de produto, de serviço ou livres que formam o valor, uma linha do tempo de atividades e um histórico das mudanças de etapa, de funil, de dono e de status.

O CRM não gera lançamento financeiro, não baixa estoque e não cria proposta. A ligação com o orçamento e a proposta (Documentações) fica para a feature `proposta-no-funil`, que usará os pontos de extensão descritos em 2.8.

### 1.2. Atores Envolvidos (Quem usa?)
As permissões são `crm.*` e só existem no tenant cujo plano inclui o módulo CRM. Padrões por cargo, aplicados no provisionamento e, nos tenants que já existiam, pela migration `sync_crm_write_permissions` (só ao cargo que ainda não tinha nenhuma `crm.*`):

| Cargo | Padrão do CRM |
| :--- | :--- |
| Administrador | todas as 15 `crm.*` |
| Gestor | todas as 15 `crm.*` |
| Vendedor | `crm.deals.view/create/edit/delete`, `crm.pipelines.view` e `crm.loss_reasons.view` |
| Analista | o mesmo do Vendedor (mantém as permissões de Documentações) |

Os cargos externos (Parceiro, Cliente e Vendedor do imóvel) não entram no CRM: o `RedirectProposalRestrictedUsersMiddleware` os manda para a lista de propostas.

---

## 2. Regras de Negócio e Requisitos Funcionais

### 2.1. Funis e etapas
1.  Cada tenant tem um ou mais funis (`crm_pipelines`), cada um com etapas ordenadas (`crm_stages`), com probabilidade (0 a 100) e cor.
2.  A migration `seed_crm_defaults` cria, em todo tenant, o "Funil padrão" (`code = default`) com quatro etapas: Prospecção (10%), Qualificação (30%), Orçamento enviado (60%) e Negociação (80%).
3.  Sempre há um funil padrão. Ele não pode ser excluído nem desativado; marcar outro como padrão desmarca os demais. Um funil inativo não pode virar padrão.
4.  O nome do funil e o do motivo de perda são únicos no tenant, conferidos só no Form Request (sem índice no banco). Criar um funil exige ao menos uma etapa (recusa em `stages`). Uma etapa nova entra no fim (`order = maior + 1`); a reordenação recebe a lista completa e regrava a ordem de 1 a N.
5.  Funil ou etapa com oportunidade (de qualquer status, inclusive excluída) não pode ser excluído, só desativado. Não se desativa um funil ou uma etapa com oportunidade aberta, nem a última etapa ativa do funil. Desativado, some do quadro e das opções de mover, mas continua nas oportunidades que já estão nele.

### 2.2. Oportunidades
1.  Toda oportunidade (`crm_deals`) tem contato, dono, funil, etapa, título, prioridade (`low`, `medium`, `high`: Baixa, Média, Alta) e data prevista de fechamento opcional. Nasce com `status = open`, na etapa escolhida (ativa e do funil escolhido) ou, sem etapa, na primeira etapa ativa do funil.
2.  O dono precisa ser um usuário ativo, não excluído e com `crm.deals.edit` (`User::scopeEligibleCrmOwners()`); um dono inválido é recusado em `user_id`. Escolher o dono na criação exige `crm.deal_owners.edit`: sem ela, o `user_id` enviado é ignorado, e o dono é quem cria. Transferir exige a mesma permissão, na rota. Mover para a mesma etapa, trocar para o mesmo funil ou transferir para o dono atual não faz nada.
3.  Visibilidade: sem `crm.all_deals.view` nem `crm.all_deals.edit`, o usuário só vê as próprias (`CrmDeal::scopeVisibleTo`). Alterar a oportunidade de outro dono exige `crm.all_deals.edit`, que inclui ver.
4.  Mover para etapa de outro funil ou inativa é recusado em `crm_stage_id`. Trocar de funil leva sempre à primeira etapa ativa do funil novo; funil inativo é recusado em `crm_pipeline_id`.
5.  A exclusão é lógica (soft delete) e grava o evento `deleted` no histórico.

### 2.3. Estados e trava
Uma oportunidade tem `status` (`open`, `won`, `lost`) e, à parte, a trava (`locked_at`, `locked_reason`). A etapa não muda no Ganho nem na Perda.

```text
   open ──── Ganhar ───► won
   open ──── Perder ───► lost
   won  ──── Perder ───► lost      (só o sistema)
   won  ──── Reabrir ──► open
   lost ──── Reabrir ──► open
```

| Ação | `open` | `won` | `lost` | Travada | Quem |
| :--- | :--- | :--- | :--- | :--- | :--- |
| Editar campos e itens, mover de etapa ou de funil | sim | não (`not_open`) | não (`not_open`) | não (`locked`) | dono ou `crm.all_deals.edit` |
| Ganhar | sim | não (`already_closed`) | não (`already_closed`) | não (`locked`) | dono ou `crm.all_deals.edit` |
| Perder (usuário) | sim, com motivo ativo e não de sistema | não (`already_closed`) | não (`already_closed`) | não (`locked`) | dono ou `crm.all_deals.edit` |
| Perder (sistema) | não (`not_won`) | sim | sem efeito se o motivo já é de sistema; senão não (`already_closed`) | sim | só código (`LoseCrmDealAction::handleBySystem`) |
| Reabrir | não (`not_closed`) | sim, com funil ativo (`inactive_pipeline`) | sim, se o motivo não é de sistema (`not_reopenable`) e o funil está ativo | não (`locked`) | dono ou `crm.all_deals.edit` |
| Excluir | sim, se `isDeletable()` (`not_deletable`) | idem | idem | não (`locked`) | dono ou `crm.all_deals.edit` |
| Incluir atividade, transferir | sim | sim | sim | sim | quem vê a oportunidade |
| Editar ou excluir atividade | sim | sim | sim | sim | o autor, ou `crm.all_deals.edit` |

*   A coluna "Quem" é a regra da `CrmDealPolicy`. A permissão da rota vale junto: `crm.deals.edit` para editar, mover, ganhar, perder, reabrir e mexer em atividades; `crm.deals.delete` para excluir; `crm.deal_owners.edit` para transferir (ver [`system_routes.md`](../../arquitetura/system_routes.md), seção 2.8).
*   Os códigos entre parênteses são de `CrmTransitionRefusalEnum`. A recusa é lançada como `CrmDealTransitionException` e chega à tela como flash `warning` com a mensagem em pt-BR.
*   A `CrmDealPolicy` decide só quem pode agir; o status e a trava são conferidos no service e nas Actions, dentro da transação, com a linha da oportunidade bloqueada (`lockForUpdate`).
*   Ao criar, mover, trocar de funil e reabrir, o funil e a etapa de destino são lidos com bloqueio compartilhado (`sharedLock`), e a exclusão e a desativação de etapa bloqueiam as etapas do funil (`lockForUpdate`). Assim, uma oportunidade não entra num funil ou numa etapa que está sendo desativado ao mesmo tempo.
*   Ao reabrir, `won_at` ou `lost_at`, o motivo e a nota são zerados; se a etapa estiver inativa, a oportunidade vai para a primeira etapa ativa do funil.
*   Nenhum fluxo destrava uma oportunidade. A trava (`CrmDealService::lock`) existe para a `proposta-no-funil`.

### 2.4. Motivos de perda
1.  Perder exige um motivo (`crm_loss_reasons`) ativo e não de sistema, com nota opcional (até 500 caracteres).
2.  A migration `seed_crm_defaults` cria seis motivos: Preço, Concorrente, Prazo e Desistência, do usuário; Proposta cancelada e Proposta excluída, de sistema.
3.  Motivos de sistema não podem ser editados, desativados nem excluídos, e só são usados pelo `handleBySystem`. Um motivo em uso só pode ser desativado: some da escolha, mas continua nas oportunidades que já o usam.

### 2.5. Itens e valor
1.  Uma oportunidade tem itens (`crm_deal_items`) de produto, de serviço ou livres. Produto e serviço só são aceitos com o módulo correspondente (`products`, `services`) ativo no tenant e com o item disponível (ativo e não excluído); o item livre é sempre aceito e exige nome e preço.
2.  O preço unitário padrão é o `sell_value` atual do produto ou serviço, e pode ser alterado. O item guarda uma cópia do nome e do preço, que não muda se o catálogo mudar.
3.  Limites por item: quantidade de 0,01 a 99.999,99, com duas casas; preço unitário e desconto de 0 a R$ 1.000.000,00. Um produto ou serviço com `sell_value` acima desse teto é recusado em `unit_price`.
4.  O valor é calculado só pelo `CrmDealService::recalculateTotal`, na mesma transação da mudança de item: bruto da linha = `MoneyHelper::lineGross(quantity, unit_price)` (arredondado meio para cima, sem float); `total_price` = bruto − desconto (o desconto não passa do bruto); `total_value` = soma dos `total_price`. Todos os valores são inteiros em centavos (P-04).

### 2.6. Atividades e histórico
1.  Atividades (`crm_activities`) dos tipos Ligação, Reunião, E-mail, Tarefa e Anotação, com descrição, vencimento opcional e conclusão (que pode ser desfeita). Exclusão lógica.
2.  O histórico (`crm_deal_histories`) registra `created`, `stage_changed`, `pipeline_changed`, `won`, `lost`, `reopened`, `owner_changed`, `locked` e `deleted`, com a origem (`user` ou `system`) e os valores como texto da época (nome da etapa, do funil, do dono, a cópia do motivo). Mudança de item, de título, de prioridade ou de data não entra no histórico.

### 2.7. Contato rápido e buscas
1.  O cadastro rápido (`ContactService::storeQuick`) pede nome, tipo (PF ou PJ), CPF/CNPJ (validado), e-mail e telefone; o celular é opcional e, sem ele, recebe o telefone. Se já existe contato ativo com o documento, devolve esse contato sem alterá-lo; se o documento é de um contato excluído, recusa em `cpf_cnpj`. O contato criado não ganha papel de cliente, fornecedor ou funcionário, e o CRM não exclui contatos.
2.  A busca de contatos acha por nome ou nome fantasia, ou pelo CPF/CNPJ exato (11 ou 14 dígitos). Não devolve documento, telefone nem e-mail.
3.  A busca de itens devolve só produtos ou serviços disponíveis e com o módulo ativo. A busca de donos devolve os donos válidos.
4.  Os trechos digitados nas buscas são escapados (`%`, `_` e `\`) antes do `LIKE`.
5.  Limites: as três buscas, 30 requisições por minuto (`crm-lookup`); o cadastro rápido, 10 por minuto (`crm-quick-contact`). A chave combina o domínio do tenant e o usuário.

### 2.8. Métricas e pontos de extensão
1.  Por funil, com a visibilidade aplicada e ignorando as excluídas: valor das abertas, valor ganho no mês corrente, quantidade de abertas, taxa de conversão (ganhas ÷ fechadas, com uma casa decimal, ou `null` sem fechamentos) e quantidade de fechadas. A conversão conta as fechadas desde o início do dia de 90 dias atrás. Mês e dias em `America/Sao_Paulo`. Perdas por motivo de sistema ficam fora da conversão.
2.  Leitura para as telas (`CrmDealQueryService`): o quadro traz só as abertas do funil, sem paginação; a lista pagina 25 por página, com os filtros `status` (padrão `open`), `pipeline_id`, `user_id`, `crm_loss_reason_id` e `q` (título ou nome do contato); o detalhe traz itens, atividades e histórico.
3.  Pontos de extensão para a `proposta-no-funil`: `WinCrmDealAction`, `LoseCrmDealAction::handleBySystem`, `CrmDealService::lock`, `CrmDeal::hasQuote()` (hoje `false`) e `CrmDeal::isDeletable()` (hoje `! isLocked()`).

---

## 3. Especificação Técnica e Modelagem (Banco do Tenant)

### 3.1. Dicionário de Dados
As sete tabelas estão em [`docs/arquitetura/database_dictionary.md`](../../arquitetura/database_dictionary.md), seção "Módulo CRM". Resumo das relações:

```mermaid
erDiagram
    CRM_PIPELINES ||--o{ CRM_STAGES : "etapas"
    CRM_PIPELINES ||--o{ CRM_DEALS : "crm_pipeline_id"
    CRM_STAGES ||--o{ CRM_DEALS : "crm_stage_id"
    CONTACTS ||--o{ CRM_DEALS : "contact_id"
    USERS ||--o{ CRM_DEALS : "user_id (dono)"
    CRM_LOSS_REASONS |o--o{ CRM_DEALS : "crm_loss_reason_id"
    CRM_DEALS ||--o{ CRM_DEAL_ITEMS : "itens"
    CRM_DEALS ||--o{ CRM_ACTIVITIES : "atividades"
    CRM_DEALS ||--o{ CRM_DEAL_HISTORIES : "histórico"
    PRODUCTS |o--o{ CRM_DEAL_ITEMS : "product_id"
    SERVICES |o--o{ CRM_DEAL_ITEMS : "service_id"
```

As FKs da oportunidade para funil, etapa, contato, dono e motivo são `restrict`, para que nada apague oportunidades fechadas. Itens, atividades e histórico são apagados em cascata com a oportunidade (só numa exclusão física). Um contato com oportunidade não excluída tem papel restante (`Contact::hasRemainingRoles()`): excluir o cliente, fornecedor ou funcionário remove só o papel.

---

## 4. Estrutura de Código no PNET

### 4.1. Backend (Laravel 13)
*   **Enums (`app/Enums/`):** `CrmDealStatusEnum`, `CrmDealPriorityEnum`, `CrmDealItemTypeEnum`, `CrmActivityTypeEnum`, `CrmDealHistoryEventEnum`, `CrmHistorySourceEnum` e `CrmTransitionRefusalEnum`.
*   **Models:** `CrmPipeline`, `CrmStage`, `CrmLossReason`, `CrmDeal`, `CrmDealItem`, `CrmActivity` e `CrmDealHistory`.
*   **Actions (`app/Actions/Crm/`):** `WinCrmDealAction`, `LoseCrmDealAction` (`handle` e `handleBySystem`) e `ReopenCrmDealAction`.
*   **Services:** `CrmDealService`, `CrmActivityService`, `CrmPipelineService`, `CrmLossReasonService`, `CrmDealHistoryService`, `CrmLookupService`, `CrmDealQueryService` (leitura: `board`, `list`, `detail` e `metrics`, o contrato das telas da 003) e `ContactService::storeQuick`.
*   **Policy:** `CrmDealPolicy` (`view`, `update`, `updateActivity` e `deleteActivity`).
*   **Exceções:** `CrmDealTransitionException` (recusa de estado, com o código) e `CrmCatalogRefusalException` (funil, etapa ou motivo que não pode ser excluído ou desativado).
*   **Controllers:** `TenantCrmDealController`, `TenantCrmDealStageController`, `TenantCrmDealStatusController`, `TenantTransferCrmDealController`, `TenantCrmDealItemController`, `TenantCrmActivityController`, `TenantCrmPipelineController`, `TenantCrmStageController`, `TenantCrmLossReasonController`, `TenantStoreCrmQuickContactController`, `TenantCrmLookupController` e `TenantCrmController` (telas, ainda com dados demonstrativos).
*   **Rotas:** 35 rotas `tenant.crm.*` em `routes/tenant.php`, listadas em [`docs/arquitetura/system_routes.md`](../../arquitetura/system_routes.md), seção 2.8. As escritas respondem `redirect()->back()` com flash em pt-BR; o cadastro rápido e as buscas respondem JSON.
*   **Seeder de desenvolvimento:** `CrmDealSeeder` (oportunidades de exemplo, idempotente).

### 4.2. Frontend (Vue 3 + Inertia v2 + Tailwind v4 + Shadcn)
As telas ainda são o protótipo visual, alimentado por dados demonstrativos fixos no `TenantCrmController`. Nenhuma delas chama as rotas de escrita. A ligação ao `CrmDealQueryService` e às rotas fica para a `003-crm-funil-telas`.
*   `resources/js/pages/tenant/crm/kanban/Kanban.vue` (quadro), rota `tenant.crm.kanban`
*   `resources/js/pages/tenant/crm/list/List.vue` (lista), rota `tenant.crm.list`
*   `resources/js/pages/tenant/crm/components/DealDetailDrawer.vue` e `DealFormModal.vue`

---

## 5. Cenários BDD de Teste e Aceite

### Cenário 1: Criação de oportunidade com itens
*   **Dado que** um Vendedor tem `crm.deals.create`
*   **Quando** cria uma oportunidade para si, com um contato, uma etapa ativa do funil e um item de produto e um livre
*   **Então** a oportunidade nasce `open`, com o evento `created` no histórico
*   **E** `total_value` é a soma dos `total_price` dos itens, em centavos.

### Cenário 2: Movimentação de etapa
*   **Dado que** uma oportunidade aberta e não travada está em "Prospecção"
*   **Quando** o dono a move para "Qualificação" (`tenant.crm.deals.stage`)
*   **Então** `crm_stage_id` muda e o histórico ganha `stage_changed` (Prospecção → Qualificação).

### Cenário 3: Perda e reabertura
*   **Dado que** uma oportunidade aberta
*   **Quando** o dono a perde sem motivo
*   **Então** a recusa é de validação em `crm_loss_reason_id` ("Informe o motivo da perda.")
*   **E**, com um motivo ativo do usuário, ela fica `lost`, com `lost_at` e o evento `lost`
*   **E** pode ser reaberta, voltando a `open`, com o status e a data anteriores no evento `reopened`.

### Cenário 4: Oportunidade de outro dono
*   **Dado que** um Vendedor sem `crm.all_deals.view`
*   **Quando** tenta alterar a oportunidade de outro dono
*   **Então** a policy recusa (403).
