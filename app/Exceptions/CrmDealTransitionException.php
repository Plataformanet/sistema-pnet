<?php

namespace App\Exceptions;

use App\Enums\CrmTransitionRefusalEnum;
use App\Models\CrmDeal;
use Exception;

/**
 * Recusa de estado da oportunidade do CRM (P10). Guarda o código da recusa
 * para quem chama em código (testes, `proposta-no-funil`); pela rota, a
 * mensagem chega como flash `warning`.
 */
class CrmDealTransitionException extends Exception
{
    /**
     * @param  array<string, string>  $replace  substituições da mensagem (ex.: `['motivo' => $deal->locked_reason]`)
     */
    public function __construct(public readonly CrmTransitionRefusalEnum $refusal, array $replace = [])
    {
        parent::__construct($refusal->message($replace));
    }

    /**
     * Recusa `locked`, com o motivo da trava na mensagem.
     */
    public static function locked(CrmDeal $deal): self
    {
        return new self(CrmTransitionRefusalEnum::LOCKED, ['motivo' => (string) $deal->locked_reason]);
    }
}
