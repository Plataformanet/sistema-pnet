## What this proposes

O documento propõe o backend do funil de vendas do CRM, multi-tenant e sem nenhuma mudança de tela. São sete tabelas por tenant: funis, etapas, motivos de perda, oportunidades, itens, atividades e histórico. O valor da oportunidade é sempre calculado a partir dos itens, em centavos. Ganho e Perdido são status separados da etapa, e as transições passam por três Actions (ganhar, perder, reabrir) com códigos de recusa fixos. Existe uma "trava" gravada, que só a futura `proposta-no-funil` aciona e que nunca é desfeita. A visibilidade é por dono, ampliada pelas permissões `crm.all_deals.view` e `crm.all_deals.edit`. O documento também prevê 33 rotas de escrita e de busca, 13 permissões novas com padrões por cargo aplicados também aos tenants que já existem, e um `CrmDealQueryService` que monta as props do kanban e da lista para a feature 003, que ligará as telas. As rotas de leitura (`/crm/kanban`, `/crm/list`) continuam servindo o mock.

## How the existing system works, per this document

Hoje o CRM é só um protótipo visual. O `TenantCrmController` devolve dados fictícios, e as telas Vue fazem as ações só na memória do navegador. Não há tabelas do CRM. Existem só duas permissões (`crm.deals.view` e `crm.pipelines.view`), dadas apenas ao Administrador. O projeto tem banco por tenant (stancl/tenancy) e permissões Spatie sincronizadas pelo `TenantPermissionService` a partir dos módulos do plano. Já existem um catálogo de serviços unificado (001), um cadastro de contatos com soft delete e `deleteIfOrphaned`, um `DocumentMaskHelper` e Actions no padrão do `ConvertQuoteToProposalAction`, que abrem `$tenant->run` e uma transação. As propostas e os orçamentos de um módulo "Documentações" já existem, mas ainda não têm ligação com o CRM.

O revisor conseguiu parafrasear todas as seções. Por isso nenhum achado é Blocker.

---

**Rodada 3.** Alvo: `specs/002-crm-funil-vendas/design.md`, linhas 1 a 1616 (FeatureRange 1–931, DetailedRange 932–1616). O revisor leu só o documento. Persona: `agents/comprehension.md`. Total: 0 🔴, 3 🟡 e 11 🟢.

## Achados

### 🟡 Major: As métricas não batem entre Metas, Não-metas e a seção "Métricas"
- **Linhas:** 97, 129, 522-530.
- **Problema:** As Metas (l. 97) listam cinco campos: abertas, valor aberto, **ganhas no mês**, valor ganho no mês e taxa de conversão. A tabela de "Métricas" (l. 524-530) traz `total_open_value`, `won_this_month` (valor), `active_deals_count`, `conversion_rate` e **`closed_deals_count`**. Nela não há a contagem de ganhas no mês, e aparece a contagem de fechadas, que as Metas não citam. Já as Não-metas (l. 129) falam em "**quatro** métricas".
- **Justificativa:** Um leitor novo não sabe qual dos três conjuntos é o contrato da 003. O teste do item 43 e o formato de `metrics` dependem dessa resposta.

### 🟡 Major: Não está dito o que acontece com oportunidades abertas num funil desativado
- **Linhas:** 74, 542, 606, 1182.
- **Problema:** Desativar uma etapa é recusado quando ela tem oportunidades abertas (l. 547, 1186). Já `togglePipelineActive` só recusa o funil padrão (l. 1182). A Meta (l. 74) diz que funis desativados "continuam nas oportunidades já fechadas", sem falar das abertas. O `board` mostra só funis ativos (l. 606).
- **Justificativa:** O texto não diz se as abertas de um funil desativado somem do quadro, se ainda podem ser movidas, se contam nas métricas ou se a desativação deveria ser recusada, como acontece com a etapa. A assimetria entre funil e etapa fica sem explicação.

### 🟡 Major: A permissão da rota e a ability da policy formam duas camadas que o texto não concilia
- **Linhas:** 429, 440-445, 643-651, 1252-1258.
- **Problema:** A matriz diz que "Incluir atividade exige só ver, porque registrar um contato com o cliente não altera a oportunidade" (l. 445). Só que a rota `activities.store` exige `permission:crm.deals.edit` (l. 649). Do mesmo jeito, a ability `delete` inclui `crm.deals.delete` (l. 440, 1254), mas `update` não inclui `crm.deals.edit`, que fica só na rota.
- **Justificativa:** A coluna "Quem" da matriz parece descrever quem pode agir, mas descreve só a policy. A regra efetiva é a soma da permissão da rota com a ability, e isso não está escrito em lugar nenhum. Um leitor conclui, por exemplo, que um usuário com `crm.deals.view` e `crm.all_deals.view` pode registrar atividade, e pela rota ele não pode. Também não fica claro por que só o `delete` repete a permissão dentro da policy.

### 🟢 Nit: O mesmo ID do brief aparece com sentidos diferentes, e uma citação parece errada
- **Linhas:** 127, 271, 748, 1231.
- **Problema:** P18 é citado para a ordem dos cards por `created_at` (l. 127) e também para o bloqueio de linha e a concorrência (l. 271, 748). P22 é sempre "motivos de sistema" (l. 95, 483), mas o item 29 justifica "as atividades (P22)" (l. 1231).
- **Justificativa:** Sem o brief, o leitor só entende os `Pn` pelo contexto em que aparecem. Quando o contexto se contradiz, a referência passa a confundir em vez de ajudar.

