<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CrowdReport extends Model
{
    use HasFactory;

    public const LEVEL_SEPI = 1;
    public const LEVEL_SEDANG = 2;
    public const LEVEL_RAMAI = 3;

    protected $fillable = [
        'tempat_nugas_id',
        'user_id',
        'crowd_level',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'crowd_level' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    public function tempatNugas()
    {
        return $this->belongsTo(TempatNugas::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }
}
