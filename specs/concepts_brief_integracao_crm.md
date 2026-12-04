# Integração CRM ↔ Calculadora ↔ Proposta de documentação ↔ Financeiro

**Autor:** Eduardo Sousa
**Data:** 2026-12-04
**Tipo:** concepts brief (saída do `egm-brainstorm`, modo BRAINSTORM)
**Revisores (Goldfish):** `egm-design`, `egm-codebase-details`, `egm-zoom-out`, `egm-comprehension`, `egm-implementation-readiness`, `egm-structural`. Os seis concluíram a análise.

---

## 1. Visão geral

A ideia liga quatro módulos que hoje funcionam separados:

1. **Calculadora → CRM.** Gerar um orçamento (`Quote`) na calculadora de emolumentos passa a exigir o CRM. O usuário escolhe o funil e a etapa, e o orçamento fica como filho de uma oportunidade (1 oportunidade : 1 orçamento). O cliente é resolvido para um `Contact` pelo CPF: se o contato já existe, os dados dele são usados e não são sobrescritos; se não existe, ele é criado. O caminho direto orçamento → proposta (`ConvertQuoteToProposalAction`) deixa de existir.
2. **Oportunidade → proposta de documentação.** O gatilho é **a oportunidade ter orçamento** (decisão do autor; substitui a flag na `ServiceCategory`). Quando uma oportunidade com orçamento é solta em Ganho, um modal pede confirmação e cria uma única `Proposal`. O contato da oportunidade vira proponente (`Applicant`), e o card fica travado. Cancelar ou excluir a proposta é **definitivo**: antes, o usuário vê o que vai acontecer (oportunidade Perdida com motivo automático, efeito no Financeiro) e confirma; a oportunidade vira Perdida.
3. **Proposta → Financeiro.** Num **segundo passo**, separado do Ganho (botão "Gerar lançamentos", sem duplicar se repetido), o usuário decide, para cada item de custo, se ele vai para contas a receber, para contas a pagar, para as duas ou para nenhuma. Também decide se o lançamento é único ou por item, e escolhe categoria, subcategoria, custo, conta bancária, forma de pagamento e parcelas. Ao cancelar ou excluir a proposta, as parcelas em aberto são apagadas e as parcelas pagas ficam.
4. **Remoção do `BillableService`.** Orçamentos e propostas passam a usar o módulo Serviços (`services`, com preço em `sell_value`). O "gera recibo" por serviço deixa de existir. O módulo Documentações passa a exigir o módulo Serviços no plano.

O backend do CRM (funis, etapas, oportunidades com `contact_id`, status aberta/ganha/perdida com motivo de perda obrigatório) **não existe ainda**: `TenantCrmController` devolve dados fictícios, e `docs/modulos/crm/overview.md` é um rascunho. Ele será construído numa feature anterior, que precisa sair com os requisitos que esta integração impõe (seção 6.2).

**Veredito do brainstorm, em uma frase:** a direção é boa, mas o conceito reúne três ou quatro features e não tem um dono para o vínculo oportunidade ↔ orçamento ↔ proposta ↔ lançamento. Antes do `egm-draft` é preciso tomar cerca de uma dúzia de decisões de produto, e a principal delas é a ordem e a divisão das features.

---

## 2. Análise

Os achados repetidos entre os revisores foram consolidados. A severidade segue a escala do EGM: **Bloqueador** impede o rascunho do design; **Maior** precisa de decisão no design; **Menor** é ajuste.

### 2.1 Bloqueadores

**A1. O conceito é grande demais para uma feature só.** *(zoom-out, structural, design)*
- Os pontos 1 e 2 dependem do ponto 4, porque o orçamento precisa apontar para `services`, e não para `billable_services`.
- O ponto 3 muda regras do Financeiro que valem para todos os tenants: o contato passa a ser opcional, e há um cancelamento parcial. É a parte com mais decisões em aberto.
- Uma spec única que mexe em quatro módulos volta inteira para "Em revisão" a cada ajuste (convenções §15.5), e a aprovação do funil ficaria presa a perguntas de Financeiro.
- Proposta de divisão: na seção 6.1.

**A2. O CRM vira obrigatório para orçar, mas os planos não exigem o CRM.** *(zoom-out, design, codebase, readiness)*
- O módulo CRM foi semeado com `requires_modules = null` (`database/migrations/central/2026_10_28_100002_seed_crm_module_and_permissions.php`). Documentações também não depende do CRM.
- Resultado: um tenant com Documentações e sem CRM perde o orçamento.
- O conceito declara só a dependência "Documentações → Serviços". Na prática, o fluxo também passa a depender do CRM (ponto 1) e do Financeiro (ponto 3).
- `requires_modules` guarda **IDs** de módulo em JSON, e esses IDs mudam entre ambientes, então a migration precisa resolvê-los pelo slug. Além disso, ele só é conferido ao criar o tenant ou ativar um módulo (`TenantService.php:87-135`). Declarar a dependência não corrige os planos e tenants que já existem, e a criação de tenants com planos incompletos passa a lançar exceção.
- Analistas existentes não têm `crm.deals.create` nem `crm.pipelines.view`: os padrões de papel só são aplicados no provisionamento (`TenantPermissionService::applyRoleDefaults`).

