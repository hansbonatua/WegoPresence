<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'role_id',
        'office_id',
        'supervisor_id',
        'nip',
        'name',
        'position',
        'email',
        'join_date',
        'city',
        'phone',
        'password',
        'status',
        'approved_by',
        'approved_at',
        'rejected_reason',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * `join_date` is intentionally not cast to a date: the column is
     * date-only and the raw `Y-m-d` string must never be shifted by the
     * application timezone (Asia/Jakarta) when serialized to JSON.
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    /**
     * Role of the user.
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Office where the user is assigned.
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /**
     * Direct supervisor (leader) of the user.
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    /**
     * Users whose direct supervisor is this user.
     */
    public function subordinates(): HasMany
    {
        return $this->hasMany(User::class, 'supervisor_id');
    }

    /**
     * User attendances.
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * User permissions.
     */
    public function permissions(): HasMany
    {
        return $this->hasMany(Permission::class);
    }

    /**
     * User sick leaves.
     */
    public function sickLeaves(): HasMany
    {
        return $this->hasMany(SickLeave::class);
    }

    /**
     * User leave requests.
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * Yearly leave balances of the user.
     */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /**
     * User attendance complaints.
     */
    public function attendanceComplaints(): HasMany
    {
        return $this->hasMany(AttendanceComplaint::class);
    }

    /**
     * User business trips.
     */
    public function businessTrips(): HasMany
    {
        return $this->hasMany(BusinessTrip::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role?->name === 'super_admin';
    }

    /**
     * Temporary bridge for modules that have not been migrated to the
     * explicit roles yet. The leave module no longer relies on it.
     */
    public function isAdmin(): bool
    {
        return in_array($this->role?->name, ['hrd', 'admin'], true);
    }

    public function isManager(): bool
    {
        return $this->role?->name === 'manager';
    }

    public function isHrd(): bool
    {
        return $this->role?->name === 'hrd';
    }

    public function isDirector(): bool
    {
        return $this->role?->name === 'director';
    }

    public function isUser(): bool
    {
        return $this->role?->name === 'user';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * The user who reviewed this registration.
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
