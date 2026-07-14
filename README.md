# Alltrek · Asistente de Triaje Inteligente

Prueba técnica Backend AI (PHP) — Hackathon Alltrek Group.

Analiza conversaciones de soporte de WhatsApp con un LLM (Google AI Studio /
Gemini) y devuelve, para cada chat: **categoría**, **sentimiento**, **resumen**
(≤15 palabras) y una **respuesta sugerida** para el agente humano.

## Requisitos

- PHP 8.2 o superior (usa enums, `readonly`, `match`, etc.)
- Extensión `ext-curl` habilitada
- Sin Composer ni dependencias externas — PHP puro, cero paquetes.
- Una API key gratuita de **Google AI Studio**: https://aistudio.google.com/app/apikey

## Instalación

```bash
git clone <este-repo>
cd alltrek-triage
cp .env.example .env
# Edita .env y pon tu GOOGLE_AI_API_KEY
```

## Uso

**Opción A — CLI** (imprime el JSON con el análisis de todos los chats):

```bash
php cli.php
```

**Opción B — Vista web** (servidor embebido de PHP):

```bash
php -S localhost:8000 -t public
```

Abre `http://localhost:8000`. El backend (`public/api.php`) expone el
análisis en JSON; el frontend es HTML/CSS/JS estático (`public/index.html`,
`public/css/style.css`, `public/js/app.js`) que lo consume por `fetch()` y
renderiza todo por JS, sin plantillas PHP mezcladas con el HTML. Verás la
lista de chats con su historial a la izquierda y la tarjeta de análisis IA a
la derecha, ordenados por prioridad, con buscador, filtro por categoría y
botón para forzar un reanálisis completo. Por defecto se cachea en
`data/cache/` el resultado exitoso de cada chat para no repetir llamadas al
LLM en cada carga.

## Arquitectura

```
src/
  Enums/         Categoria, Sentimiento, RolMensaje
  DTO/           Mensaje, Conversacion, AnalisisChat
  Exception/     LlmException
  Service/       LlmClientInterface, GeminiClient, ChatAnalyzer,
                 PriorityScorer, AnalysisCache
  Repository/    ChatRepository (lee mock_chats.json = "fuente de verdad")
  bootstrap.php  autoload PSR-4 manual + carga de .env
cli.php          entrada por consola
public/
  api.php        backend: endpoint JSON (?refresh=1 para forzar reanálisis)
  index.html     frontend estático
  css/style.css  estilos (sin frameworks)
  js/app.js      fetch a api.php, render de tarjetas, búsqueda y filtros
data/mock_chats.json
```

El frontend (`index.html` + `style.css` + `app.js`) es HTML/CSS/JS puro, sin
build step ni dependencias: abre el HTML, éste llama a `api.php` por
`fetch()` y pinta el DOM en JS. Backend y frontend están completamente
desacoplados: `api.php` es una API JSON reutilizable (el mismo endpoint sirve
también para integrarlo con otra interfaz o con `curl` directamente).

`LlmClientInterface` desacopla el proveedor: hoy hay una implementación para
Gemini (`GeminiClient`), pero se podría añadir `OpenRouterClient` sin tocar
`ChatAnalyzer` ni el resto de la app.

## Formato de `data/mock_chats.json`

Es el archivo real entregado en la prueba (50 conversaciones), con este esquema:

```json
{
  "chat_id": "WA-8842",
  "customer_name": "Carlos",
  "messages": [
    { "role": "user", "content": "..." },
    { "role": "assistant", "content": "..." }
  ]
}
```

## Categorías: dos añadidas sobre las del enunciado

El enunciado da la lista de categorías **"por ejemplo"** (no cerrada). El mock
real incluye casos que no encajan en `SOPORTE_TECNICO` / `FACTURACION` /
`DEVOLUCION` / `DUDAS_PRODUCTO`:

- Mensajes de **spam/scam** puro (p. ej. `CryptoBot`, `Casino_Online` con
  enlaces falsos de inversión o casino).
