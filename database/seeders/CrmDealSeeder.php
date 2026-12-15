<?php

namespace Database\Seeders;

use App\Enums\CrmActivityTypeEnum;
use App\Enums\CrmDealHistoryEventEnum;
use App\Enums\CrmDealItemTypeEnum;
use App\Enums\CrmDealPriorityEnum;
use App\Enums\CrmDealStatusEnum;
use App\Enums\CrmHistorySourceEnum;
use App\Enums\RolesEnum;
use App\Models\Contact;
use App\Models\CrmDeal;
use App\Models\CrmDealHistory;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\User;
use App\Support\MoneyHelper;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Oportunidades de demonstração do CRM, copiadas do mock do
 * `TenantCrmController` (specs/002-crm-funil-vendas, decisão 1). Seeder de
 * desenvolvimento (exceção da P-05): grava direto nos models, sem os
 * services, e pode rodar de novo. Valores em centavos (P-04).
 *
 * Depende da migration `seed_crm_defaults` (funil padrão e etapas). Rodar com
 * `vendor/bin/sail artisan tenants:run db:seed --option="class=CrmDealSeeder"`.
 */
class CrmDealSeeder extends Seeder
{
    /**
     * Vendedores donos das oportunidades, por chave.
     *
     * @var array<string, array{name: string, email: string}>
     */
    private array $users = [
        'carlos' => ['name' => 'Carlos Eduardo', 'email' => 'carlos.eduardo@crm.test'],
        'mariana' => ['name' => 'Mariana Silva', 'email' => 'mariana.silva@crm.test'],
    ];

    /**
     * Contatos PJ, por chave, com CNPJ fictício fixo.
     *
     * @var array<string, array{name: string, cnpj: string, email: string, phone: string}>
     */
    private array $contacts = [
        'telhamar' => ['name' => 'Telhamar Construtora Ltda', 'cnpj' => '11222333000181', 'email' => 'contato@telhamar.test', 'phone' => '(11) 98765-4321'],
        'logistica' => ['name' => 'Logística Express S.A.', 'cnpj' => '44555666000181', 'email' => 'contato@logisticaexpress.test', 'phone' => '(19) 97123-8899'],
        'vale_verde' => ['name' => 'Soluções Agrícolas Vale Verde', 'cnpj' => '77888999000181', 'email' => 'contato@valeverde.test', 'phone' => '(16) 3344-5566'],
        'farmacia' => ['name' => 'Farmácia Central Distribuição', 'cnpj' => '12131415000183', 'email' => 'contato@farmaciacentral.test', 'phone' => '(11) 96543-2100'],
        'auto_pecas' => ['name' => 'Auto Peças Global Sp', 'cnpj' => '16171819000151', 'email' => 'contato@autopecasglobal.test', 'phone' => '(11) 3322-1100'],
    ];

