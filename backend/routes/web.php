<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Enlace que traian los correos de "olvide mi contrasena" enviados antes de que el correo llevara directo a la
// app (App\Notifications\ResetPasswordNotification). Se conserva para que esos enlaces sigan funcionando.
Route::get('/reset-password/{token}', function (Request $request, string $token) {
    $frontendUrl = rtrim((string) config('app.frontend_user_url'), '/');
    $correo = (string) $request->query('email', '');

    return redirect()->away($frontendUrl.'/reset-password?token='.urlencode($token).'&correo='.urlencode($correo));
})->name('password.reset');
