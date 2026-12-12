<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeDocument extends Model
{
    protected $fillable = ['name', 'path', 'mime_type', 'size'];

    protected $hidden = ['path'];
}