**A3. Ninguém define qual etapa significa "Ganho".** *(readiness, codebase, design)*
- O rascunho do CRM modela "ganho" de duas formas: como **status** (`status` aberta/ganha/perdida, `overview.md:66`) e como **etapa** ("Fechado / Ganho" no mock, `TenantCrmController.php:54`).
- Com etapas personalizadas por funil, comparar pelo nome não é seguro. "Soltar em Ganho" não tem como ser implementado como está escrito.
- Isto é requisito da feature do CRM: ou uma flag `is_won`/`is_lost` na etapa (no máximo uma por funil), ou uma área fixa de Ganho/Perdido fora das colunas.

**A4. Cancelar a proposta é reversível hoje, mas os efeitos do conceito não são.** *(design, comprehension, codebase, readiness, zoom-out)*
- `CANCELED` está em `ProposalStatusEnum::manuallySelectable()` (`:62-65`), e `ProposalService::applyStatus` (`:321-334`) permite voltar de Cancelada para Em andamento.
- O conceito, ao cancelar, marca a oportunidade como Perdida e apaga as parcelas em aberto, e não define o caminho de volta. "Descancelar" deixaria uma proposta ativa com a oportunidade Perdida e as parcelas apagadas.
- `ProposalService::delete` (`:286-289`) é um soft delete sem transação e sem trava de status: uma proposta Finalizada pode ser excluída, e isso marcaria como Perdida uma oportunidade cujo serviço já foi entregue.
- É preciso uma tabela de estados combinada (oportunidade × proposta × lançamento) e uma escolha: (a) cancelar e excluir viram definitivos para propostas ligadas a uma oportunidade, e Finalizada não pode ser excluída; ou (b) descancelar reabre a oportunidade como Ganha, sem recriar as parcelas. A opção (a) é a mais simples.

**A5. O cancelamento parcial quebra a regra central do Financeiro.** *(design, codebase, readiness, structural, zoom-out)*
- `docs/modulos/financeiro/lancamentos_e_parcelas.md:23` exige que a soma das parcelas seja igual a `total`. Excluir um lançamento hoje estorna o valor pago para a conta (`AccountService::delete`, `:460-475`).
- "Apagar as abertas e manter as pagas" deixa `total` maior que a soma das parcelas. Na próxima edição feita pelo Financeiro, `rebuildOpenInstallments` (`AccountService.php:116-118`) recria as parcelas em aberto do saldo, e o recebível cancelado volta sozinho. Os totais do painel (`totalToDue`, `totalOverdue`) também deixam de bater.
- Não existe coluna para "lançamento marcado como cancelado" (`AccountReceivable.php:15-28`), e as parcelas não têm status "cancelada" (`AccountsEnum`).
- Caminho sugerido: no cancelamento, reduzir `total` e `total_installments` ao que já foi pago, gravar `canceled_at` e a origem de forma estruturada, e bloquear a edição desses lançamentos. Se nada foi pago, usar o `AccountService::delete` que já existe. Tudo numa transação que trava a proposta e depois os lançamentos, sempre nessa ordem.

**A6. Os lançamentos não apontam de volta para a proposta.** *(design, codebase, readiness, zoom-out)*
- `account_receivables` e `account_payables` não têm `proposal_id`, `proposal_cost_item_id` nem coluna polimórfica de origem.
- Sem esse vínculo, o cancelamento não sabe quais parcelas apagar, nada impede lançar o mesmo item duas vezes (clique duplo, nova tentativa, a automação de Ganho do CRM somada ao ponto 3), e ninguém consegue responder "que proposta gerou este recebível?".
- Os itens de custo continuam editáveis depois de criados (`ProposalCostItemService::updateAmount`, `:67-70`), itens manuais podem ser adicionados e `AttachFeeEstimateToProposalAction` anexa taxas mais tarde. Um lançamento feito uma vez só, na criação da proposta, fica desatualizado.
- Sugestão: uma tabela de vínculo `proposal_financial_entries(proposal_id, proposal_cost_item_id NULL, entry_type, entry_id, direction)`, com unique em (item, direção) e em (proposta, direção) para o modo total. O vínculo também pode ser um morph anulável nos lançamentos.

**A7. Os dados que o Financeiro exige não existem no momento do Ganho.** *(todos)*
- `financial_category_id`, `bank_account_id`, `financial_contact_id`, `payment_method`, `payment_condition`, `total_installments` e `due_date` são obrigatórios (migrations `2026_05_27_121420_*` e `2026_05_27_121519_*`, `AccountService.php:55-89`).
- O Ganho costuma ser disparado por um vendedor, que não sabe conta bancária, custo nem plano de parcelas. O modal do arrastar viraria um formulário financeiro de 5 tipos de item × 2 direções × cerca de 8 campos.
- Validações do Financeiro (contato inativo, que lança `InactiveContactException` em `AccountService.php:343-358`; conta excluída; subcategoria de outra categoria) desfariam o Ganho inteiro se estivessem na mesma transação.
- Sugestão: **Ganho em dois passos.** O passo 1 é atômico: Ganho, proposta, proponente, itens de custo e vínculo. O passo 2 é uma ação "Gerar lançamentos" na proposta, separada, idempotente e que pode ser repetida, feita por quem tem permissão de Financeiro e que lança só os itens ainda sem vínculo. A proposta mostra o selo "financeiro pendente" até lá.

