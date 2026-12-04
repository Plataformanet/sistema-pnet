# Serviços unificados: remoção do `BillableService`

* **Autor:** Eduardo Sousa
* **Status:** Rascunho
* **Data:** 2026-12-04
* **Origem:** [`specs/concepts_brief_integracao_crm.md`](../concepts_brief_integracao_crm.md), ponto 4 e decisão 12 (seção 6.3b)

---

## Visão geral

Hoje o sistema tem dois catálogos de serviços que não se conhecem:

- **Serviços** (`services`, módulo `services`): cadastro com categoria (`service_categories`), SKU, valor de custo (`cost_value`), valor de venda (`sell_value`), taxas, duração e status. É o catálogo que o rascunho do CRM (`docs/modulos/crm/overview.md`) usa nos itens de uma oportunidade.
- **Serviços cobrados** (`billable_services`, dentro de Documentações): cadastro próprio, com nome, descrição, preço (`price`) e "gera recibo" (`generates_receipt`). Ele é usado só pela calculadora de emolumentos: no orçamento (`quote_billable_service`), no "Vincular à proposta" e na conversão de orçamento em proposta, que copia cada serviço para uma linha `proposal_cost_items` do tipo `service`.

Esta feature remove o `BillableService` e faz orçamentos e propostas usarem o catálogo de Serviços, com o preço vindo de `sell_value`. O recibo por serviço deixa de existir. O módulo Documentações passa a exigir o módulo Serviços no plano.

É a primeira de quatro features da integração CRM ↔ calculadora ↔ proposta ↔ financeiro (brief, seção 6.1). Não depende do CRM. As features `proposta-no-funil` e `proposta-financeiro` vêm depois dela e contam com um catálogo único.

## O problema

1. **Cadastro em dobro.** Um tenant que vende "Assessoria documental" precisa cadastrá-la duas vezes: em Serviços, para o comercial e o CRM, e em Documentações, para o orçamento. Os dois preços podem divergir, e nada avisa.
2. **O CRM e a calculadora vão se encontrar.** Pela integração, todo orçamento da calculadora vira filho de uma oportunidade do CRM. Com dois catálogos, uma mesma oportunidade teria itens de `services` (do CRM) e de `billable_services` (do orçamento) sem relação entre si. O relatório de vendas por serviço, e depois o lançamento financeiro por item, não conseguiriam somar os dois.
3. **Código e permissões em dobro.** O `BillableService` tem model, service, controller, dois form requests, três telas, item de menu, permissões `documents.billable_services.*` e testes próprios: cerca de 40 arquivos para um cadastro que repete o de Serviços.

O que pesa contra a remoção:

- **O recibo por serviço some.** Hoje um serviço marcado com `generates_receipt` permite emitir recibo na aba Recibos da proposta (`ProposalCostItem::canGenerateReceipt`, `ReceiptService`). O `Service` não tem esse campo, e o autor decidiu não criá-lo (brief, decisão 12). A partir desta feature, quem emite recibo de serviço perde a função.
- **O plano fica mais caro para quem só usa Documentações.** Um tenant cujo plano tem Documentações e não tem Serviços passa a precisar dos dois. A migration corrige os planos e tenants que já existem, mas isso muda o produto vendido.
- **Os dados existentes são descartados.** O autor informou que só há dados de teste em dev (decisão 12). Se existir um tenant real com `billable_services`, esses dados se perdem.

## Metas

- Existe um único catálogo de serviços (`services`). Nenhuma tela, rota, permissão, tabela ou classe com `billable` sobra no código.
- O orçamento da calculadora (criar e editar) e o "Vincular à proposta" listam os serviços ativos (`services.status = true`) e usam `sell_value` como preço de tabela. O valor negociado por serviço, que existe hoje, continua existindo.
- A conversão de orçamento em proposta e o "Vincular à proposta" geram as linhas `proposal_cost_items` do tipo `service` a partir do `Service`, com o mesmo formato de hoje (nome, descrição e valor em centavos, P-04).
- Linhas do tipo `service` não permitem mais emitir recibo. Os recibos já emitidos continuam visíveis e baixáveis.
- O módulo Documentações declara a dependência do módulo Serviços. Uma migration idempotente corrige os planos e os tenants existentes (P-05), para que nenhum tenant com Documentações fique sem acesso a Serviços.
- As rotas de Documentações que listam serviços conferem a permissão certa (P-07), e os testes afetados são atualizados e passam (P-09).

## Não-metas

- **Criar `generates_receipt` em `services`.** Decisão do autor: o recibo por serviço acaba.
- **Migrar os `billable_services` existentes para `services`.** Decisão do autor: só há dados de teste.
- **Mudar a tela, as regras ou as permissões do módulo Serviços** (`/services/services/*`). Ela só passa a ser a fonte dos orçamentos.
- **Orçamento ligado ao CRM, proposta no funil e lançamentos no financeiro.** Ficam para as features `proposta-no-funil` e `proposta-financeiro`.
- **Mudar o visual das telas de orçamento e de proposta** (P-13). Só a origem da lista de serviços muda. O seletor de serviços continua com a mesma aparência.
- **Corrigir o `requires_modules` por ID em todos os módulos.** Esta feature só declara a dependência Documentações → Serviços e corrige o que essa dependência exige. Trocar o campo para slugs fica fora, salvo se o Plano técnico mostrar que não há outro jeito de declarar a dependência de forma estável entre ambientes.

