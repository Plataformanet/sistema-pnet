# Relatório de revisão Goldfish: estágio 7 (Critic Review)

**Alvo:** `specs/001-servicos-unificados/design.md` (linhas 1 a 249, a parte da feature. O Plano de implementação detalhado, da linha 250 em diante, fica para outro estágio.)

## Situação dos revisores

| Revisor | Situação | Achados brutos |
| --- | --- | --- |
| `egm-design` | concluído | 0 Blocker, 4 Major, 5 Minor, 4 Nit |
| `egm-structural` | concluído | 0 Blocker, 3 Major, 8 Minor |
| `egm-style` | concluído | 0 Blocker, 6 Major, 13 Minor |

Depois de juntar os achados repetidos: **0 Blocker, 8 Major, 17 Minor.** Os Nits do `egm-design` entram como Minor. Dois achados que o `egm-style` classificou como Major viraram Minor, porque se corrigem trocando uma frase: a contagem de arquivos (linha 25) e a frase "Nenhum arquivo é criado ou apagado" (linha 243).

A estrutura base está correta, segundo o `egm-structural`:
- todas as seções exigidas pela §15.4 estão presentes;
- os níveis de título não pulam;
- o bloco de código e a tabela estão bem formados;
- os links e as migrations citadas existem.

O `egm-design` conferiu estas afirmações no código, e elas estão corretas:
- `proposal_billable_service` é só gravado e nunca lido;
- `generates_receipt = false` em `ProposalCostItemService`;
- `quote_billable_service` já usa `restrictOnDelete`;
- `apply()` dá todas as permissões ao Administrador;
- `Service` usa soft delete;
- as rotas estão em `routes/tenant.php:422-428`.

---

## Achados por prioridade

### Major

#### 1. Não há regra para o período no meio do deploy
- **Revisores:** `egm-design`, `egm-structural`
- **Linhas:** 126 a 144, 247
- **Problema:** o documento só diz "`migrate` antes de `tenants:migrate`". Não descreve o intervalo em que três coisas valem ao mesmo tempo:
  - o código novo já está no ar;
  - a migration central já apagou as permissões;
  - um tenant ainda não tem `quote_service`.

  O `tenants:migrate` roda um tenant de cada vez e pode falhar no meio. Nesse intervalo, as telas de orçamento, a conversão, o "Vincular à proposta" e o job do PDF dão erro 500. Os `AttachQuotePdfToProposalJob` que o código antigo pôs na fila também ficam sem tratamento. A seção 6.4 do brief pede uma seção "Migração de dados e compatibilidade", e o documento não tem.
- **Recomendação:** criar uma H3 "Migração de dados e compatibilidade" no Plano técnico. Ela deve conter:
  - a ordem completa: `migrate`, depois `tenants:migrate`, depois a sincronização de permissões;
  - como tratar o intervalo: janela de manutenção ou migrations antes da troca do código;
  - o que fazer se a migration falhar num tenant;
  - o que acontece com os jobs que já estão na fila;
  - um resumo das decisões 1 e 3 e do `down()`.

  Na linha 247, trocar o texto por uma remissão a essa seção.

#### 2. Um rollback apaga orçamentos reais criados depois do deploy
- **Revisor:** `egm-design`
- **Linhas:** 113, 122, 183, 233, 247
- **Problema:** o risco do rollback foi aceito porque "só há dados de teste". Isso vale para `billable_services` antes do deploy, mas não para o que for criado depois dele. O `down()` apaga `quote_service`. Com isso, todo orçamento criado ou editado entre o deploy e o rollback perde os serviços e os valores negociados, sem volta. A rejeição da Alternativa G (linha 233) parte da mesma premissa.
- **Recomendação:** nas linhas 183 e 247, escrever o efeito real ("orçamentos criados depois do deploy perdem os serviços no rollback"). Depois, escolher uma saída e registrar a escolha:
  - aceitar o risco de forma explícita;
  - fazer o `down()` copiar os dados de volta;
  - reavaliar a Alternativa G com esse custo.

