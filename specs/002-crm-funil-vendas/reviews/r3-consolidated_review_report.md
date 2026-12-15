# Relatório consolidado da revisão (rodada 3)

**Alvo:** `specs/002-crm-funil-vendas/design.md` (1616 linhas, commit `5ebaf6b`). A faixa da especificação (FeatureRange) vai da linha 1 à 931, e a do plano de implementação (DetailedRange) da 932 à 1616.

**Modo:** relatório consolidado, com todas as etapas.

**Contexto dado aos revisores:**
- `specs/constitution.md`
- `docs/convencoes_de_desenvolvimento.md`
- `specs/violacoes-conhecidas.md`
- `docs/modulos/crm/overview.md`
- `specs/concepts_brief_integracao_crm.md`
- `specs/002-crm-funil-vendas/concepts_brief.md`
- `specs/002-crm-funil-vendas/reviews/r1-consolidated_review_report.md` e `r2-consolidated_review_report.md` (links do próprio documento)

A Etapa 6 leu só o documento.

## Relatórios de cada etapa

| Etapa | Relatório | Revisores | 🔴 | 🟡 | 🟢 |
| --- | --- | --- | --- | --- | --- |
| 5. Zoom Out inicial | `r3-zoom_out_report.md` | `egm-zoom-out` | 0 | 1 | 6 |
| 6. Compreensão | `r3-comprehension_report.md` | `egm-comprehension` | 0 | 3 | 11 |
| 7. Crítica | `r3-critic_report.md` | `egm-design`, `egm-structural`, `egm-style` | 2 | 9 | 27 |
| 8. Zoom Out intermediário | `r3-intermediate_zoom_out_report.md` | `egm-zoom-out` | 0 | 3 | 4 |
| 9. Prontidão para implementação | `r3-implementation_readiness_report.md` | `egm-implementation-readiness`, `egm-codebase-details`, `egm-style` | 2 | 24 | 45 |

Todos os revisores foram executados (status `completed`).

**Depois de juntar os achados repetidos:** 3 🔴 Blockers, 19 🟡 Majors e 8 🟢 grupos de Nits.

**Achado já resolvido, não reaberto:** o N1 da Etapa 5 (a coluna `crm_pipelines.code` só serve ao rollback) repete o N1 da r2, que o autor recusou (o `code` é a chave natural da semente, P20). Fica fora desta lista.

**Veredito:** a especificação não pode ser aprovada nesta rodada. Os 3 Blockers e os 19 Majors precisam ser resolvidos ou recusados com justificativa (§15).

**Leitura geral:**
- A r2 fechou os problemas de mecanismo apontados antes (policy de atividade, isolamento, motivo de perda).
- Os achados novos se concentram em três frentes:
  - **Privacidade da busca:** a correção B3 da r2 fechou só um dos dois caminhos.
  - **Estados que as regras novas da r2 deixaram em aberto:** etapa ou funil inativo, e o ciclo de vida do contato.
  - **Mecânica dos testes:** o `formRequest()` e o `createTenant()`.
- A Etapa 8 propõe saídas que tiram código em vez de acrescentar. Cada ação abaixo traz as duas opções.

Os IDs abaixo (B, A, N) valem só para esta rodada.

---

## 🔴 Blockers

### B1. A máscara somada à busca por documento exato ainda permite descobrir o CPF/CNPJ inteiro
- **Origem:**
  - Etapa 7: `egm-design-3-B1` e `egm-style-3-B1`;
  - Etapa 8: Z1.
- **Linhas:** 96, 300, 592, 597, 753, 908–914, 920, 1347, 1431, 1535 e 1570–1571.
- **Problema:**
  - A busca por nome devolve, para cada contato, o `document_masked`. Esse campo mostra os dígitos 4 a 9 do CPF e os dígitos 3 a 8 do CNPJ (`DocumentMaskHelper.php:17-18`).
  - Os 2 dígitos verificadores saem por cálculo. Sobram 1.000 candidatos por CPF e cerca de 100 por CNPJ de matriz.
  - A busca exata confirma o candidato certo, porque devolve o nome. No limite de 30 por minuto, um CPF sai em cerca de 33 minutos.
  - O documento afirma o contrário em três lugares:
    - "a máscara não permite reconstruir o documento" (597, 914 e 920);
    - a conta "10^9 combinações por prefixo" (753), que vale só para a enumeração às cegas;
    - a meta "sem expor o CPF/CNPJ completo" (96).
