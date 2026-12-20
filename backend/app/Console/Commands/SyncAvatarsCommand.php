<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SyncAvatarsCommand extends Command
{
    protected $signature = 'ojt:sync-avatars
        {--from=local : Source filesystem disk}
        {--to=s3 : Destination filesystem disk}
        {--delete-source : Delete source file after verifying it on the destination disk}
        {--force : Overwrite existing files on the destination disk}
        {--dry-run : Report planned transfers without writing or deleting files}';

    protected $description = 'Copy user profile avatars between storage disks (for example local -> s3/Cloudflare R2).';

    public function handle(): int
    {
        $fromDiskName = (string) $this->option('from');
        $toDiskName = (string) $this->option('to');
        $deleteSource = (bool) $this->option('delete-source');
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');

        if ($fromDiskName === $toDiskName) {
            $this->error('Source and destination disks must be different.');

            return self::FAILURE;
        }

        $fromDisk = Storage::disk($fromDiskName);
        $toDisk = Storage::disk($toDiskName);

        $copied = 0;
        $skipped = 0;
        $missing = 0;
        $deleted = 0;
        $failed = 0;

        foreach (User::query()->whereNotNull('avatar_path')->orderBy('id')->cursor() as $user) {
            $path = $user->avatar_path;
            if (! is_string($path) || ! str_starts_with($path, "avatars/{$user->id}/")) {
                $skipped++;

                continue;
            }

            if (! $fromDisk->exists($path)) {
                $missing++;
                $this->warn("Missing on {$fromDiskName}: {$path} (user #{$user->id})");

                continue;
            }

            $alreadyExists = $toDisk->exists($path);
            if ($alreadyExists && ! $force) {
                $skipped++;
                if ($deleteSource && ! $dryRun) {
                    $fromDisk->delete($path);
                    $deleted++;
                }

                continue;
            }

            if ($dryRun) {
                $copied++;
                $this->line("[dry-run] {$fromDiskName}:{$path} -> {$toDiskName}:{$path}");

                continue;
            }

            $stream = null;

            try {
                $stream = $fromDisk->readStream($path);
                if (! is_resource($stream)) {
                    throw new \RuntimeException('Failed to open source stream.');
                }

                $written = $toDisk->writeStream($path, $stream);
                if (! $written || ! $toDisk->exists($path)) {
                    throw new \RuntimeException('Destination write verification failed.');
                }

                $copied++;

                if ($deleteSource) {
                    $fromDisk->delete($path);
                    $deleted++;
                }
            } catch (Throwable $exception) {
                $failed++;
                $this->error("Failed syncing {$path} (user #{$user->id}): {$exception->getMessage()}");
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }

        $this->info(sprintf(
            'Avatar sync summary (%s -> %s%s): copied=%d skipped=%d missing=%d deleted=%d failed=%d',
            $fromDiskName,
            $toDiskName,
            $dryRun ? ', dry-run' : '',
            $copied,
            $skipped,
            $missing,
            $deleted,
            $failed,
        ));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
