<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/** The password rules of the whole system (the frontend's log-in page shows the same list). */
class Passwords
{
    public static function rule(): Password
    {
        return Password::min(8)->max(72)->mixedCase()->numbers()->symbols();
    }
}
