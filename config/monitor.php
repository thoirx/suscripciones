<?php

// La captura se activa por entorno. La caducidad operativa se decide fuera de esta configuración.
return [
    'enabled' => (bool) env('MONITOR_ENABLED', false),
    'vital_sample_percent' => (int) env('MONITOR_VITAL_SAMPLE_PERCENT', 10),
];
