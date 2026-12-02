<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Codigo vigente para verificar el correo de una cuenta (ver App\Services\EmailVerificationService).
class EmailVerificationCode extends Model
{
    protected $table = 'codigos_verificacion_correo';

    public $timestamps = false;

    protected $fillable = [
        'usuario_id',
        'correo',
        'codigo',
        'intentos',
        'enviado_en',
        'expira_en',
    ];

    protected $hidden = [
        'codigo',
    ];

    protected $casts = [
        'intentos' => 'integer',
        'enviado_en' => 'datetime',
        'expira_en' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
