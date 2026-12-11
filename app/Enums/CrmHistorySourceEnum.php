<?php

namespace App\Enums;

/**
 * Quem gerou a entrada do histórico: um usuário ou o sistema (P21).
 */
enum CrmHistorySourceEnum: string
{
    case USER = 'user';
    case SYSTEM = 'system';
}
