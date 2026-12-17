<?php

namespace App\Media;

/**
 * Decodes an upload and re-encodes it as a fresh JPEG. Writing new pixels without the original metadata is what
 * removes EXIF (including GPS location) from every stored photo.
 */
final class ImageProcessor
{
    private const int MAX_PIXELS = 40_000_000;

    public static function sniff(string $data): ?string
    {
        if (\strlen($data) > 3 && "\xFF\xD8\xFF" === substr($data, 0, 3)) {
            return 'image/jpeg';
        }
        if (\strlen($data) > 8 && "\x89PNG" === substr($data, 0, 4)) {
            return 'image/png';
        }

        return null;
    }

    /** @return array{full: string, thumb: string, width: int, height: int} */
    public static function process(string $data, int $maxDimension, int $thumbDimension): array
    {
        $info = @getimagesizefromstring($data);
        if (false === $info || !\in_array($info[2], [\IMAGETYPE_JPEG, \IMAGETYPE_PNG], true)) {
            throw new \RuntimeException('Unsupported image');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new \RuntimeException('Image too large');
        }
        $src = @imagecreatefromstring($data);
        if (false === $src) {
            throw new \RuntimeException('Unreadable image');
        }
        if (\IMAGETYPE_JPEG === $info[2]) {
            $src = self::orient($src, $data);
        }
        $full = self::scale($src, $maxDimension);
        $thumb = self::scale($src, $thumbDimension);

        return ['full' => self::jpeg($full, 85), 'thumb' => self::jpeg($thumb, 80), 'width' => imagesx($full), 'height' => imagesy($full)];
    }

    /** Applies the EXIF orientation before the metadata is dropped, so phone photos are not sideways. */
    private static function orient(\GdImage $img, string $data): \GdImage
    {
        if (!\function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($data));
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };

        return 0 === $angle ? $img : (imagerotate($img, $angle, 0) ?: $img);
    }

    private static function scale(\GdImage $src, int $max): \GdImage
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $ratio = min(1.0, $max / max($w, $h));
        $nw = max(1, (int) round($w * $ratio));
        $nh = max(1, (int) round($h * $ratio));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $out;
    }

    private static function jpeg(\GdImage $img, int $quality): string
    {
        ob_start();
        imagejpeg($img, null, $quality);

        return (string) ob_get_clean();
    }
}
