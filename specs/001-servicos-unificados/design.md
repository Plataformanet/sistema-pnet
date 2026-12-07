# Serviços unificados: remoção do `BillableService`

* **Autor:** Eduardo Sousa
* **Status:** Aprovada
* **Data:** 2026-12-04 (revisado em 2026-12-07, rodadas 1 e 2)
* **Origem:** [`specs/concepts_brief_integracao_crm.md`](../concepts_brief_integracao_crm.md), ponto 4 e decisão 12 (seção 6.3b). O brief (6.1) previa uma tabela de foto `quote_items`. O autor escolheu `quote_service`, por referência, neste design (D1).
* **Normas:** [constituição](../constitution.md) (princípios P-xx e D-xx) e [convenções de desenvolvimento](../../docs/convencoes_de_desenvolvimento.md) (seções §xx). Violações já existentes, que não devem ser copiadas: [violações conhecidas](../violacoes-conhecidas.md) (Vn).

---

## Visão geral

Hoje o sistema tem dois catálogos de serviços que não se conhecem:

- **Serviços** (`services`, módulo `services`): cadastro com categoria (`service_categories`), SKU, valor de custo (`cost_value`), valor de venda (`sell_value`), taxas, duração e status. É o catálogo que o rascunho do CRM (`docs/modulos/crm/overview.md`) usa nos itens de uma oportunidade.
- **Serviços cobráveis** (`billable_services`, dentro de Documentações, menu "Serviços Cobráveis"): cadastro próprio, com nome, descrição, preço (`price`) e "gera recibo" (`generates_receipt`). Ele é usado só pela calculadora de emolumentos, em três lugares:
  - no orçamento, pelo pivô `quote_billable_service`;
  - no "Vincular à proposta";
  - na conversão de orçamento em proposta, que copia cada serviço para o pivô `proposal_billable_service` (só gravado, nunca lido) e para uma linha `proposal_cost_items` do tipo `service`.

"Vincular à proposta" liga um cálculo da calculadora, sem orçamento, a uma proposta que já existe. O usuário escolhe os serviços na hora, e eles viram linhas de custo da proposta (`AttachFeeEstimateToProposalAction`).

As linhas de custo de uma proposta (`proposal_cost_items`) podem ser de cinco tipos: `emolument`, `extra_fee`, `service`, `itbi` e `manual`. O recibo de uma linha `manual` depende do tipo de custo (`CostType`, com `receipt_type`), e isso não muda nesta feature.

Esta feature remove o `BillableService` e faz orçamentos e propostas usarem o catálogo de Serviços, com o preço vindo de `sell_value`. O recibo por serviço deixa de existir. O módulo Documentações passa a exigir o módulo Serviços no plano.

É uma das quatro features da integração CRM ↔ calculadora ↔ proposta ↔ financeiro (brief, seção 6.1):

1. `crm-funil-vendas`: o backend do CRM;
2. `servicos-unificados`: esta feature;
3. `proposta-no-funil`;
4. `proposta-financeiro`.

Esta feature não depende do CRM e pode correr em paralelo com a 1. A 3 depende da 1 e desta, e a 4 depende da 3. As features 3 e 4 contam com um catálogo único.

## O problema

1. **Cadastro em dobro.** Um tenant que vende "Assessoria documental" precisa cadastrá-la duas vezes: em Serviços, para o comercial e o CRM, e em Documentações, para o orçamento. Os dois preços podem divergir, e nada avisa.
2. **O CRM e a calculadora vão se encontrar.** Pela integração, todo orçamento da calculadora vira filho de uma oportunidade do CRM. Com dois catálogos, uma mesma oportunidade teria itens de `services` (do CRM) e de `billable_services` (do orçamento) sem relação entre si. O relatório de vendas por serviço, e depois o lançamento financeiro por item, não conseguiriam somar os dois.
3. **Código e permissões em dobro.** O `BillableService` tem 12 arquivos próprios (6 de backend e 6 de frontend), sete rotas, um item de menu e quatro permissões `documents.billable_services.*`, e é citado em outros 19 arquivos. Tudo isso para um cadastro que repete o de Serviços.

O que pesa contra a remoção:

- **O recibo por serviço some.** Hoje um serviço marcado com `generates_receipt` permite emitir recibo na aba Recibos da proposta (`ProposalCostItem::canGenerateReceipt`, `ReceiptService`). O `Service` não tem esse campo, e o autor decidiu não criá-lo (brief, decisão 12). A partir desta feature, quem emite recibo de serviço perde a função.
- **O tenant que só tinha Documentações passa a ter também o módulo Serviços, sem custo adicional** (`additional_price = 0`). Num plano que vendia Serviços como add-on pago e já incluía Documentações, Serviços passa a vir incluído, sem custo.
- **Os dados existentes são descartados.** O autor informou que só há dados de teste em dev (decisão 12). Isso é conferido antes do deploy (Verificação).

## Metas

- Existe um único catálogo de serviços (`services`). Nenhuma tela, rota, permissão, tabela ou classe de aplicação com `billable` sobra. As migrations, antigas e novas, ficam como histórico (P-06).
- O orçamento da calculadora (criar e editar) e o "Vincular à proposta" listam os serviços disponíveis (ativos e não excluídos) e usam `sell_value` como preço de tabela. O valor negociado por serviço, que existe hoje, continua existindo.
- A conversão de orçamento em proposta e o "Vincular à proposta" geram as linhas `proposal_cost_items` do tipo `service` a partir do `Service`, com o mesmo formato de hoje (nome, descrição e valor em centavos, P-04).
- Linhas do tipo `service` não permitem mais emitir recibo. Os recibos já emitidos continuam visíveis e baixáveis.
- O módulo Documentações declara a dependência do módulo Serviços. Uma migration idempotente corrige os planos e os tenants existentes (P-05), para que nenhum tenant com Documentações fique sem acesso a Serviços e todo plano com Documentações continue criando tenant novo.
- Nenhuma rota muda de permissão, e as rotas do cadastro antigo são removidas (ver Permissões, P-07). Os testes afetados são atualizados e passam (P-09).
- **Decisões de produto, em resumo:** itens do orçamento por referência ao serviço; serviço indisponível bloqueia a conversão em proposta; remoção numa versão só, com os dados antigos descartados (detalhes em "Decisões do autor", D1–D3).

## Não-metas

- **Criar `generates_receipt` em `services`.** Decisão do autor: o recibo por serviço acaba.
- **Migrar os `billable_services` existentes para `services`.** Decisão do autor: só há dados de teste.
- **Mudar a tela, as regras ou as permissões do módulo Serviços** (`/services/services/*`). Ela só passa a ser a fonte dos orçamentos.
- **Dar ao Analista as permissões `services.*`** (ver J5).
- **Orçamento ligado ao CRM, proposta no funil e lançamentos no financeiro.** Ficam para as features `proposta-no-funil` e `proposta-financeiro`.
- **Mudar o visual das telas de orçamento e de proposta** (P-13). Só a origem da lista de serviços muda. O seletor de serviços continua com a mesma aparência.
- **Mudar a busca que o seletor de serviços já tem, criar redirect das rotas antigas `/documents/billable-services/*` ou criar permissão nova para ver preços.**
- **Trocar `requires_modules` de IDs para slugs em todos os módulos.** Esta feature só declara a dependência Documentações → Serviços, resolvendo o ID pelo slug em cada ambiente (Plano técnico, banco central; Alternativa H, abaixo).

## Jornadas críticas

Neste documento, um serviço **disponível** é um serviço ativo (`status = true`) e não excluído (sem soft delete). A regra mora em `Service::scopeAvailable()` e `Service::isAvailable()`.

### J1: Criar orçamento com serviço do catálogo

