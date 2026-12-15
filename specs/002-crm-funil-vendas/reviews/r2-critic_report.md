# Relatório da revisão Goldfish: rodada 2 (Critic Review)

**Alvo:** `/home/eduar/projects/sistema-pnet/specs/002-crm-funil-vendas/design.md` (linhas 1-862; a seção "Plano de implementação detalhado", a partir da linha 863, ficou fora do escopo)
**Padrão:** `feature-spec-standard` para `egm-design` e `egm-structural`; rubrica padrão para `egm-style`.

## Situação dos revisores

| Revisor | Situação |
| --- | --- |
| `egm-design` | concluído |
| `egm-structural` | concluído |
| `egm-style` | concluído |

**Total após a deduplicação:** 1 🔴 Blocker, 17 🟡 Major e 32 🟢 Nit.

Achados de revisores diferentes sobre o mesmo ponto foram fundidos. A lente de cada achado aparece no próprio item.

---

## 🔴 Blockers

### B1. A busca de contatos permite reconstruir o CPF/CNPJ completo
* **Lente:** `egm-design`
* **Trecho:** linhas 537, 542, 716 e 852
* **Problema:** a busca `tenant.crm.lookups.contacts` aceita `q` com 3 ou mais caracteres e procura "nos dígitos de `cpf_cnpj`", como o `AccountService::searchContact`. Esse método faz `LIKE %{digits}%` (`app/Services/AccountService.php:751-752`). O `DocumentMaskHelper::mask` mostra os 6 dígitos do meio. Juntando as duas coisas, a busca vira um oráculo. Partindo do trecho do meio, basta testar `4567890`, `4567891` e assim por diante: cerca de 10 consultas descobrem cada dígito escondido. Com os 30 pedidos por minuto do `throttle:crm-lookup`, um Vendedor que só tem `crm.*` recupera o CPF inteiro de qualquer contato do tenant em poucos minutos. Isso inclui funcionários e proponentes. A frase "O CPF/CNPJ completo nunca sai na busca (P-08)", da linha 542, é falsa na prática. O precedente do projeto, `TenantApplicantLookupController`, só aceita o documento completo.
* **Recomendação:** escolher uma das duas saídas:
  * **(a)** a busca por documento exige o documento completo (match exato), e a busca parcial vale só para o nome;
  * **(b)** a busca parcial por dígitos continua, mas a resposta não traz nenhum dígito do documento.

  Registrar a escolha em "Riscos" e em "Requisitos não-funcionais", com um teste que a prove.

---

## 🟡 Major

### M1. A trava conferida na policy gera 403 sem mensagem, e o `try/catch` pode engolir a recusa
* **Lente:** `egm-design`
* **Trecho:** linhas 160, 268, 403, 467 e 575
* **Problema:** a mesma regra ("não pode editar") sai por dois canais:
  * a trava vira 403 pela `CrmDealPolicy` com `Response::deny()`;
  * uma oportunidade `won` sem trava é recusada pelo service, com `warning` em flash.

  Não existe tratamento de `AuthorizationException` para Inertia: `bootstrap/app.php` não tem `render` para 403 e não há página de erro em Vue. Por isso a mensagem "Esta oportunidade está travada: <motivo>" não chega ao usuário. Além disso, o design não diz se o `findById` e o `Gate::authorize` ficam fora do `try/catch (\Throwable)` da §7. Se ficarem dentro, o 403 e o 404 viram flash `error` com `Log::error`. O B5 do brief já apontava a fonte dupla.
* **Recomendação:** escolher entre duas saídas:
  * **(a)** a policy responde só "quem pode", e a trava passa a ser recusada no service ou na Action com `warning`;
  * **(b)** o 403 continua, e o design especifica como ele chega à tela (handler em `bootstrap/app.php` ou contrato com a 003).

  Nos dois casos, dizer que as exceções de autorização e de registro não encontrado ficam fora do `catch`, e cobrir isso com teste de rota.

### M2. O código de recusa não chega a quem chama a rota, e o afastamento da P10 do brief não foi registrado
* **Lente:** `egm-design`
* **Trecho:** linhas 264-268, 404, 418, 508 e 575
* **Problema:** a P10 do brief decidiu converter a recusa em erro de validação na chave `status`, para que a tela recebesse um código legível por máquina. O design passou a usar `back()->with('warning', $e->getMessage())`, então o `CrmTransitionRefusalEnum` não sai pela rota. Essa mudança não aparece em "Ajustes ao brief". A `proposta-no-funil` vai precisar desse código para o fluxo "precisa confirmar" do Ganho (linha 508).
* **Recomendação:** voltar ao que a P10 decidiu ou registrar o ajuste. Se registrar, dizer como a `proposta-no-funil` vai pedir a confirmação sem mudar o contrato da 002.

