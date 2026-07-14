<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Categoría de la consulta detectada en la conversación.
 *
 * El enunciado lista SOPORTE_TECNICO, FACTURACION, DEVOLUCION y
 * DUDAS_PRODUCTO "por ejemplo" (no como lista cerrada). El mock_chats.json
 * real incluye casos que no encajan en ninguna de esas cuatro: mensajes de
 * spam/scam ("Gana 5000$ al día...") y mensajes sin una consulta real
 * (saludos vacíos, halagos). Añadimos dos categorías más para que el
 * triaje sea honesto en vez de forzar una categoría incorrecta:
 *
 *   - OTRO: conversación válida pero que no encaja en ninguna categoría
 *     de soporte (halago, saludo sin continuación, charla genérica).
 *   - SPAM: mensaje promocional/malicioso no relacionado con soporte real.
 */
enum Categoria: string
{
    case SOPORTE_TECNICO = 'SOPORTE_TECNICO';
    case FACTURACION = 'FACTURACION';
    case DEVOLUCION = 'DEVOLUCION';
    case DUDAS_PRODUCTO = 'DUDAS_PRODUCTO';
    case OTRO = 'OTRO';
    case SPAM = 'SPAM';
}
