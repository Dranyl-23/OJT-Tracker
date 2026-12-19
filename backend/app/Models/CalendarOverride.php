<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'ojt_term_id',
    'override_date',
    'type',
    'label',
    'notes',
])]
class CalendarOverride extends Model
{
    public const TYPE_HOLIDAY = 'holiday';

    public const TYPE_SUSPENDED = 'suspended';

    public const TYPE_LEAVE = 'leave';

    public const TYPES = [
        self::TYPE_HOLIDAY,
        self::TYPE_SUSPENDED,
        self::TYPE_LEAVE,
    ];

    protected function casts(): array
    {
        return [
            'override_date' => 'date:Y-m-d',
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
}