- **Opções:**
  - **(a) Tirar o `document_masked` do CRM** (Etapa 8, Z1).
    - A busca de contatos e o `contacts.store` devolvem só `{id, name, type}`.
    - O campo não tem consumidor: o próprio design diz que o campo de contato da tela é só o nome (598), e o `DealFormModal.vue` usa um texto.
    - Saem a dependência do `DocumentMaskHelper`, a metade "máscara" da Alternativa V e os asserts de máscara dos itens 45 e 50.
    - A linha 753 passa a dizer só que a busca exata confirma se um documento existe, com os limites de 30 e 10 por minuto.
  - **(b) Máscara só na busca exata** (Etapa 7).
    - A busca por nome não devolve dígitos, só o tipo.
    - O `document_masked` aparece só quando a pessoa digitou o documento completo.
    - Corrigir as frases e registrar a variante "máscara + busca exata" como alternativa rejeitada.
- **Nas duas opções:** corrigir as linhas 96, 597, 753, 914 e 920, e a conta da linha 753 ("10^9 CPFs possíveis", e não "por prefixo").

### B2. Os testes de Form Request e do controller falham como o plano os descreve
- **Origem:**
  - Etapa 9: `egm-codebase-details-3-B1` e `egm-implementation-readiness-3-M6`.
- **Linhas:** 940, 1560–1564 e 1572–1576.
- **Problema:**
  - **Validação.** O `formRequest()` (`tests/Pest.php:166-173`) não configura o redirector. Numa validação que falha, o resultado é um `Error`, e não uma `ValidationException`. O `AccountBalanceServiceTest.php:101-116` registra esse defeito, e todos os casos de Form Request do item 50 são de dados inválidos.
  - **Usuário.** O helper não configura o user resolver. Por isso, o `$request->user()` que o controller passa ao service é `null`, o que causa `TypeError` em `User $actor`.
  - **Modelo citado.** O `TenantDriveControllerTest` não usa esse padrão.
- **Correção:**
  - Nos casos de Form Request, usar um helper local no modelo do `RegistryProtocolRequestTest.php:22-41` (`setRedirector` e `setRouteResolver`, capturando `errors()`), ou alterar o `formRequest()` de `tests/Pest.php`, listando o arquivo como "alterar".
  - No `CrmHttpTest`, chamar `$request->setUserResolver(fn () => $user)`.
  - Nas rotas sem request (`win`, `reopen`, `destroy`), montar o request com `Request::create(...)`.
  - Trocar o modelo citado pelo `AuthTenantLoginRedirectTest.php:19-30`, e corrigir a linha 940.

### B3. As diferenças aceitas entre as atividades e o tipo TS estão erradas
- **Origem:**
  - Etapa 9: `egm-codebase-details-3-B2` e `egm-implementation-readiness-3-M10`.
- **Linha:** 1403.
- **Problema:** o `CrmActivity` de `Deal.ts:34-40` já tem `user_name` e `created_at`. As chaves que o `detail` acrescenta são `type_label`, `due_date`, `completed_at` e `user_id`. Um teste escrito pela lista atual falha.
- **Correção:** a lista de diferenças aceitas passa a ser `type_label`, `due_date`, `completed_at` e `user_id`.

---

## 🟡 Majors

### A1. Uma oportunidade pode ficar aberta numa etapa ou num funil inativo e sumir do quadro
- **Origem:**
  - Etapa 6: M2;
  - Etapa 7: `egm-design-3-M1`;
  - Etapa 8: Z3;
  - Etapa 9: `egm-implementation-readiness-3-M2` e `-N10`.
- **Linhas:** 74, 155, 164, 218, 471, 542, 547, 606–609, 1182, 1186 e 1233–1245.
- **Problema:**
  - **Reabrir.** A oportunidade volta "na mesma etapa", que pode estar inativa.
  - **Funil.** Desativar um funil com oportunidades abertas é permitido. Com a etapa, isso é recusado.
  - **Efeito.** Nos dois casos, a oportunidade aberta some do `board`, mas continua nas métricas e na lista. A invariante da linha 547 deixa de valer.
  - **Corrida.** O `moveToStage` lê a etapa de destino sem bloqueio, e o `toggleStageActive` conta as abertas sem bloquear.
- **Opções:**
  - **(a) Saída menor** (Etapa 8):
    - o `togglePipelineActive` recusa um funil com oportunidade aberta, como a etapa;
    - reabrir numa etapa inativa leva a oportunidade à primeira etapa ativa, gravando `stage_changed`;
    - reabrir num funil inativo é recusado com o erro que já existe em `crm_pipeline_id`;
    - sem bloqueios novos: a corrida vira uma linha em "Riscos".
  - **(b) Saída completa** (Etapa 7): a (a), mais `sharedLock` na etapa de destino (`store`, `moveToStage`, `changePipeline`) e bloqueio da etapa no `toggleStageActive`.
  - **(c) Recusar a reabertura** com um código novo (`inactive_stage`), sem realocar.
- **Nas três opções:** a regra entra na matriz, e um caso entra na J2 ou na J8 e no item 33.

