<?php

use App\Http\Middleware\Authenticate;
use App\Http\Middleware\RedirectProposalRestrictedUsersMiddleware;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

/**
 * @return array<int, RoutingRoute>
 */
function crmRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route) => str_starts_with((string) $route->getName(), 'tenant.crm.'))
        ->values()
        ->all();
}

/**
 * Valor do único middleware `permission:` da rota (sem o prefixo).
 */
function crmRoutePermission(RoutingRoute $route): ?string
{
    $permission = collect($route->gatherMiddleware())
        ->first(fn ($item) => is_string($item) && str_starts_with($item, 'permission:'));

    return $permission !== null ? substr($permission, strlen('permission:')) : null;
}

/**
 * Tabela "Rotas e permissões" do plano técnico da 002, guardada aqui para
 * conferir o que está registrado: método, caminho, permissão e middleware
 * extra (`throttle:`).
 *
 * @return array<string, array{0: string, 1: string, 2: string, 3: string|null}>
 */
function crmRoutesTable(): array
{
    return [
        'tenant.crm.deals.store' => ['POST', 'crm/deals/store', 'crm.deals.create', null],
        'tenant.crm.deals.update' => ['PUT', 'crm/deals/{id}', 'crm.deals.edit', null],
        'tenant.crm.deals.destroy' => ['DELETE', 'crm/deals/{id}', 'crm.deals.delete', null],
        'tenant.crm.deals.stage' => ['PATCH', 'crm/deals/{id}/stage', 'crm.deals.edit', null],
        'tenant.crm.deals.pipeline' => ['PATCH', 'crm/deals/{id}/pipeline', 'crm.deals.edit', null],
        'tenant.crm.deals.win' => ['PATCH', 'crm/deals/{id}/win', 'crm.deals.edit', null],
        'tenant.crm.deals.lose' => ['PATCH', 'crm/deals/{id}/lose', 'crm.deals.edit', null],
        'tenant.crm.deals.reopen' => ['PATCH', 'crm/deals/{id}/reopen', 'crm.deals.edit', null],
        'tenant.crm.deals.owner' => ['PATCH', 'crm/deals/{id}/owner', 'crm.deal_owners.edit', null],
        'tenant.crm.deals.items.store' => ['POST', 'crm/deals/{id}/items/store', 'crm.deals.edit', null],
        'tenant.crm.deals.items.update' => ['PUT', 'crm/deals/{id}/items/{itemId}', 'crm.deals.edit', null],
        'tenant.crm.deals.items.destroy' => ['DELETE', 'crm/deals/{id}/items/{itemId}', 'crm.deals.edit', null],
        'tenant.crm.deals.activities.store' => ['POST', 'crm/deals/{id}/activities/store', 'crm.deals.edit', null],
        'tenant.crm.activities.update' => ['PUT', 'crm/activities/{id}', 'crm.deals.edit', null],
        'tenant.crm.activities.destroy' => ['DELETE', 'crm/activities/{id}', 'crm.deals.edit', null],
        'tenant.crm.pipelines.store' => ['POST', 'crm/pipelines/store', 'crm.pipelines.create', null],
        'tenant.crm.pipelines.update' => ['PUT', 'crm/pipelines/{id}', 'crm.pipelines.edit', null],
        'tenant.crm.pipelines.destroy' => ['DELETE', 'crm/pipelines/{id}', 'crm.pipelines.delete', null],
        'tenant.crm.pipelines.default' => ['PATCH', 'crm/pipelines/{id}/default', 'crm.pipelines.edit', null],
        'tenant.crm.pipelines.toggle-active' => ['PATCH', 'crm/pipelines/{id}/toggle-active', 'crm.pipelines.edit', null],
        'tenant.crm.pipelines.stages.store' => ['POST', 'crm/pipelines/{id}/stages/store', 'crm.pipelines.edit', null],
        'tenant.crm.pipelines.stages.reorder' => ['PATCH', 'crm/pipelines/{id}/stages/reorder', 'crm.pipelines.edit', null],
        'tenant.crm.stages.update' => ['PUT', 'crm/stages/{id}', 'crm.pipelines.edit', null],
        'tenant.crm.stages.toggle-active' => ['PATCH', 'crm/stages/{id}/toggle-active', 'crm.pipelines.edit', null],
        'tenant.crm.stages.destroy' => ['DELETE', 'crm/stages/{id}', 'crm.pipelines.edit', null],
        'tenant.crm.loss-reasons.store' => ['POST', 'crm/loss-reasons/store', 'crm.loss_reasons.create', null],
        'tenant.crm.loss-reasons.update' => ['PUT', 'crm/loss-reasons/{id}', 'crm.loss_reasons.edit', null],
        'tenant.crm.loss-reasons.toggle-active' => ['PATCH', 'crm/loss-reasons/{id}/toggle-active', 'crm.loss_reasons.edit', null],
        'tenant.crm.loss-reasons.destroy' => ['DELETE', 'crm/loss-reasons/{id}', 'crm.loss_reasons.delete', null],
        'tenant.crm.contacts.store' => ['POST', 'crm/contacts/store', 'crm.deals.create', 'throttle:crm-quick-contact'],
        'tenant.crm.lookups.contacts' => ['GET', 'crm/lookups/contacts', 'crm.deals.create|crm.deals.edit', 'throttle:crm-lookup'],
        'tenant.crm.lookups.catalog-items' => ['GET', 'crm/lookups/catalog-items', 'crm.deals.create|crm.deals.edit', 'throttle:crm-lookup'],
        'tenant.crm.lookups.owners' => ['GET', 'crm/lookups/owners', 'crm.deal_owners.edit', 'throttle:crm-lookup'],
    ];
}