## Questões em aberto

- Nenhuma por ora. As três questões do primeiro rascunho (uma ou duas versões, cópia ou referência nos itens do orçamento, serviço inativo no orçamento) foram decididas pelo autor e estão em "Decisões do autor neste draft", no Plano técnico.

## Jornadas críticas

### J1: Criar orçamento com serviço do catálogo

* **Dado** um tenant com Documentações e Serviços, e o serviço "Assessoria documental" ativo, com `sell_value` de R$ 800,00 (80000 centavos).
* **Quando** o usuário gera um orçamento na calculadora, escolhe esse serviço e negocia R$ 700,00.
* **Então** o orçamento grava uma linha em `quote_service` com `amount = 70000`. O PDF e o e-mail mostram "Assessoria documental — R$ 700,00". Se o valor não for informado, vale o `sell_value`.

### J2: Converter orçamento em proposta

* **Dado** um orçamento aberto cujos serviços estão todos ativos.
* **Quando** o usuário converte o orçamento em proposta.
* **Então** cada serviço vira uma linha `proposal_cost_items` do tipo `service`, com nome, descrição e valor negociado. Essa linha não permite emitir recibo.

### J3: Conversão bloqueada por serviço inativo ou excluído

* **Dado** um orçamento aberto com um serviço que depois foi inativado (`status = false`) ou excluído (soft delete).
* **Quando** o usuário tenta converter o orçamento em proposta.
* **Então** a conversão é recusada com a mensagem "O orçamento tem serviço inativo ou excluído: edite o orçamento e remova-o antes de gerar a proposta." Nada é gravado. O PDF do orçamento continua mostrando o serviço.

### J4: Editar orçamento com serviço inativo

* **Dado** o orçamento de J3.
* **Quando** o usuário abre a edição do orçamento.
* **Então** o seletor oferece só os serviços ativos, e o serviço inativo aparece entre os escolhidos, marcado como "inativo", até ser removido. Salvar com ele ainda no orçamento é aceito. Tentar adicionar um serviço inativo que ainda não estava no orçamento é recusado.

### J5: Tenant existente com Documentações e sem Serviços

* **Dado** um tenant cujo plano tem Documentações e não tem Serviços.
* **Quando** o deploy roda `migrate` e `tenants:migrate`.
* **Então** o plano passa a incluir Serviços, o módulo fica ativo no tenant, e as permissões `services.*` chegam ao banco do tenant pelo `TenantPermissionService`. O cargo Administrador recebe todas, pelo `apply()`. As permissões `documents.billable_services.*` deixam de existir.

## Plano técnico

### Visão do fluxo

```text
            ANTES                                        DEPOIS

 billable_services ──┐                        services (módulo Serviços)
   (Documentações)   │                           │  status, soft delete, sell_value
                     ▼                           ▼
 quote_billable_service ──► Quote         quote_service ──► Quote ──► PDF / e-mail
 proposal_billable_service ──► Proposal         │
 (só gravado, nunca lido)                       │  conversão / "Vincular à proposta"
                     │                           ▼
                     ▼                    CostItemsBuilder
              CostItemsBuilder                   │
                     │                           ▼
                     ▼                    proposal_cost_items (type = service)
 proposal_cost_items (type = service,     sem recibo
 generates_receipt copiado)
```

### Decisões do autor neste draft

1. **Itens do orçamento por referência.** O pivô `quote_service` (`quote_id`, `service_id`, `amount`) substitui `quote_billable_service`. Nome e descrição vêm do `Service` atual, com `withTrashed()`. Consequência aceita: renomear um serviço muda o texto do PDF reemitido de um orçamento antigo, e o valor negociado continua congelado no pivô.
2. **Serviço inativo ou excluído bloqueia a conversão.** O PDF e a edição continuam mostrando o serviço. A conversão em proposta é recusada até o usuário removê-lo do orçamento.
3. **Remoção em uma versão.** As tabelas `billable_services`, `quote_billable_service` e `proposal_billable_service` são apagadas na mesma entrega do código. O `down()` recria as tabelas vazias.

### Banco do tenant

Uma migration nova em `database/migrations/tenant/`, `replace_billable_services_with_services`, que faz, nesta ordem:

1. Cria `quote_service`: `id`; `quote_id` FK para `quotes`, `cascadeOnDelete`; `service_id` FK para `services`, `restrictOnDelete`; `amount` `unsignedBigInteger` em centavos (P-04); `unique(quote_id, service_id)`. É o mesmo formato de `quote_billable_service`, para o código mudar o mínimo.
2. Apaga `proposal_billable_service` e `quote_billable_service` (antes de `billable_services`, por causa das FKs) e, depois, `billable_services`. Os dados são descartados (decisão 12 do brief).
3. Remove a coluna `proposal_cost_items.generates_receipt`. Só as linhas do tipo `service` a preenchiam, pelo `CostItemsBuilder`. O `ProposalCostItemService` grava `false` nas linhas manuais, e o recibo delas vem de `cost_type.receipt_type`. Sem o recibo por serviço, a coluna não tem mais leitor.
4. `down()`: recria a coluna `generates_receipt` com `default(false)` e as três tabelas vazias, com o mesmo schema das migrations originais, e apaga `quote_service`.

