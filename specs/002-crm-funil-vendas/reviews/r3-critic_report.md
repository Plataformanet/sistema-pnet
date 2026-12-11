# Relatório da Etapa 7: crítica (rodada 3)

**Alvo:** `specs/002-crm-funil-vendas/design.md`, linhas 1 a 931 (FeatureRange).

**Revisores:**

| Revisor | Padrão | Status | 🔴 | 🟡 | 🟢 |
| --- | --- | --- | --- | --- | --- |
| `egm-design` | `feature-spec-standard` | completed | 1 | 3 | 4 |
| `egm-structural` | `feature-spec-standard` | completed | 0 | 1 | 9 |
| `egm-style` | — | completed | 1 | 5 | 14 |

**Contexto dado aos revisores:** constituição, convenções, violações conhecidas, `docs/modulos/crm/overview.md`, brief da integração, `concepts_brief.md` da feature e os relatórios consolidados r1 e r2.

**Achados repetidos entre revisores:**
- `egm-design-3-B1` e `egm-style-3-B1` tratam da mesma falha de privacidade: máscara mais busca exata.
- `egm-structural-3-M1` e `egm-style-3-M1` tratam da mesma colisão R/r.
- `egm-structural-3-N9` e `egm-style-3-M2` tratam da mesma contagem de métricas.

---

## `egm-design` (arquitetura e design)

**O que o revisor leu:** a persona, o padrão, o alvo, o `concepts_brief.md` e o `r2-consolidated_review_report.md`. No código, conferiu `DocumentMaskHelper.php`, `Contact.php`, `ContactService.php`, `ClientService.php`, `ApplicantService.php`, `SellerService.php`, `Tenancy.php`, `TenantRun.php`, `AppServiceProvider.php` e `compose.yaml`.

**Veredito:** não aprovar.

### 🔴 egm-design-3-B1. A máscara e a busca por documento exato, juntas, ainda permitem descobrir o CPF/CNPJ inteiro
- **Linhas:** 96, 301, 592, 597, 753, 914 e 920.
- **Problema:** o documento afirma que "a máscara não permite reconstruir o documento" (597 e 914) e que a enumeração exige "10^9 combinações por prefixo" (753). As duas coisas são falsas.
  - O `DocumentMaskHelper::mask()` (`app/Support/DocumentMaskHelper.php:17-18`) mostra os dígitos 4 a 9 do CPF e os dígitos 3 a 8 do CNPJ.
  - A busca por nome (3 caracteres bastam) devolve até 20 contatos, cada um com o `document_masked`.
  - **CPF:** faltam os 3 primeiros dígitos e os 2 verificadores. Os verificadores saem por cálculo, então sobram 1.000 candidatos. A busca exata confirma o certo, porque devolve o nome.
  - **CNPJ de matriz** (filial `0001`): são cerca de 100 candidatos.
  - Com 30 buscas por minuto, um CPF sai em até cerca de 33 minutos, e um CNPJ de matriz em cerca de 3. O `storeQuick` também confirma o documento (10 por minuto).
- **Por que é Blocker:** a meta da linha 96 ("sem expor o CPF/CNPJ completo") e a premissa de segurança (920) não valem. O risco da linha 753 foi aceito com uma conta errada. É o mesmo objetivo do B3 da r2. A opção (a) fechou o vazamento por trechos de dígitos, mas não o vazamento por máscara mais busca exata.
- **Recomendação:**
  - A busca por nome não devolve nenhum dígito do documento, só o tipo PF/PJ. É a opção (b) da r2, somada à (a).
  - O `document_masked` só aparece quando a pessoa digitou o documento completo.
  - Corrigir a conta da linha 753 e as frases das linhas 597, 914 e 920.
  - Registrar a variante "máscara + busca exata" como alternativa rejeitada.

### 🟡 egm-design-3-M1. Uma oportunidade pode ficar aberta numa etapa ou num funil inativo e sumir do quadro
- **Linhas:** 74, 155, 164, 218, 454, 471, 542, 547 e 606–609.
- **Problema:** a regra da decisão 5 do brief ("se a etapa foi excluída, vai para a primeira etapa") saiu com a P11 e não voltou com o `is_active`. Há três caminhos para esse estado:
  1. **Reabrir.** A oportunidade volta a `open` na mesma etapa (155 e 164), e as fechadas continuam em etapas desativadas (218). Reabrir uma delas cria uma aberta numa etapa inativa. O mesmo vale para um funil inativo.
  2. **Desativar um funil.** A linha 547 proíbe desativar uma etapa com abertas, mas a 542 (e o plano, linha 1182) só recusa desativar o funil padrão. As abertas somem do `board`, mas continuam nas métricas e na lista.
  3. **Concorrência.** O `moveToStage` lê a etapa de destino sem bloqueio, e o `toggleStageActive` conta as abertas sem bloquear as oportunidades.