**A8. Duas automações podem lançar o mesmo recebível.** *(todos)*
- `docs/modulos/crm/overview.md` (§2, item 7, e o cenário 3) oferece criar contas a receber quando a oportunidade é ganha. O ponto 3 cria lançamentos na geração da proposta, que acontece no mesmo Ganho.
- Só um dos dois pode ser dono. A feature do CRM precisa declarar como não-meta a automação "Ganho → recebível", ou desligá-la para oportunidades com orçamento.

**A9. Não há destino definido para os dados que já existem.** *(todos)*
- Orçamentos abertos não têm oportunidade. Quando a rota de conversão sair (`routes/tenant.php:342`), eles nunca mais viram proposta.
- Propostas existentes não têm oportunidade nem lançamentos vinculados, então os ganchos de cancelar e excluir precisam aceitar vínculo nulo.
- Os pivôs `quote_billable_service` e `proposal_billable_service` seriam "descartados". Só que `QuoteService::breakdown` e `present` (`:55-64`, `:93-97`) montam o PDF e o e-mail do orçamento a partir desse pivô, então descartar muda silenciosamente o total de orçamentos antigos. As propostas estão protegidas, porque `CostItemsBuilder` já copia nome e valor para `proposal_cost_items`.
- `proposal_cost_items.generates_receipt` alimenta `canGenerateReceipt()` (`ProposalCostItem.php:69-76`), o `ReceiptService` e o `ReceiptsTab.vue`, e já existem recibos emitidos. `services` não tem essa coluna.
- Cada caso precisa de uma decisão explícita numa seção "Migração de dados" do design (seção 6.3).

**A10. Ganhar a oportunidade tem efeitos externos escondidos.** *(design, comprehension, codebase, zoom-out)*
- `ApplicantService::findOrCreateByCpf` (`:34-87`) cria um `User` com papel Cliente e `ProposalService::notifyApplicant` (`:342-355`) envia ao cliente o e-mail de boas-vindas com link de senha. No novo fluxo, um vendedor arrastando um card manda e-mail para o cliente.
- O contato da oportunidade pode ser pessoa jurídica (CNPJ) ou não ter e-mail. O fluxo de proponente assume pessoa física com CPF e e-mail, e o Ganho falharia.
- Uma oportunidade ganha sem orçamento não tem `FeeEstimate`. A proposta nasceria sem itens de custo e sem `bank_id`, que é NOT NULL em `proposals`.
- O modal precisa listar todas as consequências. O servidor precisa validar, antes do Ganho, que o contato é pessoa física com CPF e e-mail. E é preciso decidir se o e-mail ao cliente sai no Ganho (sempre com `afterCommit`, P-03).

### 2.2 Maiores

**B1. "Proposta" quer dizer duas coisas diferentes.** *(comprehension)* O rascunho do CRM chama `crm_deal_items` de "Itens da Proposta Comercial" e usa "Proposta Enviada" como nome de etapa. A `Proposal` de documentação é outro registro, com status e etapas próprias. O brief e as telas precisam de um glossário (seção 5).

**B2. Uma única categoria marcada é um invariante fraco, preso à entidade errada.** *(design, zoom-out, readiness, codebase)* — **Resolvido pelo autor:** o gatilho passou a ser "a oportunidade tem orçamento" (seção 6.3).
- O MySQL não garante "só uma linha com true" sem truques. `service_categories` usa soft delete e status, e `services.service_category_id` tem `onDelete cascade`: excluir a categoria marcada apaga os serviços dela.
- Os tenants existentes começam sem nenhuma categoria marcada, então nenhuma oportunidade gera proposta.
- Uma oportunidade que veio de um orçamento, se ficar com outra categoria, nunca converte, e o Ganho "não faz nada" em silêncio.
- Alternativas: guardar uma configuração única do tenant (`documentation_proposal_service_category_id`); pôr a flag no **funil** ("este funil gera proposta de documentação"); ou usar como gatilho simplesmente "a oportunidade tem orçamento". Veja a seção 4.

**B3. O ciclo de vida do orçamento e o da oportunidade não estão amarrados.** *(design, comprehension, codebase, readiness)*
- Um orçamento expira por `valid_until`, e a conversão atual recusa orçamentos expirados (`ConvertQuoteToProposalAction.php:38-42`). As tabelas de emolumentos mudam todo ano.
- Falta definir o que o Ganho faz em cada caso: orçamento válido, orçamento expirado (bloquear e recalcular, ou avisar), orçamento excluído, oportunidade sem orçamento.
- Também falta definir o que "Convertido" (`QuoteStatusEnum::CONVERTED`, derivado de `fee_estimates.proposal_id`) passa a significar.
- O orçamento não pode ser excluído enquanto a oportunidade estiver aberta. O valor da oportunidade vem do orçamento, e o ITBI, que só repassa dinheiro, não deve inflar a previsão do funil.

