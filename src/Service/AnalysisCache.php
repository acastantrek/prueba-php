<?php

declare(strict_types=1);

namespace App\Service;

use App\DTO\AnalisisChat;
use App\Enums\Categoria;
use App\Enums\Sentimiento;

/**
 * Cachea el resultado de cada chat en un archivo JSON para no volver a
 * gastar llamadas a la API de Gemini en cada refresco de la vista web.
 * Solo cachea análisis exitosos: si hubo error, se reintenta en la
 * siguiente carga (demuestra resiliencia real, no solo en el primer intento).
 */
final class AnalysisCache
{
    public function __construct(private readonly string $directorio)
    {
        if (!is_dir($this->directorio)) {
            mkdir($this->directorio, 0755, true);
        }
    }

    public function obtener(string $chatId): ?AnalisisChat
    {
        $ruta = $this->rutaPara($chatId);
        if (!is_file($ruta)) {
            return null;
        }

        $datos = json_decode((string) file_get_contents($ruta), true);
        if (!is_array($datos) || ($datos['error'] ?? null) !== null) {
            return null;
        }

        return AnalisisChat::exito(
            chatId: $datos['chat_id'],
            categoria: Categoria::from($datos['categoria']),
            sentimiento: Sentimiento::from($datos['sentimiento']),
            resumen: $datos['resumen'],
            respuestaSugerida: $datos['respuesta_sugerida'],
            prioridad: $datos['prioridad'],
            esperaRespuesta: $datos['espera_respuesta'],
        );
    }

    public function guardar(AnalisisChat $analisis): void
    {
        if ($analisis->tieneError()) {
            return;
        }

        file_put_contents(
            $this->rutaPara($analisis->chatId),
            json_encode($analisis->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }

    private function rutaPara(string $chatId): string
    {
        return rtrim($this->directorio, '/') . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $chatId) . '.json';
    }
}
