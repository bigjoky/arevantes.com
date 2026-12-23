<?php

namespace App\Services\Banking;

use App\Models\BankFinancialProduct;
use App\Models\BankTransaction;
use Illuminate\Support\Collection;

/** Card a bank movement was paid with, when the bank writes its last four digits in the text. */
class CardIdentifier
{
    /** @param Collection<int, BankFinancialProduct> $cards */
    public function identify(BankTransaction $transaction, Collection $cards): ?BankFinancialProduct
    {
        $text = $transaction->description.' '.$transaction->reference;
        $matches = $cards->filter(fn (BankFinancialProduct $card) => $card->isCard()
            && $card->bank_account_id === $transaction->bank_account_id
            && $this->mentions($text, $card->identifier_last_four));

        // Two cards of the account ending in the same digits: nothing can be affirmed.
        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function mentions(string $text, ?string $lastFour): bool
    {
        if (! preg_match('/^\d{4}$/', (string) $lastFour)) {
            return false;
        }

        // A masked number (5402XXXXXXXX1234) or the word «tarjeta» followed by the number.
        return preg_match('/[X*]{2,}[ .-]?'.$lastFour.'(?!\d)|\b(?:TARJ|TJTA|VISA|MASTERCARD|MAESTRO)[A-Z]*[^\dX*]{0,20}[\dX* .-]*?(?<!\d)(?:\d{12})?'.$lastFour.'(?!\d)/iu', $text) === 1;
    }
}
