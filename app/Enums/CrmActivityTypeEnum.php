<?php

namespace App\Enums;

/**
 * Tipo da atividade da oportunidade do CRM.
 */
enum CrmActivityTypeEnum: string
{
    case CALL = 'call';
    case MEETING = 'meeting';
    case EMAIL = 'email';
    case TASK = 'task';
    case NOTE = 'note';

    public function label(): string
    {
        return match ($this) {
            self::CALL => 'Ligação',
            self::MEETING => 'Reunião',
            self::EMAIL => 'E-mail',
            self::TASK => 'Tarefa',
            self::NOTE => 'Anotação',
        };
    }
}
