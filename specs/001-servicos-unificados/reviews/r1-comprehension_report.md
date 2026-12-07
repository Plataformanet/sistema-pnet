# Relatório de compreensão (estágio 6, rodada 1)

* **Alvo:** `specs/001-servicos-unificados/design.md` — FeatureRange 1..249, DetailedRange 250..480
* **Revisor:** `egm-comprehension`, sem contexto adicional
* **Data:** 2026-12-07
* **Resultado:** paráfrase possível nas duas faixas. 0 Blocker, 4 Major, 11 Minor.

---

## Paráfrase da FeatureRange (linhas 1-249)

**What this proposes**

A feature remove do módulo Documentações o catálogo "Serviços cobrados" (`BillableService`). O orçamento da calculadora de emolumentos, o "Vincular à proposta" e a conversão de orçamento em proposta passam a usar o catálogo do módulo Serviços (`services`), com `sell_value` como preço de tabela.

O valor negociado de cada serviço continua gravado, agora no pivô `quote_service`. Esse pivô guarda só uma referência ao serviço: o nome e a descrição são lidos do cadastro atual.

Um serviço que foi inativado ou excluído depois de entrar no orçamento continua aparecendo no PDF e na edição, mas impede a conversão em proposta até ser removido do orçamento.

O recibo por serviço deixa de existir. Documentações passa a depender de Serviços: uma migration central inclui Serviços nos planos e ativa o módulo nos tenants que têm Documentações, e uma migration de tenant entrega as permissões `services.*` e apaga as `documents.billable_services.*`.

Tudo é removido numa versão só, e os dados antigos são descartados.

**How the existing system works, per this document**

Hoje existem dois catálogos que não se conhecem:

- `services`: tem categoria, SKU, custo, valor de venda, taxas e status, e é usado no rascunho do CRM.
- `billable_services`: tem nome, descrição, preço e `generates_receipt`, e é usado só pela calculadora.

O orçamento grava os serviços escolhidos em `quote_billable_service`. Na conversão em proposta, os serviços vão para `proposal_billable_service`, tabela que nenhum código lê. Além disso, o `CostItemsBuilder` copia cada serviço para uma linha `proposal_cost_items` do tipo `service`, levando junto o `generates_receipt`. É esse campo que habilita o recibo na aba Recibos. Nas linhas manuais, o recibo é decidido pelo tipo de custo.

As dependências entre módulos ficam em `modules.requires_modules`, que guarda IDs, e só são conferidas quando um módulo é ativado.

## Paráfrase da DetailedRange (linhas 250-480)

**What this proposes**

A implementação segue esta ordem:

1. **Banco central.** Uma migration idempotente:
   - apaga as quatro permissões `documents.billable_services.*`;
   - grava a dependência de Documentações em Serviços, buscando os IDs pelo slug;
   - inclui Serviços nos planos e ativa o módulo nos tenants.

   O `down()` dela não desfaz o que foi feito em planos e tenants.
2. **Banco do tenant (estrutura).** Uma migration cria `quote_service`, apaga as três tabelas antigas e remove a coluna `generates_receipt`. O `down()` recria tudo vazio.
3. **Banco do tenant (permissões).** Uma migration aplica o `TenantPermissionService` e limpa o cache.
4. **Backend:**
   - `Quote::services()` passa a apontar para `Service`, com `withTrashed`, e o `Quote` ganha `hasUnavailableServices()`;
   - `canGenerateReceipt()` passa a valer só para linhas manuais;
   - `Service` ganha scopes e factory;
   - `ServiceCatalogService` ganha `options()` e `resolveSelection()`;
   - entra a exceção `QuoteHasUnavailableServicesException`;
   - Actions, controllers e form requests são ajustados; nos requests, o `exists` passa a aceitar só serviços disponíveis, e na edição também os que já estão no orçamento;
   - as rotas e as classes antigas são removidas.
