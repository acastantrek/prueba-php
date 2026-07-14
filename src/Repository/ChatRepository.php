<?php

declare(strict_types=1);

namespace App\Repository;

use App\DTO\Conversacion;

final class ChatRepository
{
    public function __construct(private readonly string $rutaJson)
    {
    }

    /**
     * @return Conversacion[]
     */
    public function obtenerTodas(): array
    {
        if (!is_file($this->rutaJson)) {
            throw new \RuntimeException("No se encuentra el archivo mock: {$this->rutaJson}");
        }

        $contenido = file_get_contents($this->rutaJson);
        if ($contenido === false) {
            throw new \RuntimeException("No se pudo leer: {$this->rutaJson}");
        }

        $datos = json_decode($contenido, true);
        if (!is_array($datos)) {
            throw new \RuntimeException('mock_chats.json no contiene un JSON válido');
        }

        return array_map(
            static fn (array $chat): Conversacion => Conversacion::fromArray($chat),
            $datos
        );
    }
}
