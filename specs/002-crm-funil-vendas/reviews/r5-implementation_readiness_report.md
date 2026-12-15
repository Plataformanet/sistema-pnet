# Rodada r5: relatório de prontidão para implementação (Etapa 9)

**Alvo:** `specs/002-crm-funil-vendas/design.md`, linhas 947 a 1658 ("## Plano de implementação detalhado" até o fim).
**Preset:** só o plano de implementação (Etapa 9).
**Revisores:**

| Revisor | Padrão | Status | Achados |
| --- | --- | --- | --- |
| `egm-implementation-readiness` | `implementation-readiness-standard` | completed (*) | 0 B, 2 M, 7 N |
| `egm-codebase-details` | `implementation-readiness-standard` | completed | 0 B, 1 M, 3 N |
| `egm-style` | — | completed | 0 B, 4 M, 10 N |

(*) O `egm-implementation-readiness` declarou que não leu `docs/modulos/crm/overview.md`, os dois concepts briefs e os consolidados da r1 a r3. Ele conferiu o plano contra o código, a constituição, as convenções, as violações e os relatórios da r4 (consolidado e goldfish) e da r3 (goldfish). Os outros dois revisores leram todo o GoldfishContext.

**Foco:** as mudanças da r4 nos itens 9, 10, 24, 25, 28, 30, 31, 32, 38, 41, 43, 44, 47, 48, 49 e 50, conferidas contra o código.

**Resultado consolidado:** 0 🔴 Blocker, 6 🟡 Majors e 17 🟢 Nits, depois da deduplicação. Todos os Majors se corrigem editando o documento. O C2 também pede uma decisão pequena de contrato: o envelope do JSON das buscas.

Os três revisores conferiram contra o código as mudanças da r4 e não acharam discrepância fora dos achados abaixo. A amostra conferida está no fim do relatório.

---

## 🟡 Majors

### C1. As checagens de catálogo do item 28 também caem sobre `updateItem` e `deleteItem`
- **Origem:** egm-codebase-details-5-M1, egm-style-5-M2.
- **Linhas:** 1246–1255 (item 28); relacionadas: 400 e 1309.
- **Problema:**
  - O bloco que começa na 1246 tem como sujeito os três métodos de item. Lido ao pé da letra, o `updateItem` e o `deleteItem` também conferem o módulo ativo e o `isAvailable()`, e recusam um registro nulo.
  - Assim, um item cujo produto foi desativado, um item com `product_id` nulo depois de `forceDelete` (o `nullOnDelete` do item 5) e um item de serviço com o módulo desligado ficariam sem poder mudar a quantidade nem ser removidos.
  - O bullet do `sell_value` (1251) trocaria no `updateItem` o preço gravado pelo preço atual.
  - A 400 diz que "um item que já existe continua com a sua cópia".
- **Evidência:** `app/Models/Tenant.php:84-95`, `app/Models/Service.php:65-68` e `database/migrations/tenant/2026_05_11_130945_create_products_table.php:21,27-28`.
- **Correção:** só texto.
  - Separar o bloco: "No `store` (itens embutidos) e no `storeItem`:" leva os bullets de módulo, disponibilidade e `sell_value`.
  - "O `updateItem` e o `deleteItem` não conferem o módulo nem recarregam o catálogo."
  - Um caso novo no item 32.

### C2. As buscas do `TenantCrmLookupController` não têm o envelope do JSON nem o tratamento de erro definidos, e o molde citado é a V8
- **Origem:** egm-implementation-readiness-5-M1, egm-codebase-details-5-N1.
- **Linhas:** 1576 (item 47); relacionadas: 1571–1574, 1382–1385, 1613 e 584–588.
- **Problema:**
  - O item diz só "devolve JSON, como o `TenantApplicantLookupController`". O molde envolve a resposta numa chave (`['applicant' => …]`, linha 27) e registra `getMessage()` no log (linha 29), que é a V8 (P-08).
  - A ordem de `catch` do item 47 termina em `back()->with('error', …)`, que não serve para JSON.
  - O caso do item 50 sobre a busca de contatos fica sem asserção fixa.
- **Correção:** fixar o envelope (`{contacts: [...]}`, `{items: [...]}` e `{owners: [...]}`) e o erro (`ValidationException` → 422; `Throwable` → `Log::error` com o contexto do item 3, sem `getMessage()`, e 500 com `{message}`). Texto, mais uma decisão pequena de contrato.

