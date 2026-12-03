<?php

namespace App\Http\Controllers;

use App\Http\Resources\BusinessProfileResource;
use App\Models\Business;
use App\Services\GiftPieceService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectoryController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly GiftPieceService $giftPieceService)
    {
    }

    /**
     * Negocios participantes visibles para cualquier usuario autenticado: solo activos y datos publicos.
     */
    public function businesses(): JsonResponse
    {
        $businesses = Business::query()
            ->where('estado', true)
            ->withCount(['products as productos_activos' => fn ($query) => $query->where('estado', true)])
            ->orderBy('nombre')
            ->get();

        return $this->success('Negocios participantes obtenidos correctamente.', BusinessProfileResource::collection($businesses));
    }

    /**
     * Perfil publico de un negocio: portada, foto de perfil, datos de contacto y enlaces.
     */
    public function business(Request $request, Business $business): JsonResponse
    {
        // Un negocio desactivado no existe para los clientes.
        if (! $business->estado) {
            return $this->error('Negocio no encontrado.', null, 404);
        }

        $business->loadCount(['products as productos_activos' => fn ($query) => $query->where('estado', true)]);

        // Pieza de la isla que regala el negocio: la que el cliente ya recibio o la que ganaria al comprar ahi.
        $gift = $this->giftPieceService->forClient($business, $request->user());
        $business->setAttribute('pieza_regalo', $gift === null ? null : [
            'nombre' => $gift['pieza']->nombre,
            'recurso' => $gift['pieza']->recurso,
            'categoria' => $gift['pieza']->categoria,
            'recibida' => $gift['recibida'],
        ]);

        return $this->success('Negocio obtenido correctamente.', new BusinessProfileResource($business));
    }
}
