# Modo presentación: deja Pase de Batalla listo para que alguien la use desde su celular, con la base de demo.
#
#   - Compila la app del cliente y el panel (carpetas dist-presentacion, ignoradas por git).
#   - Arranca la API con la base de demo (backend/storage/app/demo/demo.sqlite), solo en esta computadora.
#   - Sirve la app del cliente y abre un túnel de Cloudflare: una dirección https://...trycloudflare.com que
#     llega a esta computadora. Con https el celular puede usar la cámara para escanear los QR.
#   - Sirve el panel y le abre su propio túnel, para entrar también desde el celular. También se puede usar en
#     esta computadora (http://localhost:5174). Con -PanelSoloLaptop el panel no sale a internet.
#   - Apaga la verificación en dos pasos del administrador general solo para la API que arranca (ADMIN_TWO_FACTOR).
#   - Abre una página con los QR de las direcciones para abrirlas en el celular.
#
# Uso, desde la raíz del proyecto:
#   powershell -ExecutionPolicy Bypass -File scripts\presentacion.ps1
#   (con -SinCompilar usa lo ya compilado la vez anterior; con -SinAbrirQr no abre la página de los QR;
#    con -PanelSoloLaptop el panel no tiene dirección pública)
#
# Necesita internet y cloudflared (winget install --id Cloudflare.cloudflared). Las direcciones cambian cada vez
# que se arranca. Mientras la ventana siga abierta todo funciona; con Enter se detiene todo.

param(
    [int]$PuertoApi = 8000,
    [int]$PuertoApp = 4173,
    [int]$PuertoPanel = 5174,
    [switch]$SinCompilar,
    [switch]$SinAbrirQr,
    [switch]$PanelSoloLaptop
)

$ErrorActionPreference = 'Stop'

$raiz = Split-Path -Parent $PSScriptRoot
$backend = Join-Path $raiz 'backend'
$appCliente = Join-Path $raiz 'apps\user-app'
$appPanel = Join-Path $raiz 'apps\admin-app'
$demoEnv = Join-Path $backend 'storage\app\demo\demo_env.php'
$registros = Join-Path $env:TEMP 'pase-de-batalla-presentacion'
New-Item -ItemType Directory -Force $registros | Out-Null

function Write-Paso([string]$texto) { Write-Host "`n> $texto" -ForegroundColor Cyan }

function Stop-Presentacion([string]$motivo) {
    Write-Host "`n$motivo" -ForegroundColor Red
    exit 1
}

# --- Requisitos -----------------------------------------------------------------------------------------------

$php = (Get-Command php -ErrorAction SilentlyContinue).Source
$node = (Get-Command node -ErrorAction SilentlyContinue).Source
$cloudflared = (Get-Command cloudflared -ErrorAction SilentlyContinue).Source
if (-not $cloudflared) {
    $cloudflared = @("${env:ProgramFiles(x86)}\cloudflared\cloudflared.exe", "$env:ProgramFiles\cloudflared\cloudflared.exe") |
        Where-Object { Test-Path $_ } | Select-Object -First 1
}

if (-not $php) { Stop-Presentacion 'No se encontró php.' }
if (-not $node) { Stop-Presentacion 'No se encontró node.' }
if (-not $cloudflared) { Stop-Presentacion 'No se encontró cloudflared. Instálalo con: winget install --id Cloudflare.cloudflared' }
if (-not (Test-Path $demoEnv)) { Stop-Presentacion "No existe la base de demo ($demoEnv)." }

foreach ($puerto in @($PuertoApi, $PuertoApp, $PuertoPanel)) {
    if (Get-NetTCPConnection -LocalPort $puerto -State Listen -ErrorAction SilentlyContinue) {
        Stop-Presentacion "El puerto $puerto ya está en uso. Cierra los servidores de desarrollo (API y apps) y vuelve a intentarlo."
    }
}

$api = "http://127.0.0.1:$PuertoApi"

# --- Compilar -------------------------------------------------------------------------------------------------

