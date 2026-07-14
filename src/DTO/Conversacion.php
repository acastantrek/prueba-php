<?php

declare(strict_types=1);

namespace App\DTO;

use App\Enums\RolMensaje;

final readonly class Conversacion
{
    /**
     * @param Mensaje[] $mensajes
     */
    public function __construct(
        public string $chatId,
        public string $clienteNombre,
        public string $clienteTelefono,
        public array $mensajes,
    ) {
    }

    /**
     * @param array{
     *   chat_id: string,
     *   customer_name: string,
     *   messages: array<int, array{role: string, content: string, timestamp?: string}>
     * } $datos
     */
    public static function fromArray(array $datos): self
    {
        $mensajes = array_map(
            static fn (array $m): Mensaje => Mensaje::fromArray($m),
            $datos['messages'] ?? []
        );

        return new self(
            chatId: (string) $datos['chat_id'],
            clienteNombre: (string) ($datos['customer_name'] ?? 'Cliente sin nombre'),
            clienteTelefono: (string) ($datos['customer_phone'] ?? ''),
            mensajes: $mensajes,
        );
    }

    /**
     * Construye el transcript completo (memoria de la conversación) que se
     * enviará al LLM, para que el análisis tenga en cuenta todo el historial
     * y no solo el último mensaje.
     */
    public function transcript(): string
    {
        $lineas = [];
        foreach ($this->mensajes as $mensaje) {
            $autor = $mensaje->rol === RolMensaje::CLIENTE ? $this->clienteNombre : 'Agente';
            $prefijo = $mensaje->timestamp !== '' ? "[{$mensaje->timestamp}] " : '';
            $lineas[] = sprintf('%s%s: %s', $prefijo, $autor, $mensaje->contenido);
        }

        return implode("\n", $lineas);
    }

    public function ultimoMensajeEsDeCliente(): bool
    {
        if ($this->mensajes === []) {
            return false;
        }

        $ultimo = $this->mensajes[array_key_last($this->mensajes)];

        return $ultimo->rol === RolMensaje::CLIENTE;
    }

    public function numeroMensajesCliente(): int
    {
        return count(array_filter(
            $this->mensajes,
            static fn (Mensaje $m): bool => $m->rol === RolMensaje::CLIENTE
        ));
    }
}
