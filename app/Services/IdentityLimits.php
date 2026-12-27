<?php

/* Nota de aprendizaje. Serializa reservas en caché compartida y aplica ventanas fijas por dimensión. */

namespace App\Services;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** Coordina ventanas de identidad entre procesos sin almacenar IP ni correos en claro. */
final class IdentityLimits
{
    public function ip(string $operation, ?string $address): void
    {
        $packed = $address === null ? false : inet_pton($address);
        abort_if($packed === false, 503);
        // Agrupa la representación IPv4 incrustada con la dirección IPv4 equivalente.
        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff") && strlen($packed) === 16) {
            $packed = substr($packed, 12);
        }
        $this->reserve($operation, 'ip', bin2hex($packed), config('identity.ip.'.$operation));
    }

    public function registration(string $email): void
    {
        $this->reserve('register', 'email', $email, config('identity.registration'));
    }

    /** El llamante aporta el ID resuelto por el proveedor o el correo válido sin titular. */
    public function password(string $identifier, Closure $check): bool
    {
        return $this->locked('login', 'password', $identifier, function (RateLimiter $limiter, string $key) use ($check) {
            [$max, $seconds] = config('identity.password');
            $this->check($limiter, $key, $max);
            // La guardia distingue una contraseña válida de una cuenta cuyo estado impide el acceso.
            [$signedIn, $validPassword] = $check();
            if ($signedIn) {
                try {
                    $limiter->clear($key);
                } catch (Throwable $error) {
                    // La limpieza es opcional: la ventana expira aunque el almacén se interrumpa.
                    $this->warn($error);
                }
            } elseif (! $validPassword) {
                $this->storage(fn () => $limiter->hit($key, $seconds));
            }

            return $signedIn;
        });
    }

    public function mail(string $purpose, string $email): void
    {
        $this->locked($purpose.'-mail', 'recipient', $email, function (RateLimiter $limiter, string $key): void {
            [$max, $seconds] = config('identity.mail');
            $spacing = $key.':spacing';
            $this->check($limiter, $key, $max);
            $this->check($limiter, $spacing, 1);
            $this->storage(fn () => DB::transaction(function () use ($limiter, $key, $seconds, $spacing): void {
                $limiter->hit($key, $seconds);
                $limiter->hit($spacing, config('identity.mail_spacing'));
            }));
        });
    }

    public function code(string $purpose, string $identifier, Closure $redeem): mixed
    {
        return $this->locked($purpose.'-code', 'holder', $identifier, function (RateLimiter $limiter, string $key) use ($redeem) {
            [$max, $seconds] = config('identity.code_failures');
            $this->check($limiter, $key, $max);
            // Una caída del almacén al registrar un fallo revierte también el intento de la emisión.
            return DB::transaction(function () use ($redeem, $limiter, $key, $seconds) {
                $result = $redeem();
                if (! $result) {
                    $this->storage(fn () => $limiter->hit($key, $seconds));
                }

                return $result;
            });
        });
    }

    private function reserve(string $operation, string $dimension, string $value, array $window): void
    {
        $this->locked($operation, $dimension, $value, function (RateLimiter $limiter, string $key) use ($window): void {
            [$max, $seconds] = $window;
            $this->check($limiter, $key, $max);
            $this->storage(fn () => $limiter->hit($key, $seconds));
        });
    }

    private function check(RateLimiter $limiter, string $key, int $max): void
    {
        $retry = $this->storage(fn () => $limiter->tooManyAttempts($key, $max) ? $limiter->availableIn($key) : null);
        if ($retry !== null) {
            throw new HttpException(429, headers: ['Retry-After' => (string) max(1, $retry)]);
        }
    }

    /** La lectura y la reserva se hacen bajo el mismo bloqueo distribuido por clave. */
    private function locked(string $operation, string $dimension, string $value, Closure $operationBody): mixed
    {
        $key = 'identity:v1:'.hash_hmac('sha256', "$operation\0$dimension\0$value", config('app.key'));
        [$repository, $lock] = $this->storage(function () use ($key): array {
            $repository = Cache::store(config('identity.store'));
            $lock = $repository->getStore()->lock($key.':lock', 60);
            $lock->block(5);

            return [$repository, $lock];
        });

        try {
            return $operationBody(new RateLimiter($repository), $key);
        } finally {
            try {
                $lock->release();
            } catch (Throwable $error) {
                // La liberación tiene caducidad; no repetir una operación que ya produjo un efecto.
                $this->warn($error);
            }
        }
    }

    private function storage(Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (Throwable $error) {
            $this->warn($error);
            // Conservar la privacidad y detener la operación si no se puede acreditar la cuota.
            throw new HttpException(503, headers: ['Retry-After' => '5']);
        }
    }

    private function warn(Throwable $error): void
    {
        Log::warning('Almacén de cuotas de identidad no disponible.', ['type' => $error::class]);
    }
}
