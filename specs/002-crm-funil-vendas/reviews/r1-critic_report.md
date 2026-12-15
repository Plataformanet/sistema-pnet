# Relatório de revisão Goldfish

**Alvo:** `specs/002-crm-funil-vendas/design.md` (linhas 1-783, do início até "## Requisitos não-funcionais"; o "Plano de implementação detalhado" ficou fora do escopo)

## Status dos revisores

| Revisor | Status |
| --- | --- |
| `egm-design` | completed |
| `egm-structural` | completed |
| `egm-style` | completed |

**Resumo por severidade:** 0 Blocker · 24 Major · 24 Nit. Os achados repetidos entre revisores foram unidos em um só.

## Achados por prioridade (Blockers -> Major -> Nits)

### 1. Policy que nega `update`/`delete` em oportunidade travada contradiz a mensagem de J4. Severidade: Major
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 157-158, 375, 430, 522
* **Descrição da divergência:** J4 espera a mensagem "Esta oportunidade está travada: <motivo>.", e a linha 522 transforma a recusa de domínio em erro de validação na chave `status`. Só que a linha 375 faz a policy negar `update`/`delete` quando a oportunidade está travada, e a linha 430 roda `Gate::authorize` antes do service. O resultado é um 403 (`AuthorizationException`) antes de o service lançar `CrmDealTransitionException`. A mensagem nunca chega ao usuário e o teste de J4 não passa como está escrito. O brief (B5) já tinha avisado sobre duas fontes para a mesma regra.
* **Motivo e recomendação:** deixe na policy só o "quem" (dono ou `crm.all_deals.view`, mais `transfer`) e as regras de estado (trava, status) só no service e nas Actions. Se a policy tiver que manter a checagem de trava, mude J4 para esperar 403 e diga qual mensagem a 003 vai mostrar.

### 2. Autorização de atividades sem ability na policy, e "update" com dois sentidos. Severidade: Major
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 372-375, 398, 431, 538-540
* **Descrição da divergência:** incluir atividade usa `crm.deals.edit` e precisa funcionar em oportunidade travada ou fechada. Se o controller checar `update`, a regra de trava do achado 1 bloqueia a inclusão. A regra "autor ou `all_deals`" para editar ou excluir atividade fica no service, e o design não diz se o autor ainda precisa enxergar a oportunidade (por exemplo, depois de uma transferência).
* **Motivo e recomendação:** crie a ability `addActivity` (dono ou `all_deals`, sem olhar a trava) e uma `CrmActivityPolicy` (ou abilities equivalentes) para editar e excluir. Diga qual ability cada uma das 31 rotas checa.

### 3. `handleBySystem` numa oportunidade já perdida não está definido. Severidade: Major
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 369, 389, 470
* **Descrição da divergência:** a matriz marca "Perder (sistema)" em `lost` como "—". Uma proposta pode ser cancelada e depois excluída (brief de integração, 6.3.4). A segunda chamada, com `proposal_deleted`, recebe recusa e desfaz a exclusão da proposta dentro da transação de quem chamou. Uma nova tentativa (clique duplo, reexecução) tem o mesmo problema.
* **Motivo e recomendação:** torne o caminho do sistema idempotente. Se a oportunidade já está `lost` com motivo do sistema, devolva-a sem mudança ou só registre o novo gatilho no histórico. Escreva a regra na matriz e no "Contrato com a integração", e teste na 002.

### 4. Os padrões por cargo não chegam ao tenant que ativa o CRM depois do deploy. Severidade: Major
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 54, 185-190, 611-614, 625, 643
* **Descrição da divergência:** `applyCrmRoleDefaults` roda uma única vez, na migration de tenant. Num tenant que ainda não tem o módulo, as permissões `crm.*` não existem nesse momento. Quando o módulo é ativado mais tarde, só roda o `tenants:sync-permissions`, que não aplica padrões por cargo (§9, alternativa H). Gestor, Vendedor e Analista ficam sem nada, que é a mesma falha que o problema 4 promete resolver. O P20 trata a ativação tardia para o funil padrão, mas as permissões não ganham caminho equivalente.
* **Motivo e recomendação:** defina o caminho da ativação tardia (por exemplo, chamar `applyCrmRoleDefaults()` depois do `apply()` quando o módulo for vinculado). Se não houver caminho, registre o risco aceito em Riscos, com a correção manual.

