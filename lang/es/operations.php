<?php

/* Nota de aprendizaje. Mensajes en español para estados de cola, confirmación y resultados agregados. */

return [
    'title'=>'Operaciones', 'description'=>'Supervisa las entregas de correo y las tareas programadas.',
    'audit'=>'Ver auditoría', 'sent'=>'Correos entregados', 'retry'=>'En espera de reintento',
    'healthy'=>'Tareas correctas en 24 h', 'queue'=>'Cola de correo', 'queue_details'=>'Detalle de la cola de correo',
    'progress'=>':percent % · :sent de :total mensajes entregados', 'no_mail'=>'Todavía no hay entregas registradas.',
    'retry-email'=>'Reintentar pendientes', 'cycle'=>'Solicitar ciclo', 'scheduler'=>'Planificador',
    'scheduler_state'=>'Último latido: :last. Próximo ciclo previsto: :next.',
    'unknown'=>'Sin registro', 'no_prediction'=>'Sin previsión', 'history'=>'Ver historial', 'details'=>'Ver detalle',
    'columns'=>['job'=>'Tarea','frequency'=>'Frecuencia','last'=>'Última vez','duration'=>'Duración','status'=>'Estado','action'=>'Acción'],
    'jobs'=>['cycle'=>'Generar recordatorios','email'=>'Entregar correo','telegram'=>'Entregar Telegram','worker'=>'Procesar la cola','monitor'=>'Registrar latido'],
    'frequencies'=>['cycle'=>'Cada 5 minutos','deliveries'=>'Durante el ciclo','minute'=>'Cada minuto','monitor'=>'Cada 5 minutos'],
    'statuses'=>['queued'=>'En cola','running'=>'En curso','completed'=>'Completada','cancelled'=>'Cancelada',
        'uncertain'=>'Requiere conciliación','failed'=>'Con errores','pending'=>'Pendientes',
        'retry'=>'Reintentos','sending'=>'En curso','sent'=>'Entregas','skipped'=>'Omitidas','created'=>'Creados',
        'no_signal'=>'Sin señal reciente','observed'=>'Latido reciente','inactive'=>'Desactivado','unknown'=>'Sin registro'],
    'results'=>['queued'=>'Trabajo reservado. El planificador lo recogerá.', 'existing'=>'Este trabajo ya se reservó.',
        'stale'=>'La ventana cambió. Confirma la acción en el formulario actualizado.', 'busy'=>'Ya hay un trabajo activo.',
        'empty'=>'No hay entregas de correo aptas para reintento.', 'disabled'=>'Las operaciones están desactivadas.'],
    'confirm'=>'Confirmo que quiero reservar el trabajo.', 'submit'=>'Confirmar',
    'cycle_description'=>'Reserva un ciclo con las preferencias y políticas vigentes. El trabajo se ejecuta en segundo plano.',
    'retry_description'=>'Reserva un lote acotado de reintentos de correo vencidos. Se conservan las preferencias y los resultados pendientes de conciliación.',
    'source'=>['manual'=>'Solicitud en el panel','scheduler'=>'Planificador'],
    'no_history'=>'Todavía no hay ejecuciones registradas.', 'last_failure'=>'Último fallo de la cola',
    'queue_failures'=>'Fallos persistidos por el trabajador', 'pending_jobs'=>'Trabajos pendientes', 'running_jobs'=>'Trabajos reservados',
    'failure_detail'=>'Se muestran estados y recuentos operativos.',
];