### A2. Excluir uma etapa pode deixar o funil sem nenhuma etapa ativa
- **Origem:**
  - Etapa 6: Nit "funil sem etapa ativa";
  - Etapa 9: `egm-implementation-readiness-3-M3`.
- **Linhas:** 546–547, 1185, 1201 e 1207.
- **Problema:** o `deleteStage` recusa só "a última etapa do funil". Excluir a única etapa ativa deixa o `store` e o `changePipeline` sem etapa, e o `null` cai no `Throwable` genérico.
- **Correção:**
  - O `deleteStage` recusa também a última etapa **ativa**, com "O funil precisa ter ao menos uma etapa ativa.".
  - O `store` e o `changePipeline` lançam `ValidationException` em `crm_pipeline_id` quando o funil não tem etapa ativa.
  - Dois casos entram no item 34.

### A3. O ciclo de vida do contato: beco sem saída, limpeza fora da transação e troca de contato
- **Origem:**
  - Etapa 6: Nit "contatos órfãos";
  - Etapa 7: `egm-design-3-M3` e `egm-style-3-M3`;
  - Etapa 8: Z2;
  - Etapa 9: `egm-codebase-details-3-M8` e `egm-implementation-readiness-3-N2`, `-N12` e `-N14`.
- **Linhas:** 271, 477, 574, 586, 921, 1204, 1205, 1279 e 1438.
- **Problema:** a decisão da r2 A6 (o `CrmDealService::delete` chama o `deleteIfOrphaned()` depois do commit) cria três problemas:
  - **Beco sem saída.**
    - Um contato do cadastro rápido, excluído pelo CRM, não pode ser recriado: o `storeQuick` recusa e manda pedir ao Cadastros, mas quem excluiu foi o CRM.
    - O Cadastros não lista contato sem papel, então não tem como restaurá-lo.
  - **Fora da transação.** Os precedentes (`ClientService.php:63`, `EmployeeService.php:71` e `SupplierService.php:69`) chamam o `deleteIfOrphaned()` dentro da transação.
  - **Troca de contato.** O `update` troca o `contact_id`, e o contato anterior fica retido.
  - **Ganho nulo.** O `deleteIfOrphaned()` faz soft delete, então os dados pessoais continuam no banco. O ganho de P-08 é nulo, e a frase "não fica retido sem finalidade" diz mais do que o mecanismo faz.
- **Opções:**
  - **(a) O CRM não chama o `deleteIfOrphaned()`** (Etapa 8, Z2).
    - Uma frase diz que o contato permanece.
    - A recusa do `storeQuick` passa a valer só para contatos que o Cadastros excluiu, e a mensagem fica verdadeira.
    - O `orWhereHas('crmDeals')` do `hasRemainingRoles()` continua.
    - Saem casos dos itens 32 e 45, e a frase de NFR da linha 921.
  - **(b) Manter a limpeza, dentro da transação.**
    - O `deleteIfOrphaned()` roda dentro da transação, também no contato anterior quando o `update` troca o contato.
    - O `storeQuick` restaura um contato excluído que não tem papel.
  - **(c) Manter como está** e registrar o beco sem saída e a troca de contato em "Riscos", com a saída real descrita.
- **Nas três opções:** corrigir o texto das linhas 586 e 921 para "excluído logicamente (soft delete)".

### A4. O contrato com a 003 não traz o nome da etapa nem o do funil
- **Origem:** Etapa 7: `egm-design-3-M2`.
- **Linhas:** 74, 218 e 606–614.
- **Problema:** as oportunidades trazem só os IDs, e `stages` e `pipelines` trazem só os ativos (do funil escolhido ou do padrão). A J8 promete que as fechadas mostram o nome de uma etapa desativada, e o contrato não entrega esse dado.
- **Correção:**
  - `stage_name` e `pipeline_name` em cada oportunidade da `list` e do `detail`, lidos sem o filtro de `is_active`.
  - O `board` fica só com os IDs (Etapa 8).
  - O teste da J8 confere o nome de uma etapa inativa.

### A5. O ciclo de vida dos catálogos não segue o `CatalogService` e não registra a escolha
- **Origem:** Etapa 5: M1. Etapa 8: Z3.
- **Linhas:** 305, 313–323, 536–553, 652–665, 754, 1154 e 1175–1193.
- **Problema:**
  - O `app/Services/CatalogService.php` (soft delete, `restore`, contagem "Em uso" e `options()`) é o padrão dos catálogos de Documentações, e o brief o citava (`concepts_brief.md:100`).
  - O design cria um ciclo próprio (`is_active` e exclusão física) sem citar o `CatalogService` nem dizer por que não o segue.
