<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Every e-mail the system tried to send (no message bodies, so no passwords are stored here). */
class EmailLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'to', 'type', 'subject', 'status', 'error', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