O `restrictOnDelete` em `service_id` não atrapalha: o `Service` usa soft delete, então excluir pela tela não dispara a FK. A FK só impede um `forceDelete` de um serviço que esteja num orçamento.

### Banco central: módulo, plano e permissões

Uma migration nova em `database/migrations/central/`, `make_documents_require_services`, idempotente, só com query builder (P-05). Segue o padrão de `2026_10_28_100002_seed_crm_module_and_permissions.php`:

1. Apaga as permissões `documents.billable_services.{view,create,edit,delete}` da tabela central `permissions`.
2. Lê os IDs de `documents` e de `services` pelo **slug** e grava `modules.requires_modules = [id de services]` na linha de `documents`, se o ID ainda não estiver lá. O ID é resolvido em cada ambiente, na hora da migration. Assim o campo continua guardando IDs, como o `TenantService::resolveActivatableModules` espera, sem depender de o ID ser igual entre ambientes. Trocar o campo para slugs fica fora (não-meta).
3. Inclui `services` em todo plano que tem `documents` e ainda não tem `services` (`plan_modules`, `is_included = true`, `additional_price = 0`).
4. Ativa `services` (`tenant_modules`, `is_active = true`) em todo tenant que tem `documents` ativo e não tem `services`.
5. `down()`: tira o ID de `services` do `requires_modules` de `documents` e recria as quatro permissões no módulo `documents`. **Não** desfaz as linhas de `plan_modules` e `tenant_modules` criadas no `up()`: não há como separá-las das que já existiam, e removê-las tiraria Serviços de quem já tinha. Isso fica registrado no PHPDoc da migration.

Uma migration nova em `database/migrations/tenant/`, `sync_services_permissions_and_remove_billable`, segue o padrão de `2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php` e depende da migration central:

1. Sai sem fazer nada se `tenancy()->initialized` for falso.
2. Apaga do tenant as permissões `documents.billable_services.*`, pelo model `Permission` do tenant (como faz a migration do CRM).
3. Chama `TenantPermissionService::apply(forTenant(tenant()))`. Isso leva as permissões `services.*` ao tenant que acabou de ganhar o módulo, e o `apply()` já dá todas ao Administrador.
4. Limpa o cache do `PermissionRegistrar`.
5. `down()`: não recria as permissões `documents.billable_services.*` no tenant. Elas voltam pelo `tenants:sync-permissions` depois de reverter a migration central, como na migration do CRM.

Ordem de deploy (P-06): `migrate` (central) antes de `tenants:migrate`.

### Backend

- **Catálogo.** O `ServiceCatalogService` ganha dois métodos, que substituem os do `BillableServiceService`:
  - `options(Tenant $tenant, array $includeIds = [])`: serviços ativos e não excluídos, ordenados por nome, mais os de `$includeIds` mesmo se estiverem inativos ou excluídos (para a edição do orçamento, J4). Cada item expõe `id`, `name`, `description`, `price` (o `sell_value`) e `is_available` (ativo e não excluído).
  - `resolveSelection(array $selection, Tenant $tenant)`: o mesmo contrato do método atual (`array{service: Service, amount: int}`), com `sell_value` como valor padrão e `withTrashed()` na busca, para a edição de um orçamento com serviço inativo.
- **Validação.** Em `StoreQuoteRequest` e `AttachFeeEstimateRequest`, `services.*.id` passa a ser `Rule::exists('services', 'id')` com `status = true` e `deleted_at` nulo. Na edição (`UpdateQuoteRequest`), também é aceito um `id` que já está no `quote_service` daquele orçamento (J4). As mensagens continuam em pt-BR (P-11).
- **Model.** `Quote::services()` passa a ser `belongsToMany(Service::class, 'quote_service')->withPivot('amount')->withTrashed()`. Sai `Proposal::billableServices()`. `ProposalCostItem::canGenerateReceipt()` fica só com a regra do tipo `MANUAL` (`costType?->generatesReceipt()`), e qualquer outro tipo devolve `false`. Sai `generates_receipt` de `$fillable` e de `casts()`.
- **Conversão (J2, J3).** `ConvertQuoteToProposalAction`, depois de conferir o status, recusa a conversão se algum serviço do orçamento estiver com `status = false` ou `deleted_at` preenchido, com a exceção nova `QuoteHasUnavailableServicesException` (P-12) e a mensagem de J3. A chamada `$proposal->billableServices()->sync(...)` sai. O controller converte a exceção em flash de erro, como já faz com `QuoteNotOpenException`.
- **"Vincular à proposta".** O `AttachFeeEstimateToProposalAction` usa o `resolveSelection` novo, e sai o `syncWithoutDetaching`. Aqui o bloqueio de J3 é feito pela validação, porque a escolha é nova e só aceita serviços ativos.
- **`CostItemsBuilder`.** O PHPDoc passa a declarar `Service`, e sai a chave `generates_receipt` da linha do tipo `service`.
- **Controllers.** `TenantQuoteController` (`create` e `edit`) e `TenantProposalFeeEstimateController` passam a usar o `ServiceCatalogService::options()`. A prop `services` mantém o formato de hoje (`id`, `name`, `description`, `price`), sem `generates_receipt` e com `is_available`.
- **PDF e e-mail.** O `QuoteService` continua lendo `$quote->services` com `pivot->amount`, e não muda além do tipo.

