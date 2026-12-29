<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable([
    'title',
    'body',
    'tone',
    'audience',
    'is_active',
    'starts_at',
    'ends_at',
])]
class Announcement extends Model
{
    public const TONE_INFO = 'info';

    public const TONE_WARNING = 'warning';

    public const TONE_SUCCESS = 'success';

    public const TONES = [
        self::TONE_INFO,
        self::TONE_WARNING,
        self::TONE_SUCCESS,
    ];

    public const AUDIENCE_AUTHENTICATED = 'authenticated';

    public const AUDIENCE_ALL = 'all';

    public const AUDIENCES = [
        self::AUDIENCE_AUTHENTICATED,
        self::AUDIENCE_ALL,
    ];

    protected $attributes = [
        'tone' => self::TONE_INFO,
        'audience' => self::AUDIENCE_AUTHENTICATED,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopeActiveNow(Builder $query, ?Carbon $at = null): Builder
    {
        $now = $at ?? now();

        return $query
            ->where('is_active', true)
            ->where(static function (Builder $nested) use ($now): void {
                $nested->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(static function (Builder $nested) use ($now): void {
                $nested->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            });
    }

    public function isLiveNow(?Carbon $at = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $now = $at ?? now();

        if ($this->starts_at !== null && $this->starts_at->gt($now)) {
            return false;
        }

        if ($this->ends_at !== null && $this->ends_at->lt($now)) {
            return false;
        }

        return true;
    }
}
