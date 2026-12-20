<?php

namespace Tests\Feature;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ScaleAndExternalStorageTest extends TestCase
{
    use RefreshDatabase;

    private const TINY_JPEG_64 = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCABAAEADASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDxGiiitjIKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooA//9k=';

    private const TINY_PNG_64 = 'iVBORw0KGgoAAAANSUhEUgAAAEAAAABACAIAAAAlC+aJAAAAgElEQVR4nNXOMREAIBDAsNKRmRn/MhHxA9coyNrnUiZxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEidxEufvwNQDkA0AvIhWp7UAAAAASUVORK5CYII=';

    public function test_s3_avatar_disk_supports_upload_private_stream_replace_export_and_account_deletion(): void
    {
        Storage::fake('local');
        Storage::fake('s3');
        config(['filesystems.avatar_disk' => 's3']);

        $user = $this->actingAsStudent([
            'password' => 'Password123',
        ]);

        $firstFile = UploadedFile::fake()->createWithContent(
            'first.jpg',
            (string) base64_decode(self::TINY_JPEG_64),
        );
        $this->postJson('/api/profile/avatar', ['avatar' => $firstFile])
            ->assertOk()
            ->assertJsonPath('data.avatar_url', fn ($url) => is_string($url) && str_starts_with($url, '/api/profile/avatar?v='));

        $firstPath = $user->fresh()->avatar_path;
        $this->assertNotNull($firstPath);
        $this->assertTrue(Storage::disk('s3')->exists($firstPath));
        $this->assertFalse(Storage::disk('local')->exists($firstPath));

        $stream = $this->get('/api/profile/avatar?v=initial');
        $stream->assertOk();
        $stream->assertHeader('Content-Type', 'image/jpeg');
        $stream->assertHeader('Cache-Control', 'immutable, max-age=604800, private');

        $secondFile = UploadedFile::fake()->createWithContent(
            'second.png',
            (string) base64_decode(self::TINY_PNG_64),
        );
        $this->postJson('/api/profile/avatar', ['avatar' => $secondFile])->assertOk();

        $secondPath = $user->fresh()->avatar_path;
        $this->assertNotSame($firstPath, $secondPath);
        $this->assertFalse(Storage::disk('s3')->exists($firstPath));
        $this->assertTrue(Storage::disk('s3')->exists($secondPath));

        if (class_exists(ZipArchive::class)) {
            $exportResponse = $this->get('/api/profile/export')->assertOk();
            $tempZip = tempnam(sys_get_temp_dir(), 'ojt_s3_zip_');
            $this->assertNotFalse($tempZip);
            file_put_contents($tempZip, $exportResponse->getFile()->getContent());

            $zip = new ZipArchive;
            $this->assertTrue($zip->open($tempZip) === true);
            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
            $this->assertSame(1, $manifest['counts']['has_avatar']);
            $this->assertNotFalse($zip->locateName('avatar.png'));
            $zip->close();
            @unlink($tempZip);
        }

        $this->deleteJson('/api/profile', [
            'current_password' => 'Password123',
            'confirmation' => 'DELETE',
        ])->assertOk();

        $this->assertFalse(Storage::disk('s3')->exists($secondPath));
    }

    public function test_sync_avatars_command_copies_verifies_and_prunes_between_disks(): void
    {
        Storage::fake('local');
        Storage::fake('s3');

        $pending = $this->makeUser(['avatar_path' => null]);
        $pendingPath = "avatars/{$pending->id}/photo.jpg";
        $pending->forceFill(['avatar_path' => $pendingPath])->save();
        Storage::disk('local')->put($pendingPath, 'fake-jpeg-bytes');

        $existing = $this->makeUser(['avatar_path' => null]);
        $existingPath = "avatars/{$existing->id}/photo.png";
        $existing->forceFill(['avatar_path' => $existingPath])->save();
        Storage::disk('local')->put($existingPath, 'local-png-bytes');
        Storage::disk('s3')->put($existingPath, 'already-on-s3');

        $missing = $this->makeUser(['avatar_path' => null]);
        $missingPath = "avatars/{$missing->id}/missing.webp";
        $missing->forceFill(['avatar_path' => $missingPath])->save();

        $this->artisan('ojt:sync-avatars', ['--from' => 'local', '--to' => 's3', '--dry-run' => true])
            ->expectsOutputToContain('dry-run')
            ->assertExitCode(0);
        $this->assertFalse(Storage::disk('s3')->exists($pendingPath));

        $this->artisan('ojt:sync-avatars', ['--from' => 'local', '--to' => 's3'])
            ->expectsOutputToContain('copied=1 skipped=1 missing=1 deleted=0 failed=0')
            ->assertExitCode(0);

        $this->assertTrue(Storage::disk('s3')->exists($pendingPath));
        $this->assertSame('fake-jpeg-bytes', Storage::disk('s3')->get($pendingPath));
        $this->assertSame('already-on-s3', Storage::disk('s3')->get($existingPath));
        $this->assertTrue(Storage::disk('local')->exists($pendingPath));

        $this->artisan('ojt:sync-avatars', ['--from' => 'local', '--to' => 's3', '--delete-source' => true])
            ->expectsOutputToContain('copied=0 skipped=2 missing=1 deleted=2 failed=0')
            ->assertExitCode(0);

        $this->assertFalse(Storage::disk('local')->exists($pendingPath));
        $this->assertFalse(Storage::disk('local')->exists($existingPath));
        $this->assertTrue(Storage::disk('s3')->exists($pendingPath));
        $this->assertTrue(Storage::disk('s3')->exists($existingPath));
    }

    public function test_health_endpoint_is_stateless_and_checks_redis_and_storage_disks_when_configured(): void
    {
        $baseline = $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database', 'ok')
            ->assertJsonPath('storage', 'ok')
            ->assertJsonPath('redis', 'skipped');
        $baseline->assertHeaderMissing('Set-Cookie');
        $this->get('/up')->assertOk();

        config([
            'session.driver' => 'redis',
            'cache.default' => 'redis',
            'queue.default' => 'redis',
        ]);

        $defaultConn = Mockery::mock();
        $defaultConn->shouldReceive('ping')->once()->andReturn('PONG');
        $cacheConn = Mockery::mock();
        $cacheConn->shouldReceive('ping')->once()->andReturn('PONG');

        Redis::shouldReceive('connection')->with('default')->once()->andReturn($defaultConn);
        Redis::shouldReceive('connection')->with('cache')->once()->andReturn($cacheConn);

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('redis', 'ok');

        $failingConn = Mockery::mock();
        $failingConn->shouldReceive('ping')->once()->andThrow(new RuntimeException('Redis connection refused'));
        Redis::shouldReceive('connection')->with('default')->once()->andReturn($failingConn);

        $this->getJson('/api/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('redis', 'unavailable');

        config([
            'session.driver' => 'array',
            'cache.default' => 'array',
            'queue.default' => 'sync',
            'filesystems.avatar_disk' => 's3',
        ]);

        $brokenS3 = Mockery::mock(FilesystemAdapter::class);
        $brokenS3->shouldReceive('exists')->with('.health-probe')->once()->andThrow(new RuntimeException('R2 unreachable'));
        Storage::set('s3', $brokenS3);

        $this->getJson('/api/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('storage', 'unavailable');
    }
}
