# Revisão Zoom Out intermediária (Etapa 8), rodada 4

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md`, linhas 1–1657.

**O que foi lido:**
- a persona `zoom_out.md` e o `zoom-out-standard.md`;
- os três relatórios da r4 (`r4-zoom_out_report.md`, `r4-comprehension_report.md` e `r4-critic_report.md`);
- o design inteiro;
- trechos do `concepts_brief.md` (P11, P19) e do consolidado r2 (N12, N13).

**Código conferido:**
- `resources/js/pages/tenant/crm/components/DealDetailDrawer.vue:187` e `resources/js/types/crm/Deal.ts:47`;
- `app/Models/Contact.php:76-131`;
- `app/Services/ApplicantService.php:36-79`;
- quem chama `deleteIfOrphaned`: só `ClientService.php:63`, `EmployeeService.php:71` e `SupplierService.php:69`;
- `TenantService.php:112` (`canActivateModule`) e `Subscription.php:153` (`swapPlan`);
- `tests/Feature/CrmPermissionsTest.php:19-25`.

**Contexto suficiente:** sim.

**Pontos já decididos:** nenhum reaberto. Nenhuma correção proposta pelos relatórios contradiz essas decisões.

**Veredito:** aprovado com ressalvas. **0 Blockers, 2 Majors, 9 Nits.**
- Os dois Majors não são falhas novas do desenho. Eles dizem respeito às correções: duas saídas propostas acrescentam mecanismo onde basta tirar texto ou código, e duas reescritas propostas pela r4 se contradizem.
- Quase todos os achados da r4 se fecham com **menos** texto ou código, e vários pares se fecham com uma só mudança.

---

## Majors

### Z1. Telefone na busca e no quadro: rejeitar a saída (b) e fechar quatro achados com uma só reescrita
- **Severidade:** Major. Concorda com a severidade de `egm-design-4-M1` e do achado 2 da Etapa 6: hoje o texto promete uma barreira que não existe.
- **Linhas:** 98, 601, 611, 620, 759 e 944.
- **Por que a saída (b) adiciona complexidade:**
  - Tirar o `contact_phone` para quem não tem permissão de Cadastros cria serialização condicionada a permissão no `CrmDealQueryService`, uma nova regra de visibilidade por campo e testes para ela.
  - O vendedor precisa do telefone do contato da própria oportunidade para ligar. A barreira teria custo de uso e protegeria pouco, porque o vínculo por `contact_id` é a função do produto.
- **Saída mais simples (texto apenas):** adotar a (a).
  - A linha 601 passa a dizer que a busca não devolve telefone nem e-mail **para reduzir a exposição em massa**, e que o telefone aparece só nas oportunidades que o usuário vê.
  - Uma entrada em "Riscos" aceita que quem tem `crm.deals.create` pode ler o telefone de um contato ao ligá-lo a uma oportunidade.
  - A linha 944 perde "nem telefone ou e-mail" como promessa de segurança.
- **Fecha também:** `egm-design-4-M1`; achado 2 da Etapa 6; `egm-style-4-N12`; o item de `egm-style-4-N20` sobre "nem mascarado" na 944.
- **Redução opcional:** só o `DealDetailDrawer.vue:187` usa `contact_phone`, e o campo é opcional no TS (`Deal.ts:47`). Tirar `contact_phone` do `board` e da `list`, mantendo-o só no `detail`, diminui a exposição nas leituras em massa sem mecanismo novo. Custo: uma linha a mais nas diferenças aceitas do teste do item 43 (linha 1440).

### Z2. As reescritas de "Riscos" propostas pela r4 se contradizem; uma entrada só fecha dois achados
- **Severidade:** Major. Aplicadas como estão, as duas correções reintroduzem o problema que outra corrige.
- **Linhas:** 753, 763 e 911.
- **O conflito:**
  - A reescrita da 753 em `egm-style-4-M1` acrescenta o rótulo "Premissa do autor: …".
  - `egm-structural-4-N5` e `egm-style-4-N18` pedem que esse rótulo, fora do esquema, saia da 763.
  - `egm-design-4-N2` pede uma entrada para o funil, e `egm-style-4-M1` reescreve a da etapa. Feitas separadamente, viram duas entradas quase iguais.
- **Saída mais simples:** uma só entrada, "Desativação simultânea de etapa ou funil".
  - *Impacto:* a oportunidade aberta some do quadro, mas continua na lista e nas métricas.
  - *Risco aceito:* o usuário a move de etapa ou de funil pela lista ou pelo detalhe.
  - Para a premissa de volume, a entrada só remete à entrada "Premissa de volume", sem repetir o rótulo.
  - Na 911, a frase vira "ver 'Premissa de volume'".
- **Fecha:** `egm-design-4-N2`, `egm-style-4-M1` e, na 763, `egm-structural-4-N5`/`egm-style-4-N18`.
- **Alternativa descartada:** fechar a corrida no código (o `toggle*` e o `moveToStage`/`changePipeline` bloqueariam a linha da etapa ou do funil). Duas linhas de código, mas é mecanismo para um caso raro com saída manual. Fica a cargo do autor; não recomendado.

---

## Nits

### Z3. "Último funil" é uma checagem morta: removê-la é mais simples que explicá-la
- **Linhas:** 217, 494, 544, 1185, 1222 e 1340.
- **Relacionados:** achado 3 da Etapa 6 e parte de `egm-style-4-M2`.
- **Por que nunca dispara:** o padrão não pode ser excluído (545, 1184), então o último funil é sempre o padrão. O único cenário sem padrão é um rollback parcial da `seed_crm_defaults`, só no local, e nele a linha 624 já quebra com ou sem a checagem.
- **Saída:** retirar a recusa (linha da tabela do item 23, caso do item 26, teste do item 34 e "ou o último funil" na J8). Registrar em "Ajustes ao brief": "P11, último funil: coberto pela regra do funil padrão".
- **O que simplifica:** tira uma mensagem, um ramo de código e um teste, e resolve a parte da J8 em `egm-style-4-M2`. O resto de `egm-style-4-M2` é só texto: "oportunidade **ganha**" no "Dado" da J8, e "com `crm.all_deals.view`" no "Dado" da J9.

### Z4. Métricas com excluídas: só a saída (a) do crítico; a (b) adiciona complexidade
- **Severidade:** concorda com o Major de `egm-design-4-M3`.
- **Linhas:** 537 e 1455.
- **(b) adiciona:** uma segunda fonte para as métricas e uma consulta sobre `crm_deal_histories`.
- **(a) remove:** o `withTrashed` das métricas de fechamento, a frase sobre a divergência com a lista, o caso de teste "excluir uma perdida não muda a `conversion_rate`" e o efeito do Ganho excluído por engano preso em `won_this_month`.
- **Não reabre decisão:** o consolidado r2 (N13) só pediu para **declarar** o comportamento, não decidiu mantê-lo.
- Na nova entrada de "Riscos", uma frase basta.

### Z5. "Campos comuns" e "reconferem o estado": corrigir apagando, não definindo mais termos
- **Linhas:** 273, 752 e 912. Relacionados: achado 1 da Etapa 6 e o item de `egm-style-4-N20`.
- **Erro:** pelo item 28 (1247 e 1263), o `update` confere o status e a trava como as transições. "Só as transições reconferem o estado" é falso.
- **Saída:** apagar na 273 "As transições de status reconferem também o estado da matriz"; na 752, "nenhuma escrita compara com o que o usuário leu; vale a última gravação no título, na prioridade, na data, no contato e nos itens"; na 912, a mesma ideia. O termo "campos comuns" pode sair do resto do texto.

### Z6. Contato órfão: apagar a frase falsa; o risco não é do CRM
- **Linhas:** 589 e 936. Relacionado: `egm-design-4-M2`.
- **Saída:** apagar "só sai pelo Cadastros" e remeter à Alternativa X; a 936 já descreve a única saída real.
- **Sobre o risco:** a retenção de contato sem papel já existe hoje: os contatos de requerente e de vendedor do imóvel também não têm caminho até `deleteIfOrphaned()` (só `ClientService`, `EmployeeService` e `SupplierService` o chamam, e `Contact::hasRemainingRoles()` conta `applicant` e `seller`). A entrada em "Riscos" deve dizer que a lacuna é anterior e do Cadastros. Não é recomendado "indicar a feature que trará a exclusão de contato" (compromisso de escopo fora da 002).
- **Severidade:** a frase falsa é Major; a parte de LGPD, anterior à feature, é Nit.
- A linha 589 fica mais curta, o que dispensa dividi-la em três itens (`egm-style-4-N20`).

### Z7. A ordem do rollback: tirar a justificativa errada em vez de inventar outra
- **Linha:** 740. Relacionado: achado 5 da Etapa 6.
- O `down()` de tenant apaga por nome no banco do tenant (1145) e não depende da central.
- **Saída:** trocar "A ordem importa: …" por "na ordem inversa da aplicação". A ordem pedida na r2 (N12) continua.

### Z8. Matriz: tirar as anotações de permissão da coluna "Quem"
- **Linhas:** 436, 443, 444 e 446. Relacionado: `egm-structural-4-N2`.
- **Saída:** adotar a (a), só a ability, apagando os trechos "a rota exige …". A linha 432 já diz que a regra efetiva é a permissão da rota somada à ability; a tabela de rotas (639–673) é a fonte da permissão; a nuance da atividade está na 448.
- **Por que não a (b):** repetiria a tabela de rotas.
- **Legenda:** acrescentar "—" e "idem" basta.

### Z9. Diagrama de fluxo: encolher em vez de redesenhar
- **Linhas:** 250–271. Relacionado: `egm-structural-4-N3`.
- O redesenho em caixas ASCII já falhou duas rodadas (r3 N1 e r4).
- **Saída mais barata:** tirar a coluna da direita (o `CrmDealQueryService` em 253 e a vertical até as Actions) e manter o `CrmDealQueryService` só na seta de leitura da 269.
- **Saída mais simples:** trocar o diagrama por uma lista de camadas de 5 linhas (rota → controller + policy → service/Action → `CrmDealHistoryService` → banco; `CrmDealQueryService` → banco, só leitura).

### Z10. Ajustes de baixo valor: aplicar só a parte mínima
- **`egm-structural-4-N8`:** basta o link do commit na K. A forma única e a explicação "no brainstorm" × "pelo autor" podem ficar como recusa registrada.
- **`egm-structural-4-N7`:** o bullet da linha 70 repete a entrada da 749; apagar é mais simples que mover. (a) e (c) são cosméticos; registrar a recusa basta.
- **`egm-structural-4-N4`:** só a linha 281.
- **Achado 8 da Etapa 6** (`laravel-code-reviewer`, 1653): passo de processo, não de desenho. Apagar a linha.

### Z11. Correções de uma linha, mantidas como propostas
- **`egm-design-4-N3`:** `crm.deals.create|crm.deals.edit` na busca de contatos (595 e 671), como a busca de itens (672).
- **`egm-design-4-N4`:** preferir "404" a "cai no padrão", com `active()->findOrFail` no `board`, como o `detail` (1376). A `list` continua aceitando funil inativo no filtro, para as fechadas.
- **`egm-design-4-N5`:** uma frase na 751 citando `TenantService::canActivateModule` (`TenantService.php:112`) e `Subscription::swapPlan` (`Subscription.php:153`). Sem gancho nesses métodos agora (YAGNI).
- **Achado 6 da Etapa 6:** nomear a migration antiga na 1154: `2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php` (`CrmPermissionsTest.php:21`).
- **Achado 7 da Etapa 6:** uma oração na 455, "o `handleBySystem` não confere a trava; a ordem dele está na 471". Dispensa dividir a 471 (`egm-style-4-N20`).
- **`egm-design-4-N1`**, **`egm-style-4-N14`** e **`egm-style-4-N15`:** texto curto, de acordo.

---

## Resumo das fusões (uma mudança, vários achados)

| Mudança | Achados que fecha |
| --- | --- |
| Reescrever 601/944 e criar uma entrada de risco (Z1) | `egm-design-4-M1`, Etapa 6 nº 2, `egm-style-4-N12`, parte de `egm-style-4-N20` |
| Uma entrada "Desativação simultânea de etapa ou funil" (Z2) | `egm-design-4-N2`, `egm-style-4-M1`, `egm-structural-4-N5`/`egm-style-4-N18` (763) |
| Remover a recusa "último funil" (Z3) | Etapa 6 nº 3, parte de `egm-style-4-M2` |
| Apagar a frase da 273 e reescrever a 752 (Z5) | Etapa 6 nº 1, `egm-style-4-N20` ("campos comuns") |
| Apagar a frase da 589 (Z6) | `egm-design-4-M2` (parte textual), `egm-style-4-N20` (589) |

## Saídas propostas rejeitadas, por adicionarem complexidade
- `egm-design-4-M1` (b): telefone condicionado a permissão de Cadastros.
- `egm-design-4-M3` (b): conversão calculada pelo histórico.
- `egm-design-4-M2`: indicar a feature futura de exclusão de contato.
- `egm-structural-4-N2` (b): permissão anotada em todas as linhas da matriz.
- `egm-structural-4-N8`: forma única em todas as alternativas.
- Z2: fechar a corrida de desativação com bloqueio da etapa ou do funil (opcional; não recomendado).
