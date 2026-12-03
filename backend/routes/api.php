<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdministratorController;
use App\Http\Controllers\AppealController;
use App\Http\Controllers\BattlePassController;
use App\Http\Controllers\BusinessClientController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessProfileController;
use App\Http\Controllers\CaptchaController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\IslandController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PointsController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QrController;
use App\Http\Controllers\RedemptionController;
use App\Http\Controllers\RewardController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\UserController;
use App\Support\MediaStorage;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    // Reto del captcha que piden el registro y "Olvide mi contraseña" (App\Support\Captcha).
    Route::get('/captcha', CaptchaController::class)->middleware('throttle:captcha');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
    // Segundo paso del inicio de sesion del panel: el codigo de la app de autenticacion (TwoFactorService).
    Route::post('/two-factor/login', [AuthController::class, 'twoFactorLogin'])->middleware('throttle:two-factor');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth-forgot-password');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-reset-password');
    // Apelar una suspension desde la pantalla de acceso. Pide el correo y la contraseña, asi que comparte el
    // limite de intentos del inicio de sesion: no da mas oportunidades de probar contraseñas.
    Route::post('/appeals', [AppealController::class, 'store'])->middleware('throttle:auth-login');
});

// Imagenes de los negocios (portada y foto de perfil) y fotos de perfil de los usuarios.
// Sin sesion: una etiqueta <img> no envia el token. El nombre de cada archivo es aleatorio.
Route::get('/media/{path}', MediaController::class)->where('path', MediaStorage::PATH_PATTERN);