**B4. O contato encontrado pelo CPF e o orçamento divergem.** *(todos)*
- O orçamento tem colunas próprias (`name`, `cpf` `string(11)`, `email`, `phone`, `profession`, `marital_status`). `UpdateQuoteAction` as reescreve, e o PDF e o e-mail as leem.
- "Usar o contato sem sobrescrever" faz o telefone novo digitado na calculadora sumir sem aviso. Profissão e estado civil nem existem em `contacts`: pertencem ao `Applicant`.
- Recomendação: adicionar `quotes.contact_id` e `quotes.crm_deal_id` (unique), manter as colunas do cliente como **foto imutável** para o PDF e assumir a diferença como comportamento aceito. Na calculadora, mostrar "Contato existente: <nome>" com os campos preenchidos.
- Reaproveitar `ContactService::getContactByCpfCnpj` e `restoreByDocument`, e o ramo de criação de contato do `ApplicantService`. O índice unique de `cpf_cnpj` inclui registros excluídos, e `phone` e `cell_phone` são NOT NULL. Não usar `ContactService::store`, que exige endereço.

**B5. A permissão de cada passo cruza módulos.** *(todos)*
- O Ganho carrega `crm.deals.edit` (ou um novo `crm.deals.win`), mas cria proposta (`documents.proposals.create`), usuário e talvez lançamentos (`finance.accounts_*.create`). Cancelar ou excluir a proposta muda o CRM e o Financeiro.
- Criar orçamento passa a exigir `documents.quotes.create` e também `crm.deals.create`.
- A ação que orquestra o fluxo precisa conferir as permissões secundárias (Gate ou `can()`). As novas permissões entram pelo par de migrations central + tenant (P-05). É preciso decidir se o papel Analista recebe as permissões de escrita do CRM, e remover `documents.billable_services.*` com uma migration de tenant, porque `TenantPermissionService::apply` só adiciona.
- Falta uma matriz papel × passo: vendedor, analista e financeiro.

**B6. Concorrência e idempotência do Ganho.** *(design, readiness, codebase)*
- Dois cards soltos ao mesmo tempo ou um clique duplo no "confirmar" criam duas propostas.
- Seguir o padrão do `ConvertQuoteToProposalAction`: `$tenant->run` → `DB::transaction` → `lockForUpdate` na oportunidade → conferir o status de novo dentro da transação.
- Para garantir no banco, usar `proposals.crm_deal_id UNIQUE NULL`, que aceita vários nulos e ocupa a vaga mesmo depois do soft delete. A violação vira um erro 422 em pt-BR.
- O arrastar não grava "ganho" antes da confirmação, e cancelar o modal devolve o card à coluna de origem.
- O servidor recusa o Ganho de uma oportunidade com orçamento sem `confirm_documentation_proposal=true`. Todo caminho até o Ganho (kanban, lista, edição em massa) passa pela mesma Action.

**B7. Reaproveitar em vez de reescrever.** *(zoom-out, codebase)* `ConvertQuoteToProposalAction` já faz quase tudo de que o Ganho precisa: trava, confere o status, chama `ProposalService::createFromQuote` e `CostItemsBuilder`, grava `fee_estimate.proposal_id` e despacha o job do PDF e o e-mail com `afterCommit`. A sugestão é **remover só a rota e o controller**, não a Action, e chamá-la a partir do Ganho. Também ficam: `AccountService::createAccount`, com a regra de arredondamento de `splitIntoInstallments` (hoje é `protected`, então precisa de um ponto de entrada público), e o `requires_modules` com `TenantService::canActivateModule`.

**B8. Há outros caminhos até a proposta além da conversão.** *(zoom-out, structural, codebase, readiness)*
- `AttachFeeEstimateToProposalAction` (rota `tenant.documents.fee-calculator`, "Vincular à proposta") liga a calculadora a uma proposta existente e também usa `BillableService`.
- A proposta manual (`ProposalService::create`, `TenantProposalController@store`) continua existindo, e o papel Parceiro tem `documents.proposals.create`.
- Logo, "proposta só via oportunidade ganha" não é um invariante do sistema. O vínculo proposta → oportunidade é anulável, e os ganchos só agem quando ele existe. O design precisa dizer isso claramente.

**B9. `financial_contact_id` anulável custa caro e talvez não seja preciso.** *(structural, design, codebase, readiness)*
- A coluna é NOT NULL e aponta para `financial_contacts`, e não para `contacts`. `StoreAccount*Request` a exige, e listagens, buscas, relatórios e `Contact::hasFinancialEntries*` assumem que ela está preenchida. Pela P-06, a migration original não pode ser editada, e o `down()` não consegue voltar ao NOT NULL depois que existirem nulos.
- Nos recebíveis, o contato da oportunidade já é conhecido: `resolveFinancialContactId` cria o `FinancialContact` sozinho. O problema real está nos pagáveis, porque emolumento e ITBI são devidos ao cartório (`Notary`) ou à prefeitura, que não são `Contact`.
- Alternativas: anulável só em pagáveis, ou um `FinancialContact` genérico "Cartório/Prefeitura" por cartório.

**B10. "Tipo de custo" quer dizer duas coisas.** *(structural, comprehension)* `ProposalCostItem.cost_type_id` aponta para o `CostType` de Documentações, e `account_*.cost_id` aponta para `costs` do Financeiro. O conceito também esquece o tipo `MANUAL` de `CostItemTypeEnum`. E no modo "ambos" o lado de receita e o de despesa precisam de categorias diferentes.

