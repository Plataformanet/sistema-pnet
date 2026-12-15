# Relatório da Etapa 9: prontidão para implementação (rodada 3)

**Alvo:** `specs/002-crm-funil-vendas/design.md`, linhas 932 a 1616 (DetailedRange).

**Revisores:**

| Revisor | Padrão | Status | 🔴 | 🟡 | 🟢 |
| --- | --- | --- | --- | --- | --- |
| `egm-implementation-readiness` | `implementation-readiness-standard` | completed | 0 | 11 | 15 |
| `egm-codebase-details` | `implementation-readiness-standard` | completed | 2 | 6 | 10 |
| `egm-style` | — | completed | 0 | 7 | 20 |

**Contexto dado aos revisores:** constituição, convenções, violações conhecidas, `docs/modulos/crm/overview.md`, brief da integração, `concepts_brief.md` da feature e os relatórios consolidados r1 e r2.

**Achados repetidos entre revisores:**

| Tema | Achados |
| --- | --- |
| `formRequest()` e `$request->user()` nos testes | `egm-codebase-details-3-B1` e `egm-implementation-readiness-3-M6` |
| Tipo `CrmActivity` do TS | `egm-codebase-details-3-B2` e `egm-implementation-readiness-3-M10` |
| Método de checagem de permissão | `egm-codebase-details-3-M3` e `egm-implementation-readiness-3-M1` |
| Permissão da Fase 2 no teste da Fase 1 | `egm-codebase-details-3-M5` e `egm-implementation-readiness-3-M8` |
| Troca de contato e `deleteIfOrphaned` | `egm-codebase-details-3-M8`, `egm-implementation-readiness-3-N2`, `-N12` e `-N14` |
| Estouro de `int` | `egm-codebase-details-3-M6` e `egm-implementation-readiness-3-N13` |
| Agrupamento do `orWhereHas` | `egm-codebase-details-3-N4` e `egm-implementation-readiness-3-N1` |
| `int $id` nas rotas | `egm-codebase-details-3-N8` e `egm-implementation-readiness-3-N11` |
| `lookups.owners` sem request | `egm-codebase-details-3-N10` e `egm-style-3-P-N16` |

---

## `egm-codebase-details` (precisão técnica e reuso)

**Veredito:** não está pronto. Todos os arquivos, linhas e padrões citados pelo plano foram conferidos no repositório.

### 🔴 egm-codebase-details-3-B1. O `formRequest()` não serve para testar falha de validação nem para chamar o controller
- **Linhas:** 940, 1561 e 1572–1576.
- **Problema:**
  - O helper não configura o redirector. Quando a validação falha, o `failedValidation()` chama `getRedirectUrl()` com o redirector nulo. O resultado é um `Error` ("Call to a member function getUrlGenerator() on null"), e não uma `ValidationException`. Os quatro casos de Form Request do item 50 são de dados inválidos, então todos quebram.
  - O helper também não configura o user resolver. O controller passa `$request->user()` ao service, que recebe `null` num request criado à mão (o `actingAs` não afeta esse resolver). O resultado é um `TypeError` no parâmetro `User $actor`.
  - O `TenantDriveControllerTest`, citado como modelo, não usa `formRequest()` nem `setLaravelSession`.
- **Evidência:**
  - `tests/Pest.php:166-173` só faz `create`, `setContainer` e `validateResolved`.
  - `FormRequest.php:284-300`: o `failedValidation` usa `$this->redirector`.
  - `tests/Feature/AccountBalanceServiceTest.php:101-116`: o PHPDoc do helper `validateRequest` diz que ele existe porque o `formRequest()` global falha com "erro de URL".
  - `tests/Feature/RegistryProtocolRequestTest.php:22-41` resolve com `setRedirector` e `setRouteResolver`.
  - `setUserResolver` aparece em `DocumentsRoutesTest.php:61`, `RedirectProposalRestrictedUsersTest.php:22` e `ProposalRequestTest.php:226`.
  - O modelo real de "`formRequest` + sessão + controller" é o `tests/Feature/AuthTenantLoginRedirectTest.php:19-30`.
