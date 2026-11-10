<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Illuminate\Http\Request;

/** Reads the browser's Global Privacy Control signal (the `Sec-GPC: 1` request header). */
final class GlobalPrivacyControl
{
    public static function requested(Request $request): bool
    {
        return trim((string) $request->header('Sec-GPC')) === '1';
    }
}