if (-not $SinCompilar) {
    # Las dos apps llaman a /api en su misma dirección: vite preview lo pasa a la API (ver preview en vite.config.ts).
    $env:VITE_API_URL = '/api'

    Write-Paso 'Compilando la app del cliente...'
    & $node (Join-Path $appCliente 'node_modules\vite\bin\vite.js') build $appCliente --logLevel warn --outDir dist-presentacion --emptyOutDir
    if ($LASTEXITCODE -ne 0) { Stop-Presentacion 'No se pudo compilar la app del cliente.' }

    Write-Paso 'Compilando el panel...'
    & $node (Join-Path $appPanel 'node_modules\vite\bin\vite.js') build $appPanel --logLevel warn --outDir dist-presentacion --emptyOutDir
    if ($LASTEXITCODE -ne 0) { Stop-Presentacion 'No se pudo compilar el panel.' }

    Remove-Item Env:VITE_API_URL
}

foreach ($carpeta in @($appCliente, $appPanel)) {
    if (-not (Test-Path (Join-Path $carpeta 'dist-presentacion\index.html'))) {
        Stop-Presentacion "Falta compilar ($carpeta). Ejecuta el script sin -SinCompilar."
    }
}

$procesos = @()

# Abre un túnel de Cloudflare hacia un puerto de esta computadora y devuelve el proceso; la dirección pública
# aparece después en su registro (ver Get-DireccionTunel).
function Start-Tunel([string]$nombre, [int]$puerto) {
    $registro = Join-Path $registros "tunel-$nombre.log"
    Remove-Item $registro -ErrorAction SilentlyContinue
    Start-Process $cloudflared -PassThru -WindowStyle Hidden `
        -ArgumentList 'tunnel', '--no-autoupdate', '--url', "http://127.0.0.1:$puerto" `
        -RedirectStandardOutput (Join-Path $registros "tunel-$nombre-salida.log") -RedirectStandardError $registro
}

function Get-DireccionTunel([string]$nombre) {
    $registro = Join-Path $registros "tunel-$nombre.log"
    $limite = (Get-Date).AddSeconds(60)
    while ((Get-Date) -lt $limite) {
        Start-Sleep -Milliseconds 500
        if (Test-Path $registro) {
            $encontrada = Select-String -Path $registro -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' | Select-Object -First 1
            if ($encontrada) { return $encontrada.Matches[0].Value }
        }
    }
    throw "Cloudflare no dio una dirección en 60 segundos. ¿Hay internet? Revisa $registro"
}