- **Correção:**
  - Nos casos de Form Request, usar um helper local no modelo do `registryProtocolRequestErrors`, ou alterar o `formRequest()` de `tests/Pest.php`, listando o arquivo como "alterar".
  - No `CrmHttpTest`, chamar `$request->setUserResolver(fn () => $user)`.
  - Trocar a referência ao `TenantDriveControllerTest` pelo `AuthTenantLoginRedirectTest.php:19-30`.
  - Corrigir a linha 940.

### 🔴 egm-codebase-details-3-B2. O item 43 descreve errado o tipo `CrmActivity` do TS
- **Linha:** 1403.
- **Problema:** o `CrmActivity` de `Deal.ts` já tem `user_name` e `created_at`. As chaves que faltam no TS são `type_label`, `due_date`, `completed_at` e `user_id`. Um teste escrito pela lista do plano compara o conjunto errado.
- **Evidência:** `resources/js/types/crm/Deal.ts:34-40`.
- **Correção:** a lista de diferenças aceitas passa a ser `type_label`, `due_date`, `completed_at` e `user_id`.

### 🟡 egm-codebase-details-3-M3. O plano não diz como conferir permissão no `scopeVisibleTo`, na policy e no `store`
- **Linhas:** 1038, 1200, 1250–1258 e 1419–1426.
- **Problema:** com `hasPermissionTo()`, uma permissão que não existe no tenant lança `PermissionDoesNotExist`. Os tenants do `CrmTenantIsolationTest` saem do `createTenant()` sem seed, ou seja, sem cargos nem permissões (`SeedTenantDatabaseJob.php:45-49`). O `board`, o `detail` e a `WinCrmDealAction` lançariam exceção em vez de dar "não encontrado".
- **Evidência:** `app/Policies/ProposalPolicy.php:18-79` usa `checkPermissionTo(...)`, que devolve `false` sem lançar. `app/Models/Proposal.php:120-151` tem `scopeVisibleTo` e um `isVisibleTo` memoizado.
- **Correção:** determinar `checkPermissionTo()` em todos esses pontos, acrescentar `CrmDeal::isVisibleTo(User)` no molde do `Proposal`, e criar o usuário em cada tenant do `CrmTenantIsolationTest`.

### 🟡 egm-codebase-details-3-M4. Os casos novos de tenant do `CrmPermissionsTest` precisam ligar o módulo CRM
- **Linhas:** 1129–1134.
- **Problema:** o tenant compartilhado não tem linhas em `tenant_modules`. Sem o módulo `crm` ativo, o `forTenant(tenant())` devolve `[]`, e os casos "15 ao Administrador e ao Gestor", "6 ao Vendedor e ao Analista" e "rodar duas vezes" falham. A regra da linha 939 só cobre `products` e `services`.
- **Evidência:** `tests/Support/TenantRegistry.php:54-65`, `app/Services/TenantPermissionService.php:52-55` e `tests/Feature/CrmPermissionsTest.php:65-72`.
- **Correção:** na linha 1129, dizer que os casos de tenant (menos o "sem o módulo CRM") inserem antes uma linha ativa do módulo `crm` em `tenant_modules`.

### 🟡 egm-codebase-details-3-M5. Um teste da Fase 1 depende de uma permissão que só nasce na Fase 2
- **Linhas:** 1092 e 1094.
- **Problema:** na Fase 1, `crm.deals.edit` não existe. Depois da Fase 2, o `TenantRegistry` a cria, e um `Permission::create` no teste quebra. Depois do item 19, os cargos Gestor, Vendedor e Analista já têm `crm.deals.edit`, então o caso "sem a permissão" precisa de um usuário sem cargo ou Financeiro.
- **Evidência:** `tests/Support/TenantRegistry.php:59-65` e `tests/Pest.php:181-194` (`userWithRole`).
- **Correção:** `Permission::findOrCreate('crm.deals.edit', 'web')` no setup; usuário sem cargo ou Financeiro no caso negativo; apagar a permissão e chamar `forgetCachedPermissions()` no caso "tenant sem a permissão".