**B11. Contatos ligados a oportunidades podem ser apagados em silêncio.** *(readiness)* `Contact::hasRemainingRoles()` e `deleteIfOrphaned()` (`Contact.php:76-131`) não contam oportunidades. Este é um requisito para a feature do CRM.

**B12. Quanto custa remover o `BillableService`.** *(codebase)*
- São cerca de 45 arquivos e 185 ocorrências. Backend: model, service, controller, requests, `CreateQuoteAction`, `UpdateQuoteAction`, `AttachFeeEstimateToProposalAction`, `CostItemsBuilder`, `Quote::services()`, `Proposal`. Banco: factory, três migrations de tenant e permissões centrais. Frontend: `pages/tenant/documents/billable-services/**`, `ServicePicker.vue`, `QuoteForm.vue`, `AttachToProposal.vue`, tipos TS e o menu em `TenantLayout.vue`. Testes: `CatalogRequestTest`, `CatalogServiceTest`, `FeeCalculatorTest`, `QuoteFlowTest`. Docs: `database_dictionary.md`, `system_routes.md`, PRDs 00-03.
- Não existe mapeamento `BillableService` → `Service`.
- `services.description` é anulável, enquanto `service_description` era obrigatório.
- Fazer em **duas versões**: na versão N, parar de gravar, trocar o pivô por uma foto (`quote_items(quote_id, service_id NULL, name, amount)`, em centavos, P-04) e remover rotas e permissões. Na versão N+1, apagar as tabelas. Apagar na mesma versão torna o rollback impossível.
- Separar "unificar o catálogo" de "acabar com o recibo por serviço", para que a segunda parte possa ser recusada sozinha.

**B13. Observabilidade.** *(codebase, design, readiness, zoom-out)*
- Não há infraestrutura de auditoria. As passagens automáticas (proposta criada no Ganho, perda automática, lançamentos criados ou removidos) precisam de registro em `crm_deal_histories` com ator = sistema e o ID que disparou.
- O motivo automático da perda precisa ser um **código** (enum ou catálogo), não texto livre. Assim o filtro "perdidas por proposta" é uma query, e não um LIKE.
- `Log::` registra só a ação, o tenant e os IDs (oportunidade, orçamento, proposta, lançamentos). Para `QueryException`, só a classe e o SQLSTATE (P-08). A violação de unique em `cpf_cnpj` vazaria o CPF na mensagem. Os controllers atuais registram `getMessage()` (V8): não copiar.
- Antes de apagar parcelas, registrar quantidade, soma e IDs.
- Opcional e barato: um command idempotente de reconciliação que lista inconsistências: oportunidade ganha sem proposta, proposta cancelada com oportunidade aberta, lançamentos vinculados cuja soma difere dos itens.

**B14. O CRM e Documentações passam a depender um do outro.** *(design, structural)* O CRM chama Documentações no Ganho, e Documentações chama o CRM e o Financeiro ao cancelar. `app/Events` e `app/Listeners` não existem, e criá-los é uma pasta-base nova (P-10, precisa de aprovação). A recomendação é concentrar a orquestração em Actions numa pasta que já existe, por exemplo `app/Actions/DealProposal/` (`WinDealWithDocumentationProposalAction`, `CancelLinkedProposalAction`, `PostProposalFinancialEntriesAction`), as únicas classes que conhecem mais de um módulo. `ProposalService::update` e `delete` passam por elas quando existe vínculo.

### 2.3 Menores

- **C1.** As telas dizem "Ganho" e "Perdido" (P-11). O motivo automático aparece diferente do motivo manual, por exemplo com "(automático)", para não pesar contra o vendedor nos relatórios.
- **C2.** A dupla confirmação na exclusão é cerimônia. Melhor um diálogo só, com os números calculados no servidor ("N parcelas em aberto, R$ X, serão excluídas; M pagas, R$ Y, serão mantidas; nada é estornado") e a digitação do número da proposta.
- **C3.** O card travado mostra um ícone e um tooltip ("Gerenciado pela proposta nº 00012"), com link para a proposta e o caminho para desfazer um Ganho errado.
- **C4.** Ao orçar, usar como padrão o funil `is_default` e a primeira etapa dele.
- **C5.** Trocar o botão "Converter em proposta" por uma mensagem ("Propostas agora nascem do CRM: abra a oportunidade nº X"), em vez de só sumir com ele.
- **C6.** Uma "tela" de oportunidades perdidas por proposta é desnecessária (YAGNI): basta um filtro por motivo na listagem do CRM.
- **C7.** O comentário de `seed_crm_module_and_permissions.php:8-10` cita "P-14 / V-15", que não existem na constituição 1.0.0. Corrigir quando a feature do CRM mexer ali.
- **C8.** `lancamentos_e_parcelas.md:59` ainda lista `bank_account_out`, removido em `2026_10_28_100007`.
- **C9.** Carga e custo são desprezíveis: poucas linhas a mais por orçamento e QPS baixo. O custo real é de manutenção, com quatro módulos acoplados por ganchos. O único risco de contenção são travas longas se o Ganho fizer tudo numa transação (A7).
- **C10.** `ProposalCostItemCreatedMail` não pode disparar uma vez por item durante a criação em lote.

---

## 3. Metas × Não-metas

