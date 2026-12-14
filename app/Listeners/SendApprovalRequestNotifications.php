<?php

namespace App\Listeners;

use App\Events\ApprovalRequestSubmitted;
use App\Models\User;
use App\Notifications\ApprovalRequestSubmittedNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class SendApprovalRequestNotifications
{
    public function handle(ApprovalRequestSubmitted $event): void
    {
        $requester = $event->requester;

        $recipients = $this->recipients($event->approvable->current_stage, $requester)
            ->reject(fn (User $user): bool => $user->is($requester));

        if ($recipients->isEmpty()) {
            Log::warning('Tidak ada penerima notifikasi untuk pengajuan ini', [
                'module' => $event->approvable::class,
                'request_id' => $event->approvable->getKey(),
                'stage' => $event->approvable->current_stage,
                'requester_id' => $requester->getKey(),
            ]);

            return;
        }

        Notification::send(
            $recipients,
            new ApprovalRequestSubmittedNotification($event->approvable),
        );
    }

    /**
     * Recipients that handle the current approval stage. A requester
     * without a supervisor falls back to every active HRD user.
     *
     * @return Collection<int, User>
     */
    private function recipients(?string $stage, User $requester): Collection
    {
        return match ($stage) {
            'manager' => $requester->supervisor
                ? collect([$requester->supervisor])
                : $this->usersWithRole('hrd'),
            'hrd' => $this->usersWithRole('hrd'),
            'director' => $this->usersWithRole('director'),
            default => collect(),
        };
    }

    /**
     * @return Collection<int, User>
     */
    private function usersWithRole(string $role): Collection
    {
        return User::query()
            ->whereHas('role', fn ($query) => $query->where('name', $role))
            ->where('status', 'active')
            ->get();
    }
}
