<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * Só o nome; as etapas têm rotas próprias.
 */
class UpdateCrmPipelineRequest extends StoreCrmPipelineRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return Arr::only(parent::rules(), ['name']);
    }

    protected function ignoreId(): ?int
    {
        return (int) $this->route('id');
    }
}
