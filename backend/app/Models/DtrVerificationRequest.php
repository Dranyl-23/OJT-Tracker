<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'expected_supervisor_name',
    'expected_supervisor_email',
])]
class DtrVerificationRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_REVOKED = 'revoked';

    public const STATUS_EXPIRED = 'expired';

    protected $hidden = [
        'token_hash',
        'reviewer_ip',
        'reviewer_user_agent',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_date' => 'date:Y-m-d',
            'to_date' => 'date:Y-m-d',
            'record_ids' => 'array',
            'sessions_count' => 'integer',
            'rendered_minutes' => 'integer',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(OjtTerm::class, 'ojt_term_id');
    }

    public function isExpired(?CarbonImmutable $at = null): bool
    {
        $now = $at ?? CarbonImmutable::now('UTC');

        return $this->expires_at !== null && $this->expires_at->lessThanOrEqualTo($now);
    }

    public function effectiveStatus(?CarbonImmutable $at = null): string
    {
        if ($this->status === self::STATUS_PENDING && $this->isExpired($at)) {
            return self::STATUS_EXPIRED;
        }

        return (string) $this->status;
    }

    public function isPendingAndActive(?CarbonImmutable $at = null): bool
    {
        return $this->effectiveStatus($at) === self::STATUS_PENDING;
    }
}
