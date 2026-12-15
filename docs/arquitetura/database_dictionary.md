# Detalhamento Técnico dos Módulos Principais (Sistema PNET)

Este documento detalha o funcionamento técnico, a modelagem de banco de dados e as regras de implementação dos módulos de **Cadastros**, **Catálogo**, **Financeiro**, **Drive (Documentos)** e **Documentações** (cadastros auxiliares, propostas e calculadora de emolumentos), além das tabelas de **senha dos usuários do tenant**, da aplicação atual.

---

## 1. Módulo de Cadastros Básicos (Registrations)

O sistema utiliza um modelo de dados de **Contatos Unificados** com especializações por tabelas relacionadas de um para um (1:1).

### 1.1. Modelagem do Banco de Dados
```mermaid
erDiagram
    CONTACTS ||--o| CLIENTS : "especializa (1:1)"
    CONTACTS ||--o| SUPPLIERS : "especializa (1:1)"
    CONTACTS ||--o| EMPLOYEES : "especializa (1:1)"
    CONTACTS ||--o| APPLICANTS : "especializa (1:1)"
    CONTACTS ||--o| SELLERS : "especializa (1:1)"
    CONTACTS ||--o| ADDRESSES : "possui (1:1)"
    
    CONTACTS {
        id bigint PK
        type string "Tipo (Física/Jurídica)"
        name_corporatereason string "Nome ou Razão Social"
        fantasy_name string "Nome Fantasia (opcional)"
        cpf_cnpj string "Documento único"
        email string
        phone string "Telefone Fixo"
        cell_phone string "Telefone Celular"
    }

    ADDRESSES {
        id bigint PK
        contact_id bigint FK
        zip_code string
        street string
        number string
        complement string "Opcional"
        neighborhood string
        city string
        state string
    }

    CLIENTS {
        id bigint PK
        contact_id bigint FK
    }

    SUPPLIERS {
        id bigint PK
        contact_id bigint FK
        responsible_person string "Pessoa de contato"
        description text "Descrição do fornecimento"
        supply_category string "Categoria de insumos"
    }

    EMPLOYEES {
        id bigint PK
        contact_id bigint FK
        rg string
        birth_date date
        position string "Cargo"
        salary integer "Salário em centavos"
        hire_date date "Data de Admissão"
    }

    APPLICANTS {
        id bigint PK
        contact_id bigint FK "Único"
        user_id bigint FK "Usuário com cargo Cliente (opcional)"
    }

    SELLERS {
        id bigint PK
        contact_id bigint FK "Único"
        user_id bigint FK "Opcional"
    }
```

### 1.2. Regras e Endpoints de Cadastros
*   **Contatos Duplicados:** O sistema realiza a busca automática de contatos já cadastrados via endpoint `get-contact-by-cpf-cnpj/{cpf_cnpj}` para evitar duplicidade de registros entre os papéis (ex: um Funcionário ou Fornecedor que também é Cliente).
*   **Proponentes e Vendedores do imóvel:** `applicants` e `sellers` são papéis do mesmo hub `contacts`, usados pelo módulo de Propostas (ver seção 5). A antiga tabela `proponents` foi removida. Os campos completos estão na seção 5.2.
*   **Permissões de Acesso:** O acesso é controlado individualmente por ações via middlewares de permissão (ex: `permission:registrations.clients.create`, `permission:registrations.suppliers.edit`).

---

## 2. Módulo de Catálogo (Produtos e Serviços)

O catálogo é separado entre bens físicos (Produtos) com controle de estoque e serviços prestados com duração de tempo.

### 2.1. Categoria e Cadastro de Produtos (`products`)
*   **Categorias (`product_categories`):** Possui `name` e `status` (ativo/inativo).
*   **Produtos (`products`):**
    *   `product_category_id` (vínculo obrigatório).
    *   `name`, `sku` (código único de controle de estoque) e `barcode` (código de barras). O par `[sku, barcode]` é único no banco de dados.
    *   `cost_value` e `sell_value` (armazenados como inteiros para evitar problemas de ponto flutuante em centavos).
    *   `manage_stock` (booleano): Define se o sistema deve decrementar o estoque nas saídas.
    *   `current_stock` e `min_stock` (estoque atual e mínimo para alertas).
    *   `unit_of_measure` (Unidade de medida - ex: UN, KG, LT).
    *   `status` (ativo/inativo).

