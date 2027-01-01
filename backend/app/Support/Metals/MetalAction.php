<?php

namespace App\Support\Metals;

use Illuminate\Http\Request;

/** What the buttons of a metal send: the version the page shows, and why. */
final class MetalAction
{
    /** @return array{version: int, reason?: string|null} */
    public static function values(Request $request, bool $needsReason): array
    {
        return $request->validate(
            ['version' => ['required', 'integer'], 'reason' => [$needsReason ? 'required' : 'nullable', 'string', 'min:3', 'max:500']],
            ['reason.required' => 'Say why. It is kept in the history of the metal.'],
        );
    }
}
