<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LinkCard extends Model
{
    protected $fillable = [
        'url_hash',
        'domain',
        'path',
        'title',
        'description',
        'image_url',
        'image_path',
    ];

    public function getUrlAttribute(): string
    {
        return 'https://'.$this->domain.'/'.$this->path;
    }

    public function getRouteKeyName(): string
    {
        return 'url_hash';
    }

    /** @return HasMany<Ply, $this> */
    public function plys(): HasMany
    {
        return $this->hasMany(Ply::class);
    }

    /** @return HasMany<LinkCardRating, $this> */
    public function ratings(): HasMany
    {
        return $this->hasMany(LinkCardRating::class);
    }
}