### M3. Funis e etapas não podem ser desativados e, depois de usados, ficam no quadro para sempre
* **Lente:** `egm-design`
* **Trecho:** linhas 276, 280 e 489-496
* **Problema:** a FK `restrict` também conta oportunidades excluídas (soft delete). Oportunidades `won` e `lost` não se movem (`not_open`). Resultado: uma etapa em que uma única oportunidade fechou nunca mais pode ser excluída. O mesmo vale para o funil. A orientação "o usuário move as oportunidades antes" (P11) não resolve esse caso. Não há `is_active` e o risco não está listado.
* **Recomendação:** dar `is_active` (ou arquivamento) a funis e etapas, seguindo o modelo dos motivos (P22). A alternativa é registrar o risco com aceite explícito do autor e uma alternativa avaliada.

### M4. O cadastro rápido deixa contatos órfãos e permite a um Vendedor restaurar contatos excluídos
* **Lente:** `egm-design`
* **Trecho:** linhas 514, 516-531 e 716
* **Problema:** o `storeQuick` cria um contato sem papel cadastral. Não existe tela nem rota genérica de contatos, e o `deleteIfOrphaned` só é chamado pelos services de Cliente, Funcionário e Fornecedor. Quando a oportunidade é excluída, o contato fica retido para sempre, com CPF/CNPJ, e-mail e telefone, sem que nenhuma tela o mostre. É dado pessoal retido sem finalidade (LGPD). Além disso, o `restoreByDocument` deixa quem só tem `crm.deals.create` ressuscitar um contato que o módulo Cadastros excluiu, e a resposta revela o nome dele.
* **Recomendação:** fazer a exclusão da oportunidade chamar `Contact::deleteIfOrphaned()` ou registrar a retenção como risco aceito, com plano. Decidir de forma explícita se o cadastro rápido pode restaurar um contato excluído.

### M5. A resposta de `tenant.crm.contacts.store` não está definida
* **Lente:** `egm-design`
* **Trecho:** linhas 518-531, 541, 575, 607 e 716
* **Problema:** o formulário da oportunidade precisa receber o `id` e o nome do contato criado. Só que a linha 575 diz que toda escrita responde com redirect e flash (`success`/`error`/`warning`), e a linha 541 diz que só as buscas respondem JSON. A linha 716 afirma que o `storeQuick` "devolve o contato existente e o nome dele", sem dizer por qual canal.
* **Recomendação:** especificar o formato da resposta (JSON com `id`, `name` e `document_masked`, ou uma prop Inertia), o formato do erro de validação e o teste que fixa esse contrato para a 003.

### M6. Faltam alternativas para decisões que mudaram o brief
* **Lente:** `egm-design`
* **Trecho:** linhas 260-268, 711-712 e 720-846
* **Problema:** quatro decisões relevantes não têm alternativa avaliada:
  * **(a)** a trava conferida na policy, quando a policy poderia responder só "quem pode" (B5);
  * **(b)** a separação entre `crm.all_deals.edit` e `crm.all_deals.view` (r1-A14), contra a P7 original;
  * **(c)** "vale a última gravação", contra a concorrência otimista que o M2 do brief pedia para decidir;
  * **(d)** a máscara do `DocumentMaskHelper` em vez dos 4 últimos dígitos, e o e-mail obrigatório.
* **Recomendação:** acrescentar cada uma com "a favor", "contra" e o motivo concreto da rejeição.

### M7. Não está definido o que acontece com `won_at` quando o sistema perde uma oportunidade ganha
* **Lente:** `egm-design`
* **Trecho:** linhas 293, 394, 421, 451-453 e 478
* **Problema:** o `handleBySystem` leva a oportunidade de `won` para `lost`, mas o design não diz se `won_at` é zerado. A métrica `won_this_month` ("`won_at` no mês") não filtra `status = won`, então pode contar uma oportunidade que já foi perdida.
* **Recomendação:** declarar a invariante `won_at ≠ null ⇔ status = won` (ou a regra contrária) e filtrar a métrica por `status = won`. Testar a sequência ganha → perdida pelo sistema → métricas.