### 🟡 egm-codebase-details-3-M6. O limite que garante o `int` pode ser furado pelo preço do catálogo
- **Linhas:** 1163, 1213 e 1453.
- **Problema:** sem `unit_price`, o service usa o `sell_value`, que não tem `max` nos requests do catálogo (`StoreProductRequest.php:32` e `StoreServiceRequest.php:31`). Um valor alto estoura a multiplicação, e o `intdiv` lança `TypeError`. A soma do `total_value` também não tem limite: cerca de 10 linhas no teto passam do `PHP_INT_MAX`.
- **Correção:** recusar no service um `sell_value` acima do limite, com `ValidationException` em `unit_price`; limitar o número de itens ou conferir a soma; testar os dois casos no item 32.

### 🟡 egm-codebase-details-3-M7. A busca de itens de catálogo deixa decisões em aberto
- **Linhas:** 1348 e 1478.
- **Problema:** não estão definidos a coluna da busca (`name`, `sku`) e o tipo de `LIKE`, a ordenação, e o que acontece com o módulo inativo (lista vazia ou erro). As colunas de saída só estão no Plano técnico (linha 593).
- **Reuso:** `Service.php:56-59` (`scopeOrdered`) e `ServiceCatalogService.php:49-68` (`options()`). O `Product` não tem `scopeOrdered`.
- **Correção:** `name LIKE %q%`, ordenado por `name`, até 20; lista vazia com o módulo inativo; saída `id`, `name` e `sell_value`; `scopeOrdered()` no `Product` (item 11) ou ordenação explícita.

### 🟡 egm-codebase-details-3-M8. Trocar o contato de uma oportunidade pode deixar o contato antigo órfão
- **Linha:** 1204.
- **Problema:** o `update` troca o `contact_id`, e o contato anterior, se foi criado pelo cadastro rápido, fica retido. Isso contradiz o motivo do `deleteIfOrphaned()` no `delete` (P-08, linha 586).
- **Correção:** decidir no item 28: chamar o `deleteIfOrphaned()` no contato antigo ou registrar a decisão de não chamar.

### 🟢 Nits de `egm-codebase-details`
1. **Linha 1119:** o `delete()` citado está só na linha 38 de `2026_12_04_100002_sync_services_permissions_and_remove_billable.php`.
2. **Linhas 582 e 1366:** o `ApplicantService.php:56-63` grava sempre `'cell_phone' => $data['phone']`, sem `??`. O `SellerService.php:48-49` faz o mesmo, com `?? ''`. O precedente é "gravar o telefone no celular", não o operador `??`.
3. **Linhas 1363 e 1364 (reuso):** o `ContactService` já tem `private findTrashedByDocument()` (`ContactService.php:113-118`). O `storeQuick` deve chamá-lo em vez de repetir a consulta.
4. **Linha 1053:** os escopos do projeto devolvem `Builder` (`Service.php:51`, `Proposal.php:120`), e o plano fixa `: void`. Sem agrupar o `whereHas` e o `orWhereHas` num closure, o `orWhereHas` anula os filtros de `status` e de soft delete.
5. **Item 18 (reuso):** citar como modelo o `2026_10_28_100002_seed_crm_module_and_permissions.php:71-90`.
6. **Testes (reuso):** usar o helper `userWithRole()` (`tests/Pest.php:181-194`), como pede a §11.
7. **Linha 939:** o `unificationInsertTenantModule` é uma função global de `ServicesUnificationTest.php`. Os helpers dos testes novos precisam de nomes próprios, para não haver redeclaração.
8. **Itens 26, 28 e 29:** os services do projeto recebem `string $id`, e o plano usa `int $id`. Um parâmetro de rota não numérico dá `TypeError` (500). Fixar `->whereNumber(...)` nas rotas ou usar `string`.
9. **Linha 1187:** o `StageService::moveTo` (`StageService.php:177-199`) redistribui as ordens, sem regravar de 1 a N. Só o bloqueio é igual.
10. **Linha 1480:** a rota `tenant.crm.lookups.owners` também não tem request.