### Contrato com o frontend

| Prop / campo | Antes | Depois |
| --- | --- | --- |
| `services[]` nas telas de orçamento (criar e editar) e em "Vincular à proposta" | `id`, `name`, `description`, `price`, `generates_receipt` | `id`, `name`, `description` (anulável), `price` (= `sell_value`), `is_available` |
| Serviço já escolhido num orçamento em edição | sempre disponível | pode vir com `is_available = false`: mostrar o selo "inativo" e não oferecê-lo para adicionar de novo |
| `ProposalCostItem.generates_receipt` (tipo TS em `Proposal.ts`, usado em `ReceiptsTab.vue`) | lido para as linhas não manuais | sai; só as linhas manuais com `cost_type.receipt_type` mostram o botão de recibo |
| Menu "Serviços cobrados" em Documentações | `documents.billable_services.view` | sai |

Visual (P-13): o seletor e as telas de orçamento ficam iguais. A única mudança visível é o selo "inativo" em J4, com os componentes de badge que já existem, nos modos claro e escuro.

### Remoções

Backend: `app/Models/BillableService.php`, `app/Services/BillableServiceService.php`, `app/Http/Controllers/TenantBillableServiceController.php`, `app/Http/Requests/StoreBillableServiceRequest.php`, `app/Http/Requests/UpdateBillableServiceRequest.php`, `database/factories/BillableServiceFactory.php` e as sete rotas `tenant.documents.billable-services.*` (`routes/tenant.php:422-428`). As três migrations antigas ficam: migration aplicada não é editada nem apagada (P-06).

Frontend: `resources/js/pages/tenant/documents/billable-services/**`, o item de menu em `TenantLayout.vue` e o tipo `BillableService` em `types/documents/Catalog.ts`.

### Permissões (P-07)

Nenhuma rota nova. As rotas de orçamento e de "Vincular à proposta" continuam com as permissões de hoje (`documents.itbi_calculator.*` e as de orçamento). A lista de serviços nessas telas é dado de apoio da própria tela, então o usuário não precisa de `services.services.view` para escolher um serviço no orçamento.

### Riscos

- **Renomear um serviço muda o PDF reemitido de orçamentos antigos** (decisão 1). Risco aceito pelo autor.
- **Rollback com perda de dados.** O `down()` recria tabelas vazias (decisão 3). Risco aceito: só há dados de teste.
- **Desativar Serviços com Documentações ativo.** O `requires_modules` só é conferido ao ativar um módulo. Se houver um caminho que desativa Serviços num tenant com Documentações, o orçamento fica sem catálogo. Esta feature não cria esse caminho e não bloqueia um que já exista. A verificação fica para a implementação, que deve registrar o resultado.
- **Recibo por serviço.** Quem emitia recibo de serviço perde a função (decisão 12 do brief). Os recibos já emitidos (`receipts`) continuam visíveis.

### Afastamentos de convenção

Nenhum.

## Alternativas consideradas

### Alternativa A: manter os dois catálogos

* **A favor:** nenhuma mudança, nenhum risco de deploy, o recibo por serviço continua.
* **Contra:** o cadastro em dobro continua, e a feature `proposta-no-funil` junta numa mesma oportunidade itens de `services` (CRM) e de `billable_services` (orçamento), sem relação entre si.
* **Motivo da rejeição:** Rejeitada pelo autor: o objetivo da integração é um catálogo único (ponto 4 do brief).

### Alternativa B: migrar os `billable_services` para `services`

* **A favor:** preserva o catálogo e os orçamentos que já existem (`price` → `sell_value`).
* **Contra:** o `Service` exige categoria, SKU único (`make_services_sku_unique`), `cost_value` e `fees`, que o `BillableService` não tem. Seria preciso criar uma categoria padrão e inventar SKU e custos.
* **Motivo da rejeição:** Rejeitada pelo autor: só há dados de teste, que podem ser descartados (decisão 12 do brief).

### Alternativa C: criar `generates_receipt` em `services`

* **A favor:** o recibo por serviço continua existindo.
* **Contra:** leva um campo de Documentações para o módulo Serviços, que passa a ter uma regra que só faz sentido para um módulo.
* **Motivo da rejeição:** Rejeitada pelo autor: o recibo por serviço deixa de existir (decisão 12 do brief).

### Alternativa D: itens do orçamento com cópia (`quote_items`)

* **A favor:** o PDF de um orçamento já enviado não muda quando o serviço é renomeado ou excluído.
* **Contra:** duplica nome e descrição e muda mais classes (conversão, PDF, e-mail).
* **Motivo da rejeição:** Rejeitada pelo autor: o pivô por referência (`quote_service`) troca o atual com o mínimo de mudança, e o valor negociado já fica congelado no pivô. O risco de o texto mudar no PDF reemitido foi aceito.

### Alternativa E: manter o serviço inativo e converter mesmo assim

