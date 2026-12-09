# Relatório de drift: 001-servicos-unificados

Data: 2026-12-09 · Branch `feature/001-servicos-unificados` (HEAD `7117ac5`) · Alvos: `specs/001-servicos-unificados/` e `docs/modulos/cadastros/` (convenções §15.8). O código foi comparado com `git diff main...HEAD`. Os relatórios em `reviews/` são histórico de revisão, não design, e ficaram fora da análise.

## design.md

- **`ServicePicker.vue`: a caixa "Selecionar todos" fica desabilitada quando não há serviço disponível** (`:disabled="!available.length"`). O design manda o seletor ficar igual e diz que a única mudança visível é o selo "inativo" (Contrato com o frontend, item 32, P-13). Isso é uma mudança visual não prevista, no estado sem serviços disponíveis. A saída é remover o `disabled` ou registrar a mudança no design via `egm-resolve`.
- **`ServicePicker.vue`: o `toggle()` fecha a edição do valor quando o serviço é desmarcado** (`editing.value = null`). O design não descreve essa regra (item 32). O efeito é só interno: sem ela, o campo de valor de um serviço que sumiu da lista ficaria "em edição".
- **Referências de linha desatualizadas em "Permissões (P-07)":** as rotas de orçamento estão hoje em `routes/tenant.php:332-341`, e não em 333-342. As do "Vincular à proposta" estão em 328-329, e não em 329-330. Elas andaram uma linha para cima com a remoção do `use TenantBillableServiceController`. As permissões são as que o design descreve.
- **Item 39 (documentação) ainda não feito.** Os documentos descritivos ainda descrevem o cadastro antigo e não citam `quote_service`. Contagem de linhas com `billable` ou "cobrável" em cada um:

  | Documento | Linhas |
  | --- | --- |
  | `docs/arquitetura/database_dictionary.md` | 3 |
  | `docs/arquitetura/system_routes.md` | 8 |
  | `docs/arquitetura/project_overview.md` | 1 |
  | `docs/prd/00-visao-geral.md` | 9 |
  | `docs/prd/01-cadastros.md` | 18 |
  | `docs/prd/02-propostas.md` | 8 |
  | `docs/prd/03-calculadora-emolumentos.md` | 20 |

  `docs/modulos/cadastros/catalogo.md` aparece abaixo. Pelo design, essas mudanças entram no commit `specs/001-servicos-unificados: Concluída`.

## spec.md

Nenhum drift detectado.

## plan.md

Nenhum drift detectado.

## tasks.md

- **Três itens da Verificação foram executados e continuam `- [ ]`:**
  - **Frontend:** em 2026-12-08, o build passou e o type-check deu os 16 erros da linha de base, nenhum em `documents`.
  - **Suíte completa:** em 2026-12-08, 642 testes passaram, com 1847 asserções.
  - **Antes do deploy:** em 2026-12-09, os 3 tenants do único ambiente (o local) têm 0 linhas nas três tabelas.

  A marcação ficou combinada para o commit de Concluída, junto com o item 39.

## docs/modulos/cadastros/catalogo.md

- **O documento não diz que o catálogo de Serviços é a fonte dos orçamentos de Documentações.** Faltam o pivô `quote_service` (`quote_id`, `service_id`, `amount` em centavos), a dependência Documentações → Serviços (`modules.requires_modules`) e o uso de `sell_value` como preço de tabela no orçamento. É o que o item 39 do design pede.
- **A regra de disponibilidade não está descrita.** O serviço que pode ser escolhido num orçamento é o ativo (`status = true`) e não excluído, e a regra está em `Service::scopeAvailable()` e `Service::isAvailable()`.
- **O dicionário de `services` omite colunas que existem.** Faltam `deleted_at` (soft delete), de que a regra de disponibilidade depende, e `created_at`/`updated_at` (`2026_05_14_114523_create_services_table.php`).
- **Drift que já existia antes da feature:** o documento dá `cost_value`, `sell_value` e `fees` de `services` como "Integer". Desde `2026_10_28_100001_make_money_columns_unsigned_big_integer.php`, essas colunas são `unsignedBigInteger` (P-04).
- **Escopo da conferência:** conferi só a parte de Serviços e Categorias de Serviço, a que a feature toca. A parte de Produtos não foi conferida contra o código.

## docs/modulos/cadastros/contatos_unificados.md

Nenhum drift detectado no que a feature toca: o documento não cita serviços do catálogo, orçamentos nem recibos. Fora disso, o documento não foi conferido contra o código.
