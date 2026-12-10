# Relatório consolidado da revisão (rodada 2)

**Alvo:** `specs/002-crm-funil-vendas/design.md` (1443 linhas). A faixa da especificação (FeatureRange) vai da linha 1 à 862, e a do plano de implementação (DetailedRange) da 863 à 1443.

**Modo:** relatório consolidado, com todas as etapas.

**Contexto dado aos revisores:**
- `specs/constitution.md`
- `docs/convencoes_de_desenvolvimento.md`
- `specs/violacoes-conhecidas.md`
- `docs/modulos/crm/overview.md`
- `specs/concepts_brief_integracao_crm.md`
- `specs/002-crm-funil-vendas/concepts_brief.md`

## Relatórios de cada etapa

| Etapa | Relatório | 🔴 | 🟡 | 🟢 |
| --- | --- | --- | --- | --- |
| 5. Zoom Out inicial | `r2-zoom_out_report.md` | 0 | 3 | 12 |
| 6. Compreensão | `r2-comprehension_report.md` | 0 | 1 | 7 |
| 7. Crítica | `r2-critic_report.md` | 1 | 17 | 32 |
| 8. Zoom Out intermediário | `r2-intermediate_zoom_out_report.md` | 0 | 2 | 11 |
| 9. Prontidão para implementação | `r2-implementation_readiness_report.md` | 2 | 16 | 27 |

**Depois de juntar os achados repetidos:** 3 🔴 Blockers, 25 🟡 Majors e 16 🟢 grupos de Nits.

**Veredito:** a especificação não pode ser aprovada nesta rodada. Os 3 Blockers e os 25 Majors precisam ser resolvidos ou recusados com justificativa (§15).

Os IDs abaixo (B, A, N) valem só para esta rodada. Nenhum deles coincide com os da rodada 1.

---

## 🔴 Blockers

### B1. As abilities de atividade nunca chegam à `CrmDealPolicy`
- **Origem:** Etapa 9 B1; Etapa 5 #1.
- **Linhas:** 398, 468, 593–594, 1163 e 1364.
- **Problema:** `updateActivity(User, CrmActivity)` e `deleteActivity(User, CrmActivity)` não funcionam como declaradas.
  - O Gate escolhe a policy pela classe do primeiro argumento, então procura uma `CrmActivityPolicy`, que não existe.
  - Por isso, editar ou excluir uma atividade daria sempre 403.
  - Um teste que chama o método da policy direto passaria mesmo assim.
- **Correção:** seguir o padrão de `ProposalPolicy::downloadDocument(User, Proposal, ProposalDocument)` (`ProposalPolicy.php:72`).
  - As assinaturas passam a ser `(User, CrmDeal, CrmActivity)`.
  - O controller chama `Gate::authorize('updateActivity', [$activity->deal, $activity])`.
  - O item 31 testa pela `Gate`.
  - O item 43 ganha um caso de atividade.

### B2. A J7 quebra o isolamento por transação da suíte
- **Origem:** Etapa 9 B2.
- **Linhas:** 868, 1046 e 1304.
- **Problema:** criar um segundo tenant dentro de um teste com `sharedTenant()` deixa o banco compartilhado sujo.
  - A criação chama `purgeTenantConnection()`, que derruba a conexão e perde a transação aberta por `beginShared()`.
  - O que vier depois grava de vez no banco compartilhado.
  - Além disso, `provisionTenantForPermissions()` é local do `TenantPermissionServiceTest`.
- **Correção:**
  - A J7 vai para um arquivo próprio (`tests/Feature/CrmTenantIsolationTest.php`), sem `sharedTenant()`, com dois tenants reais.
  - O item 18 perde a opção `provisionTenantForPermissions()`.

### B3. A busca de contatos permite reconstruir o CPF/CNPJ completo
- **Origem:** Etapa 7 B1.
- **Linhas:** 537, 542, 716 e 852.
- **Problema:** a busca aceita trechos dos dígitos (`LIKE %digits%`, como em `AccountService.php:751-752`), e a máscara do `DocumentMaskHelper` mostra os 6 dígitos do meio.
  - Testando um dígito por vez nas pontas, cerca de 10 consultas descobrem cada dígito escondido.
  - Com 30 consultas por minuto, um Vendedor recupera o documento inteiro em poucos minutos.
  - Isso torna falsa a frase "nunca sai na busca", contra a P-08.
