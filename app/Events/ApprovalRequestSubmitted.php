<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ApprovalRequestSubmitted
{
    public function __construct(
        public readonly Model $approvable,
        public readonly User $requester,
    ) {}
}
