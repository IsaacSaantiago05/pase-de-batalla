<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Aceptacion de los Terminos y Condiciones y del Aviso de Privacidad por una cuenta: que version y cuando.
class LegalAcceptance extends Model
{
    protected $table = 'aceptaciones_legales';

    public $timestamps = false;

    protected $fillable = [
        'usuario_id',
        'version',
        'aceptado_en',
    ];

    protected $casts = [
        'aceptado_en' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
