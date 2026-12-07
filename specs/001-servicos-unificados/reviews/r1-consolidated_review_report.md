# Relatório consolidado da revisão (rodada 1)

* **Alvo:** `specs/001-servicos-unificados/design.md` (480 linhas). FeatureRange vai de 1 a 249, DetailedRange de 250 a 480.
* **Modo:** consolidado, estágios 5 a 9 sem pausa.
* **Contexto Goldfish:** `specs/constitution.md`, `docs/convencoes_de_desenvolvimento.md`, `docs/modulos/cadastros/catalogo.md`, `specs/concepts_brief_integracao_crm.md`.
* **Data:** 2026-12-07

## Situação dos estágios

| Estágio | Revisores | Relatório | Blocker | Major | Minor |
| --- | --- | --- | --- | --- | --- |
| 5. Zoom Out inicial | `egm-zoom-out` (2 instâncias) | [r1-zoom_out_report.md](r1-zoom_out_report.md) | 0 | 1 | 9 |
| 6. Compreensão | `egm-comprehension` | [r1-comprehension_report.md](r1-comprehension_report.md) | 0 | 4 | 11 |
| 7. Crítica | `egm-design`, `egm-structural`, `egm-style` | [r1-critic_report.md](r1-critic_report.md) | 0 | 8 | 17 |
| 8. Zoom Out intermediário | `egm-zoom-out` | [r1-intermediate_zoom_out_report.md](r1-intermediate_zoom_out_report.md) | 0 | 2 | 5 |
| 9. Prontidão para implementação | `egm-implementation-readiness`, `egm-codebase-details`, `egm-style` | [r1-implementation_readiness_report.md](r1-implementation_readiness_report.md) | 0 (1 rebaixado) | 11 | 21 |

**Veredito:** os estágios 5 e 8 aprovam o design com ressalvas, e o estágio 9 pede revisão antes do `tasks.md`. Nenhum revisor encontrou Blocker. Os achados brutos se reduzem a **14 itens Major** e **9 grupos de Minor**. Pela convenção §15.5, a feature só fica Aprovada depois que cada Major for corrigido ou contestado com o aceite do autor.

O estágio 8 avisa que as três primeiras rodadas propuseram, somadas, cerca de 45 mitigações, e que aplicar todas faria o design crescer mais do que o problema pede. Por isso cada ação abaixo indica a **correção mínima**.

Os revisores conferiram no código, e estão corretos: o uso dos pivôs, o `restrictOnDelete`, o soft delete do `Service`, as rotas `422-428`, que o `proposal_billable_service` só recebe gravação, a ausência de factory de `Service` e a nulidade de `service_description`.

---

## Ações priorizadas

Escala: 🔴 Blocker · 🟡 Major · 🟢 Minor

### 🔴 Blocker

Nenhum. O Blocker do `egm-codebase-details` sobre a chave de flash foi rebaixado para Major no próprio estágio 9 (ver A9).

### 🟡 Major

**A1. O Analista perde o cadastro de serviços.**
Hoje, o `applyRoleDefaults()` dá ao Analista tudo que começa com `documents.`, inclusive `documents.billable_services.*`. O catálogo novo é protegido por `services.services.*`, que só o Administrador recebe. O design não registra essa perda.
- **Decisão do autor:** (a) aceitar a perda e registrá-la em J5 e em Riscos; ou (b) criar no `TenantPermissionService` um método que leve os cargos que tinham a permissão antiga para a nova.
- **Restrição:** um `givePermissionTo` direto na migration esbarra na P-05.
- **Recomendação do estágio 8:** (a).
- **Em qualquer caso:** J5 e um caso de teste dizem qual cargo mantém o catálogo.

**A2. A premissa "só há dados de teste" não é conferida.**
O estágio 7 propôs abortar dentro da migration de tenant. Isso deixa o sistema pela metade: a central já apagou as permissões, e os tenants anteriores já foram migrados.
- **Correção mínima:** um passo único antes do deploy, que conta as linhas de `billable_services`, `quote_billable_service` e `proposal_billable_service` em cada tenant e para o deploy se alguma contagem passar de zero.
- **Riscos:** registrar que, sem esse passo, os orçamentos existentes perdem as linhas de serviço no PDF e no e-mail.