- **Decisão do autor:**
  - **(a)** a busca por documento exige o documento completo (match exato, como o `TenantApplicantLookupController`), e a busca parcial vale só para o nome;
  - **(b)** a busca parcial continua, mas a resposta não traz nenhum dígito do documento.

---

## 🟡 Majors

### A1. O `crm_stage_id` no `ChangeCrmDealPipelineRequest` é ignorado pelo domínio
- **Origem:** Etapa 6 M1; Etapa 5 #3; Etapa 9 M4; Etapa 8 #5.
- **Linhas:** 391, 407, 1116 e 1336.
- **Correção:** escolher uma das saídas.
  - **(a)** tirar o campo do request.
  - **(b)** juntar "mover de etapa" e "trocar de funil" num `moveToStage` só, que deduz o funil a partir da etapa. Isso muda a P7.

### A2. O motivo de perda é validado como recusa de domínio, e não como erro no campo
- **Origem:** Etapa 5 #2; Etapa 7 M8.
- **Linhas:** 151, 384–405, 420, 442, 939 e 1337.
- **Problema:** a falta do motivo, o motivo de sistema e o motivo desativado chegam à tela como flash `warning`. Isso contradiz a regra da linha 442. Os três códigos também não estão na matriz, que "prevalece".
- **Correção:**
  - O `LoseCrmDealRequest` exige `crm_loss_reason_id` com `Rule::exists(...)->where('is_system', false)->where('is_active', true)`.
  - Os códigos ficam na Action só como guarda e entram na matriz.
  - A ordem das checagens do `LoseCrmDealAction` é escrita.

### A3. O 403 da trava não chega à tela
- **Origem:** Etapa 7 M1.
- **Linhas:** 160, 268, 403, 467 e 575.
- **Problema:** não há tratamento de `AuthorizationException` para o Inertia, então a mensagem `locked` da policy se perde. A mesma regra ("não pode editar") sai por dois canais:
  - 403 quando a oportunidade está travada;
  - `warning` quando está `won` sem trava.
- **Decisão do autor:**
  - **(a)** a policy responde só "quem pode", e a trava passa para o service/Action, com `warning`;
  - **(b)** o 403 continua, e o design diz como ele chega à tela (handler em `bootstrap/app.php` ou contrato com a 003).

### A4. O código de recusa não sai pela rota, e o afastamento da P10 do brief não foi registrado
- **Origem:** Etapa 7 M2 e N12; Etapa 5 #12.
- **Linhas:** 262–268, 508, 543, 575 e 952.
- **Problema:** com `back()->with('warning')`, o `CrmTransitionRefusalEnum` não chega a quem chama a rota.
- **Correção:**
  - Registrar em "Ajustes ao brief" os afastamentos da P10 (flash em vez de `status`), da P21 (sem `unlocked`) e da P13 (busca sem telefone e e-mail).
  - Dizer como a `proposta-no-funil` vai pedir a confirmação do Ganho.

### A5. Funis e etapas não podem ser desativados
- **Origem:** Etapa 7 M3.
- **Linhas:** 276, 280 e 489–496.
- **Problema:** uma etapa onde uma única oportunidade fechou (inclusive uma excluída) nunca mais pode ser excluída. Como não há `is_active`, ela fica no quadro para sempre.
- **Decisão do autor:**
  - **(a)** `is_active` em funis e etapas, como nos motivos;
  - **(b)** registrar como risco aceito, com uma alternativa avaliada.

### A6. O cadastro rápido deixa contatos órfãos e permite restaurar contatos excluídos
- **Origem:** Etapa 7 M4.
- **Linhas:** 514, 516–531 e 716.
- **Problema:**
  - Um contato sem papel, depois que a oportunidade é excluída, fica retido sem finalidade (LGPD).
  - Quem só tem `crm.deals.create` restaura um contato que o módulo Cadastros excluiu.
- **Decisão do autor:**
  - excluir a oportunidade chama `Contact::deleteIfOrphaned()`, ou a retenção vira risco aceito;
  - o cadastro rápido pode ou não restaurar um contato excluído.

### A7. A resposta de `tenant.crm.contacts.store` não está definida no Plano técnico
- **Origem:** Etapa 7 M5; Etapa 9 N19.
- **Linhas:** 518–531, 541, 575 e 716.
- **Problema:** o item 40 já fala em JSON, mas o Plano técnico diz que toda escrita responde com redirect.
- **Correção:** fixar no Plano técnico:
  - o JSON `{contact: {id, name, type, document_masked}}`, com status 201 (novo) ou 200 (existente);
  - o formato do erro de validação;
  - o teste.

