<?php

namespace App\Exceptions;

use Exception;

/**
 * O orçamento tem serviço inativo ou excluído e não pode virar proposta (J3).
 */
class QuoteHasUnavailableServicesException extends Exception
{
    public function __construct(string $message = 'O orçamento tem serviço inativo ou excluído. Remova esse serviço do orçamento antes de gerar a proposta.')
    {
        parent::__construct($message);
    }
}
