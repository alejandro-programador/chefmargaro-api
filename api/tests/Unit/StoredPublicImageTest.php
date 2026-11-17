<?php

namespace Tests\Unit;

use App\Support\StoredPublicImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoredPublicImageTest extends TestCase
{
    public function test_it_stores_a_readable_jpeg_even_when_the_upload_is_a_png(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD no está disponible.');
        }

        Storage::fake('public');
        $source = imagecreatetruecolor(4, 4);
        $red = imagecolorallocate($source, 200, 10, 10);
        imagefill($source, 0, 0, $red);
        $tmp = tempnam(sys_get_temp_dir(), 'img');
        imagepng($source, $tmp);
        imagedestroy($source);

        $file = new UploadedFile($tmp, 'foto.png', 'image/png', null, true);
        $path = StoredPublicImage::store($file, 'extras');

        $this->assertStringEndsWith('.jpg', $path);
        $stored = Storage::disk('public')->get($path);
        $this->assertSame("\xFF\xD8\xFF", substr($stored, 0, 3));
        $decoded = @imagecreatefromstring($stored);
        $this->assertNotFalse($decoded);
        imagedestroy($decoded);
        @unlink($tmp);
    }
}