### 5. O `down()` da migration de tenant usa o model `Permission` do Spatie. Severidade: Major
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 606-609, 696-700
* **Descrição da divergência:** a alternativa G rejeita os models do Spatie em migration de tenant por causa da V6, e a P-05 só permite permissões de tenant pelo `TenantPermissionService`. A linha 609 remove as 12 permissões "pelo model `Permission`", copiando o exemplo da §9. Pela D-01, a constituição e a V6 vencem o exemplo da convenção.
* **Motivo e recomendação:** crie `TenantPermissionService::remove(array $names)` (que também chama `forgetCachedPermissions`) e use-o no `down()`. A outra saída é justificar por que o `down()` fica fora da P-05 e da V6.

### 6. A seção "Afastamentos de convenção" está incompleta. Severidade: Major
* **Lente do revisor:** `egm-structural`, `egm-design`
* **Escopo afetado:** linhas 522, 524-556, 560-571, 623-626 e 630
* **Descrição da divergência:** a seção declara só a §9 e a §3. O design também se afasta de outras regras no imperativo:
  - **§7:** usa `redirect()->back()` no lugar de `redirect()->route(<lista>)`, e erro de validação em `status` no lugar de `with('warning', $th->getMessage())`. O log da linha 630 grava a classe da exceção em vez de `getMessage()`. É mais restritivo, mas continua sendo afastamento.
  - **§8:** usa ações fora da lista (`stage`, `pipeline`, `win`, `lose`, `reopen`, `owner`, `default`, `reorder`, `lookups.*`).
  - **§2:** o ponto 8 (frontend) fica para a 003.

  O M15 do brief já pedia o registro da §2 e da §8.
* **Motivo e recomendação:** pela D-01 e pela §15.6, afastamento que não está declarado não vale. Crie uma entrada para cada um, com a seção e o motivo, ou alinhe o texto à convenção.

### 7. `crm.all_deals.view` dá escrita em todas as oportunidades sem dizer. Severidade: Major
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 82-85, 365-375, 594, 687-694
* **Descrição da divergência:** o rótulo diz "Visualizar". Somada a `crm.deals.edit`/`delete`, essa permissão deixa editar, ganhar, perder, reabrir e excluir as oportunidades de qualquer pessoa. Quem der "ver todas" só para auditoria concede poder destrutivo sem saber. O risco não está em Riscos, e a alternativa F não avalia separar ver de alterar.
* **Motivo e recomendação:** crie `crm.all_deals.edit` ou mude o rótulo para deixar claro que inclui alterações. Nos dois casos, registre a alternativa rejeitada e o risco.

### 8. Não está definido quem escolhe o dono ao criar ou alterar a oportunidade. Severidade: Major
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 85, 129, 365, 396, 501, 574
* **Descrição da divergência:** o design não diz se `StoreCrmDealRequest` e `UpdateCrmDealRequest` aceitam `user_id`, `crm_stage_id` ou `crm_pipeline_id`. Se o update aceitar, um `PUT` com `crm.deals.edit` contorna a transferência, a checagem do novo dono e o registro no histórico.
* **Motivo e recomendação:** liste os campos aceitos por cada request. `user_id` entra só no store, só com `crm.deal_owners.edit` e só com dono ativo que tenha `crm.deals.edit`. Etapa e funil mudam só pelas rotas próprias. Inclua na matriz a linha "criar em nome de outro dono".

### 9. A busca e o cadastro rápido de contato expõem dados pessoais de todo o tenant ao Vendedor. Severidade: Major
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 477-503, 640-646, 770-773
* **Descrição da divergência:** com só `crm.*`, o Vendedor passa a buscar qualquer contato (clientes, fornecedores, funcionários, adquirentes) e a ver nome, telefone e e-mail. Antes isso exigia `registrations.*`. Como `storeQuick` devolve o contato existente quando recebe um CPF/CNPJ completo, ele também serve para descobrir se um CPF está cadastrado e de quem é. A máscara do documento não cobre telefone nem e-mail, e o risco não aparece em Riscos nem nos NFRs de segurança.
* **Motivo e recomendação:** registre como risco aceito ou reduza a exposição. Opções:
  - tirar da busca os contatos que são só funcionários;
  - fazer `storeQuick` devolver só `id` e nome;
  - pôr limite de taxa (rate limit) na busca.

