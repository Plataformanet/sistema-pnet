# Relatório de prontidão para implementação (Estágio 9)

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md` (linhas 784-1231: de "## Plano de implementação detalhado" até o fim, incluindo "Verificação")

**Veredito:** ainda não está pronto. Com 2 Blockers e 24 Majors abertos, a Zero-Decision Rule não é cumprida: o implementador ainda teria de decidir por conta própria, e os checkpoints das fases 1 e 2 falhariam do jeito que estão escritos.

## Status dos revisores

| Revisor | Status |
| --- | --- |
| `egm-implementation-readiness` | completed (0 Blocker, 18 Major, 9 Nit) |
| `egm-codebase-details` | completed (2 Blocker, 12 Major, 8 Nit) |
| `egm-style` | completed (0 Blocker, 7 Major, 19 Nit e itens menores) |

Depois da deduplicação ficaram **2 Blockers, 24 Majors e 22 Nits**. Quando um revisor deu severidade maior que outro para o mesmo achado, ficou a maior, se a evidência no código sustentava.

**Referências conferidas e corretas** (`egm-codebase-details` e `egm-style`): `Tenant::hasModule` em `app/Models/Tenant.php:84`; `Contact::hasRemainingRoles`; `ContactService::restoreByDocument`; o comentário "CRM (Prototipo Visual)" em `routes/tenant.php:101`; os dois testes de lista exata em `tests/Feature/CrmPermissionsTest.php:27-34` e `:49-55`; o dataset do `MoneyColumnsTest`; o PHPDoc "P-14 / V-15" em `2026_10_28_100002_seed_crm_module_and_permissions.php:9`; as 31 rotas da tabela; as chaves de `resources/js/types/crm/Deal.ts`; `formRequest()` em `tests/Pest.php:166`; `DocumentsRoutesTest` e `TenantDriveControllerTest`; as últimas migrations de tenant `2026_12_04_*`; as contagens de permissões (12, 14 e seis).

---

## Achados priorizados (Blockers -> Majors -> Nits)

### 1. A fase 2 quebra testes existentes que o plano não lista - Severidade: Blocker
* **Lente do revisor:** `egm-codebase-details`, `egm-implementation-readiness`
* **Escopo afetado:** linhas 927-933 (item 16), 943-958 (itens 18 e 19), checkpoint 960
* **Descrição da discrepância:** `tests/Support/TenantRegistry.php:62-65` roda `apply()` e depois `applyRoleDefaults()` no tenant compartilhado. Com o item 16, `applyRoleDefaults()` passa a incorporar os padrões do CRM. Gestor e Analista ganham `crm.*` já no boot da suíte, e três testes quebram:
  - `tests/Feature/CrmPermissionsTest.php:82` espera Analista sem `crm.deals.view`;
  - `tests/Feature/CrmPermissionsTest.php:102-108` espera Gestor sem `crm.deals.view`;
  - `tests/Feature/TenantPermissionServiceTest.php:94` espera que as permissões do Analista sejam exatamente `documents.*`.

  O item 18 cita só "os dois testes" de lista exata. Os casos novos ("a de tenant dá as 14 ao Gestor", "Vendedor que já tinha `crm.deals.view`") passam de graça no tenant compartilhado ou nunca disparam, porque `applyCrmRoleDefaults` pula os cargos que já têm `crm.*`. O plano também não diz como a migration é invocada nos testes de idempotência. O precedente é `require` + `->up()`, em `CrmPermissionsTest.php:19-25`.
* **Justificativa e recomendação:** as convenções §11 proíbem apagar teste sem aprovação, então a reescrita desses testes precisa estar escrita no plano. Para cada teste afetado, registre a asserção nova. Exemplos: Gestor → usar um cargo sem padrão CRM (Financeiro); Analista → `documents.*` mais as 6 do CRM. Para cada caso novo, descreva o setup: inserir a linha em `tenant_modules` e rodar `Permission::where('name','like','crm.%')->delete()` antes, como em `CrmPermissionsTest.php:61-72`, ou usar `createTenant()` / `provisionTenantForPermissions()`.

### 2. Itens de produto e serviço não têm como ser testados - Severidade: Blocker
* **Lente do revisor:** `egm-codebase-details`, `egm-implementation-readiness`
* **Escopo afetado:** linhas 890-897 (item 12), 904-912 (item 14), 1007, 1042-1055 (item 28), 1130
* **Descrição da discrepância:**
  - `app/Models/Product.php:10` usa só `SoftDeletes`, sem `HasFactory`.
  - Não existem `database/factories/ProductFactory.php` nem `ProductCategoryFactory.php`, e `products.product_category_id` é FK obrigatória.
  - `TenantRegistry::migrate()` não grava `tenant_modules` no tenant compartilhado. Por isso `hasModule(['products','services'])` devolve `false` lá, e todo item de produto ou serviço seria recusado com `item_type_unavailable` (J1 incluído).

  Dependem disso o estado `CrmDealItemFactory::product()`, "`product_id` vira nulo", "produto inativo recusado" e os lookups de catálogo.
* **Justificativa e recomendação:** acrescente à lista de arquivos `app/Models/Product.php` (ganha `HasFactory`), `ProductFactory.php` e `ProductCategoryFactory.php`. Determine que todo teste com item de produto ou serviço insira linhas ativas de `products` e `services` em `tenant_modules`, no padrão de `CrmPermissionsTest.php:65-72`.

### 3. O `try/catch (\Throwable)` do controller engole 403 e 404, e falta o finder - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`, `egm-codebase-details`
* **Escopo afetado:** linhas 1158-1171 (item 40), 1019 (item 25), 1193 (item 43)
* **Descrição da discrepância:** "Cada método carrega a oportunidade" não diz quem carrega. Do jeito que está, o controller consultaria o Eloquent, o que as convenções §5 proíbem. O plano também não diz se `Gate::authorize` fica dentro ou fora do `try`. Como `CrmActivityService` lança `AuthorizationException` dentro da chamada ao service, essa exceção e a `ModelNotFoundException` de J7 virariam `Log::error` mais o flash `error`, em vez de 403 e 404.
* **Justificativa e recomendação:** crie `CrmDealService::findById(int $id, Tenant $tenant): CrmDeal`, mais um finder equivalente para atividades. Chame `Gate::authorize` antes do `try`, como em `TenantProposalApplicantController.php:23` e `TenantFeeCalculationController.php:17-19`. Fixe a ordem dos `catch`: `CrmDealTransitionException`, depois `CrmCatalogInUseException`, depois relançar `AuthorizationException` e `ModelNotFoundException`, e por fim `\Throwable`.

