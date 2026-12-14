<?php

use App\Actions\Crm\WinCrmDealAction;
use App\Enums\CrmDealStatusEnum;
use App\Models\Contact;
use App\Models\CrmDeal;
use App\Models\CrmPipeline;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CrmDealQueryService;
use App\Services\CrmLookupService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;

/*
 * J7: isolamento entre tenants. Sem sharedTenant(): a transação que ele abre
 * na conexão do tenant se perderia ao criar outro tenant. Os tenants do
 * createTenant() têm os cargos das migrations, mas nenhuma permissão (sem
 * linhas em `tenant_modules`), então o usuário vê só as próprias.
 */

/**
 * Grava no tenant um usuário sem cargo, um contato e as oportunidades dele,
 * com os títulos e valores informados.
 *
 * @param  array<string, int>  $deals  título => valor em centavos
 * @return array{user: User, contact: Contact, deals: array<int, CrmDeal>, pipeline_id: int}
 */
function crmIsolationSeed(Tenant $tenant, string $contactName, array $deals): array
{
    return $tenant->run(function () use ($contactName, $deals) {
        $user = User::factory()->create();
        $contact = Contact::factory()->create(['name_corporatereason' => $contactName]);

        $created = [];

        foreach ($deals as $title => $value) {
            $created[] = CrmDeal::factory()->create([
                'user_id' => $user->id,
                'contact_id' => $contact->id,
                'title' => $title,
                'total_value' => $value,
            ]);
        }

        return [
            'user' => $user,
            'contact' => $contact,
            'deals' => $created,
            'pipeline_id' => CrmPipeline::where('code', 'default')->value('id'),
        ];
    });
}

test('J7: um tenant não lê nem altera as oportunidades e os contatos de outro', function () {
    $t1 = createTenant(['name' => 'Tenant CRM 1']);
    $t2 = createTenant(['name' => 'Tenant CRM 2']);

    $one = crmIsolationSeed($t1, 'Contato Exclusivo T1', ['Oportunidade T1' => 111_100]);
    $two = crmIsolationSeed($t2, 'Contato Exclusivo T2', ['Oportunidade T2' => 222_200, 'Segunda T2' => 333_300]);

    $query = app(CrmDealQueryService::class);
    $user = $one['user'];

    $board = $query->board($user, null, $t1);
    $list = $query->list($user, [], $t1);
    $detail = $query->detail($user, $one['deals'][0]->id, $t1);
    $metrics = $query->metrics($user, $one['pipeline_id'], $t1);

    expect(array_column($board['deals'], 'title'))->toBe(['Oportunidade T1'])
        ->and($board['metrics']['total_open_value'])->toBe(111_100)
        ->and(collect($list['deals']->items())->map(fn (array $deal) => Arr::only($deal, ['title', 'total_value']))->all())
        ->toBe([['title' => 'Oportunidade T1', 'total_value' => 111_100]])
        ->and($list['metrics']['total_open_value'])->toBe(111_100)
        ->and($detail['title'])->toBe('Oportunidade T1')
        ->and($detail['total_value'])->toBe(111_100)
        ->and($metrics)->toMatchArray(['total_open_value' => 111_100, 'active_deals_count' => 1]);

    expect(app(CrmLookupService::class)->contacts('Contato Exclusivo', $t1))->toBe([[
        'id' => $one['contact']->id,
        'name' => 'Contato Exclusivo T1',
        'fantasy_name' => null,
        'type' => 'PF',
    ]]);

    // O ID existe só em T2 (a segunda oportunidade de T2).
    $foreignId = $two['deals'][1]->id;

    expect($t1->run(fn () => CrmDeal::whereKey($foreignId)->exists()))->toBeFalse()
        ->and(fn () => $query->detail($user, $foreignId, $t1))->toThrow(ModelNotFoundException::class)
        ->and(fn () => app(WinCrmDealAction::class)->handle($foreignId, $user, $t1))->toThrow(ModelNotFoundException::class)
        ->and($t2->run(fn () => CrmDeal::find($foreignId)->status))->toBe(CrmDealStatusEnum::OPEN);
});