### 10. A alteração na tabela `contacts` ficou fora do inventário, do deploy e da reversão. Severidade: Major
* **Lente do revisor:** `egm-structural`, `egm-design`
* **Escopo afetado:** linhas 62-100, 250-252, 485-491, 632-636, 645, 779-782
* **Descrição da divergência:** a seção de banco anuncia "Sete tabelas novas", e a migration que torna `contacts.cell_phone` anulável aparece só em "Cadastro rápido de contato". Ela não está nas Metas nem no passo 2 do Deploy. Depois que houver nulos, o `down()` não consegue restaurar o NOT NULL, o que contradiz a linha 780. Também falta avaliar uma opção mais barata que o projeto já usa: copiar o telefone para `cell_phone` (`ApplicantService.php:62,183`, `SellerService.php:49,118`).
* **Motivo e recomendação:**
  - Crie a subseção "Alterações em tabelas existentes" e cite a migration nas Metas e no Deploy.
  - Defina um `down()` que preenche `cell_phone = phone` antes de restaurar o NOT NULL.
  - Inclua a alternativa "copiar o telefone" com o motivo da rejeição.
  - Registre o risco em Riscos.

### 11. O histórico guarda só os IDs de etapa e funil, mas esses registros podem ser apagados de vez. Severidade: Major
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 293-300, 413-425, 449-457
* **Descrição da divergência:** `stage_changed`, `pipeline_changed` e `created` guardam IDs. Etapa e funil não têm soft delete, e uma etapa pode ser excluída quando nenhuma oportunidade aponta para ela. O histórico fica apontando para um ID que não existe, e o `detail()` (contrato com a 003) deixa de mostrar "de X para Y". Para o motivo de perda, o design já copia o nome exatamente por esse motivo.
* **Motivo e recomendação:** guarde o nome junto do ID para etapa, funil e dono.

### 12. A conta de dinheiro com quantidade decimal não está especificada. Severidade: Major
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 284, 335-345
* **Descrição da divergência:** `round(quantity × unit_price)` com `quantity` em `decimal(10,2)` vira conta em float no PHP. Desde o PHP 8.4, o `round()` não faz mais o pré-arredondamento, então a conta pode errar um centavo. Isso fere a P-04 e quebra a igualdade exata entre `total_value` e a soma das linhas, de que a integração depende.
* **Motivo e recomendação:** especifique a conta em inteiros (quantidade em centésimos e `intdiv` com arredondamento) ou com bcmath, e teste os casos de meio centavo.

### 13. J7 e a linha 432 supõem que o ID de outro tenant dá 404. Severidade: Major
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 192-196, 432
* **Descrição da divergência:** cada banco de tenant tem o próprio auto-increment, então o ID 1 existe em T1 e em T2. Buscar em T1 "o ID de uma oportunidade de T2" em geral devolve uma oportunidade de T1. Do jeito que está escrito, o teste de isolamento não prova nada ou falha.
* **Motivo e recomendação:** reescreva J7. Use um ID que existe em T2 e não existe em T1 e confira o 404. Com um ID que existe nos dois, confira que T1 devolve só os próprios dados. Ajuste a linha 432.

### 14. A taxa de conversão pode ser manipulada excluindo as perdas. Severidade: Major
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 371, 434-447, 620, 640-646
* **Descrição da divergência:** o Vendedor pode excluir oportunidades ganhas e perdidas, e as métricas não dizem se as soft-deleted contam. Se não contarem, quem exclui as próprias perdas aumenta o `conversion_rate`, que é a métrica que o Gestor acompanha.
* **Motivo e recomendação:** defina como as soft-deleted entram em cada métrica, ou deixe o Vendedor excluir só oportunidades abertas. Registre a escolha em Riscos.

### 15. O diagrama de estados contradiz a matriz de ações. Severidade: Major
* **Lente do revisor:** `egm-structural`
* **Escopo afetado:** linhas 351-361 e 368-369
* **Descrição da divergência:** a seta won → lost diz "Lose (usuário ou sistema)", mas a matriz não permite que o usuário perca uma oportunidade ganha. O diagrama tem dois nós `lost` e duas setas open → lost, e a nota "(só sem trava)" não fica presa a nenhuma seta.
* **Motivo e recomendação:** redesenhe com um único nó `lost`. Use won → lost "Lose (só sistema)" e uma única seta open → lost. Ponha as condições de trava numa legenda ou diga que a matriz prevalece.

