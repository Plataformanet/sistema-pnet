<?php

use App\Enums\CrmTransitionRefusalEnum;
use App\Http\Controllers\TenantCrmActivityController;
use App\Http\Controllers\TenantCrmDealController;
use App\Http\Controllers\TenantCrmLookupController;
use App\Http\Controllers\TenantStoreCrmQuickContactController;
use App\Http\Requests\CrmContactLookupRequest;
use App\Http\Requests\LoseCrmDealRequest;
use App\Http\Requests\StoreCrmDealItemRequest;
use App\Http\Requests\StoreCrmDealRequest;
use App\Http\Requests\StoreCrmPipelineRequest;
use App\Http\Requests\StoreCrmQuickContactRequest;
use App\Http\Requests\UpdateCrmActivityRequest;
use App\Http\Requests\UpdateCrmDealRequest;
use App\Models\Contact;
use App\Models\CrmActivity;
use App\Models\CrmDeal;
use App\Models\CrmLossReason;
use App\Models\CrmPipeline;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->tenant = sharedTenant();
});

afterEach(function () {
    // Os casos criam permissões dentro da transação do teste.
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

/**
 * Usuário do tenant com as permissões diretas informadas.
 *
 * @param  array<int, string>  $permissions
 */
function crmHttpUser(Tenant $tenant, array $permissions): User
{
    return $tenant->run(function () use ($permissions) {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    });
}

/**
 * Request pronto para o controller: valida o Form Request (ou só monta o
 * `Request`, nas rotas sem request), com o usuário, a sessão e o `{id}` da
 * rota. Autentica o usuário no guard, porque o `Gate` lê o usuário dali.
 *
 * @param  class-string<Request>  $class
 * @param  array<string, mixed>  $data
 */
function crmControllerRequest(string $class, array $data, User $user, ?int $routeId = null): Request
{
    test()->actingAs($user);

    $request = $class::create('/', 'POST', $data);
    $request->setUserResolver(fn () => $user);
    $request->setLaravelSession(app('session.store'));

    if ($routeId !== null) {
        $route = new Route('POST', 'crm/{id}', fn () => null);
        $route->bind($request);
        $route->setParameter('id', (string) $routeId);
        $request->setRouteResolver(fn () => $route);
    }

    if ($request instanceof FormRequest) {
        $request->setContainer(app())->setRedirector(app(Redirector::class));
        $request->validateResolved();
    }

    return $request;
}

/**
 * Erros de validação do Form Request (vazio se passar).
 *
 * @param  class-string<FormRequest>  $class
 * @param  array<string, mixed>  $data
 * @return array<string, array<int, string>>
 */
function crmRequestErrors(string $class, array $data, ?int $routeId = null): array
{
    $request = $class::create('/', 'POST', $data);
    $request->setContainer(app())->setRedirector(app(Redirector::class));

    if ($routeId !== null) {
        $route = new Route('PUT', 'crm/{id}', fn () => null);
        $route->bind($request);
        $route->setParameter('id', (string) $routeId);
        $request->setRouteResolver(fn () => $route);
    }

    try {
        $request->validateResolved();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

test('o Vendedor cria uma oportunidade e volta com o flash de sucesso', function () {
    $seller = crmHttpUser($this->tenant, ['crm.deals.create', 'crm.deals.edit']);

    $data = $this->tenant->run(fn () => [
        'title' => 'Assessoria – Maria',
        'contact_id' => Contact::factory()->create()->id,
        'crm_pipeline_id' => CrmPipeline::where('code', 'default')->value('id'),
        'priority' => 'medium',
    ]);

    $response = app(TenantCrmDealController::class)->store(crmControllerRequest(StoreCrmDealRequest::class, $data, $seller));

    expect($response->isRedirect())->toBeTrue()
        ->and(session('success'))->toBe('Oportunidade criada com sucesso!')
        ->and($this->tenant->run(fn () => CrmDeal::where('title', 'Assessoria – Maria')->value('user_id')))->toBe($seller->id);
});

test('editar a oportunidade de outro dono lança AuthorizationException', function () {
    $seller = crmHttpUser($this->tenant, ['crm.deals.edit']);
    $deal = $this->tenant->run(fn () => CrmDeal::factory()->create());

    $request = crmControllerRequest(UpdateCrmDealRequest::class, [
        'title' => 'Novo título',
        'contact_id' => $deal->contact_id,
        'priority' => 'high',
    ], $seller, $deal->id);

    expect(fn () => app(TenantCrmDealController::class)->update($request, $deal->id))->toThrow(AuthorizationException::class);
});

test('editar a própria oportunidade travada passa pela policy e volta com o aviso locked', function () {
    $seller = crmHttpUser($this->tenant, ['crm.deals.edit']);
    $deal = $this->tenant->run(fn () => CrmDeal::factory()->locked()->create(['user_id' => $seller->id]));

    $request = crmControllerRequest(UpdateCrmDealRequest::class, [
        'title' => 'Novo título',
        'contact_id' => $deal->contact_id,
        'priority' => 'high',
    ], $seller, $deal->id);

    $response = app(TenantCrmDealController::class)->update($request, $deal->id);

    expect($response->isRedirect())->toBeTrue()
        ->and(session('warning'))->toBe(CrmTransitionRefusalEnum::LOCKED->message(['motivo' => 'Proposta em andamento']))
        ->and(session('success'))->toBeNull();
});

test('J9: o autor que vê a oportunidade por crm.all_deals.view edita a atividade; um terceiro sem edit não', function () {
    $author = crmHttpUser($this->tenant, ['crm.deals.edit', 'crm.all_deals.view']);
    $third = crmHttpUser($this->tenant, ['crm.deals.edit', 'crm.all_deals.view']);

    $activity = $this->tenant->run(fn () => CrmActivity::factory()->create([
        'crm_deal_id' => CrmDeal::factory()->create()->id,
        'user_id' => $author->id,
    ]));

    $data = ['type' => 'call', 'description' => 'Ligação de retorno'];

    $response = app(TenantCrmActivityController::class)->update(
        crmControllerRequest(UpdateCrmActivityRequest::class, $data, $author, $activity->id),
        $activity->id,
    );

    expect($response->isRedirect())->toBeTrue()
        ->and(session('success'))->toBe('Atividade atualizada com sucesso!')
        ->and($this->tenant->run(fn () => $activity->fresh()->description))->toBe('Ligação de retorno');

    $request = crmControllerRequest(UpdateCrmActivityRequest::class, $data, $third, $activity->id);

    expect(fn () => app(TenantCrmActivityController::class)->update($request, $activity->id))->toThrow(AuthorizationException::class);
});

test('o cadastro rápido responde 201 ao criar e 200 com as mesmas chaves para um documento já cadastrado', function () {
    $seller = crmHttpUser($this->tenant, ['crm.deals.create']);
    $data = [
        'name' => 'Maria Rápida',
        'type' => 'PF',
        'cpf_cnpj' => '529.982.247-25',
        'email' => 'maria@exemplo.test',
        'phone' => '(11) 3333-4444',
    ];
    $controller = app(TenantStoreCrmQuickContactController::class);

    $created = $controller(crmControllerRequest(StoreCrmQuickContactRequest::class, $data, $seller));
    $existing = $controller(crmControllerRequest(StoreCrmQuickContactRequest::class, $data, $seller));

    expect($created->getStatusCode())->toBe(201)
        ->and(array_keys($created->getData(true)['contact']))->toBe(['id', 'name', 'type'])
        ->and($created->getData(true)['contact']['name'])->toBe('Maria Rápida')
        ->and($existing->getStatusCode())->toBe(200)
        ->and($existing->getData(true))->toBe($created->getData(true));
});

test('a busca de contatos responde {contacts: [...]} sem documento, telefone nem e-mail', function () {
    $seller = crmHttpUser($this->tenant, ['crm.deals.create']);
    $this->tenant->run(fn () => Contact::factory()->create(['name_corporatereason' => 'Zeta Alimentos Ltda']));

    $response = app(TenantCrmLookupController::class)->contacts(crmControllerRequest(CrmContactLookupRequest::class, ['q' => 'Zeta'], $seller));
    $contacts = $response->getData(true)['contacts'];

    expect($contacts)->toHaveCount(1)
        ->and(array_keys($contacts[0]))->toBe(['id', 'name', 'fantasy_name', 'type'])
        ->and($contacts[0])->not->toHaveKeys(['cpf_cnpj', 'phone', 'cell_phone', 'email']);
});

test('o LoseCrmDealRequest exige um motivo ativo e que não seja de sistema', function () {
    [$systemId, $inactiveId, $activeId] = $this->tenant->run(fn () => [
        CrmLossReason::where('is_system', true)->value('id'),
        CrmLossReason::factory()->create(['is_active' => false])->id,
        CrmLossReason::factory()->create()->id,
    ]);

    expect(crmRequestErrors(LoseCrmDealRequest::class, [])['crm_loss_reason_id'] ?? [])->toBe(['Informe o motivo da perda.'])
        ->and(crmRequestErrors(LoseCrmDealRequest::class, ['crm_loss_reason_id' => $systemId])['crm_loss_reason_id'] ?? [])->toBe(['Este motivo não pode ser usado.'])
        ->and(crmRequestErrors(LoseCrmDealRequest::class, ['crm_loss_reason_id' => $inactiveId])['crm_loss_reason_id'] ?? [])->toBe(['Este motivo não pode ser usado.'])
        ->and(crmRequestErrors(LoseCrmDealRequest::class, ['crm_loss_reason_id' => $activeId]))->toBe([]);
});

test('o StoreCrmDealItemRequest recusa item de produto sem produto e item livre com produto', function () {
    $productId = $this->tenant->run(fn () => Product::factory()->create()->id);

    $withoutProduct = crmRequestErrors(StoreCrmDealItemRequest::class, ['item_type' => 'product', 'quantity' => 1]);
    $customWithProduct = crmRequestErrors(StoreCrmDealItemRequest::class, [
        'item_type' => 'custom',
        'product_id' => $productId,
        'name' => 'Item livre',
        'quantity' => 1,
        'unit_price' => 1000,
    ]);

    expect($withoutProduct)->toHaveKey('product_id')
        ->and($customWithProduct)->toHaveKey('product_id')
        ->and($customWithProduct)->toHaveCount(1);
});

test('o StoreCrmQuickContactRequest recusa um CPF com dígito verificador errado', function () {
    $errors = crmRequestErrors(StoreCrmQuickContactRequest::class, [
        'name' => 'Maria Rápida',
        'type' => 'PF',
        'cpf_cnpj' => '529.982.247-26',
        'email' => 'maria@exemplo.test',
        'phone' => '(11) 3333-4444',
    ]);

    expect(array_keys($errors))->toBe(['cpf_cnpj']);
});

test('o StoreCrmPipelineRequest recusa um funil sem etapas', function () {
    $errors = crmRequestErrors(StoreCrmPipelineRequest::class, ['name' => 'Funil sem etapas', 'stages' => []]);

    expect($errors['stages'] ?? [])->toBe(['Informe ao menos uma etapa.']);
});