// Todo lo que pide sesion tiene ademas un tope general por cuenta (limite `api`, en AppServiceProvider).
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::prefix('auth')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/terms', [AuthController::class, 'acceptTerms']);
        Route::post('/logout', [AuthController::class, 'logout']);

        // Configurar la verificacion en dos pasos, obligatoria solo para el administrador general (los administradores
        // de negocio entran con la contraseña). La sesion de una cuenta que aun no la configura solo sirve aqui (y en
        // /me, /terms y /logout): ver RoleMiddleware.
        Route::prefix('two-factor')->middleware('role:ADMINISTRADOR_GENERAL')->group(function (): void {
            Route::post('/setup', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
            Route::post('/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:two-factor')->name('two-factor.confirm');

            // Con la verificacion ya activa ("Mi cuenta"): consultarla, codigos de respaldo nuevos y cambiar de
            // telefono. Las dos ultimas piden la contraseña y un codigo.
            Route::get('/', [TwoFactorController::class, 'status']);
            Route::post('/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->middleware('throttle:two-factor');
            Route::post('/change', [TwoFactorController::class, 'startChange'])->middleware('throttle:two-factor');
            Route::post('/change/confirm', [TwoFactorController::class, 'confirmChange'])->middleware('throttle:two-factor');
        });

        // Verificar el correo de la cuenta de cliente con un codigo de 6 digitos: pedirlo y escribirlo.
        Route::prefix('email')->middleware('role:CLIENTE')->group(function (): void {
            Route::post('/code', [EmailVerificationController::class, 'send'])->middleware('throttle:email-code-send');
            Route::post('/verify', [EmailVerificationController::class, 'verify'])->middleware('throttle:email-code-verify');
        });
    });

    // El cliente elimina su propia cuenta (pide su contrasena). Las cuentas del panel las administra el administrador general.
    Route::post('/profile/delete', [ProfileController::class, 'destroy'])->middleware(['role:CLIENTE', 'throttle:account-delete']);

    Route::middleware('role:CLIENTE,ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL')->group(function (): void {
        Route::put('/profile', [ProfileController::class, 'update']);
        Route::post('/profile/photo', [ProfileController::class, 'updatePhoto']);
        Route::delete('/profile/photo', [ProfileController::class, 'deletePhoto']);
        Route::get('/directory/businesses', [DirectoryController::class, 'businesses']);
        Route::get('/directory/businesses/{business}', [DirectoryController::class, 'business']);
    });

    Route::get('/business-clients', [BusinessClientController::class, 'index'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
    Route::get('/statistics', [StatisticsController::class, 'index'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');

    Route::prefix('points/adjustments')->middleware('role:ADMINISTRADOR_GENERAL')->group(function (): void {
        Route::get('/', [PointsController::class, 'adjustments']);
        Route::post('/', [PointsController::class, 'adjust']);
    });

    Route::prefix('users')->middleware('role:ADMINISTRADOR_GENERAL,ADMINISTRADOR_NEGOCIO')->group(function (): void {
        Route::get('/', [UserController::class, 'index']);
        Route::get('/{user}', [UserController::class, 'show']);
        Route::put('/{user}', [UserController::class, 'update']);
        // Desactivar una cuenta le quita el acceso a toda la plataforma, no a un solo negocio.
        Route::patch('/{user}/status', [UserController::class, 'updateStatus'])->middleware('role:ADMINISTRADOR_GENERAL');
    });

    Route::prefix('businesses')->middleware('role:ADMINISTRADOR_GENERAL,ADMINISTRADOR_NEGOCIO')->group(function (): void {
        Route::get('/', [BusinessController::class, 'index']);
        Route::get('/{business}', [BusinessController::class, 'show']);
        Route::post('/', [BusinessController::class, 'store'])->middleware('role:ADMINISTRADOR_GENERAL');
        Route::put('/{business}', [BusinessController::class, 'update']);
        // Suspender (estado false) o reactivar (estado true), ver el impacto antes de confirmar y dar de baja definitiva.
        Route::patch('/{business}/status', [BusinessController::class, 'updateStatus'])->middleware('role:ADMINISTRADOR_GENERAL');
        Route::get('/{business}/impacto', [BusinessController::class, 'impact'])->middleware('role:ADMINISTRADOR_GENERAL');
        Route::post('/{business}/baja', [BusinessController::class, 'retire'])->middleware('role:ADMINISTRADOR_GENERAL');

        // Perfil publico: el negocio edita el suyo y el administrador general el de cualquiera.
        Route::post('/{business}/cover', [BusinessProfileController::class, 'updateCover']);
        Route::delete('/{business}/cover', [BusinessProfileController::class, 'deleteCover']);
        Route::post('/{business}/logo', [BusinessProfileController::class, 'updateLogo']);
        Route::delete('/{business}/logo', [BusinessProfileController::class, 'deleteLogo']);
        Route::put('/{business}/links', [BusinessProfileController::class, 'updateLinks']);
        // Pieza de la isla que el negocio regala a sus clientes.
        Route::get('/{business}/gift-piece', [BusinessProfileController::class, 'giftPiece']);
        Route::put('/{business}/gift-piece', [BusinessProfileController::class, 'updateGiftPiece']);
    });

    Route::prefix('points')->middleware('role:CLIENTE,ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL')->group(function (): void {
        Route::get('/balance', [PointsController::class, 'balance']);
        Route::get('/history', [PointsController::class, 'history']);
        Route::get('/business-history', [PointsController::class, 'businessHistory'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
    });

    Route::prefix('battle-pass')->middleware('role:CLIENTE')->group(function (): void {
        Route::get('/progress', [BattlePassController::class, 'progress']);
        Route::post('/tiers/{tier}/claim', [BattlePassController::class, 'claim']);
        Route::post('/claim-all', [BattlePassController::class, 'claimAll']);
    });

    Route::prefix('island')->middleware('role:CLIENTE')->group(function (): void {
        Route::get('/catalog', [IslandController::class, 'catalog']);
        Route::get('/layout', [IslandController::class, 'layout']);
        Route::post('/unlock', [IslandController::class, 'unlock']);
        Route::post('/layout', [IslandController::class, 'updateLayout']);
        Route::delete('/layout/{elemento}', [IslandController::class, 'removeFromLayout'])->whereNumber('elemento');
    });

    Route::prefix('qr')->middleware('role:CLIENTE,ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL')->group(function (): void {
        Route::get('/', [QrController::class, 'index'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
        Route::get('/{qrCode}', [QrController::class, 'show'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
        Route::get('/{qrCode}/image', [QrController::class, 'image'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
        Route::patch('/{qrCode}/cancel', [QrController::class, 'cancel'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
        // QR por cantidad libre de puntos: solo el administrador general. El negocio genera QR desde sus productos (POST /sales).
        Route::post('/generate', [QrController::class, 'generate'])->middleware('role:ADMINISTRADOR_GENERAL');
        Route::post('/redeem', [QrController::class, 'redeem'])->middleware(['role:CLIENTE', 'throttle:qr-redeem']);
    });

    Route::prefix('rewards')->middleware('role:CLIENTE,ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL')->group(function (): void {
        Route::get('/', [RewardController::class, 'index']);
        Route::get('/summary', [RewardController::class, 'summary'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
        Route::get('/{reward}', [RewardController::class, 'show'])->whereNumber('reward');
        Route::post('/', [RewardController::class, 'store'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
        Route::put('/{reward}', [RewardController::class, 'update'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
        Route::patch('/{reward}/status', [RewardController::class, 'updateStatus'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
        // Foto del articulo: el negocio la pone en sus recompensas y el administrador general en cualquiera.
        Route::post('/{reward}/photo', [RewardController::class, 'updatePhoto'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
        Route::delete('/{reward}/photo', [RewardController::class, 'deletePhoto'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
    });

    Route::prefix('products')->middleware('role:CLIENTE,ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL')->group(function (): void {
        Route::get('/', [ProductController::class, 'index']);
        Route::post('/', [ProductController::class, 'store'])->middleware('role:ADMINISTRADOR_NEGOCIO');
        Route::put('/{product}', [ProductController::class, 'update'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
        Route::patch('/{product}/status', [ProductController::class, 'updateStatus'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
    });

    Route::prefix('sales')->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL')->group(function (): void {
        Route::get('/', [SaleController::class, 'index']);
        Route::post('/', [SaleController::class, 'store'])->middleware('role:ADMINISTRADOR_NEGOCIO');
    });

    Route::prefix('redemptions')->middleware('role:CLIENTE,ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL')->group(function (): void {
        Route::get('/my', [RedemptionController::class, 'myHistory'])->middleware('role:CLIENTE');
        Route::post('/', [RedemptionController::class, 'store'])->middleware(['role:CLIENTE', 'throttle:redemption-create']);
        Route::get('/business', [RedemptionController::class, 'businessHistory'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
        Route::get('/business/summary', [RedemptionController::class, 'businessSummary'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
        Route::patch('/{redemption}/status', [RedemptionController::class, 'updateStatus'])->middleware('role:ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL');
    });

    // Notificaciones de quien inicio sesion (hoy: el aviso al negocio cuando canjean una de sus recompensas).
    Route::prefix('notifications')->middleware('role:CLIENTE,ADMINISTRADOR_NEGOCIO,ADMINISTRADOR_GENERAL')->group(function (): void {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/summary', [NotificationController::class, 'summary']);
        Route::post('/read-all', [NotificationController::class, 'markAllRead']);
        Route::patch('/{notification}/read', [NotificationController::class, 'markRead']);
    });

    Route::prefix('admin')->middleware('role:ADMINISTRADOR_GENERAL')->group(function (): void {
        Route::prefix('administrators')->group(function (): void {
            Route::get('/', [AdministratorController::class, 'index']);
            Route::post('/', [AdministratorController::class, 'store']);
            Route::get('/{administrator}', [AdministratorController::class, 'show']);
            Route::put('/{administrator}', [AdministratorController::class, 'update']);
            Route::patch('/{administrator}/status', [AdministratorController::class, 'updateStatus']);
            // Quitar la verificacion en dos pasos de otro administrador (perdio su telefono): la configura de nuevo al entrar.
            Route::delete('/{administrator}/two-factor', [AdministratorController::class, 'resetTwoFactor']);
        });

        // Apelaciones de cuentas desactivadas y negocios suspendidos: verlas y aceptarlas o rechazarlas.
        Route::prefix('appeals')->group(function (): void {
            Route::get('/', [AppealController::class, 'index']);
            Route::get('/summary', [AppealController::class, 'summary']);
            Route::patch('/{appeal}/status', [AppealController::class, 'updateStatus']);
        });
    });
});
