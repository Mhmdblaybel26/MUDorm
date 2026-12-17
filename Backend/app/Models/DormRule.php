<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DormRule extends Model
{
    protected $fillable = ['position', 'title_en', 'title_ar', 'body_en', 'body_ar'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
