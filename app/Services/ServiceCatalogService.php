<?php

namespace App\Services;

use App\Models\Service;
use App\Models\Tenant;
use Illuminate\Support\Collection;

class ServiceCatalogService
{
    public function store(array $data, Tenant $tenant): Service
    {
        return $tenant->run(fn () => Service::create($data));
    }

    public function update(string $id, array $data, Tenant $tenant): bool
    {
        return $tenant->run(fn () => Service::findOrFail($id)->update($data));
    }

    public function findAll(Tenant $tenant): Collection
    {
        return $tenant->run(fn () => Service::all());
    }

    public function findAllActive(Tenant $tenant): Collection
    {
        return $tenant->run(fn () => Service::where('status', true)->get());
    }

    public function findById(string $id, Tenant $tenant): Service
    {
        return $tenant->run(fn () => Service::findOrFail($id));
    }

    public function delete(string $id, Tenant $tenant): bool
    {
        return $tenant->run(fn () => Service::findOrFail($id)->delete());
    }

    /**
     * Serviços que podem ser escolhidos num orçamento, ordenados por nome. Os
     * de `$includeIds` entram mesmo se inativos ou excluídos, para a edição de
     * um orçamento que já os tem (J4).
     *
     * @param  array<int, int|string>  $includeIds
     * @return Collection<int, array{id: int, name: string, description: ?string, price: int, is_available: bool}>
     */
    public function options(Tenant $tenant, array $includeIds = []): Collection
    {
        return $tenant->run(function () use ($includeIds) {
            $query = Service::available();

            if ($includeIds !== []) {
                $query->union(Service::withTrashed()->whereKey($includeIds));
            }

            return $query->ordered()->get()
                ->map(fn (Service $service) => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'description' => $service->description,
                    'price' => $service->sell_value,
                    'is_available' => $service->isAvailable(),
                ])
                ->values();
        });
    }

    /**
     * Serviços escolhidos com o valor efetivo: o negociado, quando informado;
     * senão o valor já gravado, para o serviço indisponível que já estava no
     * orçamento (J4); senão o preço de venda. IDs inexistentes são descartados
     * e repetidos, removidos.
     *
     * @param  array<int, array{id: int|string, amount?: int|null}>  $selection
     * @param  array<int, int>  $currentAmounts  `service_id => amount` do orçamento em edição
     * @return Collection<int, array{service: Service, amount: int}>
     */
    public function resolveSelection(array $selection, Tenant $tenant, array $currentAmounts = []): Collection
    {
        return $tenant->run(function () use ($selection, $currentAmounts) {
            $services = Service::withTrashed()->whereKey(array_column($selection, 'id'))->get()->keyBy('id');

            return collect($selection)
                ->filter(fn (array $item) => $services->has((int) $item['id']))
                ->unique(fn (array $item) => (int) $item['id'])
                ->map(function (array $item) use ($services, $currentAmounts) {
                    $service = $services->get((int) $item['id']);

                    return [
                        'service' => $service,
                        'amount' => isset($item['amount'])
                            ? (int) $item['amount']
                            : $this->defaultAmount($service, $currentAmounts),
                    ];
                })
                ->values();
        });
    }

    /**
     * @param  array<int, int>  $currentAmounts
     */
    private function defaultAmount(Service $service, array $currentAmounts): int
    {
        if (! $service->isAvailable() && isset($currentAmounts[$service->id])) {
            return (int) $currentAmounts[$service->id];
        }

        return $service->sell_value;
    }
}
