# Serviços unificados: remoção do `BillableService` — Plano técnico

> Derivado de [`design.md`](design.md) em 2026-12-07 (convenções §15.4): Plano técnico (com Riscos e Afastamentos de convenção), Alternativas consideradas e Requisitos não-funcionais. Não editar à mão; para mudar, muda-se o `design.md` e regeram-se os derivados. Em divergência, vale o `design.md`.

* **Status:** Aprovada
* **Normas:** [constituição](../constitution.md) (princípios P-xx e D-xx) e [convenções de desenvolvimento](../../docs/convencoes_de_desenvolvimento.md) (seções §xx). Violações já existentes, que não devem ser copiadas: [violações conhecidas](../violacoes-conhecidas.md) (Vn).

---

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
