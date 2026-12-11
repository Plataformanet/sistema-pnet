# Revisão de prontidão para implementação (Etapa 9), rodada 4

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md`, linhas 955–1657 (plano de implementação detalhado).

**Revisores:** `egm-implementation-readiness` e `egm-codebase-details` (padrão `implementation-readiness-standard.md`) e `egm-style`, cada um em contexto zerado, com o mesmo contexto da r1 a r3. Os três foram interrompidos uma vez pelo limite de uso da API e retomados do ponto em que pararam.

**Resumo:**

| Revisor | Blockers | Majors | Nits |
| --- | --- | --- | --- |
| `egm-implementation-readiness` | 0 | 4 | 8 |
| `egm-codebase-details` | 1 | 1 | 7 |
| `egm-style` | 0 | 1 | 14 |

**Sobreposições entre revisores** (juntadas no consolidado):
- `egm-codebase-details-4-B1` = `egm-implementation-readiness-4-M2` (helper do `CrmHttpTest` sem usuário autenticado). Vale a severidade maior: Blocker.
- `egm-codebase-details-4-M1` = `egm-implementation-readiness-4-N2` (premissa do item 44 sobre cargos).
- `egm-implementation-readiness-4-N4` = `egm-style-4-PN2` (nota editorial na célula da mensagem `not_deletable`).
- `egm-implementation-readiness-4-M3` coincide com a nota final do `egm-codebase-details` (caminhos do item 47).
- `egm-implementation-readiness-4-M4` = `egm-design-4-N4` da Etapa 7 e Z11 da Etapa 8 (funil inexistente ou inativo no `board`).
- `egm-codebase-details-4-N1` = N5 da Etapa 5 (`findTrashedByDocument()`).
- `egm-style-4-PN6` toca o N1 da Etapa 5 (seeder × "lugar único").

---

## egm-implementation-readiness

**Veredito:** quase pronto. Cada Major deixa uma decisão para quem implementa ou leva a um teste que passa sem provar nada.

**Código conferido:** `TenantPermissionService`, `TenantRegistry`, `tests/Pest.php`, `CrmPermissionsTest`, `TenantPermissionServiceTest`, `DocumentsRoutesTest`, `RegistryProtocolRequestTest`, `AuthTenantLoginRedirectTest`, `Contact`, `Product`, `Service`, `Tenant::hasModule`, `ContactService`, `AppServiceProvider`, `SeedTenantDatabaseJob`, migrations de `contacts`, `products` e do CRM, e o `TenantCrmController`.

### 🟡 egm-implementation-readiness-4-M1: o item de outra oportunidade pode ser alterado (IDOR)
- **Linhas:** 1252–1260 (item 28: `updateItem` e `deleteItem`) e 1301–1320 (item 32).
- **Problema:** a rota autoriza `update` sobre a oportunidade `{id}` (651–652), mas o plano não diz que `{itemId}` precisa pertencer a ela. Com `CrmDealItem::findOrFail($itemId)`, o dono da oportunidade A altera ou apaga um item da oportunidade B, de outro dono, via `/crm/deals/{A}/items/{itemB}`, e o `recalculateTotal` vai para a oportunidade errada. É decisão de segurança deixada a quem implementa.
- **Correção:**
  - Item 28: "o item é carregado por `$deal->items()->whereKey($itemId)->firstOrFail()`, com o `$deal` já relido com `lockForUpdate`. Um item de outra oportunidade dá `ModelNotFoundException` (404)."
  - Item 32: caso "`updateItem`/`deleteItem` com o `itemId` de outra oportunidade lança `ModelNotFoundException`, e o item continua intacto".

### 🟡 egm-implementation-readiness-4-M2: no `CrmHttpTest`, o `Gate::authorize` não vê o usuário do helper
- **Linhas:** 1601–1610 (item 50). Ver `egm-codebase-details-4-B1`.
- **Correção:** o helper também autentica com `Auth::guard('web')->setUser($user)` (ou `$this->actingAs($user)`), e o item 50 registra que o `Gate` usa o usuário do guard.

### 🟡 egm-implementation-readiness-4-M3: o item 47 não tem caminhos de arquivo nem assinaturas
- **Linhas:** 1525–1577. Já veio como Nit na r3 (N5) e não foi aplicado.
- **Problema:** único item sem caminho de arquivo; o padrão exige a lista exata para a allowlist da Fase 5. Faltam as assinaturas (tipo do request, tipo dos IDs, retorno `RedirectResponse` ou `JsonResponse`), inclusive nas rotas com dois parâmetros e nas sem request (`win`, `reopen`, `destroy`, `toggleActive`, `setDefault`).
- **Correção:** trocar o título pelos caminhos em `app/Http/Controllers/` (como o `TenantCrmController.php`): `TenantCrmDealController.php`, `TenantCrmDealStageController.php`, `TenantCrmDealStatusController.php`, `TenantTransferCrmDealController.php`, `TenantCrmDealItemController.php`, `TenantCrmActivityController.php`, `TenantCrmPipelineController.php`, `TenantCrmStageController.php`, `TenantCrmLossReasonController.php`, `TenantStoreCrmQuickContactController.php` e `TenantCrmLookupController.php`. Acrescentar uma coluna "Assinatura", por exemplo `update(UpdateCrmDealRequest $request, int $id): RedirectResponse`.

### 🟡 egm-implementation-readiness-4-M4: o que `board`, `list` e `metrics` fazem com um funil inexistente ou desativado
- **Linhas:** 1370–1380 (item 38) e 1443–1445 (item 43). Já veio como Nit na r3 (N5).
- **Problema:** as opções são 404, cair no padrão ou `stages` vazio. Na `list`, o filtro por funil desativado faz sentido (as fechadas dele, J8), mas `stages` traz "só as etapas ativas", e a lista ficaria sem colunas e com métricas indefinidas. É contrato com a 003.
- **Correção proposta:** `board` e `metrics` usam `CrmPipeline::active()->findOrFail($pipelineId)` (404). A `list` aceita o `pipeline_id` de um funil desativado em `deals`, usa o funil padrão em `stages` e `metrics`, e dá 404 com ID inexistente. Um caso por decisão no item 43.

### 🟢 Nits
- **N1 (1569–1575):** nas rotas de funil, etapa e motivo, a `ModelNotFoundException` do service cai no `catch (Throwable)` e vira `Log::error` + flash `error`, em vez de 404. O mesmo com uma oportunidade excluída entre a autorização e o `lockForUpdate`. Correção: relançar `ModelNotFoundException` junto com a `ValidationException`.
- **N2 (1463):** premissa do item 44 errada (= `egm-codebase-details-4-M1`).
- **N3 (1201):** declarar `public static function lineGross(string $quantity, int $unitPriceCents): int`, como os outros métodos do `MoneyHelper`.
- **N4 (1038):** "(Inalcançável na 002; ver a matriz.)" parece parte da mensagem (= `egm-style-4-PN2`).
- **N5 (1128):** o item 18 não nomeia as colunas do catálogo central (`module_id`, `name`, `display_name`, `created_at`, `updated_at`) nem cita o modelo `2026_10_28_100002_seed_crm_module_and_permissions.php:71-90` (pedido na r3 N4); o `down()` segue a linha 100 do mesmo arquivo.
- **N6 (1249–1250, 1263):** não está definido se as checagens de trava e status vêm antes do "mesmo destino não faz nada". Correção: "as checagens de trava e de status (P18) vêm antes da checagem de mesmo destino", com caso no item 32.
- **N7 (1262):** `locked_reason` é `string(255)`; definir que o `lock` lança `InvalidArgumentException` quando `mb_strlen($reason) > 255`, no PHPDoc.
- **N8 (1255, 1490–1491):** `exists:products,id` aceita excluídos; o service deve carregar com `Product::withTrashed()->find($id)` (ou `Service::...`), e nulo ou `! isAvailable()` gera `ValidationException` em `product_id`/`service_id`.

---

## egm-codebase-details

**Referências conferidas e corretas:** `tests/Pest.php` (`:69`, `:81`, `formRequest()` sem redirector); `TenantRegistry` (`beginShared`, `:62-65`); `CrmPermissionsTest.php` (`:19-25`, `:61-64`, `:65-72`); `ServicesUnificationTest.php` (`:36`, `:73`); `RegistryProtocolRequestTest.php:22-41`, `AccountBalanceServiceTest.php:101-116`, `AuthTenantLoginRedirectTest.php:19-30`, `DocumentsRoutesTest.php:55-67`; `Proposal.php:120-151`, `Service.php:51-68`, `ProposalPolicy.php:20-35` e `:72`, `Tenant.php:84`; `ContactService.php:84-91`, `ApplicantService.php:56-63`, `SellerService.php:49`, `StageService::moveTo`, `ConvertQuoteToProposalAction`; migration `2026_12_04_100002` (linha 38), `2026_05_11_130945_create_products_table.php`, `2026_12_04_*` como a última; `composer.json:86`; `SeedTenantDatabaseJob.php:45-49`; `$byTenantUser`; `routes/tenant.php:101`; os quatro pontos que enviam e-mail ao contato; o mock do `TenantCrmController`; `checkPermissionTo` do Spatie devolve `false` diante de `PermissionDoesNotExist` (`HasPermissions.php:253-260`); as mudanças dos itens 21 e 22 batem com o fluxo real.

### 🔴 egm-codebase-details-4-B1: o helper do `CrmHttpTest` não autentica o usuário para o `Gate`
- **Linhas:** 1602 (helper) e 1569 (autorização no controller). Afeta os casos 1608–1610.
- **Problema:** o `crmControllerRequest()` só chama `setUserResolver(fn () => $user)` no request. O `Gate::authorize` usa o resolver do `AuthManager` (`auth()->user()`). Sem `actingAs`, recebe `null`, e as abilities da `CrmDealPolicy` (com `User $user` não anulável) negam tudo.
- **Consequências:**
  - "editar uma oportunidade travada pelo próprio dono passa pela policy" lança `AuthorizationException` em vez do flash `warning`;
  - no J9, o autor da atividade recebe `AuthorizationException`;
  - "a oportunidade de outro dono lança `AuthorizationException`" passa pelo motivo errado.
- **Modelo no projeto:** `tests/Feature/TenantDriveControllerTest.php:15` usa `$this->actingAs($this->user)`.
- **Correção:** no helper, chamar também `test()->actingAs($user)` (ou `Auth::setUser($user)`); manter o `setUserResolver`, que alimenta `$request->user()`. Na 1602, dizer que o Gate lê o usuário autenticado.

### 🟡 egm-codebase-details-4-M1: a justificativa do `CrmTenantIsolationTest` contradiz o código
- **Linha:** 1463 ("os tenants do `createTenant()` nascem sem cargos nem permissões, `SeedTenantDatabaseJob.php:45-49`").
- **Código:** as migrations de tenant criam os cargos (`2026_10_01_200015_add_proposal_roles.php:44` com `Role::firstOrCreate`; `2026_10_15_100002`, `2026_10_28_100009:47`, `2026_12_04_100002:41` e a nova `100008` chamam `apply()`, que faz `Role::upsert` de todos os `RolesEnum`, `TenantPermissionService.php:72-83`). Os tenants nascem com todos os cargos, sem permissões (sem linhas em `tenant_modules`).
- **Severidade:** Major, e não Blocker, porque o caso usa um usuário sem cargo e o resultado não muda.
- **Correção:** "os tenants do `createTenant()` têm os cargos criados pelas migrations, mas nenhuma permissão, porque não têm linhas em `tenant_modules` e o `SeedTenantDatabaseJob` não roda sem payload (`:45-49`)".

### 🟢 Nits
- **N1 (1403):** o `storeQuick` deve usar `$this->findTrashedByDocument($data['cpf_cnpj'])` (`ContactService.php:113-118`) em vez de `Contact::onlyTrashed()`. Aberto desde a r3 N4.
- **N2 (1241, 1569, 639–673):** tipo do `{id}` não definido. Os controllers existentes usam `string $id` (`TenantProposalDocumentController.php:19`). Com `int $id` e sem restrição, `/crm/deals/abc` gera `TypeError` (500). Correção: `->whereNumber('id')`, `->whereNumber('itemId')`, `->whereNumber('pipelineId')` nas rotas, ou fixar `int $id` e dizer que a restrição garante o 404. Aberto desde a r3 N4.
- **N3 (1155, 1158):** falta o setup do caso "Vendedor que já tinha `crm.deals.view`" depois da limpeza: `Permission::findOrCreate('crm.deals.view', 'web')`, `Role::findByName(RolesEnum::SELLER->label())->givePermissionTo(...)` e `forgetCachedPermissions()`.
- **N4 (1420):** o seeder não diz quais CNPJs usar nem como derivar o `<nome>` do e-mail. Acrescentar uma coluna com CNPJ (válido pelo `CnpjRule`) e e-mail exato.
- **N5 (1199):** ajustar o PHPDoc da classe `MoneyHelper` (`app/Support/MoneyHelper.php:5-8`) para "contas e formatação de valores em centavos".
- **N6 (1592–1597):** nenhum teste confere o `RedirectProposalRestrictedUsersMiddleware` nas rotas novas (hoje só `tenant.crm.kanban` e `tenant.crm.list`, `RedirectProposalRestrictedUsersTest.php:56-59`). Acrescentar ao `CrmRoutesTest`: "toda rota `tenant.crm.*` tem `RedirectProposalRestrictedUsersMiddleware::class`". Aberto desde a r3 N5.
- **N7 (1400–1407):** corrida no `storeQuick`: `contacts.cpf_cnpj` é único também entre excluídos (`2026_10_28_100002_make_contacts_cpf_cnpj_unique.php:59`); dois cadastros simultâneos geram `QueryException` (500). Saídas: (a) capturar `UniqueConstraintViolationException` e reler pelo `getContactByCpfCnpj`, devolvendo `created = false`; (b) registrar em "Riscos" como aceito.

---

## egm-style (plano)

**Fora da revisão:** os itens da r3 N7 não adotados (`setActive`, formato do `reorderStages`, repetições, seeder pelos services).

### 🟡 egm-style-4-PM1: a Verificação diz "os cargos", mas "Riscos" restringe a três cargos (CALIBRATE)
- **Linha:** 1648.
- **Problema:** "Depois da reaplicação, os cargos ficam só com `crm.deals.view` e `crm.pipelines.view`." O risco (754) vale só para Gestor, Vendedor e Analista; o Administrador recebe as 15 pelo `apply()` (1144, 1157). Quem rodar a Verificação veria uma falha que não existe.
- **Reescrita:** "Depois da reaplicação, o Gestor, o Vendedor e o Analista ficam só com `crm.deals.view` e `crm.pipelines.view`, e o Administrador fica com as 15 `crm.*` (ver "Riscos")."

### 🟢 Nits
- **PN1 (957):** a última frase da introdução repete a legenda e usa "padrão" de forma ambígua. Apagar, ou "Os IDs `Pn` e `P-nn` seguem a legenda do início do documento."
- **PN2 (1038):** nota editorial na célula "Mensagem" de `not_deletable`; pôr abaixo da tabela. Apontado na r3 N3.
- **PN3 (1040):** "guarda … guardas" e oração confusa. Reescrita: "O enum contém as recusas de estado e as três checagens do motivo da perda (`reason_required`, `system_reason`, `inactive_reason`). Pela rota, o request já barra essas três. As recusas de entrada definem a mensagem no próprio service e lançam `ValidationException` no campo."
- **PN4 (1102):** o caso "produto inativo recusado" não existe com esse nome; o item 32 (1313) diz "produto indisponível recusado ao adicionar". Apontado na r3 N3.
- **PN5 (1136):** "(assim o plano limita)" → "(o plano contratado define quais existem)".
- **PN6 (1206, CALIBRATE):** "Uma conta só, usada pelo service" omite o seeder (1414) → "A mesma conta serve ao service e ao seeder."
- **PN7 (1294, 1360):** "olha" → "consulta". Pedido na r3 N3.
- **PN8 (1297, 1361):** "o Gate" × "a `Gate`"; usar "pelo `Gate`". Pedido na r3 N3.
- **PN9 (1269, 1353, 1467):** "não encontrado" → "lança `ModelNotFoundException` (404)", como a 1376.
- **PN10 (1335):** a última frase repete a anterior → "a Action chamada de dentro de `$tenant->run` e `DB::transaction` externos conclui o Ganho, e o rollback externo o desfaz (o cenário da `proposta-no-funil`)."
- **PN11 (1396, CALIBRATE):** justificativa dos limitadores imprecisa → "a busca exata confirma se um CPF/CNPJ existe, e o cadastro rápido grava dados pessoais (P-08). O limite de 30 por minuto, por host e usuário, restringe essa confirmação, como em Documentações. O limite separado de 10 por minuto impede que o autocomplete consuma a cota do cadastro rápido."
- **PN12 (1408, CALIBRATE):** frase circular → "Assim, nenhum contato nasce do cadastro rápido sem e-mail."
- **PN13 (961, 1461–1463):** o motivo para não usar `sharedTenant()` muda entre 961 e 1461, e "Casos:" abre o setup. Separar "**Setup:**" e "**Casos:**", com remissão ao início do plano.
- **PN14 (vários):**
  - 1575: "sem V8 e V9" → "(P-08: sem `getMessage()` e sem `'exception' => $th`, os dois padrões das violações V8 e V9)". Apontado na r3 N3.
  - 1532–1560: as mensagens terminam em "."; a §7 usa "com sucesso!". Seguir a §7 ou declarar o desvio. Pedido na r3 N3.
  - 1630 (CALIBRATE): "A feature não corrige nem cria violação." → "A feature não prevê corrigir nem criar violação."
  - 1634/1638: "por pedido do autor" e "a pedido do autor"; manter só no "Por quê".
