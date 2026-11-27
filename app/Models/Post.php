<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Post extends Model
{
    public const STATUSSEN = ['concept', 'goedgekeurd', 'gepland', 'gepost', 'afgewezen'];

    protected $fillable = ['werk_item_id', 'ref', 'kanaal', 'haak', 'tekst', 'eerste_reactie', 'notitie', 'status', 'gepland_op', 'gepost_op', 'extern_url', 'automatisch', 'linkedin_urn', 'fout'];

    protected function casts(): array
    {
        return ['gepost_op' => 'datetime', 'gepland_op' => 'datetime', 'automatisch' => 'boolean'];
    }

    // Zelf ingepland op LinkedIn: is het moment voorbij, dan is hij gepost. Posts die het dashboard
    // zelf plaatst (automatisch) gaan pas naar gepost als dat echt gelukt is.
    public static function verwerkGepland(): void
    {
        foreach (static::where('status', 'gepland')->where('automatisch', false)->where('gepland_op', '<=', now())->get() as $post) {
            $post->update(['status' => 'gepost', 'gepost_op' => $post->gepland_op]);
        }
    }

    // Planmoment in Nederlandse tijd, voor op het scherm
    public function geplandLokaal(): ?\Illuminate\Support\Carbon
    {
        return $this->gepland_op?->copy()->timezone('Europe/Amsterdam');
    }

    public function werkItem(): BelongsTo
    {
        return $this->belongsTo(WerkItem::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class)->orderBy('volgorde');
    }
}
