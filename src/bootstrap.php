<?php

declare(strict_types=1);

// Analizar las ~50 conversaciones de mock_chats.json implica hacer esa
// misma cantidad de llamadas HTTP secuenciales a Gemini, lo que supera de
// sobra el max_execution_time por defecto de PHP (30s) y cortaría la
// respuesta JSON a mitad de camino con un Fatal error.
set_time_limit(0);

// Autoload PSR-4 minimalista (sin dependencia de Composer): mapea el
// namespace App\ a src/. Suficiente para el alcance de esta prueba.
spl_autoload_register(static function (string $class): void {
    $prefijo = 'App\\';
    if (!str_starts_with($class, $prefijo)) {
        return;
    }

    $rutaRelativa = str_replace('\\', '/', substr($class, strlen($prefijo)));
    $rutaArchivo = __DIR__ . '/' . $rutaRelativa . '.php';

    if (is_file($rutaArchivo)) {
        require $rutaArchivo;
    }
});

/**
 * Carga variables desde un archivo .env a getenv()/$_ENV, sin dependencias
 * externas. Ignora líneas vacías y comentarios (#).
 */
function cargarEnv(string $ruta): void
{
    if (!is_file($ruta)) {
        return;
    }

    foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
        $linea = trim($linea);
        if ($linea === '' || str_starts_with($linea, '#') || !str_contains($linea, '=')) {
            continue;
        }

        [$clave, $valor] = array_map('trim', explode('=', $linea, 2));
        $valor = trim($valor, "\"'");

        if (getenv($clave) === false) {
            putenv("{$clave}={$valor}");
            $_ENV[$clave] = $valor;
        }
    }
}

cargarEnv(__DIR__ . '/../.env');