### 🟢 Nit: Muitas justificativas dependem do brief sem dizer o que a regra citada diz
- **Linhas:** 6-15, 275-292, e o texto inteiro (decisões 7 a 10 e 13, P8, P12, P17, R3, entre outros).
- **Problema:** A tabela "Decisões do autor" diz onde cada decisão foi aplicada, mas não o que ela decide. Os achados "integração A3" e "integração B13" (l. 61) nunca são descritos. Já A7 e A8 ganham uma frase (l. 789-790).
- **Justificativa:** As regras em si estão escritas no documento, então dá para entender o que será feito. O porquê, porém, fica em outro arquivo. Uma frase por ID, ou um mini-glossário, tornaria o documento autossuficiente.

### 🟢 Nit: Proposta, orçamento e calculadora não são definidos
- **Linhas:** 44, 60, 168, 557-567.
- **Problema:** "o orçamento da calculadora", "proposta de documentação", `quotes` e `proposals` aparecem como coisas conhecidas. O documento não diz o que é a calculadora, nem qual a relação entre orçamento e proposta.
- **Justificativa:** O contrato com a integração (trava, perda pelo sistema, `hasQuote()`) só faz sentido de domínio quando se sabe que uma proposta nasce de um orçamento e que, ao ser cancelada, encerra a oportunidade. Duas frases bastariam.

### 🟢 Nit: O texto afirma que só existe um funil padrão, mas prevê o caso de não existir nenhum
- **Linhas:** 75, 620.
- **Problema:** A Meta diz "Um funil é o padrão, e só um". Já o Contrato com a 003 diz: "Se nenhum funil for o padrão, vale o de menor `id`".
- **Justificativa:** O leitor não sabe em que situação um tenant fica sem padrão, talvez depois do `down()` da semente. Uma frase sobre quando isso ocorre resolveria.

### 🟢 Nit: Não está dito o que acontece num funil sem etapa ativa
- **Linhas:** 546-547, 1185-1186, 1201, 1207.
- **Problema:** `deleteStage` recusa apagar "a última etapa do funil", não a última **ativa**. Assim, um funil com uma etapa ativa sem oportunidades e uma etapa inativa pode ficar sem nenhuma etapa ativa. O `store` e o `changePipeline` usam "a primeira etapa ativa", e o texto não diz o que acontece quando ela não existe.
- **Justificativa:** Há uma regra para desativar a última etapa ativa e outra, diferente, para excluir a última etapa. O efeito combinado das duas não está descrito.

### 🟢 Nit: A garantia de que "cabe em int" cobre só a linha, não a soma
- **Linhas:** 344, 405, 1163.
- **Problema:** O texto diz que "os limites ... garantem que a conta cabe em `int`". A justificativa, porém, mostra só que o bruto **de uma linha** fica perto de 10^18. O `total_value` soma linhas em número ilimitado, e cerca de dez linhas no limite passam do `PHP_INT_MAX`.
- **Justificativa:** A afirmação é mais ampla do que a prova que a acompanha. O leitor não sabe se o limite da soma foi considerado.

### 🟢 Nit: Um risco e a Alternativa H parecem se contradizer
- **Linhas:** 747, 818.
- **Problema:** O risco diz que "hoje o módulo só é ligado na criação do tenant". A Alternativa H diz que "o `sync` roda sempre que um plano muda".
- **Justificativa:** Se os planos mudam, falta explicar por que uma mudança de plano nunca liga o CRM.

### 🟢 Nit: A promessa sobre contatos órfãos cobre só a exclusão
- **Linhas:** 586, 921, 1204.
- **Problema:** O `update` permite trocar o `contact_id`, mas o `deleteIfOrphaned` só é chamado no `delete`. Um contato criado pelo cadastro rápido e depois trocado fica retido.
- **Justificativa:** O texto afirma que "um contato criado só para uma oportunidade não fica retido sem finalidade". O leitor nota que a promessa vale só para um dos caminhos.

### 🟢 Nit: Não está dito por que existe uma ability `reopen` separada
- **Linhas:** 439, 1255.
- **Problema:** A regra de `reopen` é idêntica à de `update` (dono ou `crm.all_deals.edit`), mas ela é uma ability própria, enquanto ganhar e perder usam `update`.
- **Justificativa:** Sem um motivo explícito, como um ponto de extensão para a `proposta-no-funil`, a separação parece arbitrária.

### 🟢 Nit: "Quem tem também" sugere que é preciso ter as duas permissões
- **Linhas:** 92, 302, 445.
- **Problema:** "Quem tem também `crm.all_deals.edit` altera todas" sugere que é preciso ter `view` e `edit` juntos. Adiante, o texto diz que `edit` sozinha já inclui `view`.
- **Justificativa:** Uma leitura literal da Meta contradiz a regra da policy.

### 🟢 Nit: O teste do item 34 não segue a ordem que ele mesmo cita
- **Linhas:** 541, 1180, 1298.
- **Problema:** O item 34 lista "funil com oportunidade, funil padrão, último funil ..., na ordem do item 26". Só que o item 26 (e a l. 541) recusam na ordem: padrão, último funil, com oportunidade.
- **Justificativa:** O leitor não sabe se o teste deve verificar a precedência das recusas, nem em qual ordem.