test('toda rota do CRM exige autenticação e um só middleware de permissão, só com permissões crm.*', function () {
    $routes = crmRoutes();

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();
        $permissions = collect($middleware)->filter(fn ($item) => is_string($item) && str_starts_with($item, 'permission:'));

        expect($permissions)->toHaveCount(1, "Rota {$route->getName()} sem um único middleware de permissão")
            ->and($middleware)->toContain(Authenticate::class);

        foreach (explode('|', crmRoutePermission($route)) as $permission) {
            expect($permission)->toStartWith('crm.', "Rota {$route->getName()} com permissão fora do CRM");
        }
    }

    expect(crmRoutePermission(Route::getRoutes()->getByName('tenant.crm.lookups.contacts')))->toBe('crm.deals.create|crm.deals.edit')
        ->and(crmRoutePermission(Route::getRoutes()->getByName('tenant.crm.lookups.catalog-items')))->toBe('crm.deals.create|crm.deals.edit');
});

test('toda rota do CRM com id restringe o parâmetro a dígitos', function () {
    foreach (crmRoutes() as $route) {
        foreach (['id', 'itemId'] as $parameter) {
            if (! in_array($parameter, $route->parameterNames(), true)) {
                continue;
            }

            expect($route->wheres[$parameter] ?? null)->toBe('[0-9]+', "Rota {$route->getName()}: {$parameter} sem restrição numérica");
        }
    }
});

test('nenhuma escrita do CRM usa permissão de visualização', function () {
    foreach (crmRoutes() as $route) {
        if (array_intersect(['POST', 'PUT', 'PATCH', 'DELETE'], $route->methods()) === []) {
            continue;
        }

        foreach (explode('|', crmRoutePermission($route)) as $permission) {
            expect($permission)->not->toEndWith('.view', "Rota {$route->getName()} de escrita com permissão de visualização");
        }
    }
});

test('as rotas do CRM batem, nome a nome, com a tabela de rotas e permissões do plano', function () {
    $table = crmRoutesTable();

    // As duas rotas do mock (kanban e lista) não mudam nesta feature e não estão na tabela.
    $registered = collect(crmRoutes())
        ->reject(fn (RoutingRoute $route) => in_array($route->getName(), ['tenant.crm.kanban', 'tenant.crm.list'], true))
        ->keyBy(fn (RoutingRoute $route) => $route->getName());

    expect($registered->keys()->sort()->values()->all())->toBe(collect(array_keys($table))->sort()->values()->all());

    foreach ($table as $name => [$method, $uri, $permission, $extra]) {
        $route = $registered[$name];
        $throttles = collect($route->gatherMiddleware())
            ->filter(fn ($item) => is_string($item) && str_starts_with($item, 'throttle:'))
            ->values()
            ->all();

        expect($route->methods()[0])->toBe($method, "Rota {$name}: método")
            ->and($route->uri())->toBe($uri, "Rota {$name}: caminho")
            ->and(crmRoutePermission($route))->toBe($permission, "Rota {$name}: permissão")
            ->and($throttles)->toBe($extra === null ? [] : [$extra], "Rota {$name}: middleware extra");
    }
});

test('as buscas e o cadastro rápido de contato têm limite de requisições', function () {
    $middlewareOf = fn (string $name) => Route::getRoutes()->getByName($name)->gatherMiddleware();

    expect($middlewareOf('tenant.crm.lookups.contacts'))->toContain('throttle:crm-lookup')
        ->and($middlewareOf('tenant.crm.lookups.catalog-items'))->toContain('throttle:crm-lookup')
        ->and($middlewareOf('tenant.crm.lookups.owners'))->toContain('throttle:crm-lookup')
        ->and($middlewareOf('tenant.crm.contacts.store'))->toContain('throttle:crm-quick-contact');
});

test('toda rota do CRM passa pelo middleware que redireciona os usuários de cargo externo', function () {
    foreach (crmRoutes() as $route) {
        expect(in_array(RedirectProposalRestrictedUsersMiddleware::class, $route->gatherMiddleware(), true))->toBeTrue("Rota {$route->getName()} sem o middleware de cargo externo");
    }
});

test('os limitadores do CRM separam usuários de mesmo id em tenants diferentes', function (string $limiterName) {
    $user = (new User)->forceFill(['id' => 1]);
    $limiter = RateLimiter::limiter($limiterName);

    $keyFor = function (string $host) use ($limiter, $user): string {
        $request = Request::create("http://{$host}/crm/lookups/owners");
        $request->setUserResolver(fn () => $user);

        return $limiter($request)->key;
    };

    expect($keyFor('empresa-a.localhost'))->not->toBe($keyFor('empresa-b.localhost'));
})->with(['crm-lookup', 'crm-quick-contact']);