### A8. Faltam alternativas para as decisões que mudaram o brief
- **Origem:** Etapa 7 M6.
- **Linhas:** 260–268 e 720–846.
- **Correção:** acrescentar alternativas avaliadas para:
  - a trava na policy;
  - `all_deals.edit` contra `all_deals.view`;
  - "vale a última gravação" contra a concorrência otimista;
  - a máscara do `DocumentMaskHelper` e o e-mail obrigatório.

### A9. O `won_at` fica indefinido quando o sistema perde uma oportunidade ganha
- **Origem:** Etapa 7 M7.
- **Linhas:** 293, 394, 421 e 478.
- **Problema:** se o `won_at` continuar preenchido, a métrica `won_this_month` conta uma oportunidade que já está `lost`.
- **Correção:**
  - Declarar a invariante (`won_at` é zerado, ou a métrica filtra `status = won`).
  - Testar a sequência ganho → perda pelo sistema → métricas.

### A10. Metas e jornadas não cobrem todo o escopo
- **Origem:** Etapa 7 M9 e M10.
- **Linhas:** 63–101 e 121–202.
- **Correção:**
  - Novas metas: "Apoio ao Vendedor" (buscas e cadastro rápido), "Métricas" e "Motivos de perda".
  - Novas jornadas:
    - J8, gestão de funis, etapas e motivos;
    - J9, atividades de outro autor;
    - J10, cadastro rápido e buscas.

### A11. IDs sem fonte e decisões da r1 sem link
- **Origem:** Etapa 7 M11 e M12; Etapa 6 N6 e N7; Etapa 8 #4.
- **Linhas:** 6–8, 54, 105, 256, 265–268, 738, 750, 804, 846, 865 e 1261.
- **Problema:** as letras A e B são usadas por três séries ao mesmo tempo:
  - os achados do brief da integração;
  - os achados da r1;
  - as Alternativas deste documento.
- **Correção:**
  - Tirar do texto os IDs da r1 e linkar `reviews/r1-consolidated_review_report.md` (ou o commit) onde a decisão é citada.
  - Estender a legenda da linha 8 com prefixos, `D-nn` e `RN-CAD-01`.
  - Remover a legenda repetida na linha 865.

### A12. Contradições internas
- **Origem:** Etapa 7 M13–M17 e N4; Etapa 6 N1; Etapa 9 N24.
- **Correção:** cinco pontos.
  - **J2 (linha 142):** "Só atividades são aceitas" contradiz a matriz. Escrever "editar e mover são recusados (`not_open`); as demais ações seguem a matriz".
  - **Coluna "Travada" (linha 386):** reescrever a regra de leitura como "status **e**, se travada, Travada".
  - **`down()`:**
    - A linha 859 ("remove só o que criou e não tem uso") vale só para a `seed_crm_defaults`.
    - A linha 668 cita como precedente um `down()` que só limpa o cache.
  - **Concorrência (linhas 237 e 711):** toda escrita bloqueia a linha, mas só as transições reconferem o estado. Nos campos comuns vale a última gravação, e a edição anterior se perde sem aviso.
  - **Transação aninhada (linhas 264, 421 e 803):**
    - citar a evidência do savepoint ou restringir a frase ao `run`;
    - reescrever a linha 421;
    - alinhar a 803 com a 264.

### A13. O `StoreCrmPipelineRequest` não valida as etapas, e as etapas não têm valor padrão
- **Origem:** Etapa 8 #1; Etapa 9 M3; Etapa 6 N3.
- **Linhas:** 279, 492, 1090 e 1343–1346.
- **Problema:** com `validated()`, `stages` nunca chega ao service. Além disso, `color` e `probability` são NOT NULL e não têm padrão.
- **Correção:** acrescentar `stages` (array, `min:1`) e as regras de `stages.*`.
- **Decisão do autor:** `probability` passa a ser obrigatória nos requests, ou ganha o padrão 0 na coluna. O mesmo vale para `color`.

### A14. As regras de item estão em dois caminhos e são parcialmente aplicáveis
- **Origem:** Etapa 8 #2 e #7; Etapa 9 M6 e M7; Etapa 5 #8.
- **Linhas:** 128–133, 362, 442, 946–951, 1109–1124, 1322–1340 e 1401.
- **Problema:**
  - `items.*` no `store` duplica o `storeItem`, e a tela nunca o usa.
  - As chaves de erro de cada caminho não estão definidas.
  - O `UpdateCrmDealItemRequest` depende de `item_type`, que não vem no corpo.
  - O desconto é conferido no request e no service, com cobertura diferente.
