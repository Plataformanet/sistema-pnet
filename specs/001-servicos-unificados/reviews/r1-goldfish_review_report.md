# Relatório anotado da revisão Goldfish (rodada 1)

**Status:** resolved (2026-12-07). Os 23 itens foram aceitos pelo autor no passo a passo, com a opção (a) em A1 e a opção (a) em A11, e aplicados ao `design.md`.

**Alvo:** `specs/001-servicos-unificados/design.md` (arquivo inteiro)
**Achados de entrada:** [r1-consolidated_review_report.md](r1-consolidated_review_report.md) (A1–A14, M-a–M-i)
**Classificação:** 23 PROPOSE FIX · 0 CONTEST · 0 ESCALATE · 0 DECLINE. Dois deles (A1 e A11) só podem ser aplicados depois de uma escolha do autor.

Conferi no código os fatos que as correções usam:

- `Tenant::activeModules()` (`app/Models/Tenant.php:71`) usa `is_active = true` e `expires_at` nulo ou futuro.
- `plan_modules` e `tenant_modules` têm `softDeletes`, e `plan_modules` tem `unique(plan_id, module_id)`.
- `TenantQuoteController::formOptions()` (linha 119) faz `->map->only([...])`.
- `ReceiptService.php:44-46` escolhe `ReceiptTypeEnum::ADVISORY` para o que não é `MANUAL`.
- `UpdateQuoteRequest::bankRule()` aceita o banco já gravado.
- As rotas de orçamento usam `documents.quotes.{view,create,edit,delete}` (`routes/tenant.php:333-342`).
- `TenantPermissionService::apply()` só faz upsert e não remove permissões.

---

## Major

### [A1] [`egm-zoom-out`, `egm-design`] O Analista perde o cadastro de serviços — Major
* **Escopo:** J5 (linhas 81-85), Permissões (176-178), Riscos (180-185)
* **Descrição:** o Analista tem hoje `documents.billable_services.*` pelo `applyRoleDefaults()`. O catálogo novo exige `services.services.*`, que só o Administrador recebe.
* ***Sugestão:*** PROPOSE FIX, com escolha do autor
* ***Justificativa:*** a perda é real e o design não a menciona.
* ***Edição proposta (uma das duas):***
  * **(a) Aceitar a perda.** J5 ganha: "O Analista não recebe `services.*`: quem cadastra serviços passa a ser o Administrador, ou um cargo a quem ele der a permissão na tela de cargos." Isso entra também em Riscos, e um teste confere que o Analista não tem `services.services.create`.
  * **(b) Levar a permissão.** O `TenantPermissionService` ganha `grantToRolesHolding(string $oldPrefix, array $newPermissions)`. O método usa query builder em `role_has_permissions` e dá as `services.services.*` aos cargos que tinham alguma `documents.billable_services.*`. A migration de tenant chama esse método **antes** de apagar as permissões antigas. Isso soma um método, um teste e um item ao plano.

### [A2] [`egm-zoom-out`, `egm-design`] A premissa "só há dados de teste" não é conferida — Major
* **Escopo:** O problema (31), Riscos (183), Verificação (469-476)
* ***Sugestão:*** PROPOSE FIX
* ***Justificativa:*** a premissa vem do autor (brief, decisão 12) e é plausível, mas apagar tabelas exige conferir antes. Abortar dentro da migration de tenant deixaria o deploy pela metade (estágio 8).
* ***Edição proposta:***
  * **Novo passo "Antes do deploy"** na Verificação: em cada ambiente com tenants reais, contar as linhas de `billable_services`, `quote_billable_service` e `proposal_billable_service` em cada banco de tenant. A contagem é uma consulta de leitura com `tenants:run` ou pela ferramenta de consulta do Boost. Se algum tenant tiver linhas, o deploy para e a decisão 12 volta para o autor.
  * **Novo risco:** os orçamentos existentes perdem as linhas de serviço no PDF e no e-mail.

