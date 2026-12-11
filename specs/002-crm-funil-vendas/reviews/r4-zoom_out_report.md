# Revisão Zoom Out (simplicidade e escopo), rodada 4

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md`, linhas 1–1657 (especificação 1–954, plano 955–1657).
**Modo:** REVIEW.

**O que foi lido:**
- a persona `zoom_out.md` e o `zoom-out-standard.md`;
- o design inteiro;
- os consolidados r2 e r3 e os dois relatórios zoom out da r3 (inicial e intermediário), para não reabrir o que já foi decidido;
- `concepts_brief.md` (trechos sobre motivos e padrões de cargo);
- constituição, seções D-01 a P-10;
- convenções (Regra número um e §13).

**Código conferido:**
- `app/Models/Proposal.php:69-151`
- `app/Policies/ProposalPolicy.php`
- `app/Services/ContactService.php:84-118`
- `app/Services/AccountService.php:735-760`
- `app/Models/Tenant.php:84`
- `app/Providers/AppServiceProvider.php:35-42`
- `app/Models/Service.php:51-68`
- `app/Services/ProposalDocumentService.php:66`
- `app/Exceptions/`

**Contexto suficiente:** passa. O objetivo está claro: o backend do funil e os contratos com a 003 e com a `proposta-no-funil`. O motivo também está claro.

**Fora desta revisão, como pedido:**
- `crm_pipelines.code`;
- o formato de `reopened`;
- o comando da §8;
- o teto de R$ 1.000.000,00;
- o CRM não chamar `deleteIfOrphaned`;
- `items` embutidos no `store` (r2 A14);
- `is_active` nos catálogos (r2 A5 e Alternativa W);
- os nits de estilo da r3 N7 que o autor não adotou: `setActive`, o formato do `reorderStages` e as repetições.

O texto atual não contradiz nenhuma dessas decisões.

**Veredito:** aprovado com ressalvas. 0 Blockers, 0 Majors e 5 Nits. O desenho está estável e enxuto para o escopo decidido. Os achados são pequenos: dois tiram código e um fecha uma lacuna do contrato.

---

## 🟢 Nits

### N1. O seeder quebra três regras de "lugar único" que o próprio documento afirma
- **Severidade:** Nit (contradição no texto atual).
- **Escopo:** linhas 397, 407 e 1054, contra o item 42 (linha 1414).
- **O problema:**
  - A linha 397 diz que `CrmDealService::recalculateTotal` "é o único lugar que grava `total_value`".
  - A linha 407 diz que o `lineGross` é chamado "só pelo service".
  - A linha 1054 diz que "o histórico só nasce pelo `CrmDealHistoryService`".
  - O item 42 faz o contrário nos três pontos: grava direto nos models, calcula o `total_price` com `MoneyHelper::lineGross`, soma o `total_value` à mão e grava o histórico `created`.
  - A r3 (Z5) já tinha sugerido isso como Nit. Agora é uma contradição literal no texto, e não só uma preferência.
- **Saídas:**
  - **(a)** O seeder chama `CrmDealService::store` (com os itens), `WinCrmDealAction` e `CrmActivityService::store`, e pula as oportunidades que já existem por `title`. Sai a segunda cópia da regra de valor e do histórico, e o seeder vira um teste de fumaça do domínio.
  - **(b)** Manter o seeder como está e restringir as três frases, com algo como "fora do seeder de desenvolvimento (item 42)".
  - A (a) remove código. A (b) só corrige o texto.

### N2. O `isVisibleTo` não tem consumidor declarado, e o "molde do `Proposal`" traz uma consulta e um cache desnecessários
- **Severidade:** Nit.
- **Escopo:** linhas 517, 1063 e 1295 (item 31).
- **O problema:**
  - A regra de visibilidade aparece em três lugares: `scopeVisibleTo` (517), `isVisibleTo` (1063) e a ability `view` (1295), que a reescreve.
  - Nenhum ponto do plano diz quem chama o `isVisibleTo`.
  - No precedente, a `ProposalPolicy` delega a ele (`ProposalPolicy.php:25-74`). Aqui, a policy repete a regra.
  - O "molde do `Proposal.php:120-151`" traz uma consulta ao banco (`static::query()->visibleTo($user)->whereKey(...)->exists()`) e um cache por usuário (`$visibilityByUser`, `Proposal.php:69-74`).
  - No CRM, a regra cabe numa checagem em memória (`user_id === $user->id` ou uma das duas permissões). Copiar a consulta e o cache seria otimização prematura.
- **Recomendação:**
  - A `view` da policy passa a ser `$deal->isVisibleTo($user)`.
  - O `isVisibleTo` faz a checagem em memória, sem consulta e sem cache.
  - A linha 1063 diz "a mesma regra do `scopeVisibleTo`, sem consulta".

### N3. O gatilho do histórico é passado como `string` + `int`, e o projeto já passa o model
- **Severidade:** Nit.
- **Escopo:** linhas 511, 1210 (`record`), 1262 (`lock`) e 1282 (`handleBySystem`).
- **O problema:**
  - A linha 511 diz que `trigger_type` é o `getMorphClass()` do registro, "como já faz o `ProposalDocumentService.php:66`".
  - Esse precedente recebe o model e chama `$documentable?->getMorphClass()` dentro do service.
  - As três assinaturas do CRM recebem `?string $triggerType, ?int $triggerId`. A convenção (morph class) fica nas mãos de quem chama, que é a `proposta-no-funil`.
- **Recomendação:**
  - As três assinaturas passam a receber `?Model $trigger`.
  - Só o `CrmDealHistoryService::record` grava `$trigger?->getMorphClass()` e `$trigger?->getKey()`.

### N4. O contrato com a 003 não diz de onde vêm os motivos que o Vendedor escolhe ao perder
- **Severidade:** Nit (lacuna de contrato).
- **Escopo:** linhas 604–626 ("Contrato com a 003"), 675, 701, 719 e 1059 (`scopeSelectable`).
- **O problema:**
  - O contrato do `board`, da `list` e do `detail` não traz os motivos selecionáveis do modal de perda.
  - O `CrmLossReason::scopeSelectable()` (1059) não tem consumidor de produção na 002: o request usa `Rule::exists(...)->where(...)`, e o escopo só aparece no teste (1349).
  - A linha 701 justifica a `crm.loss_reasons.view` como permissão de "uma rota na 003 (a lista de motivos)", que é a tela de gestão. Mas o brief dá essa permissão ao Vendedor "porque precisa escolher funil e motivo" (`concepts_brief.md:453`).
  - Fica implícito que o modal de perda vai ler a lista de gestão, que mistura motivos de sistema e desativados com os selecionáveis.
- **Saídas:**
  - **(a)** Acrescentar `loss_reasons` (`id` e `name`, pelo `CrmLossReason::selectable()`) ao `detail` ou ao `board`.
  - **(b)** Dizer, numa frase na linha 675, que as opções do modal de perda são uma leitura da 003 pelo `scopeSelectable`, e corrigir o motivo da linha 701.

### N5. O `storeQuick` reescreve uma consulta que já existe na mesma classe
- **Severidade:** Nit.
- **Escopo:** linhas 576–577 e 1403 (item 41).
- **O problema:**
  - O item 41 manda procurar o contato excluído com `Contact::onlyTrashed()`.
  - O `ContactService` já tem `findTrashedByDocument()` (`ContactService.php:113-118`), privado e na mesma classe do `storeQuick`, com a mesma consulta e a mesma limpeza dos dígitos.
  - A r3 (N4) já apontou isso, mas o texto não mudou e o relatório não registra decisão.
- **Recomendação:** o item 41 cita o `findTrashedByDocument()` no lugar de `Contact::onlyTrashed()`.

---

## Conferido sem achado
- **Reuso verificado no código:**
  - `Tenant::hasModule()` devolve o mapa por slug (`Tenant.php:84-92`);
  - os limitadores seguem o `$byTenantUser` do `documents-lookup` (`AppServiceProvider.php:37-39`);
  - `Service::scopeAvailable`/`isAvailable` é o molde do `Product`;
  - a busca de contatos não pode reusar a do `AccountService.php:744-754`, porque aquela usa `LIKE` em dígitos parciais, que a r2 proibiu.
- **Exceções novas:** duas classes com código por enum são mais enxutas que o padrão do projeto (uma classe por recusa). Não há base comum para reusar.
- **Pontos de extensão** (`hasQuote`, `isDeletable`, `not_deletable`, `lock`, `handleBySystem`): custo aceito da R3, já em "Riscos".
- **Altitude:** os detalhes de código ficam no Plano de implementação detalhado. A especificação cita arquivo e linha só como evidência, como a r3 (A19) pediu.
- **Tamanho:** de 1616 para 1657 linhas. As repetições entre a matriz, "Onde cada regra fica" e os itens 28 e 30 continuam, mas já foram tratadas como nit na r3.
