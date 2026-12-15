# Revisão Zoom Out intermediária (simplicidade e escopo), rodada 3

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md`, linhas 1 a 1616.
**Modo:** REVIEW, etapa intermediária.

**O que o revisor leu:**
- a persona `zoom_out.md` e o `zoom-out-standard.md`;
- o design inteiro;
- os três relatórios r3 (zoom out inicial, compreensão, crítica);
- o `concepts_brief.md` e os consolidados r1 e r2.

**Código conferido:**
- `app/Support/DocumentMaskHelper.php`
- `app/Services/ContactService.php`
- `app/Models/Contact.php` (linhas 70–132)
- `app/Services/CatalogService.php`
- `app/Http/Controllers/TenantApplicantLookupController.php`
- `resources/js/pages/tenant/crm/components/DealFormModal.vue`

A constituição, as convenções, as violações conhecidas, o `overview.md` e o brief da integração não foram lidos. Eram contexto opcional, e os achados abaixo não dependem deles.

**Pré-requisito (contexto suficiente):** passa.

**Foco:** o que as correções propostas na r3 acrescentam ou retiram, e se há uma saída menor. Os achados dos três relatórios anteriores não são repetidos.

**Veredito:** aprovado com ressalvas, só pela ótica de escopo. São 0 🔴, 3 🟡 e 4 🟢. O B1 da crítica continua aberto e é dela. Aqui só se propõe uma correção menor para ele.

Se as recomendações abaixo forem aceitas, o documento perde regras e testes em vez de ganhá-los. A maior parte das correções da crítica (M1 e M3) acrescenta código em vários pontos. As alternativas aqui atacam a causa e removem caminhos.

---

## 🟡 Major

### Z1. O B1 da crítica (privacidade) tem uma correção menor: tirar o `document_masked` do CRM
- **Linhas:** 96, 300, 577, 592, 597, 598, 753, 908–914, 920, 1347, 1431, 1535, 1570–1571 e 1600 (Alternativa V).
- **Problema:**
  - A crítica (egm-design-3-B1 e egm-style-3-B1) propõe dois comportamentos. A busca por nome não devolve dígitos. A busca por documento completo devolve o `document_masked`. Isso mantém o campo, o `DocumentMaskHelper`, dois formatos de resposta e a conta de risco da linha 753.
  - O campo não tem consumidor. O próprio design diz que "o campo de contato da tela é só o nome" (linha 598). No `DealFormModal.vue`, o contato é um `v-model="contactName"` de texto (linhas 29 e 128). Na busca por documento exato e no `contacts.store`, quem chamou já digitou o documento, então devolvê-lo mascarado não acrescenta nada.
- **Por que é mais simples:** as respostas da busca de contatos e do `contacts.store` passam a ter só `{id, name, type}`.
  - Sai a dependência do `DocumentMaskHelper` no CRM.
  - Saem a metade "máscara" da Alternativa V e o ajuste da P13 na linha 300.
  - Saem os asserts de máscara (itens 45 e 50) e a frase "não permite reconstruir" (597, 914 e 920).
  - A linha 753 só precisa dizer que a busca exata confirma se um documento existe. Os limites de 30 e 10 por minuto continuam valendo para isso.
- **Homônimos:** se a 003 precisar diferenciar dois contatos com o mesmo nome, decide isso lá, com a tela na mão (YAGNI). Não é preciso registrar a variante "máscara + busca exata" como alternativa, como a crítica sugere. Basta reescrever a V.

### Z2. O M3 da crítica (ciclo de vida do contato) some se o CRM não chamar o `deleteIfOrphaned()`
- **Linhas:** 477, 586, 921, 1205, 1279 e 1438. Na matriz, J10 (230–238).
- **Problema:**
  - A crítica (egm-design-3-M3) propõe três correções que acrescentam código:
    - restaurar o contato excluído no `storeQuick`;
    - levar o `deleteIfOrphaned()` para dentro da transação;
    - chamá-lo também quando o `update` troca o contato.
  - A comprehension (Nit "contatos órfãos") e o estilo (egm-style-3-M3) apontam a mesma lacuna.
  - Os três problemas nascem de uma só decisão, a da r2 A6: o `CrmDealService::delete` chama o `deleteIfOrphaned()`.
- **Por que a decisão não se paga:**
  - A justificativa é a P-08: não reter contato sem finalidade (linha 586).
  - Só que a oportunidade é excluída por soft delete, e o contato também (`Contact::deleteIfOrphaned`, `app/Models/Contact.php:123-131`, faz `$this->delete()`, que é soft delete). As duas linhas continuam no banco, com os mesmos dados pessoais. O ganho de minimização é nulo, e o egm-style-3-M3 já admite isso.
  - Em troca, a decisão cria:
    - o beco sem saída do `storeQuick`;
    - uma escrita fora da transação, depois do commit;
    - a lacuna da troca de contato.
- **Recomendação:** retirar a chamada do `CrmDealService::delete` e dizer em uma frase que o contato permanece.
  - Com isso, o único contato excluído que o `storeQuick` encontra é um que o Cadastros excluiu. A mensagem da linha 574 ("quem excluiu foi o módulo Cadastros") passa a ser verdadeira, e a recusa da r2 continua valendo sem mudança.
  - O `orWhereHas('crmDeals')` no `hasRemainingRoles()` (item 13) continua. É ele que impede o Cadastros de apagar um contato usado por uma oportunidade viva.
  - Saem um caso do item 32, um caso do item 45, a frase de NFR da linha 921 e as três correções da crítica.
  - Se o autor quiser manter a limpeza, a saída menor é a da crítica com uma mudança: chamar o `deleteIfOrphaned()` dentro da transação, como os precedentes, e não restaurar no `storeQuick`. Mesmo assim, a troca de contato no `update` fica de fora.

### Z3. Para o M1 da crítica (aberta em etapa ou funil inativo), basta um subconjunto, e o soft delete do M1(a) inicial não ajuda
- **Linhas:** 74, 155, 164, 471, 542, 547, 1182, 1186 e 1300. No zoom out inicial, o M1.
- **Problema:** o egm-design-3-M1 propõe cinco mudanças:
  - realocar a oportunidade na reabertura;
  - recusar ou mover quando o funil está inativo;
  - proibir desativar um funil com abertas;
  - `sharedLock`/`lockForUpdate` na etapa de destino no `store`, no `moveToStage` e no `changePipeline`;
  - bloquear a etapa no `toggleStageActive`.
- **Saída menor:**
  - **Funil.** O `togglePipelineActive` recusa um funil com oportunidade aberta. É a mesma regra que a etapa já tem (linha 547). Custa uma mensagem a mais na `CrmCatalogRefusalException` e responde também ao M2 da comprehension.
  - **Reabrir.** Se a etapa gravada estiver inativa, a oportunidade vai para a primeira etapa ativa do funil, com `stage_changed` no histórico. A resolução da "primeira etapa ativa" já existe para o `store` e o `changePipeline`, então dá para reusá-la. Com a regra do funil acima, um funil inativo só tem oportunidades fechadas. Reabrir uma delas pode ser recusado com o erro de validação que já existe em `crm_pipeline_id` ("Este funil está desativado."), sem código novo no enum.
  - **Bloqueios novos:** não acrescentar. A corrida entre desativar a etapa e mover uma oportunidade para ela tem baixa probabilidade e se desfaz reativando a etapa. Isso combina com a P18 ("vale a última gravação") e com a orientação da Etapa 8 da r2 (concorrência e variantes ficam como risco, sem mecanismo novo). Basta uma linha em "Riscos".
- **Sobre o M1 do zoom out inicial:** a opção (a), soft delete no modelo do `CatalogService`, não reduz nada disso. Uma etapa excluída por soft delete com uma oportunidade aberta (ou reaberta) apontando para ela é exatamente o mesmo caso. O contrato também continuaria precisando do nome da etapa fora do escopo padrão (egm-design-3-M2), agora com `withTrashed()`.
  - Além disso, o `CatalogService` (`app/Services/CatalogService.php`) trabalha com IDs `string`, sem transação, sem `is_default` e sem ordem com bloqueio. Adotá-lo exigiria adaptar a base ou reescrever metade dos métodos, numa rodada 3, revertendo a r2 A5 (a).
  - Recomendação: a opção (b), só registrar a alternativa, com o motivo: o mesmo caso continua existindo, a P11 e a r2 A5 ficam valendo, e a base não se encaixa.

---

## 🟢 Nits

### Z4. A camada dupla apontada no M3 da comprehension se resolve tirando regras da policy, não acrescentando texto
- **Linhas:** 429, 431–445, 517, 632–651, 1250–1258 e 1317–1321.
- **Problema:**
  - A comprehension mostra que a regra efetiva é a permissão da rota somada à ability. O zoom out inicial (N4) nota que o `reopen` é igual ao `update`.
  - Indo além: o `delete` repete o `crm.deals.delete`, que a rota já exige (linha 639). O `transfer` repete o `crm.deal_owners.edit`, que a rota também já exige (linha 645). Tirando essas repetições, o `delete` e o `reopen` viram `update`, e o `transfer` e o `addActivity` viram `view`.
- **Recomendação:**
  - A policy fica com três abilities: `view`, `update` e `updateActivity`/`deleteActivity` (regra do autor).
  - A matriz ganha uma frase: "a regra efetiva é a permissão da rota mais a ability".
  - A linha 445 é corrigida. Incluir atividade exige `crm.deals.edit` na rota e `view` na policy.
  - Saem métodos e casos do item 37, e some a pergunta da comprehension ("por que só o `delete` repete a permissão").

### Z5. O seeder grava o `total_value` fora do único lugar que o design autoriza
- **Linhas:** 395 e 1372–1397 (item 42).
- **Problema:**
  - A linha 395 diz que o `recalculateTotal` é "o único lugar que grava `total_value`".
  - O `CrmDealSeeder` grava direto nos models, recalcula o total com o `lineGross` e grava o histórico `created` à mão. É uma segunda cópia da regra de valor e do histórico, num lugar que nenhum teste cobre.
- **Recomendação:** o seeder chama os próprios services:
  - `CrmDealService::store` com os itens;
  - `WinCrmDealAction` para a oportunidade 3;
  - `CrmActivityService::store`.

  A idempotência continua por `title`, com o seeder pulando o que já existe. Sai a conta duplicada, e o seeder passa a servir de teste de fumaça do domínio.

### Z6. O estouro da soma (Nit da comprehension) se resolve baixando os limites, não com uma guarda nova
- **Linhas:** 344, 405, 1163 e 1453–1454.
- **Problema:**
  - `unit_price` e `discount` vão até R$ 999.999.999,99 por unidade, um limite sem base no domínio.
  - Ele obriga a provar que o bruto de uma linha fica perto de 10^18 e ainda deixa a soma estourar.
- **Recomendação:** baixar o máximo para um valor realista. Com 10^9 centavos (R$ 10 milhões), o bruto da linha fica em no máximo cerca de 10^14, e a soma só estoura com mais de 90 mil linhas. A conta do PHPDoc fica simples, e não é preciso conferir a soma no `recalculateTotal`.

### Z7. As garantias no banco (N2 da crítica) e o dono implícito (N4 da crítica) não pedem mecanismo
- **Linhas:** 332, 433, 486, 849 e 855.
- **Recomendação:**
  - `CHECK` e FK composta não têm precedente no projeto (padrão do repositório). Bastam uma frase na Alternativa L ou M, e nenhum DDL novo.
  - Para um cargo com `crm.deals.create` e sem `crm.deals.edit`, basta uma frase dizendo que é uma configuração aceita. Aplicar o `eligibleCrmOwners()` ao próprio ator no `store` acrescentaria uma regra para um caso que o administrador corrige na tela de cargos.

---

## Pontos conferidos sem achado de escopo
- **egm-design-3-M2** (`stage_name`/`pipeline_name`): é a menor correção possível, um `with` de colunas. Basta na `list` e no `detail`. O `board` só mostra as etapas ativas do funil escolhido, e os IDs bastam.
- **egm-design-3-N3** (`lock` numa oportunidade já travada): o comportamento já está no item 28 (linha 1219, "Recusa `locked`") e no item 32. Falta só citá-lo na linha 476. Não é regra nova.
- **Nit da comprehension "funil sem etapa ativa":** a correção é trocar "última etapa" por "última etapa ativa" no `deleteStage` (linhas 546 e 1185). Não acrescenta código.
- **Achados de estrutura e estilo** (legenda R/r, métricas quatro ou cinco, savepoint, "motivo"): são só texto, sem efeito no escopo.
