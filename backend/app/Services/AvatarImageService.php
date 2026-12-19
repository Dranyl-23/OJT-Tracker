<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * Normalizes uploaded profile avatars on the server: fixes EXIF orientation,
 * constrains dimensions to MAX_DIMENSION, preserves PNG/WebP transparency,
 * and re-encodes cleanly to strip EXIF/GPS metadata and bloat.
 */
class AvatarImageService
{
    public const MAX_DIMENSION = 768;

    private const JPEG_QUALITY = 85;

    private const WEBP_QUALITY = 85;

    private const PNG_COMPRESSION = 6;

    /**
     * @return array{contents: string, bytes: int, optimized: bool, width: int, height: int}|null
     */
    public function optimize(UploadedFile $file, int $imageType, int $origWidth, int $origHeight): ?array
    {
        if (! $this->supports($imageType)) {
            return null;
        }

        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '') {
            return null;
        }

        $source = $this->createFromPath($realPath, $imageType);
        if (! $source instanceof GdImage) {
            return null;
        }

        $working = $source;

        try {
            if ($imageType === IMAGETYPE_JPEG) {
                $working = $this->applyExifOrientation($working, $realPath);
            }

            $srcWidth = imagesx($working);
            $srcHeight = imagesy($working);
            [$targetWidth, $targetHeight] = $this->fitBounds($srcWidth, $srcHeight, self::MAX_DIMENSION);

            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            if (! $canvas instanceof GdImage) {
                return null;
            }

            try {
                if (in_array($imageType, [IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                    imagealphablending($canvas, false);
                    imagesavealpha($canvas, true);
                    $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
                    if ($transparent !== false) {
                        imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
                    }
                }

                if (! imagecopyresampled($canvas, $working, 0, 0, 0, 0, $targetWidth, $targetHeight, $srcWidth, $srcHeight)) {
                    return null;
                }

                $encoded = $this->encode($canvas, $imageType);
                if (! is_string($encoded) || $encoded === '') {
                    return null;
                }

                return [
                    'contents' => $encoded,
                    'bytes' => strlen($encoded),
                    'optimized' => true,
                    'width' => $targetWidth,
                    'height' => $targetHeight,
                ];
            } finally {
                unset($canvas);
            }
        } finally {
            unset($working, $source);
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function fitBounds(int $width, int $height, int $maxDimension = self::MAX_DIMENSION): array
    {
        if ($width <= 0 || $height <= 0) {
            return [max(1, $width), max(1, $height)];
        }

        $largest = max($width, $height);
        if ($largest <= $maxDimension) {
            return [$width, $height];
        }

        $scale = $maxDimension / $largest;

        return [
            max(1, (int) round($width * $scale)),
            max(1, (int) round($height * $scale)),
        ];
    }

    private function supports(int $imageType): bool
    {
        if (! extension_loaded('gd')) {
            return false;
        }

        return match ($imageType) {
            IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg') && function_exists('imagejpeg'),
            IMAGETYPE_PNG => function_exists('imagecreatefrompng') && function_exists('imagepng'),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') && function_exists('imagewebp'),
            default => false,
        };
    }

    private function createFromPath(string $path, int $imageType): ?GdImage
    {
        $image = match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };

        return $image instanceof GdImage ? $image : null;
    }

    private function applyExifOrientation(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        try {
            $exif = @exif_read_data($path);
        } catch (Throwable) {
            return $image;
        }

        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        if ($orientation === 2 && function_exists('imageflip')) {
            imageflip($image, IMG_FLIP_HORIZONTAL);

            return $image;
        }

        if ($orientation === 3) {
            return imagerotate($image, 180, 0) ?: $image;
        }

        if ($orientation === 4 && function_exists('imageflip')) {
            imageflip($image, IMG_FLIP_VERTICAL);

            return $image;
        }

        if ($orientation === 5) {
            $rotated = imagerotate($image, -90, 0);
            if ($rotated instanceof GdImage) {
                if (function_exists('imageflip')) {
                    imageflip($rotated, IMG_FLIP_HORIZONTAL);
                }

                return $rotated;
            }

            return $image;
        }

        if ($orientation === 6) {
            return imagerotate($image, -90, 0) ?: $image;
        }

        if ($orientation === 7) {
            $rotated = imagerotate($image, 90, 0);
            if ($rotated instanceof GdImage) {
                if (function_exists('imageflip')) {
                    imageflip($rotated, IMG_FLIP_HORIZONTAL);
                }

                return $rotated;
            }

            return $image;
        }

        if ($orientation === 8) {
            return imagerotate($image, 90, 0) ?: $image;
        }

        return $image;
    }

    private function encode(GdImage $image, int $imageType): ?string
    {
        ob_start();

        $ok = match ($imageType) {
            IMAGETYPE_JPEG => @imagejpeg($image, null, self::JPEG_QUALITY),
            IMAGETYPE_PNG => @imagepng($image, null, self::PNG_COMPRESSION),
            IMAGETYPE_WEBP => @imagewebp($image, null, self::WEBP_QUALITY),
            default => false,
        };

        $data = ob_get_clean();

        if (! $ok || ! is_string($data) || $data === '') {
            return null;
        }

        return $data;
    }
}