### C3. O `user_name` de atividade e de histórico de um usuário excluído não está definido
- **Origem:** egm-implementation-readiness-5-M2.
- **Linhas:** 1376 (item 38); relacionadas: 605–606 e 499.
- **Problema:**
  - O `User` usa `SoftDeletes` (`app/Models/User.php:16`), e o plano carrega com `withTrashed()` só o dono.
  - O autor das atividades e o ator do histórico viriam nulos, e o `detail` quebraria ou sairia sem nome.
  - A 499 promete que o histórico continua legível depois que o usuário é excluído.
- **Correção:** só texto. Carregar o autor e o ator também com `withTrashed()`, e acrescentar um caso no item 43.

### C4. A `list` filtrada por um funil desativado não traz as fechadas se o filtro de status padrão é `open`
- **Origem:** egm-style-5-M1, egm-implementation-readiness-5-N2.
- **Linhas:** 1442 (item 43); relacionadas: 1373, 1375, 601 e 613.
- **Problema:** um funil só é desativado sem oportunidades abertas, e sem `status` vale `open`. O caso só passa com `status = won` ou `status = lost`, mas o texto não diz isso. Há duas leituras: o teste manda o status, ou o funil inativo anula o padrão.
- **Correção:** só texto. O caso manda `status = won` e `status = lost`; sem `status`, `deals` vem vazio.

### C5. "Uma só `permission:crm.*`" é ambíguo para as duas buscas com `|`
- **Origem:** egm-style-5-M3.
- **Linhas:** 1593 (item 49); relacionadas: 1584, 660 e 661.
- **Problema:** depois da r4 N6, duas rotas levam `permission:crm.deals.create|crm.deals.edit`. Um teste que valide o valor contra o padrão `crm.<recurso>.<acao>` falha nelas.
- **Correção:** só texto. "Um só middleware `permission:`, cujo valor lista só permissões `crm.*`; as buscas de itens e de contatos levam duas, separadas por `|`."

### C6. O "terceiro" da J9 não tem setup, e o caso pode passar pelo motivo errado
- **Origem:** egm-style-5-M4.
- **Linhas:** 1611 (item 50) e 1357 (item 37).
- **Problema:** se o terceiro também não vê a oportunidade, a negação vem do `view`, e o ramo "autor ou `crm.all_deals.edit`" fica sem teste. É o mesmo defeito da r4 B1.
- **Correção:** só texto. "Um terceiro que vê a oportunidade por `crm.all_deals.view`, sem `crm.all_deals.edit` e que não é o autor".

---

## 🟢 Nits

| ID | Origem | Linhas | Achado | Correção |
| --- | --- | --- | --- | --- |
| C7 | codebase-details-5-N2, readiness-5-N1 | 1461, 1465 | O item 44 cria uma oportunidade por tenant, e as duas ficam com ID 1: não existe "um ID que existe só em T2". | T2 ganha uma segunda oportunidade, e o caso usa o ID dela. |
| C8 | codebase-details-5-N3 | 1313, 1324–1326 | Os testes de `lock` e `handleBySystem` não dizem qual model passar de gatilho. | O gatilho é uma proposta de `createProposal()`; conferir `trigger_type = (new Proposal)->getMorphClass()` e o `trigger_id`. |
| C9 | style-5-N1 | 1373 | `active()->findOrFail($pipelineId)` aparece sem "quando informado", e "`metrics`" nomeia o método e a chave. | Reescrever a frase separando os casos com e sem `pipeline_id`. |
| C10 | style-5-N2 | 1336 | "Todos os casos da P11" ainda inclui o "último funil", que a r4 A6 tirou. | "As recusas de exclusão do item 26". |
| C11 | style-5-N3 | 1519, 1567, 1604 | Três listas diferentes de "rotas sem request". | A lista completa só no item 47; os outros dois apontam para ela. |
| C12 | style-5-N4 | 1384 | A permissão da rota aparece no item do service, e só numa das duas buscas. | Tirar a frase (a regra está na 1584 e na 664). |
| C13 | style-5-N5 | 1400 | "Se só existe um contato excluído" tem duas leituras. | "Se não há contato ativo, mas há um excluído com o documento". |
| C14 | style-5-N6 | 1568 | "Quando o recurso é uma oportunidade" não diz se vale para as rotas de item e para `activities.store`. | Dizer que vale também para elas. |
| C15 | style-5-N7 | 1247–1248 | A ordem entre o carregamento do item e as checagens de status e de trava não está escrita. | O item é carregado depois das checagens de status e de trava. |
| C16 | style-5-N8 | 1257 | O `lock` não diz qual recusa vem primeiro. | Primeiro o tamanho do `$reason`, depois `locked`. |
| C17 | style-5-N9 | 1306 | "Editar, mover, incluir, alterar ou excluir item" tem o objeto ambíguo. | Separar a oportunidade dos itens. |
| C18 | style-5-N10 | 1650 | A Verificação repete, com "mais", arquivos que já estão nos pontos de checagem. | "Todos os arquivos dos pontos de checagem das Fases 1 a 5". |
| C19 | readiness-5-N3 | 1443 | O teste de query string mantida não diz como simular a query string (o service é chamado direto). | Trocar o request do container e conferir `$deals->url(2)`. |
| C20 | readiness-5-N4 | 1020, 1173 | A substituição de `:motivo` não tem assinatura de `message()`. | `message(array $replace = []): string`, com `['motivo' => …]`. |
| C21 | readiness-5-N5 | 1329, 1282 | O método que gera o ISO-8601 do histórico não está fixado (`+00:00` contra `Z`). | `->utc()->toIso8601ZuluString()`. |
| C22 | readiness-5-N6 | 1383 | "Tira a máscara" não define os caracteres de máscara. | Remove `.`, `-`, `/` e espaços, e confere com `ctype_digit`. |
| C23 | readiness-5-N7 | 1585, 1592–1598 | O `whereNumber` do item 48 não tem teste. | Caso no `CrmRoutesTest`: `$route->wheres['id'] === '[0-9]+'`. |