### 4. A policy nega a oportunidade travada e contradiz a mensagem de J4; falta o mapa rota → ability - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`, `egm-codebase-details`
* **Escopo afetado:** linhas 1003 (item 24, `delete`), 1031-1040 (item 27), 1164
* **Descrição da discrepância:** J4 (linhas 157-158) promete o erro de validação "Esta oportunidade está travada: <motivo>." em `status`. Só que `update` e `delete` da policy já negam a oportunidade travada (403), e o service nunca chega a rodar. Além disso, `delete` recusa com `! isDeletable()` → `not_deletable`, não com `locked`. O item 40 fala em "a ability da policy" sem dizer qual ability cada rota usa (stage, pipeline, win, lose, reopen, items.\*, owner, activities.store).
* **Justificativa e recomendação:** acrescente uma tabela rota `tenant.crm.deals.*` → ability. Decida em que camada a trava é checada, na policy (403) ou no service (`locked`), e alinhe J4, a policy e os códigos. Por exemplo: `delete` recusa com `locked` quando a oportunidade está travada e com `not_deletable` nos demais casos.

### 5. Os códigos de recusa não estão mapeados por ação × estado - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`, `egm-codebase-details`, `egm-style`
* **Escopo afetado:** linhas 849-866, 1022-1029, 1050
* **Descrição da discrepância:** os testes pedem "o código certo", mas estes casos não têm código definido:
  - ganhar a partir de `lost` ou de `won`;
  - perder (usuário) a partir de `won`;
  - `handleBySystem` com código que não é de sistema, com código desconhecido ou numa oportunidade já `lost`. Esta última é a segunda chamada da `proposta-no-funil`: deve recusar ou não fazer nada?
  - `changePipeline` para o mesmo funil;
  - `transfer` para o dono atual ou para um usuário inativo.

  Também não está definido o que é checado primeiro, a trava (`locked`) ou o status (`not_open`), por exemplo ao perder uma Ganha travada.
* **Justificativa e recomendação:** acrescente uma tabela Action/método × estado (aberta, ganha, perdida, travada) × origem → código, com a ordem das checagens e o comportamento idempotente de `handleBySystem`.

