<?php

namespace Tests\Unit;

use App\Services\AvatarImageService;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

class AvatarImageServiceTest extends TestCase
{
    private AvatarImageService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AvatarImageService;
    }

    public function test_fit_bounds_never_upscales_and_preserves_aspect_ratio(): void
    {
        $this->assertSame([64, 64], $this->service->fitBounds(64, 64));
        $this->assertSame([768, 768], $this->service->fitBounds(768, 768));
        $this->assertSame([768, 576], $this->service->fitBounds(1200, 900));
        $this->assertSame([384, 768], $this->service->fitBounds(1000, 2000));
    }

    public function test_optimize_downscales_oversized_images_when_gd_is_enabled_or_falls_back_cleanly(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'avatar-unit-');
        $this->assertIsString($tmpPath);

        try {
            if (! extension_loaded('gd')) {
                $file = UploadedFile::fake()->createWithContent('sample.png', 'not-decoded-without-gd');
                $this->assertNull($this->service->optimize($file, IMAGETYPE_PNG, 1200, 900));

                return;
            }

            $canvas = imagecreatetruecolor(1200, 900);
            $this->assertNotFalse($canvas);
            $accent = imagecolorallocate($canvas, 179, 78, 31);
            imagefilledrectangle($canvas, 0, 0, 1200, 900, (int) $accent);
            imagejpeg($canvas, $tmpPath, 95);
            unset($canvas);

            $file = new UploadedFile($tmpPath, 'portrait.jpg', 'image/jpeg', null, true);
            $result = $this->service->optimize($file, IMAGETYPE_JPEG, 1200, 900);

            $this->assertIsArray($result);
            $this->assertTrue($result['optimized']);
            $this->assertSame(768, $result['width']);
            $this->assertSame(576, $result['height']);
            $this->assertGreaterThan(0, $result['bytes']);

            $decoded = @getimagesizefromstring($result['contents']);
            $this->assertIsArray($decoded);
            $this->assertSame(768, $decoded[0]);
            $this->assertSame(576, $decoded[1]);
            $this->assertSame(IMAGETYPE_JPEG, $decoded[2]);
        } finally {
            @unlink($tmpPath);
        }
    }
}
