# Relatório de revisão Goldfish: Zoom Out (r1)

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/001-servicos-unificados/design.md` (linhas 1-480)
**Estágio:** 5 (Zoom Out inicial) · **Modo:** REVIEW
**Norma:** `zoom-out-standard.md`

## Situação dos revisores

| Revisor | Status |
| --- | --- |
| `egm-zoom-out` (instância A) | concluído |
| `egm-zoom-out` (instância B) | concluído |

## Veredito

As duas instâncias **aprovam com ressalvas**. Não há Blocker. Há **1 Major** e **9 Minor** depois de juntar os achados repetidos.

As duas concordam que o contexto basta e que o design ataca a causa: o catálogo de serviços existe em dobro. A solução é enxuta. Ela troca o pivô por outro do mesmo formato, reaproveita o `ServiceCatalogService`, segue o padrão das migrations do CRM e não traz cache, fila nem abstração especulativa. As escolhas que contrariam o brief estão registradas em Alternativas.

## Achados, por prioridade (Blocker → Major → Minor)

### 1. O Analista perde a manutenção do catálogo de serviços. Severidade: Major
* **Lente:** `egm-zoom-out` (A e B)
* **Trecho:** linhas 27-31, 85, 126-144, 176-178 e 180-185. Itens 1 e 3 do plano (linhas 256-274).
* **O problema:**
  * Hoje o `TenantPermissionService::applyRoleDefaults()` (`app/Services/TenantPermissionService.php:118-122`) dá ao Analista toda permissão com prefixo `documents.`. Isso inclui `documents.billable_services.*`, então o Analista mantém nome e preço dos serviços do orçamento.
  * Depois da feature, o catálogo passa a ser `services.services.*`. A migration de tenant (`apply()`) dá essas permissões só ao Administrador, e o `applyRoleDefaults()` também não as inclui para tenants novos.
  * Resultado: quem montava orçamentos perde o cadastro de serviços. Essa mudança de produto não aparece em "O que pesa contra", nos Riscos, em J5 nem na seção Permissões. A linha 178 trata só de escolher o serviço no orçamento.
* **Recomendação:** decidir de forma explícita e registrar a decisão. Há três saídas:
  * **(a)** Aceitar a perda e registrá-la em "O que pesa contra" e em Riscos. O Administrador concede `services.services.*` pela tela de cargos. Não exige código.
  * **(b)** Na migration de tenant, **antes** de apagar `documents.billable_services.*`, ler os cargos que têm cada permissão e dar a esses mesmos cargos a equivalente em `services.services.*` (view→view, create→create, edit→edit, delete→delete). Isso não é conceder "para todos", então não fere a P-05.
  * **(c)** Incluir `services.services.*` nos padrões do Analista em `applyRoleDefaults()` para tenants novos, ou declarar que não entra.

  Seja qual for a saída, J5 e um caso de teste em `ServicesUnificationTest` (item 31) devem dizer qual cargo fica com o catálogo.

### 2. O risco "Desativar Serviços com Documentações ativo" já pode ser fechado. Severidade: Minor
* **Lente:** `egm-zoom-out` (A e B)
* **Trecho:** linha 184
* **O problema:** o design deixa essa verificação para a implementação, mas ela já foi feita. Nenhum código em `app/`, `routes/` ou `database/` grava `tenant_modules.is_active = false`, nem faz `detach`, `sync` ou `updateExistingPivot` em módulos. Só o `TenantService::create` escreve em `tenant_modules`. Um módulo só sai do tenant pelo `expires_at`, que o `Tenant::modules()` filtra (`app/Models/Tenant.php:76-77`).
* **Recomendação:** trocar o texto do risco pelo fato verificado: "hoje não há caminho de desativação; um módulo só sai pelo `expires_at`; a feature que criar esse caminho deve conferir `requires_modules`". Registrar também que a migration central grava `services` sem `expires_at`.

### 3. A correção de planos e tenants não reflete o estado real e deixa um caso de fora. Severidade: Minor
* **Lente:** `egm-zoom-out` (A, e B no ponto do preço)
* **Trecho:** linhas 30, 132-133 e 259 (passos 4 e 5)
* **O problema:**
  * **O texto sobre preço confunde.** A linha 30 diz que o plano "fica mais caro" para quem só usa Documentações. Mas a migration inclui Serviços com `is_included = true` e `additional_price = 0`, então nenhum preço muda. Pelas migrations, o único plano com módulos é o `basic`, que já recebe todos os módulos core, `services` e `documents` incluídos (`2026_10_06_185110_seed_plans.php`, `2026_10_06_173654_seed_core_modules.php`). Também não há tela que edite `plan_modules`.
  * **Um caso fica de fora.** O passo 4/5 ativa `services` só para o tenant que não tem linha de `services`. Um tenant com essa linha em `is_active = false` ou com `expires_at` vencido continua sem Serviços, e isso quebra J5 e a meta da linha 39. O critério também é diferente do padrão do CRM (`attachToPlansAndTenants`).
* **Recomendação:**
  * Reescrever a linha 30 com o que muda de fato. Os planos existentes ganham Serviços sem custo, e um plano futuro que inclua Documentações precisa incluir Serviços, senão a criação do tenant falha em `resolveActivatableModules`.
  * Manter os passos 3 e 4 como rede de segurança barata.
  * Definir "tem `services`" com a mesma regra do `activeModules()`, ou atualizar a linha existente para `is_active = true` e `expires_at = null`.
  * Cobrir esse caso nos testes do item 31.

### 4. J4 é comportamento novo e não reaproveita os padrões que já existem. Severidade: Minor
* **Lente:** `egm-zoom-out` (A e B)
* **Trecho:** linhas 79, 149-151, 164, 298-303 e 340-343
* **O problema:**
  * **A coluna "Antes" da linha 164 ("sempre disponível") não bate com o código.** Hoje `TenantQuoteController` chama `options()` sem `currentId`, e o `StoreQuoteRequest` (herdado pelo Update) valida com `withoutTrashed()`. Um serviço excluído some do orçamento na próxima edição, sem aviso. O selo "inativo" e a aceitação do serviço já gravado são novidade desta feature.
  * **O código já tem o padrão, e o design não o cita:**
    * `UpdateQuoteRequest::bankRule()` (`app/Http/Requests/UpdateQuoteRequest.php:14-21`) aceita o banco já gravado mesmo excluído;
    * `CatalogService::options($tenant, $currentId)` (`app/Services/CatalogService.php:89-97`) inclui o registro excluído que está em edição.
* **Recomendação:**
  * No item 16, criar um gancho `servicesRule()` no `StoreQuoteRequest`, sobrescrito no `UpdateQuoteRequest`, no mesmo formato do `bankRule()`.
  * No item 8, citar `CatalogService::options` como modelo de `options($tenant, $includeIds)`.
  * Corrigir a coluna "Antes" da linha 164.
  * Opcional, para cortar escopo: manter o bloqueio de J3 e, na edição, listar só os serviços disponíveis, como hoje. Assim saem o selo, o `includeIds` e a regra extra.

### 5. A regra de "disponível" está escrita em vários lugares. Severidade: Minor
* **Lente:** `egm-zoom-out` (A e B)
* **Trecho:** linhas 280, 295, 301, 342 e 409
* **O problema:** a mesma regra (`status = true` e sem soft delete) aparece em `Service::scopeAvailable`, `Service::isAvailable`, `Quote::hasUnavailableServices`, na regra `Rule::exists(...)->where('status', true)->whereNull('deleted_at')` e no `is_available` do contrato. O `ServiceCatalogService::findAllActive()` já filtra `status = true`. Nas regras `exists`, o projeto usa `withoutTrashed()`, não `whereNull('deleted_at')`.
* **Recomendação:** declarar que `hasUnavailableServices()` e `is_available` usam `Service::isAvailable()` e que as consultas usam `scopeAvailable`. Fazer `findAllActive` usar o scope ou ser substituído por ele. Usar `withoutTrashed()` nas regras `exists`.

### 6. O texto sobre como gravar `requires_modules` se contradiz. Severidade: Minor
* **Lente:** `egm-zoom-out` (A)
* **Trecho:** linhas 131 e 259
* **O problema:** a linha 131 diz gravar `requires_modules = [id de services]`, o que sobrescreve a lista. A linha 259 diz `[...atual, idServices]`, o que acrescenta. Pela decisão 2 do brief, Documentações também vai exigir o CRM numa feature seguinte. Se a ordem de deploy mudar, sobrescrever apaga essa dependência.
* **Recomendação:** padronizar a linha 131 em "acrescenta o ID de `services` à lista atual, se faltar". Dizer também que o `down()` remove só esse ID.

### 7. Nenhum passo confere a premissa "só há dados de teste", e falta um efeito nos Riscos. Severidade: Minor
* **Lente:** `egm-zoom-out` (A e B)
* **Trecho:** linhas 31, 120, 182-185 e 469-476
* **O problema:** a migration 2 apaga `billable_services` e os dois pivôs, e o `down()` recria as tabelas vazias. A única garantia de que não há dado real é a decisão 12 do brief, e nenhum passo a confere. O item A9 do brief já avisou que apagar `quote_billable_service` muda em silêncio o PDF, o e-mail e o total dos orçamentos que já existem. Os Riscos não registram isso.
* **Recomendação:** acrescentar em "Verificação" um passo manual antes do deploy fora de dev. Contar as linhas de `billable_services`, `quote_billable_service` e `proposal_billable_service` em cada tenant (com `tenants:run` ou tinker) e seguir só se tudo estiver zerado. Acrescentar aos Riscos: "orçamentos existentes perdem as linhas de serviço no PDF e no e-mail".

### 8. O design não diz que o bloqueio de J3 vale para qualquer chamador. Severidade: Minor
* **Lente:** `egm-zoom-out` (B)
* **Trecho:** linhas 153 e 355-358
* **O problema:** o brief (B7) prevê que `proposta-no-funil` apague a rota e o controller de conversão, mas mantenha a `ConvertQuoteToProposalAction`, que passa a ser chamada pelo Ganho. O design põe o bloqueio na Action, o que está correto. Mas não diz que a regra vale para qualquer chamador, nem que o `catch` do item 19 é temporário. Sem isso, a feature seguinte pode esquecer de tratar a exceção no Ganho.
* **Recomendação:** acrescentar uma frase na linha 153: o bloqueio é da Action e vale também para o Ganho de `proposta-no-funil`, que deve tratar `QuoteHasUnavailableServicesException`.

### 9. A lista de arquivos do frontend a apagar está incompleta. Severidade: Minor
* **Lente:** `egm-zoom-out` (A e B)
* **Trecho:** linhas 422-425 (item 30)
* **O problema:** a lista nomeada não traz `resources/js/pages/tenant/documents/billable-services/components/BillableServiceForm.vue`, que existe e é o arquivo que mais cita `generates_receipt`. O glob `**` e a varredura da linha 474 pegariam o arquivo, mas a lista vira o `tasks.md` e engana quem segue item a item.
* **Recomendação:** incluir `components/BillableServiceForm.vue` na lista do item 30.

### 10. Altitude e itens repetidos no plano. Severidade: Minor
* **Lente:** `egm-zoom-out` (A, e B no ponto do item 7)
* **Trecho:** linhas 152, 295 e 375-383
* **O problema:**
  * **Linha 152:** o Plano técnico, que vai para o `plan.md`, traz código como `belongsToMany(...)->withPivot('amount')->withTrashed()`. O item 4 já repete esse código.
  * **Item 7 (linha 295):** acrescenta a tipagem `serviceCategory(): BelongsTo`, que não faz parte do escopo da feature.
  * **Itens 22 e 22a:** os dois mandam pôr `HasFactory` em `ServiceCategory`.
* **Recomendação:** no Plano técnico, descrever só o contrato ("`Quote::services()` aponta para `Service` via `quote_service`, com `amount`, incluindo os excluídos") e deixar o código no item 4. Tirar a tipagem do item 7 ou justificá-la. Juntar os itens 22 e 22a.

## Pontos sem achado (confirmados no código)

* O Plano de implementação é detalhado de propósito, porque vira o `tasks.md` (convenções §15.4).
* Remover `Proposal::billableServices()` é seguro. O método só recebe gravação, em `ConvertQuoteToProposalAction.php:56` e `AttachFeeEstimateToProposalAction.php:55`.
* Apagar `proposal_cost_items.generates_receipt` está justificado, porque a coluna fica sem leitor.
* As assinaturas `TenantPermissionService::forTenant` e `apply`, as rotas, os testes citados e o `scopeOrdered` conferem com o código.
* Nenhum plano é criado fora de migration, então corrigir os planos por migration cobre todos.
