# Revisão Zoom Out (simplicidade e escopo), rodada 3

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md`, linhas 1 a 1616.
**Modo:** REVIEW.
**O que foi lido:** a persona `zoom_out.md`, o `zoom-out-standard.md` e todo o contexto indicado: constituição, convenções (§0 a §9), violações conhecidas, `overview.md` do CRM, brief da integração (§6), `concepts_brief.md` da feature e os relatórios consolidados r1 e r2. Também foram lidos o `r2-intermediate_zoom_out_report.md` e o `r2-goldfish_review_report.md`, para não reabrir o que o autor já decidiu.

**Busca de reuso no código:** `app/Services/CatalogService.php`, `app/Services/StageService.php`, `app/Services/ContactService.php`, `app/Services/ApplicantService.php`, `app/Models/Contact.php`, `app/Support/MoneyHelper.php`, `app/Http/Controllers/TenantClientController.php` e `resources/js/pages/tenant/crm/components/DealFormModal.vue`.

**O que não foi reaberto:** R1 a R4, P7, P12, P13 e as Alternativas P e Q. Também ficam fora as escolhas da r2: A14 (b), com os itens embutidos no `store`; A5 (a), com `is_active`; e A6, com `deleteIfOrphaned` e a recusa no cadastro rápido. Onde um achado toca alguma dessas decisões, o próprio achado diz isso.

**Pré-requisito, contexto suficiente:** passa. O objetivo (backend e contrato para a 003 e para a `proposta-no-funil`) e o motivo estão claros na Visão geral e em "O problema".

**Veredito:** aprovado com ressalvas. São 0 🔴 Blockers, 1 🟡 Major e 6 🟢 Nits.

---

## 🟡 Major

### M1. O ciclo de vida dos catálogos inventa um terceiro padrão em vez de seguir o `CatalogService`
- **Linhas:** 305, 313–323, 536–553, 754, 1154, 1175–1193 (itens 26 e 27), 1295–1307 (item 34), 652–665 (rotas `toggle-active` e `destroy`) e J8 (212–220).
- **Problema:**
  - O projeto já tem um padrão para catálogos que outros registros referenciam. É o `app/Services/CatalogService.php`, a base dos catálogos de Documentações (bancos, cartórios, tipos, etapas e serviços). Ele funciona assim:
    - exclui por soft delete;
    - tem `restore`;
    - mostra a contagem "Em uso" (`usageRelations`);
    - tem `options()`, que oferece só os itens não excluídos e mantém o valor já gravado no registro.
  - O brief desta feature citava esse service como precedente (`concepts_brief.md:100`). Mesmo assim, o design não o menciona em nenhum lugar. Para funis, etapas e motivos, ele cria um ciclo próprio:
    - sem soft delete;
    - exclusão física só sem uso, com a contagem passando por `withTrashed()` nas oportunidades;
    - `is_active` com toggle;
    - as recusas "tem oportunidades: desative-o em vez de excluir".
- **Por que importa (simplicidade e consistência):**
  - Com soft delete, "desativar" e "excluir" viram uma só operação. A etapa ou o motivo excluído já sai do quadro e das opções pelo escopo padrão, e as oportunidades continuam apontando para ele. As FKs `restrict` nunca disparam, porque nada é apagado de verdade. Saem:
    - as três colunas `is_active`;
    - as três rotas e os três métodos `toggle*` com os seus testes;
    - as contagens com `withTrashed()` (linha 538 e itens 26, 27 e 34);
    - três das oito mensagens da `CrmCatalogRefusalException`;
    - a ordem de apagar as etapas antes do funil (linha 1180).
  - Sai também o risco "A semente recria o que o tenant apagou" (linha 754). A §3 das convenções manda contar os excluídos por soft delete justamente para não ressuscitar o que o tenant apagou. Com exclusão física, esse risco é inevitável.
  - As regras de verdade continuam iguais: funil padrão, último funil, última etapa ativa, etapa com oportunidade aberta e motivo de sistema.
- **Recomendação:** o autor escolhe uma de duas saídas.
  - **(a)** Adotar soft delete, no modelo do `CatalogService` (se der, estendendo-o), no lugar de `is_active` e exclusão física.
  - **(b)** Manter o desenho atual e registrar uma "Alternativa W: soft delete e restauração, como o `CatalogService`", com o motivo da rejeição. Hoje a escolha não fica registrada em nenhum lugar, e a "Regra número um" das convenções ("nunca invente uma abordagem nova") fica sem resposta.

---

## 🟢 Nits

### N1. A coluna `crm_pipelines.code` e o ramo "outro funil já é o padrão" existem só para o cenário de rollback
- **Linhas:** 314, 370, 990 e 1090.
- **Problema:**
  - A `seed_crm_defaults` roda logo depois da migration que cria `crm_pipelines`, na mesma leva. Então a tabela está sempre vazia na primeira execução.
  - O `code` do funil, o ramo `is_default = false` e o teste de setup elaborado (apagar o funil `default`, marcar outro como padrão, `require` + `->up()`) cobrem só a reexecução depois de um rollback parcial. O próprio texto admite isso na linha 1090.
  - A r2 já tinha apontado isso (N1). Os nits foram aceitos em bloco, mas o trecho continua no documento.
- **Recomendação:** criar o "Funil padrão" só quando `crm_pipelines` estiver vazia. Isso dispensa a coluna, o ramo e o teste. Os motivos continuam com `code`, porque o `code` deles tem uso de verdade (`handleBySystem`).

### N2. O `reorderStages` diz seguir o `StageService::moveTo`, mas tem outro formato
- **Linhas:** 549, 658, 1187 e 1473.
- **Problema:**
  - O `StageService::moveTo(string $id, string $targetId, Tenant)` recebe uma etapa e a posição de destino, que é o formato de arrastar e soltar.
  - O `reorderStages` do design recebe a lista completa de IDs. Por isso, precisa de uma validação a mais ("exatamente as etapas do funil", com caso de teste para lista incompleta) e de um request com array.
- **Recomendação:** copiar também o formato do `moveTo` (`reorderStage(int $stageId, int $targetStageId, …)`). Assim saem a validação da lista e a regra de array do `ReorderCrmStagesRequest`. Outra saída é tirar o "como o `StageService::moveTo`" do texto, para não sugerir um reuso que não existe.

### N3. O `toggle-active` sem corpo inverte o estado, enquanto o padrão do projeto recebe o estado desejado
- **Linhas:** 480, 483, 656, 660, 664, 1182, 1186, 1192 e 1480.
- **Problema:**
  - O padrão existente é `TenantClientController::toggleActive` → `ClientService::setActive(…, bool $active)`, com `$request->boolean('active')`. É idempotente, e `setActive` é um dos nomes listados na §5.1.
  - No design, as rotas "não recebem corpo" e o service inverte o estado. Um clique duplo ou um reenvio desfaz a mudança. Os nomes `togglePipelineActive` e `toggleStageActive` também fogem do padrão.
- **Recomendação:** seguir o espelho, com `setActive(int $id, bool $active, Tenant)` e `active` no corpo. Se o M1(a) for adotado, este nit deixa de existir.

### N4. A ability `reopen` é idêntica à `update`
- **Linhas:** 439, 517, 644 e 1255.
- **Problema:** as duas abilities têm a mesma regra (o dono, ou quem tem `crm.all_deals.edit`). Uma ability sem regra própria é uma abstração sem uso.
- **Recomendação:** a rota `reopen` usa `update`, e o `reopen` sai da policy e da matriz. O `addActivity`, igual ao `view`, pode ficar, porque o nome documenta a regra "incluir atividade exige só ver" (linha 445). Mas também poderia ser trocado por `view`.

### N5. Regras ainda repetidas em vários pontos, com risco de divergirem no `plan.md`
- **Ordem das checagens:** linhas 428, 452, 463, 467, 470, 1220 e 1241.
- **"A policy não olha o status nem a trava":** linhas 429, 449, 1251 e 1318.
- **"Não há `unlock`":** linhas 306, 476 e 1219.
- **Chaves de erro de validação:** linhas 491, 1016, 1202 e 1216.
- **Recomendação:** cada regra fica num só lugar (a matriz, "Onde cada regra fica" ou o item 9), e os demais pontos citam a seção. A r2 já apontou isso (N4). Desde então o documento cresceu de 1443 para 1616 linhas, e parte do crescimento veio dessas repetições.

### N6. O contrato HTTP é declarado não definitivo, mas é fixado por testes
- **Linhas:** 631, 752, 1549–1577 (itens 49 e 50) e 878.
- **Contexto:** a R1, decisão do autor de entregar as rotas de escrita na 002, não é reaberta.
- **Problema:**
  - O design diz, duas vezes, que a 003 pode mudar o formato das respostas "sem que isso conte como quebra de contrato".
  - Mesmo assim, o `CrmHttpTest` fixa redirect e flash por rota, e o `CrmRoutesTest` fixa a tabela inteira, nome a nome.
  - A Alternativa Q rejeita as rotas de leitura justamente porque o contrato é testado pelo service.
- **Recomendação:** manter no `CrmHttpTest` só o que vale como regra:
  - a ligação entre a policy e o `catch` das exceções de domínio;
  - o JSON do `contacts.store`.

  Também convém dizer no item 50 que os asserts de formato de resposta podem mudar na 003. Assim, o custo da R1 não cresce com testes que vão mudar.

---

## Pontos conferidos sem achado
- **Reuso correto:**
  - `DocumentMaskHelper::mask()`;
  - `ContactService::getContactByCpfCnpj`;
  - a cópia `cell_phone ?? phone` (`ApplicantService.php:56-63`);
  - `Contact::deleteIfOrphaned()` e `hasRemainingRoles()` (`Contact.php:76-131`), que já cobrem todos os papéis com `contact_id`;
  - `Service::isAvailable()`;
  - `Tenant::hasModule()`;
  - o limitador no modelo do `documents-lookup`.
- **`MoneyHelper::lineGross`:** é extensão de um helper que já existe (`app/Support/MoneyHelper.php`), e não um utilitário novo. O detalhe do parse fica no item 24, que é o lugar certo.
- **`items` embutidos no `store`:** são YAGNI, porque o `DealFormModal.vue` cria a oportunidade sem itens. Mas o autor escolheu manter na r2 (A14 b), com fonte única em `itemRules()`. Não é reaberto.
- **Pontos de extensão (`hasQuote`, `isDeletable`, `not_deletable`, `lock`):** são custo aceito da R3, já registrado em Riscos.
- **Métricas que contam as oportunidades excluídas só nas métricas de fechamento:** é regra de negócio com motivo (evitar que excluir uma perda melhore a conversão), e não mecanismo especulativo.
