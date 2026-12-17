<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    public const ADMIN = 'admin';

    public const STUDENT = 'student';

    protected $fillable = ['slug', 'name'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public static function idOf(string $slug): int
    {
        return (int) static::query()->where('slug', $slug)->value('id');
    }
}
