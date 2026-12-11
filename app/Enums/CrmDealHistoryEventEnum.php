<?php

namespace App\Enums;

/**
 * Eventos do histórico da oportunidade (P21). Não há `unlocked`: nenhum fluxo
 * destrava uma oportunidade.
 */
enum CrmDealHistoryEventEnum: string
{
    case CREATED = 'created';
    case STAGE_CHANGED = 'stage_changed';
    case PIPELINE_CHANGED = 'pipeline_changed';
    case WON = 'won';
    case LOST = 'lost';
    case REOPENED = 'reopened';
    case OWNER_CHANGED = 'owner_changed';
    case LOCKED = 'locked';
    case DELETED = 'deleted';
}
