<?php

namespace App\Http\Requests;

use App\Models\Quote;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class UpdateQuoteRequest extends StoreQuoteRequest
{
    /**
     * O banco já gravado no orçamento continua válido mesmo se foi excluído.
     */
    protected function bankRule(): Exists
    {
        $current = Quote::whereKey($this->route('id'))->value('bank_id');

        return Rule::exists('banks', 'id')->where(fn ($query) => $query->where(
            fn ($query) => $query->whereNull('deleted_at')->when($current, fn ($query) => $query->orWhere('id', $current))
        ));
    }

    /**
     * Os serviços já gravados no orçamento continuam válidos mesmo se ficaram
     * inativos ou foram excluídos (J4).
     */
    protected function serviceRule(): Exists
    {
        $currentIds = Quote::find($this->route('id'))?->services()->pluck('services.id')->all() ?? [];

        return Rule::exists('services', 'id')->where(fn ($query) => $query->where(
            fn ($query) => $query->where(fn ($query) => $query->where('status', true)->whereNull('deleted_at'))->orWhereIn('id', $currentIds)
        ));
    }
}