* **Dado** um tenant com Documentações e Serviços, e o serviço "Assessoria documental" disponível, com `sell_value` de R$ 800,00 (80000 centavos).
* **Quando** o usuário gera um orçamento na calculadora, escolhe esse serviço e negocia R$ 700,00.
* **Então** o orçamento grava uma linha em `quote_service` com `amount = 70000`. O PDF e o e-mail mostram "Assessoria documental — R$ 700,00". Se o valor não for informado, vale o `sell_value`. O PDF usa só o `amount` do pivô. Mudar o `sell_value` não altera um orçamento que já existe.

### J2: Converter orçamento em proposta

* **Dado** um orçamento aberto cujos serviços estão todos disponíveis.
* **Quando** o usuário converte o orçamento em proposta.
* **Então** cada serviço vira uma linha `proposal_cost_items` do tipo `service`, com nome, descrição e valor negociado. Essa linha não permite emitir recibo.

### J3: Conversão bloqueada por serviço inativo ou excluído

* **Dado** um orçamento aberto com um serviço que depois foi inativado (`status = false`) ou excluído (soft delete).
* **Quando** o usuário tenta converter o orçamento em proposta.
* **Então** a conversão é recusada com a mensagem "O orçamento tem serviço inativo ou excluído. Remova esse serviço do orçamento antes de gerar a proposta." Nada é gravado. O PDF do orçamento continua mostrando o serviço. O bloqueio está na Action e vale para qualquer chamador, inclusive o Ganho da feature `proposta-no-funil`.

### J4: Editar orçamento com serviço inativo

* **Dado** o orçamento de J3.
* **Quando** o usuário abre a edição do orçamento.
* **Então:**
  * **Tela:** o seletor oferece os serviços disponíveis. O serviço indisponível aparece só enquanto estiver marcado, com o selo "inativo". Se for desmarcado, some da lista e não pode ser marcado de novo.
  * **Selecionar todos:** marcar todos marca os disponíveis e mantém os indisponíveis que já estavam marcados. Desmarcar todos limpa tudo, inclusive os indisponíveis, que somem da lista (é uma ação explícita do usuário). A caixa "todos" aparece marcada quando todos os disponíveis estão marcados.
  * **Validação:** salvar com o serviço indisponível ainda marcado é aceito. Tentar adicionar um serviço indisponível que ainda não estava no orçamento é recusado.
  * **Valor:** vale o que o formulário reenvia para o serviço indisponível. Se vier vazio, vale o `amount` já gravado no `quote_service`, e não o `sell_value`.

### J5: Tenant existente com Documentações e sem Serviços

* **Dado** um tenant cujo plano tem Documentações e não tem Serviços.
* **Quando** o deploy roda as migrations (seção Deploy).
* **Então:**
  * o plano passa a incluir Serviços, e o módulo fica ativo no tenant;
  * as permissões `services.*` chegam ao banco do tenant pelo `TenantPermissionService`, o service que cria no tenant as permissões dos módulos do plano. O cargo Administrador recebe todas, pelo `apply()`;
  * o Analista não recebe `services.*`. Quem cadastra serviços passa a ser o Administrador, ou um cargo a quem ele der a permissão na tela de cargos;
  * as permissões `documents.billable_services.*` deixam de existir.

## Questões em aberto

- Nenhuma. As três questões do primeiro rascunho (uma ou duas versões, cópia ou referência nos itens do orçamento, serviço inativo no orçamento) foram decididas pelo autor e estão em "Decisões do autor" (D1–D3), no Plano técnico. O tratamento do add-on de Serviços foi decidido na revisão r2 (banco central, passo 4).

## Plano técnico

### Visão do fluxo

Antes:

```text
billable_services (Documentações)
  │
  ▼
quote_billable_service ──► Quote
                           │ conversão
                           ├──► proposal_billable_service (só gravado, nunca lido)
                           ▼
                    CostItemsBuilder
                           │
                           ▼
        proposal_cost_items (type = service, generates_receipt copiado)
```

Depois:

```text
services (módulo Serviços: status, soft delete, sell_value)
  │
  ▼
quote_service ──► Quote ──► PDF / e-mail
                  │ conversão ("Vincular à proposta" chega aqui sem orçamento)
                  ▼
           CostItemsBuilder
                  │
                  ▼
   proposal_cost_items (type = service, sem recibo)
```

### Decisões do autor

- **D1. Itens do orçamento por referência.** O pivô `quote_service` (`quote_id`, `service_id`, `amount`) substitui `quote_billable_service`. Nome e descrição vêm do `Service` atual, com `withTrashed()`. Consequência aceita: renomear um serviço muda o texto do PDF reemitido de um orçamento antigo. O valor negociado continua congelado no pivô.
- **D2. Serviço indisponível bloqueia a conversão.** O PDF e a edição continuam mostrando o serviço. A conversão em proposta é recusada até o usuário removê-lo do orçamento.
- **D3. Remoção em uma versão.** As tabelas `billable_services`, `quote_billable_service` e `proposal_billable_service` são apagadas na mesma entrega do código. O `down()` recria as tabelas vazias.

### Módulos, planos e tenants

`plan_modules` diz o que o plano oferece: `is_included = true` para o módulo que vem no plano, e `is_included = false` com `additional_price` para um add-on. `tenant_modules` diz o que o tenant tem ativo, e é ele que decide o acesso.

- `Tenant::activeModules()` considera ativo o módulo com `is_active = true` e `expires_at` nulo ou futuro. O soft delete da linha **não** é filtrado, porque o `belongsToMany` não aplica `deleted_at` no pivô. O mesmo vale para `Plan::includedModules()`.
- `plan_modules` tem `unique(plan_id, module_id)`. `tenant_modules` não tem índice único, então um tenant pode ter mais de uma linha para o mesmo módulo.

A dependência entre módulos fica em `modules.requires_modules`, um array JSON de IDs. O `TenantService::store()` confere essa dependência quando cria o tenant (`resolveActivatableModules()`): todo módulo exigido por um módulo incluído no plano também precisa estar incluído (`is_included = true`). Hoje nenhum caminho do sistema ativa ou desativa um módulo avulso (`canActivateModule()` não tem chamador).

### Banco do tenant: estrutura

Uma migration nova em `database/migrations/tenant/`, `replace_billable_services_with_services`, que pode rodar de novo depois de uma falha no meio (cada DDL do MySQL faz commit implícito). Ela faz, nesta ordem:

1. Cria `quote_service`, se ainda não existir: `id`; `quote_id` FK para `quotes`, `cascadeOnDelete`; `service_id` FK para `services`, `restrictOnDelete`; `amount` `unsignedBigInteger` em centavos (P-04); `unique(quote_id, service_id)`. É o mesmo formato de `quote_billable_service`, para o código mudar o mínimo.
2. Apaga `proposal_billable_service` e `quote_billable_service` (antes de `billable_services`, por causa das FKs) e, depois, `billable_services`, com `dropIfExists`. Os dados são descartados (D3; brief, decisão 12).
3. Remove a coluna `proposal_cost_items.generates_receipt`, se ela existir. Quem a grava hoje é o `CostItemsBuilder`, nas linhas `service`, e o `ProposalCostItemService::storeManual`, que grava `false` nas linhas manuais. Sem o recibo por serviço, a coluna não tem mais leitor.
4. `down()`: recria a coluna `generates_receipt` com `default(false)` e as três tabelas vazias, com o mesmo schema das migrations originais, e apaga `quote_service`.

O `restrictOnDelete` em `service_id` não atrapalha: o `Service` usa soft delete, então excluir pela tela não dispara a FK. A FK só impede um `forceDelete` de um serviço que esteja num orçamento.

### Banco central: módulo, plano e permissões

Uma migration nova em `database/migrations/central/`, `make_documents_require_services`, idempotente, só com query builder (P-05). O `up()` faz, nesta ordem:

