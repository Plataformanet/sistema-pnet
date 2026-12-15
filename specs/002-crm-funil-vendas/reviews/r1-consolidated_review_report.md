# Relatório consolidado da revisão (rodada 1)

**Alvo:** `specs/002-crm-funil-vendas/design.md`, com 1231 linhas, revisado no modo consolidado e sem pausas. A divisão do documento foi esta:
- **FeatureRange:** linhas 1-783.
- **DetailedRange:** linhas 784-1231.

**Contexto dos revisores (GoldfishContext):**
- `specs/constitution.md`;
- `docs/convencoes_de_desenvolvimento.md`;
- `specs/violacoes-conhecidas.md`;
- `docs/modulos/crm/overview.md`;
- `specs/concepts_brief_integracao_crm.md`;
- `specs/002-crm-funil-vendas/concepts_brief.md`.

A Etapa 6 leu só o documento.

## Status das etapas

| Etapa | Revisores | Status | Relatório | B / M / N |
| --- | --- | --- | --- | --- |
| 5 Zoom Out inicial | `egm-zoom-out` (A e B) | completed | `zoom_out_report.md` | 0 / 5 / 9 |
| 6 Compreensão | `egm-comprehension` | completed | `comprehension_report.md` | 0 / 7 / 7 |
| 7 Crítica | `egm-design`, `egm-structural`, `egm-style` | completed | `critic_report.md` | 0 / 24 / 24 |
| 8 Zoom Out intermediário | `egm-zoom-out` | completed | `intermediate_zoom_out_report.md` | 0 / 10 / 9 |
| 9 Prontidão | `egm-implementation-readiness`, `egm-codebase-details`, `egm-style` | completed | `implementation_readiness_report.md` | 2 / 24 / 22 |

Todos os revisores terminaram, e nenhum precisou de nova tentativa.

**Prefixos de rastreio:** Z5 = Etapa 5, C6 = Etapa 6, K7 = Etapa 7, Z8 = Etapa 8, R9 = Etapa 9. Os Nits da Etapa 9 levam a forma R9-Nn.

**Depois de juntar os achados repetidos:** 2 Blockers, 27 ações Major e 12 grupos de Nit.

**Veredito:** a feature não pode ir para Aprovada (convenções §15.5). Há 2 Blockers e vários Majors abertos.

**Observação sobre a Etapa 8:** ela fez uma triagem que serve de guia. Quatro cortes em cascata (A1, A2, A3 e A4 abaixo) resolvem ou encolhem cerca de 12 achados das Etapas 6 e 7, e evitam que a correção deixe o design maior. Quando a Etapa 7 propõe um mecanismo novo e a Etapa 8 propõe uma saída menor, as duas aparecem lado a lado: a escolha é do autor.

---

## 🔴 Blockers

### B1. A Fase 2 quebra testes existentes que o plano não lista
- **Onde:** item 16, itens 18-19 e o ponto de checagem da Fase 2 (linhas 927-960).
- **Problema:**
  - `tests/Support/TenantRegistry.php:62-65` roda `applyRoleDefaults()` no tenant compartilhado. Com o item 16, o Gestor e o Analista passam a receber `crm.*` já no boot da suíte.
  - Isso quebra três testes: `CrmPermissionsTest.php:82`, `CrmPermissionsTest.php:102-108` e `TenantPermissionServiceTest.php:94`.
  - Os casos novos de padrão por cargo passam sem testar nada ou nunca disparam, porque o cargo já tem `crm.*`.
  - Falta dizer como a migration é chamada nos testes de idempotência.
- **Ação:**
  - Listar no plano cada teste afetado e a asserção nova (a §11 proíbe apagar teste sem aprovação).
  - Descrever o setup dos casos novos. Para remover as `crm.*` antes, usar o padrão de `CrmPermissionsTest.php:61-72`. Outra saída é usar `createTenant()`.
  - Usar `require` + `->up()` como precedente para chamar a migration.

