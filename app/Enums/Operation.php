<?php

/* Nota de aprendizaje. Cada valor relaciona una ruta autorizada con su trabajo en el planificador. */

namespace App\Enums;

/** Las acciones disponibles describen un trabajo previsto, nunca una orden de consola. */
enum Operation: string
{
    case Cycle = 'cycle';
    case RetryEmail = 'retry-email';
}