**Referências conferidas e corretas:** `tests/Pest.php` (linhas 69, 81 e 166), `TenantRegistry`, `CrmPermissionsTest.php:19-25/61-64/65-72`, `ServicesUnificationTest.php:36/73`, `TenantPermissionServiceTest.php:85`, `DocumentsRoutesTest.php:55-67`, `MoneyColumnsTest`, `Service.php:51-68`, `Tenant.php:84`, o mutator e o `hasRemainingRoles` do `Contact`, `ContactService.php:84-91`, `ProposalPolicy.php:72`, `TenantProposalDocumentController`, `ConvertQuoteToProposalAction`, `AppServiceProvider`, `DocumentMaskHelper::mask`, `RolesEnum`, `SeedTenantDatabaseJob`, a cascata de `role_has_permissions`, `routes/tenant.php:101-103`, o comando da §8, `composer.json:86`, o mock do `TenantCrmController` (inclusive "Nivel"), as contagens (33 rotas e 20 requests), `config/app.php:68` e a aritmética do `lineGross`.

---

## `egm-implementation-readiness` (prontidão)

**Veredito:** ainda não está pronto. As referências `arquivo:linha` do plano batem com o código.

### 🟡 egm-implementation-readiness-3-M1. O plano não diz como a policy, o `scopeVisibleTo` e o service conferem permissão
- **Linhas:** 1038, 1200 e 1250–1258.
- **Problema:** é o mesmo de `egm-codebase-details-3-M3`. Num tenant sem as permissões `crm.*` (os do item 44, ou um sem o módulo), `hasPermissionTo` lança exceção.
- **Correção:** fixar `$user->checkPermissionTo('<nome>')`, e acrescentar ao item 44 o caso "usuário sem nenhuma permissão `crm.*` vê só as próprias, sem exceção".

### 🟡 egm-implementation-readiness-3-M2. Reabrir numa etapa ou num funil desativado não está definido
- **Linhas:** 1182, 1186 e 1233–1245.
- **Problema:** a reabertura volta "na mesma etapa", que pode estar inativa. Isso quebra a invariante do item 26, e a oportunidade some do `board`.
- **Correção:** **(a)** recusar com um código novo (`inactive_stage`); ou **(b)** reabrir na primeira etapa ativa, com `stage_changed`, recusando se o funil estiver inativo. Caso no item 33.

### 🟡 egm-implementation-readiness-3-M3. O `deleteStage` pode deixar um funil sem etapa ativa
- **Linhas:** 1185, 1201 e 1207.
- **Problema:** o `deleteStage` recusa só "a última etapa do funil". Excluir a única ativa deixa o `store` e o `changePipeline` sem etapa, e o `null` cai no `Throwable` genérico.
- **Correção:** recusar também a última etapa ativa; o `store` e o `changePipeline` lançam `ValidationException` em `crm_pipeline_id` quando o funil não tem etapa ativa; dois casos no item 34.

### 🟡 egm-implementation-readiness-3-M4. Faltam o tipo de exceção e a mensagem de três recusas de catálogo
- **Linhas:** 1154, 1181, 1185, 1187 e 1303.
- **Problema:** faltam o `setDefault` de um funil inativo, a lista errada do `reorderStages` e a mensagem de "última etapa" do `deleteStage`.
- **Correção:** uma tabela "recusa → exceção → mensagem". Sugestões: "Um funil desativado não pode ser o padrão." (`CrmCatalogRefusalException`); "Informe todas as etapas do funil, sem repetir." (`ValidationException` em `stage_ids`); "O funil precisa ter ao menos uma etapa ativa.".