#### 3. A premissa "só há dados de teste" não é verificada
- **Revisores:** `egm-design`, `egm-style`
- **Linhas:** 31, 45, 120, 183, 203, 233
- **Problema:** na linha 31, a premissa aparece como palavra do autor. Nas linhas 45, 183, 203 e 233, ela aparece como fato. É essa premissa que justifica apagar três tabelas sem volta. Se algum tenant real tiver dados, os orçamentos abertos perdem os serviços em silêncio. Um PDF reemitido e uma conversão posterior também saem sem as linhas de serviço.
- **Recomendação:**
  - Escrever a premissa sempre como palavra do autor ("segundo o autor, decisão 12 do brief").
  - Pôr uma salvaguarda na migration de tenant: contar as linhas de `billable_services` e `quote_billable_service` antes de apagar. Se houver dados, abortar, ou registrar só o ID do tenant e a contagem (P-08).
  - Outra opção é rodar um comando de verificação antes do deploy, citado na ordem de deploy (achado 1).

#### 4. A J5 não garante que todo tenant com Documentações tenha Serviços, e a verificação fica adiada
- **Revisores:** `egm-design`, `egm-style`, `egm-structural`
- **Linhas:** 39, 53, 85, 133, 184
- **Problema:**
  - **Linha já existente.** O passo 4 da linha 133 só cria a linha de `services` quando ela não existe. Um tenant que já tem essa linha com `is_active = false` ou com `expires_at` vencido fica sem as permissões `services.*`. `Tenant::activeModules()` (`app/Models/Tenant.php:71-79`) leva o `expires_at` em conta. Nesse tenant, ninguém consegue cadastrar os serviços que o orçamento passa a exigir.
  - **Vencimento depois do deploy.** O `expires_at` pode fazer Serviços vencer sem que Documentações vença.
  - **Verificação adiada.** A linha 184 diz que "a verificação fica para a implementação", sem dizer onde o resultado fica nem o que muda conforme ele.
  - **Contradição.** A linha 53 diz "Questões em aberto: nenhuma", mas a verificação continua pendente.
- **Recomendação:**
  - O passo 4 também reativa a linha que já existe: `is_active = true` e `expires_at` nulo ou igual ao de `documents`.
  - Trocar o texto da linha 184 pelo resultado verificado. O `egm-design` não encontrou nenhum update de `tenant_modules` em `app/`, mas o `expires_at` continua sendo um risco. Dizer se esse risco é aceito ou tratado.
  - Se o resultado ainda não estiver fechado, levar o item para "Questões em aberto".

#### 5. A seção Riscos está incompleta e não tem formato fixo
- **Revisores:** `egm-structural`, `egm-design`
- **Linhas:** 27 a 31, 124, 178, 180 a 185
- **Problema:** o padrão pede, para cada risco, o modo de falha, a implicação de segurança e a mitigação. Faltam quatro riscos:
  - **Riscos só em "O que pesa contra".** Os das linhas 30 e 31 ficam fora da seção. Pela §15.4, "O problema" vai para o `spec.md` e "Riscos" vai para o `plan.md`, então o `plan.md` sairia sem esses dois riscos.
  - **Exposição de preços.** A linha 178 mostra a lista de serviços sem exigir `services.services.view`. Com isso, quem não tem acesso ao módulo Serviços vê os preços de venda. Isso não aparece como implicação de segurança.
  - **Exclusão de categoria.** `services.service_category_id` tem `onDelete('cascade')` (`database/migrations/tenant/2026_05_14_114523_create_services_table.php:16`). Por isso, o hard delete de uma `ServiceCategory` com serviço em orçamento esbarra no `restrictOnDelete` de `quote_service`. A linha 124 só trata do `forceDelete` do serviço. A seção 6.6 do brief já pedia esse ponto.
  - **Mitigação adiada** na linha 184 (achado 4).
- **Recomendação:**
  - Dar a cada item de Riscos o formato "Risco / Impacto / Mitigação ou aceite (com referência)".
  - Levar para a seção os riscos das linhas 30 e 31, a exposição de preços e a exclusão de categoria.
  - Completar a linha 124 com o caso da categoria.

#### 6. Os motivos de rejeição das Alternativas não trazem o trade-off nem link
- **Revisores:** `egm-structural`, `egm-design`, `egm-style`
- **Linhas:** 197, 203, 209, 215, 221, 227, 233, 239 (e 44)
- **Problema:** a regra de Alternativas do padrão pede duas coisas:
  - o motivo cita um trade-off técnico ou de escopo;
  - quando atribui a decisão a alguém, traz o link da decisão.

  Os oito motivos começam com "Rejeitada pelo autor:", e nenhum tem link. Alguns são circulares:
  - C, linha 209: "o recibo por serviço deixa de existir";
  - E, linha 221: "a conversão é bloqueada";
  - F, linha 227: "escolheu bloquear".

  A A cita o "ponto 4", mas não diz o motivo real: relatório por serviço e lançamento por item, linha 24. O trade-off de cada alternativa está no campo "Contra", não no motivo.
