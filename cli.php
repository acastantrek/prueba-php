#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';

use App\Repository\ChatRepository;
use App\Service\ChatAnalyzer;
use App\Service\GeminiClient;
use App\Service\PriorityScorer;

$apiKey = (string) (getenv('GOOGLE_AI_API_KEY') ?: '');
$modelo = (string) (getenv('GEMINI_MODEL') ?: 'gemini-3.5-flash');

$repositorio = new ChatRepository(__DIR__ . '/data/mock_chats.json');
$analyzer = new ChatAnalyzer(
    new GeminiClient(apiKey: $apiKey, model: $modelo),
    new PriorityScorer(),
);

$resultados = [];
foreach ($repositorio->obtenerTodas() as $conversacion) {
    $analisis = $analyzer->analizar($conversacion);
    $resultados[] = $analisis->toArray();

    fwrite(STDERR, sprintf(
        "[%s] %s -> %s\n",
        $conversacion->chatId,
        $conversacion->clienteNombre,
        $analisis->tieneError() ? 'ERROR: ' . $analisis->error : $analisis->categoria->value . ' / ' . $analisis->sentimiento->value
    ));
}

echo json_encode($resultados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