### 🟡 egm-implementation-readiness-3-M5. Reverter e reaplicar a migration de tenant deixa os padrões de cargo errados
- **Linhas:** 1110, 1114–1120 e 1607.
- **Problema:** o `down()` apaga só as 13 permissões novas. As concessões de `crm.deals.view` e `crm.pipelines.view` dadas pelo `applyCrmRoleDefaults` ficam. Ao reaplicar, os cargos já têm uma `crm.*` e não recebem nada: Gestor e Vendedor ficam sem `create`, `edit` e `delete`. A Verificação manda fazer esse ciclo sem conferir os cargos.
- **Correção:** o `down()` também apaga de `role_has_permissions` as linhas de `crm.deals.view` e `crm.pipelines.view` desses cargos, e a Verificação confere as 6 do Vendedor. Outra opção: registrar em "Riscos" e tirar o "aplicadas de novo" da Verificação.

### 🟡 egm-implementation-readiness-3-M6. A mecânica do `CrmHttpTest` passa um usuário nulo ao controller
- **Linhas:** 1529 e 1560–1564.
- **Problema:** é o mesmo de `egm-codebase-details-3-B1`, na parte do user resolver.
- **Correção:** `$request->setUserResolver(fn () => $user)` logo depois do `formRequest(...)`. Para as rotas sem request (`win`, `reopen`, `destroy`), montar o request com `Request::create(...)`, mais o `setUserResolver` e o `setLaravelSession`.

### 🟡 egm-implementation-readiness-3-M7. As factories do CRM não dizem em que funil e etapa a oportunidade nasce
- **Linhas:** 1061–1068, com efeito em 1405–1407 e 1424.
- **Problema:** se a factory criar um funil novo (`is_default = false`), o `board(User, null)` usa o padrão e não mostra nada, e os casos do quadro e da J7 passam sem testar nada. O `CrmStageFactory` não diz `order`, `color` nem `probability` (NOT NULL e sem padrão). O estado `lost()` não diz o motivo.
- **Correção:** por padrão, o funil `code = default` e a primeira etapa ativa, com um estado `inPipeline(CrmPipeline)`; `order` sequencial, `color` `#64748b` e `probability` 50; o `lost()` cria um motivo de factory, que não é de sistema.

### 🟡 egm-implementation-readiness-3-M8. O teste da Fase 1 depende de uma permissão que só entra na Fase 2
- **Linhas:** 1092, 1094 e 1098–1104.
- **Problema:** é o mesmo de `egm-codebase-details-3-M5`.
- **Correção:** escrever o setup no item 17 (`Permission::findOrCreate` nos casos positivos; apagar a permissão e chamar `forgetCachedPermissions()` no negativo).

### 🟡 egm-implementation-readiness-3-M9. A busca de donos corta em 20 itens e não tem filtro
- **Linhas:** 594 e 1349.
- **Problema:** `owners(Tenant)` não recebe `q` e devolve até 20, sem ordem. Num tenant com mais de 20 donos válidos, o 21º não aparece.
- **Correção:** **(a)** `owners(?string $q, Tenant)` com um `CrmOwnerLookupRequest` e filtro por `name`; ou **(b)** sem limite só nessa busca. Nas duas, ordenar por `name`.

### 🟡 egm-implementation-readiness-3-M10. O item 43 lista errado as diferenças das atividades em relação ao TS
- **Linha:** 1403.
- **Problema:** é o mesmo de `egm-codebase-details-3-B2`.

### 🟡 egm-implementation-readiness-3-M11. Os tipos de `quantity` e das datas entre request, service e contrato não estão definidos
- **Linhas:** 612, 1159–1163, 1213–1215 e 1452.
- **Problema:**
  - O `lineGross(string $quantity, ...)` espera string, mas o `validated()` de um corpo JSON entrega float ou int, e o valor gravado vem como string `"1.50"` do cast. Ninguém normaliza.
  - O `quantity` sai como string no contrato, e o TS declara `number`.
  - O formato das datas (`expected_close_date`, `created_at`, `won_at`, `lost_at` e `due_date`) não está fixado.
- **Correção:** o service normaliza com `number_format((float) $q, 2, '.', '')`, ou o request faz isso em `prepareForValidation`; definir o tipo de `quantity` no contrato; datas em `Y-m-d` e timestamps em ISO-8601.