1. Apaga as permissões `documents.billable_services.{view,create,edit,delete}` da tabela central `permissions`. Esse passo não depende dos seguintes, para que um `tenants:sync-permissions` nunca recrie essas permissões.
2. Lê os IDs de `documents` e de `services` pelo **slug**. Se faltar algum, sai sem fazer mais nada.
3. Acrescenta o ID de `services` a `modules.requires_modules` da linha de `documents`, sem repetir e mantendo as dependências que já existem. O ID é resolvido em cada ambiente, na hora da migration, então o campo continua guardando IDs, como o `TenantService` espera.
4. **Planos.** Usa o mesmo critério do código: um plano tem Documentações quando tem uma linha de `documents` em `plan_modules`, com ou sem soft delete.
   - **Documentações incluído** (`is_included = true`):
     - sem linha de `services`: insere com `is_included = true` e `additional_price = 0`;
     - com a linha de `services` excluída (soft delete): restaura (`deleted_at = null`) com `is_included = true` e `additional_price = 0`;
     - com `services` como add-on (`is_included = false`): promove para `is_included = true` e `additional_price = 0`. Sem isso, o `resolveActivatableModules()` recusaria todo cadastro novo nesse plano;
     - com `services` já incluído: não muda.
   - **Documentações como add-on** (`is_included = false`):
     - sem linha de `services`: insere como add-on, com `is_included = false` e `additional_price = 0`. Assim, quem não compra Documentações não ganha Serviços;
     - com a linha de `services` excluída: restaura como add-on, com `additional_price = 0`;
     - com qualquer outra linha de `services`: não muda.
5. **Tenants.** Usa o critério de `Tenant::activeModules()`: Documentações está ativo no tenant quando alguma linha de `documents` tem `is_active = true` e `expires_at` nulo ou futuro, com ou sem soft delete. Para cada tenant assim, a migration só mexe se **nenhuma** linha de `services` dele estiver ativa pelo mesmo critério:
   - sem linha de `services`: insere ativa (`is_active = true`, `activated_at = now()`);
   - com linhas de `services`: reativa a de maior `id`, com `is_active = true`, `expires_at = null` e `deleted_at = null`.

   Uma linha de `services` ativa, inclusive com validade futura, não muda.

`down()`: tira o ID de `services` do `requires_modules` de `documents` e recria as quatro permissões que faltarem no módulo `documents`. **Não** desfaz as mudanças em `plan_modules` e `tenant_modules`: não há como separá-las do que já existia, e removê-las tiraria Serviços de quem já tinha. Isso fica registrado no PHPDoc da migration.

### Banco do tenant: permissões

Uma migration nova em `database/migrations/tenant/`, `sync_services_permissions_and_remove_billable`. Ela faz o mesmo que a migration do CRM (`2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php`), mas **sem** os models `Permission` e `Role` do Spatie, porque aquela migration está na violação V6 (P-05, D-01):

1. Sai sem fazer nada se `tenancy()->initialized` for falso.
2. Apaga do tenant as permissões `documents.billable_services.*` com `DB::table('permissions')`. As ligações em `role_has_permissions` saem pela FK em cascata das tabelas do Spatie.
3. Reaplica as permissões do plano com o `TenantPermissionService` (`apply()` com o resultado de `forTenant()`). Isso leva as permissões `services.*` ao tenant que acabou de ganhar o módulo, e o `apply()` já dá todas ao Administrador.
4. Limpa o cache do `PermissionRegistrar`.
5. `down()`: não recria as permissões `documents.billable_services.*` no tenant. Elas voltam pelo `tenants:sync-permissions` (o comando que reaplica as permissões do plano em cada tenant) depois de reverter a migration central.

A migration de tenant depende da central apenas pela ordem do deploy (seção Deploy). Não há outra garantia.

### Backend

- **Disponibilidade.** A regra "ativo e não excluído" mora em `Service::scopeAvailable()` e `Service::isAvailable()`. O catálogo e o `Quote` usam esses dois. A regra de validação dos form requests repete as mesmas duas condições, porque a regra `exists` do Laravel não aceita um scope do Eloquent. Um teste confere que as duas concordam.
- **Catálogo.** O `ServiceCatalogService` ganha dois métodos, que substituem os do `BillableServiceService`:
  - `options()` lista os serviços disponíveis, ordenados por nome, mais os de `$includeIds` mesmo se estiverem indisponíveis (para a edição do orçamento, J4). Cada item expõe `id`, `name`, `description`, `price` (o `sell_value`) e `is_available`.
  - `resolveSelection()` mantém o tipo de retorno do método atual (`array{service: Service, amount: int}`) e ganha um parâmetro com os valores já gravados. O valor padrão é o `sell_value`. Para um serviço indisponível que já estava no orçamento, o valor padrão é o `amount` gravado (J4). A busca usa `withTrashed()`.
- **Validação.** O `StoreQuoteRequest` ganha um método `serviceRule()`, que aceita só serviços disponíveis. O `UpdateQuoteRequest` sobrescreve esse método para aceitar também os serviços já gravados no `quote_service` do orçamento da rota, no modelo do `bankRule()`. O `AttachFeeEstimateRequest` aceita só serviços disponíveis. A regra continua sendo `exists`, e a mensagem continua na chave `services.*.id.exists`, em pt-BR (P-11).
- **Model.** `Quote::services()` passa a apontar para `Service`, pelo pivô `quote_service`, com `withTrashed()`. Sai `Proposal::billableServices()`. Só a linha manual emite recibo, e o tipo do recibo vem do tipo de custo.
- **Conversão (J2, J3).** A `ConvertQuoteToProposalAction`, depois de conferir o status, recusa a conversão se algum serviço do orçamento estiver indisponível, com a exceção nova `QuoteHasUnavailableServicesException` (P-12). O controller converte a exceção num flash `warning`, como já faz com `QuoteNotOpenException`.
- **"Vincular à proposta".** O `AttachFeeEstimateToProposalAction` usa o `resolveSelection()` novo. Aqui o bloqueio de J3 é feito pela validação, porque os serviços são escolhidos na hora e só os disponíveis são aceitos.
- **Recibos.** O `ReceiptService` passa a usar sempre o `receipt_type` do tipo de custo, porque só a linha manual emite recibo.
- **Controllers.** As telas de orçamento e de "Vincular à proposta" passam a usar o `ServiceCatalogService::options()`.
- **PDF e e-mail.** Continuam lendo `$quote->services` com `pivot->amount`.

### Contrato com o frontend

| Prop / campo | Antes | Depois |
| --- | --- | --- |
| `services[]` nas telas de orçamento (criar e editar) e em "Vincular à proposta" | `id`, `name`, `description`, `price`, `generates_receipt` | `id`, `name`, `description` (anulável), `price` (= `sell_value`), `is_available` |
| Serviço já escolhido num orçamento em edição | sempre disponível | pode vir com `is_available = false`: seguir as regras de J4 (selo "inativo" enquanto marcado; some ao ser desmarcado; "Selecionar todos" o mantém, "desmarcar todos" o tira) |
| `ProposalCostItem.generates_receipt` (tipo TS em `Proposal.ts`, usado em `ReceiptsTab.vue`) | lido para as linhas não manuais | sai; só as linhas manuais com `cost_type.receipt_type` mostram o botão de recibo |
| Menu "Serviços Cobráveis" em Documentações | `documents.billable_services.view` | sai |

Visual (P-13): o seletor e as telas de orçamento ficam iguais. A única mudança visível é o selo "inativo" em J4, com os componentes de badge que já existem, nos modos claro e escuro.

### Remoções