### 2.2. Categoria e Cadastro de Serviços (`services`)
*   **Categorias (`service_categories`):** Possui `name` e `status`.
*   **Serviços (`services`):**
    *   `service_category_id` (vínculo obrigatório).
    *   `name` e `sku` (código único do serviço).
    *   `cost_value` e `sell_value` (valor de custo interno e valor cobrado ao cliente final).
    *   `fees` (taxas ou tributação associada ao serviço).
    *   `duration` (duração estimada em minutos).
    *   `status` (ativo/inativo).
    *   Usa soft delete.
*   **Uso em Documentações:** é o catálogo de serviços do orçamento e do "Vincular à proposta" da calculadora de emolumentos (seção 5.3), com o `sell_value` como preço de tabela. Um serviço **disponível** é ativo (`status = true`) e não excluído (`Service::scopeAvailable()` / `Service::isAvailable()`). Só os disponíveis podem ser escolhidos. Um serviço que ficou indisponível continua no orçamento que já o tinha, mas bloqueia a conversão desse orçamento em proposta. Por isso o módulo `documents` exige o módulo `services` (`modules.requires_modules`).

---

## 3. Módulo Financeiro (Finance)

Estrutura altamente integrada baseada em um plano de contas e parcelamentos polimórficos.

### 3.1. Contas Bancárias (`bank_accounts`)
Registra as contas correntes ou caixas internos do tenant para movimentações.
*   Campos: `name`, `bank`, `agency`, `account_number`, `account_type` (ex: Poupança, Corrente), `initial_balance` (saldo inicial de abertura) e `current_balance` (saldo conciliado atual).
*   As contas podem ser marcadas como `main_account` (conta padrão para transações) e devem ser ativas (`active = 1`).
*   A combinação `[bank, agency, account_number]` é única por tenant.

### 3.2. Plano de Contas (`financial_categories` & `financial_subcategories`)
*   **Categorias Financeiras:** Agrupadores que possuem `name`, `type` (Receita/Despesa) e `active`.
*   **Subcategorias Financeiras:** Nível secundário de classificação vinculado de forma obrigatória a uma categoria mãe.

### 3.3. Contas a Pagar (`account_payables`) e Contas a Receber (`account_receivables`)
Ambas as tabelas compartilham exatamente a mesma estrutura física, porém registram fluxos opostos (saídas e entradas).
*   **Campos de Relacionamento:**
    *   `financial_category_id` & `financial_subcategory_id` (Classificação no DRE/Fluxo de caixa).
    *   `bank_account_id` (Conta padrão associada).
    *   `financial_contact_id` (Vínculo com o Cliente/Fornecedor do financeiro).
    *   `cost_id` (Vínculo com `cost_types`, o cadastro de Tipos de Custo. A tabela se chamava `costs` e foi renomeada, com a coluna `type` virando `name`; o nome da FK foi mantido).
*   **Campos de Controle:**
    *   `description` (texto descritivo da despesa/receita).
    *   `total` (valor total do título).
    *   `payment_method` (forma de pagamento - ex: PIX, Boleto, Cartão).
    *   `payment_condition` (condição - ex: À Vista, Parcelado).
    *   `total_installments` (quantidade total de parcelas geradas).
    *   `receipt` (caminho do anexo de comprovante ou nota fiscal).

### 3.4. Parcelamentos Polimórficos (`installments`)
Em vez de duplicar a lógica de parcelamento para Contas a Pagar e Contas a Receber, o sistema utiliza uma relação polimórfica (`morphs`).

```mermaid
erDiagram
    ACCOUNT_PAYABLES ||--o{ INSTALLMENTS : "installmentable"
    ACCOUNT_RECEIVABLES ||--o{ INSTALLMENTS : "installmentable"
    
    INSTALLMENTS {
        id bigint PK
        installmentable_type string "App\\Models\\AccountPayable ou AccountReceivable"
        installmentable_id bigint FK
        installment_number integer "Número da parcela (ex: 1, 2, 3...)"
        value integer "Valor da parcela em centavos"
        due_date date "Data de vencimento"
        payment_date date "Data do pagamento real (nulo se pendente)"
        status string "Status da parcela (Pendente, Pago, Atrasado, etc.)"
    }
```

