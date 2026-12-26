<?php

namespace App\Models;

use Laravel\Passport\Client;

class PassportClient extends Client
{
    /**
     * A client without a provider only issues tokens for regular users. Passport accepts such
     * tokens on every guard, which would let user #5 act as seller #5 or admin #5.
     */
    public function getProviderAttribute(?string $value): string
    {
        return $value ?: (string) config('auth.guards.api.provider');
    }
}