**A3. A correção de planos e tenants não cobre os estados reais.**
Os passos 4 e 5 da migration central só checam se a linha existe. Eles falham ou deixam tenants de fora em quatro casos:
- uma linha `services` apagada por soft delete em `plan_modules` (o insert bate no `unique`);
- um plano em que Serviços é add-on (`is_included = false`);
- um tenant com a linha de `services` em `is_active = false` ou com `expires_at` vencido;
- o termo "`documents` ativo", que não está definido.

**Correção:** usar o critério de `Tenant::activeModules()` e dizer, para cada caso, se a linha é inserida, reativada ou deixada como está. Junto com isso, explicar em duas frases o modelo `plan_modules` × `tenant_modules`, com remissão ao código e sem repetir as convenções (D-03).

**A4. A migration central se contradiz na ordem e na gravação.**
- **Ordem:** o passo (1) apaga as permissões, e só depois a checagem "sai sem fazer nada" roda. A checagem tem de vir primeiro.
- **Gravação:** a linha 131 sobrescreve `requires_modules` e a linha 259 acrescenta. Fica valendo **acrescentar sem repetir**, e as duas linhas passam a dizer o mesmo.

**A5. Faltam o período no meio do deploy e o efeito real do rollback.**
- **Deploy:** uma H3 curta dizendo que se usa modo de manutenção e a ordem `migrate` → `tenants:migrate`, sem roteiro de falha por tenant.
- **A conferir:** o estágio 8 acha que o modo de manutenção também segura os jobs da fila, mas não verificou. É preciso confirmar antes de escrever.
- **Rollback:** o `down()` também apaga os orçamentos reais criados depois do deploy. O design escreve esse efeito e o aceita como risco.

**A6. A seção Riscos está incompleta e sem formato fixo.**
- **Formato:** cada risco passa a ter efeito, gatilho e mitigação ou aceite.
- **Incluir:** a exposição dos preços de venda a quem não tem `services.services.view`; a exclusão de categoria em cascata (`services.service_category_id`, `onDelete cascade`) contra o `restrictOnDelete` do pivô; e A1, A2 e A5.
- **Fechar:** o risco "Desativar Serviços com Documentações ativo", porque hoje não existe no código nenhum caminho que desative um módulo.
- **Corrigir:** "o plano fica mais caro" (linha 30), que contradiz o `additional_price = 0`. A frase passa a ser "o tenant passa a ter o módulo Serviços, sem custo adicional".

**A7. O critério de verificação nunca passa.**
O `grep -rni "billable" ... tests` sempre encontra algo, porque o `ServicesUnificationTest` cita `billable` de propósito. A exceção das migrations também cita uma pasta que o comando não varre. As migrations novas, por sua vez, têm `billable` no nome.
- **Correção:** a meta da linha 35 deixa as migrations de fora, o grep exclui `tests/` e `database/migrations/`, e o teste confere a ausência das tabelas e permissões.

**A8. Os testes não cobrem os contratos centrais, e o comando deixa arquivos de fora.**
- **Casos novos:** `ServiceCatalogService::options()` e `resolveSelection()`; a prop `services` do `edit`; a conversão bloqueada sem efeito no banco (rollback); `ReceiptService::store` recusando uma linha `service`; `quote_service.amount` no `MoneyColumnsTest`; uma jornada para a meta de recibos já emitidos.
- **Comando:** incluir `ProposalCostItemServiceTest.php` e `UniqueKeysTest.php`.
- **Fixtures:** descrever como os testes chamam as migrations.

