<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'ojt_term_id',
    'version',
    'required_minutes',
    'prior_rendered_minutes',
    'start_date',
    'target_end_date',
    'workdays',
    'shift_start',
    'shift_end',
    'timezone',
    'break_policy',
    'fixed_break_minutes',
    'breaks_deductible',
    'grace_minutes',
    'rounding_mode',
    'rounding_increment_minutes',
    'daily_regular_minutes',
    'overtime_enabled',
])]
class OjtPolicy extends Model
{
    public const BREAK_POLICIES = ['none', 'fixed', 'manual'];

    public const ROUNDING_MODES = ['none', 'floor', 'nearest', 'ceiling'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'required_minutes' => 'integer',
            'prior_rendered_minutes' => 'integer',
            'start_date' => 'date:Y-m-d',
            'target_end_date' => 'date:Y-m-d',
            'workdays' => 'array',
            'fixed_break_minutes' => 'integer',
            'breaks_deductible' => 'boolean',
            'grace_minutes' => 'integer',
            'rounding_increment_minutes' => 'integer',
            'daily_regular_minutes' => 'integer',
            'overtime_enabled' => 'boolean',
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