### M8. A matriz de ações "prevalece", mas não traz todos os códigos de recusa
* **Lente:** `egm-structural`
* **Trecho:** linhas 384-405, 420 e 151
* **Problema:** três códigos ficam fora da matriz:
  * `reason_required` está só na prosa da linha 420;
  * `system_reason` e `inactive_reason` existem só no item 9 do plano detalhado, que fica fora do Plano técnico.

  Além disso, a J3 cita a mensagem sem o código, e a ordem das checagens (linha 405) não cobre a perda feita pelo usuário. O `plan.md` derivado vai sair com o enum incompleto.
* **Recomendação:** listar na seção da matriz todos os códigos do `CrmTransitionRefusalEnum`. Incluir os três que faltam em "Perder (usuário)", dar a ordem das checagens do `LoseCrmDealAction` e pôr o código na J3.

### M9. As Metas não cobrem partes do escopo que o Plano técnico entrega
* **Lente:** `egm-structural`
* **Trecho:** linhas 63-101, comparadas com 28, 60, 471-500 e 516-545
* **Problema:** as Metas não têm item para:
  * as buscas (`tenant.crm.lookups.*`);
  * o cadastro rápido (`storeQuick`);
  * as métricas, que só aparecem de passagem na linha 85;
  * o CRUD de motivos (P22).

  Como o `spec.md` deriva das Metas (§15.4), ele vai omitir entregas com rota, permissão e risco próprios, duas delas com efeito de segurança.
* **Recomendação:** acrescentar os itens "Apoio ao Vendedor" (buscas e cadastro rápido), "Métricas" e "Motivos de perda".

### M10. As jornadas não cobrem o catálogo, as atividades, o cadastro rápido nem as buscas
* **Lente:** `egm-structural`
* **Trecho:** linhas 121-202
* **Problema:** nenhuma jornada exercita:
  * a exclusão de funil ou etapa em uso, do funil padrão e do último funil (P11);
  * o motivo de sistema (P22);
  * a edição ou exclusão da atividade de outro autor;
  * os três caminhos do `storeQuick`;
  * a resposta mascarada das buscas.

  Essas regras ficam sem cenário de aceite no `spec.md`.
* **Recomendação:** criar a J8 (gestão do catálogo), a J9 (atividades) e a J10 (cadastro rápido e buscas), no formato Dado, Quando e Então.

### M11. As rejeições e os ajustes da r1 e do rascunho não têm link para a discussão
* **Lente:** `egm-structural`
* **Trecho:** linhas 260-268, 804 e 846
* **Problema:** a Alternativa K foi "Rejeitada pelo autor na finalização do rascunho" e a R, "Rejeitada pelo autor na revisão r1". Os "Ajustes ao brief" citam "revisão r1, A1/A2/A14/A16" sem link. A decisão "no rascunho (2026-12-09)" não tem registro. A regra de alternativas do padrão exige o link.
* **Recomendação:** linkar `reviews/r1-consolidated_review_report.md` em cada citação. Para o que foi decidido no rascunho, apontar o commit `215a4b0` ou registrar a decisão no brief e linkar.

### M12. Três séries de identificadores usam as mesmas letras A e B
* **Lentes:** `egm-style` e `egm-structural` (o structural classificou como Nit)
* **Trecho:** linhas 8, 54, 256, 265-268, 714, 738 e 750-751
* **Problema:** a mesma letra aponta para três coisas diferentes:
  * os achados do brief da integração ("A3, A8 e B13", "A7");
  * os achados da revisão r1 ("A1", "A2", "A14", "A16");
  * as Alternativas A a R deste documento.

  "A1" na linha 268 não tem fonte localizável.
* **Recomendação:** estender a legenda da linha 8 com prefixos (por exemplo "integração A8", "r1-A14", "Alternativa D") e aplicá-los ao texto.

### M13. A J2 diz "Só atividades são aceitas" depois do Ganho, e a matriz a contradiz
* **Lente:** `egm-style`
* **Trecho:** linha 142, comparada com 388-399
* **Problema:** a matriz também permite reabrir, excluir, transferir e a perda pelo sistema numa oportunidade `won`. Um teste escrito ao pé da letra a partir da jornada recusaria essas ações.
* **Recomendação:** restringir a frase ao que a jornada exercita ("editar os itens ou mover de etapa é recusado com `not_open`") e remeter à matriz para as demais ações.