*   **Fluxo de Caixa (`TenantCashFlowController`):** A leitura do fluxo de caixa diário/mensal é consolidada analisando diretamente as datas de vencimento (`due_date`) e pagamento (`payment_date`) da tabela `installments`, e não dos cabeçalhos das contas.
*   **Fluxo de Gastos (`TenantSpendingFlowController`):** Consolida saídas financeiras atreladas a `account_payables` e permite a exportação do relatório financeiro consolidado em PDF.

---

## 4. Módulo de Gestão de Documentos (Drive)

O sistema de arquivos gerencia a organização física e lógica de documentos, contendo pastas dinâmicas, controle de permissões por usuário (ACL) e auditoria de ações de download/upload.

### 4.1. Modelagem do Banco de Dados
```mermaid
erDiagram
    DRIVE_FOLDERS ||--o{ DRIVE_FOLDERS : "parent_id"
    DRIVE_FOLDERS ||--o{ DRIVES : "contém (1:N)"
    DRIVES ||--o{ DRIVE_PERMISSIONS : "restringe (1:N)"
    DRIVES ||--o{ DRIVE_LOGS : "audita (1:N)"
    
    DRIVE_FOLDERS {
        id bigint PK
        parent_id bigint FK "Auto-relacionamento"
        name string
        created_by bigint FK
    }

    DRIVES {
        id bigint PK
        drive_folder_id bigint FK "Opcional"
        name string
        path string "Caminho lógico real no storage"
        extension string
        size bigint "Tamanho do arquivo em bytes"
        created_by bigint FK
    }

    DRIVE_PERMISSIONS {
        id bigint PK
        drive_id bigint FK
        user_id bigint FK
        can_edit boolean
    }

    DRIVE_LOGS {
        id bigint PK
        user_id bigint FK
        drive_id bigint FK "Opcional"
        action string "upload/download/deleted/restored"
        ip_address string
    }
```

### 4.2. Regras e Endpoints de Documentos
*   **Isolamento Físico de Storage:** Arquivos são salvos em subdiretórios baseados no ID do Tenant para evitar o compartilhamento não autorizado de arquivos físicos.
*   **Controle de Acesso ACL:** Ao realizar download, a rota `/drive/{id}/download` executa um check de segurança na tabela `drive_permissions`. Se o usuário atual não for o criador do arquivo (`created_by`) e não possuir uma flag ativa na tabela de permissões, o download é abortado com erro HTTP `403`.
*   **Auditoria de Arquivos:** Todo upload, download ou deleção lógica insere um log na tabela `drive_logs` com fins de segurança e rastreamento.


---

## 5. Módulo Documentações (Cadastros auxiliares, Propostas, Calculadora, Protocolos e Relatórios)

Grupo "Documentações" do menu, implementado a partir dos PRDs em `docs/prd/`. Todas as tabelas vivem no **banco do tenant**. Valores em dinheiro são `unsignedBigInteger` em **centavos**; percentuais de ITBI são `decimal(7,4)`.

### 5.1. Cadastros auxiliares

Todos usam `softDeletes`. Excluir um cadastro em uso não quebra os registros que apontam para ele: as relações carregam o item com `withTrashed()`, e a listagem mostra a contagem de uso (`in_use_count`). Itens excluídos podem ser restaurados.

| Tabela | Campos principais | Observações |
| :--- | :--- | :--- |
| `banks` | `name` (único) | Usado por propostas e orçamentos. Lista inicial criada pela migration `seed_documents_catalogs`. |
| `notaries` | `name`, endereço (`zip_code`, `street`, `number`, `complement`, `neighborhood`, `city`, `state`), `reference_point`, `business_hours` | Usado nas linhas de custo da proposta. |
| `contract_types` | `name` (único), `requires_financing` | Criado com os ids do sistema de origem pela migration `seed_documents_catalogs`. O id padrão do orçamento convertido vem de `config('proposals.default_contract_type_id')`. |
| `cost_types` | `name`, `requires_notary`, `receipt_type` (`general` / `advisory` / `courier`) | Antiga `costs` do financeiro, renomeada. Compartilhada entre o Financeiro e as Propostas. Tipos iniciais criados pela migration `seed_documents_catalogs`. |
| `property_types` | `name` (único), `shows_number`, `shows_complement`, `requires_development`, `shows_unit`, `shows_block` | As flags controlam os campos do imóvel na proposta. |
| `developments` | `name` (único) | Empreendimentos. |
| `stages` | `bank_id`, `order`, `name`, `has_date`, `date_required`, `has_upload`, `upload_required`, `title_required`, `notes_required`, `completion_deadline_hours`, `alert_deadline_hours`, `shows_property_data`, `shows_registry_protocol` | Etapas da timeline, reordenáveis. As 8 etapas padrão são criadas pela migration `seed_documents_catalogs`, só quando o catálogo está vazio, e formam a timeline padrão. `bank_id` nullable (FK `banks`, `restrictOnDelete`) separa as timelines ([PRD 06](../prd/06-timelines-por-banco.md)) — `NULL` = timeline padrão do sistema, preenchido = timeline personalizada do banco (imutável após a criação). `order` é único entre as etapas ativas da mesma timeline (índice `(bank_id, order)`). |

