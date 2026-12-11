<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Business extends Model
{
    use HasFactory;

    // Situacion del negocio. `estado` es true solo en ACTIVO; un negocio dado de baja tiene ademas fecha_baja.
    public const ACTIVE = 'ACTIVO';

    public const SUSPENDED = 'SUSPENDIDO';

    public const RETIRED = 'BAJA';

    // Respuesta al intentar modificar un negocio dado de baja o crearle algo.
    public const RETIRED_MESSAGE = 'Este negocio está dado de baja.';

    protected $table = 'negocios';

    protected $fillable = [
        'nombre',
        'descripcion',
        'direccion',
        'telefono',
        'correo',
        'logo',
        'portada',
        'enlaces',
        // Pieza de la isla 3D que regalaba a sus clientes. Ya no se usa en las apps; se conserva el dato.
        'elemento_regalo_id',
        'estado',
        'fecha_baja',
        'motivo_baja',
        'fecha_registro',
    ];

    protected $casts = [
        'estado' => 'boolean',
        'fecha_registro' => 'datetime',
        'fecha_baja' => 'datetime',
        'enlaces' => 'array',
    ];

    protected static function booted(): void
    {
        // El negocio vuelve a estar activo: su suspension termino y sus apelaciones dejan de estar vigentes
        // (ver Appeal::suspensionEnded).
        static::updated(function (Business $business): void {
            if ($business->wasChanged('estado') && $business->estado) {
                Appeal::suspensionEnded(Appeal::TYPE_BUSINESS, (int) $business->id);
            }
        });
    }

    public function administrators(): HasMany
    {
        return $this->hasMany(User::class, 'negocio_id');
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(Reward::class, 'negocio_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'negocio_id');
    }

    public function giftPiece(): BelongsTo
    {
        return $this->belongsTo(IslandElement::class, 'elemento_regalo_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('estado', true);
    }

    /**
     * Dado de baja: salida definitiva. No se puede reactivar ni modificar.
     */
    public function isRetired(): bool
    {
        return $this->fecha_baja !== null;
    }

    /**
     * Para validar el negocio que llega en una peticion (crear una recompensa, asignar un administrador...).
     */
    public static function isRetiredId(int|string|null $id): bool
    {
        return $id !== null && $id !== '' && static::query()->whereKey($id)->whereNotNull('fecha_baja')->exists();
    }

    public function situation(): string
    {
        if ($this->isRetired()) {
            return self::RETIRED;
        }

        return $this->estado ? self::ACTIVE : self::SUSPENDED;
    }

    /**
     * Por que sus administradores no pueden entrar al panel, o null si el negocio esta activo.
     */
    public function accessBlockedMessage(): ?string
    {
        return match ($this->situation()) {
            self::SUSPENDED => 'Tu negocio está suspendido. Comunícate con el administrador general.',
            self::RETIRED => 'Tu negocio fue dado de baja. Comunícate con el administrador general.',
            default => null,
        };
    }

    /**
     * Por que no se le pueden generar QR ni registrar ventas, o null si el negocio esta activo.
     */
    public function operationBlockedMessage(): ?string
    {
        return match ($this->situation()) {
            self::SUSPENDED => 'El negocio está suspendido: no puede generar códigos QR.',
            self::RETIRED => self::RETIRED_MESSAGE,
            default => null,
        };
    }
}
