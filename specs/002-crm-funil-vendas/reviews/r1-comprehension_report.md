# Relatório de compreensão (Etapa 6)

**Alvo:** `specs/002-crm-funil-vendas/design.md`. São duas faixas: FeatureRange, linhas 1-783, e DetailedRange, linhas 784-1231.
**Revisor:** `egm-comprehension`, que terminou a leitura. Ele leu só o documento. Para conferir os códigos P2–P23, R1–R4 e as decisões 1–15, abriu o `concepts_brief.md` linkado. Para conferir os cargos, abriu o `app/Enums/RolesEnum.php`.

**Severidades:** 0 Blocker, 7 Major, 7 Nit.

## What this proposes

A feature 002 constrói o backend do funil de vendas do CRM, que hoje é só um mock visual. No banco do tenant, ela cria 7 tabelas:

- funis;
- etapas;
- motivos de perda;
- oportunidades;
- itens;
- atividades;
- histórico.

Também cria os services de escrita e de leitura. Há ainda três Actions de status (Ganho, Perda e Reabertura), que atendem também as chamadas "do sistema".

A trava é um estado gravado no registro. Cada usuário vê as oportunidades de que é dono, e quem tem a permissão `crm.all_deals.view` vê todas. A feature traz ainda:

- 12 permissões novas;
- padrões por cargo, aplicados também aos tenants que já existem;
- 31 rotas de escrita e de busca;
- um cadastro rápido de contato, que exige tornar `contacts.cell_phone` anulável.

As telas continuam no mock até a 003 (R1). O contrato da tela fica no `CrmDealQueryService` e é testado direto. Os pontos de extensão para a `proposta-no-funil` (`hasQuote()`, `isDeletable()`, `lock/unlock` e `handleBySystem`) nascem prontos, mas quase vazios. A execução tem seis fases, e cada uma termina num ponto de checagem com testes Pest.

## How the existing system works, per this document

Hoje o `TenantCrmController` serve dados fixos no código para `/crm/kanban` e `/crm/list`, e as telas Vue só mexem na memória do navegador. O banco do tenant não tem nenhuma tabela do CRM.

Existem só duas permissões, `crm.deals.view` e `crm.pipelines.view`, e só o Administrador as recebe, quando o plano tem o módulo. Os padrões por cargo (`TenantPermissionService::applyRoleDefaults`) rodam só no provisionamento e não dão nada a Vendedor nem a Gestor.

O projeto já tem Actions que recebem o `Tenant` e abrem `$tenant->run` + `DB::transaction`, como a `ConvertQuoteToProposalAction`. Um `run` aninhado do mesmo tenant não faz nada.

Há também um cadastro unificado de contatos, em que `email`, `phone` e `cell_phone` são NOT NULL. A `Contact::hasRemainingRoles()` decide quando apagar um contato que ficou sem papel.

## Achados

### 1. A palavra "trava" tem dois sentidos (Major)
**Escopo:** linhas 229, 335, 384, 644 e 1010.

No domínio, "trava" é o estado gravado em `locked_at`/`locked_reason`, que impede editar os itens. O documento usa a mesma palavra para o lock de linha do banco (`lockForUpdate`):

- A linha 229 diz: "Toda escrita numa oportunidade existente a trava com `lockForUpdate`".
- A linha 335 diz que o recálculo roda "com a oportunidade travada". Quem lê pela definição de domínio entende o contrário do que se quer, porque uma oportunidade travada não aceita mudança de item.
- A linha 384 mistura os dois sentidos na mesma frase: "Trava a oportunidade e confere que ela está aberta e sem trava".

Só a linha 644 qualifica o termo, como "trava de linha".

**Sugestão:** reservar "trava" para o estado de domínio e escrever "lock de linha" ou "`lockForUpdate`" para o banco.

### 2. O diagrama de estados contradiz a matriz de ações (Major)
**Escopo:** linhas 351-361 contra 363-373.

No diagrama, a seta `won → lost` tem o rótulo "Lose (usuário ou sistema)". Na matriz, "Perder (usuário)" numa `won` é "não", e só "Perder (sistema)" é aceito.

O diagrama também desenha uma segunda seta, "lost ◄── Lose (usuário, de open)". Ela repete a seta de baixo e confunde a leitura.

**Sugestão:** a linha 375 diz que a fonte é a matriz. O diagrama deve mostrar que só o sistema perde uma Ganha.

### 3. A J4 promete uma mensagem que o plano não produz em todas as operações (Major)
**Escopo:** linhas 157-158, 165, 1003, 1027 e 1035-1036.

A J4 diz que editar, mover, excluir ou reabrir uma oportunidade travada é recusado com "Esta oportunidade está travada: <motivo>.". O plano não entrega essa mensagem em três casos:

- **Exclusão:** o `delete` do service usa `! isDeletable()` (linha 1003) e recusa com `not_deletable` ("Esta oportunidade não pode ser excluída.").
- **Pela rota:** a policy nega `update` e `delete` numa travada (linhas 375 e 1035-1036), e o controller chama `Gate::authorize` antes do service (linha 1164). A resposta seria um 403, e não o erro de validação na chave `status`.
- **Perdida pelo sistema:** ela continua travada. A J4 espera `not_reopenable`, e para isso essa checagem precisa vir antes da de `locked`. O documento não escreve a ordem das checagens.

**Sugestão:** dizer, para cada operação e cada camada (policy, service ou Action), qual código e qual resposta HTTP cada recusa gera.

### 4. Não está dito qual ability da policy autoriza Ganhar, Perder, Reabrir e mover (Major)
**Escopo:** linhas 431, 1031-1039 e 1164.