- **Opções:**
  - **(a) Adotar soft delete** no modelo do `CatalogService`, revertendo a r2 A5 (a).
  - **(b) Manter o desenho e registrar a "Alternativa W"**, com o motivo da rejeição:
    - uma etapa excluída por soft delete com uma oportunidade aberta apontando para ela é o mesmo caso da A1;
    - o `CatalogService` usa IDs `string`, sem transação, sem `is_default` e sem ordem com bloqueio;
    - a P11 e a r2 A5 ficam valendo.
- **Observação:** a Etapa 8 recomenda a (b). A (a) não reduz o problema da A1.

### A6. O plano não diz como conferir permissão sem lançar exceção
- **Origem:** Etapa 9: `egm-codebase-details-3-M3` e `egm-implementation-readiness-3-M1`.
- **Linhas:** 1038, 1200, 1250–1258 e 1419–1426.
- **Problema:**
  - Com `hasPermissionTo()`, uma permissão que não existe no tenant lança `PermissionDoesNotExist`.
  - Os tenants do `CrmTenantIsolationTest` saem do `createTenant()` sem seed (`SeedTenantDatabaseJob.php:45-49`), sem cargos nem permissões. O `board`, o `detail` e a `WinCrmDealAction` lançariam exceção.
- **Correção:**
  - `$user->checkPermissionTo(...)` no `scopeVisibleTo`, em todas as abilities e no `store`, como o `ProposalPolicy.php:18-79`.
  - Um `CrmDeal::isVisibleTo(User)`, no molde do `Proposal.php:120-151`.
  - O item 44 cria o usuário em cada tenant e ganha o caso "usuário sem nenhuma permissão `crm.*` vê só as próprias, sem exceção".

### A7. A permissão da rota e a ability da policy formam duas camadas sem regra escrita
- **Origem:**
  - Etapa 5: N4;
  - Etapa 6: M3 e Nit "`reopen` separada";
  - Etapa 8: Z4.
- **Linhas:** 429, 431–445, 517, 632–651, 1250–1258 e 1317–1321.
- **Problema:**
  - A regra efetiva é a permissão da rota mais a ability, e isso não está escrito.
  - A linha 445 diz que incluir atividade "exige só ver", mas a rota exige `crm.deals.edit`.
  - O `delete` repete `crm.deals.delete` e o `transfer` repete `crm.deal_owners.edit`, que as rotas já exigem.
  - O `reopen` é idêntico ao `update`.
- **Opções:**
  - **(a) Simplificar a policy** (Etapa 8).
    - Ficam `view`, `update`, `updateActivity` e `deleteActivity`.
    - O `delete` e o `reopen` usam `update`; o `transfer` e o `addActivity` usam `view`.
    - A matriz ganha a frase "a regra efetiva é a permissão da rota mais a ability".
  - **(b) Manter as abilities**, acrescentar essa frase e dizer por que o `reopen` e o `delete` são separados.
- **Nas duas opções:** corrigir a linha 445.

### A8. A contagem das métricas diverge: quatro, cinco ou outro conjunto
- **Origem:**
  - Etapa 6: M1;
  - Etapa 7: `egm-style-3-M2` e `egm-structural-3-N9`.
- **Linhas:** 97, 129 e 520–530.
- **Problema:**
  - As Metas listam cinco campos, entre eles "ganhas no mês" (uma contagem).
  - A tabela de Métricas traz `closed_deals_count` e não traz essa contagem.
  - As Não-metas falam em "quatro métricas".
- **Correção:** a tabela de "Métricas" é a fonte. As Metas passam a citar os mesmos cinco campos ("quatro métricas e o denominador da conversão"), e as Não-metas dizem "além dos cinco campos de 'Métricas'".

### A9. As séries R1–R4 e r1/r2 diferem só pela caixa, e a legenda não define nenhuma das duas
- **Origem:** Etapa 7: `egm-structural-3-M1` e `egm-style-3-M1`.
- **Linhas:** 6, 8–15, 38, 242, 296–307 e 843–914.
- **Correção:**
  - A legenda ganha duas entradas: "`R1` a `R4`, em maiúscula, são as revisões do `concepts_brief.md`" e "r1, r2 e r3, em minúscula, são as rodadas de revisão deste documento, em `reviews/`".
  - A legenda também lista "decisão n", `Jn` e "item n".
  - A pasta `reviews/` sai da lista de IDs.

### A10. O limite que garante o `int` não cobre o preço do catálogo nem a soma
- **Origem:**
  - Etapa 6: Nit "cabe em int";
  - Etapa 7: `egm-style-3-N14`;
  - Etapa 8: Z6;
  - Etapa 9: `egm-codebase-details-3-M6` e `egm-implementation-readiness-3-N13`.
