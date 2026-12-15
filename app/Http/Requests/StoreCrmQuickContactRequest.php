<?php

namespace App\Http\Requests;

use App\Enums\PersonTypeEnum;
use App\Rules\CnpjRule;
use App\Rules\CpfRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cadastro rápido de contato pelo CRM (P13): sem endereço. O documento chega
 * com ou sem máscara e segue só com dígitos.
 */
class StoreCrmQuickContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('cpf_cnpj'))) {
            $this->merge(['cpf_cnpj' => preg_replace('/\D/', '', $this->input('cpf_cnpj'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(PersonTypeEnum::class)],
            'cpf_cnpj' => [
                'required',
                'string',
                Rule::when($this->input('type') === PersonTypeEnum::INDIVIDUAL->value, [new CpfRule]),
                Rule::when($this->input('type') === PersonTypeEnum::COMPANY->value, [new CnpjRule]),
            ],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'cell_phone' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome.',
            'name.string' => 'Informe um nome válido.',
            'name.max' => 'O nome deve ter no máximo 255 caracteres.',
            'type.required' => 'Selecione o tipo.',
            'type.enum' => 'O tipo deve ser Pessoa Física ou Pessoa Jurídica.',
            'cpf_cnpj.required' => 'O CPF/CNPJ é obrigatório.',
            'cpf_cnpj.string' => 'Informe um CPF/CNPJ válido.',
            'email.required' => 'O e-mail é obrigatório.',
            'email.email' => 'Informe um e-mail válido.',
            'email.max' => 'O e-mail deve ter no máximo 255 caracteres.',
            'phone.required' => 'O telefone é obrigatório.',
            'phone.string' => 'Informe um telefone válido.',
            'phone.max' => 'O telefone deve ter no máximo 20 caracteres.',
            'cell_phone.max' => 'O celular deve ter no máximo 20 caracteres.',
            'cell_phone.string' => 'Informe um celular válido.',
        ];
    }
}