* **A favor:** nada quebra, e é o comportamento de hoje com o `BillableService`.
* **Contra:** uma proposta pode nascer com um serviço que o tenant já não vende.
* **Motivo da rejeição:** Rejeitada pelo autor: a conversão é bloqueada até o serviço inativo ser removido do orçamento.

### Alternativa F: impedir no módulo Serviços a inativação de serviço em uso

* **A favor:** o caso do serviço inativo no orçamento não chega a existir.
* **Contra:** muda uma regra do módulo Serviços e faz esse módulo depender de Documentações.
* **Motivo da rejeição:** Rejeitada pelo autor: escolheu bloquear a conversão, sem mudar o módulo Serviços (decisão 2 do Plano técnico).

### Alternativa G: remover em duas versões

* **A favor:** o deploy da primeira versão pode ser revertido sem perder dados, porque as tabelas antigas só são apagadas na versão seguinte.
* **Contra:** tabelas mortas ficam no banco de cada tenant até a segunda versão, e é preciso lembrar dela.
* **Motivo da rejeição:** Rejeitada pelo autor: só há dados de teste, então uma versão basta.

### Alternativa H: trocar `requires_modules` de IDs para slugs

* **A favor:** a dependência fica estável entre ambientes sem resolver o ID na migration.
* **Contra:** muda `Module`, `TenantService` e os dados de todos os módulos, para resolver um problema que a migration contorna buscando o ID pelo slug.
* **Motivo da rejeição:** Rejeitada pelo autor ao aprovar as Não-metas: a migration resolve o ID pelo slug em cada ambiente (Plano técnico, banco central), e a troca do campo fica para uma feature própria, se for preciso.

## Requisitos não-funcionais

- **Isolamento (P-01, P-02):** toda leitura de `services` e `quote_service` roda dentro de `$tenant->run()`, como já fazem `ServiceCatalogService` e as Actions. Nenhum arquivo é criado ou apagado.
- **Dinheiro (P-04):** `quote_service.amount` é `unsignedBigInteger` em centavos. `sell_value` já é inteiro em centavos.
- **Efeitos após o commit (P-03):** nenhum efeito novo. O job do PDF e o e-mail da conversão continuam com `afterCommit()`.
- **Log (P-08):** nenhuma chamada `Log::` nova.
- **Deploy e rollback:** `migrate` antes de `tenants:migrate` (P-06). O rollback recria as tabelas antigas vazias (risco aceito, decisão 3).
- **Desempenho:** sem mudança. A lista de serviços do orçamento continua sendo uma consulta só, ordenada por nome.

## Plano de implementação detalhado

A ordem abaixo é a de execução. Comandos via Sail (P-10). Os testes da P-09 rodam por arquivo afetado.

### Banco central

#### 1. `database/migrations/central/2026_12_04_100000_make_documents_require_services.php` (criar)

* **Tipo:** migration central, query builder, idempotente (P-05).
* **Mudança:** `up()`: (1) apaga `permissions` com `name` em `documents.billable_services.{view,create,edit,delete}`; (2) lê `id` de `modules` com `slug = 'documents'` e `slug = 'services'`. Se algum faltar, sai sem fazer nada; (3) se o ID de `services` não estiver em `requires_modules` de `documents`, grava `requires_modules = [...atual, idServices]` (JSON); (4) insere em `plan_modules` (`is_included = true`, `additional_price = 0`) o módulo `services` para cada `plan_id` que tem `documents` e não tem `services`; (5) insere em `tenant_modules` (`is_active = true`, `activated_at = now()`) o módulo `services` para cada `tenant_id` com `documents` ativo e sem linha de `services`. `down()`: tira o ID de `services` do `requires_modules` de `documents` (`null` se ficar vazio) e recria as quatro permissões no módulo `documents`, com os `display_name` de `2026_10_06_173656_seed_core_permissions.php`. Não remove as linhas de `plan_modules` e `tenant_modules`. O PHPDoc explica o motivo.
* **Por quê:** a dependência Documentações → Serviços e a correção dos planos e tenants que já existem (J5).

### Banco do tenant

#### 2. `database/migrations/tenant/2026_12_04_100001_replace_billable_services_with_services.php` (criar)

* **Tipo:** migration de tenant (schema).
* **Mudança:** `up()`: cria `quote_service` (`id`; `quote_id` `foreignId` → `quotes`, `cascadeOnDelete`; `service_id` `foreignId` → `services`, `restrictOnDelete`; `amount` `unsignedBigInteger`; `unique(['quote_id', 'service_id'])`), sem timestamps, como o pivô atual. Depois `dropIfExists` de `proposal_billable_service`, `quote_billable_service` e `billable_services`, nessa ordem, e `dropColumn('generates_receipt')` em `proposal_cost_items`. `down()`: recria `billable_services`, `quote_billable_service` e `proposal_billable_service` com o schema das migrations `2026_10_01_100008`, `2026_10_01_300006` e `2026_10_01_200014`; recria `proposal_cost_items.generates_receipt` `boolean default(false)` depois de `service_description`; apaga `quote_service`.
* **Por quê:** catálogo único por referência (decisões 1 e 3), sem recibo por serviço.

#### 3. `database/migrations/tenant/2026_12_04_100002_sync_services_permissions_and_remove_billable.php` (criar)