- **Impacto:** a oportunidade aberta fica invisível no quadro, mas é contada em `active_deals_count` e `total_open_value`. A regra da linha 547 deixa de ser uma invariante.
- **Recomendação:**
  - Ao reabrir numa etapa inativa, levar a oportunidade à primeira etapa ativa, gravando `stage_changed`. Num funil inativo, recusar ou levar ao funil padrão. Pôr a regra na matriz.
  - Proibir desativar um funil com oportunidade aberta.
  - Ler a etapa de destino com `sharedLock()` ou `lockForUpdate()` no `moveToStage`, no `changePipeline` e no `store`. O `toggleStageActive` bloqueia a etapa antes de contar.
  - Acrescentar um caso à J2 ou à J8.

### 🟡 egm-design-3-M2. O contrato com a 003 não traz o nome da etapa nem o do funil das oportunidades
- **Linhas:** 74, 218, 606–614 e 620.
- **Problema:** as oportunidades trazem só `crm_stage_id` e `crm_pipeline_id`, mas `stages` traz só as etapas ativas do funil escolhido ou do padrão, e `pipelines` só os funis ativos. Sem `pipeline_id`, a `list` traz oportunidades de todos os funis, mas só as etapas do padrão (609).
- **Impacto:** a J8 (218) e a meta da linha 74 prometem que as fechadas continuam com o nome da etapa, e o contrato não entrega esse dado.
- **Recomendação:** acrescentar `stage_name` e `pipeline_name` a cada oportunidade da `list` e do `detail` (e talvez do `board`), lidos sem o filtro de `is_active`. O teste da J8 confere o nome de uma etapa inativa.

### 🟡 egm-design-3-M3. O ciclo de vida do contato tem um beco sem saída criado pelo próprio CRM, e a limpeza não é atômica
- **Linhas:** 271, 299, 477, 574, 586 e 921. No plano, as linhas 1204 e 1205 confirmam o comportamento.
- **Problemas:**
  1. **Beco sem saída.** Excluir a oportunidade faz soft delete do contato criado pelo cadastro rápido (586). Abrir nova oportunidade para a mesma pessoa:
     - o `storeQuick` recusa com "Peça ao responsável pelos Cadastros para restaurá-lo" (574);
     - "quem excluiu foi o módulo Cadastros" é falso nesse caso;
     - o Cadastros não lista o contato sem papel, então não tem como restaurá-lo. O único caminho é criar um Cliente com o documento, o que dá ao contato um papel.
     - O resto do projeto restaura ao criar (`ContactService.php:16-19`, `ApplicantService.php:39` e `SellerService.php:31`), e o índice único de `cpf_cnpj` inclui os excluídos (`ContactService.php:94-96`).
  2. **Limpeza fora da transação.** Os precedentes (`ClientService.php:63`, `EmployeeService.php:71` e `SupplierService.php:69`) chamam o `deleteIfOrphaned()` dentro da transação. A P-03 trata de arquivo, e-mail e job, não de escrita no banco. Fora da transação, a limpeza não é atômica e abre uma corrida com outra transação que esteja criando uma oportunidade para o contato.
  3. **Troca de contato.** O `update` troca o `contact_id` (plano, 1204), e o contato anterior fica órfão para sempre.
- **Recomendação:**
  - Decidir de novo o contato excluído: restaurar quando ele não tem papel nem financeiro, ou aceitar o beco sem saída como risco, com a saída real descrita.
  - Chamar o `deleteIfOrphaned()` dentro da transação.
  - Chamar o `deleteIfOrphaned()` também no contato anterior, quando o `update` troca o contato.

### 🟢 egm-design-3-N1. O contrato com a integração não diz quem autoriza a chamada direta das Actions
- **Linhas:** 516 e 555–567.
- **Recomendação:** declarar na tabela do contrato que a autorização é de quem chama.

### 🟢 egm-design-3-N2. Alternativas M e L: faltou avaliar garantias no banco
- **Linhas:** 332, 849 e 855.
- **Problema:** o MySQL 8.4 (`compose.yaml:30`) aplica `CHECK`. Três garantias ficaram só no código, sem alternativa registrada:
  - FK composta (`crm_stage_id`, `crm_pipeline_id`);
  - `CHECK` entre `status` e `won_at`/`lost_at`;
  - `CHECK` entre `item_type` e `product_id`/`service_id`, que o brief sugeria (linhas 195 e 356).
