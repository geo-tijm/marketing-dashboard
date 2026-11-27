<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Media extends Model
{
    protected $table = 'media';

    protected $fillable = ['post_id', 'pad', 'soort', 'volgorde'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
