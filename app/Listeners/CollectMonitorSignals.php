<?php

namespace App\Listeners;

use App\Http\Middleware\StartMonitorTimer;
use App\Services\MonitorMetrics;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Http\HealthCheck;
use Illuminate\Mail\Events\MessageSent;

/** Observa la respuesta terminada y la confirmación del transporte SMTP sin leer su contenido. */
final class CollectMonitorSignals
{
    public function __construct(private MonitorMetrics $metrics) {}

    public function requestHandled(RequestHandled $event): void
    {
        $started = $event->request->attributes->get(StartMonitorTimer::ATTRIBUTE);
        if (! is_int($started)) {
            return;
        }

        $route = $event->request->route();
        $status = $event->response->getStatusCode();
        if ($route?->getControllerClass() === HealthCheck::class) {
            $this->metrics->heartbeat('laravel', $status === 200);

            return;
        }

        // La dimensión procede del nombre registrado en Laravel. Jamás se lee la URL solicitada.
        $this->metrics->request($route?->getName() ?? '', $status, (hrtime(true) - $started) / 1_000_000);
    }

    public function messageSent(MessageSent $event): void
    {
        $mailer = $event->data['mailer'] ?? null;
        if (is_string($mailer) && config("mail.mailers.$mailer.transport") === 'smtp') {
            $this->metrics->heartbeat('smtp', true);
        }
    }
}
