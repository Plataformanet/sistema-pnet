<?php

use App\Models\Service;
use App\Services\ServiceCatalogService;

beforeEach(function () {
    $this->tenant = sharedTenant();
    $this->catalog = app(ServiceCatalogService::class);

    [$this->zeta, $this->alfa, $this->inactive, $this->deleted, $this->agil] = $this->tenant->run(fn () => [
        Service::factory()->create(['name' => 'Zeta Assessoria', 'sell_value' => 300000]),
        Service::factory()->create(['name' => 'Alfa Vistoria', 'sell_value' => 120000, 'description' => null]),
        Service::factory()->inactive()->create(['name' => 'Beta Inativo', 'sell_value' => 50000]),
        tap(Service::factory()->create(['name' => 'Gama Excluído', 'sell_value' => 70000]))->delete(),
        Service::factory()->create(['name' => 'Ágil Despachante', 'sell_value' => 90000]),
    ]);
});

/**
 * Só as opções dos serviços criados no teste, na ordem devolvida.
 *
 * @param  iterable<int, array<string, mixed>>  $options
 * @return array<int, array<string, mixed>>
 */
function ownServiceOptions(iterable $options): array
{
    $ids = [test()->zeta->id, test()->alfa->id, test()->inactive->id, test()->deleted->id, test()->agil->id];

    return collect($options)->filter(fn (array $option) => in_array($option['id'], $ids, true))->values()->all();
}

test('options() devolve só os disponíveis, ordenados por nome, no formato do contrato', function () {
    expect(ownServiceOptions($this->catalog->options($this->tenant)))->toBe([
        ['id' => $this->agil->id, 'name' => 'Ágil Despachante', 'description' => $this->agil->description, 'price' => 90000, 'is_available' => true],
        ['id' => $this->alfa->id, 'name' => 'Alfa Vistoria', 'description' => null, 'price' => 120000, 'is_available' => true],
        ['id' => $this->zeta->id, 'name' => 'Zeta Assessoria', 'description' => $this->zeta->description, 'price' => 300000, 'is_available' => true],
    ]);
});

test('options() com includeIds traz o inativo e o excluído já escolhidos, sem repetir', function () {
    $options = ownServiceOptions($this->catalog->options($this->tenant, [$this->inactive->id, $this->deleted->id, $this->zeta->id]));

    expect(array_column($options, 'name'))->toBe(['Ágil Despachante', 'Alfa Vistoria', 'Beta Inativo', 'Gama Excluído', 'Zeta Assessoria'])
        ->and(array_column($options, 'is_available', 'id'))->toBe([
            $this->agil->id => true,
            $this->alfa->id => true,
            $this->inactive->id => false,
            $this->deleted->id => false,
            $this->zeta->id => true,
        ]);
});

test('resolveSelection() usa o preço de venda como padrão, descarta ID inexistente e remove repetidos', function () {
    $selection = $this->catalog->resolveSelection([
        ['id' => $this->zeta->id],
        ['id' => 999_999],
        ['id' => (string) $this->alfa->id, 'amount' => 100000],
        ['id' => $this->zeta->id, 'amount' => 1],
    ], $this->tenant);

    expect($selection->map(fn (array $item) => [$item['service']->id, $item['amount']])->all())->toBe([
        [$this->zeta->id, 300000],
        [$this->alfa->id, 100000],
    ]);
});

test('resolveSelection() usa o valor gravado para o serviço indisponível sem valor informado', function () {
    $selection = $this->catalog->resolveSelection([
        ['id' => $this->inactive->id],
        ['id' => $this->deleted->id, 'amount' => null],
        ['id' => $this->zeta->id],
    ], $this->tenant, [
        $this->inactive->id => 45000,
        $this->deleted->id => 65000,
        $this->zeta->id => 1000,
    ]);

    expect($selection->map(fn (array $item) => [$item['service']->id, $item['amount']])->all())->toBe([
        [$this->inactive->id, 45000],
        [$this->deleted->id, 65000],
        [$this->zeta->id, 300000],
    ]);
});