- **Backend:** `app/Models/BillableService.php`, `app/Services/BillableServiceService.php`, `app/Http/Controllers/TenantBillableServiceController.php`, `app/Http/Requests/StoreBillableServiceRequest.php`, `app/Http/Requests/UpdateBillableServiceRequest.php`, `database/factories/BillableServiceFactory.php` e as sete rotas `tenant.documents.billable-services.*` (`routes/tenant.php:422-428`).
- **Frontend:** `resources/js/pages/tenant/documents/billable-services/**` (seis arquivos, incluindo `components/BillableServiceForm.vue`), o item de menu em `TenantLayout.vue` e o tipo `BillableService` em `types/documents/Catalog.ts`.
- **Testes:** os casos de `BillableService` em `CatalogServiceTest.php` e o teste "o valor do serviço é aceito só em centavos inteiros" de `CatalogRequestTest.php`, que só valida o `StoreBillableServiceRequest` (remoção aprovada pelo autor na revisão r2, convenções §11).
- **Migrations:** as três migrations antigas (`2026_10_01_100008`, `2026_10_01_300006` e `2026_10_01_200014`) ficam, porque migration aplicada não é editada nem apagada (P-06).

### Permissões (P-07)

Nenhuma rota nova e nenhuma rota muda de permissão:

- orçamento: `documents.quotes.view`, `documents.quotes.create`, `documents.quotes.edit` e `documents.quotes.delete` (`routes/tenant.php:333-342`);
- "Vincular à proposta": `documents.itbi_calculator.create` (linhas 329-330);
- as sete rotas com `documents.billable_services.*` são removidas.

A lista de serviços nessas telas é dado de apoio da própria tela, então o usuário não precisa de `services.services.view` para escolher um serviço no orçamento.

### Deploy

O deploy roda, nesta ordem (P-06):

1. `artisan down`;
2. publicar o código novo;
3. `migrate` (central);
4. `tenants:migrate`;
5. `artisan optimize:clear` e, se o ambiente usa caches, `artisan optimize`;
6. `queue:restart`, para os workers carregarem o código novo;
7. `artisan up`.

Durante a manutenção, as requisições recebem 503 e o `queue:work` não processa jobs (só com `--force`). Assim nenhum tenant é usado entre as duas migrations, quando o banco central já não tem as permissões antigas e o banco do tenant ainda tem as tabelas antigas.

O `artisan up` só roda depois de o `tenants:migrate` terminar sem erro em todos os tenants. Se falhar num tenant, a causa é corrigida e o `tenants:migrate` roda de novo, ainda em manutenção: a migration estrutural pode rodar de novo, e as outras são idempotentes. Um tenant com provisionamento pendente ou com falha é migrado pelo próprio provisionamento, já com o código novo.

**Rollback**, nesta ordem:

1. `artisan down`;
2. voltar o código;
3. `tenants:rollback` das duas migrations de tenant;
4. `migrate:rollback` da migration central;
5. `tenants:sync-permissions`, que devolve as `documents.billable_services.*` aos tenants;
6. `artisan optimize:clear` e `queue:restart`;
7. `artisan up`.

O `down()` recria as tabelas antigas vazias (D3) e também apaga os serviços dos orçamentos criados depois do deploy (as linhas de `quote_service`). Risco aceito: o rollback só é usado antes de o tenant voltar a operar.

### Riscos

| # | Risco | Efeito | Mitigação ou aceite |
| --- | --- | --- | --- |
| 1 | Renomear um serviço | O PDF reemitido de um orçamento antigo mostra o nome novo | Aceito (D1). O valor negociado não muda |
| 2 | Rollback depois de o tenant voltar a operar | Perda dos serviços dos orçamentos criados depois do deploy | Aceito (ver Deploy) |
| 3 | Dados reais em `billable_services` ou nos pivôs | Os dados são perdidos, e os orçamentos existentes perdem as linhas de serviço no PDF e no e-mail | Contagem antes do deploy (Verificação). Se algum tenant tiver linhas, o deploy para e a decisão 12 volta para o autor |
| 4 | O Analista perde o catálogo | Quem só tem o cargo Analista deixa de cadastrar serviços | Aceito (J5). O Administrador pode dar `services.services.*` na tela de cargos |
| 5 | O recibo por serviço acaba | Quem emitia recibo de serviço perde a função | Aceito (brief, decisão 12). Os recibos já emitidos continuam visíveis |
| 6 | Preço de venda visível no orçamento | Quem tem `documents.quotes.*` vê o `sell_value` de todos os serviços disponíveis, sem ter `services.services.view` | Aceito: o preço de venda é público para quem orça |
| 7 | `forceDelete` numa `ServiceCategory` | A cascata para `services` esbarra no `restrictOnDelete` do pivô, e a exclusão falha | Aceito: pela tela, a categoria só sofre soft delete |
| 8 | Catálogo vazio | O tenant que só tinha Documentações ganha o módulo Serviços sem nenhum serviço cadastrado, e o orçamento fica sem serviços até alguém cadastrar | Aceito |
| 9 | Links antigos | Os links e favoritos de `/documents/billable-services/*` passam a dar 404 | Aceito (não-meta: sem redirect) |
| 10 | Add-on de Serviços promovido | Num plano que já inclui Documentações, o add-on pago de Serviços passa a vir incluído, sem custo | Aceito pelo autor na revisão r2: sem isso, o plano deixaria de criar tenant novo |

### Afastamentos de convenção

Nenhum.

## Alternativas consideradas

### Alternativa A: manter os dois catálogos

* **A favor:** nenhuma mudança, nenhum risco de deploy, o recibo por serviço continua.
* **Contra:** o cadastro em dobro continua, e a feature `proposta-no-funil` junta numa mesma oportunidade itens de `services` (CRM) e de `billable_services` (orçamento), sem relação entre si.
* **Motivo da rejeição:** evitar o deploy e manter o recibo não compensa somar dois catálogos em cada oportunidade, nos relatórios e nos lançamentos das features seguintes. Brief, ponto 4.

### Alternativa B: migrar os `billable_services` para `services`

* **A favor:** preserva o catálogo e os orçamentos que já existem (`price` → `sell_value`).
* **Contra:** o `Service` exige categoria, SKU único (`make_services_sku_unique`), `cost_value` e `fees`, que o `BillableService` não tem. Seria preciso criar uma categoria padrão e inventar SKU e custos.
* **Motivo da rejeição:** com só dados de teste, preservar o que existe não compensa inventar categoria, SKU e custos para cada serviço. A contagem antes do deploy confirma a premissa. Brief, decisão 12.

### Alternativa C: criar `generates_receipt` em `services`

* **A favor:** o recibo por serviço continua existindo.
* **Contra:** leva um campo de Documentações para o módulo Serviços, que passa a ter uma regra que só faz sentido para um módulo.
* **Motivo da rejeição:** manter o recibo por serviço não compensa acoplar o módulo Serviços a uma regra de Documentações. O recibo da linha manual continua cobrindo quem precisa emitir recibo. Brief, decisão 12.

### Alternativa D: itens do orçamento com cópia (`quote_items`)

* **A favor:** o PDF de um orçamento já enviado não muda quando o serviço é renomeado ou excluído.
* **Contra:** duplica nome e descrição e muda mais classes (conversão, PDF, e-mail).
* **Motivo da rejeição:** o ganho da cópia, um PDF estável mesmo depois de renomear o serviço, não compensa uma tabela a mais nem as mudanças no PDF, no e-mail e na conversão. O valor negociado já fica gravado no pivô. D1.

### Alternativa E: manter o serviço inativo e converter mesmo assim

* **A favor:** nada quebra, e é o comportamento de hoje com o `BillableService`.
* **Contra:** uma proposta pode nascer com um serviço que o tenant já não vende.
* **Motivo da rejeição:** não interromper o usuário não compensa uma proposta com um serviço que o tenant já não vende, porque essa proposta vai gerar lançamentos na feature `proposta-financeiro`. Remover o serviço do orçamento é uma ação simples. D2.

