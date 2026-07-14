<?php

declare(strict_types=1);

namespace App\DTO;

use App\Enums\RolMensaje;

final readonly class Mensaje
{
    public function __construct(
        public RolMensaje $rol,
        public string $contenido,
        public string $timestamp = '',
    ) {
    }

    /**
     * @param array{role: string, content: string, timestamp?: string} $datos
     */
    public static function fromArray(array $datos): self
    {
        return new self(
            rol: RolMensaje::from($datos['role']),
            contenido: (string) $datos['content'],
            timestamp: (string) ($datos['timestamp'] ?? ''),
        );
    }
}