- **Recomendação:** registrar as opções e o motivo da rejeição (por exemplo, a falta de precedente).

### 🟢 egm-design-3-N3. O `lock` não diz o que acontece numa oportunidade já travada
- **Linha:** 476.
- **Recomendação:** declarar o comportamento e testá-lo.

### 🟢 egm-design-3-N4. O dono implícito no `store` não passa pela regra do dono válido
- **Linhas:** 433 e 486.
- **Problema:** um cargo com `crm.deals.create` e sem `crm.deals.edit` cria uma oportunidade de que é dono, mas depois não consegue editá-la.
- **Recomendação:** dizer se o `store` aplica o `eligibleCrmOwners()` ao próprio ator, ou se a combinação é aceita.

**Afirmações conferidas e confirmadas:** `Tenancy.php:43-45` e `TenantRun.php:21-30` (o `run` aninhado), `AppServiceProvider.php:39` (o `documents-lookup`), `ProposalDocumentService.php:66` (`getMorphClass()`) e `Contact.php:76-87` (`hasRemainingRoles()`).

---

## `egm-structural` (estrutura)

**Conformidade:** todas as seções exigidas estão presentes. Nenhum nível de título é pulado. Os blocos de código estão fechados, as tabelas são válidas, e as âncoras e os links resolvem. A seção "Afastamentos de convenção" tem o nome que a D-01 exige.

### 🟡 egm-structural-3-M1. As séries R1–R4 e r1/r2 se distinguem só pela caixa, e a legenda não define nenhuma das duas
- **Linhas:** 6, 8–15, 38, 66, 116, 242, 296–307 e 843–914.
- **Problema:**
  - A linha 6 chama de "revisões R1 a R4" as revisões do brief. A linha 15 chama de "revisões" as rodadas r1 e r2.
  - As duas séries aparecem juntas: "R1 a R4" e "revisões r1 e r2" (242); "(R4, r1)" (306).
  - A legenda (8–15) não traz `Rn`, "decisão n", `Jn`, "item n" nem `§xx`.
- **Por quê:** a r2 (A11) pediu que a legenda separasse séries com o mesmo prefixo.
- **Correção sugerida:** acrescentar à legenda `Rn` e `rn` (com link), ou renomear uma das séries; listar também "decisão n", `Jn` e "item n".

### 🟢 egm-structural-3-N1. O formato das entradas de "Riscos" ainda varia
- **Linhas:** 742–757.
- **Problema:** a linha 753 não tem *Impacto:* e traz *Risco aceito:* e *Mitigação:* juntos. O aceite aparece de quatro formas ("*Risco aceito.*", "*Risco aceito:* + texto", "*Risco aceito* (…)" e "*Mitigação:*"). A linha 757 tem um terceiro rótulo, "Premissa do autor".

### 🟢 egm-structural-3-N2. A legenda da matriz não cobre "—" e "idem"
- **Linhas:** 427–433 e 440.

### 🟢 egm-structural-3-N3. O diagrama de fluxo está desalinhado e é ambíguo
- **Linhas:** 248–269.
- **Problema:** há uma borda desalinhada (260), uma coluna vertical que cai sobre a caixa "Actions" (255), o `CrmDealQueryService` desenhado duas vezes (251 e 267) e um `│` sem destino (266). Não dá para saber se a leitura passa pelas Actions.

### 🟢 egm-structural-3-N4. "Riscos", "Deploy" e "Logs" são H3 dentro de "Plano técnico", e "Requisitos não-funcionais" (H2) retoma os mesmos temas
- **Linhas:** 725–757 e 916–930.
- **Correção sugerida:** promover "Riscos" a H2, ou levar os requisitos não-funcionais para dentro do Plano técnico.

### 🟢 egm-structural-3-N5. "O que pesa contra fazer assim" fica dentro de "O problema"
- **Linhas:** 64–68.
- **Problema:** o bloco lista custos da solução, e não o problema.

### 🟢 egm-structural-3-N6. As referências cruzadas não seguem um padrão
- **Linhas:** 201, 279, 458, 513–518, 631 e 744–757.
- **Problema:** só a linha 201 usa âncora. Outras citações truncam o título ("Contrato com a 003", "Cadastro rápido", "Visibilidade"). Alguns títulos levam IDs entre parênteses, o que gera âncoras frágeis.

