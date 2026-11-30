<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketDeadlineChange extends Model
{
    protected $fillable = ['user_id', 'previous_due_at', 'due_at', 'reason'];

    protected $casts = ['previous_due_at' => 'datetime', 'due_at' => 'datetime'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
