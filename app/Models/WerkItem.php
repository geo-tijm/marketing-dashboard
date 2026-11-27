<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WerkItem extends Model
{
    protected $fillable = ['datum', 'project', 'titel', 'samenvatting', 'bron', 'bron_ref', 'verwerkt'];

    protected function casts(): array
    {
        return ['datum' => 'date', 'verwerkt' => 'boolean'];
    }

    public function bijlagen(): HasMany
    {
        return $this->hasMany(Bijlage::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }
}