### M14. A regra de leitura da coluna "Travada" é ambígua
* **Lente:** `egm-style`
* **Trecho:** linhas 386 e 405
* **Problema:** "vale além do status" admite duas leituras:
  * a ação precisa de "sim" nas duas colunas (status **e** Travada);
  * a coluna Travada substitui a coluna do status.

  A linha "Perder (sistema)" só faz sentido na primeira leitura.
* **Recomendação:** escrever: "a ação é aceita só se a coluna do status disser 'sim' e, quando a oportunidade estiver travada, a coluna 'Travada' também disser 'sim'; se mais de uma recusa se aplica, vale a primeira na ordem de checagem".

### M15. "O `down()` remove só o que criou e não tem uso" é desmentido pelo próprio documento
* **Lente:** `egm-style`
* **Trecho:** linha 859, comparada com 351, 661 e 668
* **Problema:** os `down()` das migrations de permissões removem as 13 permissões sem checar uso e, pela FK em cascata, apagam também as concessões feitas à mão. A regra "sem uso" vale só para a `seed_crm_defaults`.
* **Recomendação:** separar as duas regras. Ver também o N4 (precedente citado na linha 668).

### M16. O risco de concorrência contradiz a regra do bloqueio de linha
* **Lente:** `egm-style`, com relação ao item (c) do M6
* **Trecho:** linha 711, comparada com 237
* **Problema:** a linha 237 diz que "toda escrita relê com bloqueio". A linha 711 diz que "só as transições são protegidas". O sentido pretendido parece ser outro: toda escrita bloqueia a linha, mas só as transições reconferem o estado, e nos campos comuns vale a última gravação.
* **Recomendação:** reescrever o risco nesses termos e incluir o impacto: a edição anterior se perde sem aviso.

### M17. A afirmação sobre a transação aninhada não tem evidência, e há frases que se contradizem
* **Lente:** `egm-style`
* **Trecho:** linhas 264, 421 e 803
* **Problema:**
  * A linha 264 estende à transação aninhada a evidência que só vale para o `run` aninhado.
  * A linha 421 ("sem que a recusa desfaça a transação dela") descreve o contrário do que acontece.
  * A linha 803 diz que o `run` aninhado "não faz nada", e a 264 diz que ele restaura o tenant anterior.
* **Recomendação:** citar a evidência do savepoint do `DB::transaction` ou restringir a frase ao `run`. Reescrever a 421 ("a segunda chamada não lança exceção, então não desfaz a transação de quem chama") e alinhar a 803 com a 264 (`Tenancy.php:43-45`).

---

## 🟢 Nits

### N1. Criar oportunidade em nome de outro dono não está no corpo do design
* **Lente:** `egm-design`
* **Trecho:** linhas 86, 388-399, 437 e 580
* **Problema e recomendação:** a regra da P7 (`crm.deal_owners.edit`) aparece só no plano detalhado. Acrescentar à matriz a linha "Criar".

### N2. Há combinações de permissão incoerentes
* **Lente:** `egm-design`
* **Trecho:** linhas 84, 267 e 390-398
* **Problema:** quem tem `all_deals.edit` sem `all_deals.view` consegue alterar, pelo ID, oportunidades que não consegue listar. E o `addActivity` aceita `all_deals.view` numa operação de escrita.
* **Recomendação:** fazer `edit` implicar `view` e justificar o caso das atividades.

### N3. As buscas e o cadastro rápido dividem o mesmo `throttle:crm-lookup`
* **Lente:** `egm-design`
* **Trecho:** linhas 544 e 607-610
* **Problema e recomendação:** o autocomplete pode esgotar o limite e impedir o cadastro logo em seguida. Usar limitadores separados ou exigir debounce no contrato com a 003.

### N4. O precedente citado para o `down()` não confere com o código
* **Lente:** `egm-design`
* **Trecho:** linha 668
* **Problema e recomendação:** na `2026_12_04_100002_...`, o `down()` só chama `forgetCachedPermissions()`. O `delete()` fica no `up()`. Corrigir a citação.

### N5. O log da `QueryException` não traz o SQLSTATE
* **Lente:** `egm-design`
* **Trecho:** linha 693
* **Problema e recomendação:** a P-08 e a §7 pedem a classe e o SQLSTATE. Acrescentar o `getCode()`.

### N6. O histórico perde informação em dois eventos
* **Lente:** `egm-design`
* **Trecho:** linhas 450 e 453
* **Problema e recomendação:**
  * O `pipeline_changed` não diz se também grava um `stage_changed`. Dizer.
  * O `reopened` guarda um valor composto (`status|data`) numa coluna de texto. Separar os dois valores.

