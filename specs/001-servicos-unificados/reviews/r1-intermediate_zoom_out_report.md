# Relatório de revisão Goldfish: Zoom Out intermediário (estágio 8)

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/001-servicos-unificados/design.md` (linhas 1-480)

O `design.md` ainda não incorpora as mitigações dos estágios anteriores. Este relatório avalia o design atual junto com as correções propostas nos relatórios r1 (zoom out, comprehension e critic). Os achados que esses relatórios já registraram não são repetidos aqui, exceto quando o revisor discorda da severidade.

## Status dos revisores

| Revisor | Status |
| --- | --- |
| `egm-zoom-out` | completed |

## Veredito

**O design se sustenta e é aprovado com ressalvas. Não há Blocker.**

- A causa raiz continua bem atacada: o catálogo existe em dobro e passa a ser um só.
- O desenho continua enxuto: um pivô do mesmo formato, o `ServiceCatalogService` reaproveitado e as migrations no padrão do CRM. Não há cache, fila nem abstração especulativa.
- O risco desta etapa está nas próprias mitigações. Os três relatórios somam cerca de 45 achados, e parte das correções propostas faria o documento e o código crescerem mais do que o problema pede.

O revisor conferiu estes pontos no código:
- `TenantPermissionService::applyRoleDefaults()` (`app/Services/TenantPermissionService.php:114-137`) dá ao Analista todas as permissões com prefixo `documents.`.
- As convenções (§3, linha 76) mandam migrations de dados usarem query builder.
- A migration `2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php` existe.

## Resumo por severidade

| Severidade | Quantidade |
| --- | --- |
| Blocker | 0 |
| Major | 2 |
| Minor | 5 |

## Achados (Blocker → Major → Minor)

### 1. As mitigações da premissa "só há dados de teste" competem entre si, e uma delas cria estado parcial. Severidade: Major
* **Lente do revisor:** `egm-zoom-out`
* **Escopo afetado:** linhas 31, 113, 120, 144, 183, 247 e 469-476
* **Descrição:** cada relatório propõe um mecanismo diferente:
  * o r1 zoom out (#7) propõe contar as linhas à mão antes do deploy;
  * o critic (#3) propõe que a migration de tenant aborte se houver dados, ou que um comando rode antes do deploy;
  * o critic (#1) pede uma seção sobre o período no meio do deploy.

  Abortar dentro da migration de tenant é a pior dessas opções. O `tenants:migrate` roda um tenant de cada vez. Quando um tenant aborta, a migration central já apagou as permissões e gravou `requires_modules`, e o código novo já está no ar. Esse tenant fica quebrado do mesmo jeito, e os anteriores já foram migrados. A salvaguarda cria justamente o estado parcial que o critic #1 quer evitar.
* **Justificativa e recomendação:** adotar um único mecanismo, a verificação **antes** do deploy. Contar as linhas de `billable_services`, `quote_billable_service` e `proposal_billable_service` em cada tenant (via `tenants:run` ou tinker) e seguir só se todas estiverem zeradas. Escrever esse passo uma vez, na ordem de deploy, e remeter a ele em Riscos e em Verificação. Não pôr lógica de aborto na migration.

### 2. O Analista perde o acesso ao catálogo, e a saída (b) do r1 esbarra na P-05. Severidade: Major (reafirmação)
* **Lente do revisor:** `egm-zoom-out`
* **Escopo afetado:** linhas 85, 136-142, 176-178 e 180-185
* **Descrição:**
  * **Severidade.** O r1 zoom out (#1) classificou o achado como Major, e o critic (#13) como Minor. Deve ficar em Major. É uma mudança de produto silenciosa para o cargo que monta os orçamentos, e o código a confirma em `applyRoleDefaults()`.
  * **A saída (b) do r1 esbarra na P-05.** O r1 diz que dar aos mesmos cargos a permissão equivalente em `services.services.*` "não fere a P-05". Mas a P-05 manda que, no tenant, permissões entrem "só pelo `TenantPermissionService`". Um `givePermissionTo` direto na migration contorna essa regra.
  * **A saída (c), sozinha, não basta.** O `applyRoleDefaults()` só roda no provisionamento, então ela só cobre tenants novos.
* **Justificativa e recomendação:** escolher uma destas saídas:
  * **(a)** aceitar a perda e registrá-la em Riscos e em J5, sem código;
  * **(b)** criar um método no `TenantPermissionService` que copie, cargo a cargo, `documents.billable_services.*` para `services.services.*`; a migration de tenant chama esse método antes de apagar as permissões antigas.

  Pela simplicidade, o revisor prefere (a). Em qualquer caso, J5 deve dizer qual cargo fica com o catálogo.

### 3. O período no meio do deploy se resolve com poucas linhas, sem roteiro de falhas. Severidade: Minor
* **Lente do revisor:** `egm-zoom-out`
* **Escopo afetado:** linhas 144 e 247
* **Descrição:** o brief (§6.4) respalda a seção pedida pelo critic (#1). Mas o conteúdo proposto é mais pesado do que esta feature pede: a ordem completa, o tratamento do intervalo, a falha por tenant, os jobs na fila e o resumo das decisões. Pôr a aplicação em modo de manutenção (`artisan down`) entre o `migrate` e o fim do `tenants:migrate` cobre as rotas HTTP. Segundo o revisor, o modo de manutenção também segura os jobs da fila, como o `AttachQuotePdfToProposalJob`. Isso não foi conferido na documentação.
* **Justificativa e recomendação:** criar a H3 "Migração de dados e compatibilidade", com 3 a 5 linhas:
  * o modo de manutenção durante as migrations;
  * a ordem `migrate` → `tenants:migrate` (a sincronização de permissões já é a migration 3);
  * a verificação do achado 1;
  * a remissão às decisões 1 e 3.

  Não criar um procedimento para cada tenant que falhar. Antes de citar os jobs da fila, confirmar na documentação do Laravel que o modo de manutenção os segura.

### 4. No rollback, só a saída "aceitar" é proporcional. Severidade: Minor
* **Lente do revisor:** `egm-zoom-out`
* **Escopo afetado:** linhas 113, 122, 183, 233 e 247
* **Descrição:** o critic (#2) é Major quanto ao texto, e o revisor concorda. Este achado trata só da forma da correção. O critic oferece três saídas: aceitar, fazer o `down()` copiar os dados de volta ou reavaliar a Alternativa G.
  * Copiar de volta exigiria recriar linhas de `billable_services` a partir de `services`. É um mapeamento inverso que só serviria ao rollback, ou seja, complexidade especulativa.
  * A Alternativa G custa uma segunda entrega inteira para cobrir uma janela de rollback curta.
* **Justificativa e recomendação:** escrever o efeito real nas linhas 183 e 247 ("orçamentos criados ou editados depois do deploy perdem os serviços no rollback") e registrar o aceite. Não adotar as outras duas saídas.

### 5. J4 concentra a complexidade nova, e a decisão de mantê-la deve ser explícita. Severidade: Minor
* **Lente do revisor:** `egm-zoom-out`
* **Escopo afetado:** linhas 79, 149-151, 164, 280, 295, 301, 342, 347 e 409
* **Descrição:** o r1 (#4) já sugeriu cortar J4, como opção. Somando o que os outros estágios encontraram, quase toda a complexidade nova da feature está em J4:
  * `includeIds` em `options()`;
  * a regra extra no `UpdateQuoteRequest`;
  * `is_available` no contrato;
  * o selo, a regra de não marcar de novo e o "selecionar todos" no `ServicePicker`;
  * o valor nulo na edição (critic #9);
  * a regra de "disponível" espalhada em vários pontos (r1 #5).

  A alternativa mais simples é manter o comportamento atual: a edição lista só os serviços disponíveis. O custo é de UX. Ao salvar, o serviço inativo sai do orçamento sem aviso, e o total muda.
* **Justificativa e recomendação:** o autor deve decidir de forma explícita e escrever o trade-off na decisão 2. Se mantiver J4, a rede de segurança é o bloqueio de J3 na Action. O resto deve seguir os padrões que já existem (`bankRule()`, `CatalogService::options`), como o r1 indicou.

### 6. Mitigações propostas que não devem entrar (YAGNI). Severidade: Minor
* **Lente do revisor:** `egm-zoom-out`
* **Escopo afetado:** linhas 36, 149, 166, 172 e 248
* **Descrição, justificativa e recomendação:**
  * **Busca no seletor (critic #12):** não há gargalo comprovado, e o seletor atual não tem busca. Basta uma linha dizendo se serviços de categoria inativa aparecem, de preferência com a mesma regra que o módulo Serviços já usa. Não criar filtro nem busca.
  * **Redirect de `/documents/billable-services/*` (critic #18):** registrar o 404 como aceito. Um redirect seria código a mais só para favoritos de uma tela que tem dados de teste.
  * **Exposição de preços (critic #5):** só registrar o aceite em Riscos. A linha 178 já justifica a decisão. Não criar permissão nova.

### 7. As correções de clareza devem remeter às fontes, sem repetir o conteúdo. Severidade: Minor
* **Lente do revisor:** `egm-zoom-out`
* **Escopo afetado:** linhas 1-8, 49, 85, 131-134 e 184
* **Descrição:** o relatório de compreensão pede que o design defina os códigos P-xx e D-xx (M1) e explique o modelo de módulos, planos e tenants (M4). Pela D-03 (fonte única), cada princípio mora num só lugar e é citado pelo ID. Definir cada código no design repetiria a constituição. Pelo mesmo motivo, um tutorial sobre o modelo de módulos traria texto descritivo para dentro do design.
* **Justificativa e recomendação:**
  * Para M1, pôr no cabeçalho um único link para `specs/constitution.md` e `docs/convencoes_de_desenvolvimento.md`.
  * Para M4, escrever antes das migrations um parágrafo de até três frases: qual tabela decide o acesso (`tenant_modules` ativo e sem `expires_at` vencido) e quando o `requires_modules` é conferido.

## Discordâncias de severidade com os relatórios anteriores

| Achado anterior | Severidade original | Severidade proposta | Motivo |
| --- | --- | --- | --- |
| Critic #13 | Minor | **Major** | É o mesmo problema do r1 zoom out #1 (achado 2). |
| Comprehension M1 | Major | **Minor** | Um link no cabeçalho resolve, e a D-03 favorece a remissão (achado 7). |
| Critic #1 | Major | Major (mantida) | A severidade está certa, mas a correção deve ser mínima (achado 3). |
| Critic #2 | Major | Major (mantida) | A severidade está certa, mas só a saída "aceitar" é proporcional (achado 4). |

As demais severidades estão adequadas. Os achados já registrados continuam válidos, entre eles:
* a contradição do `grep` (comprehension M3);
* a reativação de uma linha que já existe em `tenant_modules` (r1 #3 e critic #4);
* a migration de tenant que usa o model `Permission` (critic #10);
* o ramo morto no `ReceiptService` (critic #11).

## Arquivos de referência

- `/home/eduar/projects/sistema-pnet/specs/001-servicos-unificados/design.md`
- `/home/eduar/projects/sistema-pnet/app/Services/TenantPermissionService.php` (linhas 114-137)
- `/home/eduar/projects/sistema-pnet/specs/constitution.md` (P-05, D-03)
- `/home/eduar/projects/sistema-pnet/docs/convencoes_de_desenvolvimento.md` (§3, linhas 75-78)
- `/home/eduar/projects/sistema-pnet/specs/concepts_brief_integracao_crm.md` (§6.4, linha 286)
- `/home/eduar/projects/sistema-pnet/database/migrations/tenant/2026_10_28_100009_sync_crm_permissions_and_remove_contracts.php`
