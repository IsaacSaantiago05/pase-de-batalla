<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Apelacion de una suspension: quien no puede entrar pide que el administrador general lo revise
 * (ver App\Services\AppealService).
 */
class Appeal extends Model
{
    // De que se apela: la cuenta de quien apela esta desactivada, o su negocio esta suspendido.
    public const TYPE_ACCOUNT = 'CUENTA';

    public const TYPE_BUSINESS = 'NEGOCIO';

    public const PENDING = 'PENDIENTE';

    public const ACCEPTED = 'ACEPTADA';

    public const REJECTED = 'RECHAZADA';

    protected $table = 'apelaciones';

    protected $fillable = [
        'usuario_id',
        'tipo',
        'negocio_id',
        'mensaje',
        'estado',
        'vigente',
        'respuesta',
        'resuelta_por',
        'resuelta_en',
    ];

    protected $casts = [
        'vigente' => 'boolean',
        'resuelta_en' => 'datetime',
    ];

    // Quien apelo.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    // El negocio suspendido (solo en las de tipo NEGOCIO).
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'negocio_id');
    }

    // El administrador general que la resolvio.
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelta_por');
    }

    /**
     * Apelaciones de la suspension que sigue en pie de una cuenta (`$subjectId` es el usuario) o de un negocio
     * (`$subjectId` es el negocio). La de un negocio es una sola para todos sus administradores.
     */
    public function scopeCurrentFor(Builder $query, string $type, int $subjectId): Builder
    {
        return $query
            ->where('tipo', $type)
            ->where('vigente', true)
            ->where($type === self::TYPE_BUSINESS ? 'negocio_id' : 'usuario_id', $subjectId);
    }

    /**
     * La cuenta o el negocio volvio a estar activo, por una apelacion aceptada o porque el administrador general
     * lo reactivo desde el panel: la que estuviera pendiente queda aceptada y ninguna sigue vigente.
     */
    public static function suspensionEnded(string $type, int $subjectId): void
    {
        static::query()->currentFor($type, $subjectId)->where('estado', self::PENDING)->update([
            'estado' => self::ACCEPTED,
            'resuelta_en' => now(),
        ]);

        static::query()->currentFor($type, $subjectId)->update(['vigente' => false]);
    }
}
