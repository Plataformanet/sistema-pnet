<?php

namespace App\Enums;

/**
 * Tipo do item da oportunidade: produto, serviço ou item livre (P15, P16).
 */
enum CrmDealItemTypeEnum: string
{
    case PRODUCT = 'product';
    case SERVICE = 'service';
    case CUSTOM = 'custom';
}
