<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TempatNugas extends Model
{
    use HasFactory;

    protected $table = 'tempat_nugas';

    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'description',
        'address',
        'city',
        'latitude',
        'longitude',
        'open_time',
        'close_time',
        'wifi_speed',
        'harga_min',
        'power_outlets',
        'noise_level',
        'image',
        'review_summary',
        'review_summary_hash',
        'review_summary_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'review_summary_updated_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function crowdReports()
    {
        return $this->hasMany(CrowdReport::class);
    }
}