### 5.2. Propostas

```mermaid
erDiagram
    PROPOSALS }o--|| BANKS : "bank_id"
    PROPOSALS }o--|| CONTRACT_TYPES : "contract_type_id"
    PROPOSALS ||--o| PROPOSAL_PROPERTIES : "imóvel (1:1)"
    PROPOSALS }o--o{ APPLICANTS : "applicant_proposal"
    PROPOSALS }o--o{ SELLERS : "proposal_seller"
    PROPOSALS }o--o{ USERS : "proposal_partner (parceiros)"
    PROPOSALS ||--o{ PROPOSAL_STAGES : "timeline"
    PROPOSALS ||--o{ PROPOSAL_DOCUMENTS : "documentos"
    PROPOSALS ||--o{ PROPOSAL_COST_ITEMS : "pagamentos e taxas"
    PROPOSALS ||--o{ RECEIPTS : "recibos"
    PROPOSALS ||--o| FEE_ESTIMATES : "emolumento vinculado"
    PROPOSALS |o--o{ REGISTRY_PROTOCOLS : "protocolos de registro"
    PROPOSAL_STAGES }o--|| STAGES : "stage_id"
    STAGES }o--o| BANKS : "bank_id"
    APPLICANTS ||--o| HOLDER_BANK_ACCOUNTS : "accountable (morph)"
    SELLERS ||--o| HOLDER_BANK_ACCOUNTS : "accountable (morph)"
```

*   **`proposals`:** `creator_id`, `analyst_id` (opcional: fica vazio até alguém da equipe assumir a proposta e aparece como "Não definido"; na conversão de orçamento, é quem converteu), `bank_id`, `contract_type_id`, `status` (`new`, `in_progress`, `awaiting_property`, `canceled`, `finished`, `restricted`), `amortization_table`, `property_condition`, valores em centavos (`purchase_value`, `down_payment_value`, `financing_value`, `expenses_value`, `subsidy_value`, `financed_value`, `intended_installment_value`, `fgts_value`, `documentation_fee_to_finance`, `declared_income`), flags (`uses_fgts`, `is_first_financing`, `finance_documentation_fee`, `declares_income_tax`, `has_other_property`), `payment_term`, previsão de entrega (`expected_delivery_month` / `expected_delivery_year`), motivos (`cancellation_reason`, `restriction_reason`), observações em texto, `particularities` e `finished_at`. Usa soft delete. O número exibido é o id com 5 dígitos.
*   **`applicants`:** proponente sobre `contacts` (`contact_id` único), com `user_id` (usuário com cargo **Cliente**, criado no primeiro cadastro), `birth_date`, `marital_status`, `profession`, `family_income`, `declared_income`, `declares_income_tax`, `income_tax_notes`, `by_power_of_attorney`. O proponente é reaproveitado pelo CPF.
*   **`sellers`:** vendedor do imóvel sobre `contacts` (PF ou PJ), com `user_id`, `creator_id` e os mesmos dados de renda e estado civil.
*   **`holder_bank_accounts`:** conta bancária do proponente ou vendedor (`morphs('accountable')`, uma por titular), com `bank_name`, `account_type` (0 = poupança, 1 = corrente), `branch`, `number`, `notes`. É separada de `bank_accounts`, que pertence ao financeiro.
*   **`proposal_properties`:** imóvel da proposta (1:1), com `property_type_id`, `development_id`, `address`, `number`, `complement`, `block`, `unit`.
*   **`proposal_stages`:** cópia das etapas para a proposta, com `position`, `is_current`, `started_at`, `completed_at`, `date`, `notes` e `proposal_document_id` (anexo da etapa). A cópia vem da timeline do banco da proposta quando ele tem etapas ativas, senão da timeline padrão ([PRD 06](../prd/06-timelines-por-banco.md)); trocar o banco antes de iniciar o acompanhamento recria a cópia, e "Restaurar acompanhamento" usa a timeline do banco atual.
*   **`proposal_documents`:** arquivos da proposta, com `owner` (`buyer`, `seller`, `property`, `stage`, `general`), `documentable` (morph opcional: proponente ou vendedor), `proposal_stage_id`, `type` (enum `DocumentType`), `title`, `disk`, `path`, `original_name`, `mime_type`, `size` e `uploaded_by`.
*   **`proposal_cost_items`:** linhas de pagamentos e taxas, com `type` (`emolument`, `extra_fee`, `service`, `itbi`, `manual`), `amount`, `description`, `extra_fee_description`, `service_description`, `cost_type_id`, `notary_id`, `date`, `notes`, `bill_path` (boleto) e `proof_path` (comprovante). Só as linhas `manual` podem ser removidas, e só elas geram recibo vinculado, quando o tipo de custo tem `receipt_type`.
*   **`receipts`:** recibos, com `type` (`general`, `advisory`, `courier`), `proposal_cost_item_id` (opcional), `name`, `document`, `registration_number`, `notary_name` (cópia do nome no momento da emissão), `total_spent`, `amount_deposited`, `date`.