- **Correção:**
  - Tirar `items` do `store`; a J1 passa a ser `store` + `storeItem`.
  - As chaves de erro são simples (`<campo>`).
  - O update é parcial (`sometimes`), e o `name` é conferido no service conforme o tipo gravado.
  - O desconto é conferido só no service, com os valores finais.

### A15. Dois testes existentes do item 18 estão errados
- **Origem:** Etapa 9 M1 e M2.
- **Linhas:** 1042–1047.
- **Problemas e correções:**
  - O `toBeFalse()` do Analista continua certo, porque o teste apaga as `crm.%` e roda só a migration antiga. Esse bullet deve sair, e o "por quê" do anterior deve ser corrigido.
  - O teste de idempotência da migration central rodaria no banco do tenant. Ele deve usar `tenancy()->central(...)`, como o `ServicesUnificationTest.php:36`.

### A16. O `handleBySystem` não define a recusa para um código inválido
- **Origem:** Etapa 9 M5.
- **Linhas:** 1146 e 1150.
- **Correção:** um código inexistente ou que não é de sistema lança `InvalidArgumentException`, que é erro de programação de quem chama. Acrescentar os casos ao item 29.

### A17. A exclusão de etapa e de motivo não conta as oportunidades excluídas
- **Origem:** Etapa 9 M8.
- **Linhas:** 1092, 1096, 1102, 1199 e 1206.
- **Problema:** a FK `restrict` acaba lançando `QueryException`, que vira o flash `error` genérico.
- **Correção:** usar `withTrashed()` no `deleteStage` e no delete de motivo, com um caso de teste.

### A18. O `list` sem filtro de funil e a assinatura de `metrics`
- **Origem:** Etapa 9 M9; Etapa 8 #8.
- **Linhas:** 554, 1230–1232 e 1296.
- **Correção:**
  - Sem `pipeline_id`, `stages` e `metrics` vêm do funil padrão.
  - `deals` é `paginate(25)->withQueryString()`, com um `status` padrão definido.
  - A assinatura passa a ser `metrics(User, int $pipelineId, Tenant)`.
  - Testar o caso sem filtro.

### A19. O `CrmHttpTest` não diz como chamar o controller
- **Origem:** Etapa 9 M10.
- **Linhas:** 1394–1399.
- **Correção:** descrever a mecânica:
  - `formRequest(...)`;
  - `setLaravelSession`;
  - `session('success')`;
  - o caso negado como `toThrow(AuthorizationException::class, '<mensagem>')`, e não como "resposta 403".

### A20. O teste de contrato não compara `items` e `activities` com o tipo TS
- **Origem:** Etapa 9 M11.
- **Linhas:** 557 e 1292–1293.
- **Correção:**
  - Comparar também `items` e `activities` com o tipo TS, listando as diferenças aceitas (por exemplo, `item_id` contra `product_id`/`service_id`).
  - Acrescentar `created_at` às atividades.

### A21. O `ProductCategory` não tem `HasFactory`, e o `ProductFactory` não lista os campos
- **Origem:** Etapa 9 M12.
- **Linhas:** 990–994.
- **Correção:**
  - `app/Models/ProductCategory.php` (alterar), acrescentando `HasFactory`.
  - Listar os campos obrigatórios de `products` (`sku`, `barcode` único com `sku`, `cost_value`, `unit_of_measure`).

### A22. Faltam relações inversas e FKs explícitas nos models
- **Origem:** Etapa 9 M13.
- **Linhas:** 967, 1133 e 1163.
- **Correção:**
  - Acrescentar `deal()` em `CrmActivity`, `CrmDealItem` e `CrmDealHistory`.
  - Declarar a FK de cada `belongsTo`.
  - O `findById` da atividade dá 404 quando a oportunidade foi excluída.

### A23. O contato rápido não reaproveita `CpfRule`/`CnpjRule`
- **Origem:** Etapa 9 M14.
- **Linha:** 1350.
- **Correção:**
  - `Rule::enum(PersonTypeEnum::class)` obrigatório.
  - `prepareForValidation()` tira a máscara.
  - `CpfRule` para PF e `CnpjRule` para PJ, como o `StoreContactRequest`.