### [A3] [`egm-zoom-out`, `egm-comprehension`, `egm-design`, `egm-implementation-readiness`] A correção de planos e tenants não cobre os estados reais — Major
* **Escopo:** Banco central (126-144), item 1 (254-259), J5
* ***Sugestão:*** PROPOSE FIX
* ***Justificativa:*** soft delete em `plan_modules` bate no `unique`, e o critério "`documents` ativo" não estava definido.
* ***Edição proposta:*** reescrever os passos 3 e 4 da migration central:
  * **Plano.** Para cada plano com linha não excluída de `documents`:
    - sem linha de `services`: insere com `is_included = true` e `additional_price = 0`;
    - linha de `services` com soft delete: restaura, com `deleted_at = null`, `is_included = true` e `additional_price = 0`;
    - linha ativa com `is_included = false` (add-on): fica como está. O tenant é coberto pelo passo seguinte.
  * **Tenant.** Para cada tenant em que `documents` está ativo pelo critério de `Tenant::activeModules()` (`is_active = true`, `expires_at` nulo ou futuro, sem soft delete):
    - sem linha de `services`: insere ativa;
    - linha inativa, vencida ou com soft delete: reativa, com `is_active = true`, `expires_at = null` e `deleted_at = null`.
  * **Texto de apoio.** Duas frases sobre o modelo: "`plan_modules` diz o que o plano oferece; `tenant_modules` diz o que o tenant tem ativo, e é ele que decide o acesso (`Tenant::activeModules()`)".
  * **Testes.** O teste ganha um dataset com os cinco estados.

### [A4] [`egm-zoom-out`, `egm-implementation-readiness`] A migration central se contradiz na ordem e na gravação — Major
* **Escopo:** 131, 259
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:*** o `up()` primeiro lê os IDs de `documents` e `services` e sai sem fazer nada se faltar algum. Só depois apaga as permissões. A linha 131 passa a dizer "acrescenta o ID de `services` a `requires_modules`, sem repetir", igual à linha 259. A leitura e a gravação do JSON usam `json_decode`/`json_encode` no query builder.

### [A5] [`egm-design`, `egm-zoom-out`] Faltam o período no meio do deploy e o efeito real do rollback — Major
* **Escopo:** Requisitos não-funcionais (241-248) e Riscos
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * **Nova H3 "Deploy".** O deploy roda `artisan down`, `migrate`, `tenants:migrate` e `artisan up`, nessa ordem. Com a aplicação em manutenção, as requisições recebem 503 e o `queue:work` não processa jobs (só com `--force`). Assim nenhum tenant é usado entre as duas migrations.
  * **Rollback.** "O `down()` apaga também os orçamentos criados depois do deploy (as linhas de `quote_service`). Risco aceito: o rollback só é usado antes de o tenant voltar a operar."

### [A6] [`egm-design`, `egm-structural`, `egm-style`] A seção Riscos está incompleta e sem formato fixo — Major
* **Escopo:** 30, 180-185
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * **Formato.** Riscos vira uma tabela com as colunas Risco, Efeito, Mitigação ou aceite.
  * **Linhas.** (1) renomear um serviço muda o PDF reemitido; (2) rollback com perda (A5); (3) dados reais em `billable_services` (A2); (4) o Analista perde o catálogo (A1); (5) recibo por serviço acaba; (6) quem tem `documents.quotes.*` vê o `sell_value` de todos os serviços ativos sem ter `services.services.view`. Para (6): aceito, porque o preço de venda é público para quem orça. (7) Excluir uma `ServiceCategory` com `forceDelete` cascateia para `services`, e o `restrictOnDelete` do pivô bloqueia. Para (7): aceito, porque a categoria usa soft delete pela tela.
  * **Removido.** O risco "Desativar Serviços": hoje nenhum caminho desativa módulo.
  * **Linha 30.** Passa a ser: "O tenant que só tinha Documentações passa a ter também o módulo Serviços, sem custo adicional (`additional_price = 0`)."

