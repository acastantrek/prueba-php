<?php

declare(strict_types=1);

namespace App\Service;

use App\DTO\Conversacion;
use App\Enums\Categoria;
use App\Enums\Sentimiento;

/**
 * "Propón una idea" (punto extra del enunciado):
 *
 * Además de categorizar y medir el sentimiento, calculamos localmente
 * (sin gastar tokens de LLM) una prioridad de 1 a 5 para poder ordenar
 * la bandeja del agente humano por urgencia REAL, combinando:
 *
 *   - el sentimiento del cliente,
 *   - si la categoría suele ser sensible al tiempo (facturación/devolución),
 *   - si el cliente lleva varios mensajes seguidos sin respuesta del agente.
 *
 * Esto convierte el triaje en algo accionable: no solo "qué dice el chat"
 * sino "qué chat debo abrir primero".
 */
final class PriorityScorer
{
    private const array CATEGORIAS_SENSIBLES_AL_TIEMPO = [
        Categoria::FACTURACION,
        Categoria::DEVOLUCION,
    ];

    public function calcular(Conversacion $conversacion, Sentimiento $sentimiento, Categoria $categoria): int
    {
        // El spam nunca debe robar atención al agente, aunque el modelo
        // detecte un "sentimiento" llamativo en el texto promocional.
        if ($categoria === Categoria::SPAM) {
            return 1;
        }

        $puntuacion = 1 + $sentimiento->peso();

        if (in_array($categoria, self::CATEGORIAS_SENSIBLES_AL_TIEMPO, true)) {
            $puntuacion += 1;
        }

        if ($conversacion->ultimoMensajeEsDeCliente()) {
            $puntuacion += 1;
        }

        return max(1, min(5, $puntuacion));
    }
}
