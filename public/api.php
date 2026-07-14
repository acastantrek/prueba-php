<?php

declare(strict_types=1);

// Este endpoint solo debe emitir JSON: cualquier warning/notice de PHP
// impreso en el cuerpo (display_errors) corrompería la respuesta.
error_reporting(E_ALL);
ini_set('display_errors', '0');

// 50 chats con llamadas reales y secuenciales al LLM pueden tardar más que
// el max_execution_time por defecto (30s en muchas configuraciones de PHP),
// lo que cortaría el script a mitad de camino dejando al navegador esperando
// una respuesta que nunca llega completa. Lo desactivamos para este endpoint.
set_time_limit(0);
ini_set('max_execution_time', '0');

require __DIR__ . '/../src/bootstrap.php';

use App\Repository\ChatRepository;
use App\Service\AnalysisCache;
use App\Service\ChatAnalyzer;
use App\Service\GeminiClient;
use App\Service\PriorityScorer;

header('Content-Type: application/json; charset=utf-8');

$apiKey = (string) (getenv('GOOGLE_AI_API_KEY') ?: '');
$modelo = (string) (getenv('GEMINI_MODEL') ?: 'gemini-3.5-flash');
$forzarRefresco = isset($_GET['refresh']);

try {
    $repositorio = new ChatRepository(__DIR__ . '/../data/mock_chats.json');
    $cache = new AnalysisCache(__DIR__ . '/../data/cache');
    $analyzer = new ChatAnalyzer(
        new GeminiClient(apiKey: $apiKey, model: $modelo),
        new PriorityScorer(),
    );

    $resultado = [];
    foreach ($repositorio->obtenerTodas() as $conversacion) {
        $cacheado = $forzarRefresco ? null : $cache->obtener($conversacion->chatId);
        $analisis = $cacheado ?? $analyzer->analizar($conversacion);

        if ($cacheado === null) {
            $cache->guardar($analisis);
        }

        $resultado[] = [
            'chat_id' => $conversacion->chatId,
            'cliente_nombre' => $conversacion->clienteNombre,
            'cliente_telefono' => $conversacion->clienteTelefono,
            'mensajes' => array_map(
                static fn ($m) => [
                    'rol' => $m->rol->value === 'user' ? 'cliente' : 'agente',
                    'contenido' => $m->contenido,
                    'timestamp' => $m->timestamp,
                ],
                $conversacion->mensajes
            ),
            'analisis' => $analisis->toArray(),
        ];
    }

    // Orden por prioridad descendente: lo más urgente arriba.
    usort($resultado, static fn ($a, $b) => $b['analisis']['prioridad'] <=> $a['analisis']['prioridad']);

    echo json_encode([
        'ok' => true,
        'total' => count($resultado),
        'chats' => $resultado,
    ], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}