### N7. A seed idempotente recria registros que o tenant apagou
* **Lente:** `egm-design`
* **Trecho:** linhas 276, 284 e 328-351
* **Problema e recomendação:** a seed insere por `code` quando o registro falta, e funis e motivos não têm soft delete. Uma nova execução depois de um rollback recria o que o tenant apagou (§3). Registrar esse limite.

### N8. A unicidade de nomes existe só no Form Request
* **Lente:** `egm-design`
* **Trecho:** linhas 275 e 283
* **Problema e recomendação:** sem índice no banco, duas gravações simultâneas podem duplicar o nome, e a regra para o nome da etapa dentro do funil não está definida. Usar índice `unique` ou declarar o risco.

### N9. O `lineGross` pode estourar o inteiro
* **Lente:** `egm-design`
* **Trecho:** linhas 355-366
* **Problema e recomendação:** quantidade em centésimos × preço em centavos pode passar de 2^63, e aí o PHP converte para float. Declarar os valores máximos de `quantity` e `unit_price`.

### N10. As permissões das buscas não batem com as operações que as usam
* **Lente:** `egm-design`
* **Trecho:** linhas 537-538
* **Problema e recomendação:** aceitar `create` ou `edit` nas duas buscas, ou declarar a limitação.

### N11. Falta a ordem do rollback no deploy
* **Lente:** `egm-design`
* **Trecho:** linhas 695-701 e 858-861
* **Problema e recomendação:** acrescentar `tenants:rollback` antes do rollback central, e o `optimize:clear` (M14 do brief).

### N12. A retirada de telefone e e-mail da busca, prevista na P13 do brief, não foi registrada
* **Lente:** `egm-design`
* **Trecho:** linha 543
* **Problema e recomendação:** registrar a mudança em "Ajustes ao brief".

### N13. Dois métodos que escrevem não declaram a exigência de contexto (P-01)
* **Lente:** `egm-design`
* **Trecho:** linhas 355 e 436
* **Problema e recomendação:** `CrmDealHistoryService::record` e `recalculateTotal` também precisam declarar no PHPDoc que exigem contexto de tenant já inicializado.

### N14. As métricas e a lista contam conjuntos diferentes, e falta a regra para oportunidade excluída
* **Lente:** `egm-design`
* **Trecho:** linhas 485, 554 e 593-594
* **Problema e recomendação:**
  * As métricas contam oportunidades excluídas, e a lista não as mostra. Declarar essa diferença.
  * Definir a recusa (por exemplo, 404) para `/crm/activities/{id}` quando a oportunidade da atividade foi excluída.

### N15. A matriz foge da própria legenda e mistura abreviações
* **Lentes:** `egm-structural` e `egm-style`
* **Trecho:** linhas 386 e 390-399
* **Problema:**
  * Há valores condicionais que a legenda não prevê ("sem efeito…; senão não", "sim, se…").
  * "só código" aparece na coluna Quem.
  * O `not_deletable`, que é recusa de domínio, está na coluna de autorização.
  * Os nomes de permissão aparecem ora abreviados, ora completos.
  * "senão não" na linha 394 lê mal.
* **Recomendação:** ampliar a legenda, mover o `not_deletable` para as células de status e uniformizar os nomes das permissões.

### N16. A tabela de rotas usa a coluna Ability para anotar middleware
* **Lente:** `egm-structural`
* **Trecho:** linhas 576 e 607-610
* **Problema e recomendação:** o `throttle:crm-lookup` está na coluna Ability. Criar uma coluna "Middleware extra" ou tirar a anotação da tabela.

### N17. A lista de controllers não é uniforme
* **Lente:** `egm-structural`
* **Trecho:** linhas 614-625
* **Problema e recomendação:** quatro controllers não listam as ações. Listar as ações de todos.

### N18. O documento contradiz a própria regra sobre onde ficam as assinaturas
* **Lente:** `egm-structural`
* **Trecho:** linhas 411 e 550-555
* **Problema e recomendação:** a linha 411 diz que as assinaturas ficam só no plano detalhado, mas o "Contrato com a 003" traz assinaturas. Restringir a regra às Actions e aos services de escrita, ou tirar os parâmetros do contrato.

