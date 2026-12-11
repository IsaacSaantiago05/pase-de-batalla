# Pase de Batalla

Plataforma de fidelizacion gamificada con puntos globales, niveles, QR, recompensas e isla personalizable.

Estado actual: Fase 1, Fase 2 base, Fase 3, Fase 4 (puntos globales), Fase 5 backend (QR transaccional), Fase 6 (recompensas/canjes transaccionales), Fase 7 (battle pass base) y Fase 8 (isla MVP) completadas.

## Estructura del proyecto

```
pase-de-batalla/
	apps/
		user-app/        # React + TS + Vite + Tailwind + PWA
		admin-app/       # React + TS + Vite + Tailwind + PWA
	backend/           # Laravel API REST
	tools/composer/    # composer.phar local
```

## Backend (Laravel)

### Modulos implementados

- Autenticacion API con Sanctum.
- Registro, login, logout, perfil autenticado y recuperacion de password.
- Verificacion del correo del cliente con un codigo de 6 digitos (sin verificar se puede usar la app, pero no canjear).
- Eliminacion de la cuenta por el propio cliente, al momento: se borran sus datos personales y su historial queda anonimo.
- Apelacion de suspensiones: quien no puede entrar porque su cuenta fue desactivada o su negocio suspendido pide desde el inicio de sesion que se revise, y el administrador general la acepta o la rechaza.
- Verificacion en dos pasos obligatoria para el administrador general: ademas de la contraseña, un codigo de una app de autenticacion (o un codigo de respaldo). Los administradores de negocio entran solo con la contraseña.
- Captcha propio en el registro y en "Olvide mi contraseña": una prueba de trabajo que resuelve el navegador, sin servicios de terceros.
- Roles: CLIENTE, ADMINISTRADOR_NEGOCIO, ADMINISTRADOR_GENERAL.
- Gestion inicial de usuarios y negocios con aislamiento por negocio.
- Motor de puntos globales con historial. El nivel del cliente se calcula con sus puntos ganados (no se guarda). La plataforma solo maneja puntos, no dinero.
- Modulo QR transaccional con token unico, expiracion, uso unico y bloqueo de doble uso.
- Modulo de recompensas y canjes con descuento inmediato de stock/puntos y reposicion por cancelacion.
- Modulo de battle pass con 150 niveles, insignias (Bronce, Plata, Oro, Diamante) y bonos de puntos que el cliente reclama.
- Modulo de isla 3D: catalogo de 59 piezas por nivel del pase (estructuras, decoracion, mascotas, personajes y bloques), desbloqueo y piezas colocadas en casillas, con giro. La isla crece con cada insignia.
- Piezas de regalo de los negocios: cada negocio elige una mascota (hay 24), una sola vez, y sus clientes la reciben con su primera compra ahi. Cada mascota es de un solo negocio. Ver "Piezas de regalo de los negocios".
- Validaciones con Form Requests.
- Respuestas API consistentes con formato success/message/data.

### Tablas/migraciones incluidas

- roles
- usuarios
- negocios
- movimientos_puntos
- codigos_qr
- recompensas
- canjes
- elementos_isla (`es_regalo` marca las mascotas que regalan los negocios; esas no se desbloquean por nivel)
- usuario_elementos (`negocio_id`: el negocio que regalo la pieza; vacio en las que se desbloquearon por nivel)
- configuracion_isla
- pase_batalla_tiers (los niveles 2 a 150 del pase)
- usuario_pase_batalla (niveles que cada cliente ya reclamo)
- aceptaciones_legales (que version de los terminos acepto cada cuenta y cuando)
- codigos_verificacion_correo (el codigo vigente de cada cuenta que aun no verifica su correo; se guarda cifrado en un solo sentido, como las contrasenas)
- apelaciones (quien apelo, si es por su cuenta o por su negocio, su mensaje, el estado, la respuesta, quien la resolvio y cuando; `vigente` marca las de la suspension actual)
- personal_access_tokens (Sanctum)

`negocios` tiene ademas `elemento_regalo_id`: la pieza de la isla que el negocio regala hoy. Es unica en la tabla, asi que dos negocios no pueden regalar la misma ni aunque guarden al mismo tiempo.

`usuarios` tiene ademas `correo_verificado_en` (cuando se verifico el correo; las cuentas que ya existian quedaron verificadas al migrar), `eliminada_en` (cuando el cliente elimino su cuenta) y, para la verificacion en dos pasos del administrador general, `dos_factores_secreto` (la clave de la app de autenticacion, cifrada con `APP_KEY`), `dos_factores_activado_en`, `dos_factores_codigos_respaldo` (huellas bcrypt de los codigos de respaldo que no se han usado) y `dos_factores_ultimo_paso` (el ultimo codigo aceptado no vuelve a servir).

### Seeders incluidos

- RoleSeeder
- BusinessSeeder
- BattlePassTierSeeder (carga los 149 niveles del pase; sin el todos los clientes quedan en nivel 1)
- IslandElementSeeder (las 59 piezas por nivel y las 24 mascotas de regalo de la isla; se puede correr de nuevo: actualiza las piezas y conserva lo que cada cliente ya desbloqueo, recibio o coloco, y la pieza que eligio cada negocio)
- AdminGeneralSeeder

En una base que ya existe, despues de migrar hay que cargar los niveles y el catalogo de la isla:

```bash
php artisan db:seed --class=BattlePassTierSeeder
php artisan db:seed --class=IslandElementSeeder
```

Usuario admin de desarrollo:

- correo: admin@pasedebatalla.local
- password: AdminDev1234

La primera vez que entra al panel pide configurar la verificacion en dos pasos: hace falta una app de autenticacion en el telefono (ver "Verificacion en dos pasos").

### Endpoints disponibles

Auth:

- GET /api/auth/captcha: reto del captcha que piden el registro y "Olvide mi contraseña" (ver "Captcha").
- POST /api/auth/register (`nombre`, `correo`, `password`, `password_confirmation`, `acepta_terminos`, `terminos_version` y `captcha`): sin aceptar los terminos no se crea la cuenta (ver "Terminos y Condiciones y Aviso de Privacidad"). Al crear la cuenta se envia el codigo de verificacion; la respuesta trae `verificacion.codigo_enviado` (`false` si el servidor de correo fallo: la cuenta se crea igual y el codigo se pide despues).
- POST /api/auth/email/code (solo CLIENTE): envia un codigo nuevo al correo de la cuenta. Ver "Verificacion del correo".
- POST /api/auth/email/verify (solo CLIENTE; `codigo`, 6 digitos): verifica el correo.
- POST /api/auth/login (`correo`, `password` y `app`: `cliente` o `panel`). En el panel, un administrador general con la verificacion en dos pasos activa no recibe sesion sino `data.dos_factores`, y uno que aun no la configura recibe una sesion que solo sirve para configurarla (ver "Verificacion en dos pasos"); un administrador de negocio recibe la sesion con la contraseña.
- POST /api/auth/two-factor/login, POST /api/auth/two-factor/setup y POST /api/auth/two-factor/confirm: ver "Verificacion en dos pasos".
- GET /api/auth/two-factor, POST /api/auth/two-factor/recovery-codes, POST /api/auth/two-factor/change y POST /api/auth/two-factor/change/confirm (solo ADMINISTRADOR_GENERAL): la propia cuenta cambia de telefono o pide codigos de respaldo nuevos. Ver "Verificacion en dos pasos".
- POST /api/auth/appeals (sin sesion; `correo`, `password` y `mensaje`): apela la suspension de la cuenta o del negocio. Ver "Apelaciones".
- POST /api/auth/terms (con sesion, cualquier rol; `acepta_terminos` y `terminos_version`): guarda que la cuenta acepto esa version de los terminos.
- POST /api/auth/forgot-password (`correo` y `captcha`): si falla el servidor de correo responde 503 (ver "Correo real"); si no, siempre responde lo mismo, "Si el correo está registrado, te enviamos un enlace para restablecer tu contraseña...", aunque el correo no tenga cuenta o ya se haya pedido un enlace hace menos de un minuto; asi no sirve para averiguar que correos estan registrados
- POST /api/auth/reset-password (`token`, `correo`, `password`, `password_confirmation`): al cambiar la contrasena cierra todas las sesiones abiertas de esa cuenta. Un enlace vencido, ya usado o de otro correo responde 422 "El enlace para restablecer la contraseña no es válido o ya venció. Pide uno nuevo."
- GET /api/auth/me
- POST /api/auth/logout (invalida en el servidor la sesion con la que se llama)

Cada app acepta solo sus cuentas: la del cliente a las cuentas CLIENTE y el panel a ADMINISTRADOR_NEGOCIO y ADMINISTRADOR_GENERAL. Lo decide el servidor con el campo obligatorio `app` del inicio de sesion. Si la cuenta es de la otra app no se crea sesion y responde 422 en `correo`: "Esta cuenta es del panel de administración. Inicia sesión en el panel." (app `cliente`) o "Esta cuenta es de cliente. Inicia sesión en la app de Pase de Batalla." (app `panel`). Ese mensaje solo sale con el correo y la contrasena correctos; con la contrasena mal responde "Credenciales inválidas.", igual que un correo que no existe. Orden de las comprobaciones: credenciales, usuario inactivo, cuenta que no es de esa app, negocio suspendido o dado de baja. El nombre del token guarda la app (`cliente` o `panel`); el registro abre una sesion `cliente`. Una misma cuenta no sirve para las dos apps: el administrador que quiera juntar puntos usa una cuenta de cliente aparte.

Rate limit aplicado:

- /api/auth/register: 3 intentos por minuto por IP
- /api/auth/login: 5 intentos por minuto por IP + correo, y ademas 20 por minuto por IP en total (para que no sirva probar una contrasena comun contra muchos correos)
- /api/auth/appeals: el mismo limite que el inicio de sesion y compartido con el (tambien recibe correo y contrasena, asi que no da intentos extra para adivinarla)
- /api/auth/forgot-password: 3 intentos por minuto por IP
- /api/auth/captcha: 30 retos por minuto por IP
- /api/auth/two-factor/login, /api/auth/two-factor/confirm, /api/auth/two-factor/recovery-codes, /api/auth/two-factor/change y /api/auth/two-factor/change/confirm: 10 intentos por minuto por IP, y ademas 10 fallos por hora por cuenta, vengan de donde vengan y sumando codigos y contraseñas equivocados de estas rutas (despues, ni el codigo correcto entra hasta que pase la hora)
- /api/auth/reset-password: 5 intentos por minuto por IP
- /api/qr/redeem: 10 intentos por minuto por IP + usuario
- /api/redemptions: 10 intentos por minuto por IP + usuario
- /api/auth/email/code: 10 codigos por hora por cuenta (ademas de la espera de 60 segundos entre uno y otro)
- /api/auth/email/verify: 10 intentos por minuto por cuenta (ademas de los 5 intentos de cada codigo)
- /api/profile/delete: 5 intentos por minuto por cuenta
- Todo lo que pide sesion: 240 peticiones por minuto por cuenta (limite `api`). El uso normal queda muy por debajo; las apps consultan avisos cada 20 o 30 segundos.

Los limites por IP dependen de que el servidor conozca la IP real de quien llama: detras de un proxy hay que configurar `TRUSTED_PROXIES` (ver "Seguridad").

Al pasar un limite la API responde 429 con el mensaje "Demasiados intentos seguidos. Espera N segundos y vuelve a intentarlo." (`App\Support\TooManyAttempts`, en `bootstrap/app.php`) y la cabecera `Retry-After`.

Mensajes de la API: los errores de validacion (422) traen en `message` solo el primer error, sin el "(and 1 more error)" que Laravel agrega en ingles; todos siguen en `errors`, por campo. Los Form Requests de inicio de sesion, registro y recuperacion de contrasena tienen sus mensajes en español.

Correo de recuperacion: `App\Notifications\ResetPasswordNotification`, en español (los textos fijos de la plantilla de Laravel estan en `backend/lang/es.json`). Se envia a la columna `correo` del usuario (`User::routeNotificationForMail`); sin eso Laravel buscaba un campo `email`, que no existe, y el correo nunca salia. El enlace del correo lleva directo a `FRONTEND_USER_URL/reset-password?token=...&correo=...` y vence a los 60 minutos. Se arma con esa direccion configurada y nunca con el host de la peticion: si no, quien pide el restablecimiento de otra cuenta podria hacer que el enlace apuntara a un sitio suyo. La ruta `/reset-password/{token}` del backend se conserva solo para los correos enviados antes de este cambio. Con `MAIL_MAILER=log` (desarrollo) el correo no se envia: queda completo en `backend/storage/logs/laravel.log` (ver "Correo real").

Verificacion del correo (solo cuentas CLIENTE):

- El codigo tiene 6 digitos, llega por correo (`App\Notifications\EmailVerificationCodeNotification`, en español), vence a los 15 minutos y admite 5 intentos. Cada cuenta tiene un solo codigo vigente: pedir otro reemplaza al anterior, y hay que esperar 60 segundos entre uno y otro. En la base se guarda cifrado en un solo sentido, igual que una contrasena.
- **Sin verificar la cuenta funciona**: puede entrar, escanear QR, ganar puntos, reclamar niveles y armar su isla. Lo unico bloqueado es canjear: POST /api/redemptions responde 403 "Verifica tu correo para poder canjear recompensas."
- POST /api/auth/email/code responde 200 con `correo`, `reenviar_en` (segundos) y `vigencia_minutos`; si el correo ya estaba verificado, 200 con `correo_verificado: true` y sin enviar nada; si aun no pasan los 60 segundos, 429 con `reenviar_en`; si falla el servidor de correo, 503 (ver "Correo real").
- POST /api/auth/email/verify responde 422 en `codigo` cuando no coincide ("El código no es correcto. Te quedan N intentos."), ya vencio, se quedo sin intentos, era para otro correo o nunca se pidio. Un codigo correcto solo sirve una vez.
- Si el cliente cambia su correo (PUT /api/profile), el nuevo queda sin verificar y se le envia un codigo. Si se lo cambia el administrador general (PUT /api/users/{user}; un administrador de negocio no puede) tambien queda sin verificar y se cierran las sesiones de esa cuenta, pero no se envia nada: el cliente pide el codigo desde la app.
- Las cuentas del panel no pasan por esto: se crean ya verificadas (las da de alta el administrador general) y estas dos rutas les responden 403.
- Todas las respuestas que traen un usuario (registro, inicio de sesion, GET /api/auth/me, perfil) incluyen `correo_verificado`.

Captcha (registro y "Olvide mi contraseña"):

- No usa servicios de terceros (ni reCAPTCHA ni hCaptcha): es una prueba de trabajo. GET /api/auth/captcha da `algoritmo` (`SHA-256`), `sal`, `reto` (el sha256 de la sal seguida de un numero secreto entre 0 y `maximo`), `maximo`, `firma` y `vence_en`. El navegador prueba numeros hasta dar con el del reto y lo manda en `captcha` (`sal`, `numero`, `reto` y `firma`) junto con el formulario. La persona no ve nada; a quien quiera crear miles de cuentas o pedir miles de correos le cuesta tiempo de procesador cada uno.
- La firma (HMAC con `APP_KEY`) impide inventar un reto o alargar su vigencia. Cada reto vence a los 20 minutos y sirve una sola vez, aunque se intente usar en la otra ruta.
- Sin captcha, o con uno mal resuelto, vencido o ya usado, responde 422 en `captcha`: "No pudimos comprobar que no eres un robot. Inténtalo de nuevo." Se revisa solo cuando lo demas del formulario esta bien, asi que un error en otro campo no gasta el reto.
- La dificultad es `CAPTCHA_MAX_NUMBER` (500000 por defecto, en `config/captcha.php`): en promedio el navegador prueba la mitad. Medido en una computadora de escritorio, 250000 tardan unos 0.2 segundos. Las pruebas la bajan a 200 (`phpunit.xml`).
- En las apps: `packages/shared/src/captcha.ts` pide y resuelve el reto en cuanto se abre la pantalla y prepara otro despues de cada envio; `packages/shared/src/sha256.ts` es un SHA-256 propio, porque `crypto.subtle` no existe cuando la app se abre por http desde otro equipo de la red.
- Clases: `App\Support\Captcha` y `App\Http\Controllers\CaptchaController`.

