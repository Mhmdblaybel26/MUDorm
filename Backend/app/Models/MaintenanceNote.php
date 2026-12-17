<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a maintenance request's history: free text, or a system event (key + params). */
class MaintenanceNote extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'maintenance_request_notes';

    protected $fillable = ['maintenance_request_id', 'author', 'text', 'key', 'params', 'created_at'];

    protected function casts(): array
    {
        return ['params' => 'array', 'created_at' => 'datetime'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'maintenance_request_id');
    }
}
