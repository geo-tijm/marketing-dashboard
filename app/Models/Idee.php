<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Idee extends Model
{
    protected $table = 'ideeen';

    public const STATUSSEN = ['wacht', 'klaar', 'uitgewerkt', 'vervallen'];

    public const SOORTEN = ['verhaal', 'onderzoek', 'aankondiging', 'terugkoppeling', 'update'];

    protected $fillable = ['ref', 'titel', 'haak', 'soort', 'status', 'wacht_op', 'opvolgen_op', 'notitie', 'werk_item_id', 'post_id'];

    protected function casts(): array
    {
        return ['opvolgen_op' => 'date:Y-m-d'];
    }

    public function werkItem(): BelongsTo
    {
        return $this->belongsTo(WerkItem::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
