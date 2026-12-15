## What this proposes

O documento constrói o backend do funil de vendas do CRM, que hoje é só protótipo. Ele cria 7 tabelas de tenant para funis, etapas, motivos de perda, oportunidades, itens, atividades e histórico. Também entrega services e três Actions (Ganho, Perda e Reabertura), uma policy de posse e visibilidade, 33 rotas de escrita e de busca, 13 permissões novas com padrões por cargo levados também aos tenants existentes, e um service de leitura (`CrmDealQueryService`) que fixa o contrato das telas da 003. Ganho e Perdido são status separados da etapa. A trava é um estado gravado, conferido no service e nas Actions e recusado com códigos de `CrmTransitionRefusalEnum`. O `total_value` é sempre calculado a partir dos itens. A feature também publica os pontos de extensão que a `proposta-no-funil` vai consumir: `handleBySystem`, `lock`, `hasQuote()` e `isDeletable()`. Nenhuma tela muda: o aceite é só por testes Pest, em seis fases com pontos de checagem.

## How the existing system works, per this document

Hoje o `TenantCrmController` serve dados fictícios ao kanban e à lista. As telas Vue só agem na memória do navegador, e o banco do tenant não tem tabela do CRM. Existem só `crm.deals.view` e `crm.pipelines.view`, dadas apenas ao Administrador. O `TenantPermissionService::applyRoleDefaults` só roda no provisionamento e não dá nada do CRM a Gestor, Vendedor nem Analista. Cada tenant tem banco próprio. As escritas seguem `$tenant->run` → `DB::transaction`, e as Actions seguem o molde do `ConvertQuoteToProposalAction`. A tabela `contacts` tem `email`, `phone` e `cell_phone` NOT NULL, e o Cadastros exclui contatos órfãos por `deleteIfOrphaned()` (soft delete), olhando `hasRemainingRoles()`. Já existem helpers de dinheiro em centavos (`MoneyHelper`), um limitador `documents-lookup` e o padrão `Proposal::scopeVisibleTo`, que é por cargo.

O revisor conseguiu parafrasear todas as seções. Por isso nenhum achado é Blocker. As contagens que o documento afirma conferem com o próprio texto (13 permissões, 6 padrões do Vendedor, 33 rotas, 9 migrations de tenant).

---

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md` (FeatureRange 1–954, DetailedRange 955–1657), lido sozinho, sem contexto extra.

## Achados

### 1. 🟡 Major — "reconferem o estado" e "campos comuns" se contradizem
- **Escopo:** linhas 273, 752, 755 e 1263.
- **Descrição:** A linha 273 e a 1263 dizem que **toda** escrita relê a linha com bloqueio e confere o status e a trava. A linha 752 diz que **só** as transições "reconferem o estado". Um leitor novo lê isso como contradição: o `update` de título confere o status e a trava ou não? Pelo contexto (Alternativa U, linha 910), "estado" na linha 752 parece querer dizer "os valores lidos antes" (concorrência otimista), e não status mais trava, mas o termo não é definido. "Campos comuns" também não é definido. Dá para deduzir que são `title`, `priority`, `expected_close_date` e `contact_id` (linha 1247), mas o texto não diz.
- **Sugestão:** definir "campos comuns" e trocar "reconferem o estado" por algo explícito, como "conferem se a linha mudou desde a leitura".

### 2. 🟡 Major — O telefone sai no quadro, mas não na busca, sem justificativa escrita
- **Escopo:** linha 601, linhas 98, 944 e 1386, comparadas com as linhas 611 e 620 (`contact_phone ← contacts.phone` no `board`, na `list` e no `detail`).
- **Descrição:** O documento trata o telefone do contato como dado que não pode sair (P-08) na busca, mas o devolve em toda oportunidade do quadro e da lista. A diferença provável é que a busca cobre todos os contatos do tenant, enquanto o quadro só mostra contatos de oportunidades visíveis ao usuário. Essa justificativa não está escrita. Sem ela, quem lê não sabe se é exceção deliberada ou descuido, e não consegue aplicar a regra a um campo novo.

### 3. 🟢 Nit — A recusa "último funil" parece nunca disparar
- **Escopo:** linhas 544, 624, 1184–1186 e 1222.
- **Descrição:** Há sempre exatamente um funil padrão (linha 77), e o padrão não pode ser excluído nem desativado (linha 545). Então o último funil restante é sempre o padrão, e a checagem "último funil" parece nunca disparar. O documento não explica em que cenário ela se aplica. Talvez seja o tenant sem funil padrão depois do rollback parcial das linhas 372 ou 1116. Esse cenário contradiz a linha 624 ("Sempre há um [padrão]"): se o `down()` da `seed_crm_defaults` remove o funil `default` e outro funil, não padrão, fica, o tenant fica sem padrão. O documento não diz o que o `board` e a `list` fazem nesse caso.

### 4. 🟢 Nit — Códigos citados sem o conteúdo da regra
- **Escopo:** P17 (linhas 622, 725, 1084), P12 (879, 1231), P16 (82), P-13 (118, 898), §13 (589), §4a (1527), "P-05, exceção" (1412), "D-02, exceção a" (1630).
- **Descrição:** A maioria dos códigos vem com a regra parafraseada no texto; estes, não. O cabeçalho (linhas 6–17) traz os links, então não é lacuna de definição. Ainda assim, em "decisão 10, P17" (1084) e "P-05, exceção" (1412), o motivo fica opaco sem a fonte. Uma oração curta em cada caso resolveria.

### 5. 🟢 Nit — A justificativa da ordem está no rollback, mas explica a aplicação
- **Escopo:** linha 740.
- **Descrição:** "A migration de tenant lê as permissões que a central criou" explica a ordem de **aplicação** (central antes de tenant), mas a frase está no **rollback** (tenant antes de central). Pelo item 20 (linha 1145), o `down()` de tenant apaga por nome no banco do tenant e não lê a central. O leitor não entende o que quebraria se a ordem do rollback fosse invertida.

### 6. 🟢 Nit — "A migration antiga" não é nomeada
- **Escopo:** linha 1154.
- **Descrição:** Dá para inferir que é a migration de tenant das permissões de menu do CRM, chamada por `runCrmTenantMigration()` (linha 1155), mas o arquivo não é identificado. Isso importa porque o teste depende de ela **não** chamar `applyRoleDefaults`.

### 7. 🟢 Nit — A ordem das checagens não vale para o `handleBySystem`
- **Escopo:** linha 455, e linhas 441 e 471.
- **Descrição:** A ordem numerada lista `locked` como passo 2 para "o service e as Actions". Na perda pelo sistema, a trava não é recusada (matriz: "Travada: sim"), e a primeira checagem é o código do motivo (`InvalidArgumentException`). A ordem própria do `handleBySystem` (código, status, caso idempotente) só se deduz juntando a matriz com a linha 471. Uma nota de exceção na linha 455 evitaria a leitura errada.

### 8. 🟢 Nit — Ferramenta de processo sem definição
- **Escopo:** linha 1653.
- **Descrição:** O "subagente `laravel-code-reviewer`" é citado sem definição nem link.