### 16. Há riscos fora da seção "Riscos", e as entradas não seguem um formato. Severidade: Major
* **Lente do revisor:** `egm-structural`
* **Escopo afetado:** linhas 56-60, 640-646, 664
* **Descrição da divergência:** há riscos e custos em outras seções:
  - "O que pesa contra" em O problema;
  - o item livre fictício na alternativa B;
  - o custo de R3 (`hasQuote()` só testável na próxima feature).

  Dentro de Riscos, só a primeira entrada tem "Mitigação". Pela §15.5, só conta como risco aceito o que está nessa seção.
* **Motivo e recomendação:** leve todos os riscos para "Riscos", no formato risco, impacto e "Mitigação:" ou "Risco aceito:". Nas outras seções, deixe só um ponteiro.

### 17. A tabela de decisões por seção está incompleta e aponta para seções erradas. Severidade: Major
* **Lente do revisor:** `egm-structural`
* **Escopo afetado:** linhas 6, 233-246
* **Descrição da divergência:**
  - Faltam a decisão 11 e os itens P2, P3, P12, P16, P18 e P23.
  - P13 aponta para "Visibilidade" e "Rotas e permissões", mas é tratado em "Cadastro rápido de contato" e "Buscas".
  - "Banco do tenant" não bate com o título da seção.
  - A exibição de dono desativado (parte do P17) não tem seção.
* **Motivo e recomendação:** crie uma linha por decisão e por item P, com o título exato da seção. Para o que não for coberto, diga qual seção ou qual feature trata.

### 18. Os IDs `P-NN` (constituição) e `PNN` (brief) só diferem pelo hífen. Severidade: Major
* **Lente do revisor:** `egm-style`, `egm-structural`
* **Escopo afetado:** linhas 6-7 e o documento todo (por exemplo 235-248, 386, 392, 398, 712 x 715, 721, 730)
* **Descrição da divergência:** "P-10" (stack fechada) aparece na linha 712 e "P10" (hook do Win) na linha 715. A mesma colisão existe entre P7 e P-07, P19 e P-09, P22 e P-12. A tabela também chama itens P de "Decisões".
* **Motivo e recomendação:** dê aos padrões do brief um prefixo próprio (por exemplo BP2 a BP23), definido uma vez na linha 6, e deixe `P-NN` só para a constituição.

### 19. Os motivos de rejeição das alternativas não mostram o trade-off. Severidade: Major
* **Lente do revisor:** `egm-structural`, `egm-style`
* **Escopo afetado:** linhas 658-766 (campos "Motivo da rejeição")
* **Descrição da divergência:** a maioria diz só "Rejeitada pelo autor" e um número de decisão, sem link para a decisão. A D (679) é circular ("são não-metas") e a J (721) diz só "(P10)". O "Rejeitada" repete o que o rótulo já diz.
* **Motivo e recomendação:** em cada motivo, ponha o link para a decisão no `concepts_brief.md` e resuma o trade-off decisivo, começando pela razão. Exemplo: "Motivo da rejeição (autor): ...".

### 20. "Trava" nomeia duas coisas diferentes. Severidade: Major
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linhas 229, 335, 384, 452-453, 644
* **Descrição da divergência:** "trava" é o estado de domínio (`locked_at`) e também o bloqueio de linha (`lockForUpdate`). As linhas 229 e 384 usam os dois sentidos na mesma frase, e eles têm semânticas diferentes.
* **Motivo e recomendação:** reserve "trava/travada" para `locked_at` e use "bloqueio de linha (`lockForUpdate`)" para o outro sentido.

