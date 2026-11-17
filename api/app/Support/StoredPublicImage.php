<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Reescribe la imagen a un JPEG estándar antes de guardarla.
 * El CDN de producción rechaza algunos PNG con «Invalid source image».
 */
class StoredPublicImage
{
    public static function store(UploadedFile $file, string $directory): string
    {
        $binary = file_get_contents($file->getRealPath());
        $image = is_string($binary) && $binary !== '' ? @imagecreatefromstring($binary) : false;
        if ($image === false) {
            throw ValidationException::withMessages([
                'image' => 'La imagen no se pudo leer. Usa un archivo JPG o PNG.',
            ]);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $canvas = imagecreatetruecolor($width, $height);
        if ($canvas === false) {
            imagedestroy($image);
            throw ValidationException::withMessages([
                'image' => 'No se pudo preparar la imagen.',
            ]);
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);
        imagedestroy($image);

        ob_start();
        $written = imagejpeg($canvas, null, 85);
        $jpeg = ob_get_clean();
        imagedestroy($canvas);

        if ($written !== true || ! is_string($jpeg) || $jpeg === '') {
            throw ValidationException::withMessages([
                'image' => 'No se pudo guardar la imagen.',
            ]);
        }

        $filename = trim($directory, '/').'/'.bin2hex(random_bytes(20)).'.jpg';
        Storage::disk('public')->put($filename, $jpeg);

        return $filename;
    }
}
