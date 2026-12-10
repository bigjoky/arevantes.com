<?php

namespace App\Services\Mobile;

use Carbon\CarbonInterface;
use Laravel\Sanctum\PersonalAccessToken;

/** Caducidad deslizante del token móvil: caduca tras N días sin usarse. */
class MobileTokenLifetime
{
    public static function expiresAt(): CarbonInterface
    {
        return now()->addDays(max(1, (int) config('security.mobile.token_idle_days', 90)));
    }

    /** Aplaza la caducidad si hace más de un día que no se renovó. Devuelve la caducidad vigente. */
    public static function touch(PersonalAccessToken $token): ?CarbonInterface
    {
        if (! $token->exists || ! $token->getKey()) {
            return null;
        }
        $renewed = self::expiresAt();
        if ($token->expires_at === null || $token->expires_at->lt($renewed->subDay())) {
            $token->forceFill(['expires_at' => $renewed])->save();
        }

        return $token->expires_at;
    }
}