### B2. Os itens de produto e de serviço não têm como ser testados
- **Onde:** itens 12, 14, 24 e 28 (linhas 890-912, 1007, 1042-1055, 1130).
- **Problema:**
  - `Product` não usa `HasFactory`.
  - Não existem `ProductFactory` nem `ProductCategoryFactory`, e a FK de categoria é obrigatória.
  - O tenant compartilhado não tem `products` nem `services` em `tenant_modules`. Por isso, todo item desses tipos seria recusado com `item_type_unavailable`, inclusive na J1.
- **Ação:**
  - Pôr na lista de arquivos o `Product.php` (que ganha `HasFactory`) e as duas factories.
  - Determinar que os testes com item de catálogo insiram linhas ativas em `tenant_modules`.

---

## 🟡 Major

### Cortes em cascata (triagem da Etapa 8)

#### A1. Trava conferida em duas camadas: a policy devolve 403 antes da mensagem da J4
- **Rastreio:** Z5-1, C6-3, C6-4, C6-9, K7-1, K7-2, K7-21, Z8-1, R9-4 e R9-N10.
- **Problema:**
  - As abilities `update` e `delete` negam a oportunidade travada, e o controller chama `Gate::authorize` antes do service. Na rota, a resposta sai como um 403 genérico, e não como "Esta oportunidade está travada: <motivo>.".
  - O `delete` recusa com `not_deletable`, e não com `locked`.
  - Falta dizer qual ability protege cada rota de oportunidade.
  - A autoria das atividades está no service, mas o teste dela está no `CrmDealPolicyTest`.
  - O `detail` chama a policy por dentro.
  - A frase da linha 430 põe o sujeito errado.
- **Ação, com duas saídas para o autor escolher:**
  - **(a) Proposta das Etapas 5 e 8:** a policy responde só "quem" (dono, `all_deals` e as permissões). O status e a trava são conferidos sempre pelo service ou pela Action, que devolvem o código de recusa. A tabela de rotas ganha uma coluna "Ability". Na `CrmDealPolicy` entram as abilities `addActivity`, `updateActivity` e `deleteActivity`. O `detail` deixa de chamar a policy. A janela entre a policy e o `lockForUpdate` vira risco aceito (P18).
  - **(b)** A policy continua conferindo a trava, com `Response::deny()` e a mesma mensagem, e a J4 passa a esperar um 403.

#### A2. Migration de `contacts.cell_phone`
- **Rastreio:** Z5-2, K7-10, K7-22, Z8-2 e R9-25 (parcial).
- **Problema:**
  - A migration muda o schema de outro módulo por uma conveniência de formulário.
  - Ela está fora das Metas, do inventário e do Deploy.
  - O `down()` não restaura o NOT NULL depois que houver nulos.
  - Falta a alternativa "copiar o telefone", que o projeto já usa em `ApplicantService.php:56-63` e `SellerService.php:43-50`.
- **Ação, com duas saídas:**
  - **(a)** O `storeQuick` grava `cell_phone = cell_phone ?? phone`. Saem o item 34, o risco da linha 645 e os testes que existem só por causa dela. O mock (`DealFormModal.vue:35-41`) já não tem campo de celular.
  - **(b)** A migration fica, e o design ganha:
    - a subseção "Alterações em tabelas existentes";
    - a migration nas Metas e no Deploy;
    - um `down()` que preenche `cell_phone` antes de voltar a NOT NULL;
    - a alternativa rejeitada;
    - o risco.

  *A decisão "Leitura 2" foi do autor no draft. Reabri-la é escolha dele.*

#### A3. Dois formatos de recusa, e afastamento da §7 sem registro
- **Rastreio:** Z5-10, K7-6 (§7), Z8-8 e R9-N3.
- **Problema:**
  - A `CrmDealTransitionException` vira erro de validação na chave `status`, e a `CrmCatalogInUseException` vira flash `warning`. A 003 recebe dois formatos.
  - O enum mistura recusas de estado com validações de entrada: `stage_mismatch`, `owner_without_permission` e `item_type_unavailable`.
  - Os endpoints JSON não seguem o `['message'=>…], 500` da §7.