* **Tipo:** migration de tenant (permissões), no padrão de `2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php`.
* **Mudança:** `up()`: sai se `! tenancy()->initialized`; apaga `Permission::whereIn('name', [...documents.billable_services.*])`; chama `TenantPermissionService::apply(forTenant(tenant()))`; limpa o cache do `PermissionRegistrar`. `down()`: só limpa o cache. O PHPDoc diz que as permissões voltam por `tenants:sync-permissions` depois de reverter a central.
* **Por quê:** levar `services.*` ao tenant que ganhou o módulo e tirar as permissões removidas (J5, P-05).

### Backend

#### 4. `app/Models/Quote.php` (alterar)

* **Mudança:** `services()` passa a ser `belongsToMany(Service::class, 'quote_service')->withPivot('amount')->withTrashed()`. Novo método `hasUnavailableServices(): bool`, verdadeiro se algum serviço carregado tiver `status = false` ou `deleted_at` preenchido. Troca o `use` de `BillableService` por `Service`.
* **Por quê:** o pivô novo (decisão 1) e a regra de J3 num lugar só.

#### 5. `app/Models/Proposal.php` (alterar)

* **Mudança:** remove `billableServices()` e o `use` de `BillableService`.
* **Por quê:** o pivô `proposal_billable_service` sai sem substituto (só recebia gravação e nunca era lido).

#### 6. `app/Models/ProposalCostItem.php` (alterar)

* **Mudança:** remove `generates_receipt` de `$fillable` e de `casts()`. `canGenerateReceipt()` passa a devolver `$this->type === CostItemTypeEnum::MANUAL && (bool) $this->costType?->generatesReceipt()`.
* **Por quê:** fim do recibo por serviço. A coluna sai na migration 2.

#### 7. `app/Models/Service.php` (alterar)

* **Mudança:** adiciona `HasFactory`; declara o tipo de retorno de `serviceCategory(): BelongsTo`; adiciona `scopeAvailable(Builder $query)` (`status = true`, e o soft delete já exclui os removidos) e `scopeOrdered(Builder $query)` (`orderBy('name')`); `isAvailable(): bool` (`status && ! trashed()`).
* **Por quê:** a lista do orçamento e a regra de J3/J4 precisam dessas consultas. A factory é usada pelos testes.

#### 8. `app/Services/ServiceCatalogService.php` (alterar)

* **Mudança:** novos métodos, com PHPDoc de array shape:
  * `options(Tenant $tenant, array $includeIds = []): Collection`, com itens `array{id: int, name: string, description: ?string, price: int, is_available: bool}`. Lista `Service::available()` unido a `Service::withTrashed()->whereKey($includeIds)`, ordenado por nome, sem repetir.
  * `resolveSelection(array $selection, Tenant $tenant): Collection<int, array{service: Service, amount: int}>`. Mesma lógica do `BillableServiceService::resolveSelection` (descarta ID inexistente, remove repetidos, valor padrão = `sell_value`), com `Service::withTrashed()`.
* **Por quê:** substitui o `BillableServiceService` nas telas e nas Actions.

#### 9. `app/Exceptions/QuoteHasUnavailableServicesException.php` (criar)

* **Mudança:** exceção de domínio no padrão de `QuoteNotOpenException`, com a mensagem padrão "O orçamento tem serviço inativo ou excluído: edite o orçamento e remova-o antes de gerar a proposta."
* **Por quê:** J3, com o sufixo de tipo (P-12) e a mensagem em pt-BR (P-11).

#### 10. `app/Actions/FeeCalculator/ConvertQuoteToProposalAction.php` (alterar)

* **Mudança:** depois do `match` de status, `if ($quote->hasUnavailableServices()) throw new QuoteHasUnavailableServicesException;`. Remove `$proposal->billableServices()->sync(...)`. O PHPDoc de `$selection` passa a citar `Service`.
* **Por quê:** J2 e J3.

#### 11. `app/Actions/FeeCalculator/AttachFeeEstimateToProposalAction.php` (alterar)

* **Mudança:** injeta `ServiceCatalogService` no lugar do `BillableServiceService` e usa `resolveSelection()`. Remove o `syncWithoutDetaching`.
* **Por quê:** catálogo único. O bloqueio de serviço inativo fica na validação (item 16).

#### 12. `app/Actions/FeeCalculator/CreateQuoteAction.php` e `app/Actions/FeeCalculator/UpdateQuoteAction.php` (alterar)

* **Mudança:** injetam `ServiceCatalogService` no lugar do `BillableServiceService`. O `sync` no `quote_service` continua com o mesmo formato `[service_id => ['amount' => ...]]`.
* **Por quê:** J1 e J4.

#### 13. `app/Services/FeeCalculator/CostItemsBuilder.php` (alterar)

* **Mudança:** o PHPDoc de `$services` passa a ser `iterable<int, array{service: Service, amount: int}>`. Sai a chave `generates_receipt` da linha `SERVICE`. `service_description` recebe `$item['service']->description`, que agora pode ser nulo. A coluna `proposal_cost_items.service_description` já é `nullable` (migration `2026_10_01_200012`).
* **Por quê:** catálogo único, sem recibo por serviço.

#### 14. `app/Services/ProposalCostItemService.php` (alterar)

