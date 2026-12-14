<?php

namespace App\Http\Requests;

use App\Enums\CrmDealPriorityEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Criação da oportunidade, com os itens opcionais. O dono válido, a etapa do
 * funil e a disponibilidade dos itens são conferidos no service.
 */
class StoreCrmDealRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->whereNull('deleted_at')],
            'crm_pipeline_id' => ['required', 'integer', Rule::exists('crm_pipelines', 'id')],
            'crm_stage_id' => ['nullable', 'integer', Rule::exists('crm_stages', 'id')],
            'priority' => ['required', Rule::enum(CrmDealPriorityEnum::class)],
            'expected_close_date' => ['nullable', 'date'],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'items' => ['nullable', 'array'],
            ...StoreCrmDealItemRequest::itemRules('items.*.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Informe o título da oportunidade.',
            'title.string' => 'Informe um título válido.',
            'title.max' => 'O título deve ter no máximo 150 caracteres.',
            'contact_id.required' => 'Selecione o contato.',
            'contact_id.integer' => 'O contato selecionado não existe.',
            'contact_id.exists' => 'O contato selecionado não existe.',
            'crm_pipeline_id.required' => 'Selecione o funil.',
            'crm_pipeline_id.integer' => 'O funil selecionado não existe.',
            'crm_pipeline_id.exists' => 'O funil selecionado não existe.',
            'crm_stage_id.exists' => 'A etapa selecionada não existe.',
            'crm_stage_id.integer' => 'A etapa selecionada não existe.',
            'priority.required' => 'Selecione a prioridade.',
            'priority.enum' => 'Prioridade inválida.',
            'expected_close_date.date' => 'Informe uma data prevista válida.',
            'user_id.exists' => 'O usuário selecionado não existe.',
            'user_id.integer' => 'O usuário selecionado não existe.',
            'items.array' => 'Os itens são inválidos.',
            ...StoreCrmDealItemRequest::itemMessages('items.*.'),
        ];
    }
}