### 6. "Perder sem motivo" se contradiz entre assinatura, Form Request e testes - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`
* **Escopo afetado:** linhas 1022-1029, 1057-1066, 1151, 1192
* **Descrição da discrepância:** em `LoseCrmDealAction::handle(int $dealId, int $lossReasonId, ...)` (linha 388) o motivo não aceita nulo, então `reason_required` nunca dispara na Action. Mesmo assim, J3 e o item 29 testam "perder sem motivo" na Action. O item 39 torna `crm_loss_reason_id` obrigatório no `LoseCrmDealRequest`, e o erro sai nessa chave. Já o item 43 espera o erro em `status`.
* **Justificativa e recomendação:** escolha um dos comportamentos. (a) `?int $lossReasonId`, sem `required` no request, e o erro `reason_required` sai em `status`. (b) Mantém os dois e corrige os testes para esperar o erro na chave `crm_loss_reason_id`.

### 7. O arredondamento do total da linha depende de aritmética float - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`, `egm-codebase-details`
* **Escopo afetado:** linhas 1007-1008, 1046, 1150
* **Descrição da discrepância:** `round(quantity × unit_price)`, com `quantity` em cast `decimal:2` (string), vira conta em float. Por exemplo, `0.29 × 50 = 14.499999999999998` arredonda para 14, não para 15. O `after()` do Form Request e o `recalculateTotal` fazem essa conta cada um por conta própria.
* **Justificativa e recomendação:** especifique aritmética inteira, com a quantidade em centésimos: `intdiv(centésimos × unit_price + 50, 100)`. Ponha a conta num único helper, com nome definido no plano, usado pelo request e pelo service. Acrescente um caso de teste com `0.29 × 50` (P-04).

### 8. "Desconto maior que o bruto" é testado no service, mas só o Form Request checa - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`
* **Escopo afetado:** linhas 1046-1047, 1150
* **Descrição da discrepância:** a linha 339 e o item 39 põem a regra só no Form Request. O item 28, que é teste de service, espera a recusa, e `CrmTransitionRefusalEnum` não tem código para ela. Nos itens de produto ou serviço, `unit_price` pode faltar (o padrão é `sell_value`), e aí o `after()` não tem como calcular o bruto da linha.
* **Justificativa e recomendação:** leve a regra para o service, com código e mensagem novos no enum, ou leve o caso para os testes de Form Request. Diga se `unit_price` é obrigatório no request para itens de produto ou serviço.

### 9. Os testes de Form Request usam um helper que pula o `after()` - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`, `egm-codebase-details`, `egm-style`
* **Escopo afetado:** linhas 1188-1196
* **Descrição da discrepância:** `moneyRequestValidator` (`tests/Feature/MoneyColumnsTest.php:29-35`) é uma função local daquele arquivo e chama `Validator::make($data, rules(), messages())`, que não roda o hook `after()`. Testado desse jeito, o caso "desconto maior que o bruto" nunca falha.
* **Justificativa e recomendação:** use o helper global `formRequest()` (`tests/Pest.php:166-173`), que chama `validateResolved()` (convenções §11), e espere `ValidationException`.

### 10. O mapeamento das colunas de contato não está definido - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`, `egm-codebase-details`, `egm-style`
* **Escopo afetado:** linhas 1088-1091, 1101-1104, 1154, 1169
* **Descrição da discrepância:** `contacts` não tem coluna `name`. Tem `name_corporatereason` e `fantasy_name`, e também `phone` e `cell_phone` (`app/Models/Contact.php:15-23`). Mesmo assim, o plano usa `contact_name`/`contact_phone`, o `name`/`phone` do lookup, a busca "por nome", o campo "nome" do cadastro rápido (ausente das regras da linha 1154) e o JSON `{contact: {id, name}}`. O item m7 do brief já apontava isso.
* **Justificativa e recomendação:** para cada chave de saída, nomeie a coluna de origem (ex.: `name` ← `name_corporatereason`). Defina os campos do `StoreCrmQuickContactRequest` e as colunas pesquisadas. `AccountService::searchContact` (`app/Services/AccountService.php:736-755`) pesquisa `name_corporatereason`, `fantasy_name` e os dígitos de `cpf_cnpj` e pode servir de modelo.

