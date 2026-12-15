# Revisão crítica (Etapa 7), rodada 4

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md`, linhas 1–954 (especificação). O plano (955–1657) serviu só de referência.

**Revisores:** `egm-design` e `egm-structural` (padrão `feature-spec-standard.md`) e `egm-style`, cada um em contexto zerado, com o mesmo contexto da r1 a r3 (constituição, convenções, violações conhecidas, `docs/modulos/crm/overview.md`, brief da integração, `concepts_brief.md` da feature e os consolidados r1 a r3).

**Pontos já decididos, não reabertos:** `crm_pipelines.code`, formato `status|ISO` do `reopened`, comando da §8 por extenso, teto de R$ 1.000.000,00 por unidade, o CRM não chamar `deleteIfOrphaned`, `items` embutidos no `store`, `is_active` nos catálogos e os nits de estilo da r3 N7.

**Resumo:**

| Revisor | Blockers | Majors | Nits |
| --- | --- | --- | --- |
| `egm-design` | 0 | 3 | 5 |
| `egm-structural` | 0 | 0 | 9 |
| `egm-style` | 0 | 2 | 20 |

**Sobreposições entre revisores** (juntadas no consolidado):
- `egm-structural-4-N5` = `egm-style-4-N18` (formato das entradas 759 e 763 de "Riscos").
- `egm-design-4-N2` complementa `egm-style-4-M1` (risco "Desativação simultânea": funil fora do risco; mitigação que não vale).
- `egm-style-4-N20` ("campos comuns" sem definição) coincide com o achado 1 da Etapa 6.
- `egm-design-4-M1` e o achado 2 da Etapa 6 tratam do mesmo `contact_phone`.

---

## egm-design

**Conformidade com o padrão:** cumpre. Tem problema, metas e não-metas, arquitetura, alternativas (A a X) e riscos com impacto e mitigação ou aceite.

### 🟡 egm-design-4-M1: o `contact_id` livre anula a decisão de a busca não devolver telefone
- **Linhas:** 98, 601, 611, 619–620, 759, 944. No plano: 1247 e 1500–1501.
- **Problema:**
  - Pela r1, a busca de contatos deixou de devolver telefone e e-mail ("com só `crm.*`, o Vendedor vê telefone e e-mail de todo o tenant").
  - O `store` e o `update` aceitam qualquer `contact_id` que exista em `contacts` (1500). O contrato com a 003 devolve `contact_phone` (de `contacts.phone`) no `board`, na `list` e no `detail` (611, 620).
  - Um Vendedor só com permissões padrão cria ou edita uma oportunidade própria apontando para `contact_id = 1, 2, 3…` e lê nome e telefone de qualquer contato do tenant, inclusive funcionários e fornecedores.
  - O mesmo vale para um acerto na busca exata ou no cadastro rápido: a resposta traz o `id`, que ligado a uma oportunidade revela o telefone. A linha 759 ("um acerto confirma só o documento que a pessoa já digitou") diz menos do que acontece.
  - As linhas 601 e 944 ("nem telefone ou e-mail") prometem uma barreira que não existe.
- **Correção (uma das duas):**
  - **(a) Assumir que é só minimização.** Entrada em "Riscos": a restrição da busca reduz exposição casual, mas não impede quem tem `crm.deals.create` de ler o telefone de qualquer contato pelo vínculo. Ajustar 601, 759 e 944.
  - **(b) Fechar o caminho.** Por exemplo, o `contact_phone` sai do contrato para quem não tem permissão de Cadastros. Registrar a escolha como alternativa.

### 🟡 egm-design-4-M2: o texto afirma uma saída para o contato órfão que o sistema não tem, e a retenção não está em "Riscos"
- **Linhas:** 589 e 936. Correção em "Riscos" (744–763).
- **Problema:**
  - A linha 589 diz: "Um contato sem papel e sem oportunidade só sai pelo Cadastros". Não há rota de exclusão de contato: em `routes/tenant.php`, as únicas rotas de `contacts` são as duas buscas do Financeiro, e o `ContactService` não tem `delete`.
  - Hoje, um contato só sai por `deleteIfOrphaned()`, chamado na exclusão de cliente, fornecedor ou funcionário (`ClientService.php:63`, `EmployeeService.php:71`, `SupplierService.php:69`). A linha 936 confirma que o Cadastros não lista contato sem papel.
  - Contato do cadastro rápido (sem papel) e contato cujo papel foi excluído com oportunidade (570) ficam sem caminho direto de remoção. Resultado: dados pessoais retidos sem caminho de eliminação (LGPD).
  - A decisão da r3 (Alternativa X) continua válida; falta o texto ser verdadeiro e o risco aparecer.
- **Correção:**
  - A linha 589 descreve a saída real: cadastrar a pessoa como cliente e excluir o cliente, que dispara o `deleteIfOrphaned()`.
  - Entrada em "Riscos": "Contatos sem papel ficam retidos." Impacto: sem rota direta para excluí-los nem para atender um pedido de eliminação. Risco aceito, ou indicar a feature que trará a exclusão de contato no Cadastros.

### 🟡 egm-design-4-M3: contar as excluídas nas métricas de fechamento não impede melhorar a conversão
- **Linhas:** 537. Relacionadas: 442, 475, 532 e 719.
- **Problema:**
  - A linha 537 justifica o `withTrashed` em `won_this_month`, `conversion_rate` e `closed_deals_count` com "excluir uma perda não melhora a conversão". O custo declarado é as métricas não baterem com a lista.
  - O Vendedor tem por padrão `crm.deals.edit` e `crm.deals.delete` (719) e pode reabrir a própria perda (442). A reabertura zera `lost_at` (475) e tira a perda do denominador. Depois ele exclui a oportunidade, já aberta.
  - A regra acrescenta divergência e não entrega a proteção. Efeito colateral: um Ganho excluído por engano fica para sempre em `won_this_month`, e "reabrir antes de excluir" não está escrito.
- **Correção (uma das duas):**
  - **(a) Simplificar.** As métricas ignoram as excluídas, como a lista; reabrir ou excluir altera a conversão, aceito em "Riscos".
  - **(b) Proteção de verdade.** Calcular a conversão pelos eventos `won`/`lost` do histórico, e registrar o custo.
  - Nas duas, a frase atual sai.

### 🟢 egm-design-4-N1: o tamanho de `quantity` difere da P15, e o ajuste não está registrado
- **Linhas:** 345 e 296–309.
- **Problema:** a P15 fixa `decimal(10,2)`; o design usa `decimal(7,2)`, que sustenta a conta do `int` (346). A mudança não está em "Ajustes ao brief".
- **Correção:** item "P15, `quantity`" em "Ajustes ao brief", com o motivo.

### 🟢 egm-design-4-N2: a corrida na desativação de funil não está em "Riscos"
- **Linhas:** 545 e 753.
- **Problema:** o `togglePipelineActive` também conta as abertas sem bloquear. Um `store` ou `changePipeline` simultâneo pode deixar uma aberta num funil inativo, que some do seletor do `board` (609). A reabertura não corrige.
- **Correção:** estender a entrada 753 a funis, com a saída: trocar de funil pela lista ou pelo detalhe, ou reativar o funil.

### 🟢 egm-design-4-N3: a busca de contatos exige `crm.deals.create`, mas a troca de contato está no `update`
- **Linhas:** 595, 671 e 675. No plano: 1247.
- **Correção:** `crm.deals.create|crm.deals.edit` também em `tenant.crm.lookups.contacts`, ou dizer que a troca de contato pressupõe `create`.

### 🟢 egm-design-4-N4: o `board` com `pipelineId` inativo ou inexistente não está definido
- **Linhas:** 608–613 e 624. Vinha da r3 N5.
- **Correção:** uma frase no contrato: "funil inexistente ou inativo cai no funil padrão", ou "404".

### 🟢 egm-design-4-N5: falta o gatilho de revisão no risco "módulo ligado depois do deploy"
- **Linha:** 751.
- **Problema:** hoje só `TenantService.php:62` liga módulos, mas já existem `TenantService::canActivateModule` e `Subscription::swapPlan` → `syncModulesFromPlan`, sem chamador. Quem implementar a ativação não terá aviso.
- **Correção:** "quando a ativação de módulo num tenant existente for implementada (`canActivateModule`/`swapPlan`), ela chama `applyCrmRoleDefaults()`".

### Conferido sem achado
- `config/app.php:68` (timezone `UTC`); `ProposalDocumentService.php:66` (`getMorphClass()`); `Tenancy.php:43-45`; `activity_logs.user_id` não anulável; `documents-lookup` de 30/min (`AppServiceProvider.php:39`); contas das linhas 346 e 759.
- Provisionamento de tenant novo com `applyCrmRoleDefaults()` nos dois caminhos (fila síncrona e assíncrona).

---

## egm-structural

**Veredito:** estruturalmente aprovado. Seções do padrão presentes, hierarquia de títulos sem saltos, links e âncoras válidos, números de item citados (24, 41, 42, 46, 47) e contagens (7 tabelas, 13 + 2 permissões, 9 migrations, 14 rotas na Alternativa P, 4 rotas e 4 permissões na C) conferem.

### 🟢 egm-structural-4-N1: o exemplo "Alternativa X" da legenda é igual a uma alternativa real
- **Linhas:** 13, 301, 589 e 931.
- **Correção:** "'Alternativa A' a 'Alternativa X' são as alternativas deste documento", ou "Alternativa <letra>".

### 🟢 egm-structural-4-N2: a legenda da matriz não explica todos os símbolos, e a coluna "Quem" mistura conteúdos
- **Linhas:** 429–432 e 436–446.
- **Problema:** "—" (436) e "idem" (443) sem legenda (pedido no N1 da r3). Só as linhas 436, 443, 444 e 446 anotam a permissão da rota; Editar, Mover, Ganhar, Perder e Reabrir não anotam a `crm.deals.edit`.
- **Correção:** acrescentar à 429 "'—' = não se aplica; 'idem' = mesma regra da coluna `open`"; na coluna "Quem", (a) só a ability, ou (b) a permissão em todas as linhas.

### 🟢 egm-structural-4-N3: o diagrama de fluxo ainda está desalinhado e sugere um fluxo errado
- **Linhas:** 250–271. Pontos já no N1 da r3, não aplicados.
- **Problema:** borda deslocada na 262 (31 caracteres contra 30); `CrmDealQueryService` duas vezes (253 e 269); a vertical do `CrmDealQueryService` termina na caixa de Actions, como se o service de leitura chamasse as Actions; nenhuma seta de escrita das Actions em `crm_deals` nem do `ContactService::storeQuick` em `contacts`.
- **Correção:** redesenhar com o `CrmDealQueryService` uma vez, seta só de leitura; Services e Actions com seta de escrita; caixa de Services com largura única.

### 🟢 egm-structural-4-N4: referências a seções com o título incompleto
- **Linhas:** 99, 158, 281, 461, 432, 491, 492, 626 e 635.
- **Correção:** título completo ou link com âncora, como na 203. No mínimo a 281, para a tabela "Decisões do autor" ficar uniforme.

### 🟢 egm-structural-4-N5: duas entradas de "Riscos" fogem do formato que a seção declara
- **Linhas:** 746, 759 e 763.
- **Problema:** a 759 não tem *Impacto:* e traz *Risco aceito:* antes de *Mitigação:*; a 763 tem o rótulo "Premissa do autor:" fora do esquema.
- **Correção:** na 759, acrescentar *Impacto:* e pôr a ordem das outras; na 763, passar a premissa para o *Impacto:* ou declarar "*Premissa:*" na 746.

### 🟢 egm-structural-4-N6: a J3 junta vários resultados e esconde uma ação, e as jornadas variam o conectivo
- **Linhas:** 156, 164, 166 e 206.
- **Correção:** partir a 166 em "Então:" com bullets; acrescentar "**E quando** o dono a reabre. **Então:**"; usar um só conectivo ("E quando" ou "E se").

### 🟢 egm-structural-4-N7: pontos de organização do N1 da r3 continuam pendentes e sem decisão registrada
- **Linhas:** 66–70, 744, 940 e marcadores em 3–17, 138–240 e 769–938.
- **Correção:** (a) subir "### Riscos" para "## Riscos"; (b) mover os bullets 68–70 para "Riscos"; (c) trocar `*` por `-`. Se o autor recusar, registrar a recusa para não voltar.

### 🟢 egm-structural-4-N8: a forma de rejeitar as alternativas varia, e a origem das rodadas não tem link local
- **Linhas:** 777–938 (em especial 834, 840, 849, 855, 861, 867, 891, 900, 906, 921, 929 e 938).
- **Problema:** formas diferentes ("pelo autor", "no brainstorm", "na finalização do rascunho"), sem explicar a diferença; R, S, T, V, W e X citam "revisão rN" sem link; o commit da K sem link.
- **Correção:** forma única "**Motivo da rejeição:** <razão>. Origem: <decisão n / Pn / [rN](reviews/rN-consolidated_review_report.md)>."; uma frase na 767 explicando "no brainstorm" × "pelo autor"; link na K.

### 🟢 egm-structural-4-N9: a faixa de itens das assinaturas está incompleta
- **Linha:** 461.
- **Correção:** "itens 24 a 31 e 41" (`MoneyHelper::lineGross` no 24 e `ContactService::storeQuick` no 41).

---

## egm-style

**Critério:** a persona (clareza, precisão, afirmações sustentadas pela evidência). Nenhum documento do contexto é guia de estilo.

### 🟡 egm-style-4-M1: a mitigação da "Desativação simultânea" não vale para o caso descrito, e a frase sobre o volume não tem base (CALIBRATE)
- **Linhas:** 753 e 911.
- **Problema:** o risco é uma oportunidade **aberta** numa etapa inativa; a reabertura só vale para fechadas. A oportunidade sai do quadro, e o texto não diz como encontrá-la (pela lista). "O volume torna a coincidência rara" não foi medido (763) nem está na P18; repete a calibração da r3 N2.
- **Reescrita da 753:** "**Desativação simultânea.** *Impacto:* desativar uma etapa enquanto outra pessoa move uma oportunidade para ela pode deixar uma oportunidade aberta numa etapa inativa. Ela some do quadro, mas continua na lista e nas métricas. *Risco aceito:* o usuário a encontra pela lista e a move para uma etapa ativa. Premissa do autor: com o volume de 'Premissa de volume', a coincidência é rara; isso não foi medido (P18)."
- **Na 911:** "Pela premissa de volume do autor (ver 'Riscos'), o conflito deve ser raro."

### 🟡 egm-style-4-M2: as jornadas J8 e J9 omitem no "Dado" uma condição necessária, e um teste escrito pelo texto falha
- **Linhas:** 216–220 e 226–230.
- **J8:** o "Dado" não traz o status. Desativar só é aceito sem abertas (550); a factory cria aberta, então "desativa a etapa / ela sai do quadro" seria recusado. Num tenant com um funil só, "o funil padrão ou o último funil" (217) são o mesmo.
- **J9:** `updateActivity` e `deleteActivity` exigem `view` na oportunidade (445). Se A não for dono nem tiver `crm.all_deals.view`, o "Então a mudança é aceita" falha.
- **Reescrita:** 216: "**Dado** o 'Funil padrão', único funil do tenant, com uma oportunidade ganha numa etapa."; 217–218: "**Quando** o Gestor tenta excluir essa etapa ou o funil. **Então** cada exclusão é recusada com `warning` e a mensagem da recusa."; 226: "**Dado** uma atividade criada pelo usuário A, que tem `crm.all_deals.view`, na oportunidade do Vendedor B."

### Nits
- **N1 (448):** "registra um contato com o cliente" usa "contato" como interação. → "registra uma atividade (uma interação com o cliente)".
- **N2 (466, 470):** "na ordem da matriz" → "na ordem das checagens de 'Onde cada regra fica'".
- **N3 (409, 560):** "§6.2" colide com a notação das convenções → "seção 6.2 do brief da integração".
- **N4 (63):** "E ele promete…" → "E o `overview.md` promete…".
- **N5 (170):** J4 sugere `trigger_*` em `crm_deals`; as colunas estão só em `crm_deal_histories` (360).
- **N6 (141, 143):** "funil escolhido" que o "Quando" não escolhe → "na primeira etapa ativa do 'Funil padrão' (Prospecção)".
- **N7 (240):** J10 mistura dois casos num só "Então"; separar busca por trecho e busca por documento completo.
- **N8 (136, CALIBRATE):** nas jornadas o contexto vem de `$tenant->run()`, não da requisição → "as chamadas rodam com o contexto do tenant inicializado (P-01)".
- **N9 (76):** concordância → "Um funil ou uma etapa só pode ser desativado se não tiver oportunidades abertas…".
- **N10 (108):** "publicados" é impreciso → "Ficam implementados, com testes:".
- **N11 (602):** "esgote o cadastro" → "para que as buscas do autocomplete não consumam o limite do cadastro".
- **N12 (601):** "só o nome" contradiz a saída (595 devolve `fantasy_name` e `type`).
- **N13 (712):** "(o plano limita)" → "ou seja, as dos módulos do plano".
- **N14 (510, CALIBRATE):** com FKs `restrict` (331, 425), etapa ou funil com oportunidade não pode ser excluído; a cópia do nome serve à renomeação.
- **N15 (345–346, 411):** o limite do `sell_value` (recusado acima do teto em `unit_price`, 1256) falta na especificação; a quantidade aparece em duas unidades.
- **N16 (457):** "não fazem nada" → "não alteram a oportunidade nem gravam histórico" (e dizer se trava e status são conferidos antes).
- **N17 (756, CALIBRATE):** "fica só leitura" diz mais que a regra → "Uma oportunidade ganha não aceita edição de campos nem de itens."
- **N18 (759, 763):** formato de "Riscos" (= `egm-structural-4-N5`).
- **N19 (919, CALIBRATE):** com os 4 últimos dígitos sobram cerca de 10^5 candidatos de CPF, e não 1.000 → "com cerca de 100 mil candidatos (dias, e não minutos, no limite de 30 por minuto)".
- **N20 (vários):**
  - 6: "na revisão" → "nas revisões r1 a r3";
  - "campos comuns" sem definição (273, 752, 908, 910, 912): definir na 273;
  - "direto" → "diretamente" (164, 306, 454, 885);
  - 471 (`handleBySystem`) denso: dividir em sub-itens;
  - 589: separar em três itens;
  - 840 (Alternativa J): razão repetida do "Contra" → "Rejeitada pelo autor. A `proposta-no-funil` edita a Action (P10).";
  - 782: "que é o que o requisito 8 … proíbe" → "o que o requisito 8 … proíbe";
  - 810: "não vê o do lado" → "não vê as oportunidades de outro vendedor";
  - 944: reescrever a enumeração; "nem mascarado" aparece quatro vezes (98, 302, 600, 944), basta 302 e 600;
  - 951: "as concessões feitas à mão" → "todas as concessões dessas 13 permissões, inclusive as feitas à mão".

### Mantidos sem achado
- 300 (savepoint, com fonte), 751 (`TenantService` como evidência), 759 (43 mil e 14 mil por dia), 346 (`PHP_INT_MAX` e 900 mil linhas).
