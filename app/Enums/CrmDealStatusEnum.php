<?php

namespace App\Enums;

/**
 * Status da oportunidade do CRM. A trava (`locked_at`) é à parte.
 */
enum CrmDealStatusEnum: string
{
    case OPEN = 'open';
    case WON = 'won';
    case LOST = 'lost';
}