### 21. A frase sobre a autorização tem o sujeito errado, e há uma janela antes do lock. Severidade: Major
* **Lente do revisor:** `egm-style`, `egm-structural`, `egm-design`
* **Escopo afetado:** linha 430
* **Descrição da divergência:** "As Actions e os services carregam a oportunidade e chamam a policy no controller" põe as Actions e os services como quem chama a policy. Isso pode levar alguém a pôr `Gate::authorize` dentro do service. As Actions recebem `int $dealId`, e a §5 proíbe Eloquent no controller. Além disso, a posse é conferida antes do `lockForUpdate`, então uma transferência pode acontecer no meio.
* **Motivo e recomendação:** escreva "O controller obtém a oportunidade por `CrmDealService::findById`, chama `Gate::authorize` e só então chama o service ou a Action, que relê com `lockForUpdate` dentro da transação". Depois, ou confira a posse de novo dentro da transação, ou aceite a janela como risco.

### 22. A afirmação sobre o fallback do celular vai além da evidência. Severidade: Major
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linhas 491, 645
* **Descrição da divergência:** "Quem lê o celular já usa o telefone quando ele está vazio" generaliza a partir de quatro pontos de chamada, e a própria linha 645 admite que os tipos TS vão receber `null`.
* **Motivo e recomendação:** restrinja a afirmação aos leitores conferidos, diga como a lista foi levantada e, na linha 645, aponte para a 491 em vez de repetir.

### 23. A afirmação de que os índices cobrem as métricas não tem base. Severidade: Major
* **Lente do revisor:** `egm-style`, `egm-design`
* **Escopo afetado:** linhas 277, 434-447, 774-778
* **Descrição da divergência:** "cobertas pelos índices" não tem EXPLAIN nem teste por trás. O filtro de 90 dias usa `lost_at`, que não tem índice, e junta com `crm_loss_reasons`. O `q` é um LIKE, e o quadro de quem tem `all_deals` não tem limite.
* **Motivo e recomendação:** crie índices como `(crm_pipeline_id, status, lost_at)` e `(crm_pipeline_id, status, won_at)`, ou troque "cobertas" por "aceitável para o volume esperado".

### 24. A premissa de volume não tem fonte. Severidade: Major
* **Lente do revisor:** `egm-style`, `egm-design`
* **Escopo afetado:** linha 778
* **Descrição da divergência:** "centenas a poucos milhares de oportunidades por tenant" não diz de onde vem, mas é o que justifica o quadro sem paginação (P3, linha 512).
* **Motivo e recomendação:** marque como premissa, diga quem a forneceu e o gatilho de revisão (por exemplo: "acima de N abertas por funil, rever a paginação").

---

### 25. A contagem de métricas não bate. Severidade: Nit
* **Lente do revisor:** `egm-structural`, `egm-style`
* **Escopo afetado:** linhas 117, 436-444, 777
* **Descrição da divergência:** o texto fala em "quatro métricas/agregações", e a tabela tem cinco campos (`closed_deals_count`).
* **Motivo e recomendação:** escreva "quatro métricas e a contagem de fechamentos" ou conte cinco.

### 26. Os ajustes ao brief estão espalhados, e a remissão da linha 200 é vaga. Severidade: Nit
* **Lente do revisor:** `egm-structural`, `egm-style`
* **Escopo afetado:** linhas 6, 200, 248, 485-489
* **Descrição da divergência:** o P10 (Actions sem `run`) está marcado como ajuste. O P13 (e-mail no formulário rápido, celular opcional) não está. A linha 200 diz só "estão no Plano técnico", que é uma seção de mais de 440 linhas.
* **Motivo e recomendação:** reúna os dois em "Ajustes ao brief" dentro de "Decisões do autor", aponte para essa lista na linha 200 e cite-a na linha 6.

### 27. A matriz de ações não tem legenda, e as abreviações aparecem antes de ser definidas. Severidade: Nit
* **Lente do revisor:** `egm-structural`, `egm-style`
* **Escopo afetado:** linhas 363-375
* **Descrição da divergência:** a coluna "Travada" não diz o que "sim" e "não" significam, e há células com condições misturadas. "Dono ou `all_deals`" só é definido na linha 375, e "só código" é ambíguo.
* **Motivo e recomendação:** ponha a legenda antes da tabela, leve as condições para notas e troque por "só o sistema (`source = system`)".

### 28. As colunas de motivo de perda estão sem tipo. Severidade: Nit
* **Lente do revisor:** `egm-structural`
* **Escopo afetado:** linha 297
* **Descrição da divergência:** `loss_reason_code` e `loss_reason_name` dizem só "anuláveis".
* **Motivo e recomendação:** informe o tipo e o tamanho, iguais aos de `crm_loss_reasons`.

