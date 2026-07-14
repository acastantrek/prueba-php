<?php

declare(strict_types=1);

namespace App\Service;

use App\DTO\Conversacion;
use App\Exception\LlmException;

interface LlmClientInterface
{
    /**
     * Analiza el historial completo de la conversación y devuelve el
     * resultado ya decodificado desde el JSON estricto que forzamos al LLM.
     *
     * @return array{categoria: string, sentimiento: string, resumen: string, respuesta_sugerida: string}
     *
     * @throws LlmException si la API falla, tarda demasiado o responde algo no parseable.
     */
    public function analizarConversacion(Conversacion $conversacion): array;
}
