<?php

namespace App\Enums;

/**
 * Códigos fixos das recusas de estado da oportunidade (P10), com a mensagem
 * em pt-BR. Guarda também as três guardas da perda (`reason_required`,
 * `system_reason` e `inactive_reason`), que pela rota já são barradas pelo
 * request. O `not_deletable` não acontece na 002: existe para a
 * `proposta-no-funil`.
 */
enum CrmTransitionRefusalEnum: string
{
    case LOCKED = 'locked';
    case NOT_OPEN = 'not_open';
    case ALREADY_CLOSED = 'already_closed';
    case NOT_WON = 'not_won';
    case REASON_REQUIRED = 'reason_required';
    case SYSTEM_REASON = 'system_reason';
    case INACTIVE_REASON = 'inactive_reason';
    case NOT_REOPENABLE = 'not_reopenable';
    case NOT_CLOSED = 'not_closed';
    case INACTIVE_PIPELINE = 'inactive_pipeline';
    case NOT_DELETABLE = 'not_deletable';

    /**
     * Mensagem da recusa. Os marcadores (`:motivo`) são trocados pelos valores
     * de `$replace`, como em `__()`.
     *
     * @param  array<string, string>  $replace
     */
    public function message(array $replace = []): string
    {
        $message = match ($this) {
            self::LOCKED => 'Esta oportunidade está travada: :motivo.',
            self::NOT_OPEN => 'Só uma oportunidade em aberto pode ser alterada.',
            self::ALREADY_CLOSED => 'Esta oportunidade já foi encerrada.',
            self::NOT_WON => 'Só uma oportunidade ganha pode ser perdida pelo sistema.',
            self::REASON_REQUIRED => 'Informe o motivo da perda.',
            self::SYSTEM_REASON => 'Este motivo é reservado ao sistema.',
            self::INACTIVE_REASON => 'Este motivo está desativado.',
            self::NOT_REOPENABLE => 'Esta oportunidade foi encerrada pelo cancelamento da proposta. Crie uma nova oportunidade.',
            self::NOT_CLOSED => 'Só uma oportunidade ganha ou perdida pode ser reaberta.',
            self::INACTIVE_PIPELINE => 'O funil desta oportunidade está desativado. Reative o funil antes de reabrir.',
            self::NOT_DELETABLE => 'Esta oportunidade não pode ser excluída.',
        };

        foreach ($replace as $key => $value) {
            $message = str_replace(':'.$key, $value, $message);
        }

        return $message;
    }
}
