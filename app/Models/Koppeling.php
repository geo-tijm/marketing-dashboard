<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Koppeling extends Model
{
    protected $table = 'koppelingen';

    protected $fillable = ['dienst', 'naam', 'urn', 'token', 'scopes', 'extra', 'verloopt_op'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'extra' => 'array', 'verloopt_op' => 'datetime'];
    }

    public function verlopen(): bool
    {
        return $this->verloopt_op !== null && $this->verloopt_op->isPast();
    }

    /** Dagen tot de sleutel verloopt, naar boven afgerond (0 = al verlopen). */
    public function dagenGeldig(): ?int
    {
        return $this->verloopt_op ? max(0, (int) ceil(now()->diffInDays($this->verloopt_op, false))) : null;
    }
}