Verificacion en dos pasos (administrador general):

- Obligatoria **solo para el administrador general** (`User::requiresTwoFactor`). Los administradores de negocio entran al panel solo con la contraseña: POST /api/auth/login les da la sesion completa, las rutas /api/auth/two-factor/... les responden 403 y en sus respuestas no aparece `dos_factores_activo`. Hasta el 2026-12-02 tambien era obligatoria para ellos; se quito porque escribir el codigo en cada inicio de sesion resultaba tedioso.
- **Interruptor `ADMIN_TWO_FACTOR`** (`config/auth.php`, `admin_two_factor`): encendido por defecto. Con `ADMIN_TWO_FACTOR=false` el administrador general entra solo con la contraseña, como uno de negocio: `requiresTwoFactor()` responde `false`, el login da la sesion completa, `dos_factores_activo` no aparece en las respuestas y la app oculta "Verificación en dos pasos" en Mi cuenta y en /administrators. No borra nada: los secretos y codigos de respaldo de quien ya la configuro se conservan y vuelven a pedirse al encender el interruptor otra vez. Es solo para pruebas o demostraciones: `scripts/presentacion.ps1` lo apaga para la API que arranca (y lo quita al terminar), y el `.env` queda como estaba. **En produccion debe quedar encendido** (no escribirlo, o `true`).
- Usa codigos de 6 digitos que cambian cada 30 segundos (TOTP, RFC 6238), los de Google Authenticator, Microsoft Authenticator y apps parecidas. No hay SMS ni correo: nada sale a un tercero.
- **La primera vez** (o despues de que se la quiten), POST /api/auth/login da una sesion que **solo sirve para configurarla** (token con la habilidad `dos-factores:configurar`). Con ella responden GET /api/auth/me, POST /api/auth/terms, POST /api/auth/logout y estas dos rutas; todo lo demas responde 403 "Configura la verificación en dos pasos para continuar." con `data.dos_factores_pendiente: true`.
  - POST /api/auth/two-factor/setup: genera la clave y devuelve `secreto` (para escribirla a mano en la app), `uri` (`otpauth://...`: en el telefono abre la app de autenticacion) y `qr` (el codigo QR como imagen SVG en una direccion `data:`). Pedirla otra vez la reemplaza.
  - POST /api/auth/two-factor/confirm (`codigo`): el primer codigo de la app la activa. Cierra todas las sesiones de la cuenta y devuelve `user`, una sesion completa nueva (`token`) y 8 `codigos_respaldo` (XXXX-XXXX). Los codigos de respaldo solo se entregan esa vez.
- **Despues**, POST /api/auth/login con la contraseña correcta no da sesion: responde 200 "Escribe el código de tu app de autenticación." con `data.dos_factores` (`desafio` y `vence_en`, 600 segundos). La sesion llega con POST /api/auth/two-factor/login (`desafio` y `codigo`, o `codigo_respaldo` en lugar de `codigo`).
  - Codigo equivocado: 422 en `codigo` ("El código no es correcto. Escribe el que aparece ahora en tu app de autenticación."). Codigo de respaldo equivocado o ya usado: 422 en `codigo_respaldo`. Los codigos de respaldo se aceptan en minusculas, sin guion o con espacios.
  - El desafio aguanta varios intentos dentro de sus 10 minutos, pero da una sola sesion; vencido, alterado o ya usado responde 422 en `desafio`: "Pasó demasiado tiempo. Vuelve a escribir tu correo y tu contraseña."
  - Se acepta el codigo del momento y el de 30 segundos antes o despues (por relojes desfasados), y cada codigo sirve una sola vez.
  - Si la cuenta se desactivo entre la contraseña y el codigo, responde como el inicio de sesion (422 con `data.bloqueo`).
- **Desde su propia cuenta** (sesion completa del administrador general; con la sesion que solo sirve para configurarla responden 403, y a un administrador de negocio o un cliente tambien):
  - GET /api/auth/two-factor: `activa`, `activada_en` y `codigos_respaldo_restantes`.
  - Las otras tres piden la contraseña actual (`password_actual`) y un codigo: `codigo` de la app o `codigo_respaldo` (el de respaldo se gasta). Contraseña equivocada: 422 en `password_actual` ("La contraseña actual no es correcta."); codigo equivocado: 422 en `codigo` o `codigo_respaldo`, como al entrar. Una sesion abierta sola no basta para cambiar nada.
  - POST /api/auth/two-factor/recovery-codes: 8 codigos de respaldo nuevos; los anteriores dejan de servir. No cierra sesiones.
  - POST /api/auth/two-factor/change: una clave nueva para el telefono nuevo (`secreto`, `uri`, `qr` y `vence_en`, 900 segundos). Queda pendiente, cifrada, en la cache: **hasta confirmarla la cuenta sigue entrando con el telefono de siempre**. Pedir otra reemplaza a la anterior.
  - POST /api/auth/two-factor/change/confirm (`codigo`, el primero del telefono nuevo): desde ese momento solo sirve el telefono nuevo. Da 8 codigos de respaldo nuevos (los anteriores dejan de servir) y cierra las demas sesiones de la cuenta; la que hizo el cambio sigue abierta. Si la clave vencio o no se pidio: 422 en `codigo` ("La clave nueva venció o no se ha generado. Vuelve a empezar el cambio de teléfono.").
  - Quitarle la verificacion a una cuenta (o el comando de abajo) descarta tambien un cambio de telefono pendiente.
- **Si pierde el telefono**, entra con un codigo de respaldo y, desde Mi cuenta, cambia de telefono con otro codigo de respaldo. Si tampoco tiene codigos, otro administrador general le quita la verificacion (DELETE /api/admin/administrators/{administrator}/two-factor, o "Quitar verificación en dos pasos" en /administrators): se cierran sus sesiones y la configura de nuevo al entrar. La propia no se quita desde el panel: para eso (por ejemplo, si solo hay un administrador general) esta el comando `php artisan dos-factores:quitar correo@ejemplo.com`, desde `backend`. El comando solo acepta administradores generales.
- La clave se guarda cifrada con `APP_KEY`. **Si cambia `APP_KEY`, ningun administrador general puede entrar** hasta quitarle la verificacion con ese comando.
- Las respuestas de la propia cuenta y el listado de administradores traen `dos_factores_activo` solo en las cuentas de administrador general.
- La migracion que la agrego (`2026_12_02_002300_add_dos_factores_to_usuarios`) cerro las sesiones del panel que ya estaban abiertas, porque se habian iniciado solo con la contraseña.
- La migracion `2026_12_02_002400_dos_factores_solo_para_el_administrador_general` la dejo solo para el administrador general: borro la clave y los codigos de respaldo de los administradores de negocio y cerro sus sesiones que solo servian para configurarla (sus sesiones completas siguen abiertas). La clave borrada no se recupera; al deshacerla se cierran las sesiones de los administradores de negocio, que al entrar la configurarian de nuevo.
- Clases: `App\Services\TwoFactorService`, `App\Support\Totp` y `App\Http\Controllers\TwoFactorController`. La restriccion de la sesion para configurarla esta en `App\Http\Middleware\RoleMiddleware`.

Apelaciones:

- POST /api/auth/appeals (sin sesion)
- GET /api/admin/appeals (solo ADMINISTRADOR_GENERAL; `estado`: `PENDIENTE` o `RESUELTA`, y `per_page` hasta 100)
- GET /api/admin/appeals/summary (solo ADMINISTRADOR_GENERAL): `pendientes`, cuantas esperan respuesta.
- PATCH /api/admin/appeals/{appeal}/status (solo ADMINISTRADOR_GENERAL; `estado`: `ACEPTADA` o `RECHAZADA`, y `respuesta` opcional, maximo 1000)

Que se puede apelar: una cuenta desactivada (de cliente o de administrador) y un negocio suspendido. La baja definitiva de un negocio y una cuenta eliminada no se apelan.

- **Como se entera la persona de que puede apelar:** cuando el inicio de sesion se rechaza por una de esas dos causas, la respuesta 422 conserva su mensaje de siempre ("Usuario inactivo." o "Tu negocio está suspendido...") y agrega `data.bloqueo`: `tipo` (`CUENTA` o `NEGOCIO`), `negocio` (su nombre), `puede_apelar`, `apelar_desde` (desde cuando, si hay que esperar) y `apelacion` (`estado`, `fecha`, `respuesta` y `resuelta_en` de la apelacion de esa suspension, o `null`). Si el rechazo no se puede apelar, `bloqueo` es `null`. Solo llega con el correo y la contrasena correctos.
- **Quien apela no tiene sesion:** POST /api/auth/appeals recibe el correo y la contrasena de la cuenta y el `mensaje` (10 a 1000 caracteres). Con credenciales incorrectas responde 422 "Credenciales inválidas." en `correo`. Si la cuenta no esta suspendida, ya hay una apelacion en revision o falta esperar, responde 422 en `apelacion` con el motivo. Al crearla responde 201 con el `bloqueo` actualizado.
- **Una a la vez:** mientras hay una apelacion PENDIENTE no se puede enviar otra. La de un negocio es **una sola para todos sus administradores**: cualquiera la envia y todos ven en que va.
- **Tras un rechazo hay que esperar 7 dias** para apelar otra vez la misma suspension (`AppealService::RETRY_DAYS`).
- **Aceptar levanta la suspension:** reactiva la cuenta o el negocio (igual que PATCH /api/businesses/{business}/status con `estado: true`: los canjes y QR cancelados al suspender no se recuperan). **Rechazar** la mantiene.
- **La respuesta llega por correo** a quien apelo (`App\Notifications\AppealResolvedNotification`, en español), con el texto de `respuesta` si se escribio. Si el servidor de correo falla, la decision se guarda igual y la respuesta trae `correo_enviado: false`; la persona ve el resultado al intentar iniciar sesion.
- **Reactivar desde otro lado cierra la apelacion:** si el administrador general reactiva el negocio en "Negocios" o la cuenta por la API mientras hay una apelacion pendiente, queda como ACEPTADA, sin autor y sin correo. Una suspension posterior empieza limpia: no arrastra el rechazo ni la espera de la anterior.
- Las apelaciones se borran con la cuenta que las envio (al eliminarla su dueño) y con el negocio al darlo de baja.

Usuarios:

- GET /api/users: en orden alfabetico por nombre, 20 por pagina (`per_page` hasta 100, `page` para las siguientes). Filtros opcionales: `buscar` (parte del nombre o del correo, sin distinguir mayusculas; `%` y `_` se buscan como texto), `rol` (`CLIENTE`, `ADMINISTRADOR_NEGOCIO` o `ADMINISTRADOR_GENERAL`) y `estado` (`1` las activas, `0` las desactivadas). Un valor que no se reconoce se ignora. Cada cuenta trae `negocio`, el nombre del negocio de un administrador de negocio (`null` en las demas).
- GET /api/users/{user}
- PUT /api/users/{user}
- PATCH /api/users/{user}/status (solo ADMINISTRADOR_GENERAL): `estado: false` desactiva la cuenta y `estado: true` la reactiva. Una cuenta desactivada no puede iniciar sesion ni usar la plataforma, en ningun negocio, y sus sesiones abiertas reciben 401 al momento; por eso no lo decide un administrador de negocio, que aqui recibe 403 "No tienes permisos para realizar esta acción." Su dueño puede apelar (ver "Apelaciones"). La propia no se desactiva: 422 "No puedes desactivar tu propia cuenta." (tambien por PUT /api/users/{user} con `estado: false`), para que el administrador general no se quede fuera del panel.

A que cuentas alcanza cada rol: el ADMINISTRADOR_GENERAL, a todas. El ADMINISTRADOR_NEGOCIO, solo a sus clientes: cuentas CLIENTE con algun movimiento de puntos en su negocio (o asignadas a el, como se guardaban antes). Cualquier otra cuenta, incluidas la suya y las de otros administradores, le responde 403 "No tienes permiso para editar este usuario."

Campos de PUT /api/users/{user} (`nombre`, `correo`, `rol_id`, `negocio_id`, `estado` y `password` con `password_confirmation`):

- ADMINISTRADOR_NEGOCIO: solo `nombre`. Si la peticion trae `rol_id`, `negocio_id`, `correo`, `password` o `estado` (aunque sea con el valor que la cuenta ya tiene) responde 403 "No puedes modificar rol, negocio, correo, contraseña ni estado de un usuario." y no cambia nada. El correo esta en esa lista porque quien controla el correo de una cuenta puede pedir "olvide mi contrasena" y quedarse con ella; el estado, porque desactivar una cuenta le quita el acceso a toda la plataforma y no solo a ese negocio.
- ADMINISTRADOR_GENERAL: todos, con dos limites: el `correo` solo el de un cliente, y la `password` la de cualquier cuenta menos la suya. El `correo` se lo cambia a un cliente para corregirlo cuando el cliente ya no puede hacerlo desde su perfil. Al cambiarlo, el correo nuevo queda **sin verificar** (no se envia ningun codigo: el cliente lo pide desde la app, y mientras tanto no puede canjear) y **se cierran todas las sesiones abiertas de esa cuenta**, que vuelve a entrar con el correo nuevo y su contrasena de siempre. Reenviar el mismo correo, o cambiarle solo mayusculas, no cuenta como cambio.
- El correo de un administrador no se cambia por esta ruta: responde 422 "El correo de un administrador se cambia desde Administradores." (PUT /api/admin/administrators/{administrator}). El propio tampoco: 422 "Tu propio correo no se cambia desde aquí: hace falta tu contraseña actual." (PUT /api/profile).
- Si el administrador general envia `password` (con `password_confirmation`; debe cumplir la regla de contrasenas del proyecto) se restablece la contrasena de esa cuenta y **se cierran todas sus sesiones abiertas**, igual que en PUT /api/admin/administrators/{administrator}. La propia no se cambia por aqui: responde 422 "Para cambiar tu propia contraseña usa "Mi cuenta" e indica tu contraseña actual." (PUT /api/profile, que exige `password_actual`). Enviar el campo vacio no cambia nada.

El panel usa estas rutas en su pantalla /users (ver "Frontend admin"). Los clientes de un negocio se consultan con GET /api/business-clients.

Las cuentas que su dueño elimino no aparecen en GET /api/users, y consultarlas, editarlas o cambiar su estado responde 404 "Esta cuenta fue eliminada por su dueño."

Negocios:

- GET /api/businesses
- GET /api/businesses/{business}
- POST /api/businesses (solo ADMINISTRADOR_GENERAL)
- PUT /api/businesses/{business}. El ADMINISTRADOR_NEGOCIO puede editar el suyo (asi cambia `descripcion`, `direccion` y `telefono` desde "Mi negocio"). `descripcion` admite hasta 500 caracteres y `telefono` solo numeros, espacios y los signos + - ( ) . Un campo vacio borra el dato. El `estado` ya no se cambia aqui: mandarlo responde 422 (403 al ADMINISTRADOR_NEGOCIO).
- PATCH /api/businesses/{business}/status (solo ADMINISTRADOR_GENERAL): `estado: false` **suspende** el negocio y `estado: true` lo **reactiva**. La respuesta trae el negocio y, al suspender, `resumen` con lo que se hizo.
- GET /api/businesses/{business}/impacto (solo ADMINISTRADOR_GENERAL): lo que pasaria al suspender o dar de baja, sin cambiar nada: `recompensas_activas`, `productos_activos`, `canjes_por_cancelar`, `puntos_a_devolver`, `clientes_afectados`, `qr_vigentes`, `administradores` (id, nombre, correo) y `tiene_historial`.
- POST /api/businesses/{business}/baja (solo ADMINISTRADOR_GENERAL): **baja definitiva**. Recibe `confirmacion` (el nombre del negocio; se compara sin espacios en los extremos y sin distinguir mayusculas) y `motivo` (opcional, maximo 255). Si la confirmacion no coincide responde 422 y no cambia nada.
- GET /api/businesses/{business}/gift-piece (ADMINISTRADOR_NEGOCIO de ese negocio o ADMINISTRADOR_GENERAL): `pieza` (la que regala, o `null` si aun no elige), `opciones` (las mascotas libres que puede elegir, cada una con `id`, `nombre`, `descripcion` y `recurso`; llega vacia cuando ya eligio), `clientes_pendientes` (clientes que ya ganaron puntos ahi y aun no tienen regalo: la reciben al guardar) y `clientes_con_regalo`.
- PUT /api/businesses/{business}/gift-piece (los mismos): `elemento_id`. Elige la pieza y se la da en ese momento a los clientes pendientes; la respuesta agrega `entregadas`. **Es definitivo:** si el negocio ya tiene pieza responde 422 "Este negocio ya eligió su pieza de regalo y no se puede cambiar.", tambien al administrador general. Responde 422 con el motivo si la pieza no es de regalo, si ya es de otro negocio ("Otro negocio ya regala esa pieza. Elige otra.") o si el negocio esta suspendido o dado de baja. Ver "Piezas de regalo de los negocios".

Cada negocio trae `situacion`: `ACTIVO`, `SUSPENDIDO` o `BAJA` (ademas de `fecha_baja` y `motivo_baja`). `estado` sigue siendo `true` solo para los activos. GET /api/businesses acepta `per_page` (hasta 100) y lista al final los dados de baja.

Suspender (se puede revertir). El negocio deja de operar hasta que el administrador general lo reactive:

- Sus recompensas y productos dejan de verse en la app del cliente y sus recompensas no se pueden canjear ("Esta recompensa ya no está disponible.").
- Los canjes que no habia entregado (PENDIENTE y CONFIRMADO) se cancelan y los puntos vuelven a cada cliente. La devolucion es un movimiento AJUSTE sin `otorgado_por` y con `motivo`, asi que repone el saldo sin contar como puntos ganados.
- Sus QR vigentes se cancelan, no puede generar nuevos ni registrar ventas, y un QR suyo ya no se puede canjear.
- Sus administradores pierden el acceso: se cierran sus sesiones y al iniciar sesion reciben "Tu negocio está suspendido. Comunícate con el administrador general." Desde esa misma pantalla pueden apelar (ver "Apelaciones"). El administrador general si puede seguir editando sus datos, recompensas y productos.
- Deja de regalar su pieza de la isla y, si aun no tenia, no puede elegirla; los clientes que ya la tienen la conservan.
- Al reactivarlo todo vuelve a funcionar (tambien su pieza de regalo); los canjes y QR cancelados se quedan cancelados.

Dar de baja (definitivo). Hace todo lo de suspender y ademas:

- Desactiva para siempre sus recompensas y productos.
- **Borra las cuentas de sus administradores de negocio**, con sus sesiones, notificaciones y apelaciones. Las ventas que registraron y los puntos que otorgaron se conservan sin autor (`ventas.creado_por` y `movimientos_puntos.otorgado_por` quedan en null).
- El negocio queda marcado como `BAJA` y de solo lectura: no se puede reactivar ni editar, ni crearle recompensas, productos, administradores o QR (422 "Este negocio está dado de baja."). Su nombre queda libre para un negocio nuevo.
- Deja de regalar su pieza de la isla para siempre. Los clientes que ya la tienen la conservan y esa mascota sigue apartada; si nadie la habia recibido, queda libre para otro negocio.
- El historial (ventas, QR, movimientos y canjes) se conserva. Si el negocio no tenia ninguno, se borra por completo con sus imagenes y la respuesta lo indica con `eliminado_por_completo: true`.

En ningun caso cambian los puntos ganados ni el nivel de los clientes: conservan todo lo que ganaron en ese negocio.

Perfil publico del negocio (el ADMINISTRADOR_NEGOCIO edita solo el suyo; el ADMINISTRADOR_GENERAL, el de cualquiera):

- POST /api/businesses/{business}/cover: foto de portada. Se envia como `multipart/form-data` en el campo `imagen` (JPG, PNG o WebP, maximo 2 MB).
- DELETE /api/businesses/{business}/cover
- POST /api/businesses/{business}/logo: foto de perfil, mismo formato que la portada.
- DELETE /api/businesses/{business}/logo
- PUT /api/businesses/{business}/links: reemplaza la lista de enlaces. Recibe `enlaces`, un arreglo de hasta 8 elementos `{ nombre, url }`; solo se aceptan direcciones http o https. Una lista vacia los borra.
- GET /api/media/{carpeta}/{archivo}: entrega la imagen (`negocios` para las de los negocios, `usuarios` para las fotos de perfil, `recompensas` para las fotos de los articulos). Es publica (sin token) para poder usarse en etiquetas `<img>`; el nombre de cada archivo es aleatorio.

Las respuestas de negocios traen `logo_url`, `portada_url` y `enlaces`. Las imagenes se guardan en `storage/app/public/negocios` y se sirven por la ruta de arriba, asi que no hace falta ejecutar `php artisan storage:link`. El limite de 2 MB coincide con el `upload_max_filesize` que trae PHP por defecto; el panel reduce las fotos antes de subirlas.

Administradores (solo ADMINISTRADOR_GENERAL):

- GET /api/admin/administrators (cada cuenta trae `dos_factores_activo`)
- POST /api/admin/administrators
- GET /api/admin/administrators/{administrator}
- PUT /api/admin/administrators/{administrator}. Si se envia `password` (con `password_confirmation`; debe cumplir la regla de contrasenas del proyecto) se restablece la contrasena de esa cuenta y se cierran sus sesiones abiertas. La propia no se puede cambiar por aqui: va por PUT /api/profile, que exige `password_actual`. Si se envia un `correo` distinto se cambia el correo con el que esa cuenta inicia sesion y se cierran sus sesiones abiertas; es la unica via para cambiar el correo de un administrador de negocio. El administrador general no cambia aqui su propio correo (responde 422): lo hace con PUT /api/profile y su contrasena actual.
- PATCH /api/admin/administrators/{administrator}/status
- DELETE /api/admin/administrators/{administrator}/two-factor: quita la verificacion en dos pasos de otro administrador general y cierra sus sesiones (ver "Verificacion en dos pasos"). La propia responde 422, y la de un administrador de negocio tambien: "Los administradores de negocio no usan la verificación en dos pasos."

Regla de contrasenas (registro, nueva contrasena, perfil, alta y restablecimiento de administradores, y restablecimiento por PUT /api/users/{user}): minimo 8 caracteres, una mayuscula, una minuscula, un numero y un simbolo. Esta definida una sola vez en `AppServiceProvider` (`Password::defaults()`), sus mensajes en español en `App\Support\PasswordPolicy`, y la app y el panel muestran la misma lista con `packages/shared/src/password.ts`.

Puntos:

- GET /api/points/balance (`saldo_global`, `puntos_acumulados` y `nivel`)
- GET /api/points/history (cada movimiento incluye `negocio_nombre`)
- GET /api/points/business-history (solo administradores): los 20 movimientos mas recientes, cada uno con `usuario_nombre` y `negocio_nombre`. El ADMINISTRADOR_NEGOCIO ve los de su negocio. El ADMINISTRADOR_GENERAL ve los de toda la plataforma (incluidos los que no son de ningun negocio, como los bonos del pase) o, con `?negocio_id=`, los de ese negocio; un negocio que no existe responde 422.

Los puntos se otorgan con el QR de un producto (venta), o bien con un QR por cantidad de puntos o un ajuste manual, que son exclusivos del administrador general. El administrador de negocio decide los puntos de sus productos, pero con tope (ver abajo): no puede generar un QR por la cantidad que quiera.

Productos (catalogo por negocio, con puntos fijos; la plataforma no maneja precios ni dinero):

- GET /api/products (cliente: solo activos; admin de negocio: los suyos; admin general: todos, filtro `negocio_id`). Acepta `activos=1` (solo activos) y `per_page` (1 a 100). Cada producto incluye `negocio_nombre`.
- POST /api/products (solo ADMINISTRADOR_NEGOCIO, se crea en su negocio)
- PUT /api/products/{product} (ADMINISTRADOR_NEGOCIO sobre sus propios productos, o ADMINISTRADOR_GENERAL: edita nombre, descripcion, puntos o estado). Las ventas y los QR ya generados conservan el nombre y los puntos con los que se emitieron.
- PATCH /api/products/{product}/status (ADMINISTRADOR_NEGOCIO sobre sus propios productos, o ADMINISTRADOR_GENERAL)

El administrador de negocio crea, edita y activa o desactiva sus productos; el administrador general puede corregir los de cualquier negocio.

Cuantos puntos dar: la regla para los negocios es **1 punto por cada $10 del precio** (una compra de $150 da 15 puntos). El administrador de negocio no puede poner mas de **150 puntos por producto**, ni al crear ni al editar; el administrador general puede llegar a 100,000. Si el administrador general ya le puso a un producto mas de 150 puntos, el negocio puede seguir editando su nombre o su estado mientras no cambie esos puntos. Los topes estan en `App\Support\PointLimits` y el panel los muestra desde `apps/admin-app/src/lib/limits.ts`.

Un producto inactivo no genera QR y se elimina solo a los 7 dias de haberse desactivado (`desactivado_en`; el campo `se_elimina_en` indica la fecha). Reactivarlo cancela el plazo. Cumplido el plazo deja de listarse y responde 404; el borrado fisico lo hace `php artisan model:prune`, programado a diario (requiere `php artisan schedule:work` o cron). Las ventas conservan su copia del nombre y los puntos.

Ventas (cada venta genera un QR de un solo uso con la suma de puntos de sus productos):

- POST /api/sales (solo ADMINISTRADOR_NEGOCIO). Cuerpo: `{"items": [{"producto_id": 1, "cantidad": 2}]}`. Solo productos activos de su negocio; guarda una copia fija de nombre y puntos. Una venta no puede dar mas de **500 puntos** en total (responde 422 y hay que dividir la compra en varias ventas); la unica excepcion es vender una sola unidad de un producto que por si solo valga mas.
- GET /api/sales (admin de negocio: las suyas; admin general: todas, filtro `negocio_id`)

Al canjear el QR de una venta, el movimiento de puntos guarda `venta_id` y `otorgado_por` (quien registro la venta).

Directorio y perfil (cualquier usuario autenticado):

- GET /api/directory/businesses (negocios activos con datos publicos, `logo_url`, `portada_url`, `enlaces` y `productos_activos`)
- GET /api/directory/businesses/{business} (perfil publico de un negocio activo: portada, foto de perfil, contacto y enlaces). Trae tambien `pieza_regalo`: la mascota que el negocio regala (`nombre`, `recurso`, `categoria` y `recibida`, que es `true` si quien consulta ya tiene el regalo de ese negocio; en ese caso es la pieza que recibio), o `null` si no regala ninguna.
- PUT /api/profile (nombre, correo, password). Cambiar el `correo` o la `password` exige `password_actual` y cierra las demas sesiones de la cuenta; cambiar solo el nombre no la pide (reenviar el mismo correo no cuenta como cambio). Un ADMINISTRADOR_NEGOCIO no puede cambiar su propio correo, ni con su contrasena: responde 422 en `correo` con "Tu correo solo lo puede cambiar el administrador general." Asi una sesion abierta no basta para quedarse con la cuenta cambiando el correo y usando "olvide mi contrasena".
- POST /api/profile/photo: sube o cambia la foto de perfil propia. Se envia como `multipart/form-data` en el campo `imagen` (JPG, PNG o WebP, maximo 2 MB).
- DELETE /api/profile/photo: quita la foto de perfil propia.
- POST /api/profile/delete (solo CLIENTE; `password_actual` y `confirmacion: true`): elimina la cuenta propia, al momento y sin vuelta atras. Con la contrasena mal responde 422 "La contraseña no es correcta." y no cambia nada.

Eliminar la cuenta. Se borra lo personal y se conserva, sin nombre, lo que forma parte del historial de los negocios:

- Se borran el nombre, el correo, la contrasena, la foto, la isla (piezas desbloqueadas y colocadas), los niveles reclamados del pase, los avisos, las aceptaciones de los terminos, el codigo de verificacion y todas las sesiones. La fila de `usuarios` se queda, inactiva, con el nombre "Cuenta eliminada", un correo de relleno (`eliminada-<id>-<aleatorio>@cuenta-eliminada.invalid`, un dominio que nunca recibe correo) y `eliminada_en`.
- Los canjes que aun no se entregaban (PENDIENTE y CONFIRMADO) se cancelan con el motivo "El cliente eliminó su cuenta.": se repone la existencia y queda el movimiento de devolucion. Los entregados no cambian.
- Los movimientos de puntos y los canjes se conservan: las estadisticas, el historial y las existencias de cada negocio quedan igual. En el panel esa cuenta aparece como "Cuenta eliminada", tambien en los avisos de canje que el negocio ya tenia.
- Nadie puede volver a entrar a esa cuenta ni recuperar su contrasena. El correo original queda libre: se puede crear una cuenta nueva con el, que empieza de cero.
- Una cuenta eliminada no recibe ajustes de puntos y no cuenta en `clientes_registrados`.
- Las cuentas del panel no se eliminan por aqui (403): las del negocio las administra el administrador general.

`foto_url` solo aparece en el perfil de su dueño (GET /api/auth/me y las respuestas de /api/profile); los listados de usuarios que ven los administradores no la incluyen. Las fotos se guardan en `storage/app/public/usuarios`.

Clientes del negocio:

- GET /api/business-clients (ADMINISTRADOR_NEGOCIO: su negocio; ADMINISTRADOR_GENERAL: requiere `negocio_id`). Clientes con movimientos en el negocio, con puntos ganados, visitas y ultima visita. Un cliente que elimino su cuenta sigue en la lista con sus numeros, como "Cuenta eliminada", con `correo: null` y `eliminada: true`.

Ajustes manuales (solo ADMINISTRADOR_GENERAL):

- GET /api/points/adjustments: los 20 ajustes manuales mas recientes, cada uno con `usuario_nombre` (el cliente) y `otorgado_por_nombre` (quien lo hizo). En /adjustments el panel los muestra en tarjetas en el telefono y en una tabla (cliente, motivo, puntos, hecho por y fecha) en pantallas anchas; si la cuenta ya no existe queda "Cliente #id".
- POST /api/points/adjustments. Cuerpo: `{"correo": "...", "cantidad": -10, "motivo": "...", "negocio_id": null}`. Motivo obligatorio (min. 5), solo clientes, nunca deja el saldo en negativo; guarda `otorgado_por` y `motivo`.

Estadisticas (ADMINISTRADOR_NEGOCIO: su negocio; ADMINISTRADOR_GENERAL: toda la plataforma o `negocio_id`):

- GET /api/statistics. Devuelve `qr` con tres periodos (`hoy`, `semana` = ultimos 7 dias, `mes` = ultimos 30 dias), cada uno con `generados`, `utilizados`, `expirados`, `cancelados` y `activos`. Los QR ACTIVO ya vencidos se cuentan como expirados. Solo para el ADMINISTRADOR_GENERAL agrega `clientes_activos` (clientes distintos que ganaron puntos en cada periodo) y `clientes_registrados`. El dia empieza a medianoche de `APP_LOCAL_TIMEZONE` (por defecto America/Mexico_City). No incluye ventas ni dinero.

QR:

- GET /api/qr (solo ADMINISTRADOR_NEGOCIO y ADMINISTRADOR_GENERAL). Cada codigo incluye `negocio_nombre`, `usuario_nombre` (quien lo canjeo, o `null`) y `productos` (los productos de la venta que lo origino; lista vacia si se genero por cantidad de puntos). Acepta `estado` con uno o varios estados separados por coma (`ACTIVO`, `UTILIZADO`, `EXPIRADO`, `CANCELADO`); se filtra por el estado real, asi que un ACTIVO ya vencido cuenta como EXPIRADO. El panel pide por defecto `estado=ACTIVO,UTILIZADO`.
- GET /api/qr/{qrCode} (solo ADMINISTRADOR_NEGOCIO y ADMINISTRADOR_GENERAL). Trae ademas `usuario_nombre`, el nombre de quien lo canjeo (`null` si nadie). Mientras el QR vigente esta en pantalla, el panel lo consulta cada 3 segundos (hasta 5 segundos despues de que vence) para mostrar "Canjeado por *cliente*, +N puntos" en cuanto el cliente lo escanea, en lugar de "QR expirado".
- GET /api/qr/{qrCode}/image (solo ADMINISTRADOR_NEGOCIO y ADMINISTRADOR_GENERAL)
- POST /api/qr/generate (solo ADMINISTRADOR_GENERAL). Cuerpo: `{"negocio_id": 1, "puntos": 40}`; ambos obligatorios, puntos de 1 a 100000. El administrador de negocio genera sus QR desde sus productos con POST /api/sales.
- PATCH /api/qr/{qrCode}/cancel (ADMINISTRADOR_NEGOCIO de su negocio o ADMINISTRADOR_GENERAL; solo QR en estado ACTIVO)
- POST /api/qr/redeem (solo CLIENTE). La respuesta trae `nivel_anterior` y `nivel` para avisar al cliente cuando sube de nivel, y `pieza_regalo` (`id`, `nombre`, `recurso`, `categoria` y `negocio_nombre`) cuando esa compra le dio la pieza de regalo del negocio; si no, `null`.

Los QR que nadie canjeo (expirados o cancelados) se eliminan solos a los 30 dias de generados, junto con la venta que los origino; los canjeados se conservan como historial. Lo hace `php artisan model:prune`, programado a diario (requiere `php artisan schedule:work` o cron). Son 30 dias para que las estadisticas del mes sigan contando todos los QR generados.

Recompensas:

- GET /api/rewards (CLIENTE: solo activas, con stock y de negocios activos / ADMIN: gestion por negocio). Cada recompensa incluye `negocio_nombre`. 20 por pagina (`per_page` hasta 100, `page` para las siguientes); el cliente y el administrador general filtran con `negocio_id`. En la app del cliente, "Recompensas" trae "Ver más" y un selector de negocio.
- GET /api/rewards/summary (solo ADMINISTRADOR_NEGOCIO y ADMINISTRADOR_GENERAL): `total` (todas las recompensas que gestiona) y `agotadas` (activas sin existencias). El administrador de negocio cuenta las suyas; el general, todas o las de `negocio_id`.
- GET /api/rewards/{reward}: una recompensa por id, para abrirla por enlace aunque en la lista quede detras de "Ver más". Al cliente le responde 404 ("La recompensa no existe o ya no está disponible.") si esta desactivada, agotada o es de un negocio suspendido o dado de baja; al administrador de negocio, 403 si es de otro negocio.
- POST /api/rewards (solo ADMINISTRADOR_NEGOCIO y ADMINISTRADOR_GENERAL)
- PUT /api/rewards/{reward} (solo ADMINISTRADOR_NEGOCIO y ADMINISTRADOR_GENERAL). Con `cantidad_disponible` (entero de 0 a 100000) el negocio repone o corrige las existencias de sus recompensas. Tambien corrige `nombre`, `descripcion` y `puntos_requeridos`; si se mandan, nombre y puntos no pueden quedar vacios ("Escribe el nombre de la recompensa.", "Indica los puntos requeridos."). Cambiar los puntos no afecta a los canjes ya hechos: cada canje guarda los puntos que costo.
- PATCH /api/rewards/{reward}/status (solo ADMINISTRADOR_NEGOCIO y ADMINISTRADOR_GENERAL)
- POST /api/rewards/{reward}/photo: sube o cambia la foto del articulo. Se envia como `multipart/form-data` en el campo `imagen` (JPG, PNG o WebP, maximo 2 MB). El negocio solo en sus recompensas; el administrador general en cualquiera.
- DELETE /api/rewards/{reward}/photo: quita la foto del articulo.

Cada recompensa trae `foto_url` (null si no tiene foto). Existencias: cada canje descuenta 1 y un canje cancelado la devuelve. Al llegar a 0 la recompensa queda agotada: deja de aparecer en el listado de los clientes y no se puede canjear hasta que el negocio reponga la cantidad.

Canjes:

- GET /api/redemptions/my (solo CLIENTE). 20 por pagina (`per_page` hasta 100, `page`); "Mis canjes" trae "Ver más".
- POST /api/redemptions (solo CLIENTE). Pide el correo verificado: sin verificar responde 403 "Verifica tu correo para poder canjear recompensas."
- GET /api/redemptions/business (solo ADMINISTRADOR_NEGOCIO y ADMINISTRADOR_GENERAL). `vista=por_atender` trae los PENDIENTE y CONFIRMADO del mas viejo al mas nuevo; `vista=historial`, los COMPLETADO y CANCELADO del mas nuevo al mas viejo; sin `vista`, todos del mas nuevo al mas viejo (otro valor responde 422). 20 por pagina (`per_page` hasta 100). Para las siguientes se usa `despues_de` (en "Por atender") o `antes_de` (en el historial) con el id del ultimo canje que ya se tiene, asi no se salta ninguno cuando los que estan en pantalla pasan al historial; `page` tambien funciona. El panel muestra las dos vistas como pestañas "Por atender" e "Historial" con "Ver más", y al confirmar, entregar o cancelar cambia la tarjeta ahi mismo sin recargar la lista.
- GET /api/redemptions/business/summary (solo ADMINISTRADOR_NEGOCIO y ADMINISTRADOR_GENERAL): `por_atender`, cuantos canjes PENDIENTE y CONFIRMADO hay (los del negocio para su administrador; todos para el general).
- PATCH /api/redemptions/{redemption}/status (solo ADMINISTRADOR_NEGOCIO y ADMINISTRADOR_GENERAL). Recibe `estado` (CONFIRMADO, COMPLETADO o CANCELADO) y, solo al cancelar, `motivo` (opcional, maximo 255).

El canje sigue un orden fijo: PENDIENTE → CONFIRMADO → COMPLETADO (entregado). Marcar como entregado un canje sin confirmar responde 422 ("Primero confirma el canje antes de marcarlo como entregado."). Se puede cancelar mientras este PENDIENTE o CONFIRMADO; COMPLETADO y CANCELADO ya no cambian. Al cancelar se repone la existencia y los puntos vuelven al cliente en ese momento (movimiento AJUSTE sin `otorgado_por`, con el motivo "Devolución: canje de «...» cancelado por {negocio}"). El motivo que escriba el administrador se guarda en `canjes.motivo_cancelacion`; si el canje se cancela porque el negocio se suspende o se da de baja, queda "El negocio se suspendió." o "El negocio se dio de baja."; si el cliente elimina su cuenta, "El cliente eliminó su cuenta.". Cada canje trae `motivo_cancelacion` y `negocio_nombre`.

Notificaciones (cada usuario solo ve las suyas):

- GET /api/notifications: las mas recientes primero, con `titulo`, `mensaje`, `leida` y `fecha`.
- GET /api/notifications/summary: `no_leidas` y `ultima` (la mas reciente sin leer). Es la consulta que hace la campana: el panel cada 20 segundos y la app del cliente cada 30 (solo mientras esta a la vista).
- PATCH /api/notifications/{id}/read: marca una como leida.
- POST /api/notifications/read-all: marca todas como leidas.

Avisos que existen (campo `tipo`):

- `CANJE_NUEVO`: cuando un cliente canjea una recompensa, se notifica a los ADMINISTRADOR_NEGOCIO activos del negocio dueño de esa recompensa (a nadie mas), con el nombre del cliente y de la recompensa.
- `CANJE_CONFIRMADO`, `CANJE_ENTREGADO` y `CANJE_CANCELADO`: se notifica al cliente dueño del canje (a nadie mas) cada vez que su canje cambia de estado. El de cancelado dice cuantos puntos se le devolvieron y el motivo si lo hay; si el canje se cancelo al suspender o dar de baja el negocio, dice que el negocio ya no esta disponible (un aviso por cada canje). Traen ademas `negocio_nombre`, `motivo` y `puntos`.

Los avisos al cliente se envian cuando el cambio ya quedo guardado; si el aviso falla, el cambio de estado se conserva. Pedir el mismo estado que el canje ya tiene no avisa de nuevo. Todas se guardan en la tabla `notifications` (notificaciones de Laravel, canal `database`) y las de mas de 60 dias se borran con la tarea programada diaria. No son notificaciones push: el aviso aparece mientras el panel o la app estan abiertos.

Battle Pass (solo CLIENTE):

- GET /api/battle-pass/progress: `nivel_actual`, `nivel_maximo`, `puntos_acumulados`, `puntos_nivel_actual`, `puntos_siguiente_nivel`, `faltante`, `insignia_actual`, `siguiente_insignia` (nivel, insignia, puntos que faltan y bono), `niveles_por_reclamar`, `puntos_por_reclamar` y `tiers` (los 149 niveles con `nivel`, `puntos_requeridos`, `puntos_bono`, `insignia` y `estado_usuario`: BLOQUEADO, DESBLOQUEADO o RECLAMADO).
- POST /api/battle-pass/tiers/{tier}/claim: reclama el bono de un nivel ya alcanzado. No hace falta reclamar en orden; un nivel solo se puede reclamar una vez.
- POST /api/battle-pass/claim-all: reclama de una vez todos los niveles alcanzados que sigan pendientes. Devuelve `niveles_reclamados`, `puntos_reclamados` y `saldo_global`; si no hay nada pendiente responde con ceros.

Niveles: son 150. Todos los clientes empiezan en el nivel 1 y suben con sus puntos ganados en total (canjear recompensas no hace retroceder). El nivel no se guarda en el usuario: es 1 + los niveles del pase que ya alcanzo. La curva vive en `App\Support\LevelCurve`: subir al nivel `n` cuesta `round(20 * (1 + n/150)^1.6 + 5)` puntos (25 al inicio, 66 al final), asi que el nivel 10 pide 237 puntos ganados, el 50 pide 1,514, el 100 pide 3,687 y el 150 pide 6,586.

Bonos: cada nivel entrega 2 puntos y los niveles con insignia suman un bono (nivel 10 Bronce +15, nivel 50 Plata +40, nivel 100 Oro +75, nivel 150 Diamante +150; 578 puntos en total). Nada se acredita solo: el cliente los reclama. Se guardan como movimientos `BONO_NIVEL`, sin negocio: suman al saldo para canjear, pero no cuentan como puntos ganados (no hacen subir de nivel) ni aparecen en el historial o las estadisticas de ningun negocio.

Isla:

- GET /api/island/catalog (solo CLIENTE): las piezas con su estado para el cliente (BLOQUEADO, DISPONIBLE o DESBLOQUEADO). Cada una trae `es_regalo`, `negocio_id` y `negocio_nombre`; en las de regalo `nivel_requerido` es `null`. De las mascotas de regalo solo salen las que el cliente ya tiene y las que todavia puede ganar.
- GET /api/island/layout (solo CLIENTE): las piezas colocadas (`posicion_x`, `posicion_y` y `rotacion`) y, en `isla`, su nivel, etapa, radio y numero de casillas.
- POST /api/island/unlock (solo CLIENTE). Una pieza de regalo no se desbloquea aqui: responde 422 "Esta pieza es un regalo: se gana comprando en el negocio que la regala."
- POST /api/island/layout (solo CLIENTE): `elemento_id`, `posicion_x`, `posicion_y` y `rotacion` opcional (0 a 3, cuartos de vuelta). Pone o mueve la pieza.
- DELETE /api/island/layout/{elemento} (solo CLIENTE): quita la pieza de la isla; sigue desbloqueada.

La isla esta hecha de casillas con coordenadas enteras y (0, 0) al centro. Es redonda y crece con cada insignia (`App\Support\IslandGrid`): radio 3.2 (37 casillas) hasta el nivel 9, Bronce 3.7 (45), Plata 4.3 (61), Oro 4.8 (69) y Diamante 5.4 (97). Cada pieza ocupa una casilla y cada casilla tiene a lo mas una pieza; fuera de la isla o en una casilla ocupada la API responde 422 con el motivo ("Esa casilla está fuera de tu isla.", "Esa casilla ya tiene otra pieza."). Las posiciones guardadas con el editor anterior (coordenadas sueltas) no estorban: la app las muestra como piezas sin colocar.

El `nivel_requerido` de cada pieza es un nivel del pase de batalla. Hay piezas nuevas cada pocos niveles hasta el 150 y cada insignia trae una especial: Aventurero (10), Explorador (50), Exploradora (100) y Bloque de diamante (150). La lista completa esta en `IslandElementSeeder`; su `recurso` es el modelo 3D que dibuja la app.

#### Piezas de regalo de los negocios

Ademas de las piezas por nivel hay 24 mascotas de regalo (`IslandElementSeeder::REGALOS`, con `es_regalo`). No dependen del nivel: las reparten los negocios (`App\Services\GiftPieceService`).

- **Quien elige:** el negocio, en "Mi negocio" del panel (o el administrador general por el).
- **Se elige una sola vez:** la eleccion es definitiva. Una vez guardada nadie la puede cambiar, tampoco el administrador general. El panel lo avisa antes de elegir, en el dialogo de confirmacion y despues.
- **Una mascota, un negocio:** solo se pueden elegir las que no regala otro negocio y las que ningun cliente recibio ya de otro negocio. El indice unico de `negocios.elemento_regalo_id` lo garantiza aunque dos negocios guarden a la vez.
- **Cuando se gana:** con la primera compra en ese negocio, es decir, la primera vez que el cliente canjea ahi un QR. Queda en su inventario de la isla y recibe un aviso (`PIEZA_REGALO`). Es un regalo por negocio: las siguientes compras no dan otro.
- **Clientes de antes:** cuando el negocio elige su pieza, la reciben en ese momento (con aviso) todos los clientes que ya habian ganado puntos ahi y aun no tenian un regalo suyo.
- Una pieza entregada no se le quita al cliente.
- **Negocio suspendido:** si aun no tenia pieza no puede elegirla, y nadie nuevo gana la suya; quien ya la tiene la conserva. Al reactivarlo vuelve a regalarla.
- **Negocio dado de baja:** deja de regalar. Quien ya tiene su pieza la conserva y esa mascota sigue apartada; si nadie la habia recibido, queda libre para otro negocio.
- **Si la entrega falla:** los puntos del QR no se pierden. La entrega va despues de guardar los puntos y se reintenta sola en la siguiente compra del cliente en ese negocio.
- Si un cliente elimina su cuenta se borra su isla, incluidos los regalos; si vuelve a registrarse y compra, recibe el regalo como cualquier cliente nuevo.

## Frontend usuario

Rutas funcionales iniciales:

- /login
- /register (arriba del formulario se elige el tema, Oscuro o Claro; ver "Tema claro y oscuro")
- /forgot-password
- /reset-password (se abre desde el enlace del correo: toma el token y el correo del enlace y solo pide la contraseña nueva; con un enlace incompleto ofrece pedir uno nuevo)
- /verify-email (escribir el codigo de 6 digitos que llega por correo)
- /home
- /island
- /battle-pass
- /points
- /scan-qr
- /rewards
- /rewards/:id (al confirmar dice cuantos puntos le quedaran; al terminar muestra el numero de canje)
- /redemptions (numero de canje, negocio donde se recoge y que sigue segun el estado)
- /notifications (avisos de sus canjes; la campana esta en el encabezado del inicio)
- /history
- /businesses
- /businesses/:id (perfil del negocio: portada, foto de perfil, hasta 4 de sus recompensas con "Ver todas" (abre /rewards?negocio=id ya filtrada), la mascota que regala para la isla y enlaces)
- /profile
- /terms y /privacy (Terminos y Condiciones y Aviso de Privacidad; publicas, se leen sin iniciar sesion)

