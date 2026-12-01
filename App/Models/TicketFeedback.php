<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketFeedback extends Model
{
    public const QUICK_TAGS = [
        'positive' => ['Respons cepat', 'Solusi tepat', 'Komunikasi jelas', 'Layanan ramah'],
        'negative' => ['Respons lambat', 'Solusi belum tuntas', 'Komunikasi kurang jelas', 'Sulit dihubungi'],
    ];

    protected $table = 'ticket_feedback';

    protected $fillable = ['ticket_id', 'user_id', 'rating', 'comment', 'quick_tags', 'hide_name', 'reopen_requested'];

    protected $casts = [
        'rating' => 'integer',
        'quick_tags' => 'array',
        'hide_name' => 'boolean',
        'reopen_requested' => 'boolean',
    ];

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