### 🟢 egm-structural-3-N7. As alternativas citam a decisão de forma desigual
- **Linhas:** 771–914.
- **Problema:** "Rejeitada pelo autor", "Rejeitada no brainstorm" e "Rejeitada pelo autor na revisão r1/r2" convivem sem explicação. R, S, T e V citam a revisão sem link local. Os títulos usam a letra sozinha ("### A:"), e o texto cita "Alternativa A".

### 🟢 egm-structural-3-N8. As Jornadas misturam "Então:" com sub-lista e "Então" com vários resultados numa linha
- **Linhas:** 160–164, 170, 216–220 e 226–238.

### 🟢 egm-structural-3-N9. A contagem das métricas diverge, e o marcador de lista varia
- **Linhas:** 97 contra 129 (cinco campos contra quatro métricas); `*` nos metadados, nas Jornadas e nas Alternativas, contra `-` no resto.

**Fora do escopo:** a legenda `Pn`/`P-nn` repetida na linha 934 fica no plano.

---

## `egm-style` (escrita técnica)

**O que o revisor leu:** a persona, o alvo, o relatório consolidado da r2 e o `concepts_brief.md`. No código, conferiu `DocumentMaskHelper.php`, `config/app.php:68`, `Tenancy.php:43-45`, `TenantRun.php:21-27` e `ProposalDocumentService.php:66`.

### 🔴 egm-style-3-B1. A frase "a máscara não permite reconstruir o documento" é falsa para o fluxo descrito (CALIBRATE)
- **Linhas:** 597, 753, 914 e 920.
- **Problema:** é o mesmo cálculo do `egm-design-3-B1`. A máscara mostra os 6 dígitos do meio, e a busca exata confirma cada candidato: são cerca de 1.000 tentativas por CPF (cerca de 34 minutos) e cerca de 100 por CNPJ de matriz. "Nunca sai na busca" vale só para a literalidade da resposta, e "10^9 combinações por prefixo" descreve só a enumeração às cegas.
- **Reescrita sugerida (se o comportamento ficar):** dizer na linha 597 quantas tentativas sobram, trocar a mitigação da 753 por um risco aceito com o número, e retirar "não permite reconstruir" das linhas 914 e 920.
- **Justificativa:** é uma afirmação de segurança (P-08) que não bate com o código citado.

### 🟡 egm-style-3-M1. "R1" (revisão do brief) e "r1" (rodada de revisão) diferem só pela caixa
- **Linhas:** 6, 8–15, 38, 296–307, 885, 894, 900 e 914.
- **Reescrita sugerida:** acrescentar à legenda: "`R1` a `R4`, em maiúscula, são as revisões do `concepts_brief.md`" e "r1 e r2, em minúscula, são as rodadas de revisão deste documento, em `reviews/`".

### 🟡 egm-style-3-M2. "Quatro métricas" contra "cinco campos"
- **Linhas:** 97, 129 e 522.
- **Problema:** o brief fala em 4 métricas (`concepts_brief.md:224, 328`). O quinto campo, `closed_deals_count`, é o denominador.
- **Reescrita sugerida (129):** "Relatórios do CRM além dos cinco campos de 'Métricas' (P2, P19)." Outra opção, na linha 97: "quatro métricas e o denominador da conversão (`closed_deals_count`)".

### 🟡 egm-style-3-M3. "Não fica retido sem finalidade" diz mais do que um soft delete faz (CALIBRATE)
- **Linhas:** 586 e 921.
- **Problema:** com soft delete, a linha e os dados pessoais continuam no banco, e a regra vale para qualquer contato sem papel, não só para os do cadastro rápido.
- **Reescrita sugerida:**
  - Linha 586: "o contato é excluído logicamente (soft delete) se não tiver papel nem outra oportunidade. Os dados continuam no banco, como nos demais soft deletes de `contacts`."
  - Linha 921: "Um contato sem papel e sem outra oportunidade é excluído logicamente quando a oportunidade é excluída (`deleteIfOrphaned`)."

### 🟡 egm-style-3-M4. O savepoint é afirmado sem evidência, e a explicação do `run` aninhado aparece duas vezes
- **Linhas:** 298 e 842.
- **Reescrita sugerida:**
  - Linha 298: citar o `ManagesTransactions::createSavepoint` com arquivo e linha.
  - Trocar a explicação do `run` por "Um `run` aninhado do mesmo tenant não muda o contexto (evidência na Alternativa K)".

