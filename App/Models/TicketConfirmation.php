<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketConfirmation extends Model
{
    protected $fillable = ['note', 'note_html', 'status', 'previous_status', 'user_id', 'created_at'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }
}