### 11. As regras de Form Request estão incompletas e não têm dono; `CrmLookupRequest` não serve para três endpoints - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`, `egm-codebase-details`, `egm-style`
* **Escopo afetado:** linhas 1139-1156 (item 39), 1173-1179
* **Descrição da discrepância:** "as regras principais" deixa de fora:
  - `expected_close_date`;
  - `user_id` (existe? ativo?);
  - `contact_id` existente e não excluído;
  - os campos da atividade;
  - o formato de `stages.*` e a origem do `order`;
  - o que `UpdateCrmDealItemRequest` aceita;
  - a unicidade dos nomes de funil e de motivo (brief m8);
  - os campos de `MoveCrmDealStageRequest`, `ChangeCrmDealPipelineRequest` e `TransferCrmDealRequest`.

  "Até 150" não diz a unidade. As regras não estão atribuídas a nenhum dos 19 requests. `owners` não recebe entrada, `catalog-items` precisa de `type` com `Rule::enum`, e mesmo assim os três usam um único request com "q min 3".
* **Justificativa e recomendação:** monte uma tabela campo/regra/mensagem por request. Remova "principais" ou remeta o restante a "Banco do tenant: estrutura". Escreva "até 150 caracteres". Separe o lookup em requests distintos, ou dê as regras por endpoint, sem request para `owners`.

### 12. O formato dos valores do histórico não está definido - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`
* **Escopo afetado:** linhas 972-975, 1022-1029, 1065
* **Descrição da discrepância:** em `reopened`, a linha 420 manda guardar "won_at/lost_at **e** status anteriores" numa única coluna `string(255)`, sem dizer o formato. O formato de data e hora de `won`, `lost` e `reopened` também não está definido, nem o que `unlocked` grava em `to_value`. O item 29 faz asserção sobre `from_value`.
* **Justificativa e recomendação:** dê a string exata de cada evento, por exemplo ISO-8601 UTC e um separador fixo.

### 13. O read model deixa lacunas: dono excluído, `list` e chaves de `detail` - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`
* **Escopo afetado:** linhas 1080-1086, 1116-1124
* **Descrição da discrepância:**
  - A P17 mantém o dono excluído (soft delete) na oportunidade, exibido como "(desativado)". O item 32 não carrega `owner` com `withTrashed()`, então `user_name` sai nulo, e não há flag de dono inativo.
  - Em `list`, não está dito se `metrics` e `stages` voltam, nem o que significa a falta de `pipeline_id`.
  - Em `detail`, as chaves de `items`, `activities` e `histories` não estão definidas. O tipo TS tem `item_id`, e a tabela tem `product_id` e `service_id`.
* **Justificativa e recomendação:** defina essas chaves e esses comportamentos e acrescente testes para eles.

### 14. O teste de isolamento entre dois tenants (J7) não roda como está escrito - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`, `egm-codebase-details`
* **Escopo afetado:** linhas 1116, 1124
* **Descrição da discrepância:** o plano não diz como o segundo tenant é criado (`sharedTenant()` é um só). Cada banco tem seu próprio auto-increment, então um ID de T2 quase sempre existe também em T1. Com isso, "ID de T2 dá não encontrado em T1" falha, ou passa pelo motivo errado.
* **Justificativa e recomendação:** nomeie o helper (`createTenant()`). Use um ID que com certeza não existe em T1 (maior que o máximo de T1) e faça a asserção sobre títulos distintos (P-01).

### 15. Há funcionalidades sem teste, e há casos no arquivo errado - Severidade: Major
* **Lente do revisor:** `egm-implementation-readiness`, `egm-style`
* **Escopo afetado:** linhas 1042-1135 (em especial 1070 e 1074)
* **Descrição da discrepância:**
  - Não há teste para `CrmActivityService` (store, update, delete, o `completed` que liga e limpa `completed_at`, soft delete).
  - Não há teste para criar oportunidade com outro dono (`user_id`, com e sem `crm.deal_owners.edit`).
  - Não há teste para `storeStage` (`order = max + 1`), `toggleActive` nem para a exclusão de usuários inativos no lookup de donos.
  - O caso "atividade editada só pelo autor" está no `CrmDealPolicyTest`, mas o item 25 põe a regra no service, e o item 27 não define ability de atividade.
* **Justificativa e recomendação:** crie e liste `CrmActivityServiceTest.php` com esses casos e leve para ele o caso do autor. Acrescente os casos que faltam. Ponha os arquivos novos nos checkpoints (P-09).

