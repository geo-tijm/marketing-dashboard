<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bijlage extends Model
{
    protected $table = 'bijlagen';

    protected $fillable = ['werk_item_id', 'pad', 'soort'];

    public function werkItem(): BelongsTo
    {
        return $this->belongsTo(WerkItem::class);
    }
}