- **Linhas:** 344, 405, 1163, 1213, 1453–1454 e 1459.
- **Problema:**
  - Sem `unit_price`, o service usa o `sell_value`, que não tem `max` (`StoreProductRequest.php:32`, `StoreServiceRequest.php:31`).
  - O `total_value` soma linhas sem limite, e cerca de 10 linhas no teto passam do `PHP_INT_MAX`.
- **Opções:**
  - **(a) Baixar o máximo** de `unit_price` e `discount` para 10^9 centavos (R$ 10 milhões) (Etapa 8). O bruto da linha fica em cerca de 10^14, e a soma só estoura com mais de 90 mil linhas. Com isso, o `sell_value` acima do limite é recusado no service, em `unit_price`.
  - **(b) Manter os limites** e acrescentar duas defesas: recusar um `sell_value` acima do limite e limitar os itens (`items` com `max:100`) ou conferir a soma antes de gravar.
- **Nas duas opções:** o texto das linhas 344 e 405 dá a conta uma vez, e o item 32 ganha os casos.

### A11. Os casos de tenant do `CrmPermissionsTest` não ligam o módulo CRM
- **Origem:** Etapa 9: `egm-codebase-details-3-M4`.
- **Linhas:** 939 e 1129–1134.
- **Problema:** sem uma linha ativa do módulo `crm` em `tenant_modules`, o `forTenant(tenant())` devolve `[]`, e os casos novos falham.
- **Correção:** os casos de tenant (menos o "sem o módulo CRM") inserem antes a linha do módulo, como o `CrmPermissionsTest.php:65-72`. A regra da linha 939 passa a citar o `crm`.

### A12. O teste da Fase 1 depende de uma permissão que só nasce na Fase 2
- **Origem:** Etapa 9: `egm-codebase-details-3-M5` e `egm-implementation-readiness-3-M8`.
- **Linhas:** 1092 e 1094.
- **Problema:** na Fase 1, a `crm.deals.edit` não existe. Depois da Fase 2, ela existe, e os cargos padrão já a têm.
- **Correção:** escrever o setup no item 17.
  - Casos positivos: `Permission::findOrCreate('crm.deals.edit', 'web')`.
  - Caso "sem a permissão": usuário sem cargo ou Financeiro.
  - Caso "tenant sem a permissão": apagar a permissão e chamar `forgetCachedPermissions()`.

### A13. As buscas e as ordenações deixam decisões em aberto
- **Origem:**
  - Etapa 9: `egm-codebase-details-3-M7`;
  - Etapa 9: `egm-implementation-readiness-3-M9` e `-N5`.
- **Linhas:** 593–594, 1335–1349 e 1478.
- **Problema:**
  - A busca de itens não define a coluna, o `LIKE`, a ordem nem o caso de módulo inativo.
  - A busca de donos corta em 20, sem filtro e sem ordem.
  - Faltam as ordens de `histories` e da `list`.
- **Correção:**
  - **Itens:** `name LIKE %q%`, ordenado por `name`, até 20, e lista vazia com o módulo inativo. O `Product` ganha `scopeOrdered()` (item 11), ou a ordem fica explícita.
  - **Donos:** **(a)** `owners(?string $q, Tenant)`, com um `CrmOwnerLookupRequest` e filtro por `name`; ou **(b)** sem limite só nessa busca. Nas duas, ordenar por `name`.
  - **Ordens:** `histories` crescente por `created_at` e `id`; `list` por `created_at desc`; buscas de contato por nome.

### A14. Faltam a exceção e a mensagem de três recusas de catálogo
- **Origem:** Etapa 9: `egm-implementation-readiness-3-M4` e `egm-style-3-P-M5`.
- **Linhas:** 1154, 1181, 1185, 1187 e 1303.
- **Problema:** faltam o `setDefault` de um funil inativo, a lista errada no `reorderStages` e a última etapa no `deleteStage`. As oito mensagens atuais estão numa frase só.
- **Correção:**
  - Uma tabela "Método | Recusa | Exceção | Mensagem" no item 23.
  - "Um funil desativado não pode ser o padrão." (`CrmCatalogRefusalException`).
  - "Informe todas as etapas do funil, sem repetir." (`ValidationException` em `stage_ids`).
  - "O funil precisa ter ao menos uma etapa ativa." (ver A2).

### A15. Reverter e reaplicar a migration de tenant deixa os padrões de cargo errados
- **Origem:** Etapa 9: `egm-implementation-readiness-3-M5`.
- **Linhas:** 1110, 1114–1120 e 1607.
- **Problema:**
  - O `down()` não tira as concessões de `crm.deals.view` e `crm.pipelines.view` que o `applyCrmRoleDefaults` deu.
  - Ao reaplicar, os cargos já têm uma `crm.*` e não recebem nada. Gestor e Vendedor ficam sem `create`, `edit` e `delete`.
  - A Verificação manda fazer esse ciclo sem conferir os cargos.
