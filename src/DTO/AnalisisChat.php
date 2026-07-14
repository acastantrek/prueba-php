<?php

declare(strict_types=1);

namespace App\DTO;

use App\Enums\Categoria;
use App\Enums\Sentimiento;

/**
 * Resultado del análisis de una conversación.
 *
 * Cuando la llamada al LLM falla (timeout, error de API, JSON inválido...),
 * $error contendrá el motivo y el resto de campos usan un fallback seguro
 * para que la UI nunca se rompa (ver Requisitos mínimos: manejo de errores).
 */
final readonly class AnalisisChat
{
    public function __construct(
        public string $chatId,
        public ?Categoria $categoria,
        public ?Sentimiento $sentimiento,
        public ?string $resumen,
        public ?string $respuestaSugerida,
        public int $prioridad,
        public bool $esperaRespuesta,
        public ?string $error = null,
    ) {
    }

    public static function exito(
        string $chatId,
        Categoria $categoria,
        Sentimiento $sentimiento,
        string $resumen,
        string $respuestaSugerida,
        int $prioridad,
        bool $esperaRespuesta,
    ): self {
        return new self(
            chatId: $chatId,
            categoria: $categoria,
            sentimiento: $sentimiento,
            resumen: $resumen,
            respuestaSugerida: $respuestaSugerida,
            prioridad: $prioridad,
            esperaRespuesta: $esperaRespuesta,
            error: null,
        );
    }

    public static function error(string $chatId, string $mensajeError, bool $esperaRespuesta = false): self
    {
        return new self(
            chatId: $chatId,
            categoria: null,
            sentimiento: null,
            resumen: null,
            respuestaSugerida: null,
            prioridad: 0,
            esperaRespuesta: $esperaRespuesta,
            error: $mensajeError,
        );
    }

    public function tieneError(): bool
    {
        return $this->error !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'chat_id' => $this->chatId,
            'categoria' => $this->categoria?->value,
            'sentimiento' => $this->sentimiento?->value,
            'resumen' => $this->resumen,
            'respuesta_sugerida' => $this->respuestaSugerida,
            'prioridad' => $this->prioridad,
            'espera_respuesta' => $this->esperaRespuesta,
            'error' => $this->error,
        ];
    }
}