### 🟢 Nits de `egm-implementation-readiness`
1. **Linha 1053:** agrupar o `orWhereHas` num closure. No item 17, o caso do inativo deve ter a permissão como direta.
2. **Linha 1205:** o `deleteIfOrphaned` "depois do commit" não diz a estrutura e foge do padrão do `ClientService::destroy`, que o chama dentro da transação.
3. **Linhas 1531–1534:** a `ModelNotFoundException` cai no `Throwable`, grava `Log::error` e devolve flash `error`, em vez de 404. Relançá-la junto com a `ValidationException`.
4. **Linha 1534:** faltam as mensagens de erro de cada rota. Acrescentar uma coluna de erro à tabela do item 47.
5. **Linhas 1335–1341 e 1347–1349:** faltam ordenações: `histories` crescente por `created_at` e `id`; `list` por `created_at desc`; buscas por nome.
6. **Linhas 529 e 1412:** o teste de mês em São Paulo precisa de `$this->travelTo(...)`, e a borda dos "últimos 90 dias" não está fixada.
7. **Linha 1330:** o `board` com um funil inexistente ou inativo não tem comportamento definido (404 ou funil padrão).
8. **Linhas 1419–1426:** a §11 reserva o `createTenant()` a testes de provisionamento, e nenhum teste o usa hoje. Registrar o afastamento ou usar o padrão do `TenantPermissionServiceTest` (`TenantService::store` + `TenantRegistry::add`).
9. **Linhas 1551–1556:** o `CrmRoutesTest` não confere o `RedirectProposalRestrictedUsersMiddleware` em toda rota `tenant.crm.*`.
10. **Linha 1182:** a desativação de funil é incoerente com a de etapa.
11. **Linhas 1528, 1529 e 1542:** o tipo do `$id` nos controllers não está definido. Fixar `->whereNumber('id')` (e `itemId`).
12. **Linhas 1205 e 1364:** o cadastro rápido e o `deleteIfOrphaned` criam um ciclo. Registrar em "Riscos".
13. **Linha 1459:** o `items` do `StoreCrmDealRequest` não tem `max:`.
14. **Linha 1204:** trocar o contato deixa o anterior órfão.
15. **Linha 1484:** o título do item 47 não tem os caminhos dos controllers.

**Pontos fortes conferidos:** as fases fecham com pontos de checagem executáveis. A ordem das migrations é coerente. Os testes existentes que mudam com o item 19 estão identificados, e a contagem de 33 rotas bate com a tabela.

---

## `egm-style` (escrita técnica do plano)

O A27.f da r1 ("leva horas" com WSL2) foi confirmado pelo autor e não foi reaberto.

### 🟡 egm-style-3-P-M1. Linha 1219: "hoje" afirma um chamador que ainda não existe (CALIBRATE)
- **Reescrita:** "(quem chama decide; o único chamador previsto é a `proposta-no-funil`, numa oportunidade `won`)".

### 🟡 egm-style-3-P-M2. Linha 1369: "nenhum deles recebe endereço vazio" vai além do que o cadastro rápido garante (CALIBRATE e RELOCATE)
- **Problema:** o cadastro rápido só garante e-mail nos contatos que ele cria. O parágrafo justifica uma decisão, mas está em "Mudança".
- **Reescrita:** levar para o "Por quê": "assim, nenhum contato criado pelo cadastro rápido chega a eles sem endereço."

### 🟡 egm-style-3-P-M3. Linha 1299: um teste de service não vê flash `warning`
- **Reescrita:** "o service lança `CrmCatalogRefusalException`, e não `QueryException`".

### 🟡 egm-style-3-P-M4. Linha 1535: o JSON de resposta parece código literal e está errado se lido assim
- **Problema:** `['contact' => ['id', 'name', 'type', 'document_masked']]` é uma lista de strings, não um objeto.
- **Reescrita:** "devolve `response()->json(['contact' => [...]], $created ? 201 : 200)`, em que `contact` traz as chaves `id`, `name`, `type` e `document_masked`."