### Metas
- Todo orçamento gerado pela calculadora nasce ligado a uma oportunidade no funil, com o cliente resolvido para um `Contact` pelo CPF, sem duplicar nem sobrescrever o contato.
- Uma oportunidade com orçamento gera **uma única** proposta ao ser ganha, com confirmação explícita e garantia no banco.
- O vínculo oportunidade ↔ orçamento ↔ proposta ↔ lançamentos é rastreável nos dois sentidos, e cada passagem automática fica registrada.
- Cancelar ou excluir a proposta tem um efeito previsível e documentado sobre a oportunidade e sobre o Financeiro, sem quebrar o invariante das parcelas.
- O catálogo de serviços é um só (`services`). Orçamentos antigos continuam mostrando os mesmos valores no PDF.
- Planos, módulos e permissões ficam consistentes para os tenants existentes, por migration idempotente (P-05).

### Não-metas (confirmadas pelo autor)
- Reescrever a criação de proposta: o Ganho reaproveita `ConvertQuoteToProposalAction` e `ProposalService::createFromQuote`.
- Lançamentos financeiros dentro da transação do Ganho.
- Sincronizar os lançamentos quando um item de custo for editado depois de lançado: na primeira versão o sistema avisa ou bloqueia, sem propagar.
- Uma tela própria para oportunidades perdidas por proposta: um filtro basta.
- Migrar dados antigos (orçamentos abertos, propostas existentes, `BillableService`): só há dados de teste (decisões 10 e 12).
- Criar `app/Events` ou `app/Listeners` (é pasta-base nova, P-10).
- Proibir a proposta manual ou o "Vincular à proposta": os dois continuam, sem vínculo com o CRM (decisão 11).

---

## 4. Alternativas avaliadas

| # | Alternativa | A favor | Contra | Indicação dos revisores |
| --- | --- | --- | --- | --- |
| A | **Feature única** com os 4 pontos | Uma aprovação só | Spec enorme; qualquer ajuste reabre tudo; deploy arriscado em todos os bancos de tenant | Rejeitada pelo autor: aceitou a divisão em quatro features (seção 6.1) |
| B | **Dividir em 3 features** (catálogo → funil/proposta → financeiro), mais requisitos empurrados para a feature do CRM | Ordem de dependência clara; o funil sai sem lançamentos automáticos (o lançamento manual de hoje continua) | Mais pastas e revisões | Substituída pela divisão em quatro features (6.1), aceita pelo autor |
| C | Gatilho = **flag em uma `ServiceCategory`** (o conceito) | Flexível para vários tipos de serviço | Invariante "só uma" difícil no MySQL; campo novo na oportunidade; Ganho silencioso na categoria errada | Rejeitada pelo autor: o gatilho passa a ser "tem orçamento" (E) |
| D | Gatilho = **configuração única do tenant** apontando a categoria | A unicidade vem de graça | Ainda precisa do campo na oportunidade | Rejeitada pelo autor, junto com C |
| E | Gatilho = **flag no funil** ("funil de documentação") ou "a oportunidade tem orçamento" | Elimina o select no card e o invariante; o orçamento já escolhe o funil | Menos flexível para oportunidades sem orçamento | **Escolhida pelo autor**, na variante "a oportunidade tem orçamento" |
| F | Financeiro **mínimo**: um recebível pelo total ao cliente, com o contato da oportunidade, categoria e conta padrão do tenant, editável depois no Financeiro | Sem contato anulável; modal leve; menos risco | Não cobre o repasse ao cartório/prefeitura | Rejeitada pelo autor: não atende quem repassa ao cartório/prefeitura |
| G | Financeiro **completo** com padrões por tipo de item (configuração do tenant) e "confirmar padrões" | Atende empresas que recebem tudo e repassam | Matriz grande; contato anulável nos pagáveis | **Escolhida pelo autor** |
| H | **Ganho em dois passos** (atômico, depois "Gerar lançamentos" idempotente) | Isola falhas do Financeiro; respeita permissões; pode ser repetido | Um passo a mais para o usuário | **Aceita pelo autor** |
| I | Documentações **exige o CRM** no plano (com migration de planos e tenants) | Um caminho só de código | Muda o preço e o produto | **Aceita pelo autor** |
| J | Orçamento **sem oportunidade** quando o tenant não tem CRM | Não muda planos | Dois caminhos para sempre; contradiz remover a conversão | Evitar |
| K | **Foto `quote_items`** em vez de pivô vivo para `services` | Orçamentos antigos e futuros estáveis apesar de mudanças em `sell_value` e soft delete | Tabela a mais | **Recomendada** |
| L | Migrar `BillableService` → `Service` (com `price` → `sell_value`) em vez de descartar | Preserva histórico e catálogo | Precisa de categoria padrão e mapeamento | Rejeitada pelo autor: só há dados de teste, que podem ser descartados |

---

## 5. Glossário mínimo (proposto)