* **Mudança:** remove `'generates_receipt' => false` da criação da linha manual (linha 45).
* **Por quê:** a coluna sai na migration 2.

#### 15. `app/Services/QuoteService.php` (alterar)

* **Mudança:** só o PHPDoc e os tipos, se citarem `BillableService`. A leitura de `$quote->services` com `pivot->amount` continua igual.
* **Por quê:** o PDF e o e-mail mantêm o formato.

#### 16. `app/Http/Requests/StoreQuoteRequest.php`, `app/Http/Requests/UpdateQuoteRequest.php` e `app/Http/Requests/AttachFeeEstimateRequest.php` (alterar)

* **Mudança:** `services.*.id` passa a ser `Rule::exists('services', 'id')->where('status', true)->whereNull('deleted_at')`. No `UpdateQuoteRequest`, a regra aceita também os IDs que já estão no `quote_service` do orçamento da rota (consulta em contexto de tenant, P-01). A mensagem `services.*.id.exists` passa a ser "Serviço inválido ou inativo."
* **Por quê:** J1, J4 e o bloqueio de J3 no "Vincular à proposta".

#### 17. `app/Http/Controllers/TenantQuoteController.php` (alterar)

* **Mudança:** injeta `ServiceCatalogService` no lugar do `BillableServiceService`. Em `create`, `services` = `options(tenant())`. Em `edit`, `options(tenant(), $quote->services->pluck('id')->all())`.
* **Por quê:** contrato do frontend (J1, J4).

#### 18. `app/Http/Controllers/TenantProposalFeeEstimateController.php` (alterar)

* **Mudança:** injeta `ServiceCatalogService`; `services` = `options(tenant())`.
* **Por quê:** "Vincular à proposta" com o catálogo único.

#### 19. `app/Http/Controllers/TenantConvertQuoteToProposalController.php` (alterar)

* **Mudança:** captura `QuoteHasUnavailableServicesException` como já captura `QuoteNotOpenException`, com `back()` e flash de erro com a mensagem da exceção.
* **Por quê:** J3.

#### 20. `routes/tenant.php` (alterar)

* **Mudança:** remove as sete rotas `tenant.documents.billable-services.*` (linhas 422-428) e o `use` do controller.
* **Por quê:** remoção do cadastro.

#### 21. Remoções (apagar)

* `app/Models/BillableService.php`
* `app/Services/BillableServiceService.php`
* `app/Http/Controllers/TenantBillableServiceController.php`
* `app/Http/Requests/StoreBillableServiceRequest.php`
* `app/Http/Requests/UpdateBillableServiceRequest.php`
* `database/factories/BillableServiceFactory.php`
* **Por quê:** a meta "nenhuma classe com `billable` sobra". As migrations antigas ficam (P-06).

#### 22. `database/factories/ServiceFactory.php` e `database/factories/ServiceCategoryFactory.php` (criar)

* **Mudança:** factory de `Service` com `service_category_id` de `ServiceCategory::factory()`, `name`, `sku` único, `cost_value`, `sell_value`, `fees` em centavos e `status = true`, mais os estados `inactive()` e `trashed()`. Factory de `ServiceCategory` com `name` e `status = true`. `ServiceCategory` ganha `HasFactory`.
* **Por quê:** os testes de J1 a J4 precisam criar serviços.

#### 22a. `app/Models/ServiceCategory.php` (alterar)

* **Mudança:** adiciona `HasFactory`.
* **Por quê:** item 22.

### Frontend (feito pela `frontend-senior`; contrato no Plano técnico)

#### 23. `resources/js/types/documents/FeeCalculator.ts` (alterar)

* **Mudança:** `BillableServiceOption` passa a se chamar `ServiceOption`, com `description: string | null` e `is_available: boolean` e sem `generates_receipt`. A exportação em `@/types` acompanha.
* **Por quê:** contrato novo.

#### 24. `resources/js/types/documents/Catalog.ts` (alterar)

* **Mudança:** remove a interface `BillableService`.
* **Por quê:** remoção do cadastro.

#### 25. `resources/js/types/documents/Proposal.ts` (alterar)

* **Mudança:** remove `generates_receipt` do tipo da linha de custo.
* **Por quê:** a coluna sai.

#### 26. `resources/js/pages/tenant/documents/proposals/components/ReceiptsTab.vue` (alterar)

* **Mudança:** a condição da linha 48 passa a ser `item.type === "manual" && !!item.cost_type?.receipt_type`.
* **Por quê:** fim do recibo por serviço. O botão some das linhas de serviço, e os recibos já emitidos continuam listados.

#### 27. `resources/js/pages/tenant/documents/fee-calculator/components/ServicePicker.vue` (alterar)

* **Mudança:** usa `ServiceOption`. Um serviço com `is_available = false` aparece só se já estiver escolhido, com o `Badge` "inativo", e não pode ser marcado de novo depois de desmarcado. O "selecionar todos" ignora os indisponíveis.
* **Por quê:** J4, com os componentes que já existem (P-13).

#### 28. `resources/js/pages/tenant/documents/quotes/components/QuoteForm.vue`, `quotes/create/Create.vue`, `quotes/edit/Edit.vue` e `fee-calculator/attach/AttachToProposal.vue` (alterar)

