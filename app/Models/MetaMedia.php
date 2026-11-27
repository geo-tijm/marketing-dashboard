<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MetaMedia extends Model
{
    protected $table = 'meta_media';

    protected $fillable = ['meta_post_id', 'pad', 'soort', 'sleutel', 'volgorde'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(MetaPost::class, 'meta_post_id');
    }

    /** Openbare link die Instagram en Facebook zelf ophalen (onraadbaar, geen login). */
    public function openbareUrl(): string
    {
        return rtrim(config('app.url'), '/').'/m/'.$this->sleutel.'.'.pathinfo($this->pad, PATHINFO_EXTENSION);
    }
}
