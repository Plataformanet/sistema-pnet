<?php

namespace App\Policies;

use App\Models\CrmActivity;
use App\Models\CrmDeal;
use App\Models\User;

/**
 * Quem pode agir numa oportunidade do CRM (decisão 12 e a coluna "Quem" da
 * matriz). Nenhuma ability olha o status nem a trava: essas regras ficam no
 * service e nas Actions. A permissão da rota completa a regra.
 */
class CrmDealPolicy
{
    /**
     * O dono, ou quem tem `crm.all_deals.view` ou `crm.all_deals.edit`.
     */
    public function view(User $user, CrmDeal $deal): bool
    {
        return $deal->isVisibleTo($user);
    }

    /**
     * O dono, ou quem tem `crm.all_deals.edit`.
     */
    public function update(User $user, CrmDeal $deal): bool
    {
        return $deal->user_id === $user->id || $user->checkPermissionTo('crm.all_deals.edit');
    }

    /**
     * Quem vê a oportunidade e é o autor da atividade, ou tem
     * `crm.all_deals.edit`. Recebe a oportunidade como primeiro registro, como
     * o `ProposalPolicy::downloadDocument`, porque o Gate escolhe a policy pela
     * classe do primeiro registro.
     */
    public function updateActivity(User $user, CrmDeal $deal, CrmActivity $activity): bool
    {
        return $this->managesActivity($user, $deal, $activity);
    }

    /**
     * A mesma regra do {@see updateActivity()}.
     */
    public function deleteActivity(User $user, CrmDeal $deal, CrmActivity $activity): bool
    {
        return $this->managesActivity($user, $deal, $activity);
    }

    private function managesActivity(User $user, CrmDeal $deal, CrmActivity $activity): bool
    {
        if (! $this->view($user, $deal)) {
            return false;
        }

        return (int) $activity->user_id === $user->id || $user->checkPermissionTo('crm.all_deals.edit');
    }
}