- Conversaciones legítimas pero **sin consulta de soporte real** (saludo sin
  continuación tipo "holaaa", un halago sobre el rediseño de la web).

En vez de forzar una de las cuatro categorías originales (lo que habría dado
un dato falso al agente humano), se añadieron `SPAM` y `OTRO` en el enum
`Categoria`. Además, `PriorityScorer` fuerza automáticamente prioridad mínima
(1/5) para todo lo categorizado como `SPAM`, para que nunca compita por
atención con un chat de soporte real, aunque el texto suene alarmante.

## Cómo se cumplen los requisitos mínimos

- **PHP 8.x con tipado estricto**: `declare(strict_types=1)` en todos los
  archivos, `Enums` para `Categoria` y `Sentimiento`, DTOs `readonly` para
  `Mensaje`, `Conversacion` y `AnalisisChat`.
- **Salida estructurada forzada**: se usa el **JSON mode nativo de Gemini**
  (`generationConfig.responseMimeType = "application/json"` +
  `responseSchema` con el enum exacto de categorías/sentimientos). El modelo
  no puede devolver texto libre ni un enum inventado sin que se detecte: si lo
  hace, `Categoria::from()` / `Sentimiento::from()` lanzan `\ValueError` y se
  captura como fallo controlado (ver `ChatAnalyzer::analizar()`).
- **Manejo de errores**: `GeminiClient` distingue timeout (`CURLE_OPERATION_TIMEDOUT`),
  errores de red, HTTP != 200 y JSON no parseable, lanzando siempre
  `LlmException`. Incluye **un reintento automático** con backoff para errores
  transitorios (timeout / 5xx), pero no reintenta errores 4xx (p. ej. API key
  inválida). Si todo falla, `ChatAnalyzer` devuelve un `AnalisisChat::error()`
  con el motivo, y tanto la vista web como el CLI siguen funcionando con el
  resto de chats sin romperse.

## Memoria de conversación

`Conversacion::transcript()` construye el historial **completo** (todos los
mensajes, cliente y agente, en orden) y es lo que se envía como contexto al
LLM en cada análisis — no solo el último mensaje. Esto es necesario, por
ejemplo, para el chat de Laura: su mensaje *"¿Y cómo la cancelo para el mes que
viene?"* solo se entiende correctamente si el modelo ha visto que antes pidió
cancelar su suscripción Pro mensual.

## Punto extra: interfaz visual

`public/index.html` + `public/css/style.css` + `public/js/app.js`: lista de
chats con su historial a la izquierda y la tarjeta de análisis IA a la
derecha, con una franja de color por chat (inspirada en las pulseras de
triaje hospitalario) que indica la prioridad de un vistazo. Los chats
categorizados como `SPAM` se muestran colapsados por defecto (con opción de
expandir) para no competir visualmente con el soporte real.

## Punto extra: idea propuesta

Además de lo que pide el LLM, `PriorityScorer` calcula **localmente** (sin
gastar tokens) una **prioridad de 1 a 5** por chat, combinando:

- el sentimiento detectado (frustrado pesa más que neutral),
- si la categoría suele ser sensible al tiempo (facturación / devolución),
- si el cliente se ha quedado **esperando respuesta** del agente (su último
  mensaje es el más reciente y nadie ha contestado).

La vista web ordena automáticamente los chats por esta prioridad, para que el
agente humano abra primero lo urgente de verdad en lugar de leer la bandeja en
orden cronológico. Esto convierte el triaje en algo accionable de inmediato,
sin depender de que el LLM "adivine" qué es lo más urgente cada vez.

## Notas de diseño

- Sin Composer para mantener el proyecto mínimo y fácil de auditar en poco
  tiempo; el autoload PSR-4 manual en `src/bootstrap.php` es suficiente para
  este alcance.
- Se cachea en disco (`data/cache/*.json`) solo el resultado **exitoso** de
  cada chat, para no repetir llamadas de pago/cuota en cada refresco de la
  vista web; los fallos nunca se cachean, así que se reintentan solos en la
  siguiente carga.
