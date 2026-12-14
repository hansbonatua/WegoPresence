<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveBalance extends Model
{
    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'user_id',
        'year',
        'carry_over_days',
        'annual_quota_days',
        'carry_over_remaining',
        'annual_remaining',
        'carry_over_expired_at',
    ];

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'carry_over_days' => 'integer',
            'annual_quota_days' => 'integer',
            'carry_over_remaining' => 'integer',
            'annual_remaining' => 'integer',
            'carry_over_expired_at' => 'datetime',
        ];
    }

    /**
     * Employee who owns the balance.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