### 🟡 egm-style-3-M5. A palavra "motivo" já tem dono
- **Linhas:** 170, 216, 482 e 491.
- **Problema:** "motivo" é o motivo de perda, mas aparece também como `locked_reason` (170) e como razão da recusa (216).
- **Reescrita sugerida:**
  - Linha 170: "Esta oportunidade está travada: <`locked_reason`>."
  - Linha 216: "cada exclusão é recusada com flash `warning` e a mensagem da recusa."

### 🟢 egm-style-3-N1. "Campos comuns" não é definido
- **Linhas:** 271, 748, 902 e 906.
- **Reescrita sugerida (271):** listar quais campos são "comuns" (título, contato, prioridade, data prevista e itens).

### 🟢 egm-style-3-N2. "hoje, só a `proposta-no-funil`" descreve um chamador que ainda não existe
- **Linha:** 476.
- **Reescrita sugerida:** "o único chamador previsto é a `proposta-no-funil`, numa oportunidade `won`."

### 🟢 egm-style-3-N3. "pronto e testado" em código que ainda não existe
- **Linhas:** 562 e 563.
- **Reescrita sugerida:** "entregue com testes".

### 🟢 egm-style-3-N4. Defesa para um estado que a especificação impede
- **Linha:** 620.
- **Problema:** "Se nenhum funil for o padrão, vale o de menor `id`" contradiz a linha 75 e repete a 609.
- **Reescrita sugerida:** retirar a frase, ou dizer em que caso não há padrão.

### 🟢 egm-style-3-N5. "O volume esperado torna o conflito raro" não tem base
- **Linha:** 905.
- **Reescrita sugerida:** "Premissa do autor: duas pessoas raramente editam a mesma oportunidade ao mesmo tempo; não medido."

### 🟢 egm-style-3-N6. "10^9 combinações por prefixo" é impreciso
- **Linha:** 753.
- **Reescrita sugerida:** "10^9 CPFs possíveis, ou cerca de 63 anos no limite de 43 mil buscas por dia."

### 🟢 egm-style-3-N7. "Quem implementar a 003 confere o gatilho" é vago
- **Linha:** 757.
- **Reescrita sugerida:** "*Gatilho de revisão:* acima de 2.000 oportunidades abertas num funil, a 003 revê a paginação do quadro e os índices."

### 🟢 egm-style-3-N8. "Motivo da rejeição: Rejeitada pelo autor." repete o rótulo
- **Linhas:** todas as alternativas (771 a 914).
- **Reescrita sugerida:** "**Rejeitada pelo autor** (r1). Ver e alterar ficam separados."

### 🟢 egm-style-3-N9. A Alternativa J explica a razão duas vezes
- **Linhas:** 833 e 834.

### 🟢 egm-style-3-N10. O bullet do `handleBySystem` reúne seis regras numa linha
- **Linha:** 468.
- **Reescrita sugerida:** quebrar em sub-bullets.

### 🟢 egm-style-3-N11. Parágrafos de abertura com tópicos misturados
- **Linhas:** 271, 491 e 586.
- **Reescrita sugerida:** levar a convenção "trava" e "bloqueio de linha" para a legenda, e quebrar os parágrafos das linhas 271 e 586 em bullets.

### 🟢 egm-style-3-N12. "Direto" no lugar de "diretamente"
- **Linhas:** 162, 304, 451 e 879.

### 🟢 egm-style-3-N13. Referências e rótulos imprecisos
- Linha 6: "nas revisões r1 e r2".
- Linha 8: "**IDs usados neste documento:**".
- Linha 15: a pasta `reviews/` não é um ID.
- Linha 61: "O `overview.md` também promete".
- Linha 64: "Custos desta abordagem:".
- Linha 557: "Esta tabela lista o que a `proposta-no-funil` vai usar."
- Linha 754: "A `seed_crm_defaults` recria o que o tenant apagou."

### 🟢 egm-style-3-N14. Os limites de `int` remetem um ao outro sem dar a conta
- **Linhas:** 344 e 405.
- **Reescrita sugerida:** retirar a remissão da 344 e, na 405, escrever "Os limites da tabela `crm_deal_items` garantem que a conta cabe em `int`."

**Pontos conferidos sem achado:** `config/app.php:68`, `Tenancy.php:43-45`, `TenantRun.php:21-27` e `ProposalDocumentService.php:66` confirmam o que o documento diz. As frases "O desempenho não foi medido" (757 e 926) e as ressalvas de `down()` (928) e de rollback (736) já estão calibradas.