### 🟡 egm-style-3-P-M5. Linha 1154: oito mensagens numa frase só, e uma justificativa que depende do histórico
- **Reescrita:** uma tabela "Método | Mensagem", e "A exceção cobre todas as recusas de catálogo; o controller trata todas do mesmo modo (flash `warning`)."

### 🟡 egm-style-3-P-M6. Linhas 1042, 1221 e 1537: campos "Por quê" vazios
- **Reescrita:**
  - 1042: "as entidades da decisão 2 e as regras de dono, trava e visibilidade que os services e a policy consultam."
  - 1221: "concentra as regras de escrita da oportunidade (P18) num só service, que os controllers e as Actions chamam."
  - 1537: "expõe os services e as Actions pelas rotas de 'Rotas e permissões' (P-07), com o tratamento de erros da §7."

### 🟡 egm-style-3-P-M7. Linhas 1599 e 1601: título e corpo divergem sobre quem pede
- **Reescrita:** título "(alterar na conclusão, só com autorização do autor)"; corpo "Na conclusão, pedir ao autor autorização para atualizar os dois arquivos (D-02). Sem autorização, eles não mudam."

### 🟢 Nits de `egm-style` (plano)
1. **Linha 1014:** a nota "(Inalcançável na 002; ver a matriz.)" está na célula da mensagem. Levar para baixo da tabela.
2. **Linha 1016:** "guarda... guardas" e "levam a mensagem no próprio service". Reescrever.
3. **Linhas 1251 e 1318:** "olha" → "consulta"; tirar "(decisão 6, ajustada na r2)".
4. **Linhas 1205 e 1244:** citar os títulos reais, "Cadastro rápido de contato (P13)" e "Histórico (P21)".
5. **Linha 1112:** "o afastamento da §9" deve apontar para "Afastamentos de convenção".
6. **Linha 1534:** "sem V8 e V9" é opaco. Dizer o que fica fora do log.
7. **Linhas 1164 e 1376:** o `CrmDealSeeder` também usa o `lineGross`.
8. **Linha 1163:** "perto de 10^18" → "cerca de 1,0 × 10^18; `PHP_INT_MAX` ≈ 9,2 × 10^18".
9. **Linhas 1177, 1197, 1225 e 1362:** a notação de "run + transaction" é inconsistente.
10. **Linhas 1182, 1186 e 1307:** "liga e desliga" → "alterna `is_active`".
11. **Linhas 938 e 1421:** dois motivos diferentes para o mesmo fato, e o rótulo "Casos:" da 1421 abre com uma justificativa.
12. **Linhas 1311, 1336 e 1426:** "dá 'não encontrado'" → "lança `ModelNotFoundException` (404 na rota)".
13. **Linhas 1257 e 1321:** "o Gate" e "a `Gate`". Usar uma forma só.
14. **Linha 1293:** a última frase repete a anterior.
15. **Linhas 1285 e 1293:** "Ganho" em maiúscula como substantivo comum.
16. **Linha 1480:** a lista de rotas sem request não inclui `lookups.owners`.
17. **Linhas 1447 e 1482:** "ficam num só lugar" aparece duas vezes.
18. **Linhas 1491–1519:** a §7 das convenções usa "<Recurso> <ação> com sucesso!", e a tabela termina com ponto final.
19. **Linhas 1589, 1593 e 1597:** "A feature não corrige nem cria violação." é absoluto, e "a pedido do autor" se repete.
20. **Miudezas de redação:**
    - 1058: tirar o "já";
    - 1110: explicar "(assim o plano limita)";
    - 1241: cortar "sem repeti-las aqui";
    - 1340: "carregados por `with()` com seleção de colunas";
    - 1577: a repetição "cobre… cobrem… coberto";
    - 936, 1086, 1601 e 1607: numeral e extenso misturados;
    - 1076: os nomes dos casos não batem com o texto das linhas 1088 e 1273.