### [A7] [`egm-comprehension`, `egm-implementation-readiness`] O critério de verificação nunca passa — Major
* **Escopo:** 35, 474
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * **Meta (linha 35).** "Nenhuma tela, rota, permissão, tabela ou classe de aplicação com `billable` sobra. As migrations, antigas e novas, ficam como histórico (P-06)."
  * **Verificação.** `grep -rni "billable" app routes resources/js database/factories` deve sair vazio. A ausência das tabelas e permissões é conferida pelo `ServicesUnificationTest`.
  * **Nomes das migrations novas.** Ficam como estão.

### [A8] [`egm-implementation-readiness`, `egm-codebase-details`, `egm-structural`] Os testes não cobrem os contratos centrais — Major
* **Escopo:** itens 31-35 e Verificação
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * **Casos novos:**
    - `ServiceCatalogService::options()`: ativos, `$includeIds` e `is_available`;
    - `resolveSelection()`: usa `sell_value` como valor padrão;
    - a prop `services` do `edit` inclui o serviço inativo já escolhido;
    - a conversão bloqueada não grava proposta, linhas de custo nem `proposal_id` na estimativa;
    - `ReceiptService::store` recusa uma linha `service` com `ReceiptNotAllowedException`;
    - um recibo já emitido de linha `service` continua listado (meta de recibos);
    - `quote_service.amount` entra no `MoneyColumnsTest`.
  * **Comando:** passa a incluir `ProposalCostItemServiceTest.php` e `UniqueKeysTest.php`.
  * **Fixtures:** os testes de migration rodam `$tenant->run(fn () => (require $path)->up())`, no padrão de `CrmPermissionsTest`.

### [A9] [`egm-codebase-details`, `egm-implementation-readiness`, `egm-zoom-out`] Faltam arquivos, e há chamadas que quebram com o contrato novo — Major
* **Escopo:** itens 6, 17, 18, 19, 26, 30, 36
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * **Item 19:** "flash `warning`, como o `QuoteNotOpenException` (`TenantConvertQuoteToProposalController.php:28`)".
  * **Itens 17 e 18:** "o `->map->only([...])` sai da prop `services`, porque `options()` já devolve arrays no formato do contrato. Em `formOptions()` (`TenantQuoteController.php:119`), só a chave `services` muda".
  * **Arquivo novo na lista:** `app/Services/ReceiptService.php`, porque o ramo `ADVISORY` das linhas 44-46 fica inalcançável. O tipo passa a ser sempre `costType->receipt_type`, já que só a linha manual emite recibo.
  * **Ajustes em itens existentes:** o PHPDoc de `ProposalCostItem.php` (item 6), o comentário em `ReceiptsTab.vue` (item 26), `BillableServiceForm.vue` (item 30) e `docs/arquitetura/project_overview.md` (item 36).

### [A10] [`egm-implementation-readiness`] O plano não tem pontos de checagem — Major
* **Escopo:** Plano de implementação (250-480)
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:*** agrupar os itens em cinco fases. Cada fase termina com os testes que precisam passar:
  * **Fase 1, banco:** itens 1-3, 7, 22. Testes: `ServicesUnificationTest`, `MoneyColumnsTest`.
  * **Fase 2, domínio:** itens 4-6, 8-15. Testes: `QuoteFlowTest`, `FeeCalculatorTest`, `ProposalCostItemServiceTest`.
  * **Fase 3, entrada HTTP:** itens 16-20. Testes: os da fase 2 mais `DocumentsRoutesTest`.
  * **Fase 4, frontend:** itens 23-30. Verificação: `type-check` e `build`.
  * **Fase 5, remoções e varredura:** itens 21, 34, o grep e a suíte afetada.

