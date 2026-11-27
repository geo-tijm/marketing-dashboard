<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Een post voor Instagram en/of Facebook (zie App\Support\MetaPlaatsen). */
class MetaPost extends Model
{
    public const STATUSSEN = [
        'wachtrij' => 'In de wachtrij',
        'bezig' => 'Wordt geplaatst',
        'geplaatst' => 'Geplaatst',
        'overgeslagen' => 'Overgeslagen',
        'mislukt' => 'Mislukt',
    ];

    protected $fillable = ['ref', 'onderwerp', 'tekst', 'soort', 'instagram', 'facebook', 'gepland_op', 'status',
        'ig_id', 'ig_url', 'fb_id', 'fb_url', 'fout', 'geplaatst_op'];

    protected function casts(): array
    {
        return ['instagram' => 'boolean', 'facebook' => 'boolean', 'gepland_op' => 'datetime', 'geplaatst_op' => 'datetime'];
    }

    public function media(): HasMany
    {
        return $this->hasMany(MetaMedia::class)->orderBy('volgorde');
    }

    public function geplandLokaal(): ?\Illuminate\Support\Carbon
    {
        return $this->gepland_op?->copy()->timezone('Europe/Amsterdam');
    }
}
