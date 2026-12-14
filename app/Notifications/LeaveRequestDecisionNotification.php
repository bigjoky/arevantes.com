<?php

namespace App\Notifications;

use App\Models\HrLeaveRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class LeaveRequestDecisionNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly HrLeaveRequest $leave) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{message: string, url: string, leave_request_id: int}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => $this->leave->status === 'approved'
                ? __('Your leave request has been approved.')
                : __('Your leave request has been rejected.'),
            'url' => route('my-human-resources.index'),
            'leave_request_id' => $this->leave->id,
        ];
    }
}