- **Recomendação:**
  - Reescrever cada motivo com o trade-off, tirado do "Contra". Exemplos:
    - C: "acopla uma regra de Documentações ao módulo Serviços";
    - E: "a proposta nasceria com um serviço que o tenant não vende mais".
  - Trocar "Rejeitada pelo autor" por um link relativo, como `[decisão 12](../concepts_brief_integracao_crm.md#...)`.
  - Nas decisões tomadas neste rascunho (F e H), apontar para a âncora de "Decisões do autor".

#### 7. "O plano fica mais caro" contradiz o Plano técnico
- **Revisor:** `egm-style`
- **Linhas:** 30 (contra 132)
- **Problema:** a linha 132 inclui Serviços nos planos que já existem com `additional_price = 0`. Para quem já é cliente, o preço não muda. Além disso, "isso muda o produto vendido" é vago.
- **Recomendação:** trocar por: "**Documentações passa a exigir Serviços no plano.** A migration inclui Serviços, sem custo adicional (`additional_price = 0`), em todo plano e tenant que já tem Documentações. Planos novos com Documentações precisam incluir Serviços."

#### 8. A meta "a permissão certa" não dá para verificar
- **Revisor:** `egm-style`
- **Linha:** 40 (contra 178)
- **Problema:** "certa" não diz qual permissão. Do jeito que está, a meta não serve de critério de aceite.
- **Recomendação:** trocar por: "As rotas de orçamento e de 'Vincular à proposta' continuam protegidas pelas permissões de hoje (`documents.itbi_calculator.*` e as de orçamento), sem exigir `services.services.view` (P-07)." Ligar a meta ao risco de exposição de preços (achado 5).

---

### Minor

#### 9. O valor congelado depende do que o frontend envia
- **Revisor:** `egm-design`
- **Linhas:** 36, 61, 111, 150
- **Problema:** quando `amount` vem nulo, `resolveSelection` usa o `sell_value` atual. Numa edição, se o frontend mandar `amount: null` para um serviço já escolhido, o valor é recalculado com o preço de hoje. Isso desmente "o valor negociado continua congelado".
- **Recomendação:** definir que, na edição, um serviço que já está no pivô mantém o `amount` gravado quando o novo valor vem nulo. Outra opção é garantir que o formulário sempre envie o `amount`.

#### 10. A migration de tenant usa um model, contra as convenções, e o afastamento não está registrado
- **Revisor:** `egm-design`
- **Linhas:** 139, 189
- **Problema:** a §3 das convenções (linha 76) manda migrations de dados usarem o query builder, não models. O passo 2 apaga as permissões pelo model `Permission`, mas "Afastamentos de convenção" diz "Nenhum". Pela D-01, só essa seção pode afastar uma regra.
- **Recomendação:** escolher uma das duas saídas:
  - registrar o afastamento, com o motivo: o Spatie limpa `role_has_permissions` e o cache;
  - usar `DB::table`, limpar o pivô à mão e invalidar o cache.

#### 11. A seção Backend não cita todas as classes afetadas
- **Revisor:** `egm-design`
- **Linhas:** 29, 146 a 157
- **Problema:** faltam três classes:
  - `CreateQuoteAction` e `UpdateQuoteAction`, que injetam `BillableServiceService` e chamam `resolveSelection`;
  - `ReceiptService` (`app/Services/ReceiptService.php:16-20, 44-46`), que tem o ramo "não manual → `ReceiptTypeEnum::ADVISORY`" e um PHPDoc sobre serviços que geram recibo. Os dois ficam mortos ou errados.
- **Recomendação:** citar as três classes e dizer o que muda em cada uma.

#### 12. O seletor do orçamento passa a listar o catálogo comercial inteiro
- **Revisor:** `egm-design`
- **Linhas:** 36, 149, 248
- **Problema:** o seletor passa a mostrar todos os serviços ativos, sem filtro e sem limite. Isso inclui os serviços de categoria inativa ou excluída, porque `options()` não olha a categoria. "Desempenho: sem mudança" vale para o número de consultas, mas não para o tamanho da lista.
- **Recomendação:** dizer se serviços de categoria inativa ou excluída aparecem. Registrar como não-meta ou risco que a lista não tem filtro. Se o catálogo puder crescer, prever busca no seletor, sem mudança visual (P-13).

