<?php

namespace App\Models;

use App\Enums\ContactTypeEnum;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contact extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'type',
        'name_corporatereason',
        'fantasy_name',
        'cpf_cnpj',
        'email',
        'phone',
        'cell_phone',
    ];

    /**
     * O documento é sempre gravado só com dígitos (RN-CAD-01), qualquer que
     * seja a origem: cadastro, proposta ou factory.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function cpfCnpj(): Attribute
    {
        return Attribute::set(
            fn (?string $value): ?string => $value === null ? null : (string) preg_replace('/\D/', '', $value)
        );
    }

    public function address()
    {
        return $this->hasOne(Address::class);
    }

    public function employee()
    {
        return $this->hasOne(Employee::class);
    }

    public function supplier()
    {
        return $this->hasOne(Supplier::class);
    }

    public function client()
    {
        return $this->hasOne(Client::class);
    }

    public function applicant()
    {
        return $this->hasOne(Applicant::class);
    }

    public function seller()
    {
        return $this->hasOne(Seller::class);
    }

    public function financialContacts()
    {
        return $this->hasMany(FinancialContact::class);
    }

    /**
     * @return HasMany<CrmDeal, $this>
     */
    public function crmDeals(): HasMany
    {
        return $this->hasMany(CrmDeal::class, 'contact_id');
    }

    /**
     * Indica se o contato ainda possui algum papel cadastral vinculado.
     */
    public function hasRemainingRoles(): bool
    {
        return static::withTrashed()
            ->whereKey($this->getKey())
            ->where(fn ($query) => $query
                ->whereHas('client')
                ->orWhereHas('supplier')
                ->orWhereHas('employee')
                ->orWhereHas('applicant')
                ->orWhereHas('seller')
                ->orWhereHas('crmDeals'))
            ->exists();
    }

    /**
     * Indica se o contato possui lançamentos financeiros vinculados ao papel informado.
     *
     * O vínculo em `financial_contacts` é por par (contato, tipo), então contas a pagar
     * do fornecedor não impedem a exclusão do mesmo contato como cliente.
     */
    public function hasFinancialEntriesAs(ContactTypeEnum $type): bool
    {
        return $this->financialContacts()
            ->where('type', $type->value)
            ->where(fn ($query) => $query
                ->whereHas('accountsPayable')
                ->orWhereHas('accountsReceivable'))
            ->exists();
    }

    /**
     * Indica se o contato possui qualquer lançamento financeiro vinculado.
     */
    public function hasFinancialEntries(): bool
    {
        return $this->financialContacts()
            ->where(fn ($query) => $query
                ->whereHas('accountsPayable')
                ->orWhereHas('accountsReceivable'))
            ->exists();
    }

    /**
     * Remove o contato e o endereço quando ele deixa de ter qualquer papel cadastral.
     *
     * Contatos com lançamentos financeiros de outros papéis são preservados, pois a
     * exclusão quebraria as referências do módulo financeiro.
     */
    public function deleteIfOrphaned(): void
    {
        if ($this->hasRemainingRoles() || $this->hasFinancialEntries()) {
            return;
        }

        $this->address()->delete();
        $this->delete();
    }
}
