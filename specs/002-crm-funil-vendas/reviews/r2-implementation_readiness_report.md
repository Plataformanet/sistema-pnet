# Relatório de revisão Goldfish: Teste de prontidão para implementação (Estágio 9, rodada 2)

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md` (linhas 863-1443, "## Plano de implementação detalhado" até o fim)

**Veredito:** o plano não está pronto para implementação. Há 2 Blockers, 16 Majors e 27 Nits.

## Status dos revisores

| Revisor | Padrão | Status |
| --- | --- | --- |
| `egm-implementation-readiness` | `implementation-readiness-standard` | completed |
| `egm-codebase-details` | `implementation-readiness-standard` | completed |
| `egm-style` | rubrica padrão | completed |

Os achados que mais de um revisor apontou foram unidos num só item, com todas as lentes que o apontaram. Quando os revisores deram severidades diferentes, vale a maior, com o motivo registrado no achado.

---

## Achados priorizados (Blockers → Majors → Nits)

### 🔴 B1. As abilities `updateActivity` e `deleteActivity` não chegam à `CrmDealPolicy`. Severidade: Blocker
* **Lentes:** `egm-codebase-details` (Blocker), `egm-implementation-readiness` (Major)
* **Escopo:** linhas 1157, 1163 (item 27) e 1364 (item 40); tabela de rotas nas linhas 593-594
* **Problema:**
  * O item 27 declara `updateActivity(User, CrmActivity)` e `deleteActivity(User, CrmActivity)` na `CrmDealPolicy`.
  * O item 40 manda chamar `Gate::authorize(<ability>, $registro)`.
  * O Laravel resolve a policy pela classe do primeiro argumento. Com um `CrmActivity`, ele procura uma `CrmActivityPolicy`, que não existe. A ability é negada, e editar ou excluir atividade dá sempre 403.
* **Recomendação:** seguir o padrão que o projeto já usa:
  * a policy é `app/Policies/ProposalPolicy.php:72`, com `downloadDocument(User, Proposal, ProposalDocument)`;
  * o controller é `app/Http/Controllers/TenantProposalDocumentController.php:47`, com `Gate::authorize('downloadDocument', [$proposal, $document])`.

  Para a 002, isso dá:
  * assinaturas `updateActivity(User, CrmDeal, CrmActivity)` e `deleteActivity(User, CrmDeal, CrmActivity)`;
  * chamada `Gate::authorize('updateActivity', [$activity->deal, $activity])` no item 40;
  * no item 31, testes pela `Gate`, e não só pela chamada direta ao método da policy.
* **Severidade:** fica Blocker porque a funcionalidade não funcionaria em nenhum caso.

### 🔴 B2. A J7 cria um segundo tenant dentro de um teste com `sharedTenant()` e quebra o isolamento por transação da suíte. Severidade: Blocker
* **Lentes:** `egm-codebase-details` (B2 e M3), `egm-implementation-readiness` (N3)
* **Escopo:** linhas 868 e 1304 (item 37); linha 1046 (item 18, opção `provisionTenantForPermissions()`)
* **Problema:**
  * `beginShared()` abre uma transação na conexão `tenant` (`tests/Support/TenantRegistry.php:72-80`).
  * Criar ou inicializar outro tenant chama `DatabaseManager::connectToTenant()` → `purgeTenantConnection()` (`vendor/stancl/tenancy/src/Database/DatabaseManager.php:41-43,77-80`). Isso desconecta a conexão e perde a transação.
  * Ao voltar para o T1, o `run()` reconecta sem transação. Daí em diante, o que o teste grava fica gravado de vez no banco compartilhado e contamina a suíte.
  * Nenhum teste usa `createTenant()` hoje (o helper está em `tests/Pest.php:81`). O `TenantPermissionServiceTest`, que cria tenants reais, não usa `sharedTenant()`.
  * Além disso, `provisionTenantForPermissions()` está declarada em `tests/Feature/TenantPermissionServiceTest.php:16-30`, não em `tests/Pest.php`. Ela não existe quando o `CrmPermissionsTest.php` roda sozinho, como no ponto de checagem da linha 1062.
* **Recomendação:**
  * Pôr a J7 num arquivo próprio (por exemplo `tests/Feature/CrmTenantIsolationTest.php`), sem `sharedTenant()` no `beforeEach` e com dois tenants reais.
  * Retirar do item 18 a opção `provisionTenantForPermissions()`, ou mandar movê-la para `tests/Pest.php` e incluir esse arquivo na lista de alterados.

---

### 🟡 M1. O item 18 manda mudar uma asserção que continua certa. Severidade: Major
* **Lentes:** `egm-implementation-readiness`, `egm-codebase-details`
* **Escopo:** linhas 1042-1044
* **Problema:**
  * O teste de `tests/Feature/CrmPermissionsTest.php:57-84` apaga as `crm.%`, e as ligações em `role_has_permissions` saem junto.
  * Depois ele roda só a migration antiga `2026_10_28_100009`, que dá as permissões só ao Administrador (linhas 49-53 dela). Ela não chama `applyRoleDefaults()` nem `applyCrmRoleDefaults()`.
  * Então o Analista continua sem `crm.deals.view`, e o `toBeFalse()` atual segue correto. Seguir o plano deixa o teste vermelho.
* **Recomendação:**
  * Tirar esse bullet do item 18.
  * Corrigir o porquê do bullet anterior:
    * o teste das linhas 27-34 muda por causa da migration central nova;
    * o das linhas 49-55 muda pelo `apply()` do `TenantRegistry`;
    * nenhum dos dois muda por causa do `applyRoleDefaults()`.

### 🟡 M2. O teste "a migration central é idempotente" roda no banco do tenant. Severidade: Major
* **Lente:** `egm-codebase-details`
* **Escopo:** linhas 1046-1047
* **Problema:** com `sharedTenant()` ativo, a conexão padrão é a do tenant (`tests/Support/TenantRegistry.php:74-77`). Um `require` + `->up()` da migration central gravaria em `permissions` do tenant, que não tem `module_id`.
* **Recomendação:** rodar a migration dentro de `tenancy()->central(fn () => (require database_path('migrations/central/...'))->up())`, como em `tests/Feature/ServicesUnificationTest.php:36`.

### 🟡 M3. O `StoreCrmPipelineRequest` não valida as etapas, e a etapa não tem padrão de cor nem de probabilidade. Severidade: Major
* **Lentes:** `egm-implementation-readiness`, `egm-style`
* **Escopo:** linhas 1090, 1343 e 1345 (contra as linhas 279 e 492)
* **Problema:**
  * O item 22 cria o funil "com as etapas de `$data['stages']`, com ao menos uma".
  * O request só valida `name`. Como o controller usa `validated()`, `stages` nunca chega ao service.
  * `color` e `probability` são NOT NULL e não têm padrão (linha 279). Mesmo assim, o `StoreCrmStageRequest` deixa `probability` opcional e não diz se `color` é obrigatória.
* **Recomendação:**
  * Acrescentar ao request `stages` como array obrigatório com `min:1`, e as regras `stages.*.name`, `stages.*.color` e `stages.*.probability` iguais às do `StoreCrmStageRequest`.
  * Definir se `color` é obrigatória ou tem padrão, e qual é o padrão de `probability`.
  * Refletir os padrões na migration (`->default(...)`).

### 🟡 M4. O `ChangeCrmDealPipelineRequest` aceita `crm_stage_id`, mas o service não recebe etapa. Severidade: Major
* **Lentes:** `egm-implementation-readiness`, `egm-codebase-details`, `egm-style`
* **Escopo:** linha 1336 (contra a linha 1116 e a P7, linha 407)
* **Problema:** a assinatura `changePipeline(int $id, int $pipelineId, User $actor, Tenant $tenant)` não recebe etapa e manda sempre para a primeira etapa do funil novo. O implementador não sabe se ignora o campo, se o recusa ou se o usa.
* **Recomendação:** tirar `crm_stage_id` do request, o que é coerente com a P7. A outra saída é incluí-lo na assinatura, com a regra de validação contra o funil novo.

### 🟡 M5. O `handleBySystem` não diz como recusa um código inexistente ou que não é de sistema. Severidade: Major
* **Lentes:** `egm-implementation-readiness`, `egm-style`
* **Escopo:** linhas 1146 e 1150 (tabela do item 9, linhas 933-944)
* **Problema:**
  * O texto diz "recusa um código que não seja `is_system`", mas não diz com qual exceção nem com qual código do `CrmTransitionRefusalEnum`. O `system_reason` tem o sentido contrário.
  * O código que não existe no tenant não é tratado.
  * Esse é o contrato com a `proposta-no-funil`, e as outras recusas do mesmo parágrafo citam o código.
* **Recomendação:** fixar o comportamento, por exemplo `InvalidArgumentException` (erro de programação de quem chama) para os dois casos, e acrescentar os casos ao item 29.

### 🟡 M6. As chaves dos erros de validação dos itens não estão definidas por método. Severidade: Major
* **Lente:** `egm-implementation-readiness`
* **Escopo:** linhas 946-951, 1110-1124, 1172, 1329 e 1401
* **Problema:**
  * O item 9 mistura `items.*.item_type` com `discount` sem prefixo.
  * Não está dito qual chave sai no `store`, que tem vários itens, nem no `storeItem`/`updateItem`, que têm um só.
  * O item 24 não diz que o `store` aplica aos itens as mesmas checagens do `storeItem` (módulo, disponibilidade e desconto).
  * Os testes do item 28 ("erro em `discount`") dependem da chave exata.
* **Recomendação:**
  * Tabela de chaves: no `store`, `items.{índice}.<campo>`; no `storeItem` e no `updateItem`, `<campo>`.
  * Dizer que o `store` usa a mesma rotina privada de validação de item.

### 🟡 M7. A semântica do `updateItem` e do `UpdateCrmDealItemRequest` está aberta. Severidade: Major
* **Lentes:** `egm-implementation-readiness`, `egm-codebase-details`
* **Escopo:** linhas 1118, 1326-1329 e 1340
* **Problema:**
  * As regras dependem de `item_type`, que não vem no corpo: `name` e `unit_price` são obrigatórios no item livre, e o desconto é conferido no `after()`.
  * Não está dito se o update é parcial ou completo.
  * Não está dito o que acontece com `name` num item de catálogo.
  * Não está dito quais valores o `after()` usa num update parcial.
* **Recomendação:**
  * Regras campo a campo do update, com `sometimes` ou obrigatórias.
  * `name` conferido no service conforme o tipo gravado.
  * A conta do desconto só no service, com os valores finais do item.
  * Dizer se o request lê o item pela rota.

### 🟡 M8. A exclusão de etapa e de motivo de perda não conta as oportunidades com soft delete. Severidade: Major
* **Lentes:** `egm-implementation-readiness`, `egm-codebase-details`
* **Escopo:** linhas 1092, 1096 e 1102 (regras nas linhas 494 e 499); testes nas linhas 1199 e 1206
* **Problema:**
  * Só o `delete` do funil diz "contando com `withTrashed`".
  * As FKs `restrict` de `crm_deals.crm_stage_id` e de `crm_deals.crm_loss_reason_id` (linhas 290 e 883) valem também para as linhas com soft delete.
  * Uma contagem sem `withTrashed` deixa a exclusão chegar ao banco, que lança `QueryException`. O usuário recebe o flash `error` genérico, e não o `warning` da `CrmCatalogInUseException`.
* **Recomendação:** escrever "contando com `withTrashed()`" no `deleteStage` e no delete de motivo, e acrescentar aos itens 30 e 31 um caso com uma oportunidade excluída que aponta para a etapa ou para o motivo.

### 🟡 M9. O `list` não diz qual funil vale sem o filtro de funil. Severidade: Major
* **Lente:** `egm-implementation-readiness`
* **Escopo:** linhas 1230 e 1296 (contrato na linha 554)
* **Problema:**
  * `stages` e `metrics` exigem um `CrmPipeline`, mas `pipeline_id` é opcional.
  * Sem o filtro, não estão definidos:
    * o funil de onde saem `stages` e `metrics`;
    * o escopo de `deals`;
    * o `status` padrão;
    * o tipo de `deals` (`LengthAwarePaginator` com `withQueryString`, como na §10.2, ou array);
    * o tamanho da página.
* **Recomendação:** fixar o comportamento, por exemplo "sem `pipeline_id`, `stages` e `metrics` vêm do funil padrão; `deals` é `paginate(25)->withQueryString()`", e testar o caso sem filtro no item 37.

### 🟡 M10. O `CrmHttpTest` não diz como chamar o controller nem como verificar o 403. Severidade: Major
* **Lentes:** `egm-implementation-readiness`, `egm-codebase-details`
* **Escopo:** linhas 1394-1399
* **Problema:**
  * O modelo citado (`tests/Feature/TenantDriveControllerTest.php:46-55`) chama o controller direto. Nesse modo, o `Gate::authorize` lança `AuthorizationException` e não sai uma "resposta 403".
  * A frase "pela rota" contradiz a chamada direta.
  * O plano não diz como montar o Form Request tipado nem a sessão e a URL anterior que o `redirect()->back()->with(...)` exige.
* **Recomendação:** descrever a mecânica:
  * `formRequest(StoreCrmDealRequest::class, [...])`;
  * `setLaravelSession(app('session.store'))`;
  * conferir o flash com `session('success')`;
  * no caso negado, `expect(fn () => ...)->toThrow(AuthorizationException::class, '<mensagem>')`.

### 🟡 M11. O teste de contrato não confere as chaves de `items` e `activities` contra o tipo TS. Severidade: Major
* **Lente:** `egm-implementation-readiness`
* **Escopo:** linhas 1292-1293 (contrato na linha 557)
* **Problema:**
  * O `CrmActivity` de `resources/js/types/crm/Deal.ts` tem `created_at`, e o contrato não tem.
  * Nos itens, o TS usa `item_id`, e o contrato usa `product_id`/`service_id`.
  * Como só `deals` é comparado com o TS, o teste fixaria essas diferenças, e a 003 precisa da data da atividade.
* **Recomendação:**
  * Comparar também as chaves de `items` e de `activities` com o TS, listando as diferenças aceitas.
  * Acrescentar `created_at` às atividades e alinhar a linha 557.

### 🟡 M12. Falta alterar `app/Models/ProductCategory.php`, e o `ProductFactory` não lista os campos obrigatórios. Severidade: Major
* **Lentes:** `egm-implementation-readiness`, `egm-codebase-details`
* **Escopo:** linhas 990-994 (item 12a)
* **Problema:**
  * `app/Models/ProductCategory.php:8-10` não usa `HasFactory`, então `ProductCategory::factory()` não funciona. O modelo citado, `ServiceFactory`, só funciona porque `ServiceCategory` tem `HasFactory` (`app/Models/ServiceCategory.php:12-13`).
  * `products` exige `sku`, `barcode` (com `unique(['sku','barcode'])`), `cost_value` e `unit_of_measure` (`database/migrations/tenant/2026_05_11_130945_create_products_table.php:18-25,31`).
* **Recomendação:**
  * Incluir "`app/Models/ProductCategory.php` (alterar): acrescenta `HasFactory`".
  * Listar no item 12a os campos que o `ProductFactory` preenche.

### 🟡 M13. O `CrmActivity` não tem a relação `deal()`, e as FKs das relações não são declaradas. Severidade: Major
* **Lentes:** `egm-codebase-details` (M5), `egm-implementation-readiness` (N10)
* **Escopo:** linha 967 (item 10), linhas 1133 e 1163
* **Problema:**
  * O `findById` carrega a atividade com a oportunidade, e a policy confere a oportunidade da atividade. Mas o item 10 dá ao `CrmActivity` só `author()`. O `CrmDealItem` e o `CrmDealHistory` também ficam sem a relação inversa.
  * `owner()`, `author()`, `pipeline()`, `stage()` e `lossReason()` não seguem a inferência do Eloquent para `user_id`, `crm_pipeline_id`, `crm_stage_id` e `crm_loss_reason_id`.
  * Numa oportunidade com soft delete, `$activity->deal` volta `null`, e a policy quebra com erro 500.
* **Recomendação:**
  * Acrescentar `deal()` em `CrmActivity`, `CrmDealItem` e `CrmDealHistory`.
  * Declarar a FK de cada relação, por exemplo `belongsTo(User::class, 'user_id')`.
  * Definir 404 no `findById`, com `whereHas('deal')`, para a atividade de uma oportunidade excluída.

### 🟡 M14. O `StoreCrmQuickContactRequest` não reaproveita `CpfRule`/`CnpjRule` nem nomeia o enum. Severidade: Major
* **Lentes:** `egm-codebase-details` (M9), `egm-implementation-readiness` (N9)
* **Escopo:** linha 1350
* **Problema:**
  * O request confere só o tamanho do documento.
  * O projeto já tem `app/Rules/CpfRule.php` e `app/Rules/CnpjRule.php`. O `StoreContactRequest` tira a máscara em `prepareForValidation()` e aplica a regra conforme o tipo (`app/Http/Requests/StoreContactRequest.php:23-28,41-46`).
  * O enum existe em `app/Enums/PersonTypeEnum.php:11-12`, mas o plano não o nomeia.
  * O plano não diz se `type` é obrigatório.
* **Recomendação:**
  * `Rule::enum(PersonTypeEnum::class)`.
  * Tirar a máscara em `prepareForValidation()`.
  * `CpfRule` para PF e `CnpjRule` para PJ.

### 🟡 M15. O `MoneyHelper::lineGross` pode estourar o `int`, e o parse de `quantity` não está definido. Severidade: Major
* **Lentes:** `egm-codebase-details` (M11), `egm-implementation-readiness` (N8)
* **Escopo:** linhas 1076 e 1327-1329
* **Problema:**
  * `quantity` vai até 9.999.999.999 centésimos, e `unit_price` e `discount` não têm máximo.
  * A partir de cerca de R$ 9,2 milhões de preço unitário, o produto passa do `PHP_INT_MAX`, vira `float`, e o `intdiv()` lança `TypeError` (500).
  * O plano não diz como `lineGross(string $quantity, ...)` interpreta `"1"`, `"1.5"`, um `float` vindo do request ou notação científica.
* **Recomendação:**
  * Definir um `max` para `unit_price` e `discount` que garanta que o produto cabe em `int`, e declarar o limite no PHPDoc.
  * Definir o parse, por exemplo separar pelo ponto ou usar `bcmul`.

### 🟡 M16. A ordem de execução declarada é contradita pelo item 33 (`CrmLookupService`). Severidade: Major
* **Lentes:** `egm-style` (Major), `egm-implementation-readiness` (Nit), `egm-codebase-details` (Nit)
* **Escopo:** linhas 865 e 1240-1242 (com as linhas 1110 e 1117)
* **Problema:**
  * A linha 865 diz que a ordem é a de execução.
  * O item 33 está na Fase 4, mas diz que é criado no início da Fase 3, só com `validOwnersQuery`. O item 24, da Fase 3, já depende desse método.
* **Severidade:** fica Major porque o `tasks.md` derivado segue a ordem do documento e chegaria ao ponto de checagem da Fase 3 sem a classe.
* **Recomendação:**
  * Criar um item 23a na Fase 3: "`app/Services/CrmLookupService.php` (criar, só `validOwnersQuery`)".
  * Deixar o item 33 como "(alterar: acrescenta `contacts`, `catalogItems` e `owners`)".

---

### 🟢 Nits

| # | Linhas | Lentes | Achado | Recomendação |
| --- | --- | --- | --- | --- |
| N1 | 865 | style | A nota sobre `Pn`/`P-nn` depende de "o resto do documento", que não existe no `tasks.md`. | Escrever a frase de forma independente. |
| N2 | 878, 890, 908, 969, 988, 1085, 1128, 1373 | style | Os campos "Por quê" repetem o quê. | Tirar o campo ou usar "Origem: decisão N". |
| N3 | 971-1001, 1074, 1167-1222, 1289-1313, 1358-1404 | style | A numeração tem sufixos (10a, 12a, 20a, 30a, 30b), os itens do mesmo tipo têm campos diferentes, e o título do item 40 foge do padrão. | Renumerar, uniformizar os campos e pôr os caminhos no título do item 40. |
| N4 | 1043-1044 | style | "as 15 permissões" não diz de qual cargo, e o teste é citado por número de linha. | "as 15 `crm.*` no Administrador"; citar os testes pela descrição. |
| N5 | 1052 | style | "a reescrita fica escrita aqui" é obscura. | Reescrever a frase com a referência à §11 (teste reescrito, não apagado). |
| N6 | 1060-1062 | style, readiness, codebase | A busca "outros usos em `tests/`" fica em aberto. Hoje ela só acharia o `CrmPermissionsTest.php:103`; os usos em `ProposalPolicyTest`, `ProposalServiceTest`, `ReportZipBuilderTest` e `ServicesUnificationTest` não dependem de `crm.*`. | Trocar por "nenhum outro teste muda" e fechar o comando. |
| N7 | 1107 | style | "salvo onde dito" não diz onde. | Nomear `recalculateTotal` e `lock`. |
| N8 | 1113 | style | "data" é ambíguo no `update`. | Listar os campos: `title`, `priority`, `expected_close_date`, `contact_id`. |
| N9 | 1175 | style | "trocar item" não bate com a matriz. | "incluir, alterar ou excluir item". |
| N10 | 1194 | style | A segunda frase repete o caso da primeira. | Tirar a segunda frase. |
| N11 | 1248 | style | "O limite" pode ser confundido com o rate limit. | "Cada busca devolve no máximo 20 itens". |
| N12 | 1261 | style | "Só dígitos" aparece duas vezes, e não fica claro quem limpa o documento. | Atribuir a limpeza ao mutator do `Contact` (RN-CAD-01). |
| N13 | 1268-1286 | style, readiness, codebase | Faltam dados no `CrmDealSeeder`. | Ver a lista abaixo da tabela. |
| N14 | 1326-1352 | style | Os números misturam a notação brasileira com o ponto decimal, e os tamanhos não dizem a unidade. | Uma notação só nos valores de código e "até N caracteres". |
| N15 | 1329, 1356 | style | A regra do desconto é explicada duas vezes. | Manter só no "Por quê". |
| N16 | 1370 | style, codebase | O `Log::error` leva `'id' => $id`, que não existe no `store`; "(P-08; sem V8 e V9)" está elíptico. | "`'id'` quando houver" e "sem repetir V8 e V9". |
| N17 | 1416, 1420/1424, 1428, 1434-1436 | style | Há afirmações não verificadas ("não corrige nem cria violação"), "a pedido do autor" repetido, referentes ambíguos ("as duas"), arquivos repetidos e "num ambiente comum" vago. | Calibrar as frases e citar "cerca de 9 min (§11)". |
| N18 | 930 | readiness | Os rótulos pt-BR do `CrmActivityTypeEnum::label()` não estão escritos. | Listar: Ligação, Reunião, E-mail, Tarefa, Anotação. |
| N19 | 1366, 1370-1371 | readiness | As mensagens flash por rota, os nomes dos métodos de quatro controllers e o status do `contacts.store` para um contato existente ficam abertos. | Tabela rota → método → flash/status. |
| N20 | 1092 | readiness | A ordem das recusas da P11 no `delete` do funil não está dita. Ela decide a mensagem e o teste do "último funil", porque o funil semeado é o padrão e o único. | Fixar a ordem. |
| N21 | 1247 | readiness | Com `User::permission('crm.deals.edit')`, o Spatie lança `PermissionDoesNotExist` num tenant sem a permissão. | Dizer qual consulta usar e o comportamento nesse caso. |
| N22 | 1386-1390 | readiness | Falta um caso que confira que a chave do limitador `crm-lookup` separa tenants. | Seguir o modelo de `DocumentsRoutesTest.php:55-67`. |
| N23 | 1214-1220 | readiness | O item 31 não cobre `transfer` nem `addActivity`. O item 28 não cobre as operações sem efeito (mesma etapa, mesmo dono) nem o recálculo do total no `updateItem` e no `deleteItem`. | Acrescentar os casos. |
| N24 | 869, 1056, 1037/668 | codebase | Três referências estão imprecisas. | Ver a lista abaixo da tabela. |
| N25 | 1011, 1435 | codebase | O `deleteIfOrphaned()` também é chamado em `EmployeeService.php:71` e em `SupplierService.php:69`. | Incluir `EmployeeServiceTest` e `SupplierServiceTest` no ponto de checagem. |
| N26 | 1027 | codebase | `array<string, array<int, string>>` não é tipo de retorno PHP válido. | `: array`, com a forma no `@return`. |
| N27 | 1159 | codebase | Não está dito como o `delete` da policy reaproveita o `update`, que devolve `Response`. | Por exemplo, `$this->update(...)->allowed()`. |

**Detalhe do N13 (`CrmDealSeeder`):**
* Faltam o e-mail, a senha e o status dos usuários.
* Faltam o tipo, o documento, o e-mail e o celular dos contatos (colunas NOT NULL).
* Faltam o `expected_close_date` e o `created_at` das oportunidades.
* Não está dito se o seeder usa os services (gerando histórico) ou grava direto, nem como o `total_value` é preenchido.
* Itens e atividades devem ser criados só com `wasRecentlyCreated`, para a reexecução não duplicá-los.
* O `firstOrCreate` por `cpf_cnpj` falha com um contato em soft delete, por causa do `unique` no documento.
* A unidade da tabela (centavos) não está dita.
* "Nível" difere do mock, que tem "Nivel" (`TenantCrmController.php:145`).
* O comando padrão do projeto é `tenants:run db:seed --option="class=..."` (`composer.json:86`).

**Detalhe do N24 (referências imprecisas):**
* `CrmPermissionsTest.php:66-73` → o insert fica nas linhas 65-72. Vale citar também o `unificationInsertTenantModule` (`ServicesUnificationTest.php:73`).
* O teste de `TenantPermissionServiceTest.php` começa na linha 85, e a linha 94 é a da asserção.
* "como a `2026_12_04_100002`" vale só para o `up()` dela (linha 38). O `down()` só limpa o cache.

---

## Referências conferidas e corretas (`egm-codebase-details`)

* **Helpers e suporte de teste:** `tests/Pest.php:69/81/166`, `tests/Support/TenantRegistry.php:62-65` e `CrmPermissionsTest.php:19-25/61-64`.
* **Models e services:** `app/Models/Service.php:51-68`, `app/Models/Tenant.php:84` (com o uso em `HandleInertiaRequests.php:98`), `ContactService.php:84-91`, o PHPDoc de `restoreByDocument` e `ApplicantService.php:56-63`.
* **Suporte, provider e controllers:** `DocumentMaskHelper::mask`, o `documents-lookup` em `AppServiceProvider.php:37-39`, `ConvertQuoteToProposalAction`, `TenantApplicantLookupController` e `TenantCrmController`.
* **Testes e documentos:** `DocumentsRoutesTest`, `MoneyColumnsTest` (`bigint unsigned`), `resources/js/types/crm/Deal.ts`, o comentário em `routes/tenant.php:101`, o comando da §8, `database_dictionary.md` e `system_routes.md`.
* **Contagens:**
  * migrations: 9 de tenant e 1 central;
  * rotas: 31 novas e 2 existentes;
  * permissões: 13 novas e 2 existentes, somando 15.