try {
    # --- Servir las apps y abrir los túneles ----------------------------------------------------------------

    $env:PB_API_PROXY = $api

    Write-Paso 'Sirviendo la app del cliente...'
    $procesos += Start-Process $node -PassThru -WindowStyle Hidden -WorkingDirectory $appCliente `
        -ArgumentList 'node_modules\vite\bin\vite.js', 'preview', '--outDir', 'dist-presentacion', '--host', '127.0.0.1', '--port', $PuertoApp, '--strictPort' `
        -RedirectStandardOutput (Join-Path $registros 'app.log') -RedirectStandardError (Join-Path $registros 'app-errores.log')

    Write-Paso 'Sirviendo el panel...'
    $procesos += Start-Process $node -PassThru -WindowStyle Hidden -WorkingDirectory $appPanel `
        -ArgumentList 'node_modules\vite\bin\vite.js', 'preview', '--outDir', 'dist-presentacion', '--host', '127.0.0.1', '--port', $PuertoPanel, '--strictPort' `
        -RedirectStandardOutput (Join-Path $registros 'panel.log') -RedirectStandardError (Join-Path $registros 'panel-errores.log')

    Write-Paso 'Abriendo los túneles de Cloudflare (puede tardar unos segundos)...'
    $procesos += Start-Tunel 'app' $PuertoApp
    if (-not $PanelSoloLaptop) { $procesos += Start-Tunel 'panel' $PuertoPanel }

    $direccionApp = Get-DireccionTunel 'app'
    $direccionPanel = if ($PanelSoloLaptop) { $null } else { Get-DireccionTunel 'panel' }

    # --- API ------------------------------------------------------------------------------------------------

    Write-Paso 'Arrancando la API con la base de demo...'
    # 127.0.0.1 es vite preview pasando lo que llega por el túnel: la API confía en sus X-Forwarded-* para armar
    # las direcciones (https y el dominio del túnel). El enlace del correo de recuperación lleva a la app del túnel.
    $env:TRUSTED_PROXIES = '127.0.0.1'
    # Solo para esta presentación: el administrador general entra con su contraseña, sin el código de la app de
    # autenticación. Afecta solo a la API que arranca este script; en tu .env sigue encendida.
    $env:ADMIN_TWO_FACTOR = 'false'
    $env:FRONTEND_USER_URL = $direccionApp
    $env:FRONTEND_ADMIN_URL = if ($direccionPanel) { $direccionPanel } else { "http://localhost:$PuertoPanel" }
    $procesos += Start-Process $php -PassThru -WindowStyle Hidden -WorkingDirectory (Join-Path $backend 'public') `
        -ArgumentList '-d', "auto_prepend_file=$demoEnv", '-S', "127.0.0.1:$PuertoApi", '-t', '.', '..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php' `
        -RedirectStandardOutput (Join-Path $registros 'api.log') -RedirectStandardError (Join-Path $registros 'api-errores.log')

    # Espera a que la API responda antes de dar las direcciones.
    $lista = $false
    $limite = (Get-Date).AddSeconds(30)
    while (-not $lista -and (Get-Date) -lt $limite) {
        Start-Sleep -Milliseconds 500
        try { Invoke-WebRequest "$api/up" -UseBasicParsing -TimeoutSec 2 | Out-Null; $lista = $true } catch { }
    }
    if (-not $lista) { throw "La API no respondió. Revisa $(Join-Path $registros 'api-errores.log')" }

    # --- Listo ----------------------------------------------------------------------------------------------

    $paginaQr = Join-Path $registros 'abrir-en-el-celular.html'
    $qrs = @('App del cliente', $direccionApp)
    if ($direccionPanel) { $qrs += @('Panel de administración', $direccionPanel) }
    & $php (Join-Path $PSScriptRoot 'presentacion-qr.php') $paginaQr @qrs
    if (-not $SinAbrirQr) { Start-Process $paginaQr }

    Write-Host ''
    Write-Host '  Pase de Batalla está en línea' -ForegroundColor Green
    Write-Host "  App del cliente (celular):  $direccionApp" -ForegroundColor Green
    if ($direccionPanel) { Write-Host "  Panel (celular):            $direccionPanel" -ForegroundColor Green }
    Write-Host "  Panel (esta computadora):   http://localhost:$PuertoPanel" -ForegroundColor Green
    Write-Host ''
    Write-Host "  QR de las direcciones para el celular: $paginaQr"
    if ($direccionPanel) {
        Write-Host '  El panel tiene dirección pública mientras esta ventana siga abierta: no compartas su dirección ni su QR.' -ForegroundColor Yellow
    }
    Write-Host '  Verificación en dos pasos del administrador general: APAGADA solo mientras dure esta presentación.' -ForegroundColor Yellow
    Write-Host '  Deja esta ventana abierta y la computadora encendida.'
    Write-Host "  Registros: $registros"
    Write-Host ''
    Read-Host '  Presiona Enter para detener todo' | Out-Null
}
catch {
    Write-Host "`n$($_.Exception.Message)" -ForegroundColor Red
}
finally {
    Write-Paso 'Deteniendo...'
    foreach ($proceso in $procesos) {
        if ($proceso -and -not $proceso.HasExited) { Stop-Process -Id $proceso.Id -Force -ErrorAction SilentlyContinue }
    }
    Remove-Item Env:PB_API_PROXY, Env:TRUSTED_PROXIES, Env:ADMIN_TWO_FACTOR, Env:FRONTEND_USER_URL, Env:FRONTEND_ADMIN_URL -ErrorAction SilentlyContinue
    Write-Host 'Listo.'
}