### 16. A verificação não roda a migration central e usa um comando que não existe - Severidade: Major
* **Lente do revisor:** `egm-codebase-details`, `egm-implementation-readiness`, `egm-style`
* **Escopo afetado:** linhas 1222, 1225
* **Descrição da discrepância:** `vendor/bin/sail artisan migrate` sem `--path` não roda `database/migrations/central` (`tests/TestCase.php:27-29`, convenções §12; a raiz só tem `create_sessions_table`). Aí `tenants:migrate` sincroniza zero permissões, e as checagens das 33 rotas e de J6 enganam. `tenants:migrate-rollback` não existe: o stancl registra `tenants:rollback` (`vendor/stancl/tenancy/src/Commands/Rollback.php:21`), e o comando não seleciona migrations por feature.
* **Justificativa e recomendação:** escreva `vendor/bin/sail artisan migrate --path=database/migrations/central` e `vendor/bin/sail artisan tenants:rollback --step=10` (migrations `100000` a `100009`). Diga se a migration central também é revertida.

### 17. Já existe um helper de máscara de documento, e o plano cria outra máscara - Severidade: Major
* **Lente do revisor:** `egm-codebase-details`
* **Escopo afetado:** linha 1090 (item 33)
* **Descrição da discrepância:** `app/Support/DocumentMaskHelper.php:12-21` (`mask()`) é a máscara LGPD do projeto. Ela mantém os dígitos do meio: `***.456.789-**` e `**.345.678/****-**`. O item 33 pede uma máscara nova de "4 últimos dígitos", sem dizer onde o código fica e sem o formato de CNPJ. O mesmo contato apareceria com dígitos diferentes em Documentações e no CRM.
* **Justificativa e recomendação:** reuse `DocumentMaskHelper::mask()`. Se a P13 do brief exigir os 4 últimos, ponha `DocumentMaskHelper::maskLastDigits()` na lista de arquivos, com os formatos de CPF e de CNPJ.

### 18. O `down()` da migration de tenant usa o model do Spatie (padrão V6) - Severidade: Major
* **Lente do revisor:** `egm-codebase-details`
* **Escopo afetado:** linha 940 (item 17), linhas 1202-1204 (item 44)
* **Descrição da discrepância:** `Permission::whereIn(...)->delete()` acrescenta um quarto arquivo ao `grep -rln 'Spatie\\Permission\\Models' database/migrations/tenant` da V6, cuja saída esperada são exatamente 3 arquivos. Isso contradiz o "não cria violação" do item 44.
* **Justificativa e recomendação:** siga o precedente `database/migrations/tenant/2026_12_04_100002_sync_services_permissions_and_remove_billable.php:38`: `DB::table('permissions')->whereIn('name', [...])->delete()` (as linhas de `role_has_permissions` saem em cascata) mais `forgetCachedPermissions()`.

### 19. O seeder está subespecificado e contradiz a linha 518 - Severidade: Major
* **Lente do revisor:** `egm-codebase-details`, `egm-style`, `egm-implementation-readiness`
* **Escopo afetado:** linhas 1106-1114 (item 36), 1226; conflito com a linha 518
* **Descrição da discrepância:**
  - A linha 518 diz que o `CrmDealSeeder` usa os contatos e usuários do `TenantContactSeeder` e do `TenantUserSeeder`. O item 36 cria os próprios, por factory. Note que `TenantUserSeeder` cria só um Administrador e `TenantContactSeeder` cria 1000 contatos aleatórios.
  - O mock (`TenantCrmController.php`) não casa com o funil novo. Os deals 4 e 5 têm `total_value` com `items => []`. O deal 3 está `won` na etapa 105, "Fechado / Ganho", que não existe no funil padrão. A etapa 103 é "Proposta Enviada". As prioridades são `alta/media/baixa`. As atividades não têm autor.
  - O plano não diz se o seeder pode rodar de novo (e-mail e documento são únicos).
  - A linha 1226 ("board devolve as do mock") não pode incluir o deal 3, porque o `board` só devolve as abertas.
* **Justificativa e recomendação:** monte uma tabela deal a deal (etapa, prioridade, status, itens livres que dão o `total_value`, autores das atividades). Use `firstOrCreate` por e-mail ou documento. Alinhe a linha 518 com o item 36 (D-01: uma só fonte). Corrija a linha 1226 para "as 4 abertas criadas pelo seeder, conferidas via `tinker`".

### 20. Os lookups não têm rate limit, ao contrário do lookup que já existe - Severidade: Major
* **Lente do revisor:** `egm-codebase-details`
* **Escopo afetado:** linhas 1088-1091, 1173-1179 (item 41)
* **Descrição da discrepância:** `tenant.documents.applicants.lookup` usa `throttle:documents-lookup` (`routes/tenant.php:285`, `app/Providers/AppServiceProvider.php:39`, coberto por `DocumentsRoutesTest.php:49-53`). `tenant.crm.lookups.contacts` devolve nome, telefone e e-mail (dados pessoais) sem limite, e o plano não registra decisão nenhuma sobre isso.
* **Justificativa e recomendação:** decida. Ou acrescenta um limiter `crm-lookup` no `AppServiceProvider`, com o arquivo na lista e um teste da rota, ou registra o motivo de não limitar (P-08).

