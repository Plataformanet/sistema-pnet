# Serviços unificados: remoção do `BillableService` — Especificação

> Derivado de [`design.md`](design.md) em 2026-12-07 (convenções §15.4): Visão geral, O problema, Metas, Não-metas, Jornadas críticas e Questões em aberto. Não editar à mão; para mudar, muda-se o `design.md` e regeram-se os derivados. Em divergência, vale o `design.md`.

* **Status:** Aprovada
* **Normas:** [constituição](../constitution.md) (princípios P-xx e D-xx) e [convenções de desenvolvimento](../../docs/convencoes_de_desenvolvimento.md) (seções §xx). Violações já existentes, que não devem ser copiadas: [violações conhecidas](../violacoes-conhecidas.md) (Vn).

---

## Visão geral

Hoje o sistema tem dois catálogos de serviços que não se conhecem:

- **Serviços** (`services`, módulo `services`): cadastro com categoria (`service_categories`), SKU, valor de custo (`cost_value`), valor de venda (`sell_value`), taxas, duração e status. É o catálogo que o rascunho do CRM (`docs/modulos/crm/overview.md`) usa nos itens de uma oportunidade.
- **Serviços cobráveis** (`billable_services`, dentro de Documentações, menu "Serviços Cobráveis"): cadastro próprio, com nome, descrição, preço (`price`) e "gera recibo" (`generates_receipt`). Ele é usado só pela calculadora de emolumentos, em três lugares:
  - no orçamento, pelo pivô `quote_billable_service`;
  - no "Vincular à proposta";
  - na conversão de orçamento em proposta, que copia cada serviço para o pivô `proposal_billable_service` (só gravado, nunca lido) e para uma linha `proposal_cost_items` do tipo `service`.

"Vincular à proposta" liga um cálculo da calculadora, sem orçamento, a uma proposta que já existe. O usuário escolhe os serviços na hora, e eles viram linhas de custo da proposta (`AttachFeeEstimateToProposalAction`).

As linhas de custo de uma proposta (`proposal_cost_items`) podem ser de cinco tipos: `emolument`, `extra_fee`, `service`, `itbi` e `manual`. O recibo de uma linha `manual` depende do tipo de custo (`CostType`, com `receipt_type`), e isso não muda nesta feature.

Esta feature remove o `BillableService` e faz orçamentos e propostas usarem o catálogo de Serviços, com o preço vindo de `sell_value`. O recibo por serviço deixa de existir. O módulo Documentações passa a exigir o módulo Serviços no plano.

É uma das quatro features da integração CRM ↔ calculadora ↔ proposta ↔ financeiro (brief, seção 6.1):

1. `crm-funil-vendas`: o backend do CRM;
2. `servicos-unificados`: esta feature;
3. `proposta-no-funil`;
4. `proposta-financeiro`.

Esta feature não depende do CRM e pode correr em paralelo com a 1. A 3 depende da 1 e desta, e a 4 depende da 3. As features 3 e 4 contam com um catálogo único.

## O problema

1. **Cadastro em dobro.** Um tenant que vende "Assessoria documental" precisa cadastrá-la duas vezes: em Serviços, para o comercial e o CRM, e em Documentações, para o orçamento. Os dois preços podem divergir, e nada avisa.
2. **O CRM e a calculadora vão se encontrar.** Pela integração, todo orçamento da calculadora vira filho de uma oportunidade do CRM. Com dois catálogos, uma mesma oportunidade teria itens de `services` (do CRM) e de `billable_services` (do orçamento) sem relação entre si. O relatório de vendas por serviço, e depois o lançamento financeiro por item, não conseguiriam somar os dois.
3. **Código e permissões em dobro.** O `BillableService` tem 12 arquivos próprios (6 de backend e 6 de frontend), sete rotas, um item de menu e quatro permissões `documents.billable_services.*`, e é citado em outros 19 arquivos. Tudo isso para um cadastro que repete o de Serviços.

O que pesa contra a remoção:

- **O recibo por serviço some.** Hoje um serviço marcado com `generates_receipt` permite emitir recibo na aba Recibos da proposta (`ProposalCostItem::canGenerateReceipt`, `ReceiptService`). O `Service` não tem esse campo, e o autor decidiu não criá-lo (brief, decisão 12). A partir desta feature, quem emite recibo de serviço perde a função.
- **O tenant que só tinha Documentações passa a ter também o módulo Serviços, sem custo adicional** (`additional_price = 0`). Num plano que vendia Serviços como add-on pago e já incluía Documentações, Serviços passa a vir incluído, sem custo.
- **Os dados existentes são descartados.** O autor informou que só há dados de teste em dev (decisão 12). Isso é conferido antes do deploy (Verificação).

## Metas

- Existe um único catálogo de serviços (`services`). Nenhuma tela, rota, permissão, tabela ou classe de aplicação com `billable` sobra. As migrations, antigas e novas, ficam como histórico (P-06).
- O orçamento da calculadora (criar e editar) e o "Vincular à proposta" listam os serviços disponíveis (ativos e não excluídos) e usam `sell_value` como preço de tabela. O valor negociado por serviço, que existe hoje, continua existindo.
- A conversão de orçamento em proposta e o "Vincular à proposta" geram as linhas `proposal_cost_items` do tipo `service` a partir do `Service`, com o mesmo formato de hoje (nome, descrição e valor em centavos, P-04).
- Linhas do tipo `service` não permitem mais emitir recibo. Os recibos já emitidos continuam visíveis e baixáveis.
- O módulo Documentações declara a dependência do módulo Serviços. Uma migration idempotente corrige os planos e os tenants existentes (P-05), para que nenhum tenant com Documentações fique sem acesso a Serviços e todo plano com Documentações continue criando tenant novo.
- Nenhuma rota muda de permissão, e as rotas do cadastro antigo são removidas (ver Permissões, P-07). Os testes afetados são atualizados e passam (P-09).
- **Decisões de produto, em resumo:** itens do orçamento por referência ao serviço; serviço indisponível bloqueia a conversão em proposta; remoção numa versão só, com os dados antigos descartados (detalhes em "Decisões do autor", D1–D3).

