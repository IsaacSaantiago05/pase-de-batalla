<?php

namespace App\Http\Controllers;

use App\Http\Requests\Business\UpdateBusinessLinksRequest;
use App\Http\Requests\Business\UpdateGiftPieceRequest;
use App\Http\Requests\UploadImageRequest;
use App\Http\Resources\BusinessResource;
use App\Models\Business;
use App\Models\IslandElement;
use App\Services\GiftPieceService;
use App\Support\ApiResponse;
use App\Support\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Perfil publico de un negocio: foto de portada, foto de perfil, enlaces y la pieza de la isla que regala.
 * El administrador de negocio edita solo el suyo; el administrador general, el de cualquiera.
 */
class BusinessProfileController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly GiftPieceService $giftPieceService)
    {
    }

    public function updateCover(UploadImageRequest $request, Business $business): JsonResponse
    {
        return $this->replaceImage($request, $business, 'portada', 'Foto de portada actualizada correctamente.');
    }

    public function deleteCover(Request $request, Business $business): JsonResponse
    {
        return $this->removeImage($request, $business, 'portada', 'Foto de portada eliminada correctamente.');
    }

    public function updateLogo(UploadImageRequest $request, Business $business): JsonResponse
    {
        return $this->replaceImage($request, $business, 'logo', 'Foto de perfil actualizada correctamente.');
    }

    public function deleteLogo(Request $request, Business $business): JsonResponse
    {
        return $this->removeImage($request, $business, 'logo', 'Foto de perfil eliminada correctamente.');
    }

    public function updateLinks(UpdateBusinessLinksRequest $request, Business $business): JsonResponse
    {
        if ($denied = $this->deny($request, $business)) {
            return $denied;
        }

        // Solo se guardan el nombre y la direccion de cada enlace, en el orden en que llegaron.
        $links = collect($request->validated('enlaces'))
            ->map(fn (array $link): array => ['nombre' => $link['nombre'], 'url' => $link['url']])
            ->values()
            ->all();

        $business->update(['enlaces' => $links]);

        return $this->success('Enlaces actualizados correctamente.', new BusinessResource($business->fresh()));
    }

    /**
     * Pieza de la isla que el negocio regala a sus clientes o, si aun no elige, las que puede elegir y a cuantos
     * clientes les llegaria.
     */
    public function giftPiece(Request $request, Business $business): JsonResponse
    {
        if ($request->user()->hasRole('ADMINISTRADOR_NEGOCIO') && $request->user()->negocio_id !== $business->id) {
            return $this->error('No tienes permiso para ver este negocio.', null, 403);
        }

        return $this->success('Pieza de regalo obtenida correctamente.', $this->giftPiecePayload($business));
    }

    /**
     * Elige la pieza de regalo. Es definitivo: despues ya no se puede cambiar (422). Quien ya gano puntos en el
     * negocio la recibe en ese momento.
     */
    public function updateGiftPiece(UpdateGiftPieceRequest $request, Business $business): JsonResponse
    {
        if ($denied = $this->deny($request, $business)) {
            return $denied;
        }

        try {
            $result = $this->giftPieceService->choose($business, (int) $request->validated('elemento_id'));
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        }

        $delivered = $result['entregadas'];
        $message = match (true) {
            $delivered === 0 => 'Pieza de regalo guardada.',
            $delivered === 1 => 'Pieza de regalo guardada. La recibió 1 cliente que ya había comprado en el negocio.',
            default => sprintf('Pieza de regalo guardada. La recibieron %s clientes que ya habían comprado en el negocio.', number_format($delivered)),
        };

        return $this->success($message, $this->giftPiecePayload($business->fresh()) + ['entregadas' => $delivered]);
    }

    /**
     * @return array<string, mixed>
     */
    private function giftPiecePayload(Business $business): array
    {
        $summary = $this->giftPieceService->summary($business);
        $piece = fn (IslandElement $element): array => [
            'id' => $element->id,
            'nombre' => $element->nombre,
            'descripcion' => $element->descripcion,
            'recurso' => $element->recurso,
        ];

        return [
            'pieza' => $summary['pieza'] ? $piece($summary['pieza']) : null,
            'opciones' => $summary['opciones']->map($piece)->values()->all(),
            'clientes_pendientes' => $summary['clientes_pendientes'],
            'clientes_con_regalo' => $summary['clientes_con_regalo'],
        ];
    }

    private function replaceImage(UploadImageRequest $request, Business $business, string $column, string $message): JsonResponse
    {
        if ($denied = $this->deny($request, $business)) {
            return $denied;
        }

        $previous = $business->{$column};
        $business->update([$column => MediaStorage::store($request->file('imagen'), MediaStorage::BUSINESSES)]);

        // La imagen anterior ya no se usa: se borra para no acumular archivos.
        MediaStorage::delete($previous);

        return $this->success($message, new BusinessResource($business->fresh()));
    }

    private function removeImage(Request $request, Business $business, string $column, string $message): JsonResponse
    {
        if ($denied = $this->deny($request, $business)) {
            return $denied;
        }

        $previous = $business->{$column};
        $business->update([$column => null]);
        MediaStorage::delete($previous);

        return $this->success($message, new BusinessResource($business->fresh()));
    }

    private function deny(Request $request, Business $business): ?JsonResponse
    {
        if ($request->user()->hasRole('ADMINISTRADOR_NEGOCIO') && $request->user()->negocio_id !== $business->id) {
            return $this->error('No tienes permiso para modificar este negocio.', null, 403);
        }

        // Un negocio dado de baja queda de solo lectura.
        if ($business->isRetired()) {
            return $this->error(Business::RETIRED_MESSAGE, null, 422);
        }

        return null;
    }
}
