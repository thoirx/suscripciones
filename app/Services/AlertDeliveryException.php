<?php

namespace App\Services;

use RuntimeException;

final class AlertDeliveryException extends RuntimeException
{
    public function __construct(public readonly string $outcome)
    {
        parent::__construct('Alert transport returned '.$outcome.'.');
    }
}