**A9. Faltam arquivos no plano, e há chamadas que quebram com o contrato novo.**
- **Item 19:** a chave de flash é `warning`, não um flash de erro (`TenantConvertQuoteToProposalController.php:28`, convenções).
- **Itens 17 e 18:** `formOptions()` e `->map->only([...])` dão erro em execução com o `options()` novo, que devolve arrays. O plano tem de dizer que essas chamadas saem.
- **Arquivos fora da lista:** `ReceiptService.php:44-46`, cujo ramo fica inalcançável; o PHPDoc de `ProposalCostItem.php`; o comentário de `ReceiptsTab.vue`; `docs/arquitetura/project_overview.md:71`; `BillableServiceForm.vue` (item 30). O estágio 7 também aponta classes que a seção Backend não cita.

**A10. O plano não tem pontos de checagem entre as camadas.**
O código fica quebrado do item 1 ao 34, e a suíte só volta a ficar verde no fim.
- **Correção:** agrupar em fases, cada uma com os testes que precisam passar ao fim dela: (1) migrations e models; (2) catálogo e Actions; (3) requests e controllers; (4) frontend; (5) remoções e varredura.

**A11. J4 está subespecificada e precisa ser uma decisão explícita.**
J4 é a única parte nova de verdade. Hoje faltam três coisas:
- **Validação na edição:** o `UpdateQuoteRequest` não diz como aceita os serviços que já estão no orçamento. A sugestão do estágio 9 é um hook `serviceRule()`, no modelo do `bankRule()` que já existe.
- **Seletor:** o `ServicePicker` não diz se o item indisponível some ou fica desabilitado depois de desmarcado, nem como o "Selecionar todos" trata esses itens.
- **Valor:** o valor congelado depende do que o frontend envia.

**Decisão do autor:** manter J4 com essas três definições, ou cortar J4. Se J4 for cortada, o serviço inativo some da edição, e salvar o orçamento o remove.

**A12. Os motivos de rejeição das Alternativas são circulares.**
Vários motivos repetem só "Rejeitada pelo autor", sem dizer qual custo pesou na decisão.
- **Correção:** cada motivo diz qual trade-off decidiu e aponta para a decisão correspondente (decisões 1 a 3 do Plano técnico, ou decisão 12 do brief).

**A13. A meta "a permissão certa" não dá para verificar.**
A meta da linha 40 diz "as rotas conferem a permissão certa" sem dizer qual.
- **Correção:** nomear a permissão de cada rota que muda, ou dizer de forma explícita que nenhuma rota muda de permissão. Na seção Permissões, "as de orçamento" vira a lista de nomes.

**A14. O documento depende de conhecimento de fora.**
O estágio 6 não consegue conferir três pontos:
- os códigos P-xx, D-xx e §15.8, que não têm link;
- o fluxo "Vincular à proposta", que não é explicado;
- o modelo de módulos, que não é explicado (resolvido em A3).

**Correção mínima (estágio 8, D-03):** um link para a constituição e as convenções no cabeçalho, sem repetir o conteúdo, e uma frase na Visão geral explicando o "Vincular à proposta" e de onde vem a escolha dos serviços. O estágio 8 rebaixa o M1 do estágio 6 para Minor. Ele fica neste item porque o M2 do estágio 6 continua Major.

### 🟢 Minor (agrupados)