### 29. Os marcadores de lista e o padrão Dado/Quando/Então variam. Severidade: Nit
* **Lente do revisor:** `egm-structural`
* **Escopo afetado:** linhas 3-7, 124-196, 650-766
* **Descrição da divergência:** algumas seções usam `*` e outras `-`. J3 e J5 juntam vários resultados num único "Então".
* **Motivo e recomendação:** use um só marcador e um sub-item por resultado.

### 30. O diagrama de fluxo omite componentes. Severidade: Nit
* **Lente do revisor:** `egm-structural`
* **Escopo afetado:** linhas 206-227
* **Descrição da divergência:** faltam `ContactService::storeQuick`, `CrmDealPolicy` e a alteração em `contacts`.
* **Motivo e recomendação:** inclua esses componentes ou diga que o diagrama mostra só o CRM.

### 31. O estilo dos links varia. Severidade: Nit
* **Lente do revisor:** `egm-structural`
* **Escopo afetado:** linhas 53, 116, 118, 642, 747 e outras
* **Descrição da divergência:** alguns documentos de `docs/` e `specs/` são citados como caminho em código e outros como link relativo.
* **Motivo e recomendação:** use link relativo para documentos e caminho em código para arquivos-fonte.

### 32. J6 cita uma tabela que não tem título. Severidade: Nit
* **Lente do revisor:** `egm-structural`
* **Escopo afetado:** linhas 187, 611-621
* **Descrição da divergência:** "Padrões por cargo" é um rótulo em negrito, não um título, então não dá para linkar.
* **Motivo e recomendação:** transforme em H4 ou aponte para a seção "Permissões: central e tenant".

### 33. A reabertura perde a nota, e a ordem das recusas não está definida. Severidade: Nit
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 152, 165, 392, 420
* **Descrição da divergência:**
  - `lost_note` (500 caracteres) é limpo na reabertura e não cabe em `from_value` (255).
  - `reopened` guarda dois valores (data e status) num único campo.
  - Não está dito qual recusa vence quando a oportunidade está travada e perdida pelo sistema ao mesmo tempo.
* **Motivo e recomendação:** copie a nota no histórico ou diga que ela é descartada, defina o formato de `reopened` e fixe a ordem das checagens.

### 34. O contrato com a 003 não traz os motivos de perda. Severidade: Nit
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 505-516, 558, 756-760
* **Descrição da divergência:** o modal de perda da 003 precisa dos motivos ativos que não são do sistema, e nenhum payload os traz. A linha 558 também enfraquece o argumento da alternativa P.
* **Motivo e recomendação:** inclua `loss_reasons` (`id`, `name`) no contrato e ajuste o motivo da alternativa P.

### 35. Faltam declarações da P-01, e as assinaturas são inconsistentes. Severidade: Nit
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 397, 404, 436
* **Descrição da divergência:** `CrmDealHistoryService::record` escreve sem declarar que exige contexto inicializado. `metrics` não recebe `Tenant`, ao contrário de `board`, `list` e `detail`. `lock` não diz se o model precisa chegar já carregado com `lockForUpdate`.
* **Motivo e recomendação:** ponha o PHPDoc da P-01 em `record`, uniformize as assinaturas e documente o que `lock` espera.

### 36. O destino da transferência é validado só em parte. Severidade: Nit
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 85, 177-178, 501
* **Descrição da divergência:** a regra confere só `crm.deals.edit`. Um usuário desativado ou excluído deixa a oportunidade visível só para quem tem `all_deals` (brief m11).
* **Motivo e recomendação:** exija dono ativo e não excluído, como faz o lookup `owners`.

### 37. A mitigação "testar contra `Deal.ts`" é frágil. Severidade: Nit
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linha 642
* **Descrição da divergência:** um teste Pest que lê TS quebra fácil, e o `Deal.ts` reflete o formato antigo (`baixa/media/alta`).
* **Motivo e recomendação:** fixe as chaves esperadas no próprio teste PHP e liste as diferenças em relação ao mock que a 003 precisa absorver.