### Alternativa F: impedir no módulo Serviços a inativação de serviço em uso

* **A favor:** o caso do serviço inativo no orçamento não chega a existir.
* **Contra:** muda uma regra do módulo Serviços e faz esse módulo depender de Documentações.
* **Motivo da rejeição:** eliminar o caso na origem não compensa inverter a dependência entre os módulos (Serviços passaria a conhecer Documentações) e impedir o tenant de tirar um serviço de venda. D2 resolve o caso no ponto em que ele importa, a conversão.

### Alternativa G: remover em duas versões

* **A favor:** o deploy da primeira versão pode ser revertido sem perder dados, porque as tabelas antigas só são apagadas na versão seguinte.
* **Contra:** tabelas mortas ficam no banco de cada tenant até a segunda versão, e é preciso lembrar dela.
* **Motivo da rejeição:** com só dados de teste, a reversibilidade de uma segunda versão não compensa manter tabelas mortas em cada tenant. D3; brief, decisão 12.

### Alternativa H: trocar `requires_modules` de IDs para slugs

* **A favor:** a dependência fica estável entre ambientes sem resolver o ID na migration.
* **Contra:** muda `Module`, `TenantService` e os dados de todos os módulos, para resolver um problema que a migration contorna buscando o ID pelo slug.
* **Motivo da rejeição:** a estabilidade entre ambientes não compensa mudar `Module`, `TenantService` e os dados de todos os módulos, quando resolver o ID pelo slug na migration já dá o mesmo resultado para esta dependência. A troca fica para uma feature própria, se for preciso.

## Requisitos não-funcionais

- **Isolamento (P-01, P-02):** toda leitura de `services` e `quote_service` roda dentro de `$tenant->run()`, como já fazem `ServiceCatalogService` e as Actions, ou no contexto do tenant inicializado pelo HTTP (form requests). Nenhum arquivo do storage é criado ou apagado.
- **Dinheiro (P-04):** `quote_service.amount` é `unsignedBigInteger` em centavos. `sell_value` já é inteiro em centavos.
- **Efeitos após o commit (P-03):** nenhum efeito novo. O job do PDF e o e-mail da conversão continuam com `afterCommit()`.
- **Log (P-08):** nenhuma chamada `Log::` nova.
- **Deploy e rollback:** ver a seção Deploy, no Plano técnico.
- **Desempenho:** sem mudança relevante. A lista de serviços é uma consulta na criação do orçamento e uma consulta a mais na edição, para os serviços já escolhidos.

## Plano de implementação detalhado

A ordem abaixo é a de execução, em cinco fases. Cada fase termina com um ponto de checagem: os testes listados ali precisam passar antes da fase seguinte. Comandos via Sail (P-10). Os testes da P-09 rodam por arquivo afetado. O backend não edita `resources/js/`: a fase 4 é feita pela `frontend-senior` (a skill de frontend do projeto), a partir do contrato do Plano técnico.

**O que fica quebrado entre as fases.** Só os testes do ponto de checagem de cada fase precisam passar. `CatalogServiceTest.php` e `CatalogRequestTest.php` falham da fase 1 até a fase 5, porque a fase 1 apaga a tabela `billable_services` e os casos de `BillableService` só saem na fase 5. Nas fases 1 a 3, as telas de orçamento e o cadastro antigo também quebram no navegador, até os controllers e o frontend serem trocados.

### Fase 1: banco

#### 1. `database/migrations/central/2026_12_04_100000_make_documents_require_services.php` (criar)

* **Tipo:** migration central, query builder, idempotente (P-05).
* **Mudança:** `up()`, nesta ordem:
  1. apaga de `permissions` os `name` em `documents.billable_services.{view,create,edit,delete}`;
  2. lê `id` de `modules` com `slug = 'documents'` e `slug = 'services'`. Se algum faltar, sai;
  3. lê `requires_modules` de `documents` com `json_decode` (nulo vira `[]`), acrescenta o ID de `services` se ainda não estiver lá e grava com `json_encode`;
  4. planos, pelas regras do passo 4 do Plano técnico (banco central). Toda linha inserida em `plan_modules` leva `is_included`, `additional_price`, `created_at` e `updated_at`; toda linha alterada atualiza `updated_at`;
  5. tenants, pelas regras do passo 5 do Plano técnico. "Ativo" é `is_active = true` e `expires_at` nulo ou maior que `now()`, sem filtrar `deleted_at`. A linha reativada é a de maior `id`.

  `down()`: tira o ID de `services` do `requires_modules` de `documents` (`null` se ficar vazio) e insere só as permissões que faltarem, no módulo `documents`, com os `display_name` de `2026_10_06_173656_seed_core_permissions.php`, como faz o `down()` de `2026_10_28_100002_seed_crm_module_and_permissions.php:108-130` (`permissions.name` é único). Não muda `plan_modules` nem `tenant_modules`. O PHPDoc explica o motivo.
* **Por quê:** a dependência Documentações → Serviços e a correção dos planos e tenants que já existem (J5).

#### 2. `database/migrations/tenant/2026_12_04_100001_replace_billable_services_with_services.php` (criar)

* **Tipo:** migration de tenant (schema), que pode rodar de novo.
* **Mudança:** `up()`:
  1. se `! Schema::hasTable('quote_service')`, cria `quote_service` (`id`; `quote_id` `foreignId` → `quotes`, `cascadeOnDelete`; `service_id` `foreignId` → `services`, `restrictOnDelete`; `amount` `unsignedBigInteger`; `unique(['quote_id', 'service_id'])`), sem timestamps, como o pivô atual;
  2. `dropIfExists` de `proposal_billable_service`, `quote_billable_service` e `billable_services`, nessa ordem;
  3. se `Schema::hasColumn('proposal_cost_items', 'generates_receipt')`, remove a coluna.

  `down()`, um bloco por tabela, nesta ordem:
  1. recria `billable_services` com o schema de `2026_10_01_100008`;
  2. recria `quote_billable_service` com o schema de `2026_10_01_300006`;
  3. recria `proposal_billable_service` com o schema de `2026_10_01_200014`;
  4. recria `proposal_cost_items.generates_receipt` (`boolean default(false)`) depois de `service_description`;
  5. apaga `quote_service`.
* **Por quê:** catálogo único por referência (D1, D3), sem recibo por serviço, e um deploy que pode ser retomado depois de uma falha (seção Deploy).

#### 3. `database/migrations/tenant/2026_12_04_100002_sync_services_permissions_and_remove_billable.php` (criar)

* **Tipo:** migration de tenant (permissões). Faz o mesmo que `2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php`, **sem** os models do Spatie (V6).
* **Mudança:** `up()`:
  1. sai se `! tenancy()->initialized`;
  2. apaga com `DB::table('permissions')->whereIn('name', [...])` as quatro `documents.billable_services.*`. As linhas de `role_has_permissions` saem pela FK em cascata;
  3. `$service = app(TenantPermissionService::class); $service->apply($service->forTenant(tenant()));`, como nas linhas 46-47 da migration do CRM;
  4. `app(PermissionRegistrar::class)->forgetCachedPermissions()`.

  `down()`: só limpa o cache. O PHPDoc diz que as permissões voltam por `tenants:sync-permissions` depois de reverter a central.
* **Por quê:** levar `services.*` ao tenant que ganhou o módulo e tirar as permissões removidas (J5, P-05), sem copiar a V6 (D-01).

#### 4. `app/Models/Service.php` (alterar)

* **Mudança:** adiciona `HasFactory`; `scopeAvailable(Builder $query)` (`status = true`; o soft delete já exclui os removidos); `scopeOrdered(Builder $query)` (`orderBy('name')`); `isAvailable(): bool` (`$this->status && ! $this->trashed()`).
* **Por quê:** a regra de disponibilidade num lugar só (J3, J4). A factory é usada pelos testes.