- **Opções:**
  - **(a)** o `down()` também apaga essas linhas de `role_has_permissions` (só ambiente local, linha 738), e a Verificação confere as 6 permissões do Vendedor;
  - **(b)** registrar o comportamento em "Riscos" e tirar o "aplicadas de novo" da Verificação.

### A16. As factories do CRM não dizem em que funil e etapa a oportunidade nasce
- **Origem:** Etapa 9: `egm-implementation-readiness-3-M7`.
- **Linhas:** 1061–1068, com efeito em 1405–1407 e 1424.
- **Problema:** se a factory criar um funil novo, o `board(User, null)` usa o padrão e não mostra nada, e os casos do quadro passam sem testar.
- **Correção:**
  - O `CrmDealFactory` usa o funil `code = default` e a primeira etapa ativa, e tem um estado `inPipeline(CrmPipeline)`.
  - O `CrmStageFactory` gera `order` sequencial, `color` `#64748b` e `probability` 50.
  - O estado `lost()` cria um motivo de factory, que não é de sistema.

### A17. Os tipos de `quantity` e das datas não estão fixados entre request, service e contrato
- **Origem:** Etapa 9: `egm-implementation-readiness-3-M11`.
- **Linhas:** 612, 1159–1163, 1213–1215 e 1452.
- **Problema:**
  - O `lineGross` espera string, mas o request entrega float ou int, e o valor gravado vem como `"1.50"`.
  - No contrato, `quantity` sai como string, e o TS declara `number`.
  - O formato das datas não está fixado.
- **Correção:**
  - O request normaliza em `prepareForValidation`, ou o service, com `number_format((float) $q, 2, '.', '')`.
  - No contrato, `quantity` vai como `(float)` e entra nas diferenças da 003.
  - As datas vão em `Y-m-d`, e os timestamps em ISO-8601.

### A18. O plano afirma coisas que o código não sustenta
- **Origem:** Etapa 7: `egm-style-3-N2` e `-N3`. Etapa 9: `egm-style-3-P-M1` a `-P-M4`, `-P-M6` e `-P-M7`.
- **Linhas:** 476, 562–563, 1042, 1219, 1221, 1299, 1369, 1535, 1537, 1599 e 1601.
- **Correção:**
  - **1219 e 476:** "o único chamador previsto é a `proposta-no-funil`", no lugar de "hoje".
  - **562 e 563:** "entregue com testes", no lugar de "pronto e testado".
  - **1369:** o bloco do e-mail vai para o "Por quê" e cobre só os contatos criados pelo cadastro rápido.
  - **1299:** o service lança `CrmCatalogRefusalException`; o `warning` é do controller.
  - **1535:** o JSON é descrito por chaves, e não por um array literal.
  - **1042, 1221 e 1537:** "Por quê" com justificativa de verdade.
  - **1599 e 1601:** "só com autorização do autor".

### A19. A especificação afirma sem evidência e usa "motivo" em dois sentidos
- **Origem:** Etapa 7: `egm-style-3-M4` e `-M5`.
- **Linhas:** 170, 216, 298, 482, 491 e 842.
- **Correção:**
  - **298:** o savepoint é citado com a fonte (`ManagesTransactions::createSavepoint`, com arquivo e linha).
  - **298 e 842:** a explicação do `run` aninhado fica só na Alternativa K.
  - **170:** "travada: <`locked_reason`>".
  - **216:** "a mensagem da recusa", no lugar de "o motivo".

---

## 🟢 Nits (por grupo)

### N1. Estrutura da especificação
- **Origem:** Etapa 7: `egm-structural-3-N1` a `-N9`.
- **Riscos:** formato único (*Impacto:*, e *Mitigação:* ou *Risco aceito:*), e "Premissa do autor" encaixada no esquema.
- **Matriz:** a legenda cobre "—" e "idem".
- **Diagrama do fluxo:** bordas alinhadas, um só `CrmDealQueryService` e a leitura ligada direto ao banco.
- **Organização das seções:**
  - "Riscos" sobe para H2, ao lado de "Requisitos não-funcionais";
  - "O que pesa contra fazer assim" sai de "O problema".
- **Referências cruzadas:** com o título completo (ou âncora).
- **Alternativas:**
  - os rótulos de rejeição ganham uma forma só, e a diferença entre "autor" e "brainstorm" é explicada;
  - as alternativas citam a rodada com link;
  - os títulos passam a ser "Alternativa X: …".
- **Jornadas:** "Então:" com um sub-item por resultado.
- **Listas:** um só marcador.

### N2. Escrita da especificação
- **Origem:** Etapa 7: `egm-style-3-N1` a `-N13`.
- **Definições:** "campos comuns".
- **Calibração:**
  - "o volume esperado torna o conflito raro" (905);
  - o gatilho da linha 757.
