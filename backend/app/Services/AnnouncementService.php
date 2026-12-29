<?php

namespace App\Services;

use App\Http\Resources\AnnouncementResource;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

class AnnouncementService
{
    public const PUBLIC_CACHE_KEY = 'ojt:announcements:active:public:v1';

    public const APP_CACHE_KEY = 'ojt:announcements:active:app:v1';

    private const CACHE_TTL_SECONDS = 120;

    public function __construct(
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Return currently active announcements for either public visitors or authenticated users.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeForScope(string $scope = 'public'): array
    {
        $isApp = $scope === 'app';
        $cacheKey = $isApp ? self::APP_CACHE_KEY : self::PUBLIC_CACHE_KEY;

        try {
            /** @var array<int, array<string, mixed>> */
            return Cache::remember(
                $cacheKey,
                self::CACHE_TTL_SECONDS,
                fn (): array => $this->queryActive($isApp),
            );
        } catch (Throwable) {
            return $this->queryActive($isApp);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, User $actor): Announcement
    {
        $announcement = new Announcement;
        $announcement->created_by = $actor->id;
        $this->fillAnnouncement($announcement, $attributes);
        $announcement->save();

        $this->audit->log(
            $actor,
            'admin.announcement_created',
            $announcement,
            null,
            $this->auditSnapshot($announcement),
            $actor->id,
        );

        $this->forgetCache();

        return $announcement->load('creator:id,name,email');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Announcement $announcement, array $attributes, User $actor): Announcement
    {
        $before = $this->auditSnapshot($announcement);
        $this->fillAnnouncement($announcement, $attributes);
        $announcement->save();

        $this->audit->log(
            $actor,
            'admin.announcement_updated',
            $announcement,
            $before,
            $this->auditSnapshot($announcement),
            $actor->id,
        );

        $this->forgetCache();

        return $announcement->load('creator:id,name,email');
    }

    public function delete(Announcement $announcement, User $actor): void
    {
        $before = $this->auditSnapshot($announcement);
        $announcement->delete();

        $this->audit->log(
            $actor,
            'admin.announcement_deleted',
            $announcement,
            $before,
            null,
            $actor->id,
        );

        $this->forgetCache();
    }

    public function forgetCache(): void
    {
        try {
            Cache::forget(self::PUBLIC_CACHE_KEY);
            Cache::forget(self::APP_CACHE_KEY);
        } catch (Throwable) {
            // Non-fatal if cache backend is temporarily unavailable.
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function queryActive(bool $includeAuthenticated): array
    {
        $audiences = $includeAuthenticated
            ? [Announcement::AUDIENCE_ALL, Announcement::AUDIENCE_AUTHENTICATED]
            : [Announcement::AUDIENCE_ALL];

        $rows = Announcement::query()
            ->activeNow()
            ->whereIn('audience', $audiences)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return AnnouncementResource::collection($rows)->resolve();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function fillAnnouncement(Announcement $announcement, array $attributes): void
    {
        $announcement->title = trim((string) $attributes['title']);
        $announcement->body = trim((string) $attributes['body']);
        $announcement->tone = (string) ($attributes['tone'] ?? Announcement::TONE_INFO);
        $announcement->audience = (string) ($attributes['audience'] ?? Announcement::AUDIENCE_AUTHENTICATED);
        $announcement->is_active = array_key_exists('is_active', $attributes)
            ? (bool) $attributes['is_active']
            : true;
        $announcement->starts_at = $attributes['starts_at'] ?? null;
        $announcement->ends_at = $attributes['ends_at'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    private function auditSnapshot(Announcement $announcement): array
    {
        return [
            'title' => $announcement->title,
            'body' => $announcement->body,
            'tone' => $announcement->tone,
            'audience' => $announcement->audience,
            'is_active' => (bool) $announcement->is_active,
            'starts_at' => $announcement->starts_at?->toIso8601ZuluString(),
            'ends_at' => $announcement->ends_at?->toIso8601ZuluString(),
        ];
    }
}
