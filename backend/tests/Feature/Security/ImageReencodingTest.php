<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use App\Support\ImageReencoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Las imagenes subidas se recodifican en el servidor (ImageReencoder) antes de guardarse.
 */
class ImageReencodingTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $role = Role::query()->create(['nombre' => 'CLIENTE', 'estado' => true]);
        $this->client = User::query()->create([
            'nombre' => 'Cliente', 'correo' => 'cliente@example.com', 'password' => 'Password123',
            'rol_id' => $role->id, 'estado' => true, 'fecha_registro' => now(),
        ]);
        Sanctum::actingAs($this->client);
    }

    public function test_exif_data_and_bytes_after_the_image_are_dropped(): void
    {
        $jpeg = $this->jpeg(40, 30);
        // Segmento EXIF justo despues del inicio del JPG (FF D8), como el que guarda la ubicacion de una foto.
        $exif = "Exif\0\0GPS-UBICACION-SECRETA";
        $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        // Y un "poliglota": codigo pegado despues del final de la imagen.
        $upload = $withExif.'<script>alert(1)</script>';
        $this->assertNotFalse(getimagesizefromstring($upload));

        $stored = $this->upload('foto.jpg', $upload);

        $this->assertStringEndsWith('.jpg', $stored['path']);
        $this->assertStringStartsWith("\xFF\xD8", $stored['contents']);
        $this->assertStringNotContainsString('GPS-UBICACION-SECRETA', $stored['contents']);
        $this->assertStringNotContainsString('Exif', $stored['contents']);
        $this->assertStringNotContainsString('<script>', $stored['contents']);
        $this->assertSame([40, 30, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($stored['contents']), 0, 3));
    }

    public function test_text_inside_a_png_is_dropped_and_transparency_is_kept(): void
    {
        $image = imagecreatetruecolor(8, 6);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 0, 0, 127));
        imagesetpixel($image, 1, 1, imagecolorallocatealpha($image, 0, 0, 255, 0));
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        // Bloque de texto (tEXt) antes del final del PNG: un navegador mal configurado podria leerlo como HTML.
        $text = 'Comment'."\0".'<html><script>alert(1)</script></html>';
        $chunk = pack('N', strlen($text)).'tEXt'.$text.pack('N', crc32('tEXt'.$text));
        $upload = substr($png, 0, -12).$chunk.substr($png, -12);

        $stored = $this->upload('foto.png', $upload);

        $this->assertStringEndsWith('.png', $stored['path']);
        $this->assertStringNotContainsString('<script>', $stored['contents']);
        $saved = imagecreatefromstring($stored['contents']);
        $this->assertSame(8, imagesx($saved));
        $this->assertSame(127, (imagecolorat($saved, 0, 0) >> 24) & 0x7F, 'El fondo sigue transparente.');
        $this->assertSame(0, (imagecolorat($saved, 1, 1) >> 24) & 0x7F, 'El pixel azul sigue opaco.');
    }

    public function test_the_stored_format_follows_the_content_not_the_name(): void
    {
        $stored = $this->upload('se-llama-foto.jpg', $this->png(5, 5));

        $this->assertStringEndsWith('.png', $stored['path']);
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($stored['contents'])[2]);
    }

    public function test_webp_is_kept_as_webp(): void
    {
        $image = imagecreatetruecolor(12, 10);
        ob_start();
        imagewebp($image);
        $stored = $this->upload('foto.webp', (string) ob_get_clean());

        $this->assertStringEndsWith('.webp', $stored['path']);
        $this->assertSame([12, 10, IMAGETYPE_WEBP], array_slice(getimagesizefromstring($stored['contents']), 0, 3));
    }

    public function test_an_image_with_a_valid_header_but_broken_data_is_rejected(): void
    {
        // El encabezado dice PNG de 5x5 (pasa la validacion de tipo y medidas), pero los datos estan dañados.
        $png = $this->png(5, 5);
        $broken = substr($png, 0, 33).str_repeat("\0", strlen($png) - 33);

        $this->post('/api/profile/photo', ['imagen' => UploadedFile::fake()->createWithContent('rota.png', $broken)], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('errors.imagen.0', ImageReencoder::INVALID);

        $this->assertNull($this->client->fresh()->foto);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_failed_replacement_keeps_the_previous_photo(): void
    {
        $first = $this->upload('primera.png', $this->png(4, 4));

        $png = $this->png(5, 5);
        $broken = substr($png, 0, 33).str_repeat("\0", strlen($png) - 33);
        $this->post('/api/profile/photo', ['imagen' => UploadedFile::fake()->createWithContent('rota.png', $broken)], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assertSame($first['path'], $this->client->fresh()->foto);
        Storage::disk('public')->assertExists($first['path']);
    }

    /**
     * @return array{path: string, contents: string}
     */
    private function upload(string $name, string $contents): array
    {
        $this->post('/api/profile/photo', ['imagen' => UploadedFile::fake()->createWithContent($name, $contents)], ['Accept' => 'application/json'])
            ->assertOk();

        $path = (string) $this->client->fresh()->foto;
        Storage::disk('public')->assertExists($path);

        return ['path' => $path, 'contents' => (string) Storage::disk('public')->get($path)];
    }

    private function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));
        ob_start();
        imagejpeg($image, null, 90);

        return (string) ob_get_clean();
    }

    private function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