- **Rótulos das alternativas:**
  - "Motivo da rejeição: Rejeitada pelo autor.";
  - a razão repetida na Alternativa J.
- **Clareza:**
  - o `handleBySystem` em sub-bullets;
  - os parágrafos das linhas 271 e 586 em bullets;
  - "direto" → "diretamente";
  - as miudezas das linhas 6, 8, 15, 61, 64, 557 e 754.

### N3. Escrita do plano
- **Origem:** Etapa 9: `egm-style-3-P-N1` a `-P-N20`.
- **Tabelas e mensagens:**
  - a nota da célula da mensagem do `not_deletable`;
  - a pontuação das mensagens de sucesso contra a §7 ("!"), ou o desvio declarado.
- **Termos e referências:**
  - "olha" → "consulta";
  - os títulos citados por inteiro;
  - "sem V8 e V9" explicado;
  - "o Gate" numa forma só;
  - "Ganho" em minúscula.
- **Valores e resultados:**
  - "perto de 10^18" com números;
  - "não encontrado" → `ModelNotFoundException`.
- **Consistência:**
  - a notação de "run + transaction";
  - numeral e extenso.
- **Itens e rotas:**
  - o `lookups.owners` entra na lista de rotas sem request;
  - os nomes dos casos citados no item 15;
  - as repetições dos itens 46, 50 e 51–53.

### N4. Precisão das referências ao código
- **Origem:** Etapa 9: `egm-codebase-details-3-N1` a `-N10` e `egm-implementation-readiness-3-N1`.
- **Referências que não batem:**
  - **1119:** a linha certa é a 38;
  - **582 e 1366:** o `ApplicantService` grava o telefone no celular sem `??`;
  - **1187:** o `StageService::moveTo` só compartilha o bloqueio.
- **Reuso:**
  - o `storeQuick` reusa o `findTrashedByDocument()`;
  - o item 18 cita como modelo a `2026_10_28_100002_seed_crm_module_and_permissions.php:71-90`;
  - os testes usam o `userWithRole()`.
- **Implementação:**
  - **1053:** o escopo devolve `Builder` e agrupa o `whereHas`/`orWhereHas` num closure, para não anular os filtros de `status` e soft delete;
  - os helpers de teste ganham nomes próprios, sem redeclaração;
  - os IDs ganham `->whereNumber(...)` nas rotas, ou `string $id`.

### N5. Lacunas menores de prontidão
- **Origem:** Etapa 9: `egm-implementation-readiness-3-N3` a `-N9`, `-N11` e `-N15`.
- **Controllers:**
  - relançar a `ModelNotFoundException` (404) junto com a `ValidationException`;
  - uma coluna de mensagem de erro na tabela do item 47;
  - os caminhos dos controllers no título do item 47.
- **Testes:**
  - `travelTo` no teste do mês, e a borda dos 90 dias fixada;
  - o `createTenant()` registrado como afastamento da §11, ou trocado pelo padrão do `TenantPermissionServiceTest`;
  - o `CrmRoutesTest` confere o `RedirectProposalRestrictedUsersMiddleware`.
- **Comportamento:** o `board` com um funil inexistente ou inativo (404 ou funil padrão).

### N6. Design: pontos sem mecanismo novo
- **Origem:** Etapa 7: `egm-design-3-N1` a `-N4`. Etapa 8: Z7.
- **Contrato com a integração:** dizer que a autorização das chamadas diretas é de quem chama.
- **Alternativas L e M:** uma frase sobre `CHECK` e FK composta (sem precedente no projeto), sem DDL novo.
- **Linha 476:** citar a recusa `locked` do `lock` numa oportunidade já travada (já está no item 28).
- **Dono implícito:** uma frase dizendo que um cargo com `crm.deals.create` e sem `crm.deals.edit` é uma configuração aceita.

### N7. Simplificações menores
- **Origem:** Etapa 5: N2, N3, N5 e N6. Etapa 8: Z5.
- **`reorderStages`:** tirar o "como o `StageService::moveTo`", ou copiar o formato dele (uma etapa e a posição de destino).
- **`toggle-active`:** passar a receber o estado desejado (`setActive(int $id, bool $active, Tenant)`, como o `ClientService`), em vez de inverter.
- **Repetições:** as regras repetidas (a ordem das checagens, "a policy não olha", "não há `unlock`" e as chaves de erro) ficam num só lugar.
- **`CrmHttpTest`:** fica só com o que é regra (a ligação entre a policy e o `catch`, e o JSON do `contacts.store`). O item 50 diz que os asserts de formato podem mudar na 003.
- **Seeder:** chama os services (`CrmDealService::store`, `WinCrmDealAction` e `CrmActivityService::store`) em vez de gravar o `total_value` à mão.