- **M-a. Mensagem ao usuário.** Em "remova-o" (linhas 73 e 307), o pronome parece se referir ao orçamento. Proposta: "remova o serviço inativo ou excluído do orçamento antes de gerar a proposta".
- **M-b. Erros factuais e de referência.** O menu se chama "Serviços Cobráveis" (`TenantLayout.vue:245`), e o intervalo de linhas também está errado. Os itens 4 e 5 mandam trocar um `use` que não existe. O padrão de exceção citado no item 9 não tem mensagem padrão. O item 15 não muda nada e pode sair. As linhas citadas nos itens 33 e 34 estão incompletas.
- **M-c. Estrutura do documento.** O status no cabeçalho está desatualizado. "Quatro features", mas só três estão citadas. A posição da feature na sequência está errada. Duas listas de decisões usam a mesma numeração. Uma não-meta tem uma condição que o próprio documento já resolve. Os itens 22 e 22a repetem a mesma tarefa, e o estado `trashed()` da factory é redundante.
- **M-d. Diferença em relação ao brief.** Registrar que a 6.1 do brief previa `quote_items` e que o autor escolheu `quote_service`. A contagem de arquivos diverge do brief.
- **M-e. Altitude.** Há código no Plano técnico (linha 152) e pseudocódigo no item 3. O `Permission` do item 3 é ambíguo, porque não diz se é o model do tenant ou o do Spatie. O item 7 traz uma tipagem fora do escopo.
- **M-f. Regras espalhadas.** A regra de "disponível" está escrita em cinco lugares: fica só no `Service::isAvailable()` e no scope, e o resto cita esse ponto. Em `hasUnavailableServices()`, a palavra "carregado" é ambígua.
- **M-g. Termos sem definição.** `frontend-senior`, `egm-drift-report`, `tenants:sync-permissions`, `sharedTenant()`, os tipos de linha de `proposal_cost_items` e o "tipo de custo". Também falta `proposal_billable_service` na Visão geral. A dependência entre as migrations só é garantida pela ordem do deploy, e isso precisa estar escrito.
- **M-h. Escopo (YAGNI, estágio 8).** Ficam fora: busca no seletor, redirect das rotas antigas para um 404 tratado e uma permissão nova para preços. Os links antigos simplesmente passam a dar 404, e isso fica registrado.
- **M-i. Pontos soltos.** O design não diz que o bloqueio de J3 vale também para o Ganho da feature `proposta-no-funil` (qualquer chamador da Action). O catálogo começa vazio para quem só tinha Documentações. A migration de tenant usa um model (`Permission`) em vez de query builder, e isso é um afastamento de convenção que precisa ser registrado ou trocado. O `down()` da migration de tenant casa as listas por posição. As decisões de produto ficam fora do futuro `spec.md`. O J1 não diz que o PDF usa só o valor do pivô.

---

## Matriz de rastreabilidade

| Ação | Estágio 5 (zoom out) | Estágio 6 (compreensão) | Estágio 7 (crítica) | Estágio 8 (zoom out interm.) | Estágio 9 (prontidão) |
| --- | --- | --- | --- | --- | --- |
| A1 | #1 | — | #13 | #2 | — |
| A2 | #7 | — | #3 | #1 | — |
| A3 | #3 | M4 | #4 | — | #1 |
| A4 | #6 | — | — | — | #2, #20 |
| A5 | — | m9 | #1, #2 | #3, #4 | — |
| A6 | #2 | m7 | #5, #7 | — | #21 |
| A7 | — | M3 | — | — | #3 |
| A8 | — | — | #14 | — | #4, #18 |
| A9 | #9 | — | #11 | — | #7, #8, #9, #16 |
| A10 | — | — | — | — | #5 |
| A11 | #4 | — | #9 | #5 | #6, #11 |
| A12 | — | — | #6 | — | — |
| A13 | — | m6 | #8 | — | — |
| A14 | — | M1, M2 | — | #7 | — |
| M-a | — | — | — | — | #10 |
| M-b | — | m5 | #25 | — | #12, #13, #14, #15, #17 |
| M-c | #10 | m4, m10 | #16, #17, #20, #21, #22 | — | #25 |
| M-d | — | — | #19, #23 | — | — |
| M-e | #10 | — | #24 | — | #19 |
| M-f | #5 | — | — | — | #23 |
| M-g | — | m1, m2, m3, m8 | — | — | #22 |
| M-h | — | — | #12, #18 | #6 | — |
| M-i | #8 | m11 | #10, #15 | — | #24 |

## Próximos passos

1. **Duas decisões suas:** A1 (o Analista e o catálogo) e A11 (manter J4 completa ou cortá-la).
2. **Aplicar as correções** com o `egm-resolve`, no contexto principal: A2 a A10 e A12 a A14, com a correção mínima de cada uma, mais os grupos Minor que você aceitar.
3. **Rodar o `egm-review-loop`** sobre as seções alteradas, com no máximo uma nova auditoria por estágio.
4. **Fechar a revisão:** sem Major aberto, gerar `spec.md`, `plan.md` e `tasks.md` (§15.4) e fazer o commit `specs/001-servicos-unificados: Aprovada`.
