<?php

/* Nota de aprendizaje. Cuotas aprobadas. Cada par contiene el máximo y los segundos de ventana. */

// Los plazos se expresan en segundos. La caché general puede usar otro almacén.
return [
    'store' => 'identity',
    'ip' => [
        'login' => [30, 900], 'register' => [10, 3600],
        'reset-mail' => [20, 3600], 'verify-mail' => [20, 3600],
        'reset-code' => [30, 900], 'verify-code' => [30, 900],
    ],
    'registration' => [3, 3600],
    'password' => [5, 900],
    'mail' => [3, 3600],
    'mail_spacing' => 60,
    'code_failures' => [10, 3600],
    'code_attempts' => 5,
];
