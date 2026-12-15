# Relatório de compreensão (Etapa 6, rodada 2)

**Alvo:** `specs/002-crm-funil-vendas/design.md` (linhas 1 a 1443). FeatureRange 1..862; DetailedRange 863..1443. Sem norma de documento; o revisor leu só o documento.

## FeatureRange (linhas 1..862)

**What this proposes**

A feature 002 constrói só o backend do funil de vendas do CRM, que hoje é um protótipo com dados fictícios e não grava nada.

- **Dados:** 7 tabelas por tenant, para funis, etapas, motivos de perda, oportunidades, itens, atividades e histórico.
- **Lógica:**
  - services e três Actions de status: Ganhar, Perder (pelo usuário ou pelo sistema) e Reabrir;
  - uma policy por dono, que separa `crm.all_deals.view` de `crm.all_deals.edit`.
- **Rotas e permissões:**
  - 31 rotas de escrita e de busca;
  - 13 permissões novas;
  - padrões por cargo, que chegam também aos tenants existentes.
- **Valor da oportunidade:** sempre derivado dos itens, em centavos e sem float.
- **Status e trava:**
  - Ganho e Perdido são status separados da etapa;
  - a trava (`locked_at`) congela a oportunidade, mas ainda aceita atividades, transferência e transições do sistema.
- **Telas:** seguem no mock. A 003 as liga pelo `CrmDealQueryService`, que entrega as props no formato do mock.
- **Ganchos para a `proposta-no-funil`:** nascem prontos e testados, mas sem uso real:
  - Action de Ganho editável;
  - perda pelo sistema idempotente;
  - `lock`;
  - `hasQuote()` sempre falso;
  - `isDeletable()`.

**How the existing system works, per this document**

- **Mock atual:** o `TenantCrmController` devolve dados fixos para o kanban e a lista. As telas Vue agem só em memória.
- **Permissões:** só há duas `crm.*`, ambas do Administrador. Vendedor, Gestor e Analista não recebem nada, e os padrões de cargo só são aplicados no provisionamento.
- **Multi-tenant:** um banco por tenant (stancl/tenancy). O `$tenant->run` aninhado do mesmo tenant é no-op.
- **O que já existe:**
  - o catálogo unificado de serviços (001);
  - o `ContactService`, com busca e restauração por documento;
  - o `DocumentMaskHelper`;
  - o rate limiter `documents-lookup`;
  - as etapas da proposta (`Stage`/`StageService`), que motivam o prefixo `Crm`;
  - o `ConvertQuoteToProposalAction`, modelo das Actions.

## DetailedRange (linhas 863..1443)

**What this proposes**

A implementação tem seis fases, cada uma com um ponto de checagem de testes Pest via Sail:

1. **Banco e modelo:**
   - 9 migrations de tenant;
   - enums com os códigos e as mensagens de recusa;
   - models e factories;
   - `Product::isAvailable`.
2. **Permissões:**
   - a migration central;
   - o `applyCrmRoleDefaults`;
   - a reescrita declarada dos testes de permissão existentes.
3. **Domínio:**
   - exceções;
   - `MoneyHelper::lineGross`;
   - services, Actions e policy, com as assinaturas.
4. **Leitura e buscas:**
   - o rate limiter;
   - o `storeQuick`;
   - o seeder com as 5 oportunidades do mock.
5. **HTTP:**
   - Form Requests com as regras;
   - controllers com uma ordem fixa de `catch`;
   - as 31 rotas;
   - os testes de rota e de controller.
6. **Fechamento:**
   - documentação;
   - verificação com migrate e rollback duas vezes.

**How the existing system works, per this document**

- **Tenants nos testes:** a suíte usa `sharedTenant()`, que já recebe `applyRoleDefaults()` pelo `TenantRegistry`, e cria um segundo tenant com `createTenant()`. O tenant compartilhado não tem `tenant_modules`.
- **Form Requests:** são testados pelo helper `formRequest()`, que roda o `after()`.
- **Controllers:** são testados chamados direto, e não por HTTP.
- **Rotas sem permissão:** existe um comando da §8 que lista as rotas sem `PermissionMiddleware`.
- **Documentos:** o mutator do `Contact` (RN-CAD-01) guarda o documento só com dígitos.

## Achados

### 🟡 Major

**M1. O `ChangeCrmDealPipelineRequest` aceita `crm_stage_id`, mas a troca de funil não usa esse campo (linha 1336, contra as linhas 407, 1116 e a matriz na linha 391).**

- O Plano técnico manda sempre para a primeira etapa (menor `order`) do funil novo.
- A assinatura `changePipeline(int $id, int $pipelineId, User $actor, Tenant $tenant)` não recebe etapa.
- O documento não diz se a etapa informada é ignorada, validada ou usada no lugar da primeira. Com isso, o contrato da 003 fica ambíguo.

### 🟢 Nit

**N1. A J2 diz "Só atividades são aceitas" numa oportunidade ganha (linha 142).** A matriz (linhas 394 a 399) também aceita, numa `won`:
- transferência;
- perda pelo sistema;
- reabertura;
- exclusão.

**N2. Há duas respostas para uma oportunidade fora da visibilidade (linhas 469, 566 e 1235).**
- Uma oportunidade de outro dono "responde 403".
- O `detail` dá "não encontrado" (`firstOrFail`).

As duas se conciliam porque o controller da 003 autoriza antes. Mas o documento não diz isso.

**N3. Falta o valor de `probability` quando a etapa é criada sem ele (linhas 279 e 1345).** O request aceita o campo opcional, mas a coluna não é anulável e não tem padrão.

**N4. A trava não diz se exige um status (linhas 429 e 1126).** O `lock` recusa só uma oportunidade já travada. Ele não diz se aceita travar uma `open` ou uma `lost`.

**N5. O Analista falta no "Problema" (linha 55).** O texto cita só Vendedor e Gestor, mas o Analista também recebe os padrões (linhas 193 e 682).

**N6. IDs de outros documentos aparecem sem nenhuma glosa:**
- D-02 (exceção a), na linha 1416;
- P-13, na linha 105;
- P-10, citado para dois assuntos (linhas 786 e 865);
- A3, B13 e A7, do brief da integração (linhas 54 e 750);
- A1, A2, A14 e A16, da revisão r1 (linhas 265 a 268).

**N7. A "RN-CAD-01" é citada sem origem (linha 1261).**

## Conclusão

As duas faixas foram parafraseadas sem lacunas estruturais.

| Severidade | Quantidade |
| --- | --- |
| 🔴 Blocker | 0 |
| 🟡 Major | 1 |
| 🟢 Nit | 7 |