5. **Frontend.** O tipo vira `ServiceOption`, com `is_available`. A aba Recibos mostra o botão só nas linhas manuais, e o `ServicePicker` mostra o selo "inativo".
6. **Testes e documentação.** Testes novos e ajustados, e depois a atualização dos documentos descritivos.

**How the existing system works, per this document**

- O `BillableServiceService::resolveSelection` descarta IDs que não existem, remove repetidos e usa o preço do serviço como valor padrão.
- O `ProposalCostItemService` grava `generates_receipt = false` nas linhas manuais.
- A conversão de orçamento em proposta já trata `QuoteNotOpenException` com um flash de erro.
- As migrations do CRM (`2026_10_28_100002_*` e `2026_10_28_100009_*`) são o padrão para criar módulo e permissões e para sincronizar o tenant.
- O `Service` usa soft delete e ainda não tem factory.

---

## Achados

### Blocker

Nenhum: foi possível parafrasear as duas faixas.

### Major

**M1. Os códigos de convenção (P-01 a P-13, D-01, D-02, "§15.8") não são definidos nem têm link.**

- **Onde:** linhas 37, 39, 40, 48, 119, 128, 144, 151, 153, 172, 176, 243-247, 252, 258, 274, 308, 342, 410, 427, 462, 467, 475 e 476.
- **Problema:** o documento usa esses códigos como justificativa ("idempotente (P-05)", "Os testes da P-09 rodam por arquivo afetado", "o pedido explícito da D-02", "na conclusão, §15.8"). Um leitor novo não sabe em que documento eles estão definidos nem o que exigem. Alguns dá para adivinhar pelo contexto (P-04 = dinheiro em centavos; P-06 = ordem de deploy). P-07, P-10, P-12, D-01, D-02 e §15.8 não dá. A linha 467 depende deles para explicar quando e por que a documentação muda.
- **Sugestão:** colocar no começo do documento um link para as convenções, ou uma frase curta junto a cada código.

**M2. O fluxo "Vincular à proposta" não é explicado.**

- **Onde:** linhas 15, 36, 37, 154, 163, 318, 343, 353 e 451.
- **Problema:** o documento trata "Vincular à proposta" como um fluxo à parte da conversão, mas nunca diz o que ele faz. Pelo nome `AttachFeeEstimateToProposalAction`, parece ligar uma estimativa da calculadora (sem orçamento) a uma proposta que já existe, mas isso é dedução.
- **Por que importa:** a regra de bloqueio muda entre os dois fluxos. A linha 154 diz que ali "a escolha é nova", e por isso só a validação basta. Sem saber de onde vêm os serviços nesse fluxo, não dá para conferir que nenhum serviço inativo chega à proposta por esse caminho.
- **Sugestão:** uma frase na Visão geral explicando o fluxo e de onde vem a seleção de serviços.

**M3. O critério de verificação contradiz o próprio plano.**

- **Onde:** linha 474, comparada com as linhas 35, 432, 437, 438 e 270.
- **Contradição com os testes:** a linha 474 exige que `grep -rni "billable" app database/factories routes resources/js tests` saia vazio. Mas os testes novos do item 31 (linhas 432, 437 e 438) precisam citar `documents.billable_services.*`, `billable_services`, `quote_billable_service` e `proposal_billable_service` para afirmar que eles não existem. Então o grep em `tests` nunca sai vazio.
- **Exceção que não se aplica:** a linha 474 também diz que as migrations antigas são "a única exceção esperada fora dessa lista", mas `database/migrations` nem está entre os caminhos do grep.
- **Contradição com a meta:** as migrations novas têm "billable" no nome (`replace_billable_services_with_services`, `sync_services_permissions_and_remove_billable`) e no conteúdo. Isso contradiz a meta da linha 35 ("Nenhuma tela, rota, permissão, tabela ou classe com `billable` sobra no código"), a menos que as migrations fiquem fora da meta, o que o documento não diz.

**M4. O modelo de módulos, planos e tenants é usado sem ser explicado.**