    /**
     * Oportunidades do mock, com itens livres e atividades.
     *
     * @var array<int, array{title: string, contact: string, owner: string, stage: string, status: CrmDealStatusEnum, priority: CrmDealPriorityEnum, expected_close_date: string, items: array<int, array{name: string, unit_price: int, quantity: string}>, activities: array<int, array{type: CrmActivityTypeEnum, description: string}>}>
     */
    private array $deals = [
        [
            'title' => 'Implantação de ERP + Licenças Telhamar',
            'contact' => 'telhamar',
            'owner' => 'carlos',
            'stage' => 'Negociação',
            'status' => CrmDealStatusEnum::OPEN,
            'priority' => CrmDealPriorityEnum::HIGH,
            'expected_close_date' => '2026-08-25',
            'items' => [
                ['name' => 'Consultoria de Implantação e Treinamento', 'unit_price' => 5000000, 'quantity' => '1.00'],
                ['name' => 'Licença Anual Sistema PNET Enterprise', 'unit_price' => 3500000, 'quantity' => '1.00'],
            ],
            'activities' => [
                ['type' => CrmActivityTypeEnum::MEETING, 'description' => 'Reunião de apresentação da proposta comercial com a diretoria.'],
                ['type' => CrmActivityTypeEnum::NOTE, 'description' => 'Cliente solicitou desconto de 5% caso o pagamento seja à vista.'],
            ],
        ],
        [
            'title' => 'Contrato Anual de Suporte TI & Infra',
            'contact' => 'logistica',
            'owner' => 'mariana',
            'stage' => 'Orçamento enviado',
            'status' => CrmDealStatusEnum::OPEN,
            'priority' => CrmDealPriorityEnum::MEDIUM,
            'expected_close_date' => '2026-08-30',
            'items' => [
                ['name' => 'Suporte Técnico Nivel 3 (SLA 2h)', 'unit_price' => 350000, 'quantity' => '12.00'],
            ],
            'activities' => [
                ['type' => CrmActivityTypeEnum::CALL, 'description' => 'Ligação para alinhamento do escopo de SLA.'],
            ],
        ],
        [
            'title' => 'Fornecimento de Licenças adicionais (50 usuários)',
            'contact' => 'vale_verde',
            'owner' => 'carlos',
            'stage' => 'Negociação',
            'status' => CrmDealStatusEnum::WON,
            'priority' => CrmDealPriorityEnum::HIGH,
            'expected_close_date' => '2026-08-06',
            'items' => [
                ['name' => 'Pacote 50 Usuários PNET SaaS', 'unit_price' => 6000000, 'quantity' => '1.00'],
            ],
            'activities' => [
                ['type' => CrmActivityTypeEnum::NOTE, 'description' => 'Contrato assinado via Docusign. Venda ganha!'],
            ],
        ],
        [
            'title' => 'Consultoria de Segurança e LGPD',
            'contact' => 'farmacia',
            'owner' => 'mariana',
            'stage' => 'Qualificação',
            'status' => CrmDealStatusEnum::OPEN,
            'priority' => CrmDealPriorityEnum::LOW,
            'expected_close_date' => '2026-09-10',
            'items' => [
                ['name' => 'Consultoria de Segurança e LGPD', 'unit_price' => 2800000, 'quantity' => '1.00'],
            ],
            'activities' => [],
        ],
        [
            'title' => 'Atualização de Servidores e Backup em Nuvem',
            'contact' => 'auto_pecas',
            'owner' => 'carlos',
            'stage' => 'Prospecção',
            'status' => CrmDealStatusEnum::OPEN,
            'priority' => CrmDealPriorityEnum::MEDIUM,
            'expected_close_date' => '2026-09-15',
            'items' => [
                ['name' => 'Atualização de Servidores e Backup em Nuvem', 'unit_price' => 7000000, 'quantity' => '1.00'],
            ],
            'activities' => [],
        ],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $users = array_map(fn (array $user) => $this->seedUser($user), $this->users);
            $contacts = array_map(fn (array $contact) => $this->seedContact($contact), $this->contacts);
            $pipeline = CrmPipeline::where('code', 'default')->firstOrFail();

            foreach ($this->deals as $deal) {
                $this->seedDeal($deal, $pipeline, $users[$deal['owner']], $contacts[$deal['contact']]);
            }
        });
    }

    /**
     * @param  array{name: string, email: string}  $data
     */
    private function seedUser(array $data): User
    {
        $user = User::firstOrCreate(['email' => $data['email']], [
            'name' => $data['name'],
            'password' => Hash::make('password'),
            'status' => true,
        ]);

        $user->assignRole(RolesEnum::SELLER->label());

        return $user;
    }

    /**
     * Restaura o contato excluído com o CNPJ, ou cria o que falta.
     *
     * @param  array{name: string, cnpj: string, email: string, phone: string}  $data
     */
    private function seedContact(array $data): Contact
    {
        $contact = Contact::withTrashed()->where('cpf_cnpj', $data['cnpj'])->first();

        if ($contact?->trashed()) {
            $contact->restore();
        }

        return $contact ?? Contact::create([
            'type' => 'PJ',
            'name_corporatereason' => $data['name'],
            'cpf_cnpj' => $data['cnpj'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'cell_phone' => $data['phone'],
        ]);
    }

    /**
     * Cria a oportunidade pelo título; os itens, as atividades e o histórico
     * só quando ela acabou de ser criada.
     *
     * @param  array{title: string, contact: string, owner: string, stage: string, status: CrmDealStatusEnum, priority: CrmDealPriorityEnum, expected_close_date: string, items: array<int, array{name: string, unit_price: int, quantity: string}>, activities: array<int, array{type: CrmActivityTypeEnum, description: string}>}  $data
     */
    private function seedDeal(array $data, CrmPipeline $pipeline, User $owner, Contact $contact): void
    {
        $stage = CrmStage::where('crm_pipeline_id', $pipeline->id)->where('name', $data['stage'])->firstOrFail();

        $items = array_map(fn (array $item) => [
            'item_type' => CrmDealItemTypeEnum::CUSTOM,
            'name' => $item['name'],
            'unit_price' => $item['unit_price'],
            'quantity' => $item['quantity'],
            'discount' => 0,
            'total_price' => MoneyHelper::lineGross($item['quantity'], $item['unit_price']),
        ], $data['items']);

        $deal = CrmDeal::firstOrCreate(['title' => $data['title']], [
            'user_id' => $owner->id,
            'contact_id' => $contact->id,
            'crm_pipeline_id' => $pipeline->id,
            'crm_stage_id' => $stage->id,
            'priority' => $data['priority'],
            'expected_close_date' => $data['expected_close_date'],
            'total_value' => array_sum(array_column($items, 'total_price')),
            'status' => $data['status'],
            'won_at' => $data['status'] === CrmDealStatusEnum::WON ? now() : null,
        ]);

        if (! $deal->wasRecentlyCreated) {
            return;
        }

        $deal->items()->createMany($items);

        foreach ($data['activities'] as $activity) {
            $deal->activities()->create([
                'user_id' => $owner->id,
                'type' => $activity['type'],
                'description' => $activity['description'],
            ]);
        }

        CrmDealHistory::create([
            'crm_deal_id' => $deal->id,
            'event' => CrmDealHistoryEventEnum::CREATED,
            'source' => CrmHistorySourceEnum::USER,
            'user_id' => $owner->id,
            'to_value' => $stage->name,
        ]);
    }
}