A policy tem `view`, `update`, `delete`, `addActivity` e `transfer`. A linha 431 omite `addActivity`, que aparece na 1037. Nenhum trecho diz qual ability usam os controllers `TenantCrmDealStageController`, `TenantCrmDealStatusController` e `TenantCrmDealItemController`. As duas respostas possíveis dão resultados diferentes:

- **Se for `update`:** a policy já devolve 403 numa travada, e o código `locked` da Action nunca chega ao usuário pela rota (ver achado 3).
- **Se for `view`:** a trava fica conferida só no service.

A escolha muda o contrato que a 003 vai consumir.

### 5. A escala de `conversion_rate` é ambígua (Major)
**Escopo:** linha 443.

O texto diz "ganhas ÷ (ganhas + perdidas) ... com uma casa decimal". Isso pode sair como fração (`0.3`) ou como percentual (`34.8`). O brief mostra o exemplo "34,8% de 23" (decisão 15), mas o design não diz a escala. O campo faz parte do contrato da 003 e é coberto por teste de formato, então a escala precisa estar escrita.

### 6. O texto sobre o seeder se contradiz (Major)
**Escopo:** linha 518 contra linhas 1110-1111.

A linha 518 diz que o `CrmDealSeeder` usa "os contatos e usuários fictícios do `TenantContactSeeder` e do `TenantUserSeeder`". O item 36 diz que ele cria os contatos pela `ContactFactory` e cria dois usuários Vendedor (Carlos Eduardo e Mariana Silva).

Quem implementa não sabe se reaproveita os dados ou cria novos. Também não sabe se o seeder depende de outros seeders terem rodado antes.

### 7. O cargo "Vendedor" e o middleware do grupo de rotas pressupõem conhecimento (Major)
**Escopo:** linhas 522 e 691.

As rotas ficam no grupo `Authenticate` + `RedirectProposalRestrictedUsersMiddleware`, e o documento não diz o que esse middleware faz nem quem ele redireciona. A linha 691 chama "Vendedor do imóvel" de usuário externo.

O `RolesEnum` tem `SELLER` e `PROPERTY_SELLER`, mas o design nunca diz que o "Vendedor" do CRM é o `seller`, e não o `property_seller`. Sem isso, o leitor não consegue concluir que o Vendedor das jornadas J1 e J5 passa pelo middleware.

**Sugestão:** uma frase sobre o middleware e o valor do enum de cada cargo citado (Vendedor, Gestor, Analista e Cliente).

### 8. As contagens 12 e 14 aparecem sem ligação (Nit)
**Escopo:** linhas 185, 587, 619, 946 e 949.

O documento fala em "12 permissões novas" e em "todas as 14 `crm.*`", em lugares diferentes. Nenhum deles diz que 14 é a soma das 12 novas com as 2 que já existem.

### 9. A frase sobre onde a policy é chamada confunde (Nit)
**Escopo:** linha 430.

A frase é: "As Actions e os services carregam a oportunidade e chamam a policy no controller". Ela sugere que as Actions e os services chamam a policy. O item 40 mostra o contrário: o controller carrega e autoriza, e o service recarrega por ID.

Além disso, o `detail` do `CrmDealQueryService` chama a policy por conta própria (linha 1085). É uma exceção à regra da linha 430, e a linha 430 não a assinala.

### 10. O formato de `from_value`/`to_value` não está definido em alguns eventos (Nit)
**Escopo:** linhas 298, 420 e 422.

- **Evento `reopened`:** `from_value` guarda "`won_at`/`lost_at` anterior e status" numa só string(255), e o documento não diz como os dois valores são codificados nela.
- **Evento `unlocked`:** guardar `locked_reason` em `to_value` não tem sentido evidente.
- **`trigger_type`:** o formato também não é definido (nome de classe ou alias de morph). A `proposta-no-funil` depende dele.

### 11. A assinatura de `metrics` difere das irmãs (Nit)
**Escopo:** linha 436 contra linhas 509-514.

`board`, `list` e `detail` recebem o `Tenant`. A `metrics(User, CrmPipeline)` não recebe, e o documento não diz se ela exige um contexto de tenant já inicializado.

### 12. Identificadores do projeto aparecem sem definição nem link (Nit)
**Escopo:** linhas 397, 607, 788, 1007 e 1103.

Cada um destes precisa de meia frase ou de um link:

- `sharedTenant()`, um helper de teste;
- `RN-CAD-01`, uma regra de negócio citada sem link;
- `forTenant(...)`, em `apply(forTenant(tenant()))`;
- "P-01, segunda forma";
- `$tenant->hasModule(['products', 'services'])`: como recebe um array, não fica claro como confere um tipo só.

### 13. O ponto de checagem da Fase 5 não escreve o comando (Nit)
**Escopo:** linhas 1198 e 1225.

O texto cita "o comando de rotas sem permissão da §8" sem escrevê-lo. Para rodar o ponto de checagem, o leitor precisa abrir as convenções.

### 14. Um caso testado do seed fica sem explicação (Nit)
**Escopo:** linhas 310, 838 e 911.

O documento testa o caso em que um tenant já teria "outro funil marcado como padrão" antes da migration que cria a tabela. Ele não explica em que situação real isso acontece nem por que o caso é testado.

**Sugestão:** uma frase sobre o cenário, por exemplo a reexecução depois de um rollback.

## Conclusão do revisor

Não há Blocker: as seções se ligam, e o revisor conseguiu parafrasear todas. Para quem chega sem contexto, o que mais confunde é a trava, a matriz de ações e o contrato HTTP das recusas (achados 1 a 4).
