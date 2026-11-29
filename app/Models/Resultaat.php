<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Resultaat extends Model
{
    protected $table = 'resultaten';

    public const CIJFERS = ['weergaven', 'bereik', 'likes', 'opmerkingen', 'gedeeld', 'bewaard'];

    protected $fillable = ['kanaal', 'post_id', 'meta_post_id', 'weergaven', 'bereik', 'likes', 'opmerkingen', 'gedeeld', 'bewaard', 'bron', 'gemeten_op'];

    protected function casts(): array
    {
        return ['gemeten_op' => 'datetime'];
    }

    /** Alles waarmee iemand iets deed: likes, opmerkingen, delen en bewaren. */
    public function interacties(): int
    {
        return (int) $this->likes + (int) $this->opmerkingen + (int) $this->gedeeld + (int) $this->bewaard;
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function metaPost(): BelongsTo
    {
        return $this->belongsTo(MetaPost::class);
    }
}
