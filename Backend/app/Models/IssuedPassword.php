<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** SHA-256 digest of a temporary password that was handed out (never the password itself). */
class IssuedPassword extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['digest', 'created_at'];
}