#### 5. `database/factories/ServiceFactory.php`, `database/factories/ServiceCategoryFactory.php` (criar) e `app/Models/ServiceCategory.php` (alterar)

* **Mudança:** factory de `Service` com `service_category_id` de `ServiceCategory::factory()`, `name`, `sku` único, `cost_value`, `sell_value`, `fees` em centavos e `status = true`, mais o estado `inactive()`. O serviço excluído é criado nos testes com `delete()` e conferido com `->trashed()`. Factory de `ServiceCategory` com `name` e `status = true`. `ServiceCategory` ganha `HasFactory`.
* **Por quê:** os testes de J1 a J5 precisam criar serviços.

#### 6. `app/Services/ProposalCostItemService.php` (alterar)

* **Mudança:** remove `'generates_receipt' => false` da criação da linha manual em `storeManual()` (linha 45).
* **Por quê:** a coluna sai na migration do item 2. Fica na fase 1 para que a linha manual continue sendo gravada depois do ponto de checagem.

#### 7. `tests/Feature/ServicesUnificationTest.php` (criar)

* **Montagem da migration central:**
  * roda fora do contexto do tenant: `tenancy()->central(fn () => (require $path)->up())`;
  * as fixtures centrais usam `DB::connection(config('tenancy.database.central_connection'))`: planos novos com as linhas de `plan_modules` de cada caso, e tenants criados com `makeTenant(['plan_id' => ...])`, que gera só a linha central, mais as linhas de `tenant_modules` de cada caso;
  * tudo roda dentro da transação do teste, que é revertida.
* **Montagem da migration de tenant**, com o `sharedTenant()` (o helper de testes que cria um tenant compartilhado), como em `CrmPermissionsTest.php:57-84`:
  * antes: apagar as `services.*` do tenant, criar as quatro `documents.billable_services.*` e ligá-las ao Analista, e inserir na conexão central linhas ativas de `documents` e `services` em `tenant_modules` para o tenant compartilhado, para que o `forTenant()` devolva `services.*`;
  * depois: rodar `$tenant->run(fn () => (require $path)->up())` e conferir.
* **Casos da migration central:**
  * o catálogo central não tem `documents.billable_services.*`;
  * `documents.requires_modules` contém o ID de `services` e mantém as dependências que já existiam;
  * rodar a migration duas vezes não duplica linhas nem IDs em `requires_modules`;
  * dataset de planos: Documentações incluído e sem `services` (insere incluído); Documentações incluído e `services` excluído (restaura incluído); Documentações incluído e `services` como add-on (promove, e o `TenantService::resolveActivatableModules()` aceita o plano); Documentações como add-on e sem `services` (insere como add-on com preço 0);
  * dataset de tenants: sem linha de `services` (insere ativa); com a linha de `services` inativa, vencida ou excluída (reativa); com `services` ativo e validade futura (não muda); com duas linhas de `services` inativas (só a de maior `id` reativa); com a linha de `documents` em soft delete e ativa (ganha Serviços).
* **Casos da migration de tenant:**
  * leva as permissões `services.*` ao Administrador;
  * apaga as `documents.billable_services.*` e as ligações delas em `role_has_permissions`;
  * o Analista não tem `services.services.create` depois da migration.
* **Casos de schema:** as tabelas `billable_services`, `quote_billable_service` e `proposal_billable_service` e a coluna `proposal_cost_items.generates_receipt` não existem no tenant.

#### 8. `tests/Feature/MoneyColumnsTest.php` (alterar)

* **Mudança:** inclui `quote_service.amount` no dataset das colunas de dinheiro em `unsignedBigInteger`.

**Ponto de checagem da fase 1:** `ServicesUnificationTest.php`, `MoneyColumnsTest.php`, `UniqueKeysTest.php` (cria `Service` sem factory, e precisa continuar passando), `TenantPermissionServiceTest.php` e `CrmPermissionsTest.php`.

### Fase 2: domínio e validação

#### 9. `app/Models/Quote.php` (alterar)

* **Mudança:** `services()` passa a ser `belongsToMany(Service::class, 'quote_service')->withPivot('amount')->withTrashed()`. Novo método `hasUnavailableServices(): bool`: carrega `services` (com os excluídos) se ainda não estiverem carregados e verifica `isAvailable()` em cada um.
* **Por quê:** o pivô novo (D1) e a regra de J3 num lugar só.

#### 10. `app/Models/Proposal.php` (alterar)

* **Mudança:** remove o método `billableServices()` (linhas 211-214).
* **Por quê:** o pivô `proposal_billable_service` sai sem substituto (só recebia gravação e nunca era lido).

#### 11. `app/Models/ProposalCostItem.php` (alterar)

* **Mudança:** remove `generates_receipt` de `$fillable` (linha 22), de `casts()` (linha 49) e do PHPDoc. `canGenerateReceipt()` passa a devolver `$this->type === CostItemTypeEnum::MANUAL && (bool) $this->costType?->generatesReceipt()`, e o docblock dele (linhas 65-68) deixa de citar o recibo por serviço.
* **Por quê:** fim do recibo por serviço. A coluna sai na migration do item 2.

#### 12. `app/Services/ServiceCatalogService.php` (alterar)

* **Mudança:** novos métodos, com PHPDoc de array shape:
  * `options(Tenant $tenant, array $includeIds = []): Collection`, com itens `array{id: int, name: string, description: ?string, price: int, is_available: bool}`. Lista `Service::available()` unido a `Service::withTrashed()->whereKey($includeIds)`, ordenado por nome, sem repetir.
  * `resolveSelection(array $selection, Tenant $tenant, array $currentAmounts = []): Collection<int, array{service: Service, amount: int}>`. Mesma lógica do `BillableServiceService::resolveSelection` (descarta ID inexistente, remove repetidos), com `Service::withTrashed()`. Valor padrão: o `amount` de `$currentAmounts` (mapa `service_id => amount` do orçamento em edição), se o serviço estiver indisponível e tiver valor gravado; senão, o `sell_value`.
* **Por quê:** substitui o `BillableServiceService` nas telas e nas Actions (J1, J4).

#### 13. `app/Exceptions/QuoteHasUnavailableServicesException.php` (criar)

* **Mudança:** exceção de domínio que estende `Exception`, no modelo de `ProposalAlreadyHasFeeEstimateException`, com a mensagem padrão no construtor: `__construct(string $message = 'O orçamento tem serviço inativo ou excluído. Remova esse serviço do orçamento antes de gerar a proposta.')`.
* **Por quê:** J3, com o sufixo de tipo (P-12) e a mensagem em pt-BR (P-11).

#### 14. `app/Actions/FeeCalculator/ConvertQuoteToProposalAction.php` (alterar)

* **Mudança:** depois do `match` de status, `if ($quote->hasUnavailableServices()) { throw new QuoteHasUnavailableServicesException; }`, antes de gravar qualquer coisa. Remove `$proposal->billableServices()->sync(...)`. O PHPDoc do `handle()` (linhas 29-31) ganha `@throws QuoteHasUnavailableServicesException`.
* **Por quê:** J2 e J3.

#### 15. `app/Actions/FeeCalculator/AttachFeeEstimateToProposalAction.php` (alterar)

* **Mudança:** injeta `ServiceCatalogService` no lugar do `BillableServiceService` e usa `resolveSelection()`. Remove o `syncWithoutDetaching`. O docblock da classe (linha 17) deixa de citar o pivô de serviços cobráveis.
* **Por quê:** catálogo único. O bloqueio de serviço indisponível fica na validação (item 19).

