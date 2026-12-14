<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'client_label',
        'staff_label',
        'whatsapp_number',
        'primary_color',
        'is_active',
        'tagline',
        'cover_image_path',
        'gallery_images',
        'promo_video_url',
        'promo_video_path',
        'address',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'gallery_images' => 'array',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function portfolioItems(): HasMany
    {
        return $this->hasMany(PortfolioItem::class);
    }
}