* **Mudança:** trocam `BillableServiceOption` por `ServiceOption` nas props.
* **Por quê:** contrato novo.

#### 29. `resources/js/layouts/tenant-layout/TenantLayout.vue` (alterar)

* **Mudança:** remove o item de menu "Serviços cobrados" (`documents.billable_services.view`, linhas 246-247).
* **Por quê:** remoção do cadastro.

#### 30. `resources/js/pages/tenant/documents/billable-services/**` (apagar)

* `create/Create.vue`, `edit/Edit.vue`, `list/List.vue`, `list/ActionDropdown.vue`, `list/columns.ts`.
* **Por quê:** remoção do cadastro.

### Testes (P-09)

#### 31. `tests/Feature/ServicesUnificationTest.php` (criar)

* **Casos:**
  * O catálogo central não tem `documents.billable_services.*`.
  * `documents.requires_modules` contém o ID de `services`.
  * Todo plano com `documents` tem `services`.
  * Um tenant com `documents` e sem `services`, depois da migration central, tem `services` ativo.
  * Rodar a migration central duas vezes não duplica linhas.
  * A migration de tenant leva as permissões `services.*` ao Administrador e apaga as `documents.billable_services.*` (no padrão de `CrmPermissionsTest`, com `sharedTenant()` e `$tenant->run()`).
  * As tabelas `billable_services`, `quote_billable_service` e `proposal_billable_service` e a coluna `proposal_cost_items.generates_receipt` não existem no tenant.

#### 32. `tests/Feature/QuoteFlowTest.php` (alterar)

* **Mudança:** troca `BillableService::factory()` por `Service::factory()` (com `sell_value`). Novos casos:
  * J1: valor padrão igual ao `sell_value` e valor negociado gravado em `quote_service`.
  * J2: a linha `service` da proposta não permite recibo (`canGenerateReceipt()` falso).
  * J3: a conversão com serviço inativo e com serviço excluído lança `QuoteHasUnavailableServicesException` e não cria proposta.
  * J4: o `UpdateQuoteRequest` aceita o serviço inativo que já estava no orçamento e recusa um serviço inativo novo.
  * O `StoreQuoteRequest` recusa um serviço inativo.

#### 33. `tests/Feature/FeeCalculatorTest.php` (alterar)

* **Mudança:** o caso da linha 200 passa a montar um `Service` e confere que a linha `SERVICE` do `CostItemsBuilder` não tem `generates_receipt`. Um caso novo do "Vincular à proposta" confere que o serviço inativo é recusado pelo `AttachFeeEstimateRequest`.

#### 34. `tests/Feature/CatalogServiceTest.php` e `tests/Feature/CatalogRequestTest.php` (alterar)

* **Mudança:** removem os datasets e casos de `BillableService` e `StoreBillableServiceRequest` (linhas 4, 12, 47, 115 e 116). Os outros catálogos ficam iguais.
* **Por quê:** a classe deixa de existir. Os casos são removidos junto com o código que testavam, e não há outro teste apagado.

#### 35. `tests/Feature/DocumentsRoutesTest.php` (sem mudança esperada)

* **Mudança:** nenhuma. Deve continuar passando sem as rotas removidas, porque percorre as rotas que existem.

### Documentação (na conclusão, §15.8)

#### 36. `docs/arquitetura/database_dictionary.md`, `docs/arquitetura/system_routes.md`, `docs/prd/00-visao-geral.md`, `docs/prd/01-cadastros.md`, `docs/prd/02-propostas.md`, `docs/prd/03-calculadora-emolumentos.md` e `docs/modulos/cadastros/catalogo.md` (alterar)

* **Mudança:** tirar `billable_services` e os dois pivôs, as rotas `/documents/billable-services/*` e o recibo por serviço. Incluir `quote_service` e a dependência Documentações → Serviços.
* **Por quê:** os documentos descritivos acompanham o código (D-01). A mudança é feita no commit `specs/001-servicos-unificados: Concluída`, depois do `egm-drift-report`, que é o pedido explícito da D-02 para esta feature.

### Verificação

* **Formatação:** `vendor/bin/sail bin pint --dirty --format agent`.
* **Testes afetados:** `vendor/bin/sail artisan test --compact tests/Feature/ServicesUnificationTest.php tests/Feature/QuoteFlowTest.php tests/Feature/FeeCalculatorTest.php tests/Feature/CatalogServiceTest.php tests/Feature/CatalogRequestTest.php tests/Feature/DocumentsRoutesTest.php tests/Feature/CrmPermissionsTest.php tests/Feature/TenantPermissionServiceTest.php tests/Feature/MoneyColumnsTest.php`.
* **Frontend:** `vendor/bin/sail npm run type-check` e `vendor/bin/sail npm run build`.
* **Varredura:** `grep -rni "billable" app database/factories routes resources/js tests` deve sair vazio. As migrations antigas em `database/migrations/tenant/2026_10_01_*` são a única exceção esperada fora dessa lista.
* **Visual (P-13):** orçamento novo, edição com serviço inativo (selo "inativo") e aba Recibos da proposta, nos modos claro e escuro.
* **Suíte completa:** antes de integrar na `main` (P-09).

---

*Rascunhado com EGM*