### 5.3. Calculadora de Emolumentos e Orçamentos

*   **`itbi_municipalities`:** municípios com ITBI configurado, com `name`, `state`, `ibge_code` (único), `module` (`financed_cap`, `value_brackets`, `first_property_rate`, `standard`) e `full_rate`. Trocar o módulo apaga os parâmetros do módulo anterior.
*   **`itbi_rates`:** alíquotas do município (1:1), com `own_funds_rate`, `financed_rate`, `financed_cap_amount`, `first_property_financed_rate`, `other_property_financed_rate`.
*   **`itbi_brackets`:** faixas de valor (módulo `value_brackets`), com `min_value`, `max_value`, `rate`, `discount_amount`, sem sobreposição entre faixas.
*   **`fee_calculations`:** registro do resultado de um cálculo (id **UUID**), com `user_id`, `type`, `state`, `municipality_ibge_code`, `municipality_name`, `input` (json), `api_result` (json com a resposta bruta da API, em reais, convertida para centavos na leitura por `RegistryFeeResult`), `fees_total`, `itbi_amount` e `expires_at`. Fica no servidor, e o navegador só carrega o id. Expira em 7 dias e é limpo pelo comando `fee-calculations:prune`.
*   **`quotes`:** orçamento, com `created_by`, dados do cliente (`name`, `cpf`, `email`, `phone`, `profession`, `marital_status`) e `bank_id`. Usa soft delete. O status (`open`, `expired`, `converted`) é calculado a partir de `fee_estimates`.
*   **`quote_service`:** serviços do orçamento (`quote_id`, `service_id` → `services`), com o valor negociado (`amount`, centavos). O par (`quote_id`, `service_id`) é único. O nome e a descrição vêm do serviço atual, inclusive excluído; o valor fica congelado no pivô.
*   **`fee_estimates`:** registro permanente do cálculo vinculado a um orçamento (`quote_id`, único) e/ou a uma proposta (`proposal_id`, único), com `type`, `state`, `municipality_name`, `valid_until` (nulo quando vinculado direto à proposta), `api_result`, `fees_total`, `itbi_amount`. Uma proposta só pode ter um emolumento vinculado.

### 5.4. Protocolos de Registro e Relatórios