### 21. O plano não reusa helpers que já existem para disponibilidade e para contato - Severidade: Major
* **Lente do revisor:** `egm-codebase-details`
* **Escopo afetado:** linhas 1007 (item 24), 1101-1104 (item 35)
* **Descrição da discrepância:**
  - `app/Models/Service.php:51-68` já tem `scopeAvailable()` e `isAvailable()`, mas o item 24 reimplementa a regra "status e soft delete". `Product` não tem helper equivalente, e o plano não decide se cria um.
  - O item 35 não cita `ContactService::getContactByCpfCnpj` (`app/Services/ContactService.php:84-91`), que a P13 do brief manda reusar.
  - O item 35 também não diz que `restoreByDocument` roda dentro de `$tenant->run` → `DB::transaction`, como pede o PHPDoc do próprio método.
* **Justificativa e recomendação:** use `Service::available()`/`isAvailable()`. Decida se cria `Product::scopeAvailable`/`isAvailable` (e liste o arquivo). Cite os métodos do `ContactService` e o arranjo `run` + `transaction` (P-01).

### 22. "P10/P11" do brief e "P-10/P-11" da constituição aparecem lado a lado - Severidade: Major
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linhas 786, 802, 867, 970, 988, 1141 e todo `Pnn` sem hífen na seção
* **Descrição da discrepância:** só o hífen separa dois conjuntos de regras sem relação entre si. Por exemplo, a P-10 é a stack e o Sail, e a P10 do brief são os códigos de recusa fixos. A convenção está na linha 7, longe demais para quem lê o `tasks.md` derivado.
* **Justificativa e recomendação:** na linha 786, explicite: "Aqui, `Pnn` sem hífen é padrão do `concepts_brief.md`; `P-nn` é princípio da constituição". Ou use "padrão P10 do brief" na primeira ocorrência de cada item.

### 23. "Aceita qualquer status e trava" pode ser lido como "e a trava" - Severidade: Major
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linhas 1006, 1016
* **Descrição da discrepância:** "travar" é verbo e também operação (`lock()`) no documento, e a leitura natural inverte o sentido pretendido.
* **Justificativa e recomendação:** linha 1006: "`transfer(...)`: vale em qualquer status, com ou sem trava; recusa `owner_without_permission`; grava `owner_changed`." Linha 1016: "`store(...)` é aceito em qualquer status, com ou sem trava."

### 24. "O PHPDoc corrige a referência antiga" convida a editar uma migration já aplicada - Severidade: Major
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linha 924
* **Descrição da discrepância:** "corrige" sugere mexer na `2026_10_28_100002`, o que a P-06 proíbe (o item m3 do brief já diz isso). E "o CRM passa a ter backend" não diz o que o PHPDoc novo afirma.
* **Justificativa e recomendação:** "O PHPDoc desta migration registra que o comentário "P-14 / V-15" da `2026_10_28_100002` está desatualizado (aquela migration já foi aplicada e não é editada, P-06) e que, a partir desta feature, o CRM tem rotas de escrita."

### 25. O título de `docs/arquitetura/...` dá o pedido como feito, e o corpo diz que não foi - Severidade: Major
* **Lente do revisor:** `egm-style`, `egm-implementation-readiness`
* **Escopo afetado:** linhas 1214-1217 (item 46)
* **Descrição da discrepância:** "(alterar, na conclusão, com pedido explícito)" soa como pedido já concedido, mas o corpo diz que o pedido "será feito ao autor na conclusão". Um item derivado no `tasks.md` poderia levar o implementador a editar sem autorização (D-02). O item também omite a mudança de `contacts.cell_phone` no `database_dictionary.md`.
* **Justificativa e recomendação:** título: "(alterar na conclusão, só se o autor pedir)". Corpo: "Na conclusão, pedir ao autor autorização para atualizar (D-02). Sem o pedido, nada muda." Inclua `cell_phone` no escopo.

