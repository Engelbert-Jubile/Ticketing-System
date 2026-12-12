<?php

namespace App\Models;

use App\Support\RoleHelpers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KnowledgeEntry extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['checklist' => 'array', 'published' => 'boolean'];

    public function documents(): HasMany
    {
        return $this->hasMany(KnowledgeDocument::class);
    }

    public function scopeVisibleTo($query, User $user)
    {
        if (RoleHelpers::userIsSuperAdmin($user)) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('published', true)->orWhere('author_id', $user->id));
    }
}
