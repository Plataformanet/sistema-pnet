<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\RolesEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'photo',
        'password',
        'status',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'photo_url',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'position' => RolesEnum::class,
            'status' => 'boolean',
        ];
    }

    /**
     * Indica se o usuário só tem cargos externos às propostas (Parceiro,
     * Vendedor do imóvel e Cliente): ele vê apenas as propostas vinculadas a
     * ele e não recebe os dados pessoais das demais partes. Quem tem qualquer
     * outro cargo, ou nenhum cargo, não é restrito.
     */
    public function hasOnlyProposalRestrictedRoles(): bool
    {
        $roles = $this->getRoleNames();

        return $roles->isNotEmpty() && $roles->diff(RolesEnum::proposalRestrictedLabels())->isEmpty();
    }

    /**
     * Donos válidos de oportunidade do CRM (decisão 13): ativos, não excluídos
     * e com `crm.deals.edit`, pelo cargo ou como permissão direta. É a única
     * definição de dono válido do CRM: o cadastro, a transferência e a busca
     * de donos usam este escopo.
     *
     * Não usa `User::permission()`, que lança `PermissionDoesNotExist` quando a
     * permissão não existe no tenant: aqui o resultado é só uma lista vazia.
     */
    public function scopeEligibleCrmOwners(Builder $query): Builder
    {
        $permission = 'crm.deals.edit';

        return $query
            ->where('status', true)
            ->where(fn (Builder $query) => $query
                ->whereHas('roles.permissions', fn (Builder $query) => $query->where('name', $permission))
                ->orWhereHas('permissions', fn (Builder $query) => $query->where('name', $permission)));
    }

    /**
     * Retorna a URL da foto de perfil se existente.
     */
    public function getPhotoUrlAttribute(): ?string
    {
        if (! $this->photo) {
            return null;
        }

        try {
            if (tenancy()->initialized) {
                return route('tenant.profile.avatar').'?v='.($this->updated_at ? strtotime((string) $this->updated_at) : time());
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }
}
