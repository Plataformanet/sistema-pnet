<?php

use App\Enums\RolesEnum;
use App\Models\CrmActivity;
use App\Models\CrmDeal;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\CrmDealPolicy;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->tenant = sharedTenant();
    $this->policy = new CrmDealPolicy;
});

afterEach(function () {
    // Os casos criam permissões dentro da transação do teste.
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

/**
 * Usuário do tenant com as permissões diretas informadas.
 *
 * @param  array<int, string>  $permissions
 */
function crmPolicyUser(Tenant $tenant, array $permissions = ['crm.deals.edit']): User
{
    return $tenant->run(function () use ($permissions) {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    });
}

test('J5: o dono vê e altera; outro vendedor não; o Gestor vê e altera as duas', function () {
    $sellerA = crmPolicyUser($this->tenant);
    $sellerB = crmPolicyUser($this->tenant);
    // O Gestor recebe as permissões pelo cargo, como no padrão do CRM.
    $managerPermissions = ['crm.deals.edit', 'crm.all_deals.view', 'crm.all_deals.edit'];
    $this->tenant->run(fn () => array_map(fn (string $name) => Permission::findOrCreate($name, 'web'), $managerPermissions));
    $manager = userWithRole($this->tenant, RolesEnum::MANAGER, $managerPermissions);

    $this->tenant->run(function () use ($sellerA, $sellerB, $manager) {
        $dealA = CrmDeal::factory()->create(['user_id' => $sellerA->id]);
        $dealB = CrmDeal::factory()->create(['user_id' => $sellerB->id]);

        expect($this->policy->view($sellerA, $dealA))->toBeTrue()
            ->and($this->policy->update($sellerA, $dealA))->toBeTrue()
            ->and($this->policy->view($sellerA, $dealB))->toBeFalse()
            ->and($this->policy->update($sellerA, $dealB))->toBeFalse();

        foreach ([$dealA, $dealB] as $deal) {
            expect($this->policy->view($manager, $deal))->toBeTrue()
                ->and($this->policy->update($manager, $deal))->toBeTrue();
        }
    });
});

test('crm.all_deals.view sem edit vê mas não altera; crm.all_deals.edit sem view também vê', function () {
    $owner = crmPolicyUser($this->tenant);
    $viewer = crmPolicyUser($this->tenant, ['crm.deals.edit', 'crm.all_deals.view']);
    $editor = crmPolicyUser($this->tenant, ['crm.deals.edit', 'crm.all_deals.edit']);

    $this->tenant->run(function () use ($owner, $viewer, $editor) {
        $deal = CrmDeal::factory()->create(['user_id' => $owner->id]);

        expect($this->policy->view($viewer, $deal))->toBeTrue()
            ->and($this->policy->update($viewer, $deal))->toBeFalse()
            ->and($this->policy->view($editor, $deal))->toBeTrue()
            ->and($this->policy->update($editor, $deal))->toBeTrue();
    });
});

test('a policy não olha a trava: update numa travada é permitido ao dono', function () {
    $owner = crmPolicyUser($this->tenant);

    $this->tenant->run(function () use ($owner) {
        $deal = CrmDeal::factory()->won()->locked()->create(['user_id' => $owner->id]);

        expect(Gate::forUser($owner)->allows('update', $deal))->toBeTrue();
    });
});

test('J9 pela Gate: o autor e quem tem crm.all_deals.edit alteram a atividade; um terceiro que só vê não', function () {
    $owner = crmPolicyUser($this->tenant);
    $author = crmPolicyUser($this->tenant, ['crm.deals.edit', 'crm.all_deals.view']);
    $editor = crmPolicyUser($this->tenant, ['crm.deals.edit', 'crm.all_deals.edit']);
    $thirdViewer = crmPolicyUser($this->tenant, ['crm.deals.edit', 'crm.all_deals.view']);

    $this->tenant->run(function () use ($owner, $author, $editor, $thirdViewer) {
        $deal = CrmDeal::factory()->create(['user_id' => $owner->id]);
        $activity = CrmActivity::factory()->create(['crm_deal_id' => $deal->id, 'user_id' => $author->id]);

        foreach (['updateActivity', 'deleteActivity'] as $ability) {
            expect(Gate::forUser($author)->allows($ability, [$deal, $activity]))->toBeTrue()
                ->and(Gate::forUser($editor)->allows($ability, [$deal, $activity]))->toBeTrue()
                ->and(Gate::forUser($thirdViewer)->allows($ability, [$deal, $activity]))->toBeFalse()
                ->and(Gate::forUser($owner)->allows($ability, [$deal, $activity]))->toBeFalse();
        }
    });
});
