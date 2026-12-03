<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PointMovement extends Model
{
    use HasFactory;

    protected $table = 'movimientos_puntos';

    protected $fillable = [
        'usuario_id',
        'negocio_id',
        'qr_id',
        'venta_id',
        'otorgado_por',
        'cantidad',
        'tipo',
        'motivo',
        'fecha',
    ];

    protected $casts = [
        'fecha' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'negocio_id');
    }

    // Administrador que hizo el ajuste o genero el QR de la venta (null en devoluciones y bonos).
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'otorgado_por');
    }

    public function qrCode(): BelongsTo
    {
        return $this->belongsTo(QrCode::class, 'qr_id');
    }
}
