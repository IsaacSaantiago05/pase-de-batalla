<?php

namespace App\Support;

use GdImage;
use Illuminate\Validation\ValidationException;

/**
 * Vuelve a codificar con GD cada imagen que se sube, antes de guardarla.
 *
 * Solo se guardan los pixeles: se pierde todo lo demas que traiga el archivo (datos EXIF como la ubicacion,
 * comentarios, perfiles, bytes pegados al final o un archivo "poliglota" que tambien sea HTML o un programa).
 * Las apps ya recodifican en el navegador (packages/shared/src/image.ts); esto cubre lo que llegue directo a la API.
 *
 * Una foto con la orientacion en sus datos EXIF (giro de camara) se guarda tal como vienen los pixeles: leer ese
 * dato necesita la extension `exif`. Las apps ya la aplican al recodificar, asi que solo afecta a subidas directas.
 */
class ImageReencoder
{
    public const INVALID = 'No se pudo leer la imagen. Prueba con otra foto JPG, PNG o WebP.';

    // Mismo limite que UploadImageRequest.
    public const MAX_SIDE = 4096;

    private const JPEG_QUALITY = 85;

    private const WEBP_QUALITY = 85;

    // GD descomprime la imagen completa en memoria (4 bytes por pixel): una de 4096x4096 ocupa unos 64 MB.
    private const MEMORY_LIMIT = '256M';

    /**
     * @return array{contents: string, extension: string, mime: string}
     *
     * @throws ValidationException si el archivo no es una imagen JPG, PNG o WebP que GD pueda leer.
     */
    public static function reencode(string $contents): array
    {
        // Primero solo el encabezado: asi no se descomprime algo enorme que diga ser pequeño.
        $info = @getimagesizefromstring($contents);
        if ($info === false) {
            self::fail();
        }

        [$width, $height, $type] = $info;
        if ($width < 1 || $height < 1 || $width > self::MAX_SIDE || $height > self::MAX_SIDE) {
            self::fail();
        }

        [$extension, $mime] = match ($type) {
            IMAGETYPE_JPEG => ['jpg', 'image/jpeg'],
            IMAGETYPE_PNG => ['png', 'image/png'],
            IMAGETYPE_WEBP => ['webp', 'image/webp'],
            default => self::fail(),
        };

        self::ensureMemory();

        $image = @imagecreatefromstring($contents);
        if (! $image instanceof GdImage || imagesx($image) !== $width || imagesy($image) !== $height) {
            self::fail();
        }

        $encoded = self::encode($image, $extension);
        if ($encoded === null || $encoded === '') {
            self::fail();
        }

        return ['contents' => $encoded, 'extension' => $extension, 'mime' => $mime];
    }

    private static function encode(GdImage $image, string $extension): ?string
    {
        // Conserva la transparencia de PNG y WebP (en JPG no existe).
        if ($extension !== 'jpg' && imageistruecolor($image)) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        ob_start();
        $written = match ($extension) {
            'jpg' => imagejpeg($image, null, self::JPEG_QUALITY),
            'png' => imagepng($image, null, 6),
            'webp' => self::webp($image),
        };
        $output = ob_get_clean();

        return $written && is_string($output) ? $output : null;
    }

    private static function webp(GdImage $image): bool
    {
        // GD no escribe WebP desde una imagen con paleta.
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        return imagewebp($image, null, self::WEBP_QUALITY);
    }

    private static function ensureMemory(): void
    {
        $current = ini_get('memory_limit');
        if ($current === false || $current === '-1') {
            return;
        }

        if (ini_parse_quantity($current) < ini_parse_quantity(self::MEMORY_LIMIT)) {
            ini_set('memory_limit', self::MEMORY_LIMIT);
        }
    }

    private static function fail(): never
    {
        throw ValidationException::withMessages(['imagen' => self::INVALID]);
    }
}
