<?php

// Pagina con los QR de las direcciones de la presentacion (app del cliente y, si esta en linea, el panel), para
// abrirlas en el celular. La usa scripts/presentacion.ps1:
//   php presentacion-qr.php <archivo.html> <nombre> <direccion> [<nombre> <direccion> ...]
// Usa la misma libreria de QR que el backend (bacon/bacon-qr-code).

require __DIR__.'/../backend/vendor/autoload.php';

use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

$arguments = array_slice($argv, 1);
$output = array_shift($arguments);

if ($output === null || $arguments === [] || count($arguments) % 2 !== 0) {
    fwrite(STDERR, "Uso: php presentacion-qr.php <archivo.html> <nombre> <direccion> [<nombre> <direccion> ...]\n");
    exit(1);
}

$writer = new Writer(new ImageRenderer(new RendererStyle(320, 2), new SvgImageBackEnd()));
$cards = '';

foreach (array_chunk($arguments, 2) as [$name, $address]) {
    $title = htmlspecialchars($name, ENT_QUOTES);
    $text = htmlspecialchars($address, ENT_QUOTES);
    $cards .= '<section><h2>'.$title.'</h2>'.$writer->writeString($address).'<p>'.$text.'</p></section>'.PHP_EOL;
}

file_put_contents($output, <<<HTML
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Pase de Batalla: abrir en el celular</title>
<style>
  body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 24px; background: #ffffff; color: #0f172a; font-family: system-ui, sans-serif; text-align: center; padding: 24px; box-sizing: border-box; }
  h1 { margin: 0; font-size: 28px; }
  .qrs { display: flex; flex-wrap: wrap; justify-content: center; gap: 48px; }
  section { display: flex; flex-direction: column; align-items: center; gap: 12px; max-width: 360px; }
  h2 { margin: 0; font-size: 22px; }
  svg { width: 320px; height: 320px; }
  p { margin: 0; font-size: 16px; word-break: break-all; }
</style>
</head>
<body>
  <h1>Escanea con la cámara del celular</h1>
  <div class="qrs">
{$cards}  </div>
</body>
</html>
HTML);