### N19. O diagrama da Visão do fluxo não mostra tudo o que o texto descreve
* **Lente:** `egm-structural`
* **Trecho:** linhas 212-235
* **Problema e recomendação:**
  * Separar as caixas Services e Actions.
  * Ligar as duas ao `CrmDealHistoryService`.
  * Levar o `CrmDealQueryService` direto ao banco.
  * Mostrar o `lock` como ponto de entrada da `proposta-no-funil`.

### N20. As Alternativas e os Riscos não seguem um formato único
* **Lentes:** `egm-structural` e `egm-style`
* **Trecho:** linhas 705-718 e 720-846
* **Problema:**
  * O título varia entre "avaliadas" e "consideradas".
  * O "Motivo da rejeição" abre de jeitos diferentes e repete "Rejeitada".
  * Na Alternativa D, o motivo copia o "Contra".
  * "em lugar do P10" e "em lugar da decisão do rascunho" não dizem qual era a decisão.
  * Várias entradas de Riscos pulam o *Impacto* que a linha 705 promete.
* **Recomendação:** usar rótulos fixos em todas as entradas (*Impacto:*, *Mitigação:* / *Risco aceito:*) e um único modelo de motivo de rejeição.

### N21. O intervalo "P2 a P23" sugere padrões que não existem
* **Lente:** `egm-structural`
* **Trecho:** linhas 6, 8 e 206
* **Problema e recomendação:** o brief não tem P4, P5 nem P9. Avisar isso na primeira ocorrência.

### N22. "que controlam o menu" vale só para uma das duas permissões
* **Lente:** `egm-style`
* **Trecho:** linha 19
* **Problema e recomendação:** só `crm.deals.view` controla o menu. A `crm.pipelines.view` não é usada. Ajustar a frase.

### N23. Há repetições na seção do problema
* **Lente:** `egm-style`
* **Trecho:** linhas 52 e 59
* **Problema e recomendação:**
  * Na linha 52, três frases dizem que o CRM não grava nada. Cortar a terceira.
  * Na linha 59, duas frases seguidas dizem que a 002 é exercitada só por testes. Manter só uma.

### N24. Há expressões que não acrescentam nada
* **Lente:** `egm-style`
* **Trecho:** linhas 54 e 663
* **Problema e recomendação:** cortar "que já foram encontradas" e trocar "nasce já" por "é criada nesta feature".

### N25. "Uma oportunidade de outro dono responde 403" generaliza demais
* **Lente:** `egm-style`
* **Trecho:** linha 469
* **Problema e recomendação:** a frase não vale para quem tem `crm.all_deals.view`. Acrescentar a ressalva "para quem não tem `crm.all_deals.view`".

### N26. O descarte da `lost_note` é descrito três vezes
* **Lente:** `egm-style`
* **Trecho:** linhas 153, 424 e 460
* **Problema e recomendação:** manter a regra só em "Histórico" e citá-la nas outras linhas.

### N27. "recebe vazio" está incompleto
* **Lente:** `egm-style`
* **Trecho:** linha 528
* **Problema e recomendação:** escrever "nenhum envio de e-mail do módulo Documentações recebe endereço vazio".

### N28. "terceira cópia" não diz quais são as outras duas
* **Lente:** `egm-style`
* **Trecho:** linha 531
* **Problema e recomendação:** nomear o `ApplicantService` e o `SellerService`.

### N29. "torna a enumeração lenta" não tem número
* **Lente:** `egm-style`
* **Trecho:** linha 716
* **Problema e recomendação:** dar a ordem de grandeza: 30 por minuto, cerca de 43 mil por dia por usuário. Ver também o B1.

### N30. "aceitáveis para o volume esperado" é uma afirmação sem medição
* **Lente:** `egm-style`
* **Trecho:** linhas 718 e 857
* **Problema e recomendação:** declarar que o desempenho não foi medido. Dizer quem confere o gatilho de 2000 oportunidades abertas e quando.

### N31. "bloqueio" tem dois sentidos no documento
* **Lente:** `egm-style`
* **Trecho:** linhas 237 e 708
* **Problema e recomendação:** a linha 237 reserva "bloqueio" para o bloqueio de linha, e a 708 o usa para a restrição de exclusão. Na 708, usar "a recusa de exclusão por orçamento ou proposta".

### N32. O nome `CrmCatalogInUseException` é estreito demais
* **Lente:** `egm-style`
* **Trecho:** linha 442
* **Problema e recomendação:** a exceção também cobre o funil padrão, o último funil e o motivo de sistema, que não são casos de "em uso". Dar a ela um nome mais geral ou avisar disso no texto.