#### 16. `app/Actions/FeeCalculator/CreateQuoteAction.php` e `app/Actions/FeeCalculator/UpdateQuoteAction.php` (alterar)

* **Mudança:** injetam `ServiceCatalogService` no lugar do `BillableServiceService`. O `UpdateQuoteAction` lê os valores gravados **antes** do `sync()` (`$quote->services->pluck('pivot.amount', 'id')->all()`, carregando a relação, porque hoje ele só carrega `feeEstimate`) e os passa ao `resolveSelection()`. O `sync` no `quote_service` continua com o mesmo formato `[service_id => ['amount' => ...]]`.
* **Por quê:** J1 e J4.

#### 17. `app/Services/FeeCalculator/CostItemsBuilder.php` (alterar)

* **Mudança:** o PHPDoc de `$services` passa a ser `iterable<int, array{service: Service, amount: int}>`. Sai a chave `generates_receipt` da linha `SERVICE`. `service_description` recebe `$item['service']->description`, que agora pode ser nulo. A coluna `proposal_cost_items.service_description` já é `nullable` (migration `2026_10_01_200012`).
* **Por quê:** catálogo único, sem recibo por serviço.

#### 18. `app/Services/ReceiptService.php` (alterar)

* **Mudança:** nas linhas 44-46, o `$type` passa a ser sempre `$costItem->costType->receipt_type`. Sai o ramo `ReceiptTypeEnum::ADVISORY` para as linhas não manuais, que deixa de ser alcançável, porque o `canGenerateReceipt()` só aceita a linha manual. O PHPDoc de `store()` (linhas 16-20) é ajustado, e o `use App\Enums\CostItemTypeEnum` sai se ficar sem uso.
* **Por quê:** fim do recibo por serviço, sem código morto.

#### 19. `app/Http/Requests/StoreQuoteRequest.php`, `app/Http/Requests/UpdateQuoteRequest.php` e `app/Http/Requests/AttachFeeEstimateRequest.php` (alterar)

* **Mudança:**
  * o `StoreQuoteRequest` ganha `serviceRule(): Exists`, que devolve `Rule::exists('services', 'id')->where('status', true)->withoutTrashed()`, e usa essa regra em `services.*.id`;
  * o `UpdateQuoteRequest` sobrescreve `serviceRule()`, no modelo do `bankRule()`, para aceitar também os `service_id` já gravados no `quote_service` do orçamento da rota: `Rule::exists('services', 'id')->where(fn ($query) => $query->where(fn ($query) => $query->where('status', true)->whereNull('deleted_at'))->orWhereIn('id', $currentIds))`;
  * o `AttachFeeEstimateRequest` usa `Rule::exists('services', 'id')->where('status', true)->withoutTrashed()`;
  * a mensagem continua na chave `services.*.id.exists` e passa a ser "Serviço inválido ou inativo." (P-11).

  As consultas rodam no contexto do tenant inicializado pelo HTTP (P-01). Fica na fase 2 porque a regra atual consulta `billable_services`, que a fase 1 apaga.
* **Por quê:** J1, J4 e o bloqueio de J3 no "Vincular à proposta".

#### 20. `tests/Feature/QuoteFlowTest.php` (alterar)

* **Mudança:** troca `BillableService::factory()` por `Service::factory()` (com `sell_value`). Para os casos de request, cria um helper com nome único, `quoteRequestErrors(string $class, array $data, ?int $routeId = null): array`, no modelo do `catalogRequestErrors()` (`CatalogRequestTest.php:26`). O helper de lá não é reaproveitado, porque só existe quando aquele arquivo é carregado. Casos novos:
  * J1: o valor padrão é o `sell_value`, e o valor negociado é gravado em `quote_service`;
  * J1: mudar o `sell_value` depois não altera o `amount` do orçamento;
  * J2: a linha `service` da proposta não permite recibo (`canGenerateReceipt()` falso);
  * J3: a conversão com serviço inativo e com serviço excluído lança `QuoteHasUnavailableServicesException` e não grava a proposta, nem as linhas de custo, nem o `proposal_id` na estimativa;
  * J4: editar com um serviço indisponível e valor vazio mantém o `amount` gravado;
  * o `StoreQuoteRequest` recusa um serviço inativo e um excluído, com a mensagem "Serviço inválido ou inativo.". Isso confirma que a regra do request e o `scopeAvailable()` concordam;
  * J4: o `UpdateQuoteRequest` aceita o serviço indisponível que já estava no orçamento e recusa um serviço indisponível novo.

#### 21. `tests/Feature/FeeCalculatorTest.php` (alterar)

* **Mudança:** o caso da linha 200 passa a montar um `Service` e confere que a linha `SERVICE` do `CostItemsBuilder` não tem `generates_receipt`. Caso novo: o `AttachFeeEstimateRequest` recusa um serviço indisponível.

#### 22. `tests/Feature/ProposalCostItemServiceTest.php` (alterar)

* **Mudança:** casos novos:
  * `ReceiptService::store` recusa uma linha `service` com `ReceiptNotAllowedException`;
  * um recibo já emitido para uma linha `service` continua listado: o recibo é criado direto com `$proposal->receipts()->create([...])`, com o `proposal_cost_item_id` da linha `service`, e conferido em `$proposal->receipts`.

#### 23. `tests/Feature/ServiceCatalogServiceTest.php` (criar)

* **Casos:**
  * `options()` devolve só os disponíveis, ordenados por nome, com `is_available = true`;
  * `options()` com `$includeIds` inclui o serviço inativo e o excluído já escolhidos, com `is_available = false`, sem repetir. É o que a tela de edição recebe na prop `services`;
  * `resolveSelection()` usa `sell_value` como valor padrão, descarta ID inexistente e remove repetidos;
  * `resolveSelection()` com `$currentAmounts` usa o valor gravado para o serviço indisponível.

**Ponto de checagem da fase 2:** os testes da fase 1 mais `QuoteFlowTest.php`, `FeeCalculatorTest.php`, `ProposalCostItemServiceTest.php` e `ServiceCatalogServiceTest.php`.

### Fase 3: controllers e rotas

#### 24. `app/Http/Controllers/TenantQuoteController.php` (alterar)

* **Mudança:** injeta `ServiceCatalogService` no lugar do `BillableServiceService`. O método privado `formOptions()` (linha 119) passa a ser `formOptions(?int $currentBankId = null, array $serviceIds = [])`, e só a chave `services` muda: `options(tenant(), $serviceIds)`. O `create` chama sem IDs; o `edit` passa `$quote->services->pluck('id')->all()`. O `->map->only([...])` sai da prop `services`, porque `options()` já devolve arrays no formato do contrato.
* **Por quê:** contrato do frontend (J1, J4).

#### 25. `app/Http/Controllers/TenantProposalFeeEstimateController.php` (alterar)

* **Mudança:** injeta `ServiceCatalogService`; `services` passa a ser `options(tenant())`, sem `->map->only([...])`.
* **Por quê:** "Vincular à proposta" com o catálogo único.

#### 26. `app/Http/Controllers/TenantConvertQuoteToProposalController.php` (alterar)

* **Mudança:** captura `QuoteHasUnavailableServicesException` como já captura `QuoteNotOpenException` (linha 28): `back()` com flash `warning` e a mensagem da exceção.
* **Por quê:** J3.

#### 27. `routes/tenant.php` (alterar)

* **Mudança:** remove as sete rotas `tenant.documents.billable-services.*` (linhas 422-428) e o `use` do controller.
* **Por quê:** remoção do cadastro.

O projeto não testa controllers por HTTP. A prop `services` da edição é coberta pelo caso de `options()` com `$includeIds` (item 23), que é o que o controller chama.

**Ponto de checagem da fase 3:** os testes da fase 2 mais `DocumentsRoutesTest.php` (sem mudança esperada: ele percorre as rotas que existem).

