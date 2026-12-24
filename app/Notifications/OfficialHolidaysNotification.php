<?php

namespace App\Notifications;

use App\Models\OfficialHolidayList;
use App\Services\Holidays\HolidayCalendar;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** The holidays of a year have been published and wait to be accepted. */
class OfficialHolidaysNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly OfficialHolidayList $list) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{message:string,url:string} */
    public function toArray(object $notifiable): array
    {
        $values = ['year' => $this->list->year, 'town' => HolidayCalendar::places([$this->list->municipality])->first() ?? $this->list->municipality];

        return [
            'message' => match (true) {
                ! $this->list->days => __('The BOE has published the holidays of :year, but they could not be read. Add them by hand.', $values),
                $this->list->municipality === OfficialHolidayList::NATIONAL => __('The BOE has published the holidays of :year. Review and accept them.', $values),
                default => __('The local holidays of :town for :year are available. Review and accept them.', $values),
            },
            'url' => route('holidays.index'),
        ];
    }
}