#### 13. O catálogo começa vazio e só o Administrador pode cadastrar
- **Revisor:** `egm-design`
- **Linhas:** 30, 85, 140, 178
- **Problema:** os tenants que só tinham Documentações começam com o catálogo vazio. Cadastrar um serviço exige categoria, SKU único, custo e taxas. Só o Administrador recebe `services.*`: o Analista, que tem todo o `documents.*`, não consegue cadastrar.
- **Recomendação:** registrar isso na J5 ou em Riscos. Dizer se o Analista recebe `services.services.*` por migration (P-05) ou se o administrador do tenant faz isso.

#### 14. Uma meta e uma regra não têm jornada crítica
- **Revisores:** `egm-structural`, `egm-style`
- **Linhas:** 36 a 38, 154, 57 a 85, 185
- **Problema:** nenhuma jornada cobre três pontos:
  - o "Vincular à proposta";
  - a recusa de um serviço inativo nesse fluxo (linha 154);
  - os recibos já emitidos.

  Além disso, a linha 38 diz "visíveis e baixáveis" e a linha 185 diz só "visíveis".
- **Recomendação:**
  - Incluir a J6, "Vincular à proposta com serviço do catálogo", com o caso do serviço inativo.
  - Incluir a J7, "Recibo já emitido continua acessível".
  - Usar o mesmo texto nas linhas 38 e 185.

#### 15. As decisões de produto ficam fora do futuro `spec.md`, e a ordem das seções difere da §15.4
- **Revisor:** `egm-structural`
- **Linhas:** 51 a 53, 109 a 113
- **Problema:** "Questões em aberto" manda o leitor para "Decisões do autor", que fica no Plano técnico e vai para o `plan.md`. Duas dessas decisões mudam o comportamento visível:
  - o orçamento guarda uma referência ao serviço, não uma cópia;
  - um serviço inativo bloqueia a conversão.

  Além disso, a §15.4 põe "Questões em aberto" depois de "Jornadas críticas", e o documento põe antes.
- **Recomendação:** em "Questões em aberto", resumir as três decisões em uma linha cada, com a consequência aceita. Mover a seção para depois de "Jornadas críticas".

#### 16. Duas listas de decisões usam a mesma numeração
- **Revisor:** `egm-structural`
- **Linhas:** 29, 31, 44, 45, 111 a 113, 120, 182, 183, 185, 197 a 239, 247
- **Problema:** "decisão 12" se refere ao brief, e "decisão 1/2/3" se refere a este rascunho. Em vários pontos aparece só "(decisão 1)" ou "(decisão 12)", e o leitor não sabe de qual lista é o número.
- **Recomendação:** usar prefixos distintos, como `B-12` para o brief e `DD-1` a `DD-3` para este rascunho, ou sempre o sufixo "do brief" ou "deste rascunho".

#### 17. Uma não-meta tem uma condição que o próprio documento já resolveu
- **Revisores:** `egm-structural`, `egm-style`
- **Linhas:** 49, 131, 235 a 239
- **Problema:** a cláusula "salvo se o Plano técnico mostrar que não há outro jeito" ficou do rascunho anterior: a linha 131 e a Alternativa H já mostram outro jeito. A troca para slugs aparece em três lugares.
- **Recomendação:** cortar a cláusula na linha 49 e a repetição na linha 131. Deixar a justificativa só na Alternativa H.

#### 18. O documento não diz o que acontece com os links antigos
- **Revisor:** `egm-design`
- **Linhas:** 166, 172
- **Problema:** `/documents/billable-services/*` passa a dar 404. A seção 6.4 do brief pede que o documento trate os links e favoritos antigos.
- **Recomendação:** registrar o 404 como aceito, ou um redirect para `/services/services/list`.

#### 19. A diferença em relação ao brief não está registrada
- **Revisor:** `egm-design`
- **Linhas:** 6, 111
- **Problema:** a seção 6.1 do brief diz que esta feature "cria a foto `quote_items`". O design escolheu o pivô por referência, uma escolha que a decisão 12 deixou para o rascunho. Quem lê só o brief espera outra coisa.
- **Recomendação:** dizer na Origem, ou na decisão 1, que esse item do brief foi trocado pelo pivô por referência, e que a foto `quote_items` virou a Alternativa D, rejeitada.