*   **`registry_protocols`:** protocolo de registro do imóvel no cartório, com `proposal_id` (opcional; FK com `nullOnDelete`, então apagar a proposta de vez deixa o protocolo sem vínculo, e excluir com soft delete mantém o vínculo), `protocol_number` (até 50 caracteres), `buyer_name`, `seller_name` (opcional), `entered_at`, `exited_at` (opcional, `null` quando vazio) e `position` (enum `RegistryProtocolPosition`: 1 = Em registro PG, 2 = Em análise, 3 = Exigência, 4 = Em pagamento do banco, os mesmos inteiros do sistema de origem, e 5 = Concluído, que não existe no sistema de origem). Usa soft delete, sem restauração pela tela. Índices em `protocol_number`, `position` e `entered_at`.
    *   O número do protocolo é **único entre os protocolos ativos**, regra validada no Form Request. O índice do banco não é `unique` para que um protocolo excluído por engano possa ser cadastrado de novo com o mesmo número.
    *   "Em pagamento do banco" e "Concluído" são as posições **encerradas**: somem da aba "Em aberto" e aparecem em "Encerrados".
    *   Comprador e vendedor são gravados como texto, preenchidos a partir dos proponentes e vendedores da proposta, e não acompanham mudanças posteriores dela.
    *   A proposta tem `registryProtocols()` (mais recentes primeiro) e `latestRegistryProtocol()` (maior `entered_at`, com desempate pelo `id`). O mais recente aparece na timeline, nas etapas com `stages.shows_registry_protocol`.
*   **Relatório de propostas finalizadas:** não tem tabela própria. Lê `proposals` com `status = finished`, ignorando as excluídas. A etapa final é `Proposal::finalStage()` (a `proposal_stages` de maior `position`) e o documento dela vem de `proposal_stages.proposal_document_id`. A data de finalização é `COALESCE(data da etapa final, DATE(finished_at))`, calculada no banco para filtrar e ordenar.

### 5.5. Regras técnicas
*   **Arquivos:** documentos, boletos e comprovantes ficam no disco `config('bucket.disk')`, sob `proposals/{id}`, com limite de upload em `config('bucket.proposal_document_max_kb')`. O arquivo só é removido do disco depois do commit.
*   **API de emolumentos:** cliente `RegistryFeeApiClient` (configurado em `config/services.php`, chave `registry_fee_calculator`). Os valores são enviados em reais inteiros e a resposta é convertida para centavos. O ITBI é calculado localmente (`ItbiCalculator`) antes da chamada à API.
*   **Municípios:** lista do IBGE (`IbgeLocalityClient`), em cache por UF.
*   **E-mails e PDFs:** todos os e-mails vão para a fila e só saem após o commit. Os PDFs são gerados com dompdf. O e-mail do orçamento leva o PDF anexado, gerado no momento do envio. Na conversão em proposta, o job `AttachQuotePdfToProposal` anexa o PDF aos documentos da proposta.
*   **Agendamentos:** `proposals:alert-overdue-stages` (dias úteis, às 07:00), `fee-calculations:prune` (diário) e `reports:prune-zips` (de hora em hora).
*   **ZIP do relatório:** gerado com `ZipArchive`, a partir do disco privado de cada documento, num arquivo temporário em `storage/app/tmp`. Até `config('reports.zip_sync_limit')` documentos (50) o ZIP volta na própria resposta. Acima disso, até `config('reports.zip_max_files')` (500), o job `BuildFinishedProposalsZipJob` grava o ZIP em `reports/{id do usuário}/` no disco `config('bucket.disk')` e envia por e-mail um link assinado válido por `config('reports.zip_link_ttl_hours')` horas (24). Arquivos ausentes no disco ficam listados num `LEIA-ME.txt` dentro do ZIP. O comando `reports:prune-zips` (de hora em hora) apaga os ZIPs da fila cujo link já expirou e os temporários abandonados em `storage/app/tmp`.

---

## 6. Senhas dos Usuários do Tenant

Os links de definição e redefinição de senha são gerados e conferidos no **banco do tenant** pelo `TenantPasswordService`. As rotas de senha do Fortify não são usadas, porque rodam sem tenancy e apontariam para o banco central. Há duas tabelas com a mesma estrutura, uma por tipo de link, para que a validade maior de um nunca se estenda ao outro:

| Tabela | Broker (`config/auth.php`) | Uso | Validade |
| :--- | :--- | :--- | :--- |
| `password_reset_tokens` | `users` | Link de "esqueci a senha" | 60 minutos |
| `password_set_tokens` | `welcome` | Link do e-mail de boas-vindas (proponente cadastrado numa proposta) | 72 horas (`AUTH_WELCOME_TOKEN_EXPIRE`, em minutos) |

