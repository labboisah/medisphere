<?php

namespace App\Support;

use Illuminate\Support\Str;

final class ServerActivationCode
{
    public static function generate(): string
    {
        return 'MSP-'.Str::random(48);
    }

    public static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