- **Ação, com duas saídas:**
  - **(a)** As duas exceções viram `back()->with('warning', $e->getMessage())`, como manda a §7, e deixa de haver afastamento.
  - **(b)** A chave `status` fica, e a §7 entra em "Afastamentos de convenção" com o motivo.

  Nos dois casos, as validações de entrada saem do enum e passam a ser erro no campo certo.

#### A4. `unlock` e `unlocked` não têm consumidor
- **Rastreio:** Z5-4, C6-10 (parcial), Z8-19 e R9-N2 (parcial).
- **Problema:** nenhum fluxo da 002 nem da `proposta-no-funil` destrava uma oportunidade, e o `unlock` contradiz a trava permanente da R4. A assinatura dele também diverge entre as linhas 397 e 1009.
- **Ação:** retirar o `unlock` do service, do enum, do histórico, do contrato e dos testes.

### Escopo

#### A5. O CRUD de funis, etapas e motivos não tem consumidor na 002
- **Rastreio:** Z5-5, K7-34, Z8-10 e R9-N1.
- **Problema:**
  - O CRUD soma 12 rotas, 3 controllers e 7 Form Requests, e nada disso é chamado antes da 003.
  - Os dois motivos que rejeitam a Alternativa P não conferem com o próprio documento.
  - O modal de perda da 003 vai precisar ler os motivos de qualquer jeito.
- **Ação, com duas saídas:**
  - **(a)** levar leitura e escrita dos catálogos para a 003;
  - **(b)** manter na 002, reescrever o motivo da rejeição e registrar em Riscos que as respostas dessas rotas podem mudar.

### Regras de negócio e contrato

#### A6. `handleBySystem` não é idempotente e aceita `open`
- **Rastreio:** K7-3, Z5-11, Z8-9 e R9-5 (parcial).
- **Problema:** se a proposta for cancelada e depois excluída, a segunda chamada é recusada e desfaz a transação de quem chamou.
- **Ação:**
  - O método aceita só oportunidade `won` travada.
  - Numa oportunidade já `lost` por motivo de sistema, ele a devolve sem mudar nada.
  - O resto é recusado.
  - A regra entra na matriz e no "Contrato com a integração", e ganha um teste.

#### A7. Os códigos de recusa não estão definidos para cada ação e estado, nem a ordem das checagens
- **Rastreio:** R9-5, C6-3 (ordem), K7-33 (ordem) e R9-N2.
- **Problema:** estes casos não têm código definido:
  - ganhar a partir de `lost` ou de `won`;
  - perder (usuário) a partir de `won`;
  - `handleBySystem` com código inválido;
  - `changePipeline` para o mesmo funil;
  - `transfer` para o dono atual ou para um usuário inativo;
  - `lock` numa oportunidade já travada.

  Também não está definido o que vem primeiro, a checagem de `locked` ou a de `not_open`/`not_reopenable`.
- **Ação:** completar a matriz com o código de cada célula "não" e escrever a ordem das checagens. Se A1(a) for adotada, a matriz fica sendo a única fonte.

#### A8. "Perder sem motivo" se contradiz
- **Rastreio:** R9-6.
- **Problema:** a assinatura não aceita motivo nulo, o request exige o motivo e os testes esperam o erro em `status`.
- **Ação:** escolher uma das saídas:
  - `?int` sem `required`, com o erro em `status`;
  - o motivo exigido nos dois, com os testes corrigidos para a chave `crm_loss_reason_id`.

#### A9. Conta de dinheiro em float
- **Rastreio:** K7-12, Z8-7 e R9-7.
- **Problema:** `round(quantity × unit_price)` com `decimal:2` vira conta em float. Por exemplo, `0.29 × 50` dá 14, e não 15. A conta também aparece duplicada, no service e no `after()`.
- **Ação:** escrever a regra em inteiros (quantidade em centésimos) num método só do `App\Support\MoneyHelper`, sem bcmath, e testar o caso `0.29 × 50` (P-04).