| Termo na tela (pt-BR) | Identificador | Significado |
| --- | --- | --- |
| Oportunidade | `CrmDeal` | Negócio no funil do CRM |
| Etapa do funil | `CrmStage` | Coluna do kanban. Não é a etapa da proposta |
| Ganho / Perdido | status da oportunidade | Estado final da oportunidade, separado da etapa |
| Orçamento | `Quote` | Resultado da calculadora enviado ao cliente; filho da oportunidade |
| Proposta de documentação | `Proposal` | Processo de documentação/financiamento. Não confundir com os "itens da proposta comercial" do rascunho do CRM, que devem ser renomeados |
| Etapa da proposta | `ProposalStage` | Linha do tempo da proposta |
| Proponente | `Applicant` | Pessoa física titular da proposta |
| Contato | `Contact` | Cadastro unificado (PF ou PJ) |
| Contato financeiro | `FinancialContact` | Contraparte de um lançamento; envolve um `Contact` |
| Tipo de custo (Documentações) | `CostType` | Não é o "custo" do Financeiro (`costs`) |

---

## 6. Decisões e preparação para os próximos passos

### 6.1 Divisão e ordem sugeridas

Os nomes são provisórios. O `NNN` é atribuído no `egm-draft` (convenções §15.2).

1. **`crm-funil-vendas`** (feature anterior, backend do CRM). Precisa sair com os requisitos da seção 6.2.
2. **`servicos-unificados`** (ponto 4). Remove `BillableService`, cria a foto `quote_items`, trata o `generates_receipt` e a dependência Documentações → Serviços, com a migration de planos e tenants. Não depende do CRM e pode correr em paralelo com o item 1.
3. **`proposta-no-funil`** (pontos 1 e 2 juntos). Os dois ficam na mesma feature de propósito: se o ponto 1 saísse antes e removesse a conversão, a `main` ficaria sem nenhum caminho de orçamento para proposta entre os dois merges. Sem lançamentos automáticos.
4. **`proposta-financeiro`** (ponto 3). Depende só do item 3. É a melhor candidata a adiar e a começar mínima (Alternativas F e H).

Dependências: 1 → 3 → 4, e 2 → 3.

### 6.2 Requisitos a levar para a feature do CRM (antes de ela ser Aprovada)

Pela convenção §15.5, mudar o `design.md` dela depois de Aprovada a devolve para revisão.

1. Ganho e Perdido como **status**, com uma regra clara de como o arrastar mapeia para eles (flag `is_won`/`is_lost` na etapa, ou uma área fixa).
2. A transição para Ganho exposta como Action ou método de service, não presa ao controller, e capaz de receber uma confirmação e de recusar a transição.
3. **Trava** como estado de primeira classe (`locked_at`, `locked_reason`), aplicada no service e na policy, com a lista do que um card travado ainda permite fazer.
4. Motivo de perda **estruturado**: catálogo ou enum com códigos de sistema (`proposal_canceled`, `proposal_deleted`) que o usuário não escolhe, e regra para "motivo obrigatório" em transições automáticas.
5. `crm_deal_histories` com ator do sistema (`user_id` anulável ou coluna `source`) e o ID que disparou a mudança.
6. O gatilho é "a oportunidade tem orçamento" (decisão do autor): o CRM expõe se a oportunidade tem orçamento vinculado. O select de tipo de serviço no card e a flag na `ServiceCategory` deixam de ser requisito desta integração.
7. A automação "Ganho → contas a receber" declarada como **não-meta**, ou desligada para oportunidades de documentação.
8. Origem de `total_value`: dos itens ou do orçamento, sem duas fontes de verdade.
9. Exclusão de oportunidade bloqueada quando há orçamento ou proposta vinculados. `Contact::hasRemainingRoles()` passa a contar oportunidades.
10. Funil e etapa padrão por tenant, criados por migration.
11. Permissões de escrita (`crm.deals.create/edit/delete`, gestão de funis e, se for o caso, `crm.deals.win`) pelo par de migrations (P-05), e a decisão sobre os padrões do papel Analista.

### 6.3 Decisões do autor

Tomadas em 2026-12-04, depois da revisão:

- **Divisão (6.3.1):** aceita a divisão em quatro features, na ordem da seção 6.1.
- **Gatilho (6.3.3):** a oportunidade gera proposta quando **tem orçamento**. A flag em `ServiceCategory` e o select de tipo de serviço no card saem do escopo da integração.
- **Cancelamento (6.3.4):** cancelar ou excluir uma proposta vinculada é **definitivo** (sem descancelar). Antes de confirmar, o usuário vê o que vai acontecer: a oportunidade vira Perdida com motivo automático, as parcelas em aberto são excluídas e as pagas ou recebidas ficam sinalizadas. A exclusão pede uma segunda confirmação.
- **Momento do Financeiro (6.3.6, parte):** Ganho em dois passos (Alternativa H). O modal do Ganho cria só a proposta, e o botão "Gerar lançamentos", separado, faz o Financeiro sem duplicar se for repetido. Quem preenche continua em aberto.

### 6.3b Demais decisões do autor

Tomadas em 2026-12-04, na segunda rodada (numeração original de 6.3):

