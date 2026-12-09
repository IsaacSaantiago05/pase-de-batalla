<?php

namespace App\Http\Controllers;

use App\Http\Requests\Appeals\ResolveAppealRequest;
use App\Http\Requests\Appeals\StoreAppealRequest;
use App\Http\Resources\AppealResource;
use App\Models\Appeal;
use App\Services\AppealService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Apelaciones de cuentas desactivadas y negocios suspendidos: se envian sin sesion desde la pantalla de acceso
 * y las revisa el administrador general.
 */
class AppealController extends Controller
{
    use ApiResponse;

    public const SENT_MESSAGE = 'Apelación enviada. El administrador general la revisará y te avisaremos por correo.';

    public const ACCEPTED_MESSAGE = 'Apelación aceptada.';

    public const REJECTED_MESSAGE = 'Apelación rechazada.';

    public function __construct(private readonly AppealService $appeals)
    {
    }

    /**
     * Sin sesion: la cuenta se identifica con su correo y su contraseña.
     */
    public function store(StoreAppealRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $status = $this->appeals->submit($validated['correo'], $validated['password'], $validated['mensaje'], $validated['captcha'] ?? null);

        return $this->success(self::SENT_MESSAGE, ['bloqueo' => $status], 201);
    }

    /**
     * `estado=PENDIENTE` lista las que esperan respuesta, de la mas antigua a la mas reciente; `estado=RESUELTA`,
     * las ya resueltas, de la mas reciente a la mas antigua. Sin filtro van todas, primero las pendientes.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Appeal::query()->with(['user.role', 'business', 'resolver']);

        match ($request->query('estado')) {
            Appeal::PENDING => $query->where('estado', Appeal::PENDING)->orderBy('id'),
            'RESUELTA' => $query->where('estado', '!=', Appeal::PENDING)->orderByDesc('resuelta_en')->orderByDesc('id'),
            default => $query->orderByRaw('estado = ? desc', [Appeal::PENDING])->orderByDesc('id'),
        };

        $appeals = $query->paginate(min(max($request->integer('per_page', 50), 1), 100));

        return $this->success('Apelaciones listadas correctamente.', AppealResource::collection($appeals));
    }

    /**
     * Cuantas esperan respuesta, para el aviso del panel.
     */
    public function summary(): JsonResponse
    {
        return $this->success('Resumen de apelaciones obtenido correctamente.', [
            'pendientes' => Appeal::query()->where('estado', Appeal::PENDING)->count(),
        ]);
    }

    /**
     * `estado: ACEPTADA` reactiva la cuenta o el negocio; `estado: RECHAZADA` deja la suspension como esta.
     * `correo_enviado` dice si el aviso a quien apelo salio.
     */
    public function updateStatus(ResolveAppealRequest $request, Appeal $appeal): JsonResponse
    {
        $validated = $request->validated();

        try {
            [$resolved, $mailSent] = $this->appeals->resolve($appeal, $validated['estado'], $validated['respuesta'] ?? null, $request->user());
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        }

        return $this->success($resolved->estado === Appeal::ACCEPTED ? self::ACCEPTED_MESSAGE : self::REJECTED_MESSAGE, [
            ...(new AppealResource($resolved))->resolve($request),
            'correo_enviado' => $mailSent,
        ]);
    }
}