## Não-metas

- **Criar `generates_receipt` em `services`.** Decisão do autor: o recibo por serviço acaba.
- **Migrar os `billable_services` existentes para `services`.** Decisão do autor: só há dados de teste.
- **Mudar a tela, as regras ou as permissões do módulo Serviços** (`/services/services/*`). Ela só passa a ser a fonte dos orçamentos.
- **Dar ao Analista as permissões `services.*`** (ver J5).
- **Orçamento ligado ao CRM, proposta no funil e lançamentos no financeiro.** Ficam para as features `proposta-no-funil` e `proposta-financeiro`.
- **Mudar o visual das telas de orçamento e de proposta** (P-13). Só a origem da lista de serviços muda. O seletor de serviços continua com a mesma aparência.
- **Mudar a busca que o seletor de serviços já tem, criar redirect das rotas antigas `/documents/billable-services/*` ou criar permissão nova para ver preços.**
- **Trocar `requires_modules` de IDs para slugs em todos os módulos.** Esta feature só declara a dependência Documentações → Serviços, resolvendo o ID pelo slug em cada ambiente (Plano técnico, banco central; Alternativa H, abaixo).

## Jornadas críticas

Neste documento, um serviço **disponível** é um serviço ativo (`status = true`) e não excluído (sem soft delete). A regra mora em `Service::scopeAvailable()` e `Service::isAvailable()`.

### J1: Criar orçamento com serviço do catálogo

* **Dado** um tenant com Documentações e Serviços, e o serviço "Assessoria documental" disponível, com `sell_value` de R$ 800,00 (80000 centavos).
* **Quando** o usuário gera um orçamento na calculadora, escolhe esse serviço e negocia R$ 700,00.
* **Então** o orçamento grava uma linha em `quote_service` com `amount = 70000`. O PDF e o e-mail mostram "Assessoria documental — R$ 700,00". Se o valor não for informado, vale o `sell_value`. O PDF usa só o `amount` do pivô. Mudar o `sell_value` não altera um orçamento que já existe.

### J2: Converter orçamento em proposta

* **Dado** um orçamento aberto cujos serviços estão todos disponíveis.
* **Quando** o usuário converte o orçamento em proposta.
* **Então** cada serviço vira uma linha `proposal_cost_items` do tipo `service`, com nome, descrição e valor negociado. Essa linha não permite emitir recibo.

### J3: Conversão bloqueada por serviço inativo ou excluído

* **Dado** um orçamento aberto com um serviço que depois foi inativado (`status = false`) ou excluído (soft delete).
* **Quando** o usuário tenta converter o orçamento em proposta.
* **Então** a conversão é recusada com a mensagem "O orçamento tem serviço inativo ou excluído. Remova esse serviço do orçamento antes de gerar a proposta." Nada é gravado. O PDF do orçamento continua mostrando o serviço. O bloqueio está na Action e vale para qualquer chamador, inclusive o Ganho da feature `proposta-no-funil`.

### J4: Editar orçamento com serviço inativo

* **Dado** o orçamento de J3.
* **Quando** o usuário abre a edição do orçamento.
* **Então:**
  * **Tela:** o seletor oferece os serviços disponíveis. O serviço indisponível aparece só enquanto estiver marcado, com o selo "inativo". Se for desmarcado, some da lista e não pode ser marcado de novo.
  * **Selecionar todos:** marcar todos marca os disponíveis e mantém os indisponíveis que já estavam marcados. Desmarcar todos limpa tudo, inclusive os indisponíveis, que somem da lista (é uma ação explícita do usuário). A caixa "todos" aparece marcada quando todos os disponíveis estão marcados.
  * **Validação:** salvar com o serviço indisponível ainda marcado é aceito. Tentar adicionar um serviço indisponível que ainda não estava no orçamento é recusado.
  * **Valor:** vale o que o formulário reenvia para o serviço indisponível. Se vier vazio, vale o `amount` já gravado no `quote_service`, e não o `sell_value`.

### J5: Tenant existente com Documentações e sem Serviços

* **Dado** um tenant cujo plano tem Documentações e não tem Serviços.
* **Quando** o deploy roda as migrations (seção Deploy).
* **Então:**
  * o plano passa a incluir Serviços, e o módulo fica ativo no tenant;
  * as permissões `services.*` chegam ao banco do tenant pelo `TenantPermissionService`, o service que cria no tenant as permissões dos módulos do plano. O cargo Administrador recebe todas, pelo `apply()`;
  * o Analista não recebe `services.*`. Quem cadastra serviços passa a ser o Administrador, ou um cargo a quem ele der a permissão na tela de cargos;
  * as permissões `documents.billable_services.*` deixam de existir.

## Questões em aberto

- Nenhuma. As três questões do primeiro rascunho (uma ou duas versões, cópia ou referência nos itens do orçamento, serviço inativo no orçamento) foram decididas pelo autor e estão em "Decisões do autor" (D1–D3), no Plano técnico. O tratamento do add-on de Serviços foi decidido na revisão r2 (banco central, passo 4).