### 26. "Leva horas neste ambiente" contradiz a duração documentada da suíte - Severidade: Major
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linha 1224
* **Descrição da discrepância:** as convenções §11 falam em "cerca de 9 min", e o design fala em "horas" sem medição. A afirmação orienta uma decisão do operador (rodar em segundo plano). Observação do sintetizador: a diferença pode vir do ambiente local (WSL2 em HD), mas o documento não cita a fonte.
* **Justificativa e recomendação:** "**Suíte completa:** antes de integrar na `dev` e na `main` (P-09), em segundo plano." Mantenha a duração só com medição e data.

---

### Nits

#### N1. Exclusão de funil com etapas e valores temporários do `reorderStages` - Severidade: Nit
* **Lente do revisor:** `egm-implementation-readiness` · **Escopo:** linhas 977-988
* A FK `crm_stages → crm_pipelines` é `restrict`. O `delete` do item 22 não diz que apaga as etapas antes, e os valores temporários do `reorderStages` não estão definidos.

#### N2. Idempotência de `lock`/`unlock` e destino inválido no `transfer` - Severidade: Nit
* **Lente do revisor:** `egm-implementation-readiness`, `egm-codebase-details` · **Escopo:** linhas 1006, 1009, 1090, 1131
* Falta dizer o que acontece em `lock` numa oportunidade já travada e em `unlock` numa destravada. Falta decidir se o `transfer` recusa um destino inativo ou excluído (brief m11). Defina "usuário ativo" pelas colunas: `users.status` e o soft delete de `2026_10_28_100004`.

#### N3. Tratamento de erro dos endpoints JSON - Severidade: Nit
* **Lente do revisor:** `egm-implementation-readiness` · **Escopo:** linhas 1169-1170
* As convenções §7 pedem `['message' => …], 500` nos endpoints JSON. O item 40 só prevê `back()->with('error')`.

#### N4. Textos de flash e máscara de CNPJ não definidos - Severidade: Nit
* **Lente do revisor:** `egm-implementation-readiness` · **Escopo:** linhas 1090, 1166
* As mensagens de sucesso estão como `'<mensagem em pt-BR>'`, e a máscara não tem formato para CNPJ (P-11).

#### N5. O checkpoint da fase 1 não roda `ClientServiceTest` - Severidade: Nit
* **Lente do revisor:** `egm-implementation-readiness`, `egm-style` · **Escopo:** linhas 914, 1223
* O item 11 muda `hasRemainingRoles()`, mas o checkpoint não roda `ClientServiceTest`. Na linha 1223, liste só o que falta (`ClientServiceTest`, `StoreContactRequestTest`, `ContactDocumentTest`), sem repetir os testes que os checkpoints já rodam.

#### N6. Casos de motivo de perda dentro de `CrmPipelineServiceTest` - Severidade: Nit
* **Lente do revisor:** `egm-implementation-readiness`, `egm-style` · **Escopo:** linhas 1068-1070, 1076
* Crie `CrmLossReasonServiceTest.php` e ponha no checkpoint.

#### N7. O caso "outro funil já padrão" precisa de setup - Severidade: Nit
* **Lente do revisor:** `egm-codebase-details` · **Escopo:** linha 911
* O tenant compartilhado já tem o funil `default` criado pela `seed_crm_defaults`. Descreva o setup do caso.

#### N8. O autor de uma atividade perde a visibilidade depois da transferência - Severidade: Nit
* **Lente do revisor:** `egm-codebase-details` · **Escopo:** linhas 1016-1019
* Decida se, além de ser o autor, o usuário também precisa ver a oportunidade para editar ou excluir a atividade.

#### N9. Assinaturas incompletas ou inconsistentes - Severidade: Nit
* **Lente do revisor:** `egm-codebase-details`, `egm-style` · **Escopo:** linhas 979-987, 1002-1006, 1016-1018, 1082, 1090
* `metrics(User, CrmPipeline)` não recebe `Tenant`. Há assinaturas sem tipo de retorno e parâmetros sem nome. As convenções §5.3 exigem tipo de retorno explícito, por exemplo `update(int $id, array $data, Tenant $tenant): CrmPipeline`.

#### N10. O `detail` chama a policy dentro do service - Severidade: Nit
* **Lente do revisor:** `egm-codebase-details` · **Escopo:** linha 1085
* A linha 430 põe a policy no controller. Escolha uma das duas camadas.

#### N11. `CrmDealHistory` com `HasFactory` e sem factory - Severidade: Nit
* **Lente do revisor:** `egm-codebase-details` · **Escopo:** linhas 890-897
* Tire `HasFactory` do model ou liste `CrmDealHistoryFactory`.

