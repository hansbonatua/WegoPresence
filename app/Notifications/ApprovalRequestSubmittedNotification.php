<?php

namespace App\Notifications;

use App\Models\AttendanceComplaint;
use App\Models\BusinessTrip;
use App\Models\LeaveRequest;
use App\Models\Permission;
use App\Models\SickLeave;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class ApprovalRequestSubmittedNotification extends Notification
{
    public function __construct(
        public readonly Model $approvable,
    ) {}

    /**
     * Channels the notification is sent on.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Pengajuan '.$this->moduleLabel().' Baru Menunggu Persetujuan Anda')
            ->view('emails.approval-request', [
                'recipientName' => $notifiable->name,
                'requesterName' => $this->requesterName(),
                'moduleLabel' => $this->moduleLabel(),
                'requestId' => $this->approvable->getKey(),
                'period' => $this->periodLabel(),
                'reason' => $this->reasonLabel(),
                'submittedAt' => $this->approvable->created_at?->locale('id')->translatedFormat('d M Y H:i') ?? '-',
                'actionUrl' => $this->url(),
                'logoUrl' => asset('images/logo-wego.png'),
            ]);
    }

    /**
     * Database (in-app) payload for the notification list.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'module' => $this->module(),
            'module_label' => $this->moduleLabel(),
            'request_id' => $this->approvable->getKey(),
            'requester_name' => $this->requesterName(),
            'url' => $this->url(),
        ];
    }

    /**
     * Module key of the submitted request.
     */
    private function module(): string
    {
        return match (true) {
            $this->approvable instanceof LeaveRequest => 'leave',
            $this->approvable instanceof Permission => 'permission',
            $this->approvable instanceof SickLeave => 'sick_leave',
            $this->approvable instanceof BusinessTrip => 'business_trip',
            $this->approvable instanceof AttendanceComplaint => 'attendance_complaint',
            default => 'unknown',
        };
    }

    /**
     * Human readable module label.
     */
    private function moduleLabel(): string
    {
        return match (true) {
            $this->approvable instanceof LeaveRequest => 'Cuti',
            $this->approvable instanceof Permission => 'Izin',
            $this->approvable instanceof SickLeave => 'Sakit',
            $this->approvable instanceof BusinessTrip => 'Dinas',
            $this->approvable instanceof AttendanceComplaint => 'Komplain',
            default => 'Pengajuan',
        };
    }

    /**
     * Index page of the module that owns the request.
     */
    private function url(): string
    {
        return match (true) {
            $this->approvable instanceof LeaveRequest => route('leaves.index'),
            $this->approvable instanceof Permission => route('permissions.index'),
            $this->approvable instanceof SickLeave => route('sick-leaves.index'),
            $this->approvable instanceof BusinessTrip => route('business-trips.index'),
            $this->approvable instanceof AttendanceComplaint => route('attendance-complaints.index'),
            default => url('/dashboard'),
        };
    }

    private function requesterName(): string
    {
        return $this->approvable->user?->name ?? 'Karyawan';
    }

    /**
     * Human readable period of the request.
     */
    private function periodLabel(): string
    {
        if ($this->approvable instanceof AttendanceComplaint) {
            $date = $this->approvable->attendance?->attendance_date;

            return $date?->locale('id')->translatedFormat('d M Y') ?? '-';
        }

        $start = $this->approvable->start_date;

        if ($start === null) {
            return '-';
        }

        $end = $this->approvable->end_date;

        if ($end === null || $end->equalTo($start)) {
            return $start->locale('id')->translatedFormat('d M Y');
        }

        return $start->locale('id')->translatedFormat('d M Y')
            .' s.d. '.$end->locale('id')->translatedFormat('d M Y');
    }

    /**
     * Short description of the request, trimmed for the email body.
     */
    private function reasonLabel(): string
    {
        $reason = match (true) {
            $this->approvable instanceof BusinessTrip => $this->approvable->purpose,
            $this->approvable instanceof AttendanceComplaint => $this->approvable->complaint_reason,
            default => $this->approvable->reason,
        };

        $reason = trim((string) $reason);

        return $reason === '' ? '-' : Str::limit($reason, 200);
    }
}