### A24. O `lineGross` pode estourar o `int`, e o parse da quantidade não está definido
- **Origem:** Etapa 9 M15; Etapa 7 N9.
- **Linhas:** 355–366, 1076 e 1327–1329.
- **Correção:**
  - Definir um `max` para `unit_price` e `discount` que mantenha o produto dentro do `int`.
  - Definir como a string de `quantity` é interpretada.

### A25. A ordem de execução não bate com o item 33, e `validOwnersQuery` está no service errado
- **Origem:** Etapa 9 M16 e N21; Etapa 5 #4.
- **Linhas:** 437, 865, 1110, 1117 e 1240–1247.
- **Correção:**
  - Levar a regra do dono válido para um escopo do `User` (por exemplo `scopeEligibleCrmOwners`), montado sobre o `User::permission(...)` do Spatie, com o comportamento num tenant sem a permissão declarado.
  - Isso elimina a exceção de ordem. A alternativa é criar um item 23a na Fase 3.

---

## 🟢 Nits (agrupados)

### N1. Código morto e casos raros
- `not_deletable` não pode acontecer na 002 (Etapa 5 #5).
- `crm_pipelines.code` e o teste montado à mão da linha 1008 tratam um caso que quase não ocorre (Etapa 5 #6).
- O índice `won_at` não é usado (Etapa 8 #6).

### N2. Formato do evento `reopened`
- O `from_value` composto repete uma data que já está no evento anterior. Gravar só o status (Etapa 5 #7; Etapa 7 N6).
- Dizer se a troca de funil grava também `stage_changed` (Etapa 7 N6).

### N3. 404 contra 403 no `detail`
- Declarar que o `visibleTo` no `detail` é defesa em profundidade e que a rota responde 403 (Etapa 5 #9; Etapa 6 N2; Etapa 7 N25).

### N4. Duplicação e altitude
- Os itens 9, 26 e 27 devem citar a matriz em vez de repeti-la (Etapa 5 #10).
- O Plano técnico traz `arquivo:linha` e a conta do `lineGross` (Etapa 5 #15; Etapa 8 #12).
- As listas de controllers e requests aparecem duas vezes (Etapa 8 #12).
- O comando da §8 está copiado (Etapa 8 #10).
- Há um PHPDoc sobre outra migration (Etapa 8 #11).

### N5. O contrato com a `proposta-no-funil` prescreve a implementação dela
- Deixar só "ponto de extensão" (Etapa 5 #11).

### N6. Riscos
- O risco "Rotas sem tela" deve cobrir também as rotas de oportunidade (Etapa 5 #13).
- A seed recria o que foi apagado depois de um rollback (Etapa 7 N7).
- A unicidade de nome existe só no request (Etapa 7 N8).
- Falta medição de desempenho (Etapa 7 N30).
- A enumeração no throttle não tem número (Etapa 7 N29).

### N7. Nomes
- Os controllers de ação única fogem da §4a (Etapa 5 #14).
- O nome `CrmCatalogInUseException` é estreito (Etapa 7 N32).
- "bloqueio" tem dois sentidos (Etapa 7 N31).

### N8. Frases curtas
- O `lock` não confere status (Etapa 6 N4; Etapa 8 #3).
- O Analista falta no "Problema" (Etapa 6 N5).
- "que controlam o menu" vale só para uma das permissões (Etapa 7 N22).

### N9. Item 19
- Listar os 5 testes que usam `RolesEnum::MANAGER|SELLER|ANALYST` e dizer que não mudam (Etapa 8 #9; Etapa 9 N6).

### N10. Permissões e limites
- A linha "Criar" falta na matriz (Etapa 7 N1).
- `edit` deve implicar `view`, e `addActivity` aceita `view` (Etapa 7 N2).
- O mesmo throttle é usado pelas buscas e pelo cadastro (Etapa 7 N3).
- As permissões das buscas não batem com as operações (Etapa 7 N10).
- Falta o teste da chave do limitador por tenant (Etapa 9 N22).

### N11. Logs e P-01
- Falta o SQLSTATE no log da `QueryException` (Etapa 7 N5).
- Falta o PHPDoc de contexto em `record` e `recalculateTotal` (Etapa 7 N13).
- O `'id'` do `Log::error` não existe no `store` (Etapa 9 N16).

### N12. Deploy e verificação
- Ordem do rollback e `optimize:clear` (Etapa 7 N11).
- Incluir `EmployeeServiceTest` e `SupplierServiceTest` no ponto de checagem (Etapa 9 N25).

### N13. Métricas e lista
- Declarar que as métricas contam oportunidades excluídas e a lista não (Etapa 7 N14).
- Dizer o que acontece com a atividade de uma oportunidade excluída (Etapa 7 N14; ver A22).

### N14. Estrutura do documento
- A matriz foge da própria legenda (Etapa 7 N15).
- A coluna Ability anota middleware (Etapa 7 N16).
- A lista de controllers não é uniforme (Etapa 7 N17).
- A regra das assinaturas é contradita (Etapa 7 N18).
- O diagrama do fluxo está incompleto (Etapa 7 N19).
- O formato de Alternativas e Riscos varia (Etapa 7 N20).
- "P2 a P23" sugere padrões que não existem (Etapa 7 N21).

### N15. Estilo
- Repetições na seção do problema (Etapa 7 N23).
- Expressões vazias (Etapa 7 N24).
- A `lost_note` é descrita três vezes (Etapa 7 N26).
- Frases incompletas (Etapa 7 N27 e N28).
- No plano detalhado (Etapa 9 N1–N5, N7–N12, N14, N15 e N17):
  - campos "Por quê";
  - numeração com sufixos;
  - notação numérica;
  - frases vagas.

### N16. Detalhes do plano
- Rótulos do `CrmActivityTypeEnum` (Etapa 9 N18).
- Tabela rota → método → flash (Etapa 9 N19).
- Ordem das recusas no delete de funil (Etapa 9 N20).
- Casos que faltam nos itens 28 e 31 (Etapa 9 N23).
- Dados do seeder: usuários, contatos, `wasRecentlyCreated`, soft delete, comando `tenants:run db:seed` (Etapa 9 N13).
- Referências imprecisas (Etapa 9 N24).
- Tipo de retorno do PHP (Etapa 9 N26).
- `delete` da policy com `->allowed()` (Etapa 9 N27).

---

## Matriz de rastreio

| Achado bruto | Ação |
| --- | --- |
| E5 #1 / E9 B1 | B1 |
| E9 B2 | B2 |
| E7 B1 | B3 |
| E6 M1 / E5 #3 / E9 M4 / E8 #5 | A1 |
| E5 #2 / E7 M8 | A2 |
| E7 M1 | A3 |
| E7 M2, N12 / E5 #12 | A4 |
| E7 M3 | A5 |
| E7 M4 | A6 |
| E7 M5 / E9 N19 | A7 |
| E7 M6 | A8 |
| E7 M7 | A9 |
| E7 M9, M10 | A10 |
| E7 M11, M12 / E6 N6, N7 / E8 #4 | A11 |
| E7 M13–M17, N4 / E6 N1 / E9 N24 | A12 |
| E8 #1 / E9 M3 / E6 N3 | A13 |
| E8 #2, #7 / E9 M6, M7 / E5 #8 | A14 |
| E9 M1, M2 | A15 |
| E9 M5 | A16 |
| E9 M8 | A17 |
| E9 M9 / E8 #8 | A18 |
| E9 M10 | A19 |
| E9 M11 | A20 |
| E9 M12 | A21 |
| E9 M13 | A22 |
| E9 M14 | A23 |
| E9 M15 / E7 N9 | A24 |
| E9 M16, N21 / E5 #4 | A25 |
| E5 #5, #6 / E8 #6 | N1 |
| E5 #7 / E7 N6 | N2 |
| E5 #9 / E6 N2 / E7 N25 | N3 |
| E5 #10, #15 / E8 #10, #11, #12 | N4 |
| E5 #11 | N5 |
| E5 #13 / E7 N7, N8, N29, N30 | N6 |
| E5 #14 / E7 N31, N32 | N7 |
| E6 N4, N5 / E8 #3, #13 / E7 N22 | N8 |
| E8 #9 / E9 N6 | N9 |
| E7 N1, N2, N3, N10 / E9 N22 | N10 |
| E7 N5, N13 / E9 N16 | N11 |
| E7 N11 / E9 N25 | N12 |
| E7 N14 | N13 |
| E7 N15–N21 | N14 |
| E7 N23, N24, N26–N28 / E9 N1–N5, N7–N12, N14, N15, N17 | N15 |
| E9 N13, N18, N20, N23, N24, N26, N27 | N16 |

E5 a E9 são as etapas. A Etapa 8 também deixou uma orientação: os riscos aceitos das linhas 707–718 (concorrência otimista, reconferência da posse, variantes de soft delete) devem continuar como risco, sem mecanismo novo.