#### N12. "Por quê" vazio e modelo de item inconsistente - Severidade: Nit
* **Lente do revisor:** `egm-style` · **Escopo:** linhas 841, 883, 897, 1011, 1171; 1042-1074; 1158-1160
* Alguns "Por quê" só repetem a mudança. Os itens 28-31 não têm o campo. As linhas 1070 e 1074 trazem um parágrafo onde caberiam bullets, e as linhas 1158-1160 trazem os caminhos no corpo, não no título. Dê o motivo com a fonte (ex.: linha 897, "convenções §4") ou tire o campo, e use o mesmo modelo em todos os itens.

#### N13. Fragmentos sem verbo e sem concordância - Severidade: Nit
* **Lente do revisor:** `egm-style` · **Escopo:** linhas 980, 1001, 1047-1055, 1070, 1103, 1168
* Exemplos de reescrita:
  - "mover para uma etapa de outro funil é recusado (`stage_mismatch`)";
  - "um motivo em uso só pode ser desativado";
  - "com ao menos uma etapa";
  - "`store` e `update` não mudam";
  - "sem repetir as violações V8 e V9".

#### N14. Registro coloquial - Severidade: Nit
* **Lente do revisor:** `egm-style` · **Escopo:** linhas 788, 909, 999, 1070, 1162, 1190
* Troque:
  - "direto" → "diretamente";
  - "se vier" → "se for informado";
  - "apagado de vez" → "excluído com `forceDelete`";
  - "P11 inteira" → "todos os casos da P11";
  - "controllers finos" → "controllers sem regra de negócio".

#### N15. Termos e referências imprecisos - Severidade: Nit
* **Lente do revisor:** `egm-style` · **Escopo:** linhas 879, 888, 912, 932, 957, 974, 1009, 1099, 1133
* Itens a corrigir:
  - "oportunidade viva" → "não excluída";
  - "com o mesmo PHPDoc" → diga o que cada PHPDoc registra;
  - `$existing` → apresente a variável;
  - "cargo já ajustado" → "cargo que já tem alguma `crm.*`";
  - "contexto aberto" → "contexto de tenant inicializado" (P-01);
  - "a decisão do autor" → dê a data e a seção.

#### N16. Estilo dos números - Severidade: Nit
* **Lente do revisor:** `egm-style` · **Escopo:** linhas 907, 910, 922, 946, 949
* "sete", "quatro" e "seis" convivem com "12" e "31". Use algarismos em todas as contagens.

#### N17. "Motivos do sistema" × "de sistema", e `CrmCatalogInUseException` para algo que não é uso - Severidade: Nit
* **Lente do revisor:** `egm-style` · **Escopo:** linhas 969, 992
* Padronize "de sistema". Faça do service o sujeito da recusa. Avalie um nome de exceção que cubra o motivo reservado ao sistema, ou registre por que a exceção atual serve.

#### N18. Vírgula decimal dentro de code span - Severidade: Nit
* **Lente do revisor:** `egm-style` · **Escopo:** linha 1046
* `quantity = 1,5` → `quantity = 1.5`.

#### N19. "As chaves de `board` e `list`" aponta o nível errado - Severidade: Nit
* **Lente do revisor:** `egm-style` · **Escopo:** linha 1119
* A comparação com `Deal.ts` vale para cada item de `deals`, não para as chaves de topo.

#### N20. Casos de teste e de checagem sem resultado esperado claro - Severidade: Nit
* **Lente do revisor:** `egm-style` · **Escopo:** linhas 1123, 1194
* Linha 1123: diga em que mês conta uma oportunidade ganha às 23h30 do último dia em São Paulo (02h30 UTC do dia 1º). Linha 1194: "tipo sem a coluna" → "item de produto sem `product_id`, ou item livre com `product_id`".

#### N21. Afirmações maiores que a evidência - Severidade: Nit
* **Lente do revisor:** `egm-style` · **Escopo:** linhas 1024, 1066, 1204, 1208, 1212
* Linha 1066: o teste mostra que a Action funciona dentro de `run` e transação externos, não que a `proposta-no-funil` vai poder usá-la. Linha 1204: "A feature não prevê corrigir nem criar violação". Linha 1024: diga qual é a pasta (`app/Actions/`). "Pedido do autor" aparece em duplicidade nas linhas 1208 e 1212.

#### N22. `hasModule` devolve um mapa, não um bool - Severidade: Nit
* **Lente do revisor:** `egm-style` · **Escopo:** linha 1007
* Explicite o retorno: `['products' => bool, 'services' => bool]` (`app/Models/Tenant.php:84`).