#### A10. "Desconto maior que o bruto" é conferido numa camada e testado em outra
- **Rastreio:** R9-8 e R9-9.
- **Problema:**
  - A regra está só no Form Request, mas o teste é do service.
  - O `moneyRequestValidator` não roda o `after()`, então o caso nunca falha.
  - Para item de catálogo, o `unit_price` pode faltar.
- **Ação:**
  - Escolher a camada da regra.
  - Testar pelo `formRequest()` de `tests/Pest.php:166`.
  - Definir se `unit_price` é obrigatório para item de catálogo.

#### A11. Os campos aceitos e quem escolhe o dono não estão definidos
- **Rastreio:** K7-8, K7-36, Z8-16, Z8-18, R9-11 e R9-N2.
- **Problema:**
  - Falta dizer quais campos cada request aceita.
  - Se o update aceitar `user_id` ou a etapa, ele contorna a transferência e o histórico.
  - As regras dos 19 requests estão incompletas.
  - Um request só de lookup não serve aos três endpoints.
  - O dono válido tem três definições diferentes.
- **Ação:**
  - Montar uma tabela campo/regra/mensagem por request.
  - `user_id` entra só no store, e só com `crm.deal_owners.edit`.
  - Usar um critério único de dono válido (ativo e não excluído, com `crm.deals.edit`) no store, no transfer e no lookup.
  - Separar os requests de lookup.

#### A12. Os padrões por cargo não chegam ao tenant que ativa o CRM depois
- **Rastreio:** K7-4 e Z8-3.
- **Ação, com duas saídas:**
  - **(a)** registrar em Riscos, como risco aceito, que o administrador concede na tela de cargos (proposta da Etapa 8);
  - **(b)** um gancho na ativação do módulo (proposta da Etapa 7).

  A Etapa 8 também aponta que "não há produção" enfraquece o custo do afastamento da §9 em R2.

#### A13. O `down()` da migration de tenant usa o model `Permission` do Spatie
- **Rastreio:** K7-5, Z8-4 e R9-18.
- **Problema:** contradiz a Alternativa G, a V6 e a P-05, e põe um quarto arquivo no grep da V6.
- **Ação:** seguir `2026_12_04_100002_sync_services_permissions_and_remove_billable.php:38-43`, com `DB::table('permissions')->whereIn(...)->delete()` e `forgetCachedPermissions()`. Não é preciso método novo.

#### A14. `crm.all_deals.view` dá escrita sem dizer
- **Rastreio:** K7-7 e Z8-5.
- **Ação, com duas saídas:**
  - **(a)** trocar o rótulo para "Visualizar e alterar" e registrar em Riscos (Etapa 8);
  - **(b)** criar `crm.all_deals.edit` (Etapa 7).

#### A15. Dados pessoais na busca de contatos
- **Rastreio:** K7-9, Z8-6 e R9-20.
- **Problema:** com só `crm.*`, o Vendedor vê telefone e e-mail de todo o tenant. O lookup não tem o rate limit que existe em `documents-lookup`. O `storeQuick` revela se um CPF está cadastrado.
- **Ação:**
  - Tirar `phone` e `email` da saída do lookup.
  - Decidir sobre o rate limit: aplicar no padrão de `throttle:documents-lookup` ou registrar o motivo de não limitar.
  - Registrar o risco do `storeQuick`.

#### A16. A máscara de CPF/CNPJ duplica o `DocumentMaskHelper`
- **Rastreio:** Z5-3 e R9-17.
- **Ação:** usar `DocumentMaskHelper::mask()`, corrigir o exemplo da linha 499 e registrar que a P13 do brief foi ajustada.

#### A17. O histórico fica com IDs apagáveis e sem formato definido
- **Rastreio:** K7-11, C6-10, K7-33, Z8-11 e R9-12.
- **Problema:** o formato de `from_value` e `to_value` não está definido para `reopened` e para as datas. O `trigger_type` também não tem formato.
- **Ação:**
  - Gravar o nome da época em `from_value`/`to_value` para etapa, funil e dono.
  - Definir a string exata de cada evento (ISO-8601 UTC e um separador fixo).
  - Usar `getMorphClass()` no `trigger_type`.
  - Dizer que a `lost_note` é descartada na reabertura.

