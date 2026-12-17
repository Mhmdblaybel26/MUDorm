<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Announcement extends Model
{
    use SoftDeletes;

    protected $fillable = ['title_en', 'title_ar', 'body_en', 'body_ar', 'date', 'pinned', 'created_by'];

    protected function casts(): array
    {
        return ['date' => 'date', 'pinned' => 'boolean'];
    }
}
