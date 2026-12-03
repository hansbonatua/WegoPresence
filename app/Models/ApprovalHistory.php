<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ApprovalHistory extends Model
{
    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'approvable_type',
        'approvable_id',
        'actor_id',
        'stage',
        'action',
        'notes',
    ];

    /**
     * Request the history entry belongs to.
     */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * User who performed the approval action.
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