#### A18. As métricas estão ambíguas
- **Rastreio:** C6-5 e K7-14.
- **Ação:**
  - Definir a escala de `conversion_rate`: fração ou percentual.
  - Definir em uma linha como as fechadas excluídas entram na conta, e registrar em Riscos se for o caso.

#### A19. O read model deixa lacunas
- **Rastreio:** R9-13 e R9-10.
- **Problema:**
  - O dono excluído sai sem `withTrashed()`.
  - O que o `list` devolve não está definido.
  - As chaves de `items`, `activities` e `histories` no `detail` não estão definidas.
  - Não está dito de qual coluna de `contacts` saem o nome e o telefone, e a tabela não tem `name`.
- **Ação:** definir a coluna de origem de cada chave de saída. `AccountService::searchContact` pode servir de modelo.

#### A20. O teste de isolamento da J7 supõe 404 para o ID do outro tenant
- **Rastreio:** K7-13 e R9-14.
- **Ação:** reescrever a J7 e a linha 432 com `createTenant()`. Usar um ID que não existe em T1 e conferir títulos distintos.

### Plano, testes e verificação

#### A21. O `try/catch (\Throwable)` engole 403 e 404, e falta o finder
- **Rastreio:** R9-3.
- **Ação:**
  - Criar `CrmDealService::findById` e um finder para atividades.
  - Chamar `Gate::authorize` fora do `try`.
  - Fixar a ordem dos `catch`.

#### A22. Há funcionalidade sem teste
- **Rastreio:** R9-15 e R9-N6.
- **Ação:**
  - Criar `CrmActivityServiceTest` e `CrmLossReasonServiceTest`.
  - Cobrir a criação com outro dono, o `storeStage`, o `toggleActive` e o lookup de donos.
  - Pôr os arquivos novos nos pontos de checagem.

#### A23. A verificação usa comandos errados
- **Rastreio:** R9-16 e C6-13.
- **Ação:**
  - Escrever `migrate --path=database/migrations/central` e `tenants:rollback --step=N`.
  - Escrever o comando de rotas sem permissão da §8.
  - Dizer se a migration central também é revertida.

#### A24. O seeder está subespecificado e se contradiz
- **Rastreio:** Z5-9, C6-6 e R9-19.
- **Ação:**
  - Escolher uma fonte só: a linha 518 ou o item 36.
  - Montar uma tabela deal a deal (etapa, prioridade, itens que dão o `total_value`, autores).
  - Usar `firstOrCreate` para o seeder poder rodar de novo.
  - Corrigir a linha 1226, que fala em "as do mock".

#### A25. O plano não reusa o que já existe
- **Rastreio:** R9-21 e Z5-6.
- **Ação:**
  - Usar `Service::available()`/`isAvailable()` e decidir se o `Product` ganha um equivalente.
  - Citar `getContactByCpfCnpj` e o arranjo `run` + `transaction` exigido por `restoreByDocument`.
  - Dar ao `storeQuick` um nome de ponto de reuso.

### Estrutura e texto

#### A26. "Afastamentos de convenção" e "Riscos" incompletos
- **Rastreio:** K7-6, K7-16, Z8-8 e Z8-15.
- **Problema:** faltam três afastamentos:
  - §2: o frontend fica para a 003;
  - §7: depende de A3;
  - §8: ações fora da lista (`stage`, `win`, `reorder`…).

  Há também riscos registrados fora da seção Riscos.
- **Ação:**
  - Uma linha por afastamento.
  - Riscos no formato risco + impacto + "Mitigação:" ou "Risco aceito:", com ponteiros nas outras seções.

