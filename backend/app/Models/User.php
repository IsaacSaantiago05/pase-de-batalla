<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['nombre', 'correo', 'password', 'rol_id', 'negocio_id', 'fecha_registro', 'estado'])]
#[Hidden(['password', 'remember_token', 'dos_factores_secreto', 'dos_factores_codigos_respaldo'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'usuarios';

    // Nombre que queda en una cuenta que su dueño elimino: es lo que ven los negocios en su historial.
    public const DELETED_NAME = 'Cuenta eliminada';

    public const DELETED_MESSAGE = 'Esta cuenta fue eliminada por su dueño.';

    protected static function booted(): void
    {
        // La cuenta vuelve a estar activa, por el camino que sea: su suspension termino y sus apelaciones dejan
        // de estar vigentes (ver Appeal::suspensionEnded).
        static::updated(function (User $user): void {
            if ($user->wasChanged('estado') && $user->estado) {
                Appeal::suspensionEnded(Appeal::TYPE_ACCOUNT, (int) $user->id);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * `correo_verificado_en`, `eliminada_en` y los campos `dos_factores_*` no son asignables en masa: solo cambian
     * desde EmailVerificationService, AccountDeletionService y TwoFactorService.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_registro' => 'datetime',
            'correo_verificado_en' => 'datetime',
            'eliminada_en' => 'datetime',
            'estado' => 'boolean',
            'password' => 'hashed',
            'dos_factores_secreto' => 'encrypted',
            'dos_factores_activado_en' => 'datetime',
            'dos_factores_codigos_respaldo' => 'array',
            'dos_factores_ultimo_paso' => 'integer',
        ];
    }

    // Cuentas del panel: el administrador general y los administradores de negocio.
    public function isPanelAccount(): bool
    {
        return $this->hasRole('ADMINISTRADOR_NEGOCIO', 'ADMINISTRADOR_GENERAL');
    }

    // Solo el administrador general entra al panel con la contraseña y un codigo de su app de autenticacion
    // (TwoFactorService); los administradores de negocio, solo con la contraseña. Con ADMIN_TWO_FACTOR=false
    // (solo para pruebas o demostraciones) tampoco se pide al administrador general.
    public function requiresTwoFactor(): bool
    {
        return config('auth.admin_two_factor') && $this->hasRole('ADMINISTRADOR_GENERAL');
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->dos_factores_activado_en !== null;
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'rol_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'negocio_id');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(Redemption::class, 'usuario_id');
    }

    public function battlePassTiers(): HasMany
    {
        return $this->hasMany(UserBattlePassTier::class, 'usuario_id');
    }

    public function islandElements(): HasMany
    {
        return $this->hasMany(UserIslandElement::class, 'usuario_id');
    }

    public function islandConfigurations(): HasMany
    {
        return $this->hasMany(IslandConfiguration::class, 'usuario_id');
    }

    // Versiones de los Terminos y del Aviso de Privacidad que la cuenta ha aceptado.
    public function legalAcceptances(): HasMany
    {
        return $this->hasMany(LegalAcceptance::class, 'usuario_id');
    }

    // Codigo vigente para verificar el correo, si pidio uno.
    public function emailVerificationCode(): HasOne
    {
        return $this->hasOne(EmailVerificationCode::class, 'usuario_id');
    }

    public function isActive(): bool
    {
        return (bool) $this->estado;
    }

    /**
     * El dueño elimino la cuenta: ya no tiene datos personales ni acceso, y solo queda la fila de la que
     * cuelga su historial (ver App\Services\AccountDeletionService).
     */
    public function isDeleted(): bool
    {
        return $this->eliminada_en !== null;
    }

    // Laravel guarda la verificacion en `email_verified_at`; aqui las columnas son `correo` y `correo_verificado_en`.
    public function hasVerifiedEmail(): bool
    {
        return $this->correo_verificado_en !== null;
    }

    public function markEmailAsVerified(): bool
    {
        return $this->forceFill(['correo_verificado_en' => $this->freshTimestamp()])->save();
    }

    public function getEmailForVerification(): string
    {
        return $this->correo;
    }

    public function hasRole(string ...$roles): bool
    {
        return $this->role !== null && in_array($this->role->nombre, $roles, true);
    }

    /**
     * Para un administrador de negocio: por que no puede entrar al panel (su negocio esta suspendido
     * o dado de baja), o null si puede. Las demas cuentas no dependen de un negocio.
     */
    public function businessAccessBlockedMessage(): ?string
    {
        if (! $this->hasRole('ADMINISTRADOR_NEGOCIO')) {
            return null;
        }

        return $this->business?->accessBlockedMessage();
    }

    public function getEmailForPasswordReset(): string
    {
        return $this->correo;
    }

    // A donde llegan los correos. Laravel busca la direccion en `email`; aqui la columna es `correo`, y sin esto
    // el correo de "olvide mi contrasena" se daba por enviado sin mandarse.
    public function routeNotificationForMail(): array
    {
        return [$this->correo => $this->nombre];
    }

    // Correo de "olvide mi contrasena", en español (ver App\Notifications\ResetPasswordNotification).
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify((new ResetPasswordNotification($token))->locale('es'));
    }
}