*   **Campos (nas duas tabelas):** `email` (chave primária), `token` (hash do token enviado no link) e `created_at` (base do cálculo da validade).
*   **Uso único:** quando a senha é definida por qualquer um dos links, os tokens pendentes das duas tabelas para aquele e-mail são apagados.
*   **Broker criado na hora:** o service monta um broker novo a cada uso, dentro de `$tenant->run()`, porque o broker guarda a conexão de banco de quando foi criado.


---

## 7. Módulo CRM (Funil de Vendas)

Criado pela [`specs/002-crm-funil-vendas`](../../specs/002-crm-funil-vendas/). Todas as tabelas vivem no **banco do tenant**. Valores em dinheiro são `unsignedBigInteger` em **centavos**. As regras de negócio estão em [`docs/modulos/crm/overview.md`](../modulos/crm/overview.md).

| Tabela | Campos principais | Observações |
| :--- | :--- | :--- |
| `crm_pipelines` | `name` (100), `code` (50, opcional, único), `is_default`, `is_active` | Funis. O "Funil padrão" (`code = default`) é criado pela migration `seed_crm_defaults`. Sempre há um padrão, que não pode ser excluído nem desativado. |
| `crm_stages` | `crm_pipeline_id` (FK `restrict`), `name` (100), `order` (smallint), `probability` (0 a 100), `color` (hex, 7), `is_active` | Etapas do funil. Índice `(crm_pipeline_id, order)`. As quatro etapas do funil padrão vêm da `seed_crm_defaults`. |
| `crm_loss_reasons` | `code` (50, opcional, único), `name` (100), `is_system`, `is_active` | Motivos de perda. Seis criados pela `seed_crm_defaults`: `price`, `competitor`, `deadline`, `withdrawal` (do usuário) e `proposal_canceled`, `proposal_deleted` (de sistema). |
| `crm_deals` | `user_id` (dono), `contact_id`, `crm_pipeline_id`, `crm_stage_id`, `title` (150), `priority` (`low`/`medium`/`high`), `expected_close_date`, `total_value`, `status` (`open`/`won`/`lost`), `won_at`, `lost_at`, `crm_loss_reason_id`, `lost_note` (500), `locked_at`, `locked_reason` (255) | Oportunidades. Todas as FKs são `restrict`. Usa soft delete. Índices `(crm_pipeline_id, status)` e `(user_id, status)`. `total_value` é gravado só pelo `CrmDealService::recalculateTotal`. |
| `crm_deal_items` | `crm_deal_id` (FK `cascade`), `item_type` (`product`/`service`/`custom`), `product_id` e `service_id` (FK `nullOnDelete`), `name` (150), `unit_price`, `quantity` (`decimal(7,2)`), `discount`, `total_price` | Itens da oportunidade. Guardam cópia do nome e do preço. `total_price` = `MoneyHelper::lineGross(quantity, unit_price)` − `discount`. |
| `crm_activities` | `crm_deal_id` (FK `cascade`), `user_id` (autor, FK `restrict`), `type` (`call`/`meeting`/`email`/`task`/`note`), `description`, `due_date`, `completed_at` | Linha do tempo da oportunidade. Usa soft delete. |
| `crm_deal_histories` | `crm_deal_id` (FK `cascade`), `event` (30), `source` (`user`/`system`), `user_id` (FK `nullOnDelete`), `from_value`, `to_value` (255), `loss_reason_code`, `loss_reason_name`, `trigger_type`, `trigger_id`, `created_at` | Histórico (só inserção, sem `updated_at`). Eventos de `CrmDealHistoryEventEnum`: `created`, `stage_changed`, `pipeline_changed`, `won`, `lost`, `reopened`, `owner_changed`, `locked`, `deleted`. Os valores guardam o texto da época (nomes de etapa, funil, dono e a cópia do motivo). Índice `(crm_deal_id, created_at)`. |

*   **`contacts`:** sem mudança de schema. O CRM cria contatos pelo cadastro rápido (`ContactService::storeQuick`), sem papel de cliente, fornecedor ou funcionário, e `Contact::hasRemainingRoles()` passa a contar as oportunidades não excluídas.
*   **Permissões:** a migration central `seed_crm_write_permissions` insere 13 permissões `crm.*`, que com `crm.deals.view` e `crm.pipelines.view` somam 15. A migration de tenant `sync_crm_write_permissions` as sincroniza conforme o plano e aplica os padrões de cargo.
