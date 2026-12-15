<?php

namespace App\Notifications\Store;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Correo al comprador cuando el personal le concede la cuenta de empresa. */
class BusinessAccessGranted extends Notification implements ShouldQueue
{
    use Queueable;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $store = (string) config('store.name', 'Suministros Arevantes');

        return (new MailMessage)
            ->subject(__('Your business account in :store is active', ['store' => $store]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('We have approved your business account. When you sign in you will see business prices without VAT and the conditions of your account.'))
            ->action(__('Go to the store'), url('/tienda/cuenta'))
            ->salutation($store);
    }
}
