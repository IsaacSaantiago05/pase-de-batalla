<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use App\Models\Business;
use App\Models\PointMovement;
use App\Models\QrCode;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class QrService
{
    private const QR_LIFETIME_SECONDS = 30;

    public const BUSINESS_UNAVAILABLE_MESSAGE = 'Este negocio ya no está disponible; el QR no se puede canjear.';

    /**
     * @param  array<int, string>  $statuses  Estados reales a incluir; vacio = todos.
     */
    public function listForActor(User $actor, ?int $businessId, array $statuses = [], int $perPage = 20): LengthAwarePaginator
    {
        // Con el nombre de quien canjeo cada QR, para la columna "Usuario" del panel.
        $query = QrCode::query()->with(['business:id,nombre', 'sale.items', 'usedBy:id,nombre'])->orderByDesc('id');

        if ($statuses !== []) {
            $query->withRealStatus($statuses);
        }

        if ($actor->hasRole('ADMINISTRADOR_NEGOCIO')) {
            $query->where('negocio_id', $actor->negocio_id);
        } elseif ($businessId !== null) {
            $query->where('negocio_id', $businessId);
        }

        return $query->paginate($perPage);
    }

    public function getForActor(User $actor, int $qrCodeId): QrCode
    {
        $qrCode = QrCode::query()->find($qrCodeId);
        if ($qrCode === null) {
            throw new ModelNotFoundException('El código QR no existe.');
        }

        if ($actor->hasRole('ADMINISTRADOR_NEGOCIO') && $actor->negocio_id !== $qrCode->negocio_id) {
            throw new AuthorizationException('No puedes consultar QR de otro negocio.');
        }

        return $qrCode;
    }

    public function getImagePayloadForActor(User $actor, int $qrCodeId): array
    {
        $qrCode = $this->getForActor($actor, $qrCodeId);
        $svg = $this->generateSvg($qrCode->token);

        return [
            'qr_id' => $qrCode->id,
            'token' => $qrCode->token,
            'negocio_id' => $qrCode->negocio_id,
            'estado' => $qrCode->estado,
            'puntos' => $qrCode->puntos,
            'svg' => $svg,
            'data_url' => 'data:image/svg+xml;base64,'.base64_encode($svg),
        ];
    }

    public function generate(User $actor, int $points, ?int $businessId = null, ?int $saleId = null): QrCode
    {
        $resolvedBusinessId = $this->resolveBusinessId($actor, $businessId);

        // Un negocio suspendido o dado de baja no genera QR, ni desde sus productos ni por puntos libres.
        $blocked = Business::query()->find($resolvedBusinessId)?->operationBlockedMessage();
        if ($blocked !== null) {
            throw new RuntimeException($blocked);
        }

        return QrCode::query()->create([
            'negocio_id' => $resolvedBusinessId,
            'venta_id' => $saleId,
            'creado_por' => $actor->id,
            'token' => $this->generateUniqueToken(),
            'puntos' => $points,
            'estado' => 'ACTIVO',
            'fecha_creacion' => now(),
            'fecha_expiracion' => now()->addSeconds(self::QR_LIFETIME_SECONDS),
            'fecha_uso' => null,
            'usuario_id' => null,
        ]);
    }

    public function cancel(User $actor, int $qrCodeId): QrCode
    {
        return DB::transaction(function () use ($actor, $qrCodeId) {
            $qrCode = QrCode::query()->lockForUpdate()->find($qrCodeId);
            if ($qrCode === null) {
                throw new ModelNotFoundException('El código QR no existe.');
            }

            if ($actor->hasRole('ADMINISTRADOR_NEGOCIO') && $actor->negocio_id !== $qrCode->negocio_id) {
                throw new AuthorizationException('No puedes cancelar QR de otro negocio.');
            }

            if ($qrCode->estado !== 'ACTIVO') {
                throw new RuntimeException("Solo se puede cancelar un QR activo (estado actual: {$qrCode->estado}).");
            }

            $qrCode->update(['estado' => 'CANCELADO']);

            return $qrCode;
        });
    }

    public function redeem(User $actor, string $token): PointMovement
    {
        // La transacción devuelve null cuando el QR resultó expirado: así el cambio a EXPIRADO
        // se confirma (commit) y la excepción se lanza después, sin revertirlo.
        $movement = DB::transaction(function () use ($actor, $token) {
            $qrCode = QrCode::query()->where('token', $token)->lockForUpdate()->first();

            if ($qrCode === null) {
                throw new RuntimeException('El código QR no existe.');
            }

            if ($qrCode->estado === 'UTILIZADO') {
                throw new RuntimeException('El código QR ya fue utilizado.');
            }

            // Los QR de un negocio suspendido o dado de baja ya no dan puntos (al suspenderlo se cancelan
            // los vigentes; esto cubre cualquiera que hubiera quedado).
            if (! $qrCode->business?->estado) {
                throw new RuntimeException(self::BUSINESS_UNAVAILABLE_MESSAGE);
            }

            if ($qrCode->estado === 'CANCELADO') {
                throw new RuntimeException('El código QR está cancelado.');
            }

            if ($qrCode->estado === 'EXPIRADO') {
                throw new RuntimeException('El código QR está expirado.');
            }

            if ($qrCode->fecha_expiracion !== null && $qrCode->fecha_expiracion->lessThanOrEqualTo(now())) {
                $qrCode->update([
                    'estado' => 'EXPIRADO',
                ]);

                return null;
            }

            $qrCode->update([
                'estado' => 'UTILIZADO',
                'fecha_uso' => now(),
                'usuario_id' => $actor->id,
            ]);

            $movement = PointMovement::query()->create([
                'usuario_id' => $actor->id,
                'negocio_id' => $qrCode->negocio_id,
                'qr_id' => $qrCode->id,
                'venta_id' => $qrCode->venta_id,
                // Quien genero el QR. Los QR anteriores a la columna creado_por solo lo tienen en su venta.
                'otorgado_por' => $qrCode->creado_por ?? $qrCode->sale?->creado_por,
                'cantidad' => $qrCode->puntos,
                'tipo' => 'GANANCIA',
                'fecha' => now(),
            ]);

            return $movement;
        });

        if ($movement === null) {
            throw new RuntimeException('El código QR está expirado.');
        }

        return $movement;
    }

    private function resolveBusinessId(User $actor, ?int $businessId): int
    {
        if ($actor->hasRole('ADMINISTRADOR_NEGOCIO')) {
            if ($actor->negocio_id === null) {
                throw new RuntimeException('El administrador no tiene negocio asignado.');
            }

            if ($businessId !== null && $businessId !== (int) $actor->negocio_id) {
                throw new RuntimeException('No puedes generar QR para otro negocio.');
            }

            return (int) $actor->negocio_id;
        }

        if ($businessId === null || $businessId <= 0) {
            throw new RuntimeException('Debes indicar un negocio para generar el código QR.');
        }

        return $businessId;
    }

    private function generateUniqueToken(): string
    {
        do {
            $token = Str::upper(Str::random(48));
        } while (QrCode::query()->where('token', $token)->exists());

        return $token;
    }

    private function generateSvg(string $content): string
    {
        $renderer = new ImageRenderer(
            // Un QR más grande con quiet zone mayor mejora el escaneo en pantalla.
            new RendererStyle(512, 4),
            new SvgImageBackEnd(),
        );

        $writer = new Writer($renderer);

        return $writer->writeString($content);
    }
}
