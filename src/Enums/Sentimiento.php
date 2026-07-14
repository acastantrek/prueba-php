<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Sentimiento actual del cliente en el momento del último mensaje.
 */
enum Sentimiento: string
{
    case POSITIVO = 'POSITIVO';
    case NEUTRAL = 'NEUTRAL';
    case NEGATIVO = 'NEGATIVO';
    case FRUSTRADO = 'FRUSTRADO';

    /**
     * Peso usado por el PriorityScorer para calcular la urgencia del chat.
     */
    public function peso(): int
    {
        return match ($this) {
            self::FRUSTRADO => 4,
            self::NEGATIVO => 3,
            self::NEUTRAL => 1,
            self::POSITIVO => 0,
        };
    }
}
