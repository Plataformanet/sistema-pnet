# Relatório de Revisão Goldfish: Zoom-Out (Simplicidade e Escopo)

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md` (linhas 1-1231)

## Status dos revisores

| Revisor | Status |
| --- | --- |
| `egm-zoom-out` (instância A) | completed |
| `egm-zoom-out` (instância B) | completed |

Rodaram duas instâncias independentes da mesma lente, para achar mais problemas. Os achados repetidos entre elas foram fundidos. Quando as duas deram severidades diferentes, o relatório diz qual ficou e por quê.

**Resumo:** 0 Blocker, 5 Major, 9 Nit.

**Contexto (item 0 do padrão):** as duas instâncias aprovam. O documento diz o que constrói e por quê, e ataca a causa: falta backend, e a cadeia de integração depende dele.

---

## Achados priorizados (Blockers -> Major -> Nits)

### 1. A trava é conferida na policy e no service, e as duas checagens dão respostas diferentes - Severidade: Major
* **Lente do revisor:** `egm-zoom-out` (A e B)
* **Trecho afetado:**
  * J4 (linhas 154-165);
  * matriz de estados (linhas 369-375);
  * "Visibilidade" (linha 430);
  * `isDeletable()` (linhas 473 e 879);
  * `CrmActivityService` (linhas 398 e 1019);
  * item 27, `CrmDealPolicy` (linhas 1031-1040);
  * `CrmDealQueryService::detail` (linha 1085);
  * item 40 (linhas 1164-1167).
* **Descrição da divergência:**
  * As abilities `update` e `delete` da `CrmDealPolicy` negam a ação numa oportunidade travada.
  * O service e as Actions recusam de novo, dentro da transação, com `lockForUpdate` e `CrmDealTransitionException(locked)`.
  * O `isDeletable()` (`! isLocked()`) é uma terceira checagem.
  * O controller chama `Gate::authorize` antes do service. Por isso, na rota, editar, mover ou excluir uma oportunidade travada termina num 403 genérico, e não na mensagem que a J4 promete: "Esta oportunidade está travada: <motivo>.". Essa mensagem só aparece nos testes que chamam o service direto.
  * A reabertura não tem ability na policy.
  * A regra de "quem" também está espalhada:
    * a autoria das atividades é conferida no service, que lança `AuthorizationException`, mas o teste dela fica no `CrmDealPolicyTest`;
    * o `detail` chama a policy por dentro;
    * isso contradiz a linha 430, que põe a autorização no controller.
* **Motivo e recomendação:**
  * A regra tem mais de uma fonte, risco que o próprio brief apontou (B5). A 003 herdaria a dúvida sobre qual checagem dispara primeiro.
  * Escolha uma divisão:
    * **(a)** a policy responde só "quem": dono, `crm.all_deals.view` e as permissões. O service e as Actions respondem "em que estado": status e trava, com o código de recusa. O requisito "trava na policy e no service" é registrado assim: a policy deixa o estado para o service.
    * **(b)** a trava fica também na policy, com `Response::deny()` levando a mesma mensagem de `CrmTransitionRefusalEnum::locked`, e a J4 passa a dizer que a recusa vem como 403 com essa mensagem.
  * Nos dois casos:
    * passe a autoria das atividades para as abilities `updateActivity` e `deleteActivity`, chamadas no controller;
    * tire a chamada da policy de dentro do `detail`;
    * alinhe a J4, a matriz e o item 27;
    * acrescente ao `CrmHttpTest` (item 43) um caso de rota com oportunidade travada.

### 2. A migration que torna `contacts.cell_phone` anulável pode ser evitada com o padrão que já existe - Severidade: Major
* **Lente do revisor:** `egm-zoom-out` (A e B)
* **Trecho afetado:**
  * "Cadastro rápido de contato" (linhas 485-491);
  * Riscos (linha 645);
  * item 34 (linhas 1093-1099);
  * item 38 (linha 1132);
  * Verificação (linha 1223).
* **Descrição da divergência:**
  * Para o cadastro rápido não pedir celular, o design muda o schema de uma tabela do módulo Cadastros. Isso traz junto:
    * um `down()` que reescreve dados;
    * tipos TS que passam a receber `null`, com a correção adiada para a 003;
    * um risco registrado;
    * testes extras.
  * O repositório já cria contato sem celular próprio copiando o telefone:
    * `app/Services/ApplicantService.php:56-63` (`'cell_phone' => $data['phone']`);
    * `app/Services/SellerService.php:43-50` (`'cell_phone' => $data['phone'] ?? ''`).
  * Essa alternativa não aparece em "Alternativas avaliadas".
* **Motivo e recomendação:**
  * O design muda a estrutura de outro módulo para uma conveniência de formulário, ignorando um padrão consolidado.
  * Faça o `storeQuick` gravar `cell_phone = cell_phone ?? phone` e retire o item 34, o risco da linha 645 e os testes que só existem por causa dele.
  * Se a migration ficar, registre a alternativa "copiar o telefone" e o motivo de rejeitá-la.

### 3. A máscara de CPF/CNPJ reinventa o `DocumentMaskHelper` e não segue a regra dele - Severidade: Major
* **Lente do revisor:** `egm-zoom-out` (A e B)
* **Trecho afetado:** "Buscas (P13)" (linhas 495-503); item 33 (linha 1090); item 38 (linha 1129).
* **Descrição da divergência:**
  * O design cria uma máscara própria, que mostra só os 4 últimos dígitos (`***.***.*89-01`).
  * O projeto já tem `App\Support\DocumentMaskHelper::mask()`, que mostra os dígitos do meio (`***.456.789-**`, `**.345.678/****-**`). Ele é usado em `resources/views/pdf/proposals/info.blade.php` e testado em `tests/Feature/ProposalInfoPdfTest.php`.
* **Motivo e recomendação:**
  * O sistema ficaria com duas regras de mascaramento para dado pessoal (P-08). Com o mesmo documento mostrando trechos diferentes em telas diferentes, quem vê as duas telas consegue montar o número inteiro.
  * Use `DocumentMaskHelper::mask()` no `CrmLookupService::contacts` e troque o exemplo da linha 499 pela saída real do helper.
  * Registre que o P13 do brief foi ajustado para seguir o helper. Se a regra precisar mudar, ela muda no helper, para todo o sistema.

### 4. `unlock` e o evento `unlocked` não têm consumidor e contradizem a trava permanente - Severidade: Major
* **Lente do revisor:** `egm-zoom-out` (A deu Nit, B deu Major; ficou Major porque a operação oferece justamente o que a R4 proíbe)
* **Trecho afetado:** linhas 396-397, 422-423, 471 (tabela do contrato), 1009 e 1054.
* **Descrição da divergência:**
  * Nenhum fluxo da 002 nem da `proposta-no-funil` destrava uma oportunidade:
    * cancelar ou excluir a proposta é definitivo (brief da integração, §6.3.4);
    * depois da perda pelo sistema, a trava continua (R4);
    * o contrato (linha 471) só tem consumidor para o `lock`.
  * Mesmo assim, o `unlock` é publicado, testado e registrado no histórico.
  * A assinatura dele também diverge entre a linha 397 e a linha 1009.
* **Motivo e recomendação:**
  * É uma interface especulativa (YAGNI) que sugere um fluxo que não existe.
  * Retire `unlock` e `unlocked` do `CrmDealHistoryEventEnum`, do histórico, do contrato e dos testes, ou nomeie o fluxo concreto que precisa deles. A feature que precisar cria o método junto com o caso de uso.

### 5. O CRUD de funis, etapas e motivos não tem consumidor na 002, e o motivo para mantê-lo não se sustenta - Severidade: Major
* **Lente do revisor:** `egm-zoom-out` (A deu Nit, só para registro; B deu Major; ficou Major porque o motivo registrado não confere com o próprio documento. A decisão de escopo continua sendo do autor)
* **Trecho afetado:**
  * "O problema" e "O que pesa contra" (linhas 51-59);
  * Alternativas C e P (linhas 666-670 e 756-760);
  * Rotas (linhas 541-552 e 558).
* **Descrição da divergência:**
  * O CRUD soma:
    * 12 rotas, 3 controllers e 7 Form Requests;
    * `setDefault`, `reorderStages`, as regras P11 e P22 e a `CrmCatalogInUseException` com 7 mensagens.
  * Nada disso é chamado antes da 003, e o contrato de resposta (redirect com flash, chave `status`, `warning`) é fixado sem nenhuma tela que o valide.
  * A Alternativa P é rejeitada com dois argumentos que o próprio documento derruba:
    * "o funil padrão continuaria sem ajuste": na 002 ele também não pode ser ajustado;
    * "a 003 deixa de ser só frontend": a 003 já cria rotas de leitura, troca o `TenantCrmController` e ajusta tipos TS.
  * O requisito 6.2.10 só exige o funil e a etapa padrão por migration.
* **Motivo e recomendação:**
  * A feature constrói antes da necessidade, e o registro da decisão usa um motivo que não procede.
  * Escolha uma saída:
    * **(a)** levar a gestão de funis, etapas e motivos para a 003;
    * **(b)** manter a decisão, reescrever o "Contra" e a rejeição da Alternativa P com o motivo verdadeiro (por exemplo, "manter a 003 menor") e registrar em Riscos que as respostas dessas rotas podem mudar na 003.

### 6. O `storeQuick` é a terceira cópia de "buscar, restaurar ou criar" - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out` (A e B)
* **Trecho afetado:** linhas 407, 477-483; item 35 (linhas 1101-1104).
* **Descrição da divergência:** a sequência é a mesma de `ApplicantService.php:37-63`: `getContactByCpfCnpj` ?? `restoreByDocument` ?? `Contact::create`. A `proposta-no-funil` vai precisar dela de novo (brief da integração, B4).
* **Motivo e recomendação:** dê ao método um nome que diga o que ele faz (por exemplo `findOrCreateByDocument`) e registre que ele é o ponto de reuso. Migrar o `ApplicantService` para ele não entra nesta feature (convenções §13).

### 7. O unique em (`crm_pipeline_id`, `order`) obriga a gravar valores temporários - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out` (A e B)
* **Trecho afetado:** linhas 260, 457 e 801; item 22 (linha 987).
* **Descrição da divergência:**
  * Por causa do unique, o `reorderStages` precisa gravar valores temporários antes da ordem final. Esse detalhe de implementação aparece no Plano técnico.
  * As etapas da proposta usam índice simples (`2026_10_19_163655_add_bank_id_to_stages_table.php:18`) e o `StageService::moveTo` (`app/Services/StageService.php:177-199`) reordena dentro de uma transação com `lockForUpdate`.
* **Motivo e recomendação:** troque o unique por índice simples e siga o `StageService`. Se o unique ficar, tire a frase dos valores temporários do Plano técnico e deixe-a só no item 22.

### 8. As assinaturas aparecem duas vezes e já divergem - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out` (A e B)
* **Trecho afetado:** "Actions e services" (linhas 379-409, 431, 436) contra os itens 21-27 (linhas 972-1040).
* **Descrição da divergência:**
  * O `unlock` ganha `$triggerType` e `$triggerId` só no item 24.
  * O `metrics` não recebe `Tenant`, enquanto `board`, `list` e `detail` recebem (linhas 509-514).
  * A policy ganha `addActivity` só na Fase 3.
* **Motivo e recomendação:** com duas fontes para a mesma interface (espírito da D-03), o `tasks.md` derivado herda a dúvida. Deixe no Plano técnico os papéis e os contratos, deixe as assinaturas só no Plano de implementação e corrija as três divergências.

### 9. O seeder de desenvolvimento se contradiz - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out` (A)
* **Trecho afetado:** linha 518; item 36 (linhas 1106-1114).
* **Descrição da divergência:** a linha 518 diz que o `CrmDealSeeder` usa o `TenantContactSeeder` e o `TenantUserSeeder`. O item 36 diz que ele cria os próprios contatos (por `ContactFactory`) e dois usuários Vendedor.
* **Motivo e recomendação:** escolha uma das formas. Reusar os seeders existentes é a mais simples.

### 10. A exceção com enum de códigos mistura recusas de estado com validação de entrada e cria um padrão novo - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out` (A e B)
* **Trecho afetado:** linhas 302 e 409; item 9 (linhas 843-867); linhas 964-970 e 1167.
* **Descrição da divergência:**
  * `stage_mismatch`, `owner_without_permission`, `item_type_unavailable` e `catalog_item_unavailable` são validações de entrada, mas aparecem como erro na chave `status`.
  * O padrão do projeto é uma exceção por motivo (`QuoteNotOpenException`, `CostItemNotRemovableException`). Aqui, o código de recusa nunca sai do backend.
  * A `CrmCatalogInUseException` vira flash `warning` e a `CrmDealTransitionException` vira erro de validação, então a 003 recebe dois formatos de recusa.
* **Motivo e recomendação:**
  * Deixe no enum só as recusas de estado e trate as outras como erro de validação no campo certo (`crm_stage_id`, `user_id`, `items.*`).
  * Registre em uma linha por que o enum é preferível ao padrão do projeto.
  * Use um único formato de recusa para as duas exceções.

### 11. `handleBySystem` aceita uma oportunidade `open` - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out` (B)
* **Trecho afetado:** linhas 369 e 389.
* **Descrição da divergência:** o único consumidor previsto (cancelar ou excluir a proposta) só existe para uma oportunidade ganha e travada.
* **Motivo e recomendação:** aceite só `won` travada, ou justifique o caso `open`.

### 12. Os padrões por cargo têm dois caminhos para a mesma tabela - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out` (B)
* **Trecho afetado:** linhas 611-614 e 927-933.
* **Descrição da divergência:** o design cria `crmRoleDefaults()` e `applyCrmRoleDefaults()` e também mescla os padrões dentro do `applyRoleDefaults()`.
* **Motivo e recomendação:** faça o `applyRoleDefaults()` chamar o `applyCrmRoleDefaults()`, sem mesclar arrays, e torne o `crmRoleDefaults()` privado.

### 13. `crm.loss_reasons.view` nasce sem proteger nenhuma rota - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out` (B)
* **Trecho afetado:** linhas 558, 599 e 620.
* **Descrição da divergência:** a permissão é criada e dada a cargos, mas só protege uma rota na 003. O brief apontou o mesmo para `crm.pipelines.view` (M3).
* **Motivo e recomendação:** é aceitável, porque evita outro par de migrations na 003. Registre o motivo em uma linha.

### 14. O problema 1 não é resolvido por esta feature - Severidade: Nit
* **Lente do revisor:** `egm-zoom-out` (B)
* **Trecho afetado:** "O problema", item 1 (linha 51), e linha 58.
* **Descrição da divergência:** "o módulo é cobrado e não tem função" continua verdadeiro depois da 002, porque a R1 mantém o mock.
* **Motivo e recomendação:** diga no item 1 que a 002 só prepara a solução e que a 003 resolve o problema, para nenhum leitor esperar efeito visível nesta feature.

---

## Pontos conferidos que estão bem

* **Reuso:**
  * a `ConvertQuoteToProposalAction` como modelo das Actions;
  * o `TenantPermissionService`, sem copiar a V6;
  * o `Tenant::hasModule`;
  * o `restoreByDocument`;
  * a rejeição de `activity_logs` está justificada.
* **YAGNI bem aplicado:**
  * nada de eventos e listeners (que exigiriam pasta-base nova, P-10);
  * nada de guards plugáveis;
  * nada de rotas de leitura antes da 003;
  * nada de command de reconciliação.
* **Desempenho:** nenhuma otimização prematura. Os índices são simples e há paginação, o que basta para o volume declarado.
