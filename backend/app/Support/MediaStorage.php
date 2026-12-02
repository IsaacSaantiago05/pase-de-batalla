<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Imagenes que suben los negocios (portada y foto de perfil), los usuarios (foto de perfil)
 * y las recompensas (foto del articulo).
 * Se guardan en el disco publico y se sirven por GET /api/media/..., asi no hace falta `storage:link`.
 */
class MediaStorage
{
    public const DISK = 'public';

    // Carpetas permitidas, una por tipo de dueño.
    public const BUSINESSES = 'negocios';

    public const USERS = 'usuarios';

    public const REWARDS = 'recompensas';

    // Unico formato de ruta que se guarda, se sirve y se borra: <carpeta>/<nombre aleatorio>.<extension>.
    public const PATH_PATTERN = '(?:negocios|usuarios|recompensas)/[A-Za-z0-9]+\.(?:jpg|jpeg|png|webp)';

    public const MAX_KILOBYTES = 2048;

    /**
     * Guarda la imagen ya recodificada (ImageReencoder): nunca el archivo tal como llego.
     *
     * @throws \Illuminate\Validation\ValidationException si no es una imagen que se pueda leer.
     */
    public static function store(UploadedFile $file, string $directory): string
    {
        $contents = $file->get();
        if (! is_string($contents)) {
            throw new RuntimeException('No fue posible leer la imagen.');
        }

        $image = ImageReencoder::reencode($contents);

        // El nombre es aleatorio y la extension sale del formato real; el nombre que trae el archivo nunca se usa.
        $path = $directory.'/'.Str::random(40).'.'.$image['extension'];

        if (! self::isStoredPath($path) || ! Storage::disk(self::DISK)->put($path, $image['contents'])) {
            throw new RuntimeException('No fue posible guardar la imagen.');
        }

        return $path;
    }

    public static function delete(?string $path): void
    {
        if ($path !== null && self::isStoredPath($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public static function url(?string $path): ?string
    {
        if ($path === null || ! self::isStoredPath($path)) {
            return null;
        }

        return url('api/media/'.$path);
    }

    public static function isStoredPath(string $path): bool
    {
        return preg_match('#^'.self::PATH_PATTERN.'$#', $path) === 1;
    }
}
