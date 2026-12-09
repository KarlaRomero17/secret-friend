<?php

namespace App\Enums;

enum DrawStatus: string
{
    case Draft = 'draft';
    case Prepared = 'prepared';
    case Drawn = 'drawn';
    case Notifying = 'notifying';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Prepared => 'Preparado',
            self::Drawn => 'Sorteado',
            self::Notifying => 'Notificando',
            self::Finished => 'Finalizado',
        };
    }
}
