<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Achievement extends Model
{
    protected $fillable = ['student_id', 'title', 'category', 'date'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