### [A11] [`egm-zoom-out`, `egm-design`, `egm-implementation-readiness`] J4 está subespecificada — Major
* **Escopo:** J4 (75-79), itens 16 e 27
* ***Sugestão:*** PROPOSE FIX, com escolha do autor
* ***Edição proposta (uma das duas):***
  * **(a) Manter J4 com as três definições:**
    1. O `StoreQuoteRequest` ganha `serviceRule(): Exists` (só serviços ativos e não excluídos). O `UpdateQuoteRequest` sobrescreve essa regra para aceitar também os `service_id` já gravados no `quote_service` do orçamento da rota, no modelo do `bankRule()`.
    2. No `ServicePicker`, o serviço indisponível aparece só enquanto estiver marcado, com o selo "inativo". Se for desmarcado, some da lista. O "Selecionar todos" só marca os disponíveis.
    3. O valor do serviço inativo é o que o formulário reenvia (o `amount` atual). Se vier vazio, vale o `amount` gravado, e não o `sell_value`.
  * **(b) Cortar J4.** A edição só lista os serviços disponíveis. Salvar o orçamento remove o serviço inativo, e um aviso na tela informa isso. Saem o `$includeIds`, o `is_available` e o selo. J3 continua igual.

### [A12] [`egm-design`, `egm-style`] Os motivos de rejeição das Alternativas são circulares — Major
* **Escopo:** 193-239
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:*** cada motivo passa a dizer qual trade-off pesou e a apontar a decisão de origem. Exemplos:
  * **D:** "O ganho da cópia, um PDF estável mesmo depois de renomear o serviço, não compensa uma tabela a mais e as mudanças no PDF, no e-mail e na conversão, já que o valor negociado já fica congelado no pivô. Decisão 1 do Plano técnico."
  * **G:** "Com só dados de teste, a reversibilidade da segunda versão não compensa manter tabelas mortas em cada tenant. Decisão 3; brief, decisão 12."

### [A13] [`egm-design`, `egm-comprehension`] A meta "a permissão certa" não dá para verificar — Major
* **Escopo:** 40, 176-178
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * **Meta:** "Nenhuma rota muda de permissão. As rotas de orçamento continuam com `documents.quotes.{view,create,edit,delete}` (`routes/tenant.php:333-342`), e o 'Vincular à proposta' com `documents.itbi_calculator.create` (linhas 329-330). As sete rotas `documents.billable_services.*` são removidas."
  * **Seção Permissões:** passa a listar os mesmos nomes.

### [A14] [`egm-comprehension`] O documento depende de conhecimento de fora — Major
* **Escopo:** cabeçalho, Visão geral (12-17)
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * **Cabeçalho:** "**Normas:** [constituição](../constitution.md) (P-xx, D-xx) e [convenções](../../docs/convencoes_de_desenvolvimento.md) (§xx)."
  * **Visão geral, frase nova:** "'Vincular à proposta' liga um cálculo da calculadora, sem orçamento, a uma proposta que já existe. O usuário escolhe os serviços na hora, e eles viram linhas de custo da proposta (`AttachFeeEstimateToProposalAction`)."
  * **Visão geral, acréscimo:** citar `proposal_billable_service`.

---

## Minor

### [M-a] [`egm-style`] "remova-o" é ambíguo
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:*** linhas 73 e 307, "O orçamento tem serviço inativo ou excluído. Remova esse serviço do orçamento antes de gerar a proposta."

### [M-b] [`egm-codebase-details`, `egm-style`] Erros factuais e de referência
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * O menu se chama "Serviços Cobráveis" (`TenantLayout.vue:245-247`).
  * Itens 4 e 5: tirar "troca o `use`" onde o `use` não existe.
  * Item 9: "mensagem passada no construtor, com padrão definido na própria classe".
  * Item 15: sai.
  * Itens 33 e 34: linhas completas, um arquivo por item.

### [M-c] [`egm-structural`, `egm-comprehension`] Estrutura do documento
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * Status "Em revisão" no cabeçalho.
  * "Quatro features" com os quatro nomes, incluindo `crm-funil-vendas`.
  * A ordem certa da feature na sequência.
  * As decisões do Plano técnico renumeradas como D1–D3, para não colidir com as do brief.
  * Sai a condição já resolvida da não-meta de `requires_modules`.
  * O item 22a é juntado ao 22, e sai o estado `trashed()`; usa-se `->trashed()` do Eloquent, com `delete()` no teste.
  * "Nenhum arquivo é criado ou apagado" passa a ser "Nenhum arquivo do storage é criado ou apagado".

