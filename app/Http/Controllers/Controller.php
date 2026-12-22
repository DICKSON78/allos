<?php

namespace App\Http\Controllers;

use App\Support\Money;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;

abstract class Controller
{
    use AuthorizesRequests;

    protected function done(string $message, ?string $to = null): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return $to ? redirect($to) : back();
    }

    protected function activeUser(): Exists
    {
        return Rule::exists('users', 'id')->whereNull('deactivated_at');
    }

    protected function money(mixed $value, string $currency, string $field, bool $allowZero = false): int
    {
        try {
            $amount = Money::parse($value, $currency);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }

        if ($amount === 0 && ! $allowZero) {
            throw ValidationException::withMessages([$field => 'The amount must be greater than zero.']);
        }

        return $amount;
    }
}