- **Onde:** linhas 17, 30, 39, 49, 85, 131-134, 184 e 259.
- **Problema:** J5 e as duas migrations dependem de entender como um tenant ganha acesso a um módulo. O documento não explica a relação entre `plan_modules` (`is_included`, `additional_price`) e `tenant_modules` (`is_active`), o que o `TenantService::resolveActivatableModules` faz, nem qual dessas tabelas decide o acesso de verdade.
- **Consequência:** a linha 133 diz "não tem `services`" e a linha 259 diz "sem linha de `services`". Um tenant com uma linha de `services` com `is_active = false` não seria ativado, o que iria contra a meta da linha 39 ("nenhum tenant com Documentações fique sem acesso a Serviços"). O leitor não consegue saber se esse caso existe nem se é intencional.
- **Ordem de leitura:** a não-meta da linha 49 ("Corrigir o `requires_modules` por ID") só faz sentido depois das linhas 131 e 237, que explicam que o ID muda entre ambientes. Na linha 49 o problema ainda não foi apresentado.

### Minor

- **m1. A tabela `proposal_billable_service` falta na Visão geral (linha 15).** Ela só aparece no diagrama (linha 98), já descrita como "só gravado, nunca lido". Como a Visão geral descreve o sistema atual, essa terceira tabela, que também é apagada (linhas 113 e 120), deveria estar ali.
- **m2. Os tipos de linha de `proposal_cost_items` e o "tipo de custo" não são apresentados.** As linhas 121, 152, 165, 290 e 404 citam `MANUAL`, `SERVICE`, `cost_type.receipt_type` e `costType?->generatesReceipt()` sem dizer quais tipos de linha existem nem o que é um tipo de custo. Dá para deduzir, mas fica implícito que o recibo da linha manual não muda.
- **m3. Termos do processo EGM sem definição.** "frontend-senior" (linha 385), "egm-drift-report" (linha 467), "EGM" (linha 480) e o formato do commit `specs/001-servicos-unificados: Concluída` (linha 467) não são explicados.
- **m4. "Quatro features", mas só três aparecem (linha 19).** As três citadas são esta, `proposta-no-funil` e `proposta-financeiro`. A quarta só existe no brief.
- **m5. As "três migrations antigas" (linha 172) não são identificadas ali.** Os números delas (`2026_10_01_100008`, `300006` e `200014`) só aparecem na linha 267.
- **m6. "e as de orçamento" (linha 178) não diz quais permissões são.** Justamente na seção de Permissões (P-07), o leitor não consegue conferir quais rotas exigem o quê.
- **m7. A ação para o risco da linha 184 é vaga.** "A verificação fica para a implementação, que deve registrar o resultado" não diz onde registrar (neste documento, no PR ou num teste) nem o que fazer se existir um caminho que desativa Serviços.
- **m8. Mecanismos citados sem explicação.** Linha 85 (J5): as permissões "chegam ao banco do tenant pelo `TenantPermissionService`", sem dizer o que ele faz (a explicação parcial só vem na linha 140). Linha 142: `tenants:sync-permissions`. Linha 437: `sharedTenant()`.
- **m9. "Depende da migration central" (linha 136) não diz como essa dependência é garantida.** Só a ordem de deploy da linha 144 sugere que a garantia é a sequência `migrate` → `tenants:migrate`. Vale dizer isso de forma explícita, e também que não há outra garantia.
- **m10. A mudança no `ServiceCategory` aparece duas vezes:** no item 22 (linha 377) e no item 22a (linha 382).
- **m11. J1 (linha 61) não diz se o preço de tabela (`sell_value`) aparece em algum lugar.** O PDF e o e-mail mostram "R$ 700,00", que é o valor negociado. Como a linha 111 diz que só esse valor fica congelado, fica a dúvida sobre o que acontece no PDF reemitido quando o `sell_value` muda. A resposta implícita é "nada muda, porque o PDF usa o valor do pivô", mas o documento não diz.
