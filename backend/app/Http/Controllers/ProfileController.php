<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadImageRequest;
use App\Http\Requests\User\DeleteAccountRequest;
use App\Http\Requests\User\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\AccountDeletionService;
use App\Services\EmailVerificationService;
use App\Services\SecurityNoticeService;
use App\Support\ApiResponse;
use App\Support\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    use ApiResponse;

    public const ACCOUNT_DELETED_MESSAGE = 'Tu cuenta se eliminó.';

    public function __construct(
        private readonly EmailVerificationService $emailVerification,
        private readonly AccountDeletionService $accountDeletion,
        private readonly SecurityNoticeService $securityNotices,
    ) {
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = collect($request->validated())->only(['nombre', 'correo', 'password'])->all();
        $emailChanged = $request->changesEmail();
        $previousEmail = (string) $user->correo;

        $user->update($data);

        // Aviso por correo: el de la contraseña a la cuenta y el del correo a la direccion anterior.
        if (array_key_exists('password', $data)) {
            $this->securityNotices->passwordChanged($user);
        }
        if ($emailChanged) {
            $this->securityNotices->emailChanged($user, $previousEmail);
        }

        if (array_key_exists('password', $data) || $emailChanged) {
            // Cierra las demas sesiones abiertas al cambiar la contrasena o el correo.
            $current = $user->currentAccessToken();
            $user->tokens()->when($current?->id, fn ($query, $id) => $query->where('id', '!=', $id))->delete();
        }

        // El correo nuevo de un cliente esta sin verificar: se le manda su codigo. Si el correo no sale,
        // lo puede pedir despues desde la app.
        if ($emailChanged && $user->hasRole('CLIENTE')) {
            $this->emailVerification->reset($user);
            $this->emailVerification->sendQuietly($user);
        }

        return $this->success('Perfil actualizado correctamente.', new UserResource($user->fresh()->load('role')));
    }

    /**
     * El cliente elimina su cuenta: inmediato y sin vuelta atras (ver AccountDeletionService).
     */
    public function destroy(DeleteAccountRequest $request): JsonResponse
    {
        $this->accountDeletion->delete($request->user());

        return $this->success(self::ACCOUNT_DELETED_MESSAGE);
    }

    /**
     * Sube o cambia la foto de perfil de quien inicio sesion.
     */
    public function updatePhoto(UploadImageRequest $request): JsonResponse
    {
        $user = $request->user();
        $previous = $user->foto;

        // `foto` no es asignable en masa: solo cambia por aqui, con una imagen ya validada.
        $user->forceFill(['foto' => MediaStorage::store($request->file('imagen'), MediaStorage::USERS)])->save();

        // La foto anterior ya no se usa: se borra para no acumular archivos.
        MediaStorage::delete($previous);

        return $this->success('Foto de perfil actualizada correctamente.', new UserResource($user->fresh()->load('role')));
    }

    public function deletePhoto(Request $request): JsonResponse
    {
        $user = $request->user();
        $previous = $user->foto;

        $user->forceFill(['foto' => null])->save();
        MediaStorage::delete($previous);

        return $this->success('Foto de perfil eliminada correctamente.', new UserResource($user->fresh()->load('role')));
    }
}