### N8. Compreensão para quem não leu o brief
- **Origem:** Etapa 6: Nits.
- **IDs do brief:**
  - P18 aparece com dois sentidos;
  - "as atividades (P22)" no item 29 parece errado;
  - uma frase por ID, ou um mini-glossário, para "integração A3/B13" e as decisões.
- **Domínio:** duas frases definindo proposta, orçamento e calculadora.
- **Contradições:**
  - "Se nenhum funil for o padrão" (620) contra "só um" (75): retirar ou explicar;
  - o risco da linha 747 contra a Alternativa H (818), sobre a troca de plano;
  - "Quem tem também `crm.all_deals.edit`" (92) sugere que é preciso ter as duas;
  - o item 34 cita a ordem das recusas ao contrário do item 26.

---

## Matriz de rastreio

| Achado bruto | Ação |
| --- | --- |
| Etapa 5 M1 | A5 |
| Etapa 5 N1 | resolvido na r2 (recusado), não reaberto |
| Etapa 5 N2, N3, N5, N6 | N7 |
| Etapa 5 N4 | A7 |
| Etapa 6 M1 | A8 |
| Etapa 6 M2 | A1 |
| Etapa 6 M3 | A7 |
| Etapa 6 Nit "IDs do brief", "dependem do brief", "proposta/orçamento", "funil padrão", "risco × Alternativa H", "quem tem também", "ordem do item 34" | N8 |
| Etapa 6 Nit "funil sem etapa ativa" | A2 |
| Etapa 6 Nit "cabe em int" | A10 |
| Etapa 6 Nit "contatos órfãos" | A3 |
| Etapa 6 Nit "`reopen` separada" | A7 |
| `egm-design-3-B1` | B1 |
| `egm-design-3-M1` | A1 |
| `egm-design-3-M2` | A4 |
| `egm-design-3-M3` | A3 |
| `egm-design-3-N1` a `-N4` | N6 |
| `egm-structural-3-M1` | A9 |
| `egm-structural-3-N1` a `-N8` | N1 |
| `egm-structural-3-N9` | A8 e N1 |
| `egm-style-3-B1` | B1 |
| `egm-style-3-M1` | A9 |
| `egm-style-3-M2` | A8 |
| `egm-style-3-M3` | A3 |
| `egm-style-3-M4`, `-M5` | A19 |
| `egm-style-3-N2`, `-N3` | A18 |
| `egm-style-3-N1`, `-N4` a `-N13` | N2 |
| `egm-style-3-N6` | B1 |
| `egm-style-3-N14` | A10 |
| Etapa 8 Z1 | B1 |
| Etapa 8 Z2 | A3 |
| Etapa 8 Z3 | A1 e A5 |
| Etapa 8 Z4 | A7 |
| Etapa 8 Z5 | N7 |
| Etapa 8 Z6 | A10 |
| Etapa 8 Z7 | N6 |
| `egm-codebase-details-3-B1` | B2 |
| `egm-codebase-details-3-B2` | B3 |
| `egm-codebase-details-3-M3` | A6 |
| `egm-codebase-details-3-M4` | A11 |
| `egm-codebase-details-3-M5` | A12 |
| `egm-codebase-details-3-M6` | A10 |
| `egm-codebase-details-3-M7` | A13 |
| `egm-codebase-details-3-M8` | A3 |
| `egm-codebase-details-3-N1` a `-N9` | N4 |
| `egm-codebase-details-3-N10` | N3 |
| `egm-implementation-readiness-3-M1` | A6 |
| `egm-implementation-readiness-3-M2` | A1 |
| `egm-implementation-readiness-3-M3` | A2 |
| `egm-implementation-readiness-3-M4` | A14 |
| `egm-implementation-readiness-3-M5` | A15 |
| `egm-implementation-readiness-3-M6` | B2 |
| `egm-implementation-readiness-3-M7` | A16 |
| `egm-implementation-readiness-3-M8` | A12 |
| `egm-implementation-readiness-3-M9` | A13 |
| `egm-implementation-readiness-3-M10` | B3 |
| `egm-implementation-readiness-3-M11` | A17 |
| `egm-implementation-readiness-3-N1` | N4 |
| `egm-implementation-readiness-3-N2`, `-N12`, `-N14` | A3 |
| `egm-implementation-readiness-3-N3` a `-N9`, `-N11`, `-N15` | N5 |
| `egm-implementation-readiness-3-N5` | A13 |
| `egm-implementation-readiness-3-N10` | A1 |
| `egm-implementation-readiness-3-N13` | A10 |
| `egm-style-3-P-M1` a `-P-M4`, `-P-M6`, `-P-M7` | A18 |
| `egm-style-3-P-M5` | A14 |
| `egm-style-3-P-N1` a `-P-N20` | N3 |
