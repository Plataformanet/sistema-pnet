# Relatório Goldfish: Zoom Out intermediário (Etapa 8, rodada 2)

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md` (linhas 1–1443)

**Base:** os relatórios das Etapas 5 (`zoom_out_report.md`) e 6 (`comprehension_report.md`). Os achados da Etapa 5 não estão repetidos aqui.

## Status dos revisores

| Revisor | Status |
| --- | --- |
| `egm-zoom-out` (instância A) | completed |
| `egm-zoom-out` (instância B) | completed |

**Veredito das duas instâncias:** aprovado com ressalvas.

**Contagem consolidada:** 0 🔴 Blocker, 2 🟡 Major, 11 🟢 Nit.

---

## Achados priorizados (Blockers -> Major -> Nits)

### 1. O `StoreCrmPipelineRequest` não valida as etapas que o service exige, e a `probability` opcional bate numa coluna NOT NULL. Severidade: 🟡 Major
* **Lente do revisor:** `egm-zoom-out` (A; B toca a parte da `probability`)
* **Escopo afetado:** linhas 279, 492, 1090, 1343, 1345 e 1346
* **Descrição da discrepância:**
  * A linha 492 e o item 22 (l. 1090) dizem que criar um funil exige ao menos uma etapa, vinda de `$data['stages']`.
  * O `StoreCrmPipelineRequest` (l. 1343) valida só `name`. Como o controller usa `$request->validated()` (convenções §6), as etapas nunca chegam ao service. Na prática, `tenant.crm.pipelines.store` recusaria sempre ou criaria um funil vazio.
  * O N3 da compreensão é a mesma lacuna: a `probability` é opcional no request, e a coluna (l. 279) não tem padrão. A lacuna atinge também as etapas criadas junto com o funil.
  * Os testes do item 30 chamam o service direto, então nenhum deles pega o problema.
* **Justificativa e recomendação:** correção mínima, sem regra nova.
  * No `StoreCrmPipelineRequest`, acrescentar:
    * `stages`, como array obrigatório com `min:1`;
    * `stages.*.name`, `stages.*.color` e `stages.*.probability`, com as mesmas regras do `StoreCrmStageRequest`.
  * Para a `probability`, as duas instâncias divergem:
    * A recomenda torná-la obrigatória nos requests, porque a semente e o mock já trazem a probabilidade de todas as etapas;
    * B recomenda o padrão 0 na coluna (l. 279), sem regra no service.

    Qualquer uma resolve, mas o autor precisa escolher uma só.
  * Acrescentar ao item 43 um caso de `formRequest()` para funil sem etapas.

### 2. A criação com `items.*` embutidos é um segundo caminho para criar item, e a tela não o usa. Severidade: 🟡 Major
* **Lente do revisor:** `egm-zoom-out` (B)
* **Escopo afetado:** linhas 128–133 (J1), 442, 949–950, 1109–1112, 1322–1333, 1339 e 1401
* **Descrição da discrepância:**
  * O mock cria a oportunidade sempre com `items: []` (`Kanban.vue:129`, `List.vue:100`). Os itens entram só pelo drawer, um a um (`DealDetailDrawer.vue:119-136`).
  * Mesmo assim, o design aceita `items` no `StoreCrmDealRequest` e no `CrmDealService::store`. Ficam dois caminhos para o mesmo item:
    * o `store` da oportunidade, com chaves de erro `items.*.item_type`, `items.*.product_id` e assim por diante;
    * o `storeItem`, com chaves simples.
  * As mensagens das linhas 442 e 949–950 listam só as chaves `items.*`. Para o `storeItem`, quem implementar tem de deduzir as chaves.
  * O documento não diz como os três requests compartilham as regras de item, então o caminho natural é copiá-las três vezes. Os três requests são `StoreCrmDealRequest`, `StoreCrmDealItemRequest` e `UpdateCrmDealItemRequest`; as regras são as 7 regras de item e o `after()` do desconto.
  * Nenhum consumidor, nem a 003 nem a `proposta-no-funil`, precisa criar a oportunidade já com os itens (P14). Isso faz do caminho embutido um caso de YAGNI.
* **Justificativa e recomendação:**
  * Tirar `items` do `StoreCrmDealRequest` e do `store`.
  * A J1 passa a ser `store` seguido de `storeItem`.
  * As chaves de erro ficam simples.
  * Ajustar as linhas 442, 949–950, 1110–1112 e 1333.
  * Se o autor mantiver os itens embutidos, deve declarar uma fonte única para as regras de item (um método estático, por exemplo) e listar as chaves de erro dos dois caminhos.

### 3. O `lock` (N4 da compreensão) se resolve com uma frase, sem código novo. Severidade: 🟢 Nit
* **Lente do revisor:** `egm-zoom-out` (A e B)
* **Escopo afetado:** linhas 429 e 1126 (o único chamador está na l. 510)
* **Descrição da discrepância:** o único chamador, a `proposta-no-funil`, trava só uma oportunidade `won`. Por isso, uma guarda de status ou um teste por status seria regra especulativa, sem consumidor.
* **Justificativa e recomendação:** no item 24, acrescentar uma frase ao PHPDoc: "`lock` não confere o status; quem chama decide (hoje, só a `proposta-no-funil`, numa `won`)." Não acrescentar código nem teste.

### 4. O N6 e o N7 da compreensão se resolvem cortando referências, não glosando cada uma. Severidade: 🟢 Nit
* **Lente do revisor:** `egm-zoom-out` (A e B)
* **Escopo afetado:** linhas 6–8, 54, 105, 265–268, 750, 786, 865, 1261 e 1416
* **Descrição da discrepância:**
  * Os IDs da revisão r1 (A1, A2, A14, A16, nas l. 265–268) apontam para relatórios transitórios. O `plan.md` derivado vai herdá-los sem que o leitor possa resolvê-los.
  * A legenda `Pn`/`P-nn` aparece duas vezes, nas linhas 8 e 865.
  * Glosar cerca de 15 IDs, um a um, incharia o texto.
* **Justificativa e recomendação:**
  * Tirar os IDs da r1. A data na linha 262 já dá a rastreabilidade.
  * Estender a legenda da linha 8 numa linha só, cobrindo:
    * "`An`/`Bn`/`Mn`/`mn` = achados dos briefs";
    * "`D-nn` = constituição";
    * "`RN-CAD-01` = regra de Cadastros (documento só com dígitos)".
  * Apagar a legenda repetida na linha 865.

### 5. Juntar "mover de etapa" e "trocar de funil" é uma saída mais simples para o #3 da Etapa 5 e o M1 da compreensão. Severidade: 🟢 Nit
* **Lente do revisor:** `egm-zoom-out` (A)
* **Escopo afetado:** linhas 391, 407, 584, 616, 629, 1115, 1116, 1174 e 1336
* **Descrição da discrepância:** hoje há duas operações, cada uma com rota, request, método e teste. A ambiguidade do `crm_stage_id` no `ChangeCrmDealPipelineRequest` nasce dessa separação.
* **Justificativa e recomendação:** é uma opção para o autor, porque mexe na P7.
  * Manter só `moveToStage(stageId)`. Ele aceita qualquer etapa e deduz o funil a partir dela. Quando o funil muda, grava `pipeline_changed` e `stage_changed`.
  * Isso elimina:
    * a rota `tenant.crm.deals.pipeline`;
    * o `ChangeCrmDealPipelineRequest`;
    * o método `changePipeline`;
    * o erro "etapa de outro funil".
  * Se a P7 ficar como está, vale a correção da Etapa 5: apagar o campo.

### 6. O índice `won_at` contradiz a premissa de volume e provavelmente não será usado. Severidade: 🟢 Nit
* **Lente do revisor:** `egm-zoom-out` (A)
* **Escopo afetado:** linhas 297, 718, 857 e 895
* **Descrição da discrepância:**
  * A linha 297 justifica o índice "para as métricas", mas a linha 718 diz que as métricas não têm índice próprio.
  * As métricas filtram por funil e por status (l. 473). Com esse filtro, o MySQL tende a usar o índice (`crm_pipeline_id`, `status`).
  * A conversão também usa `lost_at`, que não tem índice.
* **Justificativa e recomendação:** tirar o índice `won_at` das linhas 297, 857 e 895 e manter o gatilho de revisão da linha 718.

### 7. A regra de `name` no `UpdateCrmDealItemRequest` não pode ser aplicada. Severidade: 🟢 Nit
* **Lente do revisor:** `egm-zoom-out` (A)
* **Escopo afetado:** linhas 1326 e 1340
* **Descrição da discrepância:** a regra "`name` obrigatório no item livre e ignorado nos de catálogo" depende de `item_type`, que o request de atualização não recebe.
* **Justificativa e recomendação:** no update, `name` fica opcional, com até 150 caracteres. O service ignora o campo num item de catálogo e o recusa vazio num item livre.

### 8. O `metrics` recebe um model, e os métodos irmãos recebem IDs. Severidade: 🟢 Nit
* **Lente do revisor:** `egm-zoom-out` (B)
* **Escopo afetado:** linha 1232, contra as linhas 1229–1231
* **Descrição da discrepância:**
  * `metrics(User, CrmPipeline $pipeline, Tenant)` recebe um model, enquanto `board`, `list` e `detail` recebem IDs, como pede a §5.1.
  * Para a 003, que pode chamar o `metrics` sozinho, o contrato fica desigual.
  * Um model carregado fora do `run` é um risco de contexto (P-01).
* **Justificativa e recomendação:** usar `metrics(User, int $pipelineId, Tenant)`. A alternativa é declarar o `metrics` como interno do `board` e do `list` e tirá-lo do contrato da 003.

### 9. A lista de testes afetados pela mudança no `applyRoleDefaults()` pode ser fechada agora. Severidade: 🟢 Nit
* **Lente do revisor:** `egm-zoom-out` (B)
* **Escopo afetado:** linha 1060 (item 19)
* **Descrição da discrepância:**
  * "Buscar em `tests/` os outros usos" deixa em aberto o tamanho da reescrita de testes. O item 18 já precisou de aprovação explícita pela §11.
  * Além dos dois arquivos já tratados, `RolesEnum::MANAGER|SELLER|ANALYST` aparece em:
    * `ProposalPolicyTest.php`;
    * `ProposalServiceTest.php`;
    * `RedirectProposalRestrictedUsersTest.php`;
    * `ReportZipBuilderTest.php`;
    * `ServicesUnificationTest.php`.
* **Justificativa e recomendação:** listar esses arquivos no item 19, dizendo para cada um se muda ou não.

### 10. O comando da §8 está copiado literalmente. Severidade: 🟢 Nit
* **Lente do revisor:** `egm-zoom-out` (B)
* **Escopo afetado:** linhas 1406–1410
* **Descrição da discrepância:** a linha é a mesma de `docs/convencoes_de_desenvolvimento.md:375`. Isso vai contra o espírito da D-03: se a §8 mudar, a cópia diverge.
* **Justificativa e recomendação:** trocar o bloco `bash` por "rodar o comando de rotas sem permissão da §8; não pode listar nenhuma `tenant.crm.*`", como já faz a linha 1437.

### 11. O PHPDoc que comenta outra migration é ruído. Severidade: 🟢 Nit
* **Lente do revisor:** `egm-zoom-out` (A)
* **Escopo afetado:** linha 1021 (item 15)
* **Descrição da discrepância:** registrar, na migration nova, que o comentário da `2026_10_28_100002` está desatualizado põe a informação onde ninguém vai procurá-la. Também não corrige nada, porque a P-06 impede editar a migration antiga.
* **Justificativa e recomendação:** retirar a frase. Basta não repetir os IDs antigos no código novo.

### 12. A altitude cai e há duplicação em pontos que a Etapa 5 não cobriu. Severidade: 🟢 Nit
* **Lente do revisor:** `egm-zoom-out` (A); estende os #10 e #15 da Etapa 5
* **Escopo afetado:**
  * referências `arquivo:linha` no Plano técnico: linhas 280, 496, 520, 527–528, 537, 542 e 544;
  * listas de controllers e de Form Requests: linhas 614–639, repetidas nos itens 39 e 40 (l. 1319 e 1360).
* **Descrição da discrepância:** o Plano técnico traz números de linha de código e uma lista dos 4 pontos que enviam e-mail. As listas de controllers e de requests aparecem duas vezes.
* **Justificativa e recomendação:**
  * No Plano técnico, manter a regra e citar o precedente pelo nome (ex.: "como o `StageService::moveTo`"). Os números de linha vão para os itens do Plano de implementação.
  * Para o e-mail, basta: "Documentações envia e-mail ao contato; ver item 35".
  * Na seção "Rotas e permissões", trocar as listas por "itens 39 e 40".

### 13. Algumas correções da compreensão devem caber numa frase, sem seção nova. Severidade: 🟢 Nit
* **Lente do revisor:** `egm-zoom-out` (A e B)
* **Escopo afetado:** linhas 55 e 142
* **Descrição da discrepância:** corrigir os achados da Etapa 6 com texto novo agravaria a duplicação (#10 da Etapa 5).
* **Justificativa e recomendação:**
  * **N1 (l. 142):** trocar "Só atividades são aceitas" por "Só atividades, transferência e as transições do sistema são aceitas", ou por "as demais ações seguem a matriz", sem enumerar as ações de novo.
  * **N5 (l. 55):** acrescentar "e Analista".
  * **M1:** ver o achado 5 ou o #3 da Etapa 5.
  * **N3:** ver o achado 1.
  * **N4:** ver o achado 3.

---

## Orientação para as Etapas 6 e 7

* **Escopo:** nenhuma correção da Etapa 6 exige seção nova nem amplia o escopo, desde que seja feita cortando texto (achados 4 e 13).
* **O que a Etapa 7 (crítico) não deve reabrir:** decisões já tomadas, que são R1–R4, P7, P12, P13 e as Alternativas P e Q.
* **Riscos aceitos que devem ficar como risco (l. 707–718):**
  * reconferir a posse dentro da transação (l. 712), o que violaria a separação policy/service da l. 467;
  * concorrência otimista nos campos comuns (l. 711);
  * mais variantes de soft delete nas métricas (l. 485);
  * o ramo "outro funil já padrão" da semente, que o #6 da Etapa 5 já manda encolher.

  Se a Etapa 7 levantar esses pontos, a resposta coerente com a P18 e com a premissa de volume é registrar o risco, não acrescentar mecanismo.

## Pontos conferidos sem achado

* **Gancho do provisionamento (l. 675 e 1029):** é necessário. O `SeedTenantDatabaseJob` cria os cargos depois do `MigrateDatabase` (`app/Jobs/SeedTenantDatabaseJob.php:22,56-57`).
* **Limiter `crm-lookup`:** é aceitável. É uma linha e segue o padrão do `documents-lookup` (`AppServiceProvider.php:39`).
* **Factories:** `ProductFactory` e `ProductCategoryFactory` não existem, então o item 12a está certo em criá-las.
* **`Tenant::hasModule(array)`:** devolve um mapa slug → bool, como a l. 1120 descreve (`app/Models/Tenant.php:84-95`).
* **Busca de contato copiada:** se justifica. O `AccountService::searchContact` está preso ao `Request`, limita a 15 resultados e não roda em `$tenant->run` (`app/Services/AccountService.php:731-760`).
