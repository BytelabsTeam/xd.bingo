<?php

namespace App\Support;

/**
 * Full-image compression for profile + chat image store (GD).
 * Animated GIF is left untouched; other images are downscaled and re-encoded.
 * JPEG EXIF Orientation is applied before resize so stored pixels are upright.
 */
class ImageCompressor
{
    /**
     * @return array{contents: string, mime: string, extension: string}|null
     *         Null when compression is skipped or fails (caller should store the original).
     */
    public function compress(string $binary, string $mime): ?array
    {
        if (! $this->enabled() || ! extension_loaded('gd')) {
            return null;
        }

        $mime = strtolower(trim($mime));

        if ($mime === 'image/gif' && $this->isAnimatedGif($binary)) {
            return null;
        }

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            return null;
        }

        $source = @imagecreatefromstring($binary);

        if ($source === false) {
            return null;
        }

        $source = $this->orientGdImage($source, $binary);

        $width = imagesx($source);
        $height = imagesy($source);

        if ($width <= 0 || $height <= 0) {
            imagedestroy($source);

            return null;
        }

        $maxEdge = $this->maxEdge();
        $newWidth = $width;
        $newHeight = $height;
        $longest = max($width, $height);

        if ($longest > $maxEdge) {
            $scale = $maxEdge / $longest;
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));
        }

        $dest = imagecreatetruecolor($newWidth, $newHeight);

        if ($dest === false) {
            imagedestroy($source);

            return null;
        }

        $preserveAlpha = in_array($mime, ['image/png', 'image/webp', 'image/gif'], true)
            && function_exists('imagewebp');

        if ($preserveAlpha) {
            imagealphablending($dest, false);
            imagesavealpha($dest, true);
            $transparent = imagecolorallocatealpha($dest, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefilledrectangle($dest, 0, 0, $newWidth, $newHeight, $transparent);
            }
        } else {
            $white = imagecolorallocate($dest, 255, 255, 255);
            if ($white !== false) {
                imagefilledrectangle($dest, 0, 0, $newWidth, $newHeight, $white);
            }
        }

        imagecopyresampled($dest, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imagedestroy($source);

        $quality = $this->quality();
        ob_start();

        if (function_exists('imagewebp')) {
            $ok = imagewebp($dest, null, $quality);
            $outMime = 'image/webp';
            $extension = 'webp';
        } else {
            $ok = imagejpeg($dest, null, $quality);
            $outMime = 'image/jpeg';
            $extension = 'jpg';
        }

        imagedestroy($dest);
        $contents = ob_get_clean();

        if (! $ok || ! is_string($contents) || $contents === '') {
            return null;
        }

        return [
            'contents' => $contents,
            'mime' => $outMime,
            'extension' => $extension,
        ];
    }

    /**
     * Compress a file on disk; returns null when the original should be kept.
     *
     * @return array{contents: string, mime: string, extension: string}|null
     */
    public function compressFile(string $absolutePath, string $mime): ?array
    {
        $binary = @file_get_contents($absolutePath);

        if ($binary === false || $binary === '') {
            return null;
        }

        return $this->compress($binary, $mime);
    }

    /**
     * Apply JPEG EXIF Orientation to a GD image so pixels match visual upright.
     * When orientation is identity/unknown, or EXIF is unavailable, returns $image unchanged.
     * When rotation creates a new resource, the previous one is destroyed.
     *
     * @param  \GdImage  $image
     * @return \GdImage
     */
    public function orientGdImage($image, string $binary)
    {
        $orientation = $this->readJpegOrientation($binary);

        if ($orientation === null || $orientation === 1) {
            return $image;
        }

        $bg = 0;

        switch ($orientation) {
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);

                return $image;

            case 3:
                $rotated = imagerotate($image, 180, $bg);
                if ($rotated === false) {
                    return $image;
                }
                imagedestroy($image);

                return $rotated;

            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);

                return $image;

            case 5:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                $rotated = imagerotate($image, 90, $bg);
                if ($rotated === false) {
                    return $image;
                }
                imagedestroy($image);

                return $rotated;

            case 6:
                // 90° clockwise (imagerotate is counter-clockwise).
                $rotated = imagerotate($image, -90, $bg);
                if ($rotated === false) {
                    return $image;
                }
                imagedestroy($image);

                return $rotated;

            case 7:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                $rotated = imagerotate($image, -90, $bg);
                if ($rotated === false) {
                    return $image;
                }
                imagedestroy($image);

                return $rotated;

            case 8:
                // 90° counter-clockwise.
                $rotated = imagerotate($image, 90, $bg);
                if ($rotated === false) {
                    return $image;
                }
                imagedestroy($image);

                return $rotated;

            default:
                return $image;
        }
    }

    public function enabled(): bool
    {
        return (bool) config('nahsenas.image_compression.enabled', true);
    }

    public function maxEdge(): int
    {
        return max(1, (int) config('nahsenas.image_compression.max_edge', 2048));
    }

    public function quality(): int
    {
        return max(1, min(100, (int) config('nahsenas.image_compression.quality', 80)));
    }

    /**
     * @return int|null Orientation 1–8, or null when unavailable
     */
    private function readJpegOrientation(string $binary): ?int
    {
        if (! extension_loaded('exif') || ! function_exists('exif_read_data')) {
            return null;
        }

        if (strlen($binary) < 2 || $binary[0] !== "\xFF" || $binary[1] !== "\xD8") {
            return null;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'exif');

        if ($tmp === false) {
            return null;
        }

        try {
            if (@file_put_contents($tmp, $binary) === false) {
                return null;
            }

            $exif = @exif_read_data($tmp, 'IFD0', false);

            if (! is_array($exif) || ! isset($exif['Orientation'])) {
                return null;
            }

            $orientation = (int) $exif['Orientation'];

            return ($orientation >= 1 && $orientation <= 8) ? $orientation : null;
        } finally {
            @unlink($tmp);
        }
    }

    private function isAnimatedGif(string $binary): bool
    {
        // Multiple image descriptors ⇒ animated GIF.
        return substr_count($binary, "\x00\x21\xF9\x04") > 1;
    }
}
