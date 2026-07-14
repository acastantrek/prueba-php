<?php

declare(strict_types=1);

namespace App\Service;

use App\DTO\AnalisisChat;
use App\DTO\Conversacion;
use App\Enums\Categoria;
use App\Enums\Sentimiento;
use App\Exception\LlmException;

final class ChatAnalyzer
{
    public function __construct(
        private readonly LlmClientInterface $llmClient,
        private readonly PriorityScorer $priorityScorer,
    ) {
    }

    public function analizar(Conversacion $conversacion): AnalisisChat
    {
        try {
            $raw = $this->llmClient->analizarConversacion($conversacion);

            // El LLM puede alucinar un valor fuera del enum -> Enum::from()
            // lanza \ValueError, lo capturamos como fallo controlado.
            $categoria = Categoria::from($raw['categoria']);
            $sentimiento = Sentimiento::from($raw['sentimiento']);

            $prioridad = $this->priorityScorer->calcular($conversacion, $sentimiento, $categoria);

            return AnalisisChat::exito(
                chatId: $conversacion->chatId,
                categoria: $categoria,
                sentimiento: $sentimiento,
                resumen: (string) $raw['resumen'],
                respuestaSugerida: (string) $raw['respuesta_sugerida'],
                prioridad: $prioridad,
                esperaRespuesta: $conversacion->ultimoMensajeEsDeCliente(),
            );
        } catch (LlmException $e) {
            return AnalisisChat::error(
                $conversacion->chatId,
                $e->getMessage(),
                $conversacion->ultimoMensajeEsDeCliente(),
            );
        } catch (\ValueError $e) {
            return AnalisisChat::error(
                $conversacion->chatId,
                'El LLM devolvió un valor de enum no reconocido: ' . $e->getMessage(),
                $conversacion->ultimoMensajeEsDeCliente(),
            );
        }
    }
}