### [M-d] [`egm-structural`] Diferença em relação ao brief
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * No campo **Origem**: "O brief (6.1) previa `quote_items`. O autor escolheu `quote_service` neste design (D1)."
  * A contagem "cerca de 40 arquivos" passa para o número real da lista de remoções.

### [M-e] [`egm-zoom-out`, `egm-style`, `egm-implementation-readiness`] Altitude
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * A linha 152 do Plano técnico vira prosa. O detalhe fica no item 6.
  * O item 3 deixa de ter pseudocódigo (ver M-i).
  * Sai a tipagem de `serviceCategory()` do item 7, que está fora do escopo.

### [M-f] [`egm-zoom-out`, `egm-implementation-readiness`] A regra de "disponível" está espalhada
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * Fonte única: `Service::scopeAvailable()` e `Service::isAvailable()`. Request, catálogo e `Quote` citam esses dois.
  * `hasUnavailableServices()`: "carrega `services` (com excluídos) se ainda não estiverem carregados e verifica `isAvailable()` em cada um".

### [M-g] [`egm-comprehension`] Termos sem definição
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:*** uma frase curta na primeira vez que aparecem:
  * `frontend-senior`: "a skill de frontend do projeto";
  * `egm-drift-report`: "a conferência do documento contra o código, feita na conclusão";
  * `tenants:sync-permissions`: "o comando que reaplica as permissões do plano em cada tenant";
  * `sharedTenant()`: "o helper de testes que cria um tenant compartilhado".

  Mais duas frases:
  * os tipos de linha de `proposal_cost_items` (`emolument`, `extra_fee`, `service`, `itbi`, `manual`) e o recibo da linha manual, que vem do `CostType`;
  * "a migration de tenant depende da central só pela ordem do deploy".

### [M-h] [`egm-zoom-out`, `egm-design`] Escopo (YAGNI)
* ***Sugestão:*** PROPOSE FIX
* ***Edição proposta:***
  * **Não-metas:** busca no seletor, redirect das rotas antigas e permissão nova para preços.
  * **Riscos:** "Os links e favoritos de `/documents/billable-services/*` passam a dar 404."

### [M-i] [`egm-zoom-out`, `egm-design`, `egm-implementation-readiness`] Pontos soltos — **um deles é violação conhecida**
* ***Sugestão:*** PROPOSE FIX
* ***Justificativa:*** a migration de tenant do item 3 copia o padrão de `2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php`. Esse arquivo está na **V6** de `specs/violacoes-conhecidas.md`, porque usa os models `Permission`/`Role` do Spatie (P-05), e a D-01 proíbe replicar uma violação.
* ***Edição proposta:***
  * **Item 3 e Plano técnico.** A migration apaga `documents.billable_services.*` com `DB::table('permissions')`. As linhas de `role_has_permissions` saem pela FK em cascata das tabelas do Spatie. Em seguida chama `TenantPermissionService::apply()` e limpa o cache pelo `PermissionRegistrar`. Nenhum model do Spatie é usado. A referência ao padrão passa a ser "como a migration do CRM, **sem** os models (V6)".
  * **J3.** "O bloqueio está na Action e vale para qualquer chamador, inclusive o Ganho da feature `proposta-no-funil`."
  * **Riscos.** "O catálogo começa vazio para quem só tinha Documentações."
  * **J1.** "O PDF usa só o `amount` do pivô, e uma mudança de `sell_value` não altera um orçamento existente."
  * **Down da migration de tenant.** Uma tabela por bloco, sem listas casadas por posição.
  * **Decisões de produto e `spec.md`.** Ficam em "Decisões do autor" (Plano técnico, que vai para o `plan.md`). Um resumo de uma linha entra em Metas, para chegar ao `spec.md`.
