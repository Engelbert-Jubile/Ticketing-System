<?php

namespace App\Models;

use App\Support\RoleHelpers;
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

    public function forViewer(?User $viewer, bool $isReceiver = false): array
    {
        $isSuperAdmin = RoleHelpers::userIsSuperAdmin($viewer);
        $canReadDetails = $isSuperAdmin || ($viewer && ((int) $this->user_id === (int) $viewer->id
            || ($isReceiver && ! $this->hide_name)));

        return [
            'rating' => $this->rating,
            'hide_name' => (bool) $this->hide_name,
            'reviewer' => $viewer && (! $this->hide_name || $isSuperAdmin) ? $this->reviewer?->display_name : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'details_visible' => $canReadDetails,
            ...($canReadDetails ? [
                'comment' => $this->comment,
                'quick_tags' => $this->quick_tags ?? [],
                'reopen_requested' => $this->reopen_requested,
            ] : []),
        ];
    }
}