#### A27. Ambiguidades de termo e de ID
- **Rastreio:** C6-1, K7-20, K7-18, R9-22, R9-23, R9-24, R9-25, R9-26, C6-2, K7-15, Z8-14, K7-17, K7-19, C6-7 e K7-23/24.
- **Ação:**
  - **Trava:** usar "trava" só para `locked_at`, e "bloqueio de linha (`lockForUpdate`)" para o outro sentido.
  - **IDs:** reforçar a legenda `Pn` (brief) × `P-nn` (constituição), na linha 7 e no início do Plano detalhado.
  - **"Aceita qualquer status e trava" (linhas 1006 e 1016):** reescrever.
  - **Linha 924:** dizer que o PHPDoc *registra*, e não *corrige*, a referência antiga (P-06).
  - **Item 46:** "alterar na conclusão, só se o autor pedir" (D-02), incluindo o `cell_phone` se A2(b) for a escolha.
  - **"Leva horas":** citar a fonte da duração (WSL2 em HD) ou retirar.
  - **Diagrama de estados:** remover ou reduzir às setas de status, porque a matriz é a fonte.
  - **Tabela de decisões:** corrigir os ponteiros errados (P13 e "Banco do tenant").
  - **Alternativas D e J:** reescrever os motivos de rejeição.
  - **Cargos:** dizer o que faz o `RedirectProposalRestrictedUsersMiddleware` e qual valor do `RolesEnum` corresponde a cada cargo.
  - **Volume e índices:** marcar "centenas a poucos milhares" como premissa. Trocar "cobertas pelos índices" por "aceitável para o volume esperado" (a Etapa 8 desaconselha índices compostos).

---

## 🟢 Nits (agrupados)

| Grupo | Rastreio | Ação resumida |
| --- | --- | --- |
| N1. Assinaturas duplicadas e divergentes | Z5-8, C6-11, K7-35, R9-N9 | Assinaturas só no Plano detalhado, com tipo de retorno; `metrics` recebe `Tenant`; PHPDoc da P-01 em `record` |
| N2. Unique `(pipeline, order)` | Z5-7, K7-38, Z8-13 | Índice simples e reordenação no padrão de `StageService::moveTo` |
| N3. Padrões por cargo por dois caminhos | Z5-12 | O `applyRoleDefaults()` chama o `applyCrmRoleDefaults()`; o `crmRoleDefaults()` fica privado |
| N4. Permissões e contagens | Z5-13, C6-8, K7-25 | Registrar por que `crm.loss_reasons.view` nasce já; dizer "12 novas + 2 = 14"; cinco campos de métrica |
| N5. Problema 1 e tempo verbal | Z5-14, K7-39, K7-40 | Dizer que a 002 só prepara o terreno e que a 003 entrega a solução; não usar o presente para o que ainda não existe |
| N6. Identificadores sem definição | C6-12, R9-N15, R9-N22 | Explicar `sharedTenant()`, `RN-CAD-01`, `forTenant` e o retorno de `hasModule` |
| N7. Seed do funil padrão | C6-14, R9-N7, K7-38 | Explicar o cenário de "outro padrão" e o setup do caso; definir `board()` sem padrão |
| N8. Matriz e jornadas | K7-27, K7-29, K7-42 | Legenda antes da matriz; um sub-item por "Então"; um marcador de lista só |
| N9. Diagrama, links e títulos | K7-30, K7-31, K7-32, K7-26 | Completar o diagrama de fluxo; links relativos; H4 em "Padrões por cargo"; reunir os "Ajustes ao brief" |
| N10. Colunas e factories | K7-28, R9-N11, K7-37 | Tipos de `loss_reason_*`; `HasFactory` sem factory; chaves esperadas fixadas no teste PHP |
| N11. Plano e pontos de checagem | R9-N4, R9-N5, R9-N8, R9-N12, R9-N19, R9-N20, R9-N21 | Textos de flash; `ClientServiceTest` no checkpoint da Fase 1; autor da atividade × visibilidade; "Por quê" vazios; caso das 23h30 |
| N12. Estilo pt-BR | K7-41, K7-43 a 48, R9-N13, R9-N14, R9-N16 a N18 | Coloquialismos, fragmentos sem verbo, números por extenso, `1,5` → `1.5`, "de sistema" |

---

## Matriz de rastreabilidade