Incluye proteccion de rutas por sesion y consumo real de API para auth, puntos, historial, battle pass e isla.

La app solo acepta cuentas de cliente: una cuenta de administrador ve "Esta cuenta es del panel de administración. Inicia sesión en el panel." al intentar entrar. Si la API rechaza la sesion guardada (401: vencio o se cerro desde otro lado), la app la borra y vuelve a /login con el aviso "Tu sesión terminó. Vuelve a iniciar sesión.". "Cerrar sesion" (en /profile) invalida la sesion tambien en el servidor; sin conexion se borra de todos modos del telefono. En "Editar perfil", al modificar el correo aparece el campo "Contraseña actual".

Captcha: /register y /forgot-password piden y resuelven el reto en segundo plano en cuanto se abre la pantalla; la persona no ve ni hace nada. Si al enviar aun no termina, el envio lo espera (ver "Captcha").

Verificar el correo: al crear la cuenta la app lleva a /verify-email, donde se escribe el codigo (solo acepta digitos, aunque se pegue con espacios), se puede pedir otro cuando pasa la espera y "Ahora no" deja entrar sin verificar. Mientras el correo siga sin verificar, /profile muestra el aviso "Tu correo aún no está verificado" con el boton para verificarlo, y el detalle de una recompensa que ya se alcanza con los puntos ofrece "VERIFICAR CORREO" en lugar de canjear; al terminar se regresa a donde se estaba. Cambiar el correo en "Editar perfil" vuelve a pedir la verificacion.

Apelar una suspension: si la cuenta esta desactivada, /login muestra "Usuario inactivo." y debajo una tarjeta con el boton "APELAR", que abre un dialogo para explicar el caso (se envia con el correo y la contrasena ya escritos). Despues, al intentar entrar, la misma tarjeta dice si la apelacion sigue en revision o fue rechazada (con la respuesta y desde cuando se puede enviar otra); si fue aceptada, la cuenta simplemente entra. La tarjeta y el dialogo son comunes a las dos apps: `packages/shared/src/AccessAppeal.tsx`.

Eliminar la cuenta: al final de /profile esta "Eliminar mi cuenta". Abre un dialogo en dos pasos: primero explica que se borra, que se conserva y cuantos canjes sin recoger se van a cancelar; despues pide la contrasena. Al terminar, la app borra la sesion del telefono y vuelve a /login con el aviso "Tu cuenta y tus datos se eliminaron.".

El flujo de QR para cliente ya permite escaneo por camara (ademas de ingreso manual de token).

El flujo de recompensas permite canjear con descuento inmediato de puntos y stock.

La ruta /battle-pass muestra el nivel actual y su insignia, lo que hay por reclamar (con boton por nivel y «Reclamar todo»), la proxima insignia, las 4 insignias, los proximos 10 niveles y, plegados, los niveles ya reclamados. Nunca lista los 150 niveles a la vez.

Al canjear un QR, si el cliente sube de nivel se le avisa y se le lleva al pase. El inicio avisa cuando hay bonos sin reclamar, el perfil muestra la insignia junto al nivel y el historial distingue los «Bonos de nivel». La devolucion de un canje cancelado aparece como «Devolución de puntos», con su motivo si lo tiene (por ejemplo, que el negocio se suspendio).

El cliente recibe un aviso cuando su canje se confirma, se entrega o se cancela. Con la app abierta sube el numero de la campana del inicio, aparece un aviso emergente y suena el timbre (con vibracion en Android); el sonido se puede apagar en /notifications. Tocar un aviso, en la lista o en el emergente, lo marca como leido y lleva a /redemptions, donde un canje cancelado muestra su motivo. Tambien le avisa cuando un negocio le regala una pieza para su isla; ese aviso lleva a /island. Con la app cerrada no llega nada: los avisos push quedan para despues del despliegue.

### Isla 3D

El inicio y /island dibujan la isla de cada cliente en 3D con three.js: bloques de pasto y tierra, y encima sus piezas. La isla no se mueve sola; las mascotas y los personajes solo tienen su animacion de reposo. En /island:

- Se toca una casilla vacia y se elige que poner, o se elige una pieza de "Piezas sin colocar" y luego la casilla ("Poner donde haya espacio" la deja en la casilla libre mas cercana al centro).
- Se toca una pieza para girarla, moverla o guardarla en el inventario.
- Se arrastra para ver la isla desde otro lado y se pellizca (o rueda del mouse) para acercarla.
- Cada cambio se guarda solo, en el momento; si el servidor lo rechaza, la pieza vuelve a donde estaba y se explica por que.
- El catalogo muestra las 59 piezas por nivel con su imagen, filtradas por categoria, para desbloquear las que ya alcanzo el nivel.
- La pestaña "Regalos" del catalogo (aparece cuando hay alguno) junta las mascotas que regalan los negocios: las que el cliente ya tiene dicen de que negocio son, y las que aun puede ganar dicen en cual comprar, con un boton "Ver negocio".

Las mascotas de regalo se ven tambien fuera de la isla: al canjear un QR, si esa compra le dio una, la pantalla de puntos agregados la muestra con el boton "Ponerla en mi isla"; y el perfil de cada negocio (/businesses/:id) muestra la que regala y si el cliente ya la tiene.

Detalles:

- three.js va en su propio archivo (unos 150 kB comprimido) y solo se descarga cuando hay una isla en pantalla.
- Solo se dibuja continuamente si hay mascotas o personajes y la isla esta a la vista, a lo mas 30 cuadros por segundo. Si el sistema pide reducir el movimiento, quedan quietos.
- En un equipo sin WebGL 2 (o si el 3D falla) se muestra la imagen de la isla de siempre (`IslaNv1`), que tambien sigue en el arranque y en "Acerca de".
- Los modelos son del paquete "Cube World Kit" de Quaternius, con licencia CC0 (https://quaternius.com/packs/cubeworldkit.html). Estan en `apps/user-app/public/island/modelos` (.glb) y sus imagenes en `public/island/miniaturas`. Una pieza nueva necesita su modelo, su entrada en `apps/user-app/src/island/piezas.ts` (tamaño y animaciones) y su fila en `IslandElementSeeder`.
- `design/island/convertir_modelos.py` vuelve a generar los .glb a partir del paquete descargado: los pasa a binario, deja solo la animacion de reposo y corrige colores que el paquete trae mal (materiales que se veian negros y el sombrero del hongo).
- Las 24 mascotas de regalo (`Pet_*.glb`) son del paquete "Cube Pets" de Kenney, tambien con licencia CC0 (https://www.kenney.nl). `python design/island/convertir_modelos.py --mascotas "ruta/al/paquete"` las vuelve a generar: deja solo la animacion de reposo y mete la textura dentro de cada archivo. Todas van a la misma escala (`MASCOTA_DE_REGALO` en `piezas.ts`). Los creditos de los dos paquetes estan en `apps/user-app/public/island/modelos/LICENCIA.txt`.
- Las miniaturas de las mascotas de regalo estan tambien en `apps/admin-app/public/island/miniaturas`, porque el panel las muestra en "Mi negocio". Si se cambia una, hay que copiarla en las dos carpetas.
- La app instalada guarda los modelos y las miniaturas la primera vez que se usan, para que la isla cargue sin conexion.
- Se midio con una pagina de prueba en tres telefonos Android (gama alta, media y uno economico de 4 GB): la isla de nivel 150 con 112 piezas se movio a 60 cuadros por segundo o mas en los tres. Falta medir un iPhone.

En /profile esta el selector de tema (Automatico, Claro u Oscuro). Ver "Tema claro y oscuro".

## Frontend admin

Rutas funcionales iniciales:

- /login
- /dashboard ("Gestionar canjes" muestra cuantos hay por atender, igual que Apelaciones)
- /business ("Mi negocio": portada, foto de perfil, descripcion, direccion, telefono, enlaces y la pieza de regalo; el administrador general elige el negocio)
- /qr (generar QR de una compra y listado de codigos; la columna "Usuario" muestra el nombre de quien lo canjeo y la vista del QR ya no enseña el token)
- /points
- /rewards (de 20 en 20 con "Ver más"; el total del encabezado y el aviso de agotadas cuentan todas, no solo las cargadas. "Editar" corrige nombre, descripcion y puntos; "Editar cantidad", las existencias; activar, desactivar y editar cambian la tarjeta sin recargar la lista. El administrador general elige el negocio por nombre al crear una y puede filtrar la lista con "Ver recompensas de": todos los negocios o uno, incluidos los suspendidos y dados de baja, marcados así; el total y el aviso de agotadas siguen el filtro)
- /redemptions (cada tarjeta muestra el numero de canje, el mismo que ve el cliente)
- /clients (clientes del negocio; uno que elimino su cuenta aparece como "Cuenta eliminada", sin correo)
- /users (todas las cuentas: buscar, corregir el correo de un cliente, restablecer su contraseña, desactivar y reactivar; solo administrador general)
- /businesses (alta de negocios; suspender, reactivar y dar de baja; solo administrador general)
- /administrators
- /appeals (apelaciones de cuentas desactivadas y negocios suspendidos; solo administrador general)
- /statistics
- /notifications (avisos del negocio: recompensas canjeadas; la campana esta en el encabezado del dashboard)
- /terms y /privacy (los mismos documentos legales de la app del cliente; publicas, enlazadas desde /login y desde /account)

Incluye proteccion de rutas por sesion y rol administrativo, mas consulta del historial de puntos del negocio.

Las pantallas con sesion se descargan al abrirlas, como en la app del cliente (`apps/admin-app/src/App.tsx`): el archivo inicial solo lleva /login, /terms, /privacy y lo comun. Mientras llega una pantalla se ve "Cargando...". El service worker guarda todas al instalar, asi que el panel sigue abriendo sin conexion.

En /points ("Movimientos de puntos") el negocio ve sus movimientos y el administrador general elige entre "Toda la plataforma" y un negocio. Cada movimiento muestra el nombre del cliente, el tipo en español (puntos ganados, canje, devolucion, ajuste, bono de nivel), su motivo si lo tiene, los puntos y la fecha. En el telefono se ve como una lista de tarjetas y en pantallas anchas como tabla.

En /business, la seccion "Pieza de regalo" tiene dos estados. Mientras el negocio no elige, muestra las mascotas que siguen libres, con su imagen, y un aviso de que la pieza se escoge una sola vez; al guardar, un dialogo repite que la eleccion es definitiva y dice cuantos clientes que ya compraron la reciben en ese momento (el boton para confirmar es "Sí, es definitiva"). Cuando ya eligio, solo muestra la mascota, cuantos clientes la recibieron y el texto "La pieza de regalo es definitiva: ya no se puede cambiar."; no hay lista ni boton. Con el negocio suspendido no se puede elegir. Las reglas estan en "Piezas de regalo de los negocios".

El modulo QR de admin genera y visualiza imagen QR real (SVG) para cada codigo.

En /qr el administrador de negocio arma la compra del cliente: cada toque en un producto suma una unidad, el resumen permite ajustar cantidades con + y − y un solo boton genera **un QR por toda la compra** (POST /api/sales). Al generarlo la pantalla se desplaza al codigo, que se puede cancelar mientras siga vigente. Si la compra pasa del tope de 500 puntos, el panel lo avisa y no deja generar el QR. Ya no existe la pantalla /sales: todo se hace desde /qr.

En /businesses cada negocio muestra su situacion (Activo, Suspendido o Dado de baja). "Suspender" abre un dialogo con el impacto (canjes que se cancelan y puntos que se devuelven, QR que se cancelan, administradores que pierden el acceso) y "Reactivar" lo revierte. "Dar de baja" pide **doble confirmacion**: primero muestra el impacto, las cuentas que se van a borrar y lo que se conserva, con un motivo opcional; despues hay que escribir el nombre del negocio para activar el boton final. Los negocios dados de baja quedan en una seccion plegada al final, con su fecha y motivo, y ya no aparecen en los selectores para crear administradores o editar el perfil.

En /appeals el administrador general ve las apelaciones pendientes (quien apela, si es por su cuenta o por su negocio, y su mensaje) con "Aceptar" y "Rechazar"; cada uno abre un dialogo que explica lo que va a pasar y deja escribir una respuesta opcional, que le llega por correo a quien apelo. Debajo quedan las resueltas, con quien las resolvio y la respuesta. El dashboard del administrador general muestra junto a "Apelaciones" cuantas hay pendientes. Un administrador de negocio que abra /appeals vuelve al dashboard. Si su negocio esta suspendido, el /login del panel le muestra la misma tarjeta para apelar que la app del cliente, con el nombre del negocio.

En /users ("Usuarios", en el menu del administrador general) estan todas las cuentas, menos las que su dueño elimino, en orden alfabetico y de 20 en 20 ("Ver más" trae las siguientes). Hay un buscador por nombre o correo y filtros por tipo de cuenta (clientes, administradores de negocio, administradores generales) y por estado (activas o desactivadas). Cada tarjeta muestra el correo, el tipo de cuenta (con el negocio, si es administrador de negocio), si un cliente no ha verificado su correo y la fecha de registro. Acciones:

- **Clientes:** "Corregir correo" (el nuevo queda sin verificar y se cierran sus sesiones; no se le envia nada) y "Restablecer contraseña" (con la lista de requisitos; tambien cierra sus sesiones).
- **Administradores:** su correo y su contraseña (y, si es administrador general, su verificacion en dos pasos) se cambian en /administrators; la tarjeta lo dice y enlaza ahi.
- **Todas menos la propia:** "Desactivar" o "Reactivar", con un dialogo que explica lo que pasa (al reactivar, una apelacion pendiente queda aceptada). En la tarjeta propia solo hay un enlace a /account.
- Un administrador de negocio que abra /users vuelve al dashboard; sus clientes estan en /clients.

Ya no existen las pantallas vacias /history, /levels e /island-elements del panel: el historial se ve en /points y /redemptions, y los niveles y las piezas de la isla vienen del codigo.

Verificacion en dos pasos, solo del administrador general (ver la seccion del mismo nombre en el backend). Un administrador de negocio entra con el correo y la contraseña y no ve nada de esto, tampoco en Mi cuenta:

- **Configurarla:** la primera vez que un administrador general entra, despues de aceptar los terminos, el panel muestra "Verificación en dos pasos" en lugar de cualquier otra pantalla: el codigo QR para agregar la cuenta en la app de autenticacion, la clave en grupos de 4 para escribirla a mano, el enlace "¿Estás en el teléfono? Agrégala directo en la app" y el campo para el primer codigo, con "Activar" y "Cerrar sesión". Al activarla aparecen los 8 codigos de respaldo, con "Copiar códigos" (solo por https o en localhost) y "Ya los guardé"; despues de eso ya no se vuelven a mostrar.
- **Entrar:** tras el correo y la contraseña, /login pide el codigo de 6 digitos (solo acepta digitos). "Usar un código de respaldo" cambia el campo y explica que, sin telefono ni codigos, hay que pedirle a otro administrador general que quite la verificacion o quitarla desde el servidor con `dos-factores:quitar`. "Volver" regresa al correo y la contraseña; si pasan los 10 minutos tambien regresa, con el aviso.
- **Mi cuenta:** /account tiene la seccion "Verificación en dos pasos" con la fecha en que se activo, cuantos codigos de respaldo le quedan y dos botones:
  - "Cambiar de teléfono": pide la contraseña actual y el codigo de la app (o, con "¿Perdiste el teléfono? Usa un código de respaldo", uno de respaldo); despues muestra el QR y la clave nuevos y pide el primer codigo del telefono nuevo. Avisa que hasta confirmarlo se sigue entrando con el telefono de siempre y que la clave nueva vence en 15 minutos. Al confirmar muestra los 8 codigos de respaldo nuevos y avisa que se cerraron las demas sesiones.
  - "Códigos de respaldo nuevos": pide lo mismo y muestra los 8 codigos nuevos, con "Copiar códigos" y "Ya los guardé".
  - "Cancelar" vuelve a la seccion sin cambiar nada. Esta en `apps/admin-app/src/components/TwoFactorAccount.tsx`; el QR, la lista de codigos y el boton de copiar son los mismos de la primera configuracion.
- **Quitarla:** en /administrators cada administrador general dice si la tiene activa o sin configurar (en los de negocio no aparece), y los otros administradores generales tienen "Quitar verificación en dos pasos", con una confirmacion que explica cuando hacerlo.
- La sesion guardada lleva `dosFactoresPendiente` mientras falte configurarla; asi el panel no consulta los avisos del negocio con una sesion que aun no sirve. Las pantallas estan en `apps/admin-app/src/components/TwoFactorSetup.tsx` y `apps/admin-app/src/pages/LoginPage.tsx`.

Los dialogos usan `packages/shared/src/Dialog.tsx`, un dialogo modal accesible comun a las dos apps (elemento `<dialog>`: el foco entra al abrir y regresa al cerrar, Esc lo cierra y respeta el movimiento reducido).

**Esqueletos de carga (las dos apps).** Mientras llega una lista o un perfil se ven bloques con la forma del contenido que laten suavemente, en lugar de "Cargando...". Las piezas estan en `packages/shared/src/ui.tsx`: `Skeleton` (un bloque), `SkeletonGroup` (lo anuncia como "Cargando..." a los lectores de pantalla y lo muestra pasados 200 ms, para que no parpadee si la respuesta llega enseguida), `SkeletonCard` y `SkeletonList` (tarjetas de lista con imagen, icono o circulo, lineas, etiqueta y botones); la portada del perfil de un negocio tiene `BusinessCoverSkeleton` en `packages/shared/src/business-profile.tsx`. Usan el velo del tema (`--pb-veil-10`), asi que se ven bien en claro y oscuro, y con movimiento reducido quedan quietos (estilos `.pb-skeleton` y `.pb-skeleton-group` en `theme.css`). Estan en:
- App del cliente: inicio (actividad reciente), negocios, recompensas, detalle de una recompensa, mis canjes, perfil del negocio (portada y sus recompensas), pase de batalla (encabezado y niveles), mis puntos (tarjeta de saldo y nivel, e historial), historial y notificaciones.
- Panel: negocios, administradores, clientes, productos, codigos QR (filas en la tabla, tambien al cambiar de vista), ajustes de puntos (filas en la tabla), recompensas, canjes, usuarios, apelaciones, notificaciones, movimientos de puntos (tarjetas en el telefono y filas en la tabla), "Mi negocio" y su pieza de regalo.
- Mientras carga no se muestra el aviso de lista vacia ("Sin negocios", "Aún no tienes movimientos"...) ni el conteo del titulo: aparecen cuando llega la respuesta.
- Se quedan con texto las cargas cortas o de otro tipo: el cambio de pantalla, la isla 3D, la verificacion de correo, la configuracion de la verificacion en dos pasos, los calculos de suspender o dar de baja un negocio y la aceptacion de terminos.

Si la API rechaza la sesion guardada (401: vencio, se cerro, o el negocio fue suspendido o dado de baja), el panel la borra y vuelve a /login mostrando el motivo. En /administrators el administrador general tiene "Cambiar correo" en cada cuenta que no es la suya (el cambio cierra las sesiones de esa cuenta); en /account el administrador de negocio ve que su correo lo cambia el administrador general, y el administrador general tiene el formulario "Cambiar correo" para el suyo (correo nuevo y contraseña actual; al guardarlo se cierran sus otras sesiones). El panel solo acepta cuentas de administrador: una cuenta de cliente ve "Esta cuenta es de cliente. Inicia sesión en la app de Pase de Batalla.". "Salir" invalida la sesion tambien en el servidor. La logica de sesion rechazada, cierre de sesion y aviso en el acceso es comun a las dos apps y vive en `packages/shared/src/access.ts`.

El modulo de recompensas/canjes permite crear recompensas y actualizar estado de canjes por negocio. En /redemptions un canje pendiente solo ofrece "Confirmar" y "Cancelar"; "Entregado" aparece hasta que esta confirmado. "Cancelar" abre un dialogo con el cliente, la recompensa, los puntos que se le devuelven y un motivo opcional que el cliente vera.

El timbre, la campana, el aviso emergente y la consulta periodica de notificaciones viven en `packages/shared/src/notifications.tsx` y los usan las dos apps; cada una guarda aparte su preferencia de sonido.

## Terminos y Condiciones y Aviso de Privacidad

Los dos documentos estan en `packages/shared/src/legal.tsx` y los muestran las dos apps con el mismo texto:

- **Terminos y Condiciones** (16 secciones): que es la plataforma y quien la opera, la cuenta, como se ganan los puntos y que no son dinero, niveles e isla, recompensas y canjes, negocios participantes, uso correcto, reglas para los negocios que usan el panel (incluido el uso de los datos de sus clientes), disponibilidad, responsabilidad, cierre de cuenta, cambios y ley aplicable.
- **Aviso de Privacidad** (10 secciones): sigue el articulo 15 de la Ley Federal de Proteccion de Datos Personales en Posesion de los Particulares vigente (DOF 20-03-2025): responsable y domicilio, datos que se usan, finalidades, con quien se comparten, derechos ARCO y como limitar el uso (por correo, con los plazos de la ley), conservacion, seguridad, cookies y almacenamiento, menores y cambios al aviso. La autoridad ante la que se puede reclamar es la Secretaria Anticorrupcion y Buen Gobierno.

Donde se ven:

- App del cliente: en /register hay una casilla obligatoria, "Acepto los Terminos y Condiciones y el Aviso de Privacidad"; cada nombre abre su documento en un dialogo (asi no se pierde lo escrito en el formulario) y debajo va el **aviso de privacidad simplificado** que pide la ley al recabar datos por un medio electronico. En /profile hay dos entradas del menu que llevan a /terms y /privacy.
- Panel: enlaces al pie de /login y en la seccion "Legal" de /account.

Para cambiar los datos del responsable o el correo de contacto, edita el objeto `LEGAL` al inicio de `legal.tsx`. Hoy el responsable es el equipo del proyecto y el contacto es el correo del proyecto.

La version vigente es la del 2026-12-03: agrega que una cuenta o un negocio suspendido puede apelar y como (Terminos), y que se guardan el mensaje de la apelacion y su respuesta, para que y hasta cuando (Aviso de Privacidad). La anterior (2026-12-02) ya explicaba la verificacion del correo, que la cuenta se elimina desde Perfil y que se borra y que se conserva al hacerlo, y que las tipografias van dentro de la app (ya no se piden a Google). La de las apelaciones se escribio el mismo 2026-12-02; lleva la fecha del dia siguiente porque la version es una fecha y la de ese dia ya estaba aceptada por varias cuentas.

### Aceptacion de cada cuenta

Queda guardado que version acepto cada cuenta y cuando, en la tabla `aceptaciones_legales` (una fila por cuenta y version; al borrar la cuenta se borran sus filas):

- **Al registrarse:** el servidor exige `acepta_terminos` y `terminos_version`; sin la casilla responde 422 ("Para crear tu cuenta debes aceptar los Términos y Condiciones y el Aviso de Privacidad.") y no crea la cuenta.
- **Cuentas que no tienen registro de la version vigente** (las que ya existian, las del panel, que no pasan por un registro, o todas cuando los documentos cambian): al entrar ven la pantalla "Terminos y privacidad" en lugar de la app, con la misma casilla, "Aceptar y continuar" y "Cerrar sesion". Hasta aceptar no pueden usar la app ni el panel. Aplica a clientes, administradores de negocio y administrador general.
- La **version** es la fecha de la ultima actualizacion de los documentos (`VERSION` en `legal.tsx`, formato AAAA-MM-DD) y la manda la app: se guarda la version que la persona vio. **Al cambiar cualquier texto legal hay que cambiar `VERSION`**; con eso las apps vuelven a pedir la aceptacion a todas las cuentas y se agrega una fila nueva sin borrar la anterior.
- Las respuestas de registro, inicio de sesion, GET /api/auth/me y POST /api/auth/terms traen `terminos_aceptados` (las versiones que la cuenta acepto). Cada app guarda en su sesion local la version aceptada para no preguntar en cada pantalla; si no la tiene, primero consulta al servidor (por ejemplo, si se acepto desde otro dispositivo).
- No hay pantalla para consultar las aceptaciones: la constancia esta en la tabla.

Son textos redactados para el proyecto a partir de como funciona la plataforma; conviene que los revise un abogado antes del lanzamiento, y entonces confirmar el domicilio, el proveedor de alojamiento y si los puntos tendran vencimiento.

## Tema claro y oscuro

Las dos apps tienen tema oscuro (el original, y el que se ve mientras no se elija otro) y tema claro. El selector esta en /profile (app del cliente) y en /account (panel), con tres opciones: Automatico (sigue al dispositivo), Claro y Oscuro. La preferencia se guarda en el navegador (`localStorage`, clave `pb_theme`), no en la cuenta: cada dispositivo recuerda la suya.

Al crear la cuenta (/register de la app del cliente) tambien se elige, arriba del formulario: "Tema de la app" con Oscuro y Claro, con el mismo aspecto que los campos. Se aplica al momento, asi la pantalla muestra como se vera la app, y avisa que se puede cambiar despues en el perfil. Es la misma preferencia del navegador; si estaba en Automatico, ninguna de las dos aparece marcada. Es `ThemeChoice`, en `packages/shared/src/ThemeSelector.tsx`.

Como funciona:

- `packages/shared/src/theme.ts` lee la preferencia y escribe `data-theme="light"` o `data-theme="dark"` en `<html>`. Cada `index.html` repite esa lectura en un script corto para que la pantalla no parpadee al abrir la app.
- `packages/shared/src/theme.css` define los colores de cada tema como variables `--pb-*` (seccion "Temas") y los expone como clases de Tailwind. Para ajustar el tema claro basta cambiar los valores del bloque `[data-theme='light']`.
- `packages/shared/src/ThemeSelector.tsx` es el selector, comun a las dos apps, y la eleccion corta del registro (`ThemeChoice`).
- La pantalla de la isla (/island) sigue el tema elegido, como las demas. Solo la escena 3D (el cielo, la rejilla y las casillas marcadas) se ve igual en los dos temas: su contenedor lleva `data-theme="dark"`. Tambien lo llevan los botones que van encima de una foto de portada.

Reglas para que una pantalla nueva se lea en los dos temas:

- Texto: `text-ink` y `text-ink-80` ... `text-ink-30` (cada vez mas tenue). No usar `text-white` ni `text-white/40`; `text-white` solo sobre un relleno de color (un boton, la insignia roja de la campana).
- Fondos y bordes sutiles: `bg-ink/5` o `border-ink/10` en clases, y `var(--pb-veil-6)` en estilos en linea.
- Superficies: las clases `pb-card` y `pb-soft`, o `var(--pb-card-1)` y `var(--pb-card-2)`. El fondo de la pantalla es `var(--pb-bg)`.
- Colores: `text-gold-ink`, `text-green-ink`, `text-red-ink`... para texto, y `var(--pb-gold)`, `var(--pb-green)`... para rellenos. Los estados (Pendiente, Activo...) usan `tone()` y `statusTone()`.
- Un color suelto que no esta en la paleta: `dual(oscuro, claro)` de `packages/shared/src/colors.ts`. Ahi tambien estan `alpha()` (transparencia), `shade()` (sombras), `glow()` (brillos) y `readable()` (un color vivo usado como texto).
- No concatenar la transparencia a un color (`${color}20`) si ese color puede ser una variable del tema: usar `alpha(color, 12.55)`.

## Seguridad

Protecciones que no son de una pantalla en particular. Las pruebas estan en `backend/tests/Feature/Security/HardeningTest.php`.

### En el servidor (API)

- Cabeceras en todas las respuestas (`App\Http\Middleware\SecurityHeaders`): `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy` sin camara, microfono ni ubicacion y, en las rutas `/api/*`, una `Content-Security-Policy` que no deja cargar nada (la API solo entrega JSON e imagenes). Por https agrega `Strict-Transport-Security` (un año). Tambien quita `X-Powered-By`, que anunciaba la version de PHP.
- CORS (`backend/config/cors.php`): en el entorno local se acepta cualquier origen, para probar desde otro puerto o desde un celular de la red. Fuera de local solo entran `FRONTEND_USER_URL`, `FRONTEND_ADMIN_URL` y lo que se agregue en `CORS_ALLOWED_ORIGINS` (separado por comas).
- Hosts de confianza (`bootstrap/app.php`): fuera de local el servidor solo arma direcciones con el host de `APP_URL` o los de `TRUSTED_HOSTS` (separados por comas). Con otro encabezado Host responde 400 en cuanto intenta usarlo.
- Proxies de confianza (`backend/config/trustedproxy.php`): `TRUSTED_PROXIES` con las IP o rangos del proxy inverso, balanceador o CDN que este delante de la API, o `*`. Sin esto, detras de un proxy todos los visitantes parecen tener la IP del proxy (los limites por IP se vuelven uno solo para todos) y el servidor cree que la peticion llego por http (las direcciones de las fotos saldrian con http y el navegador las bloquearia). Vacio = no hay proxy.
- El enlace del correo de recuperacion se arma con `FRONTEND_USER_URL`, no con el host de la peticion.
- Ningun `env()` fuera de `backend/config`: con `php artisan config:cache`, un `env()` en otro archivo devuelve su valor por defecto.
- La raiz del servidor (`/`) ya no muestra la pagina de bienvenida de Laravel: responde 404. `/up` sigue siendo la revision de salud.
- Limites de intentos: ver "Rate limit aplicado".
- Apelacion de suspensiones (ver "Apelaciones"): quien queda fuera tiene una via para pedir que se revise sin que haga falta darle una sesion. La ruta pide el correo y la contrasena de la cuenta, comparte el limite de intentos del inicio de sesion y solo dice si la cuenta esta suspendida a quien acerto la contrasena.
- Captcha propio en el registro y en "Olvide mi contraseña" (ver "Captcha"). En el inicio de sesion y la apelacion se pide despues de 3 contraseñas equivocadas en una hora, contadas por correo y por IP, exista o no la cuenta (`App\Support\LoginCaptcha`): desde ahi el captcha se revisa antes que la contraseña, asi un programa no puede seguir probando sin pagar el calculo de cada reto. Las apps lo resuelven solas y repiten el envio (`sendWithCaptchaIfAsked` en `@shared/captcha`). Entrar con la contraseña correcta borra los fallos de ese correo. Pruebas: `LoginCaptchaTest`.
- Contraseñas filtradas: `Password::defaults()` rechaza las contraseñas nuevas que aparecen en filtraciones conocidas (Have I Been Pwned, con el mensaje "Esta contraseña apareció en una filtración de datos de otro sitio. Elige una distinta."). Solo viajan los primeros 5 caracteres de la huella SHA-1, nunca la contraseña. Si el servicio no responde en 5 segundos la contraseña se acepta. Se apaga con `PASSWORD_CHECK_LEAKS=false` (las pruebas la apagan en `phpunit.xml`). Pruebas: `LeakedPasswordTest`.
- Avisos de seguridad por correo (`App\Services\SecurityNoticeService`): inicio de sesion desde un dispositivo nuevo (con navegador, sistema, IP y hora), cambio de contraseña (desde el perfil, con "Olvide mi contraseña" o por un administrador) y cambio de correo, que se avisa a la direccion anterior con la nueva enmascarada. Un dispositivo es el navegador y el sistema: `dispositivos_sesion` guarda solo la huella SHA-256 del User-Agent sin numeros de version (una actualizacion del navegador no cuenta como dispositivo nuevo), sin IP. El primer dispositivo de cada cuenta (el del registro, o el primero con el que entra despues de esta migracion) no genera aviso. Si el correo no sale se registra el error y la accion sigue. Al eliminar la cuenta se borran sus dispositivos. Necesita el correo real configurado (ver "Correo real"). Pruebas: `SecurityNoticeTest`.
- Verificacion en dos pasos obligatoria para el administrador general (ver "Verificacion en dos pasos"): su contraseña robada no basta para entrar. La de un administrador de negocio si basta, y solo da acceso a su negocio; se decidio asi el 2026-12-02 porque pedir el codigo en cada inicio de sesion resultaba tedioso.
- Las fotos que se suben (perfil, portada y foto de perfil del negocio, articulos de las recompensas) se vuelven a codificar con GD (`App\Support\ImageReencoder`): lo que se guarda es una imagen nueva hecha solo con los pixeles, sin EXIF, comentarios ni nada pegado al final (por ejemplo, un programa escondido detras de una foto valida). El formato se decide por el contenido y no por el nombre; las transparencias de PNG y WebP se conservan. Una foto que GD no puede leer, o de mas de 4096 pixeles por lado, responde 422 "No se pudo leer la imagen. Prueba con otra foto JPG, PNG o WebP.". Si el limite de memoria de PHP es menor a 256 MB, se sube a 256 MB mientras se recodifica. La orientacion EXIF no se aplica en el servidor (necesitaria la extension `exif`): las apps ya giran la foto al recodificarla antes de subirla. Requiere la extension `gd` de PHP (`ext-gd` en `composer.json`).
- `/.well-known/security.txt` (RFC 9116) en la API y en las dos apps, con el correo del proyecto para reportar fallas de seguridad. Son tres copias iguales: `backend/public/.well-known/`, `apps/user-app/public/.well-known/` y `apps/admin-app/public/.well-known/`. Su campo `Expires` es el 2027-12-01: antes de esa fecha hay que poner otra en las tres. El service worker de las apps no responde por `/.well-known/` (`navigateFallbackDenylist`), asi que el archivo llega del servidor.

### En las apps

- Politica de seguridad de contenido (CSP): al compilar (`npm run build`), `packages/shared/vite/politica-de-contenido.mts` agrega a `index.html` una etiqueta `<meta http-equiv="Content-Security-Policy">`. La pagina solo puede cargar programas, estilos y tipografias de su propio origen, imagenes propias y de la API, y conectarse a la API (`VITE_API_URL`). El unico programa escrito dentro de `index.html` (el que pone el tema antes de pintar) se autoriza por su huella sha256, que se recalcula en cada compilacion (con los saltos de linea como LF, igual que el navegador: en Windows git deja `index.html` con CRLF y sin esa conversion el programa del tema quedaba bloqueado). La app del cliente permite ademas `blob:` en las conexiones: three.js lee asi las texturas que vienen dentro de cada modelo de la isla. En desarrollo (`npm run dev`) no hay CSP, porque el servidor de Vite inserta programas propios que la politica bloquearia: **hay que probar la app compilada** (`npm run build` y `npm run preview`) antes de publicar cualquier cambio que cargue algo de un servidor nuevo.
- Tipografias en el proyecto (`packages/shared/src/fonts`): Nunito, Rajdhani y JetBrains Mono ya no se piden a Google Fonts. Las apps no llaman a ningun servidor que no sea el suyo y la API, funcionan sin conexion con sus tipografias y la IP de quien las usa no sale hacia un tercero. Licencia SIL Open Font License 1.1 (archivos `OFL-*.txt` de esa carpeta).
- Manifest de la PWA con iconos (192, 512 y "maskable" de 512), `id`, `scope`, descripcion e idioma, mas el icono para iPhone (`apple-touch-icon.png`). Sin iconos el navegador no ofrecia instalar la app. El dibujo es el emblema que ya muestran las apps (la isla de la bienvenida y la tienda del acceso al panel); se generan con `design/iconos/generar_iconos.mjs` y se pueden reemplazar por un logotipo propio conservando nombres y tamaños.
- Las fotos se recodifican en el navegador antes de subirlas (`packages/shared/src/image.ts`): eso tambien les quita los datos EXIF (por ejemplo, la ubicacion donde se tomo). El servidor valida tipo, peso y medidas, y las vuelve a codificar (ver "En el servidor").

### Cabeceras del alojamiento

Una etiqueta `<meta>` no puede declarar todo. El servidor que entregue los archivos compilados de cada app debe mandar ademas:

```
Strict-Transport-Security: max-age=31536000
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: camera=(self), microphone=(), geolocation=()
Content-Security-Policy: frame-ancestors 'none'
```

`camera=(self)` es por el lector de QR de la app del cliente; el panel puede llevar `camera=()`. Si el alojamiento reescribe o comprime el HTML (algunos CDN lo hacen), hay que desactivarlo para `index.html`: cambiaria la huella del programa del tema y el navegador lo bloquearia.

### Antes de publicar

- `APP_ENV=production`, `APP_DEBUG=false` y `LOG_LEVEL=warning` en `backend/.env`. Con `APP_DEBUG=true` un error muestra codigo, rutas y variables a cualquiera.
- `APP_URL` con la direccion real de la API en https (de ahi sale el host de confianza), `FRONTEND_USER_URL` y `FRONTEND_ADMIN_URL` con las de las apps, y `TRUSTED_PROXIES` si hay un proxy delante.
- Todo por https: sin el no funcionan la camara del lector de QR ni la instalacion de la PWA.
- Un usuario de MySQL solo para la aplicacion, con contraseña y permisos solo sobre su base (no `root`).
- `expose_php = Off` en el `php.ini` del servidor, y la extension `gd` activa (sin ella no se pueden subir fotos; `composer install` avisa si falta).
- No cambiar `APP_KEY` una vez publicado: con ella se cifran las claves de la verificacion en dos pasos y se firman los captchas. Si se cambia, cada administrador general necesita `php artisan dos-factores:quitar su@correo` para volver a entrar.
- En los tres `security.txt`, agregar `Canonical:` con la direccion real de cada uno y revisar `Expires`.
- Compilar las apps con el `VITE_API_URL` real.
- `php artisan config:cache` despues de cada cambio al `.env`.

### Dependencias

```
cd backend
php ../tools/composer/composer.phar audit

cd ../apps/user-app
npm audit --omit=dev
```

(y lo mismo en `apps/admin-app`). Al 2026-12-02 las dos revisiones salen sin avisos. `npm audit` sin `--omit=dev` lista 4 avisos moderados en `glob` y `minimatch`, que llegan por `vite-plugin-pwa`: son herramientas que solo corren al compilar, no viajan al navegador, y su "arreglo" automatico bajaria `vite-plugin-pwa` a una version anterior.

### Pendiente

- El token de sesion se guarda en `localStorage`: la CSP reduce el riesgo, pero un programa colado en la pagina podria leerlo. La alternativa (cookie `HttpOnly`) pide que las apps y la API compartan dominio.
- Respaldos de la base con prueba de restauracion.
- No se ha hecho una prueba de intrusion.

## Configuracion y ejecucion

### Requisitos en Windows

- Node.js 24+
- PHP 8.4+ con la extension `gd` activa (en el `php.ini`, quitar el `;` de la linea `extension=gd`; `php -m` debe listar `gd`)
- MySQL 8+

### Variables de entorno

Backend: copiar backend/.env.example a backend/.env y configurar DB_* para MySQL.

Direcciones de las dos apps (ya vienen en `.env.example` con los valores de desarrollo):

- FRONTEND_USER_URL=http://localhost:5173 (con ella se arma el enlace del correo de recuperacion)
- FRONTEND_ADMIN_URL=http://localhost:5174

Fuera del entorno local, la API solo acepta llamadas del navegador desde esas dos direcciones. Las demas variables de seguridad (`CORS_ALLOWED_ORIGINS`, `TRUSTED_PROXIES`, `TRUSTED_HOSTS`) solo hacen falta al publicar: ver "Seguridad".

`APP_NAME="Pase de Batalla"`: es el nombre que aparece en el encabezado y el pie de los correos.

### Correo real

La plataforma envia tres correos: el codigo para verificar el correo de una cuenta nueva, el enlace para recuperar la contraseña y la respuesta a una apelacion (cuando el administrador general la acepta o la rechaza).

Con `MAIL_MAILER=log` (el valor de `.env.example`) **no se envia ningun correo**: "Olvide mi contraseña" responde que lo envio, pero el correo solo se escribe en `backend/storage/logs/laravel.log`. Ahi mismo queda el codigo de verificacion, que es de donde se toma para probar en desarrollo. Para que llegue a la bandeja de entrada hay que darle al backend un servidor de correo en `backend/.env`. Sirve cualquier SMTP; con una cuenta de Gmail:

1. En la cuenta de Google que va a enviar los correos, activar la verificacion en dos pasos y crear una "contraseña de aplicación" (https://myaccount.google.com/apppasswords). Google da 16 letras: esa es la contraseña del SMTP, no la de la cuenta.
2. En `backend/.env`:

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=tu-cuenta@gmail.com
MAIL_PASSWORD="las16letrassinespacios"
MAIL_FROM_ADDRESS="tu-cuenta@gmail.com"
```

3. Comprobarlo: `php artisan correo:probar tu@correo.com` (desde `backend`). Envia un correo de prueba y, si falla, muestra el motivo que da el servidor (por ejemplo, usuario o contraseña no aceptados).

Google muestra la contraseña de aplicación en cuatro grupos separados por espacios: en el `.env` va sin espacios y entre comillas. Con espacios y sin comillas el `.env` queda invalido ("Failed to parse dotenv file") y el backend entero deja de responder.

`MAIL_FROM_ADDRESS` debe ser la misma cuenta de Gmail (Gmail no deja enviar a nombre de otra direccion). `MAIL_SCHEME` se queda en `null`: el cifrado se negocia solo. `MAIL_TIMEOUT` (15 por defecto) son los segundos que se espera al servidor de correo. El `.env` no se sube al repositorio: la contraseña de aplicación no debe escribirse en ningun archivo que si se suba.

Si el servidor de correo falla al pedir el enlace (sin conexion, credenciales mal puestas), `POST /api/auth/forgot-password` responde 503 "No pudimos enviar el correo en este momento. Inténtalo de nuevo en unos minutos.", deja el motivo en el log y permite volver a pedirlo de inmediato. Con el codigo de verificacion pasa lo mismo en POST /api/auth/email/code; en el registro, en cambio, un fallo del correo no impide crear la cuenta (la respuesta trae `verificacion.codigo_enviado: false` y la app ofrece "Enviar código").

Al resolver una apelacion, un fallo del correo tampoco detiene nada: la decision se guarda, la respuesta de la API trae `correo_enviado: false` y el panel avisa que el correo no salio.

Con el correo real conectado, **registrar una cuenta con un correo inventado si envia un correo** (y regresa un rebote a la cuenta que envia); lo mismo al aceptar o rechazar la apelacion de una cuenta de prueba. Para probar sin enviar nada, arrancar el backend con `MAIL_MAILER=log`.

El enlace del correo apunta a `FRONTEND_USER_URL`. Mientras sea `localhost`, el enlace solo abre en la misma computadora donde corre el proyecto; desde el telefono no funciona hasta desplegarlo.

Los tokens de sesion vencen a los 30 dias (`SANCTUM_EXPIRATION`, en minutos). Los vencidos se borran con la tarea programada `sanctum:prune-expired`, que corre si esta activo `php artisan schedule:work` (o un cron con `schedule:run`).

Frontends: copiar en cada app:

- apps/user-app/.env.example -> apps/user-app/.env
- apps/admin-app/.env.example -> apps/admin-app/.env

Valor esperado:

- VITE_API_URL=http://localhost:8000/api

`VITE_API_URL` se lee al compilar (`npm run build`): ademas de decirle a la app donde esta la API, es el unico servidor externo al que la politica de seguridad de contenido la deja conectarse (ver "Seguridad"). Al publicar hay que compilar con la direccion real de la API.

### Instalar dependencias

Backend:

```
cd backend
php artisan key:generate
php artisan migrate --seed
```

Frontends:

```
cd apps/user-app
npm install

cd ../admin-app
npm install
```

### Ejecutar en desarrollo

Backend API:

```
cd backend
php artisan serve
```

User app:

```
cd apps/user-app
npm run dev
```

Admin app:

```
cd apps/admin-app
npm run dev
```

## Presentacion desde la laptop

Para mostrar la plataforma funcionando sin publicarla: la otra persona usa la app del cliente desde **su propio celular** (registro, escanear el QR con la camara, puntos, canjes) y el panel se usa en la laptop o tambien en un celular. Todo corre en la laptop con la **base de demo** (`backend/storage/app/demo/demo.sqlite`); un tunel de Cloudflare por cada app da direcciones `https://...trycloudflare.com` que llegan a la laptop. Con https el celular puede usar la camara.

Requisitos (una sola vez): `winget install --id Cloudflare.cloudflared` (gratis, no pide cuenta). Para arrancar, desde la raiz del proyecto y con los servidores de desarrollo cerrados (usa los puertos 8000, 4173 y 5174):

```
powershell -ExecutionPolicy Bypass -File scripts\presentacion.ps1
```

`scripts/presentacion.ps1`:

- Compila la app del cliente y el panel (con la API en `/api` de su misma direccion) en carpetas `dist-presentacion` (ignoradas por git). Con `-SinCompilar` usa la compilacion anterior.
- Sirve las dos con `vite preview`: en el `vite.config.ts` de cada app, `preview` acepta las direcciones `.trycloudflare.com` y pasa `/api` a la API de la laptop sin cambiar el Host.
- Abre un tunel para la app del cliente y otro para el panel, y arranca la API con la base de demo, `TRUSTED_PROXIES=127.0.0.1` (asi arma las direcciones de las fotos con https y el dominio del tunel) y `FRONTEND_USER_URL` con la direccion del tunel de la app (el enlace del correo de recuperacion lleva ahi).
- Abre una pagina con dos QR, el de la app del cliente y el del panel, para abrirlos en el celular. El panel tambien se usa en la laptop en `http://localhost:5174`.
- Con `-PanelSoloLaptop` el panel no tiene direccion publica (solo el tunel de la app y un QR). Con `-SinAbrirQr` no abre la pagina de los QR.
- Apaga la verificacion en dos pasos del administrador general **solo para la API que arranca** (`ADMIN_TWO_FACTOR=false`, ver "Verificacion en dos pasos"): en el panel entra con su correo y contraseña, sin app de autenticacion. Al detener el script la variable se quita y tu `.env` no cambia.
- Con Enter detiene todo. Los registros quedan en `%TEMP%\pase-de-batalla-presentacion`.

La direccion de cada tunel cambia cada vez que se arranca: el celular necesita la nueva (los QR de la pagina). Necesita internet en la laptop; el celular puede estar en cualquier red. El correo (verificacion y recuperacion) sale por el SMTP de `backend/.env`.

**Cuidado con el panel en linea:** mientras el script esta abierto, cualquiera que tenga la direccion del panel llega a su pantalla de inicio de sesion, que trae precargados el correo y la contraseña del administrador general de desarrollo (ver "Pendientes antes de lanzar"), y durante la presentacion esa cuenta entra sin el codigo de dos pasos: con solo abrir la direccion y pulsar entrar se llega a todo el panel. La direccion es larga y aleatoria y deja de existir al detener el script, pero no compartas el QR ni la direccion del panel con nadie fuera de la prueba, o usa `-PanelSoloLaptop`.

Antes de la presentacion:

- Ensayar el recorrido completo con un celular propio, con la direccion del tunel, el mismo dia y en el mismo lugar (red, señal).
- Laptop conectada a la corriente y sin suspenderse (Windows: Configuracion > Sistema > Inicio/apagado y suspension).
- En el panel, entrar con la cuenta del negocio que se va a mostrar y revisar que tenga productos activos y recompensas con existencia.
- Tener abierta la pagina de los QR y el panel en "Codigos QR".

Guion sugerido (unos 10 minutos):

1. En el celular de la otra persona: escanear el QR de la pagina, "Crear cuenta nueva", aceptar los terminos, escribir el codigo de 6 digitos que llega al correo. Ofrecer "Agregar a la pantalla de inicio" (PWA).
2. Mostrar la isla 3D, el pase de batalla (niveles e insignias) y la lista de negocios con su perfil.
3. En el panel: armar una venta en "Codigos QR" con productos del negocio y generar el QR (vence en 30 segundos).
4. En el celular: "Escanear" y apuntar al QR de la laptop. Aparecen los puntos ganados y, si sube de nivel, el aviso para reclamar el bono; la primera compra en el negocio le da su pieza de regalo en la isla.
5. En el celular: reclamar el bono en el pase y canjear una recompensa.
6. En el panel: "Gestionar canjes", confirmar el canje y despues marcarlo como entregado. En el celular llega el aviso con sonido.
7. Cerrar con el panel: movimientos de puntos, clientes del negocio y, con el administrador general, usuarios, negocios y estadisticas.

Si algo falla: si el celular no abre la direccion, volver a escanear el QR de la pagina (puede que el tunel se haya reiniciado); si la camara no abre, revisar que la direccion sea `https://` y que el navegador tenga permiso de camara, o escribir el codigo debajo del lector. Los errores de la API quedan en `api-errores.log` de la carpeta de registros.

## Pruebas

Las pruebas del backend usan MySQL/MariaDB (base `pase_de_batalla_test`, definida en `backend/phpunit.xml`). Crearla una vez:

```
CREATE DATABASE pase_de_batalla_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Las pruebas reinician esa base en cada ejecucion; no apuntarla a `pase_de_batalla`.

Backend:

```
cd backend
php artisan test
```

Sin MySQL a la mano tambien corren en SQLite en memoria: `DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test`. Antes de publicar conviene correrlas en MySQL, que es lo que usa produccion: el 2026-12-03 pasaron las 352 en MySQL 8.4.9 (modo estricto), y en una base vacia las migraciones y los dos seeders (`BattlePassTierSeeder` e `IslandElementSeeder`) suben, bajan por completo con `migrate:reset` y vuelven a subir. Dos diferencias con SQLite que hay que cuidar:

- En MySQL un indice que sirve a una llave foranea no se puede borrar mientras la llave exista: en un `down()` primero va `dropForeign` y despues `dropUnique`/`dropIndex`. Ademas, si se crea un indice compuesto que empieza con la columna de una llave foranea, MySQL descarta el indice propio de la llave y usa el compuesto, asi que al quitarlo hay que dejarle otro indice antes.
- MySQL guarda las columnas JSON con las claves reordenadas (por ejemplo `url` antes que `nombre` en `negocios.enlaces`) y compara texto sin distinguir mayusculas ni acentos ("José" y "jose" son iguales al buscar o al comprobar un correo repetido).

Cobertura actual minima:

- Registro correcto
- Login correcto
- Login incorrecto
- Acceso sin autenticacion
- Cliente intentando acceder a endpoint admin
- Admin de negocio intentando acceder a otro negocio
- Admin general accediendo correctamente
- Admin general creando administrador de negocio
- Admin negocio sin acceso a endpoints de administradores
- Puntos agregados correctamente
- Puntos globales acumulados correctamente
- Nivel calculado al cruzar los puntos que pide cada nivel (y nivel maximo al pasarse del ultimo)
- Generacion de QR por admin de negocio en su propio negocio
- Bloqueo de generacion QR para negocio ajeno
- Canje QR valido con impacto en saldo global
- Bloqueo de doble canje del mismo token
- Bloqueo de canje en QR cancelado
- Bloqueo de canje en QR expirado y marcado de estado EXPIRADO
- Aislamiento de consulta QR por negocio
- Canje de recompensa con stock y puntos suficientes
- Bloqueo de canje por puntos insuficientes
- Bloqueo de canje por stock agotado
- Reposicion de stock y puntos al cancelar canje
- Competencia por ultimo stock (solo un canje exitoso)
- Aislamiento por negocio en gestion de canjes
- Tope de 150 puntos por producto para el negocio (crear y editar), sin tope para el administrador general
- Tope de 500 puntos por venta

- Curva de los 150 niveles (valores de control, costo creciente y bonos) y carga de los 149 niveles
- Progreso del pase: nivel, insignia actual, proxima insignia y niveles por reclamar
- Reclamo de un nivel y bloqueo de doble reclamo; reclamo en cualquier orden
- Reclamar todo en un solo movimiento, sin efecto al repetirlo
- El bono sube el saldo pero no el nivel; canjear no baja el nivel
- Bloqueo de reclamo de un nivel sin puntos suficientes
- Bloqueo de endpoints battle pass para roles no cliente
- Catalogo de isla con elementos disponibles y bloqueados por nivel del pase
- Desbloqueo de elemento de isla por cliente
- Bloqueo de desbloqueo/posicionado sin requisitos
- Bloqueo de endpoints de isla para roles no cliente
- La isla crece con cada insignia (radio y numero de casillas por etapa)
- Piezas solo en casillas libres dentro de la isla, con giro en cuartos de vuelta; mover y girar en su propia casilla
- Quitar una pieza de la isla sin perderla, sin tocar las piezas de otros clientes
- El catalogo de la isla cubre los 150 niveles, se puede volver a cargar sin duplicar y conserva lo que ya se desbloqueo
- Piezas de regalo de los negocios (`tests/Feature/Island/GiftPieceTest.php`): el catalogo carga las 24 mascotas sin tocar las piezas por nivel; el negocio ve las que puede elegir y elige una; cada pieza es de un solo negocio; solo se eligen piezas de regalo y solo para el negocio propio; un cliente no entra a esa configuracion; el cliente la recibe con su primera compra, con aviso, y la puede poner en su isla; sin pieza elegida no hay regalo; al elegirla la reciben los clientes que ya habian comprado (no las cuentas eliminadas ni quien solo tuvo un ajuste); una vez elegida no se puede cambiar (ni por otra ni por la misma, ni el administrador general, ni estando suspendido) y ya no se ofrecen opciones; el catalogo del cliente muestra las que tiene y las que puede ganar, y no deja desbloquearlas a mano; un negocio suspendido no regala ni elige; uno dado de baja libera su pieza solo si nadie la recibio; el administrador general elige por cualquier negocio; el perfil del negocio le dice al cliente que pieza regala
- El registro guarda la version de los terminos aceptada y la fecha, y no crea la cuenta sin la aceptacion
- Aceptacion de los terminos por cuentas existentes y del panel; repetirla conserva la primera fecha y una version nueva agrega otra fila
- Al borrar una cuenta (por ejemplo, al dar de baja un negocio) se borran sus aceptaciones
- Cabeceras de seguridad en todas las respuestas, y HSTS solo por https
- CORS: fuera de local solo entran las dos apps; una pagina de otro sitio no recibe permiso (tampoco en la consulta OPTIONS)
- Hosts de confianza: fuera de local no se arman direcciones con un encabezado Host ajeno
- Proxies de confianza: la IP y el https que reporta un proxy solo cuentan si el proxy esta configurado
- Limite de inicio de sesion por IP entre correos distintos, y limite general de la API por cuenta
- El enlace del correo de recuperacion no sigue el host de la peticion; los enlaces de correos anteriores siguen llevando a la app
- Verificacion del correo (`tests/Feature/Auth/EmailVerificationTest.php`): el registro envia el codigo y la cuenta empieza sin verificar; la cuenta se crea aunque el correo falle; el codigo correcto verifica y no sirve dos veces; los intentos fallidos se cuentan y el codigo muere al quinto; un codigo vencido o enviado a un correo anterior se rechaza; pedir otro exige esperar y reemplaza al anterior; sin verificar se ganan puntos pero no se canjea; cambiar el correo (el cliente o el administrador general) obliga a verificar el nuevo; solo aplica a cuentas de cliente; limites de codigos e intentos
- Correo de una cuenta por PUT /api/users/{user} (`tests/Feature/Admin/UserEmailChangeTest.php`): un administrador de negocio no cambia el correo de sus clientes (403, tampoco junto con otro campo ni reenviando el mismo) y no consigue la cuenta con "olvide mi contrasena"; recibe la misma respuesta exista o no el correo; no edita cuentas que no son sus clientes; el administrador general corrige el correo de un cliente, que queda sin verificar y con las sesiones cerradas; editar otros datos no cierra sesiones; los errores del correo salen en español; el correo de un administrador y el propio no se cambian por esta ruta
- Contraseña de una cuenta por PUT /api/users/{user} (`tests/Feature/Admin/UserPasswordResetTest.php`): el administrador general restablece la de un cliente o la de un administrador y se cierran las sesiones de esa cuenta; la contraseña nueva cumple la regla del proyecto y pide confirmacion, con mensajes en español; la suya no la cambia por esta ruta (422) y si por el perfil con la actual; mandar el campo vacio no es restablecerla; un administrador de negocio recibe el mismo 403 mande lo que mande
- Estado de una cuenta por PUT /api/users/{user} y PATCH /api/users/{user}/status (`tests/Feature/Admin/UserStatusChangeTest.php`): un administrador de negocio no desactiva ni reactiva a un cliente por ninguna de las dos rutas (403, tampoco junto con el nombre ni reenviando el mismo valor), y el cliente sigue entrando; el administrador general si, y la cuenta desactivada no inicia sesion hasta que la reactiva
- Listado de cuentas (`tests/Feature/Admin/UserListTest.php`): orden alfabetico sin las eliminadas y con el nombre del negocio; busqueda por nombre o correo sin distinguir mayusculas, con `%` y `_` como texto; filtros por rol y estado (los valores desconocidos se ignoran); paginas con `per_page`; un administrador de negocio solo busca entre sus clientes; nadie desactiva su propia cuenta por ninguna de las dos rutas, pero si la de otro administrador general
- Eliminar la cuenta (`tests/Feature/Clients/AccountDeletionTest.php`): pide la contraseña y la confirmacion; borra los datos personales, la isla, los avisos y cierra todas las sesiones; nadie vuelve a entrar ni recupera la contraseña; los canjes sin entregar se cancelan con reposicion y los entregados se quedan; el historial y las estadisticas del negocio no cambian; el mismo correo puede empezar de cero; solo los clientes eliminan su cuenta y los intentos estan limitados
- Apelaciones (`tests/Feature/Auth/AppealTest.php`): el inicio de sesion rechazado dice si se puede apelar y la baja definitiva no; un cliente desactivado apela; hacen falta las credenciales, una suspension real y un mensaje valido; una sola apelacion por negocio para todos sus administradores; solo el administrador general las ve y las resuelve; aceptar reactiva la cuenta o el negocio; tras un rechazo hay que esperar 7 dias; reactivar desde el panel cierra la pendiente; una suspension nueva empieza limpia; el correo sale en español y la decision se mantiene aunque el correo falle; se borran con la cuenta o el negocio; comparten el limite de intentos del inicio de sesion
- Captcha (`tests/Feature/Auth/CaptchaTest.php`): el reto llega sin guardarse en cache del navegador; el registro y "olvide mi contraseña" no funcionan sin un reto resuelto (y sin el no sale ningun correo); un reto inventado o con la vigencia alargada se rechaza; vence a los 20 minutos; sirve una sola vez, tambien entre las dos rutas; un error en otro campo no lo gasta; limite de 30 retos por minuto. Las demas pruebas que registran cuentas o piden enlaces lo resuelven con `withCaptcha()` de `tests/TestCase.php`.
- Verificacion en dos pasos desde la propia cuenta (`tests/Feature/Auth/TwoFactorSelfServiceTest.php`): el estado y los codigos que quedan; solo con una sesion completa de administrador general (la que solo sirve para configurarla, la de un administrador de negocio y la de un cliente reciben 403); codigos de respaldo nuevos con contraseña y codigo (una contraseña equivocada no gasta el codigo de respaldo, los anteriores dejan de servir y no se cierran sesiones); un codigo de respaldo tambien sirve y se gasta; al cambiar de telefono el anterior sigue sirviendo hasta confirmar, y al confirmar se cierran las otras sesiones pero no la actual, dejan de servir la clave y los codigos anteriores y la confirmacion sirve una sola vez; cambio con un codigo de respaldo (telefono perdido); la clave nueva vence a los 15 minutos; las contraseñas equivocadas cuentan para el mismo bloqueo que el inicio de sesion; quitar la verificacion descarta un cambio pendiente
- Verificacion en dos pasos (`tests/Feature/Auth/TwoFactorTest.php` y `tests/Unit/TotpTest.php`): los codigos coinciden con los vectores de prueba del RFC 6238; un administrador de negocio entra con la contraseña y no tiene nada que configurar, aunque le hayan quedado datos de cuando era obligatoria (un desafio suyo ya no abre sesion); la migracion se la quita solo a los administradores de negocio; la primera sesion del administrador general solo sirve para configurarla; activarla entrega una sesion completa y 8 codigos de respaldo (guardados como huellas) y la clave se guarda cifrada; despues la contraseña sola no abre sesion; codigo equivocado, codigo repetido, desafio vencido, alterado o ya usado; cada codigo de respaldo sirve una vez; 10 codigos equivocados bloquean la cuenta una hora; una cuenta desactivada entre la contraseña y el codigo no entra; un administrador general se la quita a otro (no a si mismo ni a un administrador de negocio, y un administrador de negocio no puede quitarla); el comando `dos-factores:quitar` (solo con administradores generales); los clientes no cambian. Las pruebas que entran al panel por la API usan `panelToken()` de `tests/TestCase.php`, que hace los dos pasos con el administrador general y solo la contraseña con los de negocio.
- Listas de canjes y recompensas (`tests/Feature/Rewards/RedemptionListsTest.php`): los pendientes viejos siguen en "Por atender" aunque haya mas de 20 canjes nuevos; el historial no los incluye; `despues_de` y `antes_de` traen lo que sigue sin repetir; una vista desconocida responde 422; el administrador de negocio solo ve los suyos aunque mande otro `negocio_id`; "Mis canjes" y las recompensas del cliente se paginan y se filtran por negocio; una recompensa por id solo la abre el cliente si la puede canjear y el administrador de negocio si es suya; GET /api/qr/{id} dice quien lo canjeo
- Mejoras de uso de recompensas (`tests/Feature/Rewards/RewardUsabilityTest.php`): el negocio corrige nombre, descripcion y puntos de su recompensa sin tocar las existencias; nombre vacio o 0 puntos responden 422 con el mensaje en español; no edita recompensas de otro negocio; la lista del panel se pagina sin repetir y el resumen cuenta todas y las agotadas (sin las inactivas), por negocio o en total, y un cliente no lo consulta; el contador de canjes por atender cuenta solo pendientes y confirmados (los del negocio o todos para el general) y un cliente no lo consulta; el listado de QR trae el nombre de quien canjeo cada uno
- Recodificacion de fotos (`tests/Feature/Security/ImageReencodingTest.php`): una foto con EXIF y un programa pegado al final se guarda limpia; un PNG pierde sus textos y conserva la transparencia; el formato se decide por el contenido; WebP se conserva; datos que no son imagen responden 422; si la nueva falla, la foto anterior se queda.

## Pendiente para la siguiente fase

- Mejoras UX en rewards/redemptions y panel admin.
- Isla: medir la isla 3D en un iPhone.
- Legal: revision de los Terminos y el Aviso de Privacidad por un abogado antes del lanzamiento.
- Seguridad: lo que falta esta en "Seguridad" > "Pendiente".
