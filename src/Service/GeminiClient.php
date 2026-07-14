<?php

declare(strict_types=1);

namespace App\Service;

use App\DTO\Conversacion;
use App\Enums\Categoria;
use App\Enums\Sentimiento;
use App\Exception\LlmException;

/**
 * Cliente para Google AI Studio (Gemini).
 *
 * Fuerza salida estructurada mediante "JSON mode" nativo de Gemini
 * (generationConfig.responseMimeType = application/json +
 * generationConfig.responseSchema), en lugar de confiar en que el modelo
 * "se porte bien" en el prompt. Esto evita tener que parsear texto libre.
 */
final class GeminiClient implements LlmClientInterface
{
    private const string ENDPOINT_BASE = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'gemini-3.5-flash',
        private readonly int $timeoutSeconds = 20,
        private readonly int $maxReintentos = 1,
    ) {
    }

    public function analizarConversacion(Conversacion $conversacion): array
    {
        // Comprobamos la config aquí (no en el constructor) para que la
        // falta de API key se trate como un fallo por-chat controlado y
        // capturado por ChatAnalyzer, en vez de tumbar toda la aplicación.
        if ($this->apiKey === '') {
            throw new LlmException('Falta GOOGLE_AI_API_KEY. Configúrala en tu archivo .env');
        }

        $body = $this->construirPeticion($conversacion);

        $intento = 0;
        $ultimoError = null;

        while ($intento <= $this->maxReintentos) {
            try {
                return $this->ejecutarPeticion($body);
            } catch (LlmException $e) {
                $ultimoError = $e;
                $intento++;
                // Backoff simple antes de reintentar (no reintentamos errores 4xx de cliente).
                if ($intento <= $this->maxReintentos && !str_contains($e->getMessage(), 'HTTP 4')) {
                    usleep(300_000 * $intento);
                    continue;
                }
                break;
            }
        }

        throw $ultimoError ?? new LlmException('Fallo desconocido al llamar a Gemini');
    }

    /**
     * @return array{categoria: string, sentimiento: string, resumen: string, respuesta_sugerida: string}
     */
    private function ejecutarPeticion(string $bodyJson): array
    {
        $url = sprintf(self::ENDPOINT_BASE, $this->model) . '?key=' . urlencode($this->apiKey);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $bodyJson,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $respuesta = curl_exec($ch);
        $curlErrno = curl_errno($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlErrno === CURLE_OPERATION_TIMEDOUT) {
            throw new LlmException('Timeout: Gemini no respondió a tiempo (' . $this->timeoutSeconds . 's)');
        }

        if ($curlErrno !== 0) {
            throw new LlmException('Error de red al llamar a Gemini: ' . $curlError);
        }

        if ($httpCode !== 200) {
            throw new LlmException(sprintf(
                'HTTP %d de Gemini: %s',
                $httpCode,
                substr((string) $respuesta, 0, 300)
            ));
        }

        $decodificado = json_decode((string) $respuesta, true);
        if (!is_array($decodificado)) {
            throw new LlmException('Respuesta de Gemini no es JSON válido');
        }

        $texto = $decodificado['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($texto) || $texto === '') {
            $motivo = $decodificado['candidates'][0]['finishReason'] ?? 'desconocido';
            throw new LlmException('Gemini no devolvió contenido analizable (finishReason: ' . $motivo . ')');
        }

        $analisis = json_decode($texto, true);
        if (!is_array($analisis)) {
            throw new LlmException('El JSON devuelto por Gemini dentro del texto no es parseable');
        }

        foreach (['categoria', 'sentimiento', 'resumen', 'respuesta_sugerida'] as $campo) {
            if (!array_key_exists($campo, $analisis)) {
                throw new LlmException("Falta el campo obligatorio '$campo' en la respuesta del LLM");
            }
        }

        return $analisis;
    }

    private function construirPeticion(Conversacion $conversacion): string
    {
        $systemPrompt = <<<PROMPT
            Eres un asistente de triaje para el equipo de soporte de Alltrek Group.
            Recibirás el historial COMPLETO de una conversación de WhatsApp entre un
            cliente y un agente humano. Debes leer todos los mensajes en orden (incluye
            el contexto anterior, no solo el último mensaje) y devolver un análisis
            estructurado en español.

            Reglas:
            - "resumen" debe tener 15 palabras como máximo.
            - "respuesta_sugerida" es un borrador educado y concreto que el agente humano
              podría enviar tal cual, teniendo en cuenta TODO lo que el cliente ya contó.
            - Si el cliente pide algo ambiguo (p. ej. "cancelarlo para el mes que viene"),
              usa el contexto previo de la conversación para saber a qué se refiere.
            - Usa "SPAM" si el mensaje es publicidad, un enlace sospechoso o un intento
              de estafa no relacionado con nuestro servicio de soporte. En ese caso
              "respuesta_sugerida" debe ser una nota corta para el agente indicando que
              se puede ignorar/bloquear, no una respuesta al remitente.
            - Usa "OTRO" si es una conversación legítima pero sin una consulta de soporte
              real (saludo sin continuación, agradecimiento, halago, charla genérica).
            PROMPT;

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'categoria' => [
                    'type' => 'STRING',
                    'enum' => array_map(static fn (Categoria $c) => $c->value, Categoria::cases()),
                ],
                'sentimiento' => [
                    'type' => 'STRING',
                    'enum' => array_map(static fn (Sentimiento $s) => $s->value, Sentimiento::cases()),
                ],
                'resumen' => ['type' => 'STRING'],
                'respuesta_sugerida' => ['type' => 'STRING'],
            ],
            'required' => ['categoria', 'sentimiento', 'resumen', 'respuesta_sugerida'],
        ];

        $payload = [
            'system_instruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    // Se envía el transcript completo: esto es la "memoria" de la
                    // conversación que le da contexto al LLM (ver Conversacion::transcript()).
                    'parts' => [['text' => "Historial completo de la conversación:\n\n" . $conversacion->transcript()]],
                ],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
                'temperature' => 0.3,
            ],
        ];

        return (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