### Fase 4: frontend (pela `frontend-senior`)

#### 28. `resources/js/types/documents/FeeCalculator.ts` (alterar)

* **Mudança:** `BillableServiceOption` passa a se chamar `ServiceOption`, com `description: string | null` e `is_available: boolean`, e sem `generates_receipt`. O barrel `resources/js/types/index.ts` não muda, porque usa `export * from "./documents/FeeCalculator"`.
* **Por quê:** contrato novo.

#### 29. `resources/js/types/documents/Catalog.ts` (alterar)

* **Mudança:** remove a interface `BillableService`.
* **Por quê:** remoção do cadastro.

#### 30. `resources/js/types/documents/Proposal.ts` (alterar)

* **Mudança:** remove `generates_receipt` do tipo da linha de custo.
* **Por quê:** a coluna sai.

#### 31. `resources/js/pages/tenant/documents/proposals/components/ReceiptsTab.vue` (alterar)

* **Mudança:** a condição da linha 48 passa a ser `item.type === "manual" && !!item.cost_type?.receipt_type`. O comentário das linhas 42-45, que cita o recibo por serviço, é ajustado.
* **Por quê:** fim do recibo por serviço. O botão some das linhas de serviço, e os recibos já emitidos continuam listados.

#### 32. `resources/js/pages/tenant/documents/fee-calculator/components/ServicePicker.vue` (alterar)

* **Mudança:** usa `ServiceOption`. Segue as regras de J4:
  * um serviço com `is_available = false` aparece só enquanto estiver marcado, com o `Badge` "inativo", e some da lista se for desmarcado;
  * o `toggleAll(true)` marca os disponíveis e mantém os indisponíveis já marcados;
  * o `toggleAll(false)` limpa tudo;
  * a caixa "todos" fica marcada quando todos os disponíveis estão marcados.

  O valor do serviço indisponível continua sendo reenviado como está no formulário. O comentário "serviços cobráveis" da linha 11 é ajustado.
* **Por quê:** J4, com os componentes que já existem (P-13).

#### 33. `resources/js/pages/tenant/documents/quotes/components/QuoteForm.vue`, `quotes/create/Create.vue`, `quotes/edit/Edit.vue` e `fee-calculator/attach/AttachToProposal.vue` (alterar)

* **Mudança:** trocam `BillableServiceOption` por `ServiceOption` nas props.
* **Por quê:** contrato novo.

#### 34. `resources/js/layouts/tenant-layout/TenantLayout.vue` (alterar)

* **Mudança:** remove o objeto do item de menu "Serviços Cobráveis" (`documents.billable_services.view`, linhas 244-248).
* **Por quê:** remoção do cadastro.

#### 35. `resources/js/pages/tenant/documents/billable-services/**` (apagar)

* `create/Create.vue`, `edit/Edit.vue`, `list/List.vue`, `list/ActionDropdown.vue`, `list/columns.ts` e `components/BillableServiceForm.vue`.
* **Por quê:** remoção do cadastro.

**Ponto de checagem da fase 4:** `vendor/bin/sail npm run type-check` e `vendor/bin/sail npm run build`.

### Fase 5: remoções e varredura

#### 36. Remoções de backend (apagar)

* `app/Models/BillableService.php`
* `app/Services/BillableServiceService.php`
* `app/Http/Controllers/TenantBillableServiceController.php`
* `app/Http/Requests/StoreBillableServiceRequest.php`
* `app/Http/Requests/UpdateBillableServiceRequest.php`
* `database/factories/BillableServiceFactory.php`
* **Por quê:** a meta "nenhuma classe de aplicação com `billable` sobra". As migrations antigas ficam (P-06).

#### 37. `tests/Feature/CatalogServiceTest.php` (alterar)

* **Mudança:** remove os `use` de `BillableService` e de `BillableServiceService` (linhas 5 e 12) e a entrada "serviços cobráveis" do dataset de catálogos (linhas 47-52). Os outros catálogos ficam iguais.
* **Por quê:** a classe deixa de existir. Os casos saem junto com o código que testavam.

#### 38. `tests/Feature/CatalogRequestTest.php` (alterar)

* **Mudança:** remove o `use` de `StoreBillableServiceRequest` (linha 4) e o teste inteiro "o valor do serviço é aceito só em centavos inteiros" (linhas 112-117). Esse teste só valida o `StoreBillableServiceRequest`. A regra de centavos do `StoreServiceRequest` já é coberta pelo `MoneyColumnsTest`. Apagar o teste foi aprovado pelo autor na revisão r2 (convenções §11). Os outros catálogos ficam iguais.
* **Por quê:** a classe deixa de existir.

**Ponto de checagem da fase 5:** a varredura e os testes afetados da seção Verificação.

### Documentação (na conclusão, §15.8)

#### 39. `docs/arquitetura/database_dictionary.md`, `docs/arquitetura/system_routes.md`, `docs/arquitetura/project_overview.md`, `docs/prd/00-visao-geral.md`, `docs/prd/01-cadastros.md`, `docs/prd/02-propostas.md`, `docs/prd/03-calculadora-emolumentos.md` e `docs/modulos/cadastros/catalogo.md` (alterar)

* **Mudança:** tirar `billable_services` e os dois pivôs, as rotas `/documents/billable-services/*`, os "serviços cobráveis" dos cadastros auxiliares (`project_overview.md:71`) e o recibo por serviço. Incluir `quote_service` e a dependência Documentações → Serviços. Em `catalogo.md`, que não cita serviços cobráveis, a mudança é só acrescentar que o catálogo de Serviços é usado pelo orçamento.
* **Por quê:** os documentos descritivos acompanham o código (D-01). A mudança é feita no commit `specs/001-servicos-unificados: Concluída` (formato de commit de status das convenções §15), depois do `egm-drift-report`, a conferência do documento contra o código feita na conclusão. Esse commit é o pedido explícito da D-02 para esta feature.

### Verificação

* **Antes do deploy:** em cada ambiente com tenants reais, contar as linhas de `billable_services`, `quote_billable_service` e `proposal_billable_service` em cada banco de tenant, com uma consulta só de leitura por `tenants:run` ou pela ferramenta de consulta do Boost. Se algum tenant tiver linhas, o deploy para e a decisão 12 do brief volta para o autor.
* **Formatação:** `vendor/bin/sail bin pint --dirty --format agent`.
* **Testes afetados:** `vendor/bin/sail artisan test --compact tests/Feature/ServicesUnificationTest.php tests/Feature/ServiceCatalogServiceTest.php tests/Feature/QuoteFlowTest.php tests/Feature/FeeCalculatorTest.php tests/Feature/ProposalCostItemServiceTest.php tests/Feature/CatalogServiceTest.php tests/Feature/CatalogRequestTest.php tests/Feature/DocumentsRoutesTest.php tests/Feature/CrmPermissionsTest.php tests/Feature/TenantPermissionServiceTest.php tests/Feature/MoneyColumnsTest.php tests/Feature/UniqueKeysTest.php`.
* **Frontend:** `vendor/bin/sail npm run type-check` e `vendor/bin/sail npm run build`.
* **Varredura:** `grep -rni "billable" app routes resources/js database/factories` deve sair vazio. A ausência das tabelas e das permissões é conferida pelo `ServicesUnificationTest`. Testes e migrations ficam fora da varredura: os testes citam os nomes antigos para afirmar que eles não existem, e as migrations são histórico (P-06).
* **Visual (P-13):** orçamento novo, edição com serviço inativo (selo "inativo"), "Selecionar todos" e "desmarcar todos" com serviço inativo marcado, e aba Recibos da proposta, nos modos claro e escuro.
* **Suíte completa:** antes de integrar na `main` (P-09).

---

*Rascunhado com EGM*
