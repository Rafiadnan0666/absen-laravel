<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Validation\ValidationException;

trait GuardsSelfApproval
{
    protected function ensureNotOwnRequest(int $ownerId, string $field, string $resource): void
    {
        if ((int) $ownerId === (int) auth()->id()) {
            throw ValidationException::withMessages([
                $field => "You cannot approve or reject your own {$resource}.",
            ]);
        }
    }
}
