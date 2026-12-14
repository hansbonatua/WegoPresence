<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'date',
        'name',
        'is_national',
    ];

    /**
     * `date` is a date-only value. The explicit format keeps the raw
     * `Y-m-d` string from being shifted by the application timezone.
     */
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'is_national' => 'boolean',
        ];
    }
}
