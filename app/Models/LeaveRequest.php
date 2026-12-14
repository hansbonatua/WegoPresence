<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeaveRequest extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'start_date',
        'end_date',
        'working_days',
        'carry_over_used',
        'annual_used',
        'reason',
        'status',
        'current_stage',
        'approved_by',
        'approval_notes',
    ];

    /**
     * `start_date` and `end_date` are date-only inputs. They are cast
     * with an explicit `date:Y-m-d` format so the values are serialized
     * as plain date strings instead of being shifted to UTC by the
     * application timezone (Asia/Jakarta).
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'working_days' => 'integer',
            'carry_over_used' => 'integer',
            'annual_used' => 'integer',
        ];
    }

    /**
     * Employee requesting sick leave.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Per-stage approval decisions recorded for this request.
     */
    public function approvalHistories(): MorphMany
    {
        return $this->morphMany(ApprovalHistory::class, 'approvable')->orderBy('id');
    }

    /**
     * User who approved the leave request.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
