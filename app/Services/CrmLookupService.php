<?php

namespace App\Services;

use App\Enums\CrmDealItemTypeEnum;
use App\Models\Contact;
use App\Models\Product;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Buscas de apoio do Vendedor no CRM (P13): contatos, produtos e serviços, e
 * donos. A busca de contatos não devolve o documento, nem mascarado, nem o
 * telefone ou o e-mail (P-08).
 */
class CrmLookupService
{
    /** Máximo de resultados das buscas de contatos e de itens. */
    private const LIMIT = 20;

    /**
     * Contatos ativos. Com um CPF ou CNPJ completo (com ou sem máscara),
     * procura pela igualdade do documento, nunca por `LIKE`; senão, pelo nome
     * e pelo nome fantasia.
     *
     * @return array<int, array{id: int, name: string, fantasy_name: string|null, type: string}>
     */
    public function contacts(string $q, Tenant $tenant): array
    {
        return $tenant->run(function () use ($q) {
            $term = $this->containsTerm($q);
            $digits = str_replace(['.', '-', '/', ' '], '', $q);
            $isDocument = ctype_digit($digits) && in_array(strlen($digits), [11, 14], true);

            return Contact::query()
                ->when(
                    $isDocument,
                    fn (Builder $query) => $query->where('cpf_cnpj', $digits),
                    fn (Builder $query) => $query->where(fn (Builder $query) => $query
                        ->where('name_corporatereason', 'like', $term)
                        ->orWhere('fantasy_name', 'like', $term)),
                )
                ->orderBy('name_corporatereason')
                ->limit(self::LIMIT)
                ->get(['id', 'name_corporatereason', 'fantasy_name', 'type'])
                ->map(fn (Contact $contact) => [
                    'id' => $contact->id,
                    'name' => $contact->name_corporatereason,
                    'fantasy_name' => $contact->fantasy_name,
                    'type' => $contact->type,
                ])
                ->all();
        });
    }

    /**
     * Produtos ou serviços disponíveis pelo nome. Lista vazia quando o módulo
     * do tipo está inativo no tenant (ou para o item livre).
     *
     * @return array<int, array{id: int, name: string, sell_value: int}>
     */
    public function catalogItems(CrmDealItemTypeEnum $type, string $q, Tenant $tenant): array
    {
        $model = match ($type) {
            CrmDealItemTypeEnum::PRODUCT => Product::class,
            CrmDealItemTypeEnum::SERVICE => Service::class,
            CrmDealItemTypeEnum::CUSTOM => null,
        };

        if ($model === null) {
            return [];
        }

        $module = $type === CrmDealItemTypeEnum::PRODUCT ? 'products' : 'services';

        if (! $tenant->hasModule([$module])[$module]) {
            return [];
        }

        return $tenant->run(fn () => $model::available()
            ->where('name', 'like', $this->containsTerm($q))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get(['id', 'name', 'sell_value'])
            ->map(fn (Product|Service $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'sell_value' => $item->sell_value,
            ])
            ->all());
    }

    /**
     * Todos os donos válidos (`User::eligibleCrmOwners()`), por nome.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function owners(Tenant $tenant): array
    {
        return $tenant->run(fn () => User::eligibleCrmOwners()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
            ->all());
    }

    /**
     * Padrão `LIKE` de "contém", com `%`, `_` e `\` do termo escapados: o
     * termo do usuário é procurado como texto, não como curinga.
     */
    private function containsTerm(string $q): string
    {
        return '%'.addcslashes($q, '%_\\').'%';
    }
}