**Fora da faixa (só registro):** a especificação, na linha 355, lista os métodos do `CrmDeal` sem o `isVisibleTo()`, que os itens 10 e 31 usam (egm-style).

---

## Mudanças da r4 conferidas sem discrepância (amostra)

- **Item 9:** as mensagens e as chaves `items.{i}.<campo>` batem com a especificação (483).
- **Item 10:** a descoberta da policy pelo nome funciona (o projeto não tem `Gate::policy` em `app/`); `checkPermissionTo` segue `ProposalPolicy.php:20-41`.
- **Item 24:** o `MoneyHelper` é `final`, com métodos `public static`; as contas dos exemplos e o limite abaixo de 10^15 conferem.
- **Itens 25, 28 e 30:** `?Model $trigger` e `getMorphClass()` seguem o `ProposalDocumentService.php:66`; `Tenant::hasModule()` e os slugs `products` e `services` existem.
- **Item 31:** a assinatura de `ProposalPolicy::downloadDocument` (`:72`) confere.
- **Item 38:** `paginate(25)->withQueryString()` segue a §10.2; o `config/app.php` usa UTC.
- **Item 41:** `getContactByCpfCnpj`, `findTrashedByDocument`, `restoreByDocument`, o mutator do documento e os quatro pontos de envio de e-mail existem.
- **Item 43:** as chaves batem com `resources/js/types/crm/Deal.ts:23-59`.
- **Item 44:** `SeedTenantDatabaseJob.php:45-49` e o `apply()` do `TenantPermissionService` conferem com o parêntese da A10.
- **Item 47:** `Gate::authorize('<ability>', [$a, $b])` segue `TenantProposalDocumentController.php:47`; as 33 linhas da tabela batem com as rotas (630–662).
- **Item 48:** o grupo `Authenticate` + `RedirectProposalRestrictedUsersMiddleware` e o comentário "CRM (Prototipo Visual)" existem (`routes/tenant.php:97-104`).
- **Item 49:** o `DocumentsRoutesTest.php:55-67` é o molde da chave dos limitadores.
- **Item 50:** `AuthTenantLoginRedirectTest.php:19-30` e `RegistryProtocolRequestTest.php:22-41` são os moldes citados.

## Matriz de rastreabilidade

| Consolidado | Achados brutos |
| --- | --- |
| C1 | egm-codebase-details-5-M1, egm-style-5-M2 |
| C2 | egm-implementation-readiness-5-M1, egm-codebase-details-5-N1 |
| C3 | egm-implementation-readiness-5-M2 |
| C4 | egm-style-5-M1, egm-implementation-readiness-5-N2 |
| C5 | egm-style-5-M3 |
| C6 | egm-style-5-M4 |
| C7 | egm-codebase-details-5-N2, egm-implementation-readiness-5-N1 |
| C8 | egm-codebase-details-5-N3 |
| C9–C18 | egm-style-5-N1 a N10 |
| C19–C23 | egm-implementation-readiness-5-N3 a N7 |
