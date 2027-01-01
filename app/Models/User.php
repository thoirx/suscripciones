<?php

/* Nota de aprendizaje. Representa al titular y conecta la notificación de Laravel con el presupuesto de verificación. */

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\Rank;
use App\Services\AccountCodes;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable implements MustVerifyEmail, HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token', 'auth_version'];

    protected $attributes = [
        'rank' => 'user', 'status' => 'pending_verification', 'locale' => 'es',
        'currency' => 'EUR', 'timezone' => 'Europe/Madrid', 'auth_version' => 0,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'approved_at' => 'datetime',
            'password' => 'hashed',
            'status' => AccountStatus::class,
            'rank' => Rank::class,
            'auth_version' => 'integer',
        ];
    }

    public function preferredLocale(): string
    {
        return in_array($this->locale, config('app.supported_locales'), true) ? $this->locale : 'es';
    }

    // Laravel invoca este método desde Registered en el contexto de la petición de alta.
    public function sendEmailVerificationNotification(?string $origin = null): void
    {
        app(AccountCodes::class)->automaticVerification($this, $origin ?? request()->ip());
    }

    public function hasAccessPermission(string $permission): bool
    {
        // Una concesión almacenada solo es efectiva dentro de los límites del rango.
        return $this->status === AccountStatus::Active && $this->hasVerifiedEmail()
            && in_array($permission, $this->rank->permissions(), true)
            && DB::table('role_permissions')->where([
                'role_code' => $this->rank->value,
                'permission_code' => $permission,
            ])->exists();
    }
}
