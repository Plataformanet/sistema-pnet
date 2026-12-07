# Relatório de revisão Goldfish, rodada 2

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/001-servicos-unificados/design.md` (linhas 1-317, tudo antes de "## Plano de implementação detalhado")

**Padrão:** `resources/document_standards/feature-spec-standard.md` (plugin EGM 0.1.0)

**Contexto dado aos revisores:** `specs/constitution.md`, `docs/convencoes_de_desenvolvimento.md`, `specs/violacoes-conhecidas.md`, `specs/concepts_brief_integracao_crm.md` e o código do repositório.

**Riscos aceitos que não foram reabertos:** as 9 linhas da tabela de Riscos, o Analista sem `services.*` (não-meta), a perda de dados no rollback e a remoção numa versão só.

## Status dos revisores

| Revisor | Status |
| --- | --- |
| `egm-design` | completed |
| `egm-structural` | completed |

## Resumo

| Severidade | Quantidade |
| --- | --- |
| 🔴 Blocker | 0 |
| 🟡 Major | 4 |
| 🟢 Nit | 11 |

Nenhum achado se repetiu entre os dois revisores. O sintetizador conferiu no código as afirmações dos achados design-r2-1 e design-r2-2 (`app/Services/TenantService.php:28-102` e `app/Models/Tenant.php:71-79`), e as duas se confirmam.

Pela §15.5 das convenções, os 4 Majors impedem o status Aprovada. Cada um precisa ser corrigido, ou contestado com aceite do usuário e registrado na tabela de Riscos.

## Achados por prioridade (Blockers → Majors → Nits)

### 🔴 Blockers

Nenhum.

### 🟡 Majors

#### design-r2-1: plano com Serviços como add-on passa a recusar cadastro de tenant novo

- **Revisor:** `egm-design`
- **Linhas:** 146 e 166-169 (reflexo nas linhas 45 e 54)
- **O problema:**
  - A linha 146 diz que o `TenantService` "só confere essa dependência quando um módulo é ativado". Não é o que o código faz. A conferência que de fato roda fica na criação do tenant: `TenantService::store()` chama `resolveActivatableModules()`, que compara `requires_modules` só com `Plan::includedModules` (`is_included = true`). O `canActivateModule()` não tem chamador em `app/`.
  - A linha 169 deixa sem mudança o plano que tem Documentações incluído e Serviços como add-on. Depois da migration, Documentações exige Serviços, e todo cadastro novo nesse plano lança "Requer módulos: Serviços".
  - O texto também se contradiz. A linha 45 promete Serviços "sem custo adicional", mas esse plano continua anunciando Serviços como add-on pago.
  - Num plano em que Documentações é add-on, o passo 4 insere Serviços como incluído para todos os tenants novos, até para quem não compra Documentações.
- **Recomendação:**
  - Corrigir a linha 146.
  - No passo 4, quando Documentações for incluído, converter a linha de add-on de Serviços em incluída com preço 0, ou bloquear a migration e registrar a decisão.
  - Para Documentações como add-on, decidir de forma explícita se Serviços entra como incluído ou como add-on de preço 0.
  - Incluir no teste da migration o caso "plano com Serviços add-on → o cadastro de tenant funciona".

#### design-r2-2: `Tenant::activeModules()` não filtra soft delete, ao contrário do que o documento afirma

- **Revisor:** `egm-design`
- **Linhas:** 144 e 170 (e o passo 4, linha 166)
- **O problema:**
  - A linha 144 diz que `activeModules()` considera o módulo ativo "sem soft delete". O código (`app/Models/Tenant.php:71-79`) filtra só `is_active = true` e `expires_at` nulo ou futuro. O `belongsToMany` não aplica `deleted_at` no pivô, e o mesmo vale para `Plan::includedModules()`. Uma linha de `tenant_modules` com soft delete e `is_active = true` ainda libera menu, permissões e dependências.
  - O passo 5 manda seguir "o critério de `Tenant::activeModules()`". Se quem implementar seguir o texto e filtrar `deleted_at IS NULL`, o tenant com Documentações em soft delete continua usando Documentações e não ganha Serviços. O resultado é um seletor vazio no orçamento e nenhuma permissão `services.*`.
  - O passo 4 ("linha de documents não excluída") tem a mesma lacuna: o cadastro trata como incluída uma linha de plano em soft delete, e o caso de design-r2-1 volta.
  - `tenant_modules` não tem `unique(tenant_id, module_id)`, e o passo 5 não diz o que fazer quando há mais de uma linha.
- **Recomendação:**
  - Corrigir a linha 144.
  - Escrever os predicados dos passos 4 e 5 iguais ao código, ou tratar o soft delete de forma explícita.
  - Definir o que fazer com linhas duplicadas.

#### design-r2-3: o deploy não reinicia os workers nem descreve o procedimento de rollback

- **Revisor:** `egm-design`
- **Linhas:** 305-316 (depende da linha 184)
- **O problema:**
  - A sequência `down` → `migrate` → `tenants:migrate` → `up` não tem `queue:restart`. Os workers de `queue:work` são processos longos e guardam o código antigo em memória. Depois do `artisan up`, um job como o `AttachQuotePdfToProposalJob` roda o código antigo, que lê `quote_billable_service` (tabela já apagada) e usa classes `BillableService` que já não existem.
  - A sequência também não renova os caches de rota, config e view. Se o cache de rota estiver em uso, ele ainda aponta para o `TenantBillableServiceController` removido.
  - A linha 184 depende de uma ordem de rollback: reverter a central e depois rodar `tenants:sync-permissions`. A seção Deploy não escreve essa ordem e só descreve o que o `down()` faz.
- **Recomendação:**
  - Incluir `queue:restart` e a renovação dos caches antes do `artisan up`.
  - Escrever o rollback em passos numerados: manutenção, voltar o código, `tenants:rollback`, `migrate:rollback` (central), `tenants:sync-permissions`, `queue:restart`, `up`.
  - Isso não reabre o risco aceito de perda de dados no rollback.

#### design-r2-4: uma falha parcial do `tenants:migrate` deixa tenants inconsistentes, e a migration não roda de novo

- **Revisor:** `egm-design`
- **Linhas:** 150-155, 186 e 311
- **O problema:**
  - O `tenants:migrate` não é atômico entre tenants. No MySQL, cada DDL faz commit implícito, então `replace_billable_services_with_services` também não é atômica dentro de um mesmo tenant.
  - Se a migration falhar depois do passo 1, por exemplo no `dropColumn` ou num banco de tenant não provisionado, ela não fica registrada. Na nova execução, o `create('quote_service')` falha com "table already exists".
  - Os tenants seguintes ficam sem migrar. Se o operador der `artisan up`, o código novo roda sobre schemas misturados.
- **Recomendação:**
  - Tornar a migration estrutural reexecutável, com `Schema::hasTable` e `hasColumn` antes de criar ou remover.
  - Escrever no Deploy que o `artisan up` só roda depois de o `tenants:migrate` terminar sem erro em todos os tenants.
  - Dizer como ficam os tenants com provisionamento pendente ou com falha.

### 🟢 Nits

#### design-r2-5: a linha 154 erra quem grava `generates_receipt`

- **Revisor:** `egm-design`
- **Linha:** 154
- **O problema:** o texto diz que só o `CostItemsBuilder` preenche a coluna. O `ProposalCostItemService::storeManual` (`app/Services/ProposalCostItemService.php:45`) também grava `'generates_receipt' => false`. O plano detalhado cobre isso (item 17), mas o Plano técnico não.
- **Recomendação:** citar os dois pontos que gravam a coluna, para quem ler só o `plan.md`.

#### design-r2-6: o contrato de `resolveSelection()` muda

- **Revisor:** `egm-design`
- **Linha:** 193
- **O problema:** o texto diz que o método "mantém o contrato do método atual". O plano (linha 405) acrescenta o parâmetro `$currentAmounts`, que a regra de J4 exige.
- **Recomendação:** escrever "mantém o tipo de retorno e ganha o parâmetro dos valores já gravados".

#### design-r2-7: a saída antecipada da migration central também pula a remoção das permissões

- **Revisor:** `egm-design`
- **Linhas:** 163-164
- **O problema:** sem o slug `services`, a migration sai sem apagar `documents.billable_services.*` do catálogo central. O próximo `tenants:sync-permissions` recria essas permissões nos tenants, o que contraria a meta da linha 50 ("nenhuma permissão com `billable` sobra").
- **Recomendação:** fazer o passo 2 não depender da checagem do passo 1.

#### design-r2-8: a lista de serviços na edição não é "uma consulta só"

- **Revisor:** `egm-design`
- **Linha:** 303
- **O problema:** na edição, `options()` junta `available()` com `withTrashed()->whereKey($includeIds)`. Isso dá uma união ou duas consultas.
- **Recomendação:** ajustar a frase. O impacto no desempenho é desprezível.

#### structural-r2-1: a seção Deploy está fora do Plano técnico

- **Revisor:** `egm-structural`
- **Linhas:** 305-316 (citada nas linhas 186 e 234)
- **O problema:** a ordem do deploy, a manutenção e o rollback são plano técnico, não requisito não-funcional. As linhas 186 e 234 remetem à "seção Deploy" de dentro do Plano técnico, e quem lê precisa sair dele para achar a garantia.
- **Recomendação:** mover Deploy para o Plano técnico, depois de "Banco do tenant: permissões" ou antes de "Riscos".

#### structural-r2-2: Riscos é H3 dentro do Plano técnico

- **Revisor:** `egm-structural`
- **Linha:** 229
- **O problema:** a §15.4 lista Plano técnico, Alternativas, Riscos e Requisitos não-funcionais como itens separados. A derivação funciona assim mesmo.
- **Recomendação:** pode ficar como está. Para seguir a §15.4 à risca, transformar Riscos em H2 depois de Alternativas.

#### structural-r2-3: Questões em aberto vem antes de Jornadas críticas

- **Revisor:** `egm-structural`
- **Linhas:** 69-73
- **O problema:** a §15.4 põe Jornadas críticas antes de Questões em aberto. A derivação do `spec.md` não quebra.
- **Recomendação:** inverter a ordem para seguir a ordem canônica.

#### structural-r2-4: o diagrama está desalinhado e engana no lado ANTES

- **Revisor:** `egm-structural`
- **Linhas:** 118-134
- **O problema:**
  - No lado DEPOIS, a barra vertical oscila entre as colunas 49 e 50.
  - No lado ANTES, a linha que leva ao `CostItemsBuilder` sai de baixo de `proposal_billable_service`, como se o pivô alimentasse o builder. A linha 19 diz o contrário.
  - O lado ANTES não tem o rótulo "conversão" que o lado DEPOIS tem.
- **Recomendação:** alinhar as barras, rotular a conversão no lado ANTES e mostrar `proposal_billable_service` como destino da conversão.

#### structural-r2-5: a legenda usa "V-xx", e o documento usa "V6"

- **Revisor:** `egm-structural`
- **Linha:** 7 (o documento usa "V6" nas linhas 178, 352 e 354)
- **O problema:** a legenda e o uso não batem. O `violacoes-conhecidas.md` usa o formato "Vn".
- **Recomendação:** trocar a legenda para "Vn".

#### structural-r2-6: "Alternativa H" é ambígua com a do brief

- **Revisor:** `egm-structural`
- **Linha:** 67
- **O problema:** no brief citado na linha 6, a "Alternativa H" é o Ganho em dois passos. A alternativa do brief sobre `requires_modules` pelo slug é a "I".
- **Recomendação:** escrever "Alternativa H, abaixo".

#### structural-r2-7: o mesmo conteúdo aparece em mais de um lugar

- **Revisor:** `egm-structural`
- **Linhas:** 55 e 221-225 (mapa de permissões); 75 e 190 (definição de "disponível"); 63 e 111 (Analista); 234 e 316 (aceite do rollback)
- **O problema:** hoje cada par tem o mesmo conteúdo, mas eles podem divergir numa próxima edição.
- **Recomendação:** deixar o texto completo num lugar só e fazer os outros remeterem a ele. Nas Metas, por exemplo: "Nenhuma rota muda de permissão (ver Permissões, P-07)".

## Sem achados

- **Conformidade com o padrão:** estão presentes o problema, as metas e não-metas, a arquitetura, as alternativas A a H (cada uma com A favor, Contra e Motivo da rejeição), os riscos, os requisitos não-funcionais e "Afastamentos de convenção" ("Nenhum").
- **Hierarquia de títulos:** nenhum nível pulado.
- **Tabelas e blocos de código:** estão íntegros.
- **Links relativos e citações de `routes/tenant.php`:** resolvem. As linhas conferidas foram 329-330, 333-342 e 422-428.
- **Riscos aceitos:** o texto sobre eles é coerente entre as linhas 46, 63, 111, 140, 234-236 e 316.