| Achado bruto | Ação | Achado bruto | Ação |
| --- | --- | --- | --- |
| Z5-1 | A1 | K7-21 | A1 |
| Z5-2 | A2 | K7-22 | A2 |
| Z5-3 | A16 | K7-23, K7-24 | A27 |
| Z5-4 | A4 | K7-25 | N4 |
| Z5-5 | A5 | K7-26 | N9 |
| Z5-6 | A25 | K7-27 | N8 |
| Z5-7 | N2 | K7-28 | N10 |
| Z5-8 | N1 | K7-29 | N8 |
| Z5-9 | A24 | K7-30, K7-31, K7-32 | N9 |
| Z5-10 | A3 | K7-33 | A7, A17 |
| Z5-11 | A6 | K7-34 | A5 |
| Z5-12 | N3 | K7-35 | N1 |
| Z5-13 | N4 | K7-36 | A11 |
| Z5-14 | N5 | K7-37 | N10 |
| C6-1 | A27 | K7-38 | N2, N7 |
| C6-2 | A27 | K7-39, K7-40 | N5 |
| C6-3 | A1, A7 | K7-41 a K7-48 | N12 (K7-42 → N8) |
| C6-4 | A1 | Z8-1 | A1 |
| C6-5 | A18 | Z8-2 | A2 |
| C6-6 | A24 | Z8-3 | A12 |
| C6-7 | A27 | Z8-4 | A13 |
| C6-8 | N4 | Z8-5 | A14 |
| C6-9 | A1 | Z8-6 | A15 |
| C6-10 | A17, A4 | Z8-7 | A9 |
| C6-11 | N1 | Z8-8 | A3, A26 |
| C6-12 | N6 | Z8-9 | A6 |
| C6-13 | A23 | Z8-10 | A5 |
| C6-14 | N7 | Z8-11 | A17 |
| K7-1 | A1 | Z8-12 | A27 |
| K7-2 | A1 | Z8-13 | N2 |
| K7-3 | A6 | Z8-14 | A27 |
| K7-4 | A12 | Z8-15 | A26, A27 |
| K7-5 | A13 | Z8-16 | A11 |
| K7-6 | A3, A26 | Z8-17 | A18, A17 |
| K7-7 | A14 | Z8-18 | A11 |
| K7-8 | A11 | Z8-19 | A4 |
| K7-9 | A15 | R9-1 | B1 |
| K7-10 | A2 | R9-2 | B2 |
| K7-11 | A17 | R9-3 | A21 |
| K7-12 | A9 | R9-4 | A1 |
| K7-13 | A20 | R9-5 | A7, A6 |
| K7-14 | A18 | R9-6 | A8 |
| K7-15 | A27 | R9-7 | A9 |
| K7-16 | A26 | R9-8, R9-9 | A10 |
| K7-17 | A27 | R9-10 | A19 |
| K7-18 | A27 | R9-11 | A11 |
| K7-19 | A27 | R9-12 | A17 |
| K7-20 | A27 | R9-13 | A19 |
| R9-14 | A20 | R9-15 | A22 |
| R9-16 | A23 | R9-17 | A16 |
| R9-18 | A13 | R9-19 | A24 |
| R9-20 | A15 | R9-21 | A25 |
| R9-22 a R9-26 | A27 (R9-25 também A2) | R9-N1 | A5 |
| R9-N2 | A7, A11, A4 | R9-N3 | A3 |
| R9-N4, N5, N8, N12, N19, N20, N21 | N11 | R9-N6 | A22 |
| R9-N7 | N7 | R9-N9 | N1 |
| R9-N10 | A1 | R9-N11 | N10 |
| R9-N13, N14, N16, N17, N18 | N12 | R9-N15, R9-N22 | N6 |

## Decisões que cabem ao autor

Estas ações têm mais de uma saída defensável:
- **A1:** em que camada fica a trava.
- **A2:** migration de `cell_phone` ou cópia do telefone.
- **A3:** formato da recusa.
- **A5:** catálogos na 002 ou na 003.
- **A12:** gancho na ativação ou risco aceito.
- **A14:** rótulo novo ou permissão nova.
- **A15:** rate limit.

As demais são correções com uma resposta só.
