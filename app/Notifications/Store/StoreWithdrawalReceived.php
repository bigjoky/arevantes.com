<?php

namespace App\Notifications\Store;

use App\Models\Store\StoreWithdrawal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Acuse de recibo del desistimiento, con su contenido y la fecha y hora de presentación. */
class StoreWithdrawalReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $withdrawalId) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $withdrawal = StoreWithdrawal::findOrFail($this->withdrawalId);
        $store = (string) config('store.name', 'Suministros Arevantes');
        $mail = (new MailMessage)
            ->subject(__('We have received your withdrawal · order :reference', ['reference' => $withdrawal->reference]))
            ->greeting(__('Hello :name,', ['name' => self::plain($withdrawal->name)]))
            ->line(__('This is the acknowledgement of receipt of your withdrawal. This is what you sent us:'));
        foreach ($withdrawal->statement() as $row) {
            $mail->line($row['label'].': '.self::plain($row['value']));
        }

        return $mail->line(__('We will write to you with the return address and the refund. Do not send the products before that.'))
            ->line(__('If you did not send this, let us know.'))
            ->salutation($store);
    }

    /** Lo escribe cualquiera: el correo interpreta Markdown y no debe formar enlaces ni formato. */
    private static function plain(string $value): string
    {
        return preg_replace('/([\\\\`*_{}\[\]()#+!|<>~])/', '\\\\$1', preg_replace('/\s+/u', ' ', $value));
    }
}