### 38. Detalhes dos catálogos. Severidade: Nit
* **Lente do revisor:** `egm-design`
* **Escopo afetado:** linhas 263, 310, 452-457, 515
* **Descrição da divergência:**
  - Não está decidido se o nome do motivo é único (brief m8).
  - O comportamento de `board()` sem funil padrão não está definido.
  - Dois `storeStage` simultâneos podem colidir no índice único `(crm_pipeline_id, order)`.
* **Motivo e recomendação:** decida a unicidade, garanta que sempre exista um funil padrão e calcule `order` sob `lockForUpdate` no funil.

### 39. O presente do indicativo é usado para o que ainda não existe. Severidade: Nit
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linhas 58, 773
* **Descrição da divergência:** "o backend existe e funciona" e "O isolamento entre tenants é testado" descrevem como fato o que só vale depois da implementação.
* **Motivo e recomendação:** escreva "só é exercitado pelos testes Pest" e "tem teste (J7, P-01)".

### 40. Fecho avaliativo no problema 1. Severidade: Nit
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linha 51
* **Descrição da divergência:** "não tem função" é um juízo de valor.
* **Motivo e recomendação:** escreva "O módulo entra no plano, mas não grava dados" ou corte a frase.

### 41. Coloquialismo e enchimento nos problemas. Severidade: Nit
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linhas 52-53
* **Descrição da divergência:** "enquanto a proposta corre" é coloquial, "que já foram encontradas" não acrescenta nada, e o texto alterna "disto" e "disso".
* **Motivo e recomendação:** escreva "enquanto a proposta está em andamento" e "O rascunho do CRM tem lacunas:", e use um só demonstrativo.

### 42. Redundância em J4. Severidade: Nit
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linha 156
* **Descrição da divergência:** "travada pelo método de trava do service" repete "trava" e não diz o nome do método.
* **Motivo e recomendação:** escreva "travada por `CrmDealService::lock`".

### 43. A justificativa para não registrar recusas em log é confusa. Severidade: Nit
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linha 630
* **Descrição da divergência:** por definição, uma recusa não muda nada, então a primeira oração descreve um caso que não acontece.
* **Motivo e recomendação:** escreva "As recusas de domínio não vão para o log: não alteram dados."

### 44. "Não faz nada" é impreciso e aparece duas vezes. Severidade: Nit
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linhas 248, 729
* **Descrição da divergência:** o comportamento também depende de `TenantRun::run` (`vendor/stancl/tenancy/src/Database/Concerns/TenantRun.php:21-27`) restaurar o tenant original, não só de `Tenancy.php:43-45`.
* **Motivo e recomendação:** escreva "não reinicializa nem encerra o contexto", cite os dois pontos e, na linha 729, remeta à 248.

### 45. Coloquialismos em regras técnicas. Severidade: Nit
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linhas 229, 457, 691
* **Descrição da divergência:** "mexe em arquivo", "mandar para depois do commit", "bater no unique" e "não vê o do lado".
* **Motivo e recomendação:** troque por "altera arquivo", "esperar o commit (P-03)", "violar o índice único" e "não vê as oportunidades de outro vendedor".

### 46. "A Ganha" está elíptico, e o efeito na métrica é vago. Severidade: Nit
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linha 646
* **Descrição da divergência:** falta o substantivo, e "mexe na métrica do mês" não diz qual métrica muda nem como.
* **Motivo e recomendação:** escreva "Uma oportunidade ganha fica somente leitura; reabrir zera `won_at` e a tira de `won_this_month`."

### 47. Juízos subjetivos nas alternativas. Severidade: Nit
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linhas 668, 684
* **Descrição da divergência:** "é o mais simples" e "a feature dobra de tamanho" não são medidos.
* **Motivo e recomendação:** fique com os fatos (tabela, CRUD, 4 rotas, 4 permissões) e nomeie o escopo que seria acrescentado.

### 48. A observação sobre produção aparece duas vezes, e há um termo entre aspas sem definição. Severidade: Nit
* **Lente do revisor:** `egm-style`
* **Escopo afetado:** linhas 638, 781
* **Descrição da divergência:** "Não há produção" aparece duas vezes, e "por ambiente" está entre aspas sem ser definido.
* **Motivo e recomendação:** mantenha a frase só no Deploy, explique ou corte o termo e, na linha 781, remeta ao Deploy.
