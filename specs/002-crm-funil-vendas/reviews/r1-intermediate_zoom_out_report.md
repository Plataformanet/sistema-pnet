# Relatório da Revisão Goldfish: Etapa 8 (Zoom-Out intermediário)

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md` (linhas 1-1231, sem edição desde a Etapa 5)

**Relatórios anteriores considerados:** `zoom_out_report.md` (Etapa 5), `comprehension_report.md` (Etapa 6) e `critic_report.md` (Etapa 7).

## Status dos revisores

| Revisor | Status |
| --- | --- |
| `egm-zoom-out` | completed |

**Resumo:** 0 Blocker, 10 Major, 9 Nit.

**Contexto (item 0 do padrão):** aprovado. O objetivo e o motivo estão claros.

**Tese geral.** Boa parte dos achados das Etapas 6 e 7 vem de três escolhas que a Etapa 5 já tinha questionado:
- a trava conferida na policy e também no service;
- a migration de `contacts.cell_phone`;
- o CRUD de catálogos sem consumidor na 002.

Várias correções propostas pela Critic acrescentam mecanismos para tapar esses sintomas: uma permissão nova, uma policy nova, um método novo no `TenantPermissionService`, um gancho na ativação de módulo, rate limit, índices compostos e bcmath. Em quase todos os casos existe uma correção menor: cortar, reaproveitar o que o projeto já tem ou registrar um risco aceito em uma linha.

## Achados priorizados (Blocker -> Major -> Nit)

### 1. Policy, trava e formato da recusa: as Etapas 6 e 7 confirmam o achado 1 da Etapa 5, e as correções propostas aumentam o design - Severidade: Major
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** J4 (154-165); nota da matriz (375); "Visibilidade" (429-432); item 27 (1031-1040); item 32 (1085); item 40 (1164-1167). Ligado a Comprehension 3, 4 e 9 e a Critic 1, 2 e 21.
* **Descrição:** três revisores chegaram ao mesmo ponto por caminhos diferentes: a policy devolve 403 antes de o service conseguir dar a mensagem da J4. As correções propostas aumentam o design: a Comprehension pede uma tabela "operação × camada × código × resposta HTTP"; a Critic pede uma `CrmActivityPolicy` nova e a ability de cada uma das 31 rotas; a Critic 21 pede reconferir a posse dentro da transação.
* **Motivo e recomendação:** adotar a opção (a) do achado 1 da Etapa 5. A policy responde só "quem"; status e trava vêm sempre do service ou da Action, com a mensagem de `CrmTransitionRefusalEnum`. A regra cabe em uma frase: "403 só por dono, permissão ou `all_deals`; toda recusa por estado vem do service". Com isso, a tabela por operação e camada deixa de ser necessária. Para dizer qual ability cada rota usa, basta uma coluna "Ability" na tabela de rotas que já existe (524-556), preenchida só nas rotas de oportunidade. Para atividades, use as abilities `updateActivity` e `deleteActivity` na própria `CrmDealPolicy`, em vez de uma policy nova. A janela entre a policy e o `lockForUpdate` (Critic 21) vira uma linha em Riscos: "risco aceito, coerente com a P18 (vale a última gravação)".

### 2. A migration de `contacts.cell_phone` agora gera achados em três etapas; cortá-la elimina todos de uma vez - Severidade: Major
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 485-491, 645, item 34 (1093-1099), 1132, 1223. Ligado a Critic 10 e 22. Reforça o achado 2 da Etapa 5.
* **Descrição:** para manter a migration, a Critic 10 pede uma subseção nova ("Alterações em tabelas existentes"), entrada nas Metas e no Deploy, um risco e a alternativa rejeitada. A Critic 22 questiona a evidência do "fallback do celular". O mock reforça o corte: o "Cadastro Rápido" de `resources/js/pages/tenant/crm/components/DealFormModal.vue:35-41` tem nome, tipo, CPF/CNPJ, telefone e e-mail, sem celular. Copiar o telefone, como já fazem `ApplicantService.php:56-63` e `SellerService.php:43-50`, atende a tela como ela é.
* **Motivo e recomendação:** o `storeQuick` grava `cell_phone = cell_phone ?? phone`. Isso remove o item 34, o risco da linha 645, o caso de `cell_phone` nulo no item 38, o `StoreContactRequestTest` e o `ContactDocumentTest` da Verificação, e as Critic 10 e 22 inteiras. Não crie a subseção "Alterações em tabelas existentes".

### 3. Critic 4 (ativação tardia do módulo): registrar o risco em vez de acrescentar gancho - Severidade: Major
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 54, 185-190, 611-614, 625, 638, 643.
* **Descrição:** a Critic sugere chamar `applyCrmRoleDefaults()` quando o módulo for ligado ao tenant. Hoje o módulo só é ligado na criação (`app/Services/TenantService.php:62`). A ativação posterior passa pela troca de plano e pelo `tenants:sync-permissions`, caminho que a Alternativa H rejeitou de propósito. O gancho seria um terceiro caminho de padrões por cargo, dentro do código central. O próprio documento diz "Não há produção" (638, 781): os tenants "existentes" e os que "ativam depois" são só de desenvolvimento.
* **Motivo e recomendação:** registre em Riscos: "Tenant que ativa o CRM depois do deploy não recebe os padrões. Risco aceito: o administrador concede na tela de cargos." Não acrescente gancho. Ponto para o autor: o mesmo argumento ("sem produção") enfraquece o custo do afastamento da §9 em R2. A decisão de reavaliar é dele.

### 4. Critic 5 (`down()` com o model `Permission`): reaproveitar o precedente da 001, sem método novo - Severidade: Major
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 609, item 17 (940).
* **Descrição:** a Critic propõe criar `TenantPermissionService::remove(array)`. O projeto já resolve isso sem model do Spatie e sem método novo: `database/migrations/tenant/2026_12_04_100002_sync_services_permissions_and_remove_billable.php:38` e `:43` fazem `DB::table('permissions')->whereIn('name', ...)->delete()` e depois `forgetCachedPermissions()`. As ligações em `role_has_permissions` saem pela FK em cascata, como diz o PHPDoc das linhas 10-11 desse arquivo.
* **Motivo e recomendação:** no `down()` da `sync_crm_write_permissions`, use a mesma forma da 001 e cite o arquivo como modelo. Retire "pelo model `Permission`, como o modelo da §9 faz" das linhas 609 e 940.

### 5. Critic 7 (`crm.all_deals.view` dá escrita): não criar `crm.all_deals.edit` - Severidade: Major
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 82-85, 365-375, 594, 687-694.
* **Descrição:** a Critic sugere uma 13ª permissão, que traz junto padrões por cargo, policy, testes e mais uma linha nas migrations. A P7 do brief, aceita pelo autor, decidiu que `all_deals` faz tudo o que o dono faz. A escrita continua exigindo `crm.deals.edit` ou `crm.deals.delete` na rota. Não há caso de uso de auditoria só de leitura na 002 (YAGNI).
* **Motivo e recomendação:** troque o rótulo para "Oportunidades de todos (Visualizar e alterar)" e acrescente uma linha em Riscos, ou na Alternativa F, dizendo que separar ver de alterar fica para quando houver o caso. Não crie a permissão.

### 6. Critic 9 (dados pessoais na busca de contatos): cortar campos em vez de pôr rate limit - Severidade: Major
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** "Buscas" (497-503), 1169.
* **Descrição:** a Critic sugere três saídas: filtrar contatos que são só funcionários, rate limit ou devolver só o mínimo. Rate limit e filtro por papel são infraestrutura e regra novas. A busca devolve `phone` e `email`, que nenhum consumidor usa: o campo de contato do mock (`DealFormModal.vue:125-129`) é só um texto com o nome. O `storeQuick` já devolve só `{id, name}` (linha 1169), então a terceira saída já está no design.
* **Motivo e recomendação:** tire `phone` e `email` da saída de `tenant.crm.lookups.contacts` e deixe `id`, `name`, `type` e `document_masked` (a máscara segue o achado 3 da Etapa 5). Registre em Riscos que um CPF completo no `storeQuick` revela se o contato existe e como se chama. É risco aceito, porque é o que evita duplicar o contato. Nada de rate limit nem de filtro por papel.

### 7. Critic 12 (conta com quantidade decimal): uma regra em inteiros, num lugar só, sem bcmath - Severidade: Major
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 335-341; item 24 (1008); item 39 (1150).
* **Descrição:** o problema apontado é real, mas a saída por bcmath depende de extensão e de confirmação de stack (P-10). O design já calcula `round(quantity × unit_price)` em dois lugares, no `recalculateTotal` e no `after()` do Form Request (linha 1150): são duas fontes para a mesma fórmula.
* **Motivo e recomendação:** escreva a regra em inteiros: quantidade em centésimos (o cast `decimal:2` devolve string), com arredondamento meio para cima feito em inteiros. Ponha a regra num método do `App\Support\MoneyHelper`, que já existe e já agrupa as contas de centavos (`percentOf`, `fromReais`). O service e o `after()` do Form Request chamam esse método. O caso `1,5 × 333` do item 28 já cobre o meio centavo.

### 8. Critic 6 (afastamentos incompletos): uma linha por afastamento; para a §7, alinhar sai mais barato que afastar - Severidade: Major
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 522, 623-626, 1166-1167. Ligado ao achado 10 da Etapa 5.
* **Descrição:** para a §8 (ações `stage`, `win` etc.) e para a §2 (o frontend fica para a 003), uma linha em "Afastamentos" basta. Na §7, transformar a `CrmDealTransitionException` em erro de validação na chave `status` cria um segundo formato de recusa, ao lado do `warning` da `CrmCatalogInUseException`. O código de recusa nunca sai do backend, e a chave `status` não serve a nenhum consumidor da 002. A confirmação que a justificaria é da `proposta-no-funil`.
* **Motivo e recomendação:** escolha uma saída. (a) As duas exceções viram `back()->with('warning', $e->getMessage())`, como manda a §7: não há afastamento, sobra um formato só e a J4 continua valendo; a chave `status` entra na `proposta-no-funil`, se ela precisar. (b) Manter a chave `status`, com uma linha de afastamento da §7 e o motivo. Nos dois casos, não multiplique entradas: são três linhas (§2, §7 e §8).

### 9. `handleBySystem`: a Critic 3 (idempotência) e o achado 11 da Etapa 5 (aceitar `open`) se resolvem com uma regra só - Severidade: Major
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 369, 389, 470; item 29 (1063).
* **Descrição:** a Critic pede que a segunda chamada (cancelar e depois excluir a proposta) não desfaça a transação de quem chamou. A Etapa 5 notou que o estado `open` não tem consumidor. Tratadas em separado, as duas correções podem virar mais ramos e mais testes.
* **Motivo e recomendação:** uma linha na matriz e no "Contrato com a integração": o método aceita só `won` travada; numa oportunidade já `lost` por motivo de sistema, devolve a oportunidade sem mudar nada; recusa o resto. Basta um caso de teste a mais, o da segunda chamada. Não registre o "novo gatilho" no histórico, porque ninguém consome esse dado.

### 10. Critic 34 e a linha 558 reforçam o achado 5 da Etapa 5 (CRUD de catálogos na 003) - Severidade: Major
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 558; Alternativa P (756-760); 505-516.
* **Descrição:** a Critic mostra que o modal de perda da 003 precisa dos motivos ativos, e nenhum payload da 002 os traz. A linha 558 já põe as listas de funis, etapas e motivos na 003. Portanto a 003 terá backend de leitura dos catálogos de qualquer jeito, e o argumento de que "a 003 deixa de ser só frontend" cai de novo.
* **Motivo e recomendação:** não inclua `loss_reasons` no contrato da 002 só para fechar esse buraco: a leitura é da 003, junto com as outras listas. Aproveite para reabrir a decisão da Alternativa P e levar leitura e escrita dos catálogos juntas para a 003. Se o autor mantiver a decisão, corrija o motivo da rejeição, como pede a Etapa 5.

### 11. Os nomes de etapa, funil e dono no histórico cabem em `from_value`/`to_value`, sem colunas novas - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 413-423. Ligado a Critic 11 e Comprehension 10.
* **Descrição:** as correções propostas acrescentam pares de colunas de ID e nome ao histórico.
* **Motivo e recomendação:** grave o nome da época em `from_value`/`to_value` (string 255), como já se faz com o motivo de perda. A J2 já descreve "de Prospecção para Negociação". Para o `trigger_type`, use `getMorphClass()`, como já faz `ProposalDocumentService.php:66`. O projeto não tem morph map, e assim não se inventa formato.

### 12. Critic 23: os índices compostos são otimização prematura - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 277, 777-778.
* **Descrição:** a Critic pede índices compostos para consultas que lidam com centenas a poucos milhares de oportunidades.
* **Motivo e recomendação:** troque "cobertas pelos índices" por "aceitável para o volume esperado" e marque o volume como premissa (Critic 24). Não acrescente `(crm_pipeline_id, status, lost_at/won_at)`.

### 13. Critic 38 (dois `storeStage` simultâneos) reforça o achado 7 da Etapa 5 - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 260, 457, 801, 984.
* **Descrição:** a Critic pede `lockForUpdate` no funil.
* **Motivo e recomendação:** trocar o unique por um índice simples, como nas etapas da proposta, resolve os dois problemas (valores temporários e colisão) sem lock novo.

### 14. Apagar o diagrama de estados em vez de redesenhá-lo - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 351-361. Ligado a Comprehension 2 e Critic 15.
* **Descrição:** a linha 375 já diz que a matriz é a fonte. Um diagrama que repete a matriz é uma segunda fonte (espírito da D-03) e já diverge dela.
* **Motivo e recomendação:** remova o diagrama, ou deixe só as três setas de status, sem condições.

### 15. As correções de estrutura da Critic (16 a 19) aumentam o documento sem mudar o design - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 233-246, 648-766, 6-7.
* **Descrição e recomendação:**
  * **Critic 17:** pede uma linha por decisão e por item P. Corrija só os ponteiros errados (P13 e o título "Banco do tenant") e diga uma vez que os demais itens P aparecem citados no texto.
  * **Critic 19:** pede o trade-off em cada rejeição. O "Contra" de cada alternativa já mostra o trade-off. Corrija só a D, que é circular, e a J, e ponha o link do brief uma vez no início da seção.
  * **Critic 18:** pede renomear P2 a P23 para BP2 a BP23. Isso mexe no documento inteiro e o desalinha do brief. A legenda das linhas 6-7 já distingue `Pn` de `P-nn`; basta reforçá-la.
  * **Critic 16:** pede levar os riscos para Riscos. Um ponteiro basta.

### 16. Várias lacunas da Critic já estão resolvidas no Plano detalhado, que ela não leu - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** `addActivity` (1037); campos do `store`/`update` (999, 1002), ligado a Critic 8; `down()` que preenche o celular (1098), ligado a Critic 10; PHPDoc do `record` (974), ligado a Critic 35; chaves esperadas escritas no teste (1119), ligado a Critic 37.
* **Descrição:** o escopo da Critic foi 1-783, e esses pontos estão respondidos depois disso.
* **Motivo e recomendação:** suba uma frase para o Plano técnico, ou aponte para o item. No item 39, diga que o `UpdateCrmDealRequest` aceita só título, prioridade, data e contato. Não acrescente mecanismo. Isso segue o achado 8 da Etapa 5: o mesmo contrato não deve aparecer em mais lugares.

### 17. Algumas correções da Critic devem ser uma linha de regra, não código - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 392, 443-447, 371. Ligado a Critic 14 e 33.
* **Descrição e recomendação:**
  * **Critic 14 (taxa de conversão e exclusões):** escreva uma regra em uma linha, por exemplo "as fechadas excluídas não entram na conversão; risco aceito". Não restrinja a exclusão do Vendedor, porque isso mudaria a matriz e a P7.
  * **Critic 33 (`lost_note` na reabertura):** diga que a nota é descartada (a P21 já exclui campos comuns do histórico). Não guarde a nota em outro lugar.

### 18. Critic 36: o critério de dono válido deve ter uma só definição - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 501, 999, 1006.
* **Descrição:** o lookup `owners` define dono válido como "ativo, com `crm.deals.edit`", mas o `store` e o `transfer` conferem só `crm.deals.edit`.
* **Motivo e recomendação:** o `store`, o `transfer` e o lookup usam a mesma consulta (um scope ou um método do `CrmLookupService`), em vez de três versões da regra.

### 19. Mais achados que somem se o achado 4 da Etapa 5 (retirar `unlock`) for adotado - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out`
* **Trecho afetado:** 397, 422, 1009.
* **Descrição:** retirar o `unlock` resolve também a Comprehension 10 (sentido de `locked_reason` em `to_value` no `unlocked`) e parte da Critic 35 e do achado 8 da Etapa 5 (assinatura divergente).
* **Motivo e recomendação:** retire o `unlock`.

## Achados das Etapas 6 e 7 que não afetam o escopo

Corrigir estes achados não aumenta nem corta escopo, porque são de texto e de definição:
* **Comprehension 1 e Critic 20:** "trava" usada em dois sentidos.
* **Comprehension 5:** a escala do `conversion_rate`.
* **Comprehension 7:** o que o middleware faz e o valor do enum de cada cargo.
* **Comprehension 8, 12 e 13:** contagens, identificadores sem link e o comando da §8 que não está escrito.
* **Critic 13:** a J7 com IDs que existem nos dois tenants.
* **Critic 25 e 39 a 48:** estilo.

## Ordem sugerida de correção

Estas quatro correções, em cascata, resolvem vários achados de uma vez:

1. Achado 2: cortar a migration de `contacts`.
2. Achado 1: a policy responde só "quem".
3. Achado 8: um formato só de recusa.
4. Achado 19: retirar o `unlock`.

Com elas, cerca de 12 achados das Etapas 6 e 7 desaparecem ou encolhem, e o design fica menor. Depois disso, a decisão de escopo que sobra para o autor é o achado 10 (catálogos na 003).
