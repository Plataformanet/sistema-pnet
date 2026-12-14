<?php

use App\Enums\CrmDealItemTypeEnum;
use App\Enums\RolesEnum;
use App\Models\Contact;
use App\Models\CrmDeal;
use App\Models\Product;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ContactService;
use App\Services\CrmLookupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->tenant = sharedTenant();
    $this->lookup = app(CrmLookupService::class);
    $this->contacts = app(ContactService::class);
});

afterEach(function () {
    // Os casos criam permissões e cargos dentro da transação do teste.
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

/**
 * Ativa módulos para o tenant, no banco central (o tenant compartilhado não
 * tem linhas em `tenant_modules`).
 *
 * @param  array<int, string>  $slugs
 */
function crmLookupActivateModules(Tenant $tenant, array $slugs): void
{
    $central = DB::connection(config('tenancy.database.central_connection'));

    foreach ($slugs as $slug) {
        $central->table('tenant_modules')->insert([
            'tenant_id' => $tenant->getTenantKey(),
            'module_id' => $central->table('modules')->where('slug', $slug)->value('id'),
            'is_active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

/**
 * Dados válidos do cadastro rápido.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function crmLookupQuickPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Maria Rápida',
        'type' => 'PF',
        'cpf_cnpj' => '529.982.247-25',
        'email' => 'maria@exemplo.test',
        'phone' => '(11) 3333-4444',
    ], $overrides);
}

test('a busca de contatos acha por nome e por nome fantasia, sem documento, telefone nem e-mail', function () {
    [$byName, $byFantasy] = $this->tenant->run(fn () => [
        Contact::factory()->create(['name_corporatereason' => 'Zeta Alimentos Ltda']),
        Contact::factory()->pessoaJuridica()->create(['name_corporatereason' => 'Beta Comércio Ltda', 'fantasy_name' => 'Zeta Mercado']),
    ]);

    $results = $this->lookup->contacts('Zeta', $this->tenant);

    expect(array_column($results, 'id'))->toBe([$byFantasy->id, $byName->id])
        ->and(array_keys($results[0]))->toBe(['id', 'name', 'fantasy_name', 'type'])
        ->and($results[0])->toBe([
            'id' => $byFantasy->id,
            'name' => 'Beta Comércio Ltda',
            'fantasy_name' => 'Zeta Mercado',
            'type' => 'PJ',
        ]);
});

test('os curingas do LIKE no termo da busca são procurados como texto', function () {
    $withUnderscore = $this->tenant->run(function () {
        Contact::factory()->create(['name_corporatereason' => 'Alfa Engenharia']);

        return Contact::factory()->create(['name_corporatereason' => 'Loja_Centro Ltda']);
    });

    expect($this->lookup->contacts('___', $this->tenant))->toBe([])
        ->and($this->lookup->contacts('%%%', $this->tenant))->toBe([])
        ->and(array_column($this->lookup->contacts('a_C', $this->tenant), 'id'))->toBe([$withUnderscore->id]);
});

test('o documento completo, com ou sem máscara, acha o contato; um trecho de dígitos não acha nada', function () {
    $contact = $this->tenant->run(fn () => Contact::factory()->create(['cpf_cnpj' => '52998224725']));

    expect(array_column($this->lookup->contacts('52998224725', $this->tenant), 'id'))->toBe([$contact->id])
        ->and(array_column($this->lookup->contacts('529.982.247-25', $this->tenant), 'id'))->toBe([$contact->id])
        ->and($this->lookup->contacts('982247', $this->tenant))->toBe([]);
});

test('a busca de itens não traz indisponíveis nem itens de módulo inativo', function () {
    crmLookupActivateModules($this->tenant, ['products']);

    $available = $this->tenant->run(function () {
        $available = Product::factory()->create(['name' => 'Telha Colonial']);
        Product::factory()->inactive()->create(['name' => 'Telha Inativa']);
        Product::factory()->create(['name' => 'Telha Excluída'])->delete();
        Service::factory()->create(['name' => 'Telhado instalado']);

        return $available;
    });

    expect($this->lookup->catalogItems(CrmDealItemTypeEnum::PRODUCT, 'Telha', $this->tenant))->toBe([[
        'id' => $available->id,
        'name' => 'Telha Colonial',
        'sell_value' => $available->sell_value,
    ]])
        ->and($this->lookup->catalogItems(CrmDealItemTypeEnum::SERVICE, 'Telha', $this->tenant))->toBe([]);
});

test('a busca de donos traz só quem tem crm.deals.edit, pelo cargo ou direta, ativo e não excluído', function () {
    $byRole = userWithRole($this->tenant, RolesEnum::SELLER, ['crm.deals.edit']);

    [$direct, $inactive, $deleted] = $this->tenant->run(function () {
        Permission::findOrCreate('crm.deals.edit', 'web');

        $direct = User::factory()->create();
        $inactive = User::factory()->create(['status' => false]);
        $deleted = User::factory()->create();
        User::factory()->create();

        foreach ([$direct, $inactive, $deleted] as $user) {
            $user->givePermissionTo('crm.deals.edit');
        }

        $deleted->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return [$direct, $inactive, $deleted];
    });

    $owners = $this->lookup->owners($this->tenant);

    expect(array_column($owners, 'id'))->toEqualCanonicalizing([$byRole->id, $direct->id])
        ->and(array_column($owners, 'name'))->toBe(collect([$byRole->name, $direct->name])->sort()->values()->all())
        ->and(array_keys($owners[0]))->toBe(['id', 'name']);
});

test('storeQuick devolve o contato existente sem alterá-lo, com created falso', function () {
    $existing = $this->tenant->run(fn () => Contact::factory()->create([
        'cpf_cnpj' => '52998224725',
        'name_corporatereason' => 'Nome Original',
        'email' => 'original@exemplo.test',
    ]));

    $result = $this->contacts->storeQuick(crmLookupQuickPayload(['name' => 'Outro Nome', 'email' => 'outro@exemplo.test']), $this->tenant);

    $this->tenant->run(function () use ($result, $existing) {
        $fresh = $existing->fresh();

        expect($result['created'])->toBeFalse()
            ->and($result['contact']->id)->toBe($existing->id)
            ->and($fresh->name_corporatereason)->toBe('Nome Original')
            ->and($fresh->email)->toBe('original@exemplo.test')
            ->and(Contact::withTrashed()->where('cpf_cnpj', '52998224725')->count())->toBe(1);
    });
});

test('storeQuick recusa o documento de um contato excluído, sem restaurá-lo', function () {
    $trashed = $this->tenant->run(function () {
        $contact = Contact::factory()->create(['cpf_cnpj' => '52998224725']);
        $contact->delete();

        return $contact;
    });

    try {
        $this->contacts->storeQuick(crmLookupQuickPayload(), $this->tenant);
        $this->fail('O storeQuick deveria recusar o documento de um contato excluído.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('cpf_cnpj')
            ->and($e->errors()['cpf_cnpj'][0])->toBe('Este documento pertence a um contato excluído. Peça ao responsável pelos Cadastros para restaurá-lo.');
    }

    $this->tenant->run(fn () => expect(Contact::withTrashed()->find($trashed->id)->trashed())->toBeTrue()
        ->and(Contact::withTrashed()->where('cpf_cnpj', '52998224725')->count())->toBe(1));
});

test('storeQuick cria o contato sem endereço, com created verdadeiro e o telefone no celular', function () {
    $result = $this->contacts->storeQuick(crmLookupQuickPayload(), $this->tenant);

    $this->tenant->run(function () use ($result) {
        $contact = Contact::with('address')->find($result['contact']->id);

        expect($result['created'])->toBeTrue()
            ->and($contact->name_corporatereason)->toBe('Maria Rápida')
            ->and($contact->type)->toBe('PF')
            ->and($contact->cpf_cnpj)->toBe('52998224725')
            ->and($contact->email)->toBe('maria@exemplo.test')
            ->and($contact->phone)->toBe('(11) 3333-4444')
            ->and($contact->cell_phone)->toBe('(11) 3333-4444')
            ->and($contact->address)->toBeNull();
    });

    $withCell = $this->contacts->storeQuick(crmLookupQuickPayload([
        'cpf_cnpj' => '11144477735',
        'cell_phone' => '(11) 99999-0000',
    ]), $this->tenant);

    expect($withCell['contact']->cell_phone)->toBe('(11) 99999-0000');
});

test('o contato do cadastro rápido não tem papel e não é apagado pelo deleteIfOrphaned enquanto tiver oportunidade', function () {
    $contact = $this->contacts->storeQuick(crmLookupQuickPayload(), $this->tenant)['contact'];

    $this->tenant->run(function () use ($contact) {
        $contact = $contact->fresh();

        expect($contact->client)->toBeNull()
            ->and($contact->supplier)->toBeNull()
            ->and($contact->employee)->toBeNull();

        CrmDeal::factory()->create(['contact_id' => $contact->id]);

        $contact->deleteIfOrphaned();

        expect(Contact::find($contact->id))->not->toBeNull();
    });
});
