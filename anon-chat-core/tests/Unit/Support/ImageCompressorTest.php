<?php

namespace Tests\Unit\Support;

use App\Support\ImageCompressor;
use Tests\TestCase;

class ImageCompressorTest extends TestCase
{
    public function test_compress_downscales_large_jpeg(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        $image = imagecreatetruecolor(3000, 2000);
        ob_start();
        imagejpeg($image, null, 90);
        imagedestroy($image);
        $binary = ob_get_clean();
        $this->assertIsString($binary);

        $result = app(ImageCompressor::class)->compress($binary, 'image/jpeg');

        $this->assertNotNull($result);
        $this->assertContains($result['mime'], ['image/webp', 'image/jpeg']);
        $this->assertContains($result['extension'], ['webp', 'jpg']);

        $out = @imagecreatefromstring($result['contents']);
        $this->assertNotFalse($out);
        $this->assertLessThanOrEqual(2048, max(imagesx($out), imagesy($out)));
        imagedestroy($out);
    }

    public function test_compress_skips_when_disabled(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        config(['nahsenas.image_compression.enabled' => false]);

        $image = imagecreatetruecolor(100, 100);
        ob_start();
        imagejpeg($image, null, 90);
        imagedestroy($image);
        $binary = ob_get_clean();

        $this->assertNull(app(ImageCompressor::class)->compress((string) $binary, 'image/jpeg'));
    }

    public function test_compress_skips_animated_gif(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        // Minimal multi-frame GIF signature pattern used by isAnimatedGif.
        $gif = "GIF89a\x01\x00\x01\x00\x00\x00\x00"
            ."\x00\x21\xF9\x04\x00\x00\x00\x00\x00"
            ."\x00\x21\xF9\x04\x00\x00\x00\x00\x00"
            ."\x3B";

        $this->assertNull(app(ImageCompressor::class)->compress($gif, 'image/gif'));
    }

    public function test_compress_applies_jpeg_exif_orientation_6(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        if (! extension_loaded('exif') || ! function_exists('exif_read_data')) {
            $this->markTestSkipped('EXIF extension is not installed.');
        }

        // Sensor is landscape 40x20; Orientation 6 means display as portrait 20x40.
        $binary = $this->jpegWithOrientation(40, 20, 6, function ($img): void {
            $red = imagecolorallocate($img, 255, 0, 0);
            $blue = imagecolorallocate($img, 0, 0, 255);
            imagefilledrectangle($img, 0, 0, 19, 19, $red);
            imagefilledrectangle($img, 20, 0, 39, 19, $blue);
        });

        $this->assertSame(6, $this->readOrientation($binary));

        $result = app(ImageCompressor::class)->compress($binary, 'image/jpeg');

        $this->assertNotNull($result);

        $out = @imagecreatefromstring($result['contents']);
        $this->assertNotFalse($out);
        $this->assertSame(20, imagesx($out));
        $this->assertSame(40, imagesy($out));

        // After 90° CW: left (red) strip becomes top; right (blue) becomes bottom.
        $top = imagecolorat($out, 10, 5);
        $bottom = imagecolorat($out, 10, 35);
        $this->assertGreaterThan(200, ($top >> 16) & 0xFF);
        $this->assertLessThan(50, $top & 0xFF);
        $this->assertLessThan(50, ($bottom >> 16) & 0xFF);
        $this->assertGreaterThan(200, $bottom & 0xFF);

        imagedestroy($out);
    }

    public function test_compress_applies_jpeg_exif_orientation_3(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        if (! extension_loaded('exif') || ! function_exists('exif_read_data')) {
            $this->markTestSkipped('EXIF extension is not installed.');
        }

        $binary = $this->jpegWithOrientation(40, 20, 3, function ($img): void {
            $red = imagecolorallocate($img, 255, 0, 0);
            $blue = imagecolorallocate($img, 0, 0, 255);
            imagefilledrectangle($img, 0, 0, 19, 19, $red);
            imagefilledrectangle($img, 20, 0, 39, 19, $blue);
        });

        $result = app(ImageCompressor::class)->compress($binary, 'image/jpeg');
        $this->assertNotNull($result);

        $out = @imagecreatefromstring($result['contents']);
        $this->assertNotFalse($out);
        $this->assertSame(40, imagesx($out));
        $this->assertSame(20, imagesy($out));

        // 180°: red (was left) ends on the right.
        $right = imagecolorat($out, 30, 10);
        $this->assertGreaterThan(200, ($right >> 16) & 0xFF);
        $this->assertLessThan(50, $right & 0xFF);

        imagedestroy($out);
    }

    public function test_compress_applies_jpeg_exif_orientation_8(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        if (! extension_loaded('exif') || ! function_exists('exif_read_data')) {
            $this->markTestSkipped('EXIF extension is not installed.');
        }

        $binary = $this->jpegWithOrientation(40, 20, 8, function ($img): void {
            $red = imagecolorallocate($img, 255, 0, 0);
            $blue = imagecolorallocate($img, 0, 0, 255);
            imagefilledrectangle($img, 0, 0, 19, 19, $red);
            imagefilledrectangle($img, 20, 0, 39, 19, $blue);
        });

        $result = app(ImageCompressor::class)->compress($binary, 'image/jpeg');
        $this->assertNotNull($result);

        $out = @imagecreatefromstring($result['contents']);
        $this->assertNotFalse($out);
        $this->assertSame(20, imagesx($out));
        $this->assertSame(40, imagesy($out));

        // After 90° CCW: left (red) strip becomes bottom.
        $bottom = imagecolorat($out, 10, 35);
        $this->assertGreaterThan(200, ($bottom >> 16) & 0xFF);
        $this->assertLessThan(50, $bottom & 0xFF);

        imagedestroy($out);
    }

    /**
     * @param  callable(\GdImage): void  $paint
     */
    private function jpegWithOrientation(int $width, int $height, int $orientation, callable $paint): string
    {
        $image = imagecreatetruecolor($width, $height);
        $paint($image);
        ob_start();
        imagejpeg($image, null, 100);
        imagedestroy($image);
        $jpeg = ob_get_clean();
        $this->assertIsString($jpeg);
        $this->assertGreaterThan(2, strlen($jpeg));

        $exifApp1 = $this->buildExifOrientationApp1($orientation);

        return "\xFF\xD8".$exifApp1.substr($jpeg, 2);
    }

    private function buildExifOrientationApp1(int $orientation): string
    {
        // Little-endian TIFF with a single Orientation (0x0112) SHORT tag.
        $tiff = "II*\x00\x08\x00\x00\x00"
            ."\x01\x00"
            ."\x12\x01"
            ."\x03\x00"
            ."\x01\x00\x00\x00"
            .pack('v', $orientation)."\x00\x00"
            ."\x00\x00\x00\x00";

        $payload = "Exif\x00\x00".$tiff;
        $length = strlen($payload) + 2;

        return "\xFF\xE1".pack('n', $length).$payload;
    }

    private function readOrientation(string $binary): ?int
    {
        $tmp = tempnam(sys_get_temp_dir(), 'orient');
        $this->assertNotFalse($tmp);
        file_put_contents($tmp, $binary);
        $exif = @exif_read_data($tmp, 'IFD0', false);
        @unlink($tmp);

        if (! is_array($exif) || ! isset($exif['Orientation'])) {
            return null;
        }

        return (int) $exif['Orientation'];
    }
}