#### 20. A posição da feature na sequência está errada
- **Revisor:** `egm-structural`
- **Linha:** 19
- **Problema:** o texto diz "a primeira de quatro features". Na seção 6.1 do brief, esta é a de número 2, e `crm-funil-vendas` é a de número 1.
- **Recomendação:** escrever "a primeira das quatro a ser desenhada (item 2 da seção 6.1 do brief)".

#### 21. O status no cabeçalho está desatualizado
- **Revisor:** `egm-structural`
- **Linha:** 4
- **Problema:** o cabeçalho diz "Rascunho", mas o documento está em revisão. Pela §15.5, o status vem do `specs/README.md`.
- **Recomendação:** trocar para "Em revisão", ou tirar o campo e remeter ao `specs/README.md`.

#### 22. "Nenhum arquivo é criado ou apagado" contradiz a seção Remoções
- **Revisores:** `egm-style`, `egm-structural`
- **Linha:** 243 (contra 170 a 174)
- **Recomendação:** "Nenhum arquivo de storage do tenant é criado ou apagado (P-02)."

#### 23. A contagem de arquivos diverge do brief
- **Revisor:** `egm-style`
- **Linha:** 25
- **Problema:** o documento diz "cerca de 40 arquivos". A seção B12 do brief diz "cerca de 45 arquivos e 185 ocorrências".
- **Recomendação:** usar o número do brief, com a fonte. Outra opção é tirar o número e remeter à seção Remoções.

#### 24. Forma: diagrama, marcadores e referências
- **Revisor:** `egm-structural`
- **Linhas:** 91 a 107; 3 a 6, 59 a 85, 195 a 239 (com `*`) contra o resto (com `-`); 19, 128, 136, 172
- **Problemas:**
  - **Diagrama:** as colunas ANTES e DEPOIS se encostam nas linhas 97 e 105. O lado DEPOIS mostra PDF, e-mail e "Vincular à proposta", e o lado ANTES não, o que sugere uma mudança que não existe.
  - **Marcadores:** o documento mistura `*` e `-` nas listas.
  - **Referências:** `routes/tenant.php:422-428` é frágil, porque os números de linha mudam. As citações do brief e das migrations não têm link.
- **Recomendação:**
  - Separar o diagrama em dois blocos `text` com os mesmos nós.
  - Usar só `-` nas listas.
  - Citar as rotas pelo nome (`tenant.documents.billable-services.*`).
  - Pôr links relativos com âncora nas citações.

#### 25. Ajustes de redação
- **Revisor:** `egm-style`
- **Trocas sugeridas:**
  - **Linha 12:** "que não se conhecem" → "sem relação entre si".
  - **Linha 19:** "contam com" → "dependem de".
  - **Linha 24:** o título "O CRM e a calculadora vão se encontrar." → "A integração junta os dois catálogos na mesma oportunidade."
  - **Linha 36:** "O valor negociado por serviço, que existe hoje, continua existindo." → "O valor negociado por serviço continua."
  - **Linha 46:** "Ela só passa a ser..." → "O módulo só passa a ser..."
  - **Linhas 53 e 109:** "draft" → "rascunho" (D-02). Cortar "por ora".
  - **Linha 124:** "não atrapalha" → "não bloqueia a exclusão pela tela, porque o `Service` usa soft delete".
  - **Linha 157:** "não muda além do tipo" → "muda só a classe do item, que passa de `BillableService` para `Service`".
  - **Linha 202:** "inventar SKU e custos" → "gerar SKU e custos fictícios".
  - **Linha 219:** "nada quebra" → "nenhuma conversão é recusada".
  - **Linha 232:** "é preciso lembrar dela" → "exige planejar a segunda entrega".
- **Repetição:** o documento descreve a perda do recibo por serviço em cinco lugares (linhas 29, 38, 44, 185 e 209). Manter a descrição completa na linha 29 e o risco na linha 185. Nas linhas 44 e 209, só remeter à decisão 12 do brief.

---

## O que os revisores mantiveram sem achado

- As consequências aceitas nas decisões 1 a 3 (linhas 111 a 113).
- O `down()` parcial, explicado na linha 134.
- A ordem básica de deploy (linha 144), que o achado 1 só completa.