2. **Módulos no plano:** Documentações passa a exigir o **CRM** (Alternativa I), com migration idempotente que corrige planos e tenants existentes e resolve `requires_modules` pelo slug. O **Financeiro não é exigido**: o botão "Gerar lançamentos" só aparece se o tenant tem o módulo. Proposta **Finalizada não pode ser excluída**.
5. **Financeiro no cancelamento:** o `total` do lançamento é reduzido ao valor já pago, a edição do lançamento fica travada e a linha mostra que a proposta foi cancelada. Isso impede que `rebuildOpenInstallments` recrie as parcelas excluídas.
6. **Quem gera os lançamentos:** quem tem a permissão de criar lançamento no Financeiro, qualquer que seja o cargo.
7. **Escopo do Financeiro:** matriz completa (Alternativa G): por item, a receber / a pagar / os dois / não lançar; lançamento único ou por item; com padrões por tipo de item configuráveis por tenant. A Alternativa F (só um recebível pelo total) foi rejeitada pelo autor: não atende empresas que recebem e repassam ao cartório ou à prefeitura.
8. **Orçamento vencido no Ganho:** avisa e exige recalcular o orçamento antes do Ganho. Oportunidade sem orçamento segue o fluxo normal, sem proposta.
9. **Contato PJ ou sem e-mail:** contato PJ bloqueia o Ganho com proposta (o proponente é pessoa física). Contato sem e-mail gera a proposta sem criar o usuário de acesso do cliente e sem o e-mail de boas-vindas.
10. **Dados antigos:** orçamentos abertos expiram como estão, sem oportunidade criada por migration; propostas existentes ficam sem vínculo.
11. **Caminhos paralelos:** a criação de proposta direto na tela e o "Vincular à proposta" (`AttachFeeEstimateToProposalAction`) continuam, sem vínculo com o CRM. Risco aceito: existe um caminho até a proposta que não passa pelo funil.
12. **`BillableService`:** removido sem migração nem tratamento de dados antigos. Segundo o autor, só há dados de teste, no ambiente de dev. O recibo por serviço deixa de existir. Fica para o `egm-draft` decidir se os itens do orçamento guardam uma cópia do nome e do valor da época, para que um `sell_value` alterado depois não mude o total de um orçamento já enviado.

### 6.4 Seções extras recomendadas para cada `design.md`

Além das seções obrigatórias da convenção §15.4, incluindo "Afastamentos de convenção":
- **Contrato com `crm-funil-vendas`:** tabela com cada requisito da seção 6.2 consumido e o nome da coluna ou da Action.
- **Diagrama de estados combinado:** oportunidade × proposta (inclusive soft delete) × lançamento, com quem dispara cada passagem e o que é irreversível.
- **Migração de dados e compatibilidade:** as decisões 6.3.10 a 6.3.12, a ordem de deploy (`migrate` central → `tenants:migrate` → sincronização de permissões, P-06) e o comportamento de tenants no meio do deploy. Todo backfill é idempotente, usa query builder (não modelos do Spatie, V6) e tem `down()` que remove só o que criou.
- **Permissões e módulos:** mapa rota → permissão (P-07), novas permissões por migration (P-05), `requires_modules` resolvido pelo slug e a correção dos planos e tenants que já existem.
- **Transações e efeitos colaterais:** o que fica na transação, e o que roda com `afterCommit` (job do PDF, e-mails) ou depois do commit (arquivos, P-03).
- **Observabilidade:** histórico, códigos de motivo, formato do `Log::` (P-08) e o command de reconciliação, se aprovado.
- **Remoções:** inventário de arquivos, rotas, permissões, tabelas e testes removidos (seção B12) e o que acontece com links e favoritos antigos.

### 6.5 Testes mínimos (P-09)

- Ganho idempotente: a segunda chamada lança exceção de domínio e existe só uma proposta.
- Resolução de contato: o existente fica intacto, o excluído é restaurado, o novo é criado.
- Cancelar e excluir: só as parcelas em aberto somem, o saldo não muda, o lançamento fica marcado e a oportunidade vira Perdida com o código certo.
- Descancelar, conforme a decisão 6.3.4.
- Combinações de plano com e sem Serviços, CRM e Financeiro.
- Migrations idempotentes, rodando duas vezes.
- Isolamento entre o tenant A e o tenant B no fluxo oportunidade → proposta (próximo passo declarado na constituição §4).
- `Mail::assertQueued`, e nada enfileirado quando há rollback.

### 6.6 Documentos afetados (cada um só muda com pedido explícito, D-02)

- `docs/modulos/crm/overview.md`: vira um ponteiro para a spec do CRM ou é reescrito na conclusão. Tirar a automação Ganho → recebível e renomear "itens da proposta comercial".
- `docs/modulos/financeiro/lancamentos_e_parcelas.md`: origem do lançamento, estado cancelado, exceção à regra 3 e contato anulável, se for mantido.
- `docs/modulos/cadastros/catalogo.md`: catálogo único de serviços (ponto 4); avaliar trocar a cascata de exclusão de categoria para restrict.
- `docs/modulos/cadastros/contatos_unificados.md`: resolução por CPF a partir do orçamento e da oportunidade; contato → proponente.
- Documentações: não existe `docs/modulos/documentacoes/`. O módulo vive em `docs/prd/02-propostas.md`, `docs/prd/03-calculadora-emolumentos.md`, `docs/arquitetura/database_dictionary.md` e `docs/arquitetura/system_routes.md`. É preciso decidir se esses arquivos são atualizados ou se um doc de módulo é criado (pedido explícito).

**Próximo passo:** todas as decisões de 6.3 e 6.3b foram tomadas e a divisão 6.1 foi aceita. Com isso, a feature do CRM incorpora a seção 6.2, e o `egm-draft` pode rodar para a primeira feature da integração, que pela ordem é `servicos-unificados`